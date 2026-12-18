<?php
/**
 * One-time move from the names used before WordPress.org review (prefix "ays", which is shorter than the 4 characters
 * WordPress.org asks for) to the "audity" names. Without it a site that installed an earlier zip from our website
 * would lose its connection, and its running tests would stop. Runs once per site, then never again.
 *
 * @package AuditYourStore
 */

defined( 'ABSPATH' ) || exit;

/**
 * Moves stored settings and marks from the old names to the new ones.
 */
class AUDITY_Core_Migrate {

	const DONE = 'audity_core_migrated';

	/**
	 * Hooks the move and the redirect for old screen links.
	 */
	public static function init() {
		self::run();
		add_action( 'wp_admin_page_not_found', array( __CLASS__, 'old_screen_links' ) ); // WordPress 7.2+.
		add_action( 'admin_page_access_denied', array( __CLASS__, 'old_screen_links' ) ); // Before 7.2.
	}

	/**
	 * The move itself. Settings keep their values; "Send usage data" becomes off unless it was ticked on (it is opt-in).
	 */
	public static function run() {
		if ( get_option( self::DONE ) ) {
			return;
		}
		update_option( self::DONE, '1', true );
		$options = array(
			'ays_core_settings' => 'audity_core_settings',
			'ays_core_activity' => 'audity_core_activity',
			'ays_copies'        => 'audity_copies',
			'ays_css_versions'  => 'audity_css_versions',
		);
		foreach ( $options as $old => $new ) {
			$value = get_option( $old, null );
			if ( null !== $value && null === get_option( $new, null ) ) {
				update_option( $new, $value, false );
			}
			delete_option( $old );
		}
		// Old usage data waiting to be sent is dropped: usage data is now off until the owner ticks it.
		foreach ( array( 'ays_core_usage_queue', 'ays_core_usage_sent_at', 'ays_core_just_activated' ) as $old ) {
			delete_option( $old );
		}
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- one-time rename of our own meta keys and clean-up of our own cached answers.
		foreach ( array( 'ays_core_notices', 'ays_core_support', 'ays_core_prefs' ) as $old ) {
			$wpdb->update( $wpdb->usermeta, array( 'meta_key' => 'audity' . substr( $old, 3 ) ), array( 'meta_key' => $old ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		}
		foreach ( array( '_ays_copy_of', '_ays_change', '_ays_order_sent' ) as $old ) {
			$wpdb->update( $wpdb->postmeta, array( 'meta_key' => '_audity' . substr( $old, 4 ) ), array( 'meta_key' => $old ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		}
		$hpos = $wpdb->prefix . 'wc_orders_meta';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $hpos ) ) === $hpos ) {
			$wpdb->update( $hpos, array( 'meta_key' => '_audity_order_sent' ), array( 'meta_key' => '_ays_order_sent' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		}
		// Cached answers (they are fetched again under the new names).
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_transient_ays_' ) . '%', $wpdb->esc_like( '_transient_timeout_ays_' ) . '%' ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		wp_clear_scheduled_hook( 'ays_core_hourly' );
		wp_clear_scheduled_hook( 'ays_core_usage_flush' );
		wp_unschedule_hook( 'ays_send_order' );
		if ( AUDITY_Core_Settings::connected() && ! wp_next_scheduled( 'audity_core_hourly' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'audity_core_hourly' );
		}
	}

	/**
	 * Links sent before the rename open admin.php?page=ays-home, a screen that no longer exists, so WordPress stops it:
	 * send them to the same screen under its new name. The screen name is the one WordPress itself read ($plugin_page).
	 */
	public static function old_screen_links() {
		global $plugin_page;
		$page = sanitize_key( (string) $plugin_page );
		$new  = 'audity-' . substr( $page, 4 );
		if ( 0 === strpos( $page, 'ays-' ) && current_user_can( 'manage_options' ) && array_key_exists( $new, AUDITY_Core_Admin::screens() ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=' . $new ) );
			exit;
		}
	}
}
