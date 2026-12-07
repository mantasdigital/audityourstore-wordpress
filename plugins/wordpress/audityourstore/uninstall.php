<?php
/**
 * Deleting the plugin: see includes/core/uninstall-helper.php.
 *
 * @package AuditYourStore
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/core/uninstall-helper.php';
audity_core_uninstall( 'audityourstore-ab-testing/audityourstore-ab-testing.php', __DIR__ . '/includes/core' );
