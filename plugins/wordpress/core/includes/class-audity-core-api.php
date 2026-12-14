<?php
/**
 * The only way the plugin talks to AuditYourStore. Nothing is sent before the person submits the Connect form:
 * every call except the sign-up itself needs the plugin key, which exists only after the email is confirmed.
 *
 * @package AuditYourStore
 */

defined( 'ABSPATH' ) || exit;

/**
 * HTTP client for the AuditYourStore service.
 */
class AUDITY_Core_Api {

	/**
	 * Calls the service.
	 *
	 * @param string            $method   GET | POST | PATCH.
	 * @param string            $path     Path under $base.
	 * @param array|string|null $body     JSON body (an array), or the raw bytes when $raw_type is given.
	 * @param bool              $auth     Send the plugin key.
	 * @param string            $base     /api/v1/plugin, or /api/v1/support for Help (the same key).
	 * @param string            $raw_type Content type of a raw body (a screenshot: image/png, image/jpeg, image/webp).
	 * @return array { ok: bool, status: int, data: array, error: string (plain words) }
	 */
	public static function request( $method, $path, $body = null, $auth = true, $base = '/api/v1/plugin', $raw_type = '' ) {
		$headers = array(
			'Accept'     => 'application/json',
			'User-Agent' => 'AuditYourStore-WordPress/' . AUDITY_CORE_VERSION,
		);
		if ( $auth ) {
			$key = AUDITY_Core_Settings::key();
			if ( '' === $key ) {
				return self::fail( 0, AUDITY_Core_Copy::words( 'not_connected' ) );
			}
			$headers['Authorization'] = 'Bearer ' . $key;
		}
		$args = array(
			'method'  => $method,
			// Help writes an answer with AI (a few seconds, rarely more): it gets more time than the other calls.
			'timeout' => '/api/v1/support' === $base ? 45 : 20,
			'headers' => $headers,
		);
		if ( '' !== $raw_type && is_string( $body ) ) {
			$args['headers']['Content-Type'] = $raw_type;
			$args['body']                    = $body;
		} elseif ( null !== $body ) {
			// Letters as they are (6 Dec h): escaped as \uXXXX, a Lithuanian, Cyrillic or emoji message took 6 to 12 bytes
			// a character and a 5,000-character ticket went over the service's size limit.
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $body, JSON_UNESCAPED_UNICODE );
		}
		$base = in_array( $base, array( '/api/v1/plugin', '/api/v1/support' ), true ) ? $base : '/api/v1/plugin';
		$res  = wp_remote_request( esc_url_raw( AUDITY_API_BASE . $base . $path ), $args );
		if ( is_wp_error( $res ) ) {
			return self::fail( 0, AUDITY_Core_Copy::words( 'unreachable' ) );
		}
		$status = (int) wp_remote_retrieve_response_code( $res );
		$data   = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		$data   = is_array( $data ) ? $data : array();
		if ( 401 === $status && $auth ) {
			// The key was revoked (for example in the account): ask to connect again, never lock anything.
			AUDITY_Core_Settings::update( array( 'status' => 'reconnect' ) );
		}
		if ( $status >= 200 && $status < 300 ) {
			return array(
				'ok'     => true,
				'status' => $status,
				'data'   => $data,
				'error'  => '',
			);
		}
		return self::fail( $status, self::error_words( $status, $data ), $data );
	}

	/**
	 * A failed call.
	 *
	 * @param int    $status HTTP status.
	 * @param string $words  Plain words for the person.
	 * @param array  $data   Body.
	 * @return array
	 */
	private static function fail( $status, $words, $data = array() ) {
		return array(
			'ok'     => false,
			'status' => $status,
			'data'   => $data,
			'error'  => $words,
		);
	}

	/**
	 * The words shown for a failed call. The service sends short plain-word errors; anything else (long text,
	 * markup) is replaced by our own words, so internal text never reaches the person.
	 *
	 * @param int   $status HTTP status.
	 * @param array $data   Body.
	 * @return string
	 */
	public static function error_words( $status, $data ) {
		if ( 429 === $status && ! ( isset( $data['code'] ) && 'rate_limited' === $data['code'] ) ) {
			return AUDITY_Core_Copy::words( 'busy' );
		}
		if ( 401 === $status ) {
			return AUDITY_Core_Copy::words( 'reconnect' );
		}
		$msg = isset( $data['error'] ) && is_string( $data['error'] ) ? $data['error'] : '';
		if ( '' !== $msg && strlen( $msg ) <= 240 && ! preg_match( '/[<>{}]|Error:|exception|stack|sql/i', $msg ) ) {
			return $msg;
		}
		return $status >= 500 || 0 === $status ? AUDITY_Core_Copy::words( 'unreachable' ) : AUDITY_Core_Copy::words( 'try_again' );
	}

	/**
	 * A cached GET (transient), refreshed after $ttl seconds or when $fresh is true.
	 *
	 * @param string $cache Transient name.
	 * @param string $path  Path.
	 * @param int    $ttl   Seconds.
	 * @param bool   $fresh Skip the cache.
	 * @return array Same shape as request(); 'stale' => true when the last good answer is shown after a failure.
	 */
	public static function cached( $cache, $path, $ttl, $fresh = false ) {
		$hit = get_transient( $cache );
		if ( ! $fresh && is_array( $hit ) && isset( $hit['at'] ) && ( time() - (int) $hit['at'] ) < $ttl ) {
			return $hit['res'];
		}
		$res = self::request( 'GET', $path );
		if ( $res['ok'] ) {
			set_transient(
				$cache,
				array(
					'at'  => time(),
					'res' => $res,
				),
				DAY_IN_SECONDS
			);
			return $res;
		}
		if ( is_array( $hit ) && isset( $hit['res'] ) ) {
			// Show the last state, read only, with the error line.
			$old          = $hit['res'];
			$old['stale'] = true;
			$old['error'] = $res['error'];
			return $old;
		}
		return $res;
	}

	/**
	 * Refreshes "me" (the site, its script address, the plan, its limits) at most every 5 minutes.
	 *
	 * @param bool $fresh Skip the 5 minutes.
	 * @return array The last known "me".
	 */
	public static function me( $fresh = false ) {
		if ( ! AUDITY_Core_Settings::connected() ) {
			return array();
		}
		$at = (int) AUDITY_Core_Settings::get( 'me_at' );
		if ( ! $fresh && ( time() - $at ) < 5 * MINUTE_IN_SECONDS ) {
			return (array) AUDITY_Core_Settings::get( 'me' );
		}
		$res = self::request( 'GET', '/me' );
		if ( ! $res['ok'] ) {
			AUDITY_Core_Settings::update( array( 'me_at' => time() ) );
			return (array) AUDITY_Core_Settings::get( 'me' );
		}
		$d   = $res['data'];
		$src = isset( $d['snippetSrc'] ) ? esc_url_raw( (string) $d['snippetSrc'] ) : '';
		// Only our own script address is ever printed on the site.
		if ( '' !== $src && 0 !== strpos( $src, AUDITY_API_BASE . '/api/hab/s.js?k=' ) ) {
			$src = '';
		}
		$me = array(
			'domain'       => isset( $d['domain'] ) ? sanitize_text_field( (string) $d['domain'] ) : '',
			'plan'         => isset( $d['plan'] ) ? sanitize_key( (string) $d['plan'] ) : 'free',
			'testsAllowed' => isset( $d['runningTestsAllowed'] ) ? $d['runningTestsAllowed'] : null,
			'visitorsCap'  => isset( $d['visitorsPerMonth'] ) ? $d['visitorsPerMonth'] : null,
			'visitors'     => isset( $d['visitorsThisMonth'] ) ? (int) $d['visitorsThisMonth'] : 0,
			'running'      => isset( $d['runningTests'] ) ? (int) $d['runningTests'] : 0,
			'kept'         => isset( $d['keptVersions'] ) ? (int) $d['keptVersions'] : 0,
			'winRule'      => isset( $d['winRule'] ) ? AUDITY_Core_Tests::clean_rule( $d['winRule'] ) : 'ask',
		);
		AUDITY_Core_Settings::update(
			array(
				'me'          => $me,
				'me_at'       => time(),
				'snippet_src' => $src,
				// A winner you keep for everyone is shown by the same script, also when no test runs.
				'live'        => ( $me['running'] > 0 || $me['kept'] > 0 ) && '' !== $src,
			)
		);
		return $me;
	}

	/**
	 * The free plan's limits in plain words, on our own screens only (Home and Tests), and only when one matters: the
	 * monthly tested visitors are used up (the tests pause until the 1st), nearly used up (80%), or every free test
	 * slot is running. Paid plans and plans without a limit print nothing. Informational, with one link to the plans.
	 *
	 * @param array $me The "me" array from self::me().
	 * @return string Escaped HTML, or ''.
	 */
	public static function limit_notice( $me ) {
		if ( ! is_array( $me ) || 'free' !== ( isset( $me['plan'] ) ? $me['plan'] : '' ) ) {
			return '';
		}
		$cap     = isset( $me['visitorsCap'] ) && is_numeric( $me['visitorsCap'] ) ? (int) $me['visitorsCap'] : 0;
		$seen    = isset( $me['visitors'] ) ? (int) $me['visitors'] : 0;
		$allowed = isset( $me['testsAllowed'] ) && is_numeric( $me['testsAllowed'] ) ? (int) $me['testsAllowed'] : 0;
		$running = isset( $me['running'] ) ? (int) $me['running'] : 0;
		$kind    = 'info';
		if ( $cap > 0 && $seen >= $cap ) {
			$kind = 'warning';
			/* translators: %s: the monthly limit of tested visitors. */
			$text = sprintf( __( 'This month\'s %s free tested visitors are used. Your tests are paused: everyone sees your normal page, and the numbers are kept. They go on by themselves on the 1st. To keep testing now, choose a plan.', 'audityourstore' ), number_format_i18n( $cap ) );
		} elseif ( $cap > 0 && $seen >= (int) floor( $cap * 0.8 ) ) {
			/* translators: 1: tested visitors this month, 2: the monthly limit. */
			$text = sprintf( __( '%1$s of %2$s free tested visitors used this month. Above the limit your tests pause until the 1st.', 'audityourstore' ), number_format_i18n( $seen ), number_format_i18n( $cap ) );
		} elseif ( $allowed > 0 && $running >= $allowed ) {
			/* translators: 1: running tests, 2: tests the free plan runs at once. */
			$text = sprintf( __( '%1$d of %2$d free tests are running. To start another, pause or finish one, or choose a plan that runs more at once.', 'audityourstore' ), $running, $allowed );
		} else {
			return '';
		}
		return '<div class="notice notice-' . esc_attr( $kind ) . ' inline audity-limit"><p>' . esc_html( $text ) . ' <a data-audity-track="upgrade" href="' . esc_url( AUDITY_API_BASE . '/dashboard' ) . '" target="_blank" rel="noopener">' . esc_html__( 'See plans', 'audityourstore' ) . '</a></p></div>';
	}
}
