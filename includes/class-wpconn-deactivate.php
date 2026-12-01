<?php
/**
 * Plugins screen: "Deactivate" opens a dialog with two choices:
 *  - Deactivate temporarily (keep everything)
 *  - Deactivate and delete this plugin's tables and settings
 */

defined( 'ABSPATH' ) || exit;

class WPConn_Deactivate {

	public static function init() {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_footer', array( __CLASS__, 'dialog' ) );
		add_action( 'admin_post_wpconn_full_deactivate', array( __CLASS__, 'handle' ) );
	}

	public static function assets( $hook ) {
		if ( 'plugins.php' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'wpconn-deactivate', WPCONN_URL . 'assets/deactivate.css', array(), WPCONN_VERSION . '.' . filemtime( WPCONN_DIR . '/assets/deactivate.css' ) );
		wp_enqueue_script( 'wpconn-deactivate', WPCONN_URL . 'assets/deactivate.js', array(), WPCONN_VERSION . '.' . filemtime( WPCONN_DIR . '/assets/deactivate.js' ), true );
		wp_localize_script( 'wpconn-deactivate', 'wpconnDeactivate', array( 'basename' => plugin_basename( WPCONN_FILE ) ) );
	}

	public static function dialog() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'plugins' !== $screen->id || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		$t = WPConn_Install::tables();
		?>
		<div id="wpconn-dlg" class="wpconn-dlg-backdrop" hidden>
			<div class="wpconn-dlg" role="dialog" aria-modal="true" aria-labelledby="wpconn-dlg-title">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="wpconn-dlg-form">
					<?php wp_nonce_field( 'wpconn_full_deactivate' ); ?>
					<input type="hidden" name="action" value="wpconn_full_deactivate">
					<div class="wpconn-dlg-head">
						<h2 id="wpconn-dlg-title">Deactivate WP Connection</h2>
						<button type="button" class="wpconn-dlg-x" data-wpconn-close aria-label="Close"><span aria-hidden="true">×</span></button>
					</div>
					<div class="wpconn-dlg-body">
						<p>What would you like to do?</p>
						<label class="wpconn-opt"><input type="radio" name="mode" value="temp" checked>
							<span><strong>Deactivate temporarily</strong><span class="wpconn-muted">Every connected AI app is disconnected straight away. Settings, tokens, file backups and the activity log are kept, so you can switch it back on later.</span></span>
						</label>
						<label class="wpconn-opt"><input type="radio" name="mode" value="full">
							<span><strong>Deactivate and delete this plugin’s tables</strong><span class="wpconn-muted">Removes only the database tables and settings that WP Connection itself created, then deactivates it. Other plugins’ tables and data are never touched.</span></span>
						</label>
						<div class="wpconn-dlg-warn" id="wpconn-dlg-warn" hidden>
							<strong>Only these WP Connection items will be permanently deleted:</strong>
							<ul>
								<li>Database tables <?php echo implode( ', ', array_map( function ( $n ) { return '<code>' . esc_html( $n ) . '</code>'; }, array_values( $t ) ) ); // phpcs:ignore ?></li>
								<li>Its settings: <code><?php echo implode( '</code>, <code>', array_map( 'esc_html', WPConn_Install::OPTIONS ) ); // phpcs:ignore ?></code></li>
								<li>Its temporary data (<code>wpconn_</code> transients) and its daily cleanup task</li>
							</ul>
							<strong>Not touched:</strong>
							<span class="wpconn-muted">Every other plugin’s tables and settings (page builders, SEO plugins, MCP Adapter and the rest), WordPress core tables, your pages, posts, media and theme files, and your users.</span>
							<label class="wpconn-confirm"><input type="checkbox" id="wpconn-dlg-confirm" name="confirm" value="1"> I understand this cannot be undone</label>
						</div>
					</div>
					<div class="wpconn-dlg-foot">
						<button type="button" class="button" data-wpconn-close>Cancel</button>
						<a href="#" class="button button-primary" id="wpconn-dlg-temp">Deactivate</a>
						<button type="submit" class="button wpconn-btn-danger" id="wpconn-dlg-full" hidden disabled>Delete WP Connection tables and deactivate</button>
					</div>
				</form>
			</div>
		</div>
		<?php
	}

	public static function handle() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			wp_die( 'Not allowed.' );
		}
		check_admin_referer( 'wpconn_full_deactivate' );
		if ( empty( $_POST['confirm'] ) || 'full' !== sanitize_key( wp_unslash( $_POST['mode'] ?? '' ) ) ) {
			wp_safe_redirect( admin_url( 'plugins.php' ) );
			exit;
		}
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		WPConn_Install::remove_all_data();
		deactivate_plugins( plugin_basename( WPCONN_FILE ) );
		// Deactivation hook may re-check options; make sure nothing of ours was recreated.
		delete_option( WPConn_Settings::OPTION );
		wp_safe_redirect( admin_url( 'plugins.php?deactivate=true' ) );
		exit;
	}
}
