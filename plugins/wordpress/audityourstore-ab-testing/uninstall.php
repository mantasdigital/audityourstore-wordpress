<?php
/**
 * Deleting the plugin: see includes/core/uninstall-helper.php.
 *
 * @package AuditYourStoreABTesting
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/core/uninstall-helper.php';
audity_core_uninstall( 'audityourstore/audityourstore.php', __DIR__ . '/includes/core' );
