<?php
/**
 * Connect: the sign-up form, the email confirm (we ask the service every few seconds whether the link in the email
 * was confirmed), the lifecycle pings and the hourly heartbeat. No call is made before the form is submitted.
 *
 * @package AuditYourStore
 */

defined( 'ABSPATH' ) || exit;

/**
 * Connect flow.
 */
class AUDITY_Core_Connect {

	const BASENAME_ALL = 'audityourstore/audityourstore.php';
	const BASENAME_AB  = 'audityourstore-ab-testing/audityourstore-ab-testing.php';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_audity_connect', array( __CLASS__, 'handle_connect' ) );
		add_action( 'admin_post_audity_check_email', array( __CLASS__, 'handle_check_email' ) );
		add_action( 'admin_post_audity_restart_connect', array( __CLASS__, 'handle_restart' ) );
		add_action( 'admin_post_audity_disconnect', array( __CLASS__, 'handle_disconnect' ) );
		add_action( 'wp_ajax_audity_poll_connect', array( __CLASS__, 'ajax_poll' ) );
		add_action( 'audity_core_hourly', array( __CLASS__, 'hourly' ) );
		add_action( 'admin_init', array( __CLASS__, 'after_activation' ) );
	}

	/**
	 * Nonce + capability check for a form post. Stops the request when either fails.
	 *
	 * @param string $action Nonce action.
	 */
	public static function check_post( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( AUDITY_Core_Copy::words( 'no_permission' ) ), '', array( 'response' => 403 ) );
		}
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), $action ) ) {
			wp_die( esc_html( AUDITY_Core_Copy::words( 'expired_form' ) ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * Nonce + capability check for an AJAX call. Answers with an error when either fails.
	 *
	 * @param string $action Nonce action.
	 */
	public static function check_ajax( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => AUDITY_Core_Copy::words( 'no_permission' ) ), 403 );
		}
		if ( ! check_ajax_referer( $action, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => AUDITY_Core_Copy::words( 'expired_form' ) ), 403 );
		}
	}

	/**
	 * A one-time message for the next screen of this user.
	 *
	 * @param string $type success | error | info.
	 * @param string $text Plain words.
	 */
	public static function flash( $type, $text ) {
		set_transient(
			'audity_flash_' . get_current_user_id(),
			array(
				'type' => $type,
				'text' => $text,
			),
			MINUTE_IN_SECONDS * 5
		);
	}

	/**
	 * Back to one of our screens (the link carries the screen nonce, so its query args are kept).
	 *
	 * @param string $page  Screen slug.
	 * @param array  $query More query args.
	 */
	public static function back( $page, $query = array() ) {
		wp_safe_redirect( AUDITY_Core_Admin::screen_url( $page, $query ) );
		exit;
	}

	/**
	 * The plugin the person connects with: the all-in-one plugin when it is active.
	 *
	 * @return string all | ab
	 */
	public static function plugin_kind() {
		return defined( 'AUDITY_CORE_OWNER' ) && 'all' === AUDITY_CORE_OWNER ? 'all' : 'ab';
	}

	/**
	 * Connect form submitted: sign up with the email (nothing was sent before this).
	 */
	public static function handle_connect() {
		self::check_post( 'audity_connect' );
		check_admin_referer( 'audity_connect' ); // Same nonce, checked again with WordPress's own function so it is visible in this function.
		$email = isset( $_POST['audity_email'] ) ? sanitize_email( wp_unslash( $_POST['audity_email'] ) ) : '';
		if ( ! is_email( $email ) ) {
			self::flash( 'error', __( 'Enter your email address.', 'audityourstore' ) );
			self::back( 'audity-home' );
		}
		if ( empty( $_POST['audity_terms'] ) ) {
			self::flash( 'error', __( 'Please accept the Terms and the Privacy Policy to continue.', 'audityourstore' ) );
			self::back( 'audity-home' );
		}
		$marketing = ! empty( $_POST['audity_marketing'] );
		$cache_ok  = array();
		if ( isset( $_POST['audity_cache'] ) && is_array( $_POST['audity_cache'] ) ) {
			$found = array_keys( AUDITY_Core_Cache::detected() );
			foreach ( array_map( 'sanitize_key', wp_unslash( $_POST['audity_cache'] ) ) as $id ) {
				if ( in_array( $id, $found, true ) ) {
					$cache_ok[] = $id;
				}
			}
		}
		$res = AUDITY_Core_Api::request(
			'POST',
			'/signup',
			array(
				'email'         => $email,
				'siteUrl'       => home_url( '/' ),
				'platform'      => 'wordpress',
				'plugin'        => self::plugin_kind(),
				'termsAccepted' => true,
				'marketing'     => $marketing,
				'siteName'      => wp_strip_all_tags( get_bloginfo( 'name' ) ),
				'timezone'      => wp_timezone_string(),
				'version'       => AUDITY_CORE_VERSION,
			),
			false
		);
		if ( ! $res['ok'] || empty( $res['data']['signupId'] ) || empty( $res['data']['pollSecret'] ) ) {
			self::flash( 'error', $res['ok'] ? AUDITY_Core_Copy::words( 'try_again' ) : $res['error'] );
			self::back( 'audity-home' );
		}
		AUDITY_Core_Settings::update(
			array(
				'email'       => $email,
				'status'      => 'waiting',
				'signup_id'   => sanitize_text_field( (string) $res['data']['signupId'] ),
				'poll_secret' => AUDITY_Core_Settings::encrypt( (string) $res['data']['pollSecret'] ),
				'signup_at'   => time(),
				'terms_at'    => time(),
				'marketing'   => $marketing,
				'cache_ok'    => $cache_ok,
			)
		);
		AUDITY_Core_Settings::activity( __( 'Connect started: confirm email sent', 'audityourstore' ), 'audity-home' );
		self::back( 'audity-home' );
	}

	/**
	 * Asks the service once whether the email was confirmed; on yes, keeps the key.
	 *
	 * @return string waiting | expired | connected | error
	 */
	public static function poll() {
		$s = AUDITY_Core_Settings::all();
		if ( 'connected' === $s['status'] ) {
			return 'connected';
		}
		if ( 'waiting' !== $s['status'] ) {
			return (string) $s['status'];
		}
		$res = AUDITY_Core_Api::request(
			'POST',
			'/signup/status',
			array(
				'signupId'   => $s['signup_id'],
				'pollSecret' => AUDITY_Core_Settings::decrypt( $s['poll_secret'] ),
			),
			false
		);
		if ( ! $res['ok'] ) {
			if ( 410 === $res['status'] || 404 === $res['status'] ) {
				AUDITY_Core_Settings::update( array( 'status' => 'expired' ) );
				return 'expired';
			}
			return 'error';
		}
		$d = $res['data'];
		if ( isset( $d['status'] ) && 'connected' === $d['status'] && ! empty( $d['key'] ) && preg_match( '/^aysp_[A-Za-z0-9_-]{32}$/', (string) $d['key'] ) ) {
			AUDITY_Core_Settings::update(
				array(
					'status'       => 'connected',
					'key'          => AUDITY_Core_Settings::encrypt( (string) $d['key'] ),
					'site_id'      => isset( $d['siteId'] ) ? sanitize_text_field( (string) $d['siteId'] ) : '',
					'connected_at' => time(),
					'poll_secret'  => '',
				)
			);
			if ( ! wp_next_scheduled( 'audity_core_hourly' ) ) {
				wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'audity_core_hourly' );
			}
			self::ping( 'activated' );
			AUDITY_Core_Api::me( true );
			AUDITY_Core_Settings::activity( __( 'Email confirmed: your site is connected', 'audityourstore' ), 'audity-home' );
			return 'connected';
		}
		if ( isset( $d['status'] ) && 'expired' === $d['status'] ) {
			AUDITY_Core_Settings::update( array( 'status' => 'expired' ) );
			return 'expired';
		}
		return 'waiting';
	}

	/**
	 * AJAX: has the email been confirmed yet?
	 */
	public static function ajax_poll() {
		self::check_ajax( 'audity_poll_connect' );
		check_ajax_referer( 'audity_poll_connect', 'nonce' ); // Same nonce, checked again with WordPress's own function so it is visible in this function.
		wp_send_json_success( array( 'status' => self::poll() ) );
	}

	/**
	 * Form (no-JS): "I clicked Confirm".
	 */
	public static function handle_check_email() {
		self::check_post( 'audity_check_email' );
		check_admin_referer( 'audity_check_email' ); // Same nonce, checked again with WordPress's own function so it is visible in this function.
		$st = self::poll();
		if ( 'waiting' === $st ) {
			self::flash( 'info', __( 'Not confirmed yet. Open the email from AuditYourStore and press Confirm.', 'audityourstore' ) );
		} elseif ( 'error' === $st ) {
			self::flash( 'error', AUDITY_Core_Copy::words( 'unreachable' ) );
		}
		self::back( 'audity-home' );
	}

	/**
	 * Change the email or start again (nothing is kept from the old sign-up).
	 */
	public static function handle_restart() {
		self::check_post( 'audity_restart_connect' );
		check_admin_referer( 'audity_restart_connect' ); // Same nonce, checked again with WordPress's own function so it is visible in this function.
		if ( 'connected' !== AUDITY_Core_Settings::get( 'status' ) ) {
			AUDITY_Core_Settings::update(
				array(
					'status'      => 'none',
					'signup_id'   => '',
					'poll_secret' => '',
				)
			);
		}
		self::back( 'audity-home' );
	}

	/**
	 * Disconnect this site: the key is switched off at AuditYourStore and removed here. Tests stop showing on the
	 * site at once (the script is no longer printed).
	 */
	public static function handle_disconnect() {
		self::check_post( 'audity_disconnect' );
		check_admin_referer( 'audity_disconnect' ); // Same nonce, checked again with WordPress's own function so it is visible in this function.
		if ( AUDITY_Core_Settings::connected() ) {
			self::ping( 'uninstalled' );
		}
		AUDITY_Core_Settings::wipe();
		self::flash( 'success', __( 'Disconnected. Nothing of AuditYourStore runs on your site now.', 'audityourstore' ) );
		self::back( 'audity-home' );
	}

	/**
	 * Lifecycle ping (documented in the readme: heartbeat, activated, deactivated, uninstalled).
	 *
	 * @param string $event Event.
	 */
	public static function ping( $event ) {
		if ( ! AUDITY_Core_Settings::connected() ) {
			return;
		}
		AUDITY_Core_Api::request(
			'POST',
			'/ping',
			array(
				'event'    => $event,
				'version'  => AUDITY_CORE_VERSION,
				'timezone' => wp_timezone_string(),
			)
		);
	}

	/**
	 * Hourly: heartbeat, then refresh what the site shows (is a test running?).
	 */
	public static function hourly() {
		if ( ! AUDITY_Core_Settings::connected() ) {
			wp_clear_scheduled_hook( 'audity_core_hourly' );
			return;
		}
		self::ping( 'heartbeat' );
		AUDITY_Core_Api::me( true );
		do_action( 'audity_core_hourly_more' );
	}

	/**
	 * After a plugin of ours was activated again on a connected site: say so once and restart the heartbeat.
	 */
	public static function after_activation() {
		if ( ! get_option( 'audity_core_just_activated' ) ) {
			return;
		}
		delete_option( 'audity_core_just_activated' );
		if ( AUDITY_Core_Settings::connected() ) {
			if ( ! wp_next_scheduled( 'audity_core_hourly' ) ) {
				wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'audity_core_hourly' );
			}
			self::ping( 'activated' );
		}
	}

	/**
	 * Is the other plugin of ours still active? (Then the core keeps running and nothing stops.)
	 *
	 * @param string $leaving all | ab: the plugin being deactivated.
	 * @return bool
	 */
	public static function other_active( $leaving ) {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return is_plugin_active( 'all' === $leaving ? self::BASENAME_AB : self::BASENAME_ALL );
	}
}

/**
 * Deactivation of one of our plugins (called by its register_deactivation_hook).
 *
 * @param string $leaving all | ab.
 */
function audity_core_on_deactivate( $leaving ) {
	if ( AUDITY_Core_Connect::other_active( $leaving ) ) {
		return; // The other plugin keeps everything running.
	}
	AUDITY_Core_Connect::ping( 'deactivated' );
	AUDITY_Core_Settings::update( array( 'live' => false ) );
	wp_clear_scheduled_hook( 'audity_core_hourly' );
}
