<?php
/**
 * Loads the AuditYourStore core (called once by the registry, see registry.php).
 *
 * @package AuditYourStore
 */

defined( 'ABSPATH' ) || exit;

define( 'AUDITY_CORE_VERSION', '1.0.0' );
define( 'AUDITY_CORE_DIR', __DIR__ . '/' );
define( 'AUDITY_CORE_URL', plugin_dir_url( __FILE__ ) );

if ( ! defined( 'AUDITY_API_BASE' ) ) {
	// Our service. A developer may point it at a test server with this constant in wp-config.php.
	define( 'AUDITY_API_BASE', 'https://ai.audityourstore.com' );
}

require_once AUDITY_CORE_DIR . 'includes/class-audity-core-settings.php';
require_once AUDITY_CORE_DIR . 'includes/class-audity-core-api.php';
require_once AUDITY_CORE_DIR . 'includes/class-audity-core-copy.php';
require_once AUDITY_CORE_DIR . 'includes/class-audity-core-connect.php';
require_once AUDITY_CORE_DIR . 'includes/class-audity-core-cache.php';
require_once AUDITY_CORE_DIR . 'includes/class-audity-core-front.php';
require_once AUDITY_CORE_DIR . 'includes/class-audity-core-orders.php';
require_once AUDITY_CORE_DIR . 'includes/class-audity-core-proof.php';
require_once AUDITY_CORE_DIR . 'includes/class-audity-core-tests.php';
require_once AUDITY_CORE_DIR . 'includes/class-audity-core-approvals.php';
require_once AUDITY_CORE_DIR . 'includes/class-audity-core-admin.php';
require_once AUDITY_CORE_DIR . 'includes/class-audity-core-usage.php';
require_once AUDITY_CORE_DIR . 'includes/class-audity-core-funnel.php';
require_once AUDITY_CORE_DIR . 'includes/class-audity-core-support.php';
require_once AUDITY_CORE_DIR . 'includes/class-audity-core-migrate.php';

// Before anything reads the settings: moves them from the old names once (see the class).
AUDITY_Core_Migrate::init();

AUDITY_Core_Connect::init();
AUDITY_Core_Front::init();
AUDITY_Core_Orders::init();
AUDITY_Core_Proof::init();
AUDITY_Core_Tests::init();
AUDITY_Core_Approvals::init();
AUDITY_Core_Admin::init();
AUDITY_Core_Usage::init();
AUDITY_Core_Support::init();

/**
 * Fires once the core is loaded. The all-in-one plugin adds its screens (Points, Designs) here.
 */
do_action( 'audity_core_loaded' );
