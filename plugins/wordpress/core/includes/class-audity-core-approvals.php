<?php
/**
 * Approvals: the changes prepared for this site, waiting for the owner. A change goes live only after the site
 * owner approves it signed in to their AuditYourStore account (the plugin key can never approve), so the Approve
 * button opens that page. Previews are pictures of the page on a computer, a tablet and a phone; nothing from our
 * site is embedded in the WordPress admin.
 *
 * @package AuditYourStore
 */

defined( 'ABSPATH' ) || exit;

/**
 * Approvals.
 */
class AUDITY_Core_Approvals {

	const READY    = array( 'staged', 'verified', 'previewed' );
	const PREPARED = array( 'draft' );

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_audity_refresh_changes', array( __CLASS__, 'handle_refresh' ) );
	}

	/**
	 * All changes, each made safe to show.
	 *
	 * @param bool $fresh Skip the cache.
	 * @return array { ok, error, changes: array }
	 */
	public static function all( $fresh = false ) {
		if ( ! AUDITY_Core_Settings::connected() ) {
			return array(
				'ok'      => false,
				'error'   => '',
				'changes' => array(),
			);
		}
		$res  = AUDITY_Core_Api::cached( 'audity_cache_changes', '/changes', 2 * MINUTE_IN_SECONDS, $fresh );
		$list = isset( $res['data']['changes'] ) && is_array( $res['data']['changes'] ) ? $res['data']['changes'] : array();
		return array(
			'ok'      => $res['ok'],
			'error'   => isset( $res['error'] ) ? $res['error'] : '',
			'changes' => array_values( array_filter( array_map( array( __CLASS__, 'clean' ), $list ) ) ),
		);
	}

	/**
	 * How many changes wait for the owner (the menu badge).
	 *
	 * @return int
	 */
	public static function ready_count() {
		$hit = get_transient( 'audity_cache_changes' );
		if ( ! is_array( $hit ) || empty( $hit['res']['data']['changes'] ) ) {
			return 0;
		}
		$n = 0;
		foreach ( (array) $hit['res']['data']['changes'] as $c ) {
			if ( isset( $c['status'] ) && in_array( $c['status'], self::READY, true ) ) {
				++$n;
			}
		}
		return $n;
	}

	/**
	 * One change, reduced to what the screens show (plain text, our own picture addresses only).
	 *
	 * @param mixed $c Raw change.
	 * @return array|null
	 */
	public static function clean( $c ) {
		if ( ! is_array( $c ) || empty( $c['id'] ) || ! preg_match( '/^[0-9a-f-]{36}$/i', (string) $c['id'] ) ) {
			return null;
		}
		$p        = isset( $c['payload'] ) && is_array( $c['payload'] ) ? $c['payload'] : array();
		$title    = isset( $p['title'] ) && is_string( $p['title'] ) ? $p['title'] : '';
		$summary  = isset( $p['summary'] ) && is_string( $p['summary'] ) ? $p['summary'] : '';
		$lines    = array();
		if ( isset( $p['changes'] ) && is_array( $p['changes'] ) ) {
			foreach ( array_slice( $p['changes'], 0, 10 ) as $line ) {
				if ( is_string( $line ) ) {
					$lines[] = sanitize_text_field( $line );
				} elseif ( is_array( $line ) && isset( $line['what'] ) && is_string( $line['what'] ) ) {
					$lines[] = sanitize_text_field( $line['what'] );
				}
			}
		}
		$status = isset( $c['status'] ) ? sanitize_key( (string) $c['status'] ) : '';
		// 6 Dec d: a change made on a copy (draft page, held styles, Shopify theme copy). Approved + a copy = still "Ready
		// for you": it waits for Publish.
		$copy   = isset( $c['copy'] ) && is_array( $c['copy'] ) && isset( $c['copy']['kind'] ) ? array(
			'kind'       => sanitize_key( (string) $c['copy']['kind'] ),
			'previewUrl' => isset( $c['copy']['previewUrl'] ) ? esc_url_raw( (string) $c['copy']['previewUrl'] ) : '',
		) : null;
		$group  = in_array( $status, self::READY, true ) || ( 'approved' === $status && $copy ) ? 'ready' : ( in_array( $status, self::PREPARED, true ) ? 'prepared' : 'history' );
		return array(
			'id'         => strtolower( (string) $c['id'] ),
			'status'     => $status,
			'group'      => $group,
			'title'      => '' !== $title ? sanitize_text_field( $title ) : '',
			'summary'    => sanitize_text_field( $summary ),
			'lines'      => $lines,
			'page'       => isset( $c['targetUrl'] ) ? esc_url_raw( (string) $c['targetUrl'] ) : '',
			'source'     => isset( $c['source'] ) ? sanitize_key( (string) $c['source'] ) : '',
			'version'    => isset( $c['version'] ) ? (int) $c['version'] : 1,
			'created'    => isset( $c['createdAt'] ) ? (string) $c['createdAt'] : '',
			'approvedBy' => isset( $c['approvedBy'] ) ? sanitize_email( (string) $c['approvedBy'] ) : '',
			'approvedAt' => isset( $c['approvedAt'] ) ? (string) $c['approvedAt'] : '',
			'previews'   => self::previews( isset( $p['previews'] ) ? $p['previews'] : null ),
			'copy'        => $copy,
			'publishMode' => isset( $c['publishMode'] ) ? sanitize_key( (string) $c['publishMode'] ) : '',
			'publishedBy' => isset( $c['publishedBy'] ) ? sanitize_text_field( (string) $c['publishedBy'] ) : '',
			'canTest'     => isset( $p['abOps'] ) && is_array( $p['abOps'] ) && count( $p['abOps'] ) > 0,
			// What the change asks of this site (a page and its edits, or styles): read by the all-in-one plugin's copy
			// step (bundle/class-audity-staging.php), which checks every part again before using it.
			'wp'          => isset( $p['wp'] ) && is_array( $p['wp'] ) ? $p['wp'] : array(),
		);
	}

	/**
	 * Picture addresses by version and device; only https pictures from our own service are kept.
	 *
	 * @param mixed $raw payload.previews.
	 * @return array { before: { desktop, tablet, phone }, after: {...} }
	 */
	public static function previews( $raw ) {
		$out  = array(
			'before' => array(),
			'after'  => array(),
		);
		$host = wp_parse_url( AUDITY_API_BASE, PHP_URL_HOST );
		if ( ! is_array( $raw ) ) {
			return $out;
		}
		foreach ( array( 'before', 'after' ) as $side ) {
			foreach ( array( 'desktop', 'tablet', 'phone' ) as $device ) {
				$u = isset( $raw[ $side ][ $device ] ) && is_string( $raw[ $side ][ $device ] ) ? $raw[ $side ][ $device ] : '';
				if ( '' !== $u && 'https' === wp_parse_url( $u, PHP_URL_SCHEME ) && wp_parse_url( $u, PHP_URL_HOST ) === $host ) {
					$out[ $side ][ $device ] = esc_url_raw( $u );
				}
			}
		}
		return $out;
	}

	/**
	 * The status in plain words.
	 *
	 * @param string $status Status.
	 * @return string
	 */
	public static function status_words( $status ) {
		switch ( $status ) {
			case 'draft':
				return __( 'Being prepared', 'audityourstore' );
			case 'staged':
			case 'verified':
			case 'previewed':
				return __( 'Ready for you', 'audityourstore' );
			case 'approved':
				return __( 'Approved', 'audityourstore' );
			case 'published':
			case 'kept':
				return __( 'Live', 'audityourstore' );
			case 'reverted':
			case 'rolled_back':
				return __( 'Rolled back', 'audityourstore' );
			case 'discarded':
				return __( 'Not used', 'audityourstore' );
		}
		return __( 'Unknown', 'audityourstore' );
	}

	/**
	 * Where it came from, in plain words.
	 *
	 * @param string $source Source.
	 * @return string
	 */
	public static function source_words( $source ) {
		switch ( $source ) {
			case 'ab_winner':
				return __( 'The version that won a test', 'audityourstore' );
			case 'fix_pack':
				return __( 'A fix from your audit', 'audityourstore' );
			case 'redesign':
				return __( 'From your page design', 'audityourstore' );
			case 'ai_setup':
				return __( 'Prepared by our AI', 'audityourstore' );
		}
		return __( 'A change to your site', 'audityourstore' );
	}

	/**
	 * The approve page on AuditYourStore (signed in there).
	 *
	 * @param string $id Change id.
	 * @return string
	 */
	public static function approve_url( $id ) {
		return AUDITY_API_BASE . '/plugin-approve/' . rawurlencode( $id );
	}

	/**
	 * "Check again" after approving on our site.
	 */
	public static function handle_refresh() {
		AUDITY_Core_Connect::check_post( 'audity_refresh_changes' );
		check_admin_referer( 'audity_refresh_changes' ); // Same nonce, checked again with WordPress's own function so it is visible in this function.
		delete_transient( 'audity_cache_changes' );
		AUDITY_Core_Connect::back( 'audity-approvals' );
	}
}
