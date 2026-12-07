<?php
/**
 * Shared plain words (errors, statuses). Screens keep their own sentences next to their markup; words used in more
 * than one place live here, so they read the same everywhere.
 *
 * @package AuditYourStore
 */

defined( 'ABSPATH' ) || exit;

/**
 * Plain words.
 */
class AUDITY_Core_Copy {

	/**
	 * One sentence by its code.
	 *
	 * @param string $code Code.
	 * @return string
	 */
	public static function words( $code ) {
		switch ( $code ) {
			case 'not_connected':
				return __( 'The plugin is not connected yet. Connect it on the Home screen.', 'audityourstore' );
			case 'unreachable':
				return __( 'We cannot reach AuditYourStore right now. Your live tests keep running. Try again in a few minutes.', 'audityourstore' );
			case 'busy':
				return __( 'Too many requests at once. Wait a minute, then try again.', 'audityourstore' );
			case 'reconnect':
				return __( 'This site is no longer connected to your account. Connect it again on the Home screen.', 'audityourstore' );
			case 'try_again':
				return __( 'That did not work. Try again.', 'audityourstore' );
			case 'saved':
				return __( 'Saved.', 'audityourstore' );
			case 'no_permission':
				return __( 'You are not allowed to do that.', 'audityourstore' );
			case 'expired_form':
				return __( 'This page was open too long. Reload it and try again.', 'audityourstore' );
		}
		return '';
	}

	/**
	 * A severity in words.
	 *
	 * @param string $severity critical | high | medium | low.
	 * @return string
	 */
	public static function severity( $severity ) {
		switch ( $severity ) {
			case 'critical':
				return __( 'Very important', 'audityourstore' );
			case 'high':
				return __( 'Important', 'audityourstore' );
			case 'medium':
				return __( 'Worth doing', 'audityourstore' );
		}
		return __( 'Small', 'audityourstore' );
	}

	/**
	 * A time in the site's own format.
	 *
	 * @param string|int $when ISO date or a timestamp.
	 * @return string
	 */
	public static function date( $when ) {
		$ts = is_numeric( $when ) ? (int) $when : strtotime( (string) $when );
		if ( ! $ts ) {
			return '';
		}
		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $ts );
	}

	/**
	 * "2 hours ago".
	 *
	 * @param string|int $when ISO date or a timestamp.
	 * @return string
	 */
	public static function ago( $when ) {
		$ts = is_numeric( $when ) ? (int) $when : strtotime( (string) $when );
		if ( ! $ts ) {
			return '';
		}
		/* translators: %s: a time span, like "2 hours". */
		return sprintf( __( '%s ago', 'audityourstore' ), human_time_diff( $ts, time() ) );
	}
}
