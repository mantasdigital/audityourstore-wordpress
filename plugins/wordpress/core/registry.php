<?php
/**
 * The shared core registry ("the highest version loads once").
 *
 * Both AuditYourStore plugins (the all-in-one plugin and the A/B Testing plugin) ship the same core in
 * includes/core. Each plugin registers its copy here on plugins_loaded (priority -10). On priority 0 only the
 * copy with the highest version is loaded, once. So with both plugins active there is one menu, one script tag on
 * the site and one WooCommerce order hook.
 *
 * @package AuditYourStore
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'audity_core_register' ) ) {
	/**
	 * Registers one copy of the core.
	 *
	 * @param string $version Core version of this copy.
	 * @param string $loader  Absolute path of its load.php.
	 * @param string $owner   'all' (the all-in-one plugin) or 'ab' (the A/B Testing plugin).
	 * @param string $file    The main file of the plugin that ships this copy.
	 */
	function audity_core_register( $version, $loader, $owner, $file ) {
		if ( ! isset( $GLOBALS['audity_core_registry'] ) || ! is_array( $GLOBALS['audity_core_registry'] ) ) {
			$GLOBALS['audity_core_registry'] = array(
				'copies' => array(),
				'owners' => array(),
			);
		}
		$GLOBALS['audity_core_registry']['copies'][]       = array(
			'version' => (string) $version,
			'loader'  => (string) $loader,
		);
		$GLOBALS['audity_core_registry']['owners'][ $owner ] = (string) $file;
	}

	/**
	 * Loads the highest registered core version, once.
	 */
	function audity_core_load_highest() {
		if ( defined( 'AUDITY_CORE_LOADED' ) || empty( $GLOBALS['audity_core_registry']['copies'] ) ) {
			return;
		}
		$best = null;
		foreach ( $GLOBALS['audity_core_registry']['copies'] as $copy ) {
			if ( null === $best || version_compare( $copy['version'], $best['version'], '>' ) ) {
				$best = $copy;
			}
		}
		$owners = $GLOBALS['audity_core_registry']['owners'];
		define( 'AUDITY_CORE_LOADED', $best['version'] );
		// The all-in-one plugin owns the menu when it is active.
		define( 'AUDITY_CORE_OWNER', isset( $owners['all'] ) ? 'all' : 'ab' );
		require_once $best['loader'];
	}

	add_action( 'plugins_loaded', 'audity_core_load_highest', 0 );
}
