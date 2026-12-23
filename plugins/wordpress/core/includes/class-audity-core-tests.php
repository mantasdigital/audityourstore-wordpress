<?php
/**
 * Tests: the list with plain verdicts, a simple editor (pick a part of your page, change its words, hide it or
 * change its colour; pick the goal), start / pause / end, and a private preview link of each version.
 * Everything is checked again by the service (the same rules and limits as the AuditYourStore dashboard).
 *
 * @package AuditYourStore
 */

defined( 'ABSPATH' ) || exit;

/**
 * Tests.
 */
class AUDITY_Core_Tests {

	const CHANGE_KINDS = array( 'text', 'hide', 'color', 'background-color' );
	const GOAL_KINDS   = array( 'url', 'click', 'purchase', 'submit', 'booking' );

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_audity_test_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_audity_test_action', array( __CLASS__, 'handle_action' ) );
		add_action( 'admin_post_audity_test_preview', array( __CLASS__, 'handle_preview' ) );
		add_action( 'admin_post_audity_test_win', array( __CLASS__, 'handle_win' ) );
		add_action( 'admin_post_audity_test_visitors', array( __CLASS__, 'handle_visitors' ) );
	}

	/**
	 * The choices of "When a test has a winner" (the service keeps the setting; the same list as the dashboard).
	 *
	 * @return array value => words
	 */
	public static function win_options() {
		$out = array(
			'ask'  => __( 'Ask me what to do (default)', 'audityourstore' ),
			'stop' => __( 'End the test for me', 'audityourstore' ),
		);
		foreach ( array( 2, 3, 4, 6, 8 ) as $weeks ) {
			/* translators: %d: number of weeks. */
			$out[ 'after:' . ( $weeks * 7 ) ] = sprintf( __( 'End every test after %d weeks', 'audityourstore' ), $weeks );
		}
		$out['off'] = __( 'Do nothing, do not ask', 'audityourstore' );
		return $out;
	}

	/**
	 * A value of that list, or 'ask'.
	 *
	 * @param mixed $raw Raw.
	 * @return string
	 */
	public static function clean_rule( $raw ) {
		$v = is_string( $raw ) ? sanitize_text_field( $raw ) : '';
		return array_key_exists( $v, self::win_options() ) ? $v : 'ask';
	}

	/**
	 * Saves the setting when it changed.
	 *
	 * @param string $rule A value of win_options().
	 * @return string The error in words, or ''.
	 */
	public static function save_rule( $rule ) {
		$me = AUDITY_Core_Api::me();
		if ( isset( $me['winRule'] ) && $me['winRule'] === $rule ) {
			return '';
		}
		$res = AUDITY_Core_Api::request( 'POST', '/win-rule', array( 'rule' => $rule ) );
		delete_transient( 'audity_cache_tests' );
		AUDITY_Core_Api::me( true );
		return $res['ok'] ? '' : $res['error'];
	}

	/**
	 * The answer to "this test has a winner" (the pop-up), "Keep" on an ended test, and Undo.
	 */
	public static function handle_win() {
		AUDITY_Core_Connect::check_post( 'audity_test_win' );
		check_admin_referer( 'audity_test_win' ); // Same nonce, checked again with WordPress's own function so it is visible in this function.
		$id    = isset( $_POST['test_id'] ) ? self::clean_id( sanitize_text_field( wp_unslash( $_POST['test_id'] ) ) ) : '';
		$do    = isset( $_POST['win_do'] ) ? sanitize_key( wp_unslash( $_POST['win_do'] ) ) : '';
		$words = array(
			'keep'   => __( 'Done. Everyone sees the new version now. You can undo it any time.', 'audityourstore' ),
			'stop'   => __( 'Test ended. Everyone sees your page as it is today. The numbers are kept.', 'audityourstore' ),
			'later'  => __( 'The test keeps running. We ask you again later.', 'audityourstore' ),
			'never'  => __( 'The test keeps running. We do not ask about this test again.', 'audityourstore' ),
			'reset'  => __( 'Saved.', 'audityourstore' ),
			'unkeep' => __( 'Undone. Everyone sees your page as it is today.', 'audityourstore' ),
			'rule'   => __( 'Saved.', 'audityourstore' ),
		);
		if ( ! isset( $words[ $do ] ) || ( '' === $id && 'rule' !== $do ) ) {
			AUDITY_Core_Connect::back( 'audity-tests' );
		}
		if ( 'rule' === $do ) {
			$error = self::save_rule( self::clean_rule( isset( $_POST['win_rule'] ) ? sanitize_text_field( wp_unslash( $_POST['win_rule'] ) ) : '' ) );
		} else {
			$body = 'unkeep' === $do ? array( 'action' => 'unkeep' ) : array(
				'action' => 'win',
				'do'     => $do,
				'arm'    => isset( $_POST['arm'] ) && 'C' === sanitize_text_field( wp_unslash( $_POST['arm'] ) ) ? 'C' : 'B',
				'weeks'  => isset( $_POST['weeks'] ) ? absint( $_POST['weeks'] ) : 1,
			);
			$res  = AUDITY_Core_Api::request( 'POST', '/tests/' . rawurlencode( $id ), $body );
			delete_transient( 'audity_cache_tests' );
			AUDITY_Core_Api::me( true ); // Prints or removes the script on the site at once.
			$error = $res['ok'] ? '' : $res['error'];
		}
		if ( '' !== $error ) {
			AUDITY_Core_Connect::flash( 'error', $error );
		} else {
			AUDITY_Core_Usage::record( 'click', array( 'target' => 'win_' . $do ) );
			AUDITY_Core_Connect::flash( 'success', $words[ $do ] );
			if ( in_array( $do, array( 'keep', 'stop', 'unkeep' ), true ) ) {
				AUDITY_Core_Settings::activity( $words[ $do ], 'audity-tests' );
			}
		}
		AUDITY_Core_Connect::back( 'audity-tests' );
	}

	/**
	 * The dates picked on the screen (?from=&to=): only real dates, from never after to. Empty = the whole test.
	 *
	 * @return array { from: string, to: string } or an empty array.
	 */
	public static function range() {
		$out = array();
		foreach ( array( 'from', 'to' ) as $k ) {
			$v = AUDITY_Core_Admin::arg( $k );
			if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
				$out[ $k ] = $v;
			}
		}
		if ( ! $out ) {
			return array();
		}
		$to   = isset( $out['to'] ) ? $out['to'] : gmdate( 'Y-m-d' );
		$from = isset( $out['from'] ) ? $out['from'] : $to;
		return $from <= $to ? array(
			'from' => $from,
			'to'   => $to,
		) : array(
			'from' => $to,
			'to'   => $from,
		);
	}

	/**
	 * The visitors picked on the screen (?who[]=country:DE&who[]=country:FR or ?who=country:DE,FR) as "country:DE,FR".
	 * One kind at a time: values of another kind than the first are left out. '' = all visitors.
	 *
	 * @return string
	 */
	public static function who() {
		$kind = '';
		$vals = array();
		foreach ( AUDITY_Core_Admin::arg_list( 'who' ) as $v ) {
			$parts = explode( ':', $v, 2 );
			if ( 2 !== count( $parts ) || ! preg_match( '/^[a-z]{2,12}$/', $parts[0] ) || ( '' !== $kind && $kind !== $parts[0] ) ) {
				continue;
			}
			$kind = $parts[0];
			$vals = array_merge( $vals, array_filter( array_map( 'trim', explode( ',', $parts[1] ) ), 'strlen' ) );
		}
		$vals = array_slice( array_values( array_unique( $vals ) ), 0, 40 );
		return $vals ? $kind . ':' . implode( ',', $vals ) : '';
	}

	/**
	 * Those dates for the service's address.
	 *
	 * @param array  $range A value of range().
	 * @param string $who   A value of who().
	 * @return string
	 */
	public static function range_query( $range, $who = '' ) {
		$out = $range ? array( 'from=' . $range['from'], 'to=' . $range['to'] ) : array();
		if ( '' !== $who ) {
			$out[] = 'who=' . rawurlencode( $who );
		}
		return implode( '&', $out );
	}

	/**
	 * The tests with their verdicts (cached 2 minutes).
	 *
	 * @param bool   $fresh Skip the cache.
	 * @param string $query The dates and visitors as range_query() gives them, or '' for the whole test. Never cached.
	 * @return array
	 */
	public static function summary( $fresh = false, $query = '' ) {
		if ( ! AUDITY_Core_Settings::connected() ) {
			return array(
				'ok'    => false,
				'tests' => array(),
				'kinds' => array(),
				'error' => '',
			);
		}
		$res   = '' !== $query ? AUDITY_Core_Api::request( 'GET', '/tests/summary?' . $query ) : AUDITY_Core_Api::cached( 'audity_cache_tests', '/tests/summary', 2 * MINUTE_IN_SECONDS, $fresh );
		$tests = isset( $res['data']['tests'] ) && is_array( $res['data']['tests'] ) ? $res['data']['tests'] : array();
		return array(
			'ok'    => $res['ok'],
			'tests' => $tests,
			'kinds' => isset( $res['data']['whoOptions'] ) && is_array( $res['data']['whoOptions'] ) ? $res['data']['whoOptions'] : array(),
			'error' => isset( $res['error'] ) ? $res['error'] : '',
			'stale' => ! empty( $res['stale'] ),
		);
	}

	/**
	 * One test as the editor needs it (its changes and goal), or null.
	 *
	 * @param string $id Test id.
	 * @return array|null
	 */
	public static function one( $id ) {
		$res = AUDITY_Core_Api::request( 'GET', '/tests' );
		if ( ! $res['ok'] || empty( $res['data']['tests'] ) ) {
			return null;
		}
		foreach ( $res['data']['tests'] as $t ) {
			if ( isset( $t['id'] ) && $t['id'] === $id ) {
				return $t;
			}
		}
		return null;
	}

	/**
	 * The countries and devices the service knows (kept for a day), or empty lists.
	 *
	 * @return array { countries: array, devices: array }
	 */
	public static function visitor_options() {
		$res  = AUDITY_Core_Api::cached( 'audity_cache_visitor_options', '/tests/options', DAY_IN_SECONDS );
		$data = isset( $res['data'] ) && is_array( $res['data'] ) ? $res['data'] : array();
		return array(
			'countries' => isset( $data['countries'] ) && is_array( $data['countries'] ) ? $data['countries'] : array(),
			'devices'   => isset( $data['devices'] ) && is_array( $data['devices'] ) ? $data['devices'] : array(),
		);
	}

	/**
	 * The test's groups as the editor's two simple fields show them: "only visitors from these countries / devices".
	 * Null when the groups say more than that (they are then changed on their own screen, and the editor leaves them alone).
	 *
	 * @param array|null $test The test, or null for a new one.
	 * @return array|null { countries: string[], devices: string[] }
	 */
	public static function simple_groups( $test ) {
		$rules = isset( $test['visitorRules'] ) && is_array( $test['visitorRules'] ) ? $test['visitorRules'] : array();
		$list  = isset( $rules['rules'] ) && is_array( $rules['rules'] ) ? $rules['rules'] : array();
		$out   = array(
			'countries' => array(),
			'devices'   => array(),
		);
		if ( ! $list ) {
			return $out;
		}
		$r = $list[0];
		if ( 1 !== count( $list ) || ! isset( $rules['rest'] ) || 'A' !== $rules['rest'] || ! isset( $r['show'] ) || 'test' !== $r['show'] || array_diff( array_keys( $r ), array( 'countries', 'devices', 'show' ) ) ) {
			return null;
		}
		$out['countries'] = isset( $r['countries'] ) ? array_map( 'strval', (array) $r['countries'] ) : array();
		$out['devices']   = isset( $r['devices'] ) ? array_map( 'strval', (array) $r['devices'] ) : array();
		return $out;
	}

	/**
	 * A list of short codes from a form (country codes, device names).
	 *
	 * @param mixed $raw Raw.
	 * @return string[]
	 */
	private static function codes( $raw ) {
		$out = array();
		foreach ( (array) $raw as $v ) {
			$v = is_string( $v ) ? sanitize_text_field( $v ) : '';
			if ( preg_match( '/^[A-Za-z]{2,10}$/', $v ) ) {
				$out[] = $v;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Adds or removes a group of visitors, or sets what everyone else sees.
	 */
	public static function handle_visitors() {
		AUDITY_Core_Connect::check_post( 'audity_test_visitors' );
		check_admin_referer( 'audity_test_visitors' ); // Same nonce, checked again with WordPress's own function so it is visible in this function.
		$id = isset( $_POST['test_id'] ) ? self::clean_id( sanitize_text_field( wp_unslash( $_POST['test_id'] ) ) ) : '';
		$do = isset( $_POST['vis_do'] ) ? sanitize_key( wp_unslash( $_POST['vis_do'] ) ) : '';
		if ( '' === $id || ! in_array( $do, array( 'add', 'remove', 'rest' ), true ) ) {
			AUDITY_Core_Connect::back( 'audity-tests' );
		}
		$show = isset( $_POST['vis_show'] ) ? sanitize_text_field( wp_unslash( $_POST['vis_show'] ) ) : 'test';
		$body = array( 'do' => $do );
		if ( 'remove' === $do ) {
			$body['key'] = isset( $_POST['vis_key'] ) ? sanitize_key( wp_unslash( $_POST['vis_key'] ) ) : '';
		} elseif ( 'rest' === $do ) {
			$body['show'] = $show;
		} else {
			$rule = array( 'show' => 'own' === $show ? 'test' : $show );
			if ( 'own' === $show ) {
				$share         = isset( $_POST['vis_share'] ) ? absint( $_POST['vis_share'] ) : 50;
				$rule['split'] = array( 100 - $share, $share );
			}
			foreach ( array( 'countries', 'devices', 'browsers', 'systems' ) as $field ) {
				$codes = isset( $_POST[ 'vis_' . $field ] ) ? self::codes( map_deep( wp_unslash( $_POST[ 'vis_' . $field ] ), 'sanitize_text_field' ) ) : array();
				if ( $codes ) {
					$rule[ $field ] = $codes;
				}
			}
			$body['rule'] = $rule;
		}
		$res = AUDITY_Core_Api::request( 'POST', '/tests/' . rawurlencode( $id ) . '/visitors', $body );
		delete_transient( 'audity_cache_tests' );
		if ( $res['ok'] ) {
			AUDITY_Core_Usage::record( 'click', array( 'target' => 'visitors_' . $do ) );
			AUDITY_Core_Connect::flash( 'success', __( 'Saved. Visitors get it within 5 minutes.', 'audityourstore' ) );
		} else {
			AUDITY_Core_Connect::flash( 'error', $res['error'] );
		}
		AUDITY_Core_Connect::back( 'audity-tests', array( 'visitors' => $id ) );
	}

	/**
	 * A test id from a request, checked by format.
	 *
	 * @param string $raw Raw.
	 * @return string
	 */
	public static function clean_id( $raw ) {
		$id = sanitize_text_field( (string) $raw );
		return preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $id ) ? $id : '';
	}

	/**
	 * The editor's form, turned into what the service expects.
	 *
	 * @param array $post Unslashed form fields.
	 * @return array { ok: bool, body?: array, error?: string }
	 */
	public static function body_from_form( $post ) {
		$name     = isset( $post['name'] ) ? sanitize_text_field( $post['name'] ) : '';
		$page     = isset( $post['page'] ) ? sanitize_text_field( $post['page'] ) : '';
		$selector = isset( $post['selector'] ) ? sanitize_text_field( $post['selector'] ) : '';
		$kind     = isset( $post['change'] ) ? sanitize_key( $post['change'] ) : '';
		$goal     = isset( $post['goal'] ) ? sanitize_key( $post['goal'] ) : '';
		$goal_val = isset( $post['goal_value'] ) ? sanitize_text_field( $post['goal_value'] ) : '';
		if ( '' === $name ) {
			return array(
				'ok'    => false,
				'error' => __( 'Give the test a name.', 'audityourstore' ),
			);
		}
		if ( '' === $selector ) {
			return array(
				'ok'    => false,
				'error' => __( 'Pick the part of your page the new version changes.', 'audityourstore' ),
			);
		}
		if ( ! in_array( $kind, self::CHANGE_KINDS, true ) || ! in_array( $goal, self::GOAL_KINDS, true ) ) {
			return array(
				'ok'    => false,
				'error' => AUDITY_Core_Copy::words( 'try_again' ),
			);
		}
		if ( 'text' === $kind ) {
			$text = isset( $post['text'] ) ? sanitize_textarea_field( $post['text'] ) : '';
			if ( '' === $text ) {
				return array(
					'ok'    => false,
					'error' => __( 'Write the new words.', 'audityourstore' ),
				);
			}
			$change = array(
				'selector' => $selector,
				'kind'     => 'text',
				'value'    => $text,
			);
		} elseif ( 'hide' === $kind ) {
			$change = array(
				'selector' => $selector,
				'kind'     => 'hide',
			);
		} else {
			$colour = isset( $post['colour'] ) ? sanitize_hex_color( $post['colour'] ) : '';
			if ( ! $colour ) {
				return array(
					'ok'    => false,
					'error' => __( 'Pick a colour.', 'audityourstore' ),
				);
			}
			$change = array(
				'selector' => $selector,
				'kind'     => 'style',
				'value'    => array( $kind => $colour ),
			);
		}
		if ( in_array( $goal, array( 'url', 'click', 'submit' ), true ) && '' === $goal_val ) {
			return array(
				'ok'    => false,
				'error' => 'url' === $goal ? __( 'Write the address of the page that counts (for example /thank-you).', 'audityourstore' ) : __( 'Pick the button or form that counts.', 'audityourstore' ),
			);
		}
		$share = isset( $post['new_share'] ) ? absint( $post['new_share'] ) : 50;
		if ( $share < 1 || $share > 99 ) {
			return array(
				'ok'    => false,
				'error' => __( 'The share of visitors who see the new version must be from 1 to 99.', 'audityourstore' ),
			);
		}
		$body = array(
			'name'      => $name,
			'pageMatch' => $page,
			'changes'   => array( $change ),
			'goal'      => array(
				'kind'  => $goal,
				'value' => in_array( $goal, array( 'purchase', 'booking' ), true ) ? '' : $goal_val,
			),
			'weightA'   => 100 - $share,
			'weightB'   => $share,
		);
		// Only when the form showed these fields: left out = the service keeps the test's groups as they are.
		if ( ! empty( $post['groups_shown'] ) ) {
			$only = array_filter(
				array(
					'countries' => self::codes( isset( $post['only_countries'] ) ? $post['only_countries'] : array() ),
					'devices'   => self::codes( isset( $post['only_devices'] ) ? $post['only_devices'] : array() ),
				)
			);

			$body['visitorRules'] = $only ? array(
				'rules' => array( array_merge( $only, array( 'show' => 'test' ) ) ),
				'rest'  => 'A',
			) : null;
		}
		return array(
			'ok'   => true,
			'body' => $body,
		);
	}

	/**
	 * Save a new or edited test (it is saved as "not started"; Start is its own click).
	 */
	public static function handle_save() {
		AUDITY_Core_Connect::check_post( 'audity_test_save' );
		check_admin_referer( 'audity_test_save' ); // Same nonce, checked again with WordPress's own function so it is visible in this function.
		$post = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field is sanitized in body_from_form().
		$id   = isset( $post['test_id'] ) ? self::clean_id( $post['test_id'] ) : '';
		$form = self::body_from_form( is_array( $post ) ? $post : array() );
		if ( ! $form['ok'] ) {
			AUDITY_Core_Connect::flash( 'error', $form['error'] );
			AUDITY_Core_Connect::back( 'audity-tests', array( 'edit' => $id ? $id : 'new' ) );
		}
		$res = $id ? AUDITY_Core_Api::request( 'PATCH', '/tests/' . rawurlencode( $id ), $form['body'] ) : AUDITY_Core_Api::request( 'POST', '/tests', $form['body'] );
		delete_transient( 'audity_cache_tests' );
		if ( ! $res['ok'] ) {
			AUDITY_Core_Connect::flash( 'error', $res['error'] );
			AUDITY_Core_Connect::back( 'audity-tests', array( 'edit' => $id ? $id : 'new' ) );
		}
		if ( ! $id ) {
			AUDITY_Core_Usage::record( 'test_created', array( 'kind' => $form['body']['goal']['kind'] ) );
		}
		AUDITY_Core_Usage::record( 'goal_chosen', array( 'kind' => $form['body']['goal']['kind'] ) );
		AUDITY_Core_Connect::flash( 'success', __( 'Test saved. Check the preview, then press Start.', 'audityourstore' ) );
		AUDITY_Core_Settings::activity( __( 'Test saved', 'audityourstore' ) . ': ' . $form['body']['name'], 'audity-tests' );
		AUDITY_Core_Connect::back( 'audity-tests' );
	}

	/**
	 * Start, pause or end a test. Ending asks once more (no browser pop-up: a confirm screen).
	 */
	public static function handle_action() {
		AUDITY_Core_Connect::check_post( 'audity_test_action' );
		check_admin_referer( 'audity_test_action' ); // Same nonce, checked again with WordPress's own function so it is visible in this function.
		$id     = isset( $_POST['test_id'] ) ? self::clean_id( sanitize_text_field( wp_unslash( $_POST['test_id'] ) ) ) : '';
		$action = isset( $_POST['test_do'] ) ? sanitize_key( wp_unslash( $_POST['test_do'] ) ) : '';
		if ( '' === $id || ! in_array( $action, array( 'start', 'pause', 'finish' ), true ) ) {
			AUDITY_Core_Connect::back( 'audity-tests' );
		}
		if ( 'finish' === $action && empty( $_POST['confirmed'] ) ) {
			AUDITY_Core_Connect::back( 'audity-tests', array( 'end' => $id ) );
		}
		$res = AUDITY_Core_Api::request( 'POST', '/tests/' . rawurlencode( $id ), array( 'action' => $action ) );
		delete_transient( 'audity_cache_tests' );
		AUDITY_Core_Api::me( true ); // Prints or removes the script on the site at once.
		if ( ! $res['ok'] ) {
			if ( in_array( (int) $res['status'], array( 402, 403, 409, 429 ), true ) && 'start' === $action ) {
				AUDITY_Core_Usage::record( 'limit_hit', array( 'code' => 'limit' ) );
			}
			AUDITY_Core_Connect::flash( 'error', $res['error'] );
		} else {
			AUDITY_Core_Usage::record( 'start' === $action ? 'test_started' : 'click', 'start' === $action ? array() : array( 'target' => 'pause' === $action ? 'test_pause' : 'test_end' ) );
			$words = array(
				'start'  => __( 'Test started. Part of your visitors now see the new version.', 'audityourstore' ),
				'pause'  => __( 'Test paused. Everyone sees your page as it is today.', 'audityourstore' ),
				'finish' => __( 'Test ended. Everyone sees your page as it is today. The numbers are kept.', 'audityourstore' ),
			);
			AUDITY_Core_Connect::flash( 'success', $words[ $action ] );
			AUDITY_Core_Settings::activity( $words[ $action ], 'audity-tests' );
		}
		AUDITY_Core_Connect::back( 'audity-tests' );
	}

	/**
	 * A private preview link of one version: opens your own site in this browser only, never counted.
	 */
	public static function handle_preview() {
		AUDITY_Core_Connect::check_post( 'audity_test_preview' );
		check_admin_referer( 'audity_test_preview' ); // Same nonce, checked again with WordPress's own function so it is visible in this function.
		$id  = isset( $_POST['test_id'] ) ? self::clean_id( sanitize_text_field( wp_unslash( $_POST['test_id'] ) ) ) : '';
		$arm = isset( $_POST['arm'] ) && in_array( wp_unslash( $_POST['arm'] ), array( 'A', 'B', 'C' ), true ) ? sanitize_text_field( wp_unslash( $_POST['arm'] ) ) : 'B';
		$res = AUDITY_Core_Api::request(
			'POST',
			'/preview',
			array(
				'testId' => $id,
				'arm'    => $arm,
			)
		);
		$url = $res['ok'] && ! empty( $res['data']['url'] ) ? esc_url_raw( (string) $res['data']['url'] ) : '';
		// Only a link to this site itself is followed.
		$site_host = preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$link_host = preg_replace( '/^www\./', '', (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( '' === $url || $site_host !== $link_host ) {
			AUDITY_Core_Connect::flash( 'error', $res['ok'] ? AUDITY_Core_Copy::words( 'try_again' ) : $res['error'] );
			AUDITY_Core_Connect::back( 'audity-tests' );
		}
		add_filter(
			'allowed_redirect_hosts',
			function ( $hosts ) use ( $url ) {
				$hosts[] = (string) wp_parse_url( $url, PHP_URL_HOST );
				return $hosts;
			}
		);
		AUDITY_Core_Usage::record( 'preview_opened' );
		wp_safe_redirect( $url );
		exit;
	}
}
