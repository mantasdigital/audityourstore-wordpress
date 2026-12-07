<?php
/**
 * Clean-up when a plugin of ours is DELETED (called from its uninstall.php). When the other AuditYourStore plugin
 * is still installed, everything is kept for it. Otherwise: the site is disconnected at AuditYourStore (the key is
 * switched off) and every option, cached answer, scheduled task and user setting of the plugin is removed.
 *
 * @package AuditYourStore
 */

defined( 'ABSPATH' ) || exit;
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// Bulk delete of both plugins loads both copies of this file in one request: declare the function once.
if ( ! function_exists( 'audity_core_uninstall' ) ) {
	/**
	 * Removes everything, unless the other plugin is still installed.
	 *
	 * Both plugins carry this file, and deleting both at once (bulk delete) loads both copies in ONE request, after the
	 * first plugin's folder is already gone: so the function is declared once, and every file it loads comes from the
	 * folder of the plugin being deleted now ($core_dir), never from the folder of whichever copy was loaded first.
	 *
	 * @param string $other_basename The other plugin's main file (folder/file.php).
	 * @param string $core_dir       The includes/core folder of the plugin being deleted now.
	 */
	function audity_core_uninstall( $other_basename, $core_dir ) {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		// A bulk delete of both plugins runs both uninstalls in one request, and WordPress caches the plugin list
		// for that request: without this the second uninstall still sees the first plugin and keeps everything.
		if ( function_exists( 'wp_clean_plugins_cache' ) ) {
			wp_clean_plugins_cache( false );
		}
		$installed = get_plugins();
		if ( isset( $installed[ $other_basename ] ) ) {
			return; // The other plugin keeps using the connection and the settings.
		}
		if ( ! defined( 'AUDITY_CORE_VERSION' ) ) {
			define( 'AUDITY_CORE_VERSION', '1.0.0' );
		}
		if ( ! defined( 'AUDITY_API_BASE' ) ) {
			define( 'AUDITY_API_BASE', 'https://ai.audityourstore.com' );
		}
		if ( ! class_exists( 'AUDITY_Core_Settings' ) ) {
			require_once $core_dir . '/includes/class-audity-core-settings.php';
		}
		if ( ! class_exists( 'AUDITY_Core_Copy' ) ) {
			require_once $core_dir . '/includes/class-audity-core-copy.php';
		}
		if ( ! class_exists( 'AUDITY_Core_Api' ) ) {
			require_once $core_dir . '/includes/class-audity-core-api.php';
		}
		if ( AUDITY_Core_Settings::connected() ) {
			// Tells AuditYourStore the plugin was deleted: the key stops working (documented in the readme).
			AUDITY_Core_Api::request(
				'POST',
				'/ping',
				array(
					'event'   => 'uninstalled',
					'version' => AUDITY_CORE_VERSION,
				)
			);
		}
		AUDITY_Core_Settings::wipe();
		delete_option( 'audity_core_just_activated' );
		delete_option( 'audity_core_migrated' );
		// Copies (6 Dec d): our list of copies and the styles layer go with the plugin (published page text stays: it is
		// the site's own content now; a draft copy that was never published stays as a draft the owner can delete).
		delete_option( 'audity_copies' );
		delete_option( 'audity_css_versions' );
		delete_transient( 'audity_cache_allowance' );
		delete_metadata( 'user', 0, 'audity_core_notices', '', true );
		delete_metadata( 'user', 0, 'audity_core_support', '', true ); // Help: the last question per user.
		global $wpdb;
		// Cached pictures of the audit (transients named audity_shot_<hash>).
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_transient_audity_shot_' ) . '%', $wpdb->esc_like( '_transient_timeout_audity_shot_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one-time clean-up on uninstall.
	}
}
