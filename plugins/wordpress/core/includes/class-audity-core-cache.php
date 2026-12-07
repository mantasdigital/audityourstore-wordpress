<?php
/**
 * Cache plugins. We never write their settings. With the person's tick only, we ask each one (through its own
 * documented filter) not to delay, combine or move our test script. Each tick can be undone in Settings > Safety.
 * Preview links are always made uncacheable (only those single requests; nothing else changes).
 *
 * @package AuditYourStore
 */

defined( 'ABSPATH' ) || exit;

/**
 * Cache plugin detection, exclusions, purge.
 */
class AUDITY_Core_Cache {

	/**
	 * The cache plugins found on this site: id => name.
	 *
	 * @return array
	 */
	public static function detected() {
		$found = array();
		if ( defined( 'WP_ROCKET_VERSION' ) ) {
			$found['wp-rocket'] = 'WP Rocket';
		}
		if ( defined( 'LSCWP_V' ) ) {
			$found['litespeed'] = 'LiteSpeed Cache';
		}
		if ( defined( 'W3TC' ) ) {
			$found['w3tc'] = 'W3 Total Cache';
		}
		if ( defined( 'SiteGround_Optimizer\VERSION' ) || class_exists( 'SiteGround_Optimizer\Loader\Loader' ) ) {
			$found['sg-optimizer'] = 'SiteGround Speed Optimizer';
		}
		if ( defined( 'AUTOPTIMIZE_PLUGIN_VERSION' ) ) {
			$found['autoptimize'] = 'Autoptimize';
		}
		if ( defined( 'WPCACHEHOME' ) ) {
			$found['wp-super-cache'] = 'WP Super Cache';
		}
		if ( class_exists( 'WpFastestCache' ) ) {
			$found['wp-fastest-cache'] = 'WP Fastest Cache';
		}
		if ( defined( 'CLOUDFLARE_PLUGIN_DIR' ) ) {
			$found['cloudflare'] = 'Cloudflare';
		}
		return $found;
	}

	/**
	 * May we exclude our script from this cache plugin? (The person ticked it.)
	 *
	 * @param string $id Cache plugin id.
	 * @return bool
	 */
	public static function allowed( $id ) {
		return in_array( $id, (array) AUDITY_Core_Settings::get( 'cache_ok' ), true );
	}

	/**
	 * Registers the exclusion filters the person allowed. Called on the front end only.
	 */
	public static function register_exclusions() {
		$ours = wp_parse_url( AUDITY_API_BASE, PHP_URL_HOST ) . '/api/hab/';
		$add  = function ( $list ) use ( $ours ) {
			$list   = is_array( $list ) ? $list : array();
			$list[] = $ours;
			return $list;
		};
		if ( self::allowed( 'wp-rocket' ) ) {
			add_filter( 'rocket_exclude_js', $add );
			add_filter( 'rocket_delay_js_exclusions', $add );
			add_filter( 'rocket_exclude_defer_js', $add );
			add_filter( 'rocket_minify_excluded_external_js', $add );
		}
		if ( self::allowed( 'litespeed' ) ) {
			add_filter( 'litespeed_optimize_js_excludes', $add );
			add_filter( 'litespeed_optm_js_defer_exc', $add );
			add_filter( 'litespeed_optm_gm_js_exc', $add );
		}
		if ( self::allowed( 'autoptimize' ) ) {
			add_filter(
				'autoptimize_filter_js_exclude',
				function ( $exclude ) use ( $ours ) {
					return trim( (string) $exclude . ', ' . $ours, ', ' );
				}
			);
		}
		if ( self::allowed( 'sg-optimizer' ) ) {
			$handle = function ( $list ) {
				$list   = is_array( $list ) ? $list : array();
				$list[] = 'audity-ab';
				return $list;
			};
			add_filter( 'sgo_js_minify_exclude', $handle );
			add_filter( 'sgo_javascript_combine_exclude', $handle );
			add_filter( 'sgo_js_async_exclude', $handle );
		}
	}

	/**
	 * The attributes on our script tag that keep script optimisers away from it (only with a tick).
	 *
	 * @return array
	 */
	public static function tag_attributes() {
		if ( empty( AUDITY_Core_Settings::get( 'cache_ok' ) ) ) {
			return array();
		}
		return array(
			'data-no-optimize'  => '1',
			'data-noptimize'    => '1',
			'data-no-defer'     => '1',
			'data-cfasync'      => 'false',
			'data-wpfc-render'  => 'false',
			'nowprocket'        => true,
		);
	}

	/**
	 * This request must not be cached (a preview link): standard signals and each cache plugin's own.
	 */
	public static function no_cache_this_request() {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- the shared constant every cache plugin reads; it cannot carry our prefix.
		}
		if ( ! defined( 'DONOTCACHEOBJECT' ) ) {
			define( 'DONOTCACHEOBJECT', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- the shared constant cache plugins read.
		}
		if ( ! headers_sent() ) {
			nocache_headers();
			header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
			header( 'X-LiteSpeed-Cache-Control: no-cache' );
			header( 'CDN-Cache-Control: no-store' );
			header( 'Cloudflare-CDN-Cache-Control: no-store' );
		}
		do_action( 'litespeed_control_set_nocache', 'AuditYourStore preview' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own documented hook.
	}

	/**
	 * Clears the page cache of each cache plugin found, through its own documented function. Only on a click.
	 *
	 * @return array Names of what was cleared.
	 */
	public static function purge() {
		$done = array();
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
			$done[] = 'WP Rocket';
		}
		if ( defined( 'LSCWP_V' ) ) {
			do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own documented hook.
			$done[] = 'LiteSpeed Cache';
		}
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
			$done[] = 'W3 Total Cache';
		}
		if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
			sg_cachepress_purge_cache();
			$done[] = 'SiteGround Speed Optimizer';
		}
		if ( class_exists( 'autoptimizeCache' ) && method_exists( 'autoptimizeCache', 'clearall' ) ) {
			autoptimizeCache::clearall();
			$done[] = 'Autoptimize';
		}
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
			$done[] = 'WP Super Cache';
		}
		if ( isset( $GLOBALS['wp_fastest_cache'] ) && method_exists( $GLOBALS['wp_fastest_cache'], 'deleteCache' ) ) {
			$GLOBALS['wp_fastest_cache']->deleteCache( true );
			$done[] = 'WP Fastest Cache';
		}
		return $done;
	}
}
