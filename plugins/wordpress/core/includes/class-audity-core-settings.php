<?php
/**
 * ONE settings source for both plugins: the option audity_core_settings (autoload off).
 * The plugin key is stored encrypted with a key derived from this site's own salts.
 *
 * @package AuditYourStore
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings, the activity list and small stored states.
 */
class AUDITY_Core_Settings {

	const OPTION   = 'audity_core_settings';
	const ACTIVITY = 'audity_core_activity';

	/**
	 * Every key the settings may hold, with its default.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'email'          => '',
			'status'         => 'none', // none | waiting | connected | expired | reconnect.
			'signup_id'      => '',
			'poll_secret'    => '', // Encrypted.
			'signup_at'      => 0,
			'key'            => '', // Encrypted plugin key.
			'site_id'        => '',
			'connected_at'   => 0,
			'terms_at'       => 0,
			'marketing'      => false,
			'cache_ok'       => array(), // Cache plugins the person allowed us to exclude our script from.
			'live'           => false, // A test is running or a winner is kept: the script is printed on the site.
			'snippet_src'    => '',
			'me'             => array(),
			'me_at'          => 0,
			'audit'          => array(),
			'proof'          => array(),
			'last_error'     => '',
			'usage'          => '', // Send usage data: OFF unless the owner ticks it in Settings ('on'); '' or 'off' = off.
			'support_unread' => 0, // Help: tickets with an answer not read yet (the menu badge).
		);
	}

	/**
	 * All settings.
	 *
	 * @return array
	 */
	public static function all() {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * One setting.
	 *
	 * @param string $name Setting name.
	 * @return mixed
	 */
	public static function get( $name ) {
		$all = self::all();
		return isset( $all[ $name ] ) ? $all[ $name ] : null;
	}

	/**
	 * Saves some settings (only known keys).
	 *
	 * @param array $values Settings to change.
	 */
	public static function update( array $values ) {
		$all = self::all();
		foreach ( $values as $k => $v ) {
			if ( array_key_exists( $k, self::defaults() ) ) {
				$all[ $k ] = $v;
			}
		}
		update_option( self::OPTION, $all, false );
	}

	/**
	 * Is the plugin connected to an account?
	 *
	 * @return bool
	 */
	public static function connected() {
		return 'connected' === self::get( 'status' ) && '' !== self::get( 'key' );
	}

	/**
	 * The plugin key, decrypted. Empty when not connected.
	 *
	 * @return string
	 */
	public static function key() {
		return self::decrypt( (string) self::get( 'key' ) );
	}

	/**
	 * The encryption key: from this site's own salts, never stored.
	 *
	 * @return string 32 bytes.
	 */
	private static function secret() {
		return hash( 'sha256', wp_salt( 'auth' ) . '|audity-core', true );
	}

	/**
	 * Encrypts a text for storage.
	 *
	 * @param string $plain Text.
	 * @return string
	 */
	public static function encrypt( $plain ) {
		if ( '' === $plain ) {
			return '';
		}
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		return 'v1:' . base64_encode( $nonce . sodium_crypto_secretbox( $plain, $nonce, self::secret() ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- binary ciphertext storage, not obfuscation.
	}

	/**
	 * Decrypts a stored text. Empty when it cannot be read (for example after the site's salts changed).
	 *
	 * @param string $stored Stored text.
	 * @return string
	 */
	public static function decrypt( $stored ) {
		if ( 0 !== strpos( $stored, 'v1:' ) ) {
			return '';
		}
		$raw = base64_decode( substr( $stored, 3 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- binary ciphertext storage, not obfuscation.
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return '';
		}
		$plain = sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), self::secret() );
		return false === $plain ? '' : $plain;
	}

	/**
	 * Adds a line to "Recent activity" (the last 20 are kept).
	 *
	 * @param string $text Plain words.
	 * @param string $link Admin page slug (and query) it opens, or ''.
	 */
	public static function activity( $text, $link = '' ) {
		$list = get_option( self::ACTIVITY, array() );
		$list = is_array( $list ) ? $list : array();
		array_unshift(
			$list,
			array(
				't'    => time(),
				'text' => sanitize_text_field( $text ),
				'link' => sanitize_text_field( $link ),
			)
		);
		update_option( self::ACTIVITY, array_slice( $list, 0, 20 ), false );
	}

	/**
	 * Recent activity, newest first.
	 *
	 * @param int $count How many.
	 * @return array
	 */
	public static function recent( $count = 5 ) {
		$list = get_option( self::ACTIVITY, array() );
		return array_slice( is_array( $list ) ? $list : array(), 0, $count );
	}

	/**
	 * Removes everything this plugin stored on the site (uninstall, disconnect).
	 */
	public static function wipe() {
		delete_option( self::OPTION );
		delete_option( self::ACTIVITY );
		delete_option( 'audity_core_usage_queue' );
		delete_option( 'audity_core_usage_sent_at' );
		wp_clear_scheduled_hook( 'audity_core_usage_flush' );
		foreach ( array( 'audity_proof_challenge', 'audity_cache_tests', 'audity_cache_points', 'audity_cache_changes', 'audity_cache_designs', 'audity_cache_ai_setup', 'audity_cache_visitor_options', 'audity_cache_allowance', 'audity_core_funnel' ) as $t ) {
			delete_transient( $t );
		}
		wp_clear_scheduled_hook( 'audity_core_hourly' );
		delete_metadata( 'user', 0, 'audity_core_prefs', '', true );
	}
}
