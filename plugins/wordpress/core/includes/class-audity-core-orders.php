<?php
/**
 * WooCommerce orders for A/B tests. When a payment completes, the order is counted by the store itself: we send
 * its total, currency and a HASH of the order number (never the number, never any customer detail). The same hash
 * comes from the visitor's browser on the thank-you page, so one order is counted once. Only while a test runs.
 *
 * @package AuditYourStore
 */

defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce order counting.
 */
class AUDITY_Core_Orders {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'woocommerce_payment_complete', array( __CLASS__, 'queue' ) );
		add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'queue' ) );
		add_action( 'audity_send_order', array( __CLASS__, 'send' ) );
		add_action( 'woocommerce_thankyou', array( __CLASS__, 'thank_you' ), 20 );
	}

	/**
	 * The browser runtime's order hash: djb2 (xor) and FNV-1a, 32-bit, each in base 36 (the same function as the
	 * service's browserOrderHash; vectors "1001" -> 2z1z8qeltgpo, "ORDER-1001" -> 8xasq11ry29tf).
	 *
	 * @param string|int $order_id Order id.
	 * @return string
	 */
	public static function order_hash( $order_id ) {
		$z = 'o' . (string) $order_id;
		$a = 5381;
		$b = 2166136261;
		$n = strlen( $z );
		for ( $i = 0; $i < $n; $i++ ) {
			$c = ord( $z[ $i ] );
			$a = ( ( $a * 33 ) ^ $c ) & 0xFFFFFFFF;
			$b = self::imul32( $b ^ $c, 16777619 );
		}
		return base_convert( (string) $a, 10, 36 ) . base_convert( (string) $b, 10, 36 );
	}

	/**
	 * The low 32 bits of a product of two 32-bit numbers, unsigned (JavaScript Math.imul(x, y) >>> 0).
	 *
	 * @param int $x First.
	 * @param int $y Second.
	 * @return int
	 */
	private static function imul32( $x, $y ) {
		$x  &= 0xFFFFFFFF;
		$y  &= 0xFFFFFFFF;
		$lo  = ( ( $x & 0xFFFF ) * $y ) & 0xFFFFFFFF;
		$hi  = ( ( ( $x >> 16 ) & 0xFFFF ) * $y ) & 0xFFFF;
		return ( $lo + ( $hi << 16 ) ) & 0xFFFFFFFF;
	}

	/**
	 * The script is on the site only for a winner you keep: no test runs, so no order is sent.
	 *
	 * @return bool
	 */
	private static function only_kept() {
		$me = AUDITY_Core_Settings::get( 'me' );
		return is_array( $me ) && ! empty( $me['kept'] ) && empty( $me['running'] );
	}

	/**
	 * A paid order: send it in the background (never slows the checkout).
	 *
	 * @param int $order_id Order id.
	 */
	public static function queue( $order_id ) {
		if ( ! AUDITY_Core_Settings::connected() || ! AUDITY_Core_Settings::get( 'live' ) || self::only_kept() ) {
			return;
		}
		$order_id = absint( $order_id );
		if ( $order_id && ! wp_next_scheduled( 'audity_send_order', array( $order_id ) ) ) {
			wp_schedule_single_event( time(), 'audity_send_order', array( $order_id ) );
		}
	}

	/**
	 * Sends one order once (HPOS-safe: the WooCommerce order object, never the posts table).
	 *
	 * @param int $order_id Order id.
	 */
	public static function send( $order_id ) {
		if ( ! function_exists( 'wc_get_order' ) || ! AUDITY_Core_Settings::connected() ) {
			return;
		}
		$order = wc_get_order( absint( $order_id ) );
		if ( ! $order || $order->get_meta( '_audity_order_sent' ) ) {
			return;
		}
		$res = AUDITY_Core_Api::request(
			'POST',
			'/orders',
			array(
				'orderHash' => self::order_hash( $order->get_id() ),
				'value'     => (float) $order->get_total(),
				'currency'  => (string) $order->get_currency(),
			)
		);
		if ( $res['ok'] || 409 === $res['status'] ) {
			$order->update_meta_data( '_audity_order_sent', time() );
			$order->save_meta_data();
		}
	}

	/**
	 * The thank-you page: the visitor's browser reports the same order (with the versions it saw).
	 *
	 * @param int $order_id Order id.
	 */
	public static function thank_you( $order_id ) {
		if ( ! function_exists( 'wc_get_order' ) || ! AUDITY_Core_Front::should_print() || self::only_kept() ) {
			return;
		}
		$order = wc_get_order( absint( $order_id ) );
		if ( ! $order ) {
			return;
		}
		$js = sprintf(
			'if(window.aysAB&&typeof window.aysAB.purchase==="function"){window.aysAB.purchase(%s,%s,%s)}',
			wp_json_encode( (float) $order->get_total() ),
			wp_json_encode( (string) $order->get_currency() ),
			wp_json_encode( (string) $order->get_id() )
		);
		wp_print_inline_script_tag( $js, array( 'id' => 'audity-ab-purchase' ) );
	}
}
