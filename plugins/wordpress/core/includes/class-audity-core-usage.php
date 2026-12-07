<?php
/**
 * Usage data (screens opened, buttons clicked, test milestones) sent to AuditYourStore to improve the plugin.
 *
 * - Nothing is recorded or sent before Connect: record() stops when the site is not connected.
 * - "Send usage data" in Settings: OFF by default (WordPress.org guidelines 7 and 9: opt-in only). Only the site
 *   owner's own tick in Settings turns it on; unticked = nothing is recorded or sent, and the waiting list is removed.
 * - Only names from a short list (a screen, a button, a milestone such as "test started"): never what was typed,
 *   never a page address, an email, an order or a visitor.
 * - Clicks are kept on this site first (an AJAX call to this site only), then sent in ONE request at most once a
 *   minute by WP-Cron (and with the hourly heartbeat). Documented in readme.txt "External services".
 *
 * @package AuditYourStore
 */

defined( 'ABSPATH' ) || exit;

/**
 * Usage data.
 */
class AUDITY_Core_Usage {

	const QUEUE = 'audity_core_usage_queue';
	const SENT  = 'audity_core_usage_sent_at';
	const HOOK  = 'audity_core_usage_flush';
	const MAX   = 50;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_ajax_audity_usage', array( __CLASS__, 'ajax_click' ) );
		add_action( self::HOOK, array( __CLASS__, 'flush' ) );
		add_action( 'audity_core_hourly_more', array( __CLASS__, 'flush' ) );
	}

	/**
	 * Is usage data on? Only after Connect, and only while the Settings switch is not off.
	 *
	 * @return bool
	 */
	public static function enabled() {
		return AUDITY_Core_Settings::connected() && 'on' === AUDITY_Core_Settings::get( 'usage' );
	}

	/**
	 * A plain name: lower case letters, digits and _ only, at most 40 characters.
	 *
	 * @param mixed $v Value.
	 * @return string
	 */
	public static function clean_name( $v ) {
		$v = is_string( $v ) ? strtolower( $v ) : '';
		return preg_match( '/^[a-z0-9_]{1,40}$/', $v ) ? $v : '';
	}

	/**
	 * Keeps one event on this site until the next send. Stops when usage data is off or the site is not connected.
	 *
	 * @param string $name  view | click | a milestone.
	 * @param array  $props Plain names only (screen, target, kind, code).
	 */
	public static function record( $name, array $props = array() ) {
		if ( ! self::enabled() ) {
			return;
		}
		$name = self::clean_name( $name );
		if ( '' === $name ) {
			return;
		}
		$clean = array();
		foreach ( array( 'screen', 'target', 'kind', 'code', 'plugin' ) as $k ) {
			if ( isset( $props[ $k ] ) ) {
				$v = self::clean_name( $props[ $k ] );
				if ( '' !== $v ) {
					$clean[ $k ] = $v;
				}
			}
		}
		$queue   = get_option( self::QUEUE, array() );
		$queue   = is_array( $queue ) ? $queue : array();
		$queue[] = array(
			'name'  => $name,
			'props' => $clean,
		);
		update_option( self::QUEUE, array_slice( $queue, -self::MAX ), false );
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::HOOK );
		}
	}

	/**
	 * A screen of the plugin was opened.
	 *
	 * @param string $screen Screen name.
	 */
	public static function view( $screen ) {
		self::record( 'view', array( 'screen' => $screen ) );
	}

	/**
	 * AJAX (this site only): a button was clicked. Nonce + capability first; nothing is sent from here.
	 */
	public static function ajax_click() {
		AUDITY_Core_Connect::check_ajax( 'audity_usage' );
		check_ajax_referer( 'audity_usage', 'nonce' ); // Same nonce, checked again with WordPress's own function so it is visible in this function.
		$target = isset( $_POST['target'] ) ? self::clean_name( sanitize_key( wp_unslash( $_POST['target'] ) ) ) : '';
		if ( '' !== $target ) {
			self::record( 'click', array( 'target' => $target ) );
		}
		wp_send_json_success();
	}

	/**
	 * Sends the waiting events in one request (WP-Cron), at most once a minute. A refused or failed send keeps them
	 * for the next run (up to 50); a send while usage data is off removes them instead.
	 */
	public static function flush() {
		if ( ! self::enabled() ) {
			self::forget();
			return;
		}
		$queue = get_option( self::QUEUE, array() );
		if ( ! is_array( $queue ) || ! $queue ) {
			return;
		}
		$last = (int) get_option( self::SENT, 0 );
		if ( time() - $last < MINUTE_IN_SECONDS ) {
			if ( ! wp_next_scheduled( self::HOOK ) ) {
				wp_schedule_single_event( $last + MINUTE_IN_SECONDS + 5, self::HOOK );
			}
			return;
		}
		update_option( self::SENT, time(), false );
		$events = array();
		foreach ( array_slice( $queue, 0, self::MAX ) as $e ) {
			if ( is_array( $e ) && isset( $e['name'] ) ) {
				$events[] = array(
					'name'  => (string) $e['name'],
					'props' => (object) ( isset( $e['props'] ) && is_array( $e['props'] ) ? $e['props'] : array() ),
				);
			}
		}
		$res = AUDITY_Core_Api::request(
			'POST',
			'/usage',
			array(
				'version' => AUDITY_CORE_VERSION,
				'events'  => $events,
			)
		);
		if ( $res['ok'] || ( $res['status'] >= 400 && $res['status'] < 500 && 429 !== $res['status'] ) ) {
			delete_option( self::QUEUE ); // Sent (or refused for good): never sent twice.
		}
	}

	/**
	 * Removes everything waiting (usage data switched off, disconnect, uninstall).
	 */
	public static function forget() {
		delete_option( self::QUEUE );
		delete_option( self::SENT );
		wp_clear_scheduled_hook( self::HOOK );
	}
}
