<?php
/**
 * Plugin Name:       WP Connection
 * Description:       Connects a staging WordPress site to AI apps (Claude, ChatGPT, Cursor, VS Code and any MCP client) through the WordPress MCP Adapter, with API-key or OAuth access, per-tool permissions, change history with undo, staging protection and an activity log. Refuses to run on blocked (production) domains.
 * Version:           1.3.6
 * Requires at least: 6.9
 * Requires PHP:      8.0
 * Author:            Nishid Shajib
 * Plugin URI:        https://wp-connection.com
 * Author URI:        https://nishidshajib.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wp-connection
 */

defined( 'ABSPATH' ) || exit;

define( 'WPCONN_VERSION', '1.3.6' );
define( 'WPCONN_DB_VERSION', '2' );
define( 'WPCONN_FILE', __FILE__ );
define( 'WPCONN_DIR', __DIR__ );
define( 'WPCONN_URL', plugin_dir_url( __FILE__ ) );
// Default GitHub repository for updates (GitHub build only; editable on the Updates tab).
define( 'WPCONN_GITHUB_REPO', 'nishidshajib/wp-connection' );
// The WordPress.org build ships without the GitHub updater (see bin/build.sh).
define( 'WPCONN_WPORG_BUILD', ! file_exists( __DIR__ . '/includes/class-wpconn-updater.php' ) );

require_once WPCONN_DIR . '/includes/class-wpconn-settings.php';
require_once WPCONN_DIR . '/includes/class-wpconn-install.php';
require_once WPCONN_DIR . '/includes/class-wpconn-guard.php';
require_once WPCONN_DIR . '/includes/class-wpconn-auth.php';
require_once WPCONN_DIR . '/includes/class-wpconn-log.php';
require_once WPCONN_DIR . '/includes/class-wpconn-files.php';
require_once WPCONN_DIR . '/includes/class-wpconn-seo.php';
require_once WPCONN_DIR . '/includes/class-wpconn-context.php';
require_once WPCONN_DIR . '/includes/class-wpconn-history.php';
require_once WPCONN_DIR . '/includes/class-wpconn-doctor.php';
require_once WPCONN_DIR . '/includes/class-wpconn-abilities.php';
require_once WPCONN_DIR . '/includes/class-wpconn-clients.php';
require_once WPCONN_DIR . '/includes/class-wpconn-dependency.php';
require_once WPCONN_DIR . '/includes/class-wpconn-oauth.php';
if ( ! WPCONN_WPORG_BUILD ) {
	require_once WPCONN_DIR . '/includes/class-wpconn-updater.php';
	require_once WPCONN_DIR . '/includes/class-wpconn-dev-tools.php';
}
require_once WPCONN_DIR . '/includes/class-wpconn-admin.php';
require_once WPCONN_DIR . '/includes/class-wpconn-deactivate.php';

register_activation_hook( __FILE__, array( 'WPConn_Install', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'WPConn_Install', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'WPConn_Install', 'maybe_upgrade' ), 0 );
if ( ! WPCONN_WPORG_BUILD ) {
	WPConn_Dev_Tools::init(); // Before anything reads settings, so its tools have defaults.
}
WPConn_Guard::init();
WPConn_Auth::init();
WPConn_Log::init();
WPConn_Abilities::init();
WPConn_OAuth::init();
WPConn_History::init();
WPConn_Doctor::init();
WPConn_Dependency::init();
if ( ! WPCONN_WPORG_BUILD ) {
	WPConn_Updater::init();
}
WPConn_Admin::init();
WPConn_Deactivate::init();
