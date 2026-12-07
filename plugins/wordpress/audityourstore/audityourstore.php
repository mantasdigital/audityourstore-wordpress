<?php
/**
 * Plugin Name:       AuditYourStore
 * Plugin URI:        https://ai.audityourstore.com/plugins?p=wordpress
 * Description:       A free audit of your site, the points to fix, previews and A/B tests for WordPress and WooCommerce, all in your WordPress admin.
 * Version:           1.0.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            AuditYourStore
 * Author URI:        https://ai.audityourstore.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       audityourstore
 *
 * @package AuditYourStore
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/includes/core/registry.php';

add_action(
	'plugins_loaded',
	function () {
		audity_core_register( '1.0.0', __DIR__ . '/includes/core/load.php', 'all', __FILE__ );
	},
	-10
);

add_action(
	'audity_core_loaded',
	function () {
		require_once __DIR__ . '/bundle/class-audity-bundle.php';
		require_once __DIR__ . '/bundle/class-audity-staging.php';
		AUDITY_Bundle::init();
		AUDITY_Staging::init();
	}
);

register_activation_hook(
	__FILE__,
	function () {
		add_option( 'audity_core_just_activated', 1, '', false );
	}
);

register_deactivation_hook(
	__FILE__,
	function () {
		if ( function_exists( 'audity_core_on_deactivate' ) ) {
			audity_core_on_deactivate( 'all' );
		}
	}
);

// WooCommerce: works with its order tables (HPOS); orders are read through the WooCommerce order object only.
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);
