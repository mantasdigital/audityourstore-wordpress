<?php
/**
 * Site check: before the free audit, AuditYourStore proves that this plugin really runs on the site it audits.
 * The plugin asks the service for a one-time code (10 minutes) and keeps it here; the service then opens
 * /wp-json/audityourstore/v1/proof on the site and expects that same code. The route only ever answers the code
 * the plugin stored itself (it never repeats anything sent to it), and nothing at all when no check is running.
 *
 * @package AuditYourStore
 */

defined( 'ABSPATH' ) || exit;

/**
 * Site proof.
 */
class AUDITY_Core_Proof {

	const TRANSIENT = 'audity_proof_challenge';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'route' ) );
	}

	/**
	 * The public route the service reads.
	 */
	public static function route() {
		register_rest_route(
			'audityourstore/v1',
			'/proof',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'answer' ),
				// Public on purpose: our server reads it. It shows a one-time code only while a check runs.
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * The answer: the stored code, or 404.
	 *
	 * @return WP_REST_Response
	 */
	public static function answer() {
		$code = get_transient( self::TRANSIENT );
		$res  = is_string( $code ) && preg_match( '/^[A-Za-z0-9_-]{32}$/', $code )
			? new WP_REST_Response( array( 'proof' => $code ), 200 )
			: new WP_REST_Response( array( 'code' => 'none' ), 404 );
		$res->header( 'Cache-Control', 'no-store, max-age=0' );
		$res->header( 'X-LiteSpeed-Cache-Control', 'no-cache' );
		return $res;
	}

	/**
	 * Runs the whole check: get a code, keep it, ask the service to read it from the site.
	 *
	 * @return array { ok: bool, words: string }
	 */
	public static function run() {
		$start = AUDITY_Core_Api::request( 'POST', '/site-proof', array( 'step' => 'start' ) );
		if ( ! $start['ok'] || empty( $start['data']['challenge'] ) || ! preg_match( '/^[A-Za-z0-9_-]{32}$/', (string) $start['data']['challenge'] ) ) {
			return array(
				'ok'    => false,
				'words' => $start['ok'] ? AUDITY_Core_Copy::words( 'try_again' ) : $start['error'],
			);
		}
		set_transient( self::TRANSIENT, (string) $start['data']['challenge'], 10 * MINUTE_IN_SECONDS );
		$check = AUDITY_Core_Api::request( 'POST', '/site-proof', array( 'step' => 'check' ) );
		delete_transient( self::TRANSIENT );
		if ( $check['ok'] && ! empty( $check['data']['proven'] ) ) {
			AUDITY_Core_Settings::update(
				array(
					'proof' => array(
						'ok' => true,
						'at' => time(),
					),
				)
			);
			return array(
				'ok'    => true,
				'words' => '',
			);
		}
		$words = $check['ok'] && ! empty( $check['data']['message'] ) && is_string( $check['data']['message'] ) && strlen( $check['data']['message'] ) < 300
			? $check['data']['message']
			: ( $check['ok'] ? __( 'Your site did not answer our check. Make sure the plugin is active and your site is public, then try again.', 'audityourstore' ) : $check['error'] );
		AUDITY_Core_Settings::update(
			array(
				'proof' => array(
					'ok'    => false,
					'at'    => time(),
					'code'  => isset( $check['data']['code'] ) ? sanitize_key( (string) $check['data']['code'] ) : 'error',
					'words' => $words,
				),
			)
		);
		return array(
			'ok'    => false,
			'words' => $words,
		);
	}
}
