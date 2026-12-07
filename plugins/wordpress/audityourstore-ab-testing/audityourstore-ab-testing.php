<?php
/**
 * Plugin Name:       AuditYourStore A/B Testing
 * Plugin URI:        https://ai.audityourstore.com/plugins?p=wordpress
 * Description:       A/B tests for WordPress and WooCommerce that count real orders, sign-ups and bookings. Pick a part of a page, change it for half your visitors, see which version wins.
 * Version:           1.0.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            AuditYourStore
 * Author URI:        https://ai.audityourstore.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       audityourstore-ab-testing
 *
 * @package AuditYourStoreABTesting
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/includes/core/registry.php';

// The shared core: when the AuditYourStore plugin is also active, ONE copy loads and the A/B screens live inside
// its menu; tests keep running either way.
add_action(
	'plugins_loaded',
	function () {
		audity_core_register( '1.0.0', __DIR__ . '/includes/core/load.php', 'ab', __FILE__ );
	},
	-10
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
			audity_core_on_deactivate( 'ab' );
		}
	}
);

add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);
