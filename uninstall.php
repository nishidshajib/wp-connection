<?php
/**
 * Runs when the plugin is deleted from the Plugins screen.
 * Removes only WP Connection' own tables and settings.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/class-wpconn-settings.php';
require_once __DIR__ . '/includes/class-wpconn-install.php';

WPConn_Install::remove_all_data();
