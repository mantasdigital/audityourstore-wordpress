<?php
/**
 * "Where your visitors leak out" on Home (both plugins): the store's conversion funnel from its connected data
 * (Google Analytics 4, the orders this plugin counts, A/B tests, Clarity / Hotjar), drawn by assets/funnel.js. That
 * script is bundled in the plugin (built from the service's own drawing code; no remote code). The numbers come from
 * the service with the plugin key (GET /api/v1/plugin/funnel, read only), cached 6 hours. Nothing before Connect.
 *
 * @package AuditYourStore
 */

defined( 'ABSPATH' ) || exit;

/**
 * The funnel card.
 */
class AUDITY_Core_Funnel {

	const CACHE = 'audity_core_funnel';

	/**
	 * The service's answer (cached), or null before Connect or when it could not be read.
	 *
	 * @return array|null
	 */
	public static function data() {
		if ( ! AUDITY_Core_Settings::connected() ) {
			return null;
		}
		$res = AUDITY_Core_Api::cached( self::CACHE, '/funnel', 6 * HOUR_IN_SECONDS );
		return ( $res['ok'] && is_array( $res['data'] ) ) ? $res['data'] : null;
	}

	/**
	 * The Clarity / Hotjar history for Settings ("Collecting since 3 Dec: 12 of 30 days" + where "Add older Clarity
	 * data" goes), from the same cached answer. Only an https link on the service is kept.
	 *
	 * @return array|null { clarity: string, hotjar: string, addOlder: string }
	 */
	public static function history() {
		$data = self::data();
		if ( null === $data || ! isset( $data['history'] ) || ! is_array( $data['history'] ) ) {
			return null;
		}
		$h    = $data['history'];
		$link = isset( $h['addOlder'] ) && is_string( $h['addOlder'] ) ? $h['addOlder'] : '';
		if ( 0 !== strpos( $link, AUDITY_API_BASE . '/' ) ) {
			$link = AUDITY_API_BASE . '/dashboard/integrations/history';
		}
		return array(
			'clarity'  => isset( $h['clarity'] ) && is_string( $h['clarity'] ) ? $h['clarity'] : '',
			'hotjar'   => isset( $h['hotjar'] ) && is_string( $h['hotjar'] ) ? $h['hotjar'] : '',
			'addOlder' => $link,
		);
	}

	/**
	 * Prints the card. The numbers reach the script as JSON (never as markup); the script escapes every text.
	 *
	 * @param array $st Home state.
	 */
	public static function card( $st ) {
		if ( ! isset( $st['status'] ) || 'connected' !== $st['status'] ) {
			return;
		}
		$data = self::data();
		if ( null === $data ) {
			return;
		}
		wp_enqueue_script( 'audity-funnel', AUDITY_CORE_URL . 'assets/funnel.js', array(), AUDITY_CORE_VERSION, true );
		$json = wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
		wp_add_inline_script( 'audity-funnel', 'window.AudityFunnel&&window.AudityFunnel.render(document.getElementById("audity-funnel"),' . $json . ',{storageKey:"audity_funnel_ask"});' );
		echo '<section class="audity-card" aria-labelledby="audity-funnel-title">';
		echo '<h2 id="audity-funnel-title">' . esc_html__( 'Where your visitors leak out', 'audityourstore' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Your real visitors, step by step, from your connected data.', 'audityourstore' ) . '</p>';
		echo '<div id="audity-funnel" data-audity-funnel><noscript>' . esc_html__( 'Turn on JavaScript to see your funnel.', 'audityourstore' ) . '</noscript></div>';
		echo '</section>';
	}
}
