<?php
/**
 * Help: ask a question first (our help articles and an answer written from them), then, only if that did not solve
 * it, a ticket to a person; your tickets, their answers and your replies. The same tickets as your AuditYourStore
 * dashboard. Every action checks the capability (manage_options) and a nonce; every output is escaped. Nothing is
 * sent before the site is connected, and nothing here depends on usage data being on (it records none).
 *
 * @package AuditYourStore
 */

defined( 'ABSPATH' ) || exit;

/**
 * Help questions and tickets.
 */
class AUDITY_Core_Support {

	/**
	 * Per user: the last question and what the service answered (kept 24 hours, the time a ticket can follow it).
	 */
	const META = 'audity_core_support';

	/**
	 * Largest screenshot (3 MB), the same limit as the service.
	 */
	const SHOT_MAX = 3145728;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_audity_support_ask', array( __CLASS__, 'handle_ask' ) );
		add_action( 'admin_post_audity_support_open', array( __CLASS__, 'handle_open' ) );
		add_action( 'admin_post_audity_support_reply', array( __CLASS__, 'handle_reply' ) );
		add_action( 'admin_post_audity_support_close', array( __CLASS__, 'handle_close' ) );
		add_action( 'admin_post_audity_support_clear', array( __CLASS__, 'handle_clear' ) );
		add_action( 'audity_core_hourly_more', array( __CLASS__, 'refresh_unread' ) );
	}

	/**
	 * One call to the service's support address (the plugin's own key).
	 *
	 * @param string            $method   GET | POST.
	 * @param string            $path     '' (the list or an action) or '/<ticket id>'.
	 * @param array|string|null $body     Body.
	 * @param string            $raw_type Content type of a raw body (a screenshot).
	 * @return array Same shape as AUDITY_Core_Api::request(); 'data' is the answer's data.
	 */
	private static function api( $method, $path, $body = null, $raw_type = '' ) {
		$res = AUDITY_Core_Api::request( $method, $path, $body, true, '/api/v1/support', $raw_type );
		if ( $res['ok'] ) {
			$res['data'] = isset( $res['data']['data'] ) && is_array( $res['data']['data'] ) ? $res['data']['data'] : array();
		}
		return $res;
	}

	/**
	 * Is this a ticket id?
	 *
	 * @param string $id Id.
	 * @return bool
	 */
	public static function is_id( $id ) {
		return is_string( $id ) && 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $id );
	}

	/**
	 * The last question of this user and its answer (or an empty array after 24 hours).
	 *
	 * @return array
	 */
	public static function state() {
		$s = get_user_meta( get_current_user_id(), self::META, true );
		if ( ! is_array( $s ) || empty( $s['at'] ) || ( time() - (int) $s['at'] ) > DAY_IN_SECONDS ) {
			return array();
		}
		return $s;
	}

	/**
	 * Your tickets (newest first). Also keeps the "new answer" count for the menu.
	 *
	 * @return array { ok: bool, tickets: array, unread: int, error: string }
	 */
	public static function tickets() {
		$res = self::api( 'GET', '' );
		if ( ! $res['ok'] ) {
			return array(
				'ok'      => false,
				'tickets' => array(),
				'unread'  => (int) AUDITY_Core_Settings::get( 'support_unread' ),
				'error'   => $res['error'],
			);
		}
		$out = array();
		foreach ( isset( $res['data']['tickets'] ) && is_array( $res['data']['tickets'] ) ? $res['data']['tickets'] : array() as $t ) {
			if ( ! is_array( $t ) || ! isset( $t['id'] ) || ! self::is_id( (string) $t['id'] ) ) {
				continue;
			}
			$out[] = array(
				'id'      => (string) $t['id'],
				'subject' => isset( $t['subject'] ) ? sanitize_text_field( (string) $t['subject'] ) : '',
				'status'  => isset( $t['status'] ) ? sanitize_key( (string) $t['status'] ) : '',
				'words'   => isset( $t['statusWords'] ) ? sanitize_text_field( (string) $t['statusWords'] ) : '',
				'unread'  => ! empty( $t['unread'] ),
				'at'      => isset( $t['createdAt'] ) ? sanitize_text_field( (string) $t['createdAt'] ) : '',
			);
		}
		$unread = isset( $res['data']['unread'] ) ? max( 0, (int) $res['data']['unread'] ) : 0;
		AUDITY_Core_Settings::update( array( 'support_unread' => $unread ) );
		return array(
			'ok'      => true,
			'tickets' => $out,
			'unread'  => $unread,
			'error'   => '',
		);
	}

	/**
	 * One of your tickets with its messages (reading it marks it read).
	 *
	 * @param string $id Ticket id.
	 * @return array { ok: bool, ticket: array, messages: array, error: string }
	 */
	public static function thread( $id ) {
		$fail = array(
			'ok'       => false,
			'ticket'   => array(),
			'messages' => array(),
			'error'    => __( 'We could not find this ticket.', 'audityourstore' ),
		);
		if ( ! self::is_id( $id ) ) {
			return $fail;
		}
		$res = self::api( 'GET', '/' . $id );
		if ( ! $res['ok'] ) {
			$fail['error'] = 404 === $res['status'] ? $fail['error'] : $res['error'];
			return $fail;
		}
		$t    = isset( $res['data']['ticket'] ) && is_array( $res['data']['ticket'] ) ? $res['data']['ticket'] : array();
		$msgs = array();
		foreach ( isset( $res['data']['messages'] ) && is_array( $res['data']['messages'] ) ? $res['data']['messages'] : array() as $m ) {
			if ( ! is_array( $m ) ) {
				continue;
			}
			$msgs[] = array(
				'author' => isset( $m['author'] ) ? sanitize_key( (string) $m['author'] ) : '',
				'body'   => isset( $m['body'] ) ? sanitize_textarea_field( (string) $m['body'] ) : '',
				'at'     => isset( $m['at'] ) ? sanitize_text_field( (string) $m['at'] ) : '',
			);
		}
		self::refresh_unread();
		return array(
			'ok'       => true,
			'ticket'   => array(
				'id'        => $id,
				'subject'   => isset( $t['subject'] ) ? sanitize_text_field( (string) $t['subject'] ) : '',
				'words'     => isset( $t['statusWords'] ) ? sanitize_text_field( (string) $t['statusWords'] ) : '',
				'can_reply' => ! empty( $t['canReply'] ),
			),
			'messages' => $msgs,
			'error'    => '',
		);
	}

	/**
	 * Hourly (and after reading a ticket): the "new answer" count shown next to Help in the menu.
	 */
	public static function refresh_unread() {
		if ( ! AUDITY_Core_Settings::connected() ) {
			return;
		}
		$res = self::api( 'GET', '' );
		if ( $res['ok'] ) {
			AUDITY_Core_Settings::update( array( 'support_unread' => isset( $res['data']['unread'] ) ? max( 0, (int) $res['data']['unread'] ) : 0 ) );
		}
	}

	/**
	 * The first $n CHARACTERS of $s (6 Dec h): substr() counts bytes, so a Lithuanian, Cyrillic or emoji message was cut
	 * in the middle of a letter (and the broken text could not be sent at all). WordPress always has mb_substr.
	 *
	 * @param string $s Text.
	 * @param int    $n Characters.
	 * @return string
	 */
	public static function cut( $s, $n ) {
		return mb_substr( (string) $s, 0, (int) $n, 'UTF-8' );
	}

	/**
	 * "Find an answer": the question goes to the service, which answers from our help articles.
	 */
	public static function handle_ask() {
		AUDITY_Core_Connect::check_post( 'audity_support_ask' );
		check_admin_referer( 'audity_support_ask' ); // Same nonce, checked again with WordPress's own function so it is visible in this function.
		if ( ! AUDITY_Core_Settings::connected() ) {
			AUDITY_Core_Connect::flash( 'error', AUDITY_Core_Copy::words( 'not_connected' ) );
			AUDITY_Core_Connect::back( 'audity-help' );
		}
		$q = isset( $_POST['audity_question'] ) ? sanitize_textarea_field( wp_unslash( $_POST['audity_question'] ) ) : '';
		if ( strlen( $q ) < 10 ) {
			AUDITY_Core_Connect::flash( 'error', __( 'Write your question in a sentence (at least 10 characters).', 'audityourstore' ) );
			AUDITY_Core_Connect::back( 'audity-help' );
		}
		$q   = self::cut( $q, 2000 );
		$res = self::api(
			'POST',
			'',
			array(
				'action'   => 'help',
				'question' => $q,
			)
		);
		if ( ! $res['ok'] ) {
			AUDITY_Core_Connect::flash( 'error', $res['error'] );
			AUDITY_Core_Connect::back( 'audity-help' );
		}
		$d        = $res['data'];
		$articles = array();
		foreach ( isset( $d['articles'] ) && is_array( $d['articles'] ) ? $d['articles'] : array() as $a ) {
			$url = is_array( $a ) && isset( $a['url'] ) ? esc_url_raw( (string) $a['url'] ) : '';
			// Only our own help pages are ever linked.
			if ( '' === $url || 0 !== strpos( $url, AUDITY_API_BASE . '/' ) ) {
				continue;
			}
			$articles[] = array(
				'title' => isset( $a['title'] ) ? sanitize_text_field( (string) $a['title'] ) : $url,
				'url'   => $url,
			);
		}
		update_user_meta(
			get_current_user_id(),
			self::META,
			array(
				'q'        => $q,
				'help_id'  => isset( $d['helpId'] ) && self::is_id( (string) $d['helpId'] ) ? (string) $d['helpId'] : '',
				'answer'   => isset( $d['answer'] ) && is_string( $d['answer'] ) ? sanitize_textarea_field( $d['answer'] ) : '',
				'words'    => isset( $d['words'] ) ? sanitize_text_field( (string) $d['words'] ) : '',
				'articles' => $articles,
				'at'       => time(),
			)
		);
		AUDITY_Core_Connect::back( 'audity-help', array( 'asked' => '1' ) );
	}

	/**
	 * "Yes, thanks": the answer solved it; the question is forgotten here.
	 */
	public static function handle_clear() {
		AUDITY_Core_Connect::check_post( 'audity_support_clear' );
		check_admin_referer( 'audity_support_clear' ); // Same nonce, checked again with WordPress's own function so it is visible in this function.
		delete_user_meta( get_current_user_id(), self::META );
		AUDITY_Core_Connect::flash( 'success', __( 'Glad it helped.', 'audityourstore' ) );
		AUDITY_Core_Connect::back( 'audity-help' );
	}

	/**
	 * "Send to a person": a ticket after the answer, with an optional screenshot.
	 */
	public static function handle_open() {
		AUDITY_Core_Connect::check_post( 'audity_support_open' );
		check_admin_referer( 'audity_support_open' ); // Same nonce, checked again with WordPress's own function so it is visible in this function.
		$st = self::state();
		if ( ! AUDITY_Core_Settings::connected() || empty( $st['help_id'] ) ) {
			AUDITY_Core_Connect::flash( 'error', __( 'Ask your question first: we show the help articles and an answer. If they do not solve it, you can open a ticket.', 'audityourstore' ) );
			AUDITY_Core_Connect::back( 'audity-help' );
		}
		$subject = isset( $_POST['audity_subject'] ) ? sanitize_text_field( wp_unslash( $_POST['audity_subject'] ) ) : '';
		$body    = isset( $_POST['audity_body'] ) ? sanitize_textarea_field( wp_unslash( $_POST['audity_body'] ) ) : '';
		$shot    = self::uploaded_shot();
		if ( is_string( $shot ) ) {
			AUDITY_Core_Connect::flash( 'error', $shot );
			AUDITY_Core_Connect::back( 'audity-help', array( 'asked' => '1' ) );
		}
		$res = self::api(
			'POST',
			'',
			array(
				'action'   => 'open',
				'helpId'   => $st['help_id'],
				'subject'  => self::cut( $subject, 160 ),
				'body'     => self::cut( $body, 5000 ),
				'siteHost' => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
			)
		);
		if ( ! $res['ok'] ) {
			if ( 409 === $res['status'] ) {
				delete_user_meta( get_current_user_id(), self::META );
			}
			AUDITY_Core_Connect::flash( 'error', $res['error'] );
			AUDITY_Core_Connect::back( 'audity-help', array( 'asked' => '1' ) );
		}
		$id = isset( $res['data']['ticketId'] ) ? (string) $res['data']['ticketId'] : '';
		delete_user_meta( get_current_user_id(), self::META );
		$words = __( 'Sent. A person will answer, and we emailed you a copy.', 'audityourstore' );
		if ( is_array( $shot ) && self::is_id( $id ) ) {
			$up = self::api( 'POST', '/' . $id . '/screenshot', $shot['bytes'], $shot['type'] );
			if ( ! $up['ok'] ) {
				/* translators: %s: why the screenshot was not added, in plain words. */
				$words = sprintf( __( 'Sent. A person will answer. The screenshot was not added: %s', 'audityourstore' ), $up['error'] );
			}
		}
		AUDITY_Core_Connect::flash( 'success', $words );
		AUDITY_Core_Connect::back( 'audity-help', self::is_id( $id ) ? array( 'ticket' => $id ) : array() );
	}

	/**
	 * The screenshot of the ticket form: none (null), the picture (array), or why it cannot be sent (string).
	 *
	 * @return array|string|null
	 */
	private static function uploaded_shot() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce was checked in handle_open().
		if ( empty( $_FILES['audity_shot'] ) || ! is_array( $_FILES['audity_shot'] ) || ! isset( $_FILES['audity_shot']['error'], $_FILES['audity_shot']['tmp_name'], $_FILES['audity_shot']['size'], $_FILES['audity_shot']['name'] ) ) {
			return null;
		}
		$f = array_map( 'wp_unslash', $_FILES['audity_shot'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked below: upload error, size, real image type.
		if ( UPLOAD_ERR_NO_FILE === (int) $f['error'] ) {
			return null;
		}
		if ( UPLOAD_ERR_OK !== (int) $f['error'] || ! is_uploaded_file( (string) $f['tmp_name'] ) ) {
			return __( 'The screenshot did not upload. Try again, or send the ticket without it.', 'audityourstore' );
		}
		if ( (int) $f['size'] > self::SHOT_MAX ) {
			return __( 'Screenshots can be up to 3 MB.', 'audityourstore' );
		}
		$check = wp_check_filetype_and_ext(
			(string) $f['tmp_name'],
			sanitize_file_name( (string) $f['name'] ),
			array(
				'png'      => 'image/png',
				'jpg|jpeg' => 'image/jpeg',
				'webp'     => 'image/webp',
			)
		);
		if ( empty( $check['type'] ) || ! in_array( $check['type'], array( 'image/png', 'image/jpeg', 'image/webp' ), true ) ) {
			return __( 'Use a PNG, JPEG or WebP image.', 'audityourstore' );
		}
		$bytes = file_get_contents( (string) $f['tmp_name'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the uploaded file in PHP's temp folder, read once.
		if ( ! is_string( $bytes ) || '' === $bytes || strlen( $bytes ) > self::SHOT_MAX ) {
			return __( 'The screenshot did not upload. Try again, or send the ticket without it.', 'audityourstore' );
		}
		return array(
			'bytes' => $bytes,
			'type'  => $check['type'],
		);
	}

	/**
	 * A reply in one of your tickets.
	 */
	public static function handle_reply() {
		AUDITY_Core_Connect::check_post( 'audity_support_reply' );
		check_admin_referer( 'audity_support_reply' ); // Same nonce, checked again with WordPress's own function so it is visible in this function.
		$id   = isset( $_POST['audity_ticket'] ) ? sanitize_key( wp_unslash( $_POST['audity_ticket'] ) ) : '';
		$body = isset( $_POST['audity_body'] ) ? sanitize_textarea_field( wp_unslash( $_POST['audity_body'] ) ) : '';
		if ( ! self::is_id( $id ) ) {
			AUDITY_Core_Connect::back( 'audity-help' );
		}
		$res = self::api(
			'POST',
			'',
			array(
				'action' => 'reply',
				'id'     => $id,
				'body'   => self::cut( $body, 5000 ),
			)
		);
		AUDITY_Core_Connect::flash( $res['ok'] ? 'success' : 'error', $res['ok'] ? __( 'Reply sent.', 'audityourstore' ) : $res['error'] );
		AUDITY_Core_Connect::back( 'audity-help', array( 'ticket' => $id ) );
	}

	/**
	 * Close one of your tickets (solved).
	 */
	public static function handle_close() {
		AUDITY_Core_Connect::check_post( 'audity_support_close' );
		check_admin_referer( 'audity_support_close' ); // Same nonce, checked again with WordPress's own function so it is visible in this function.
		$id = isset( $_POST['audity_ticket'] ) ? sanitize_key( wp_unslash( $_POST['audity_ticket'] ) ) : '';
		if ( ! self::is_id( $id ) ) {
			AUDITY_Core_Connect::back( 'audity-help' );
		}
		$res = self::api(
			'POST',
			'',
			array(
				'action' => 'close',
				'id'     => $id,
			)
		);
		AUDITY_Core_Connect::flash( $res['ok'] ? 'success' : 'error', $res['ok'] ? __( 'Closed. Thank you.', 'audityourstore' ) : $res['error'] );
		AUDITY_Core_Connect::back( 'audity-help', array( 'ticket' => $id ) );
	}
}
