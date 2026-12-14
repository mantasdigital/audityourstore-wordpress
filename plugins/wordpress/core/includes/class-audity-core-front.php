<?php
/**
 * The site's front end. The test script (our documented service script, /api/hab/s.js) is printed ONCE, and only
 * while a test is running or a winner is kept for everyone. A preview link (?ays_preview=...) prints the preview script instead and is never cached.
 * The element picker runs only for a signed-in admin who opened it from our Tests screen.
 *
 * @package AuditYourStore
 */

defined( 'ABSPATH' ) || exit;

/**
 * Front-end output.
 */
class AUDITY_Core_Front {

	/**
	 * Printed already on this request (two plugins, two hooks: still one tag).
	 *
	 * @var bool
	 */
	private static $printed = false;

	/**
	 * Hooks.
	 */
	public static function init() {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		add_action( 'init', array( __CLASS__, 'early' ), 1 );
		add_action( 'wp_head', array( __CLASS__, 'print_script' ), 1 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'picker' ) );
	}

	/**
	 * The preview token of this request, or ''.
	 *
	 * @return string
	 */
	public static function preview_token() {
		// Read only: a public preview link, checked by format. Nothing is saved from it.
		$t = isset( $_GET['ays_preview'] ) ? sanitize_text_field( wp_unslash( $_GET['ays_preview'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public preview link, read only.
		return preg_match( '/^[A-Za-z0-9_-]{32}$/', $t ) ? $t : '';
	}

	/**
	 * Before anything is sent: preview requests are made uncacheable; the allowed cache exclusions are added.
	 */
	public static function early() {
		if ( ! AUDITY_Core_Settings::connected() ) {
			return;
		}
		if ( '' !== self::preview_token() || self::picking() ) {
			AUDITY_Core_Cache::no_cache_this_request();
		}
		AUDITY_Core_Cache::register_exclusions();
	}

	/**
	 * Should the script be printed on this page?
	 *
	 * @return bool
	 */
	public static function should_print() {
		if ( ! AUDITY_Core_Settings::connected() || is_feed() || is_robots() || is_trackback() || is_embed() ) {
			return false;
		}
		if ( function_exists( 'is_customize_preview' ) && is_customize_preview() ) {
			return false;
		}
		return (bool) AUDITY_Core_Settings::get( 'live' ) && '' !== (string) AUDITY_Core_Settings::get( 'snippet_src' );
	}

	/**
	 * Prints the one script tag (or the preview hand-over), once.
	 */
	public static function print_script() {
		if ( self::$printed || ! AUDITY_Core_Settings::connected() || self::picking() ) {
			return;
		}
		$token = self::preview_token();
		if ( '' !== $token ) {
			self::$printed = true;
			// The preview script of one version, bound to this browser (its id is kept by the test script in
			// localStorage "hab_a" under "_b"). Never counted. Printed INSTEAD of the test script.
			$src = esc_url_raw( AUDITY_API_BASE . '/api/hab/p.js' );
			$js  = '(function(){var a={},b;try{a=JSON.parse(localStorage.getItem("hab_a")||"{}")||{}}catch(e){}b=a._b;'
				. 'if(!b||!/^[a-z0-9]{4,24}$/.test(b)){b=Math.random().toString(36).slice(2,12);a._b=b;try{localStorage.setItem("hab_a",JSON.stringify(a))}catch(e){}}'
				. 'window.aysABp=1;var s=document.createElement("script");s.src=' . wp_json_encode( $src ) . '+"?t="+' . wp_json_encode( $token ) . '+"&b="+b;document.head.appendChild(s)})();';
			wp_print_inline_script_tag( $js, array( 'id' => 'audity-ab-preview' ) );
			return;
		}
		if ( ! self::should_print() ) {
			return;
		}
		self::$printed = true;
		wp_print_script_tag(
			array_merge(
				array(
					'src' => esc_url( (string) AUDITY_Core_Settings::get( 'snippet_src' ) ),
					'id'  => 'audity-ab-js',
				),
				AUDITY_Core_Cache::tag_attributes()
			)
		);
	}

	/**
	 * Is this request the element picker, opened by an admin from our Tests screen?
	 *
	 * @return bool
	 */
	public static function picking() {
		if ( ! isset( $_GET['audity_pick'] ) || ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
			return false;
		}
		return (bool) wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['audity_pick'] ) ), 'audity_pick' );
	}

	/**
	 * The element picker (local file, only for the admin who opened it).
	 */
	public static function picker() {
		if ( ! self::picking() ) {
			return;
		}
		wp_enqueue_script( 'audity-picker', AUDITY_CORE_URL . 'assets/picker.js', array(), AUDITY_CORE_VERSION, true );
		wp_localize_script(
			'audity-picker',
			'audityPicker',
			array(
				'adminOrigin' => untrailingslashit( (string) wp_parse_url( admin_url(), PHP_URL_SCHEME ) . '://' . (string) wp_parse_url( admin_url(), PHP_URL_HOST ) . ( wp_parse_url( admin_url(), PHP_URL_PORT ) ? ':' . wp_parse_url( admin_url(), PHP_URL_PORT ) : '' ) ),
				'hint'        => __( 'Click the part of the page you want to test. Press Esc to stop.', 'audityourstore' ),
				'picked'      => __( 'Picked. You can close this tab.', 'audityourstore' ),
			)
		);
	}
}
