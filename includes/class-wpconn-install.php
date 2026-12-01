<?php
/**
 * Install, upgrade, deactivate and full data removal.
 *
 * Everything this plugin stores in the database is listed here, so removal
 * deletes exactly that and nothing else:
 *   tables:     {prefix}wpconn_activity_log, {prefix}wpconn_file_backups, {prefix}wpconn_change_history
 *   options:    wpconn_settings, wpconn_tokens, wpconn_db_version, wpconn_oauth_clients, wpconn_skills, wpconn_memory
 *   site transients: wpconn_gh_releases (GitHub build)
 *   transients: wpconn_*
 *   user meta:  wpconn_*
 *   cron:       wpconn_daily_cleanup
 */

defined( 'ABSPATH' ) || exit;

class WPConn_Install {

	const OPTIONS = array( 'wpconn_settings', 'wpconn_tokens', 'wpconn_db_version', 'wpconn_oauth_clients', 'wpconn_skills', 'wpconn_memory' );
	const CRON    = 'wpconn_daily_cleanup';

	/** The plugin's own tables (full names). */
	public static function tables() {
		global $wpdb;
		return array(
			'log'     => $wpdb->prefix . 'wpconn_activity_log',
			'backups' => $wpdb->prefix . 'wpconn_file_backups',
			'history' => $wpdb->prefix . 'wpconn_change_history',
		);
	}

	public static function activate() {
		self::migrate_legacy();
		self::create_tables();
		if ( false === get_option( WPConn_Settings::OPTION ) ) {
			add_option( WPConn_Settings::OPTION, WPConn_Settings::defaults(), '', false );
		}
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}
		if ( ! class_exists( '\WP\MCP\Core\McpAdapter' ) ) {
			set_transient( 'wpconn_adapter_dialog', 1, HOUR_IN_SECONDS ); // Offer the one-click MCP Adapter install.
		}
	}

	/** Temporary deactivation: keep all data; just stop the scheduled task. */
	public static function deactivate() {
		delete_site_transient( 'wpconn_gh_releases' );
		wp_clear_scheduled_hook( self::CRON );
	}

	public static function maybe_upgrade() {
		self::migrate_legacy();
		if ( get_option( 'wpconn_db_version' ) !== WPCONN_DB_VERSION ) {
			self::create_tables();
		}
	}

	/**
	 * Versions before 1.3.1 stored everything under the shorter "wpc_" prefix.
	 * Move settings, tokens, logs and history to the "wpconn_" names once, so
	 * connected AI apps keep working after the update.
	 */
	public static function migrate_legacy() {
		if ( false !== get_option( 'wpconn_db_version' ) || false === get_option( 'wpc_db_version' ) ) {
			return;
		}
		global $wpdb;
		foreach ( array( 'settings', 'tokens', 'oauth_clients', 'skills', 'memory' ) as $key ) {
			$value = get_option( 'wpc_' . $key, null );
			if ( null !== $value && false === get_option( 'wpconn_' . $key ) ) {
				update_option( 'wpconn_' . $key, $value, false );
			}
			delete_option( 'wpc_' . $key );
		}
		foreach ( array( 'activity_log', 'file_backups', 'change_history' ) as $name ) {
			$old = $wpdb->prefix . 'wpc_' . $name;
			$new = $wpdb->prefix . 'wpconn_' . $name;
			$has_old = $old === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $old ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$has_new = $new === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $new ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( $has_old && ! $has_new ) {
				// Both names are built from $wpdb->prefix and fixed strings only.
				$wpdb->query( "RENAME TABLE `{$old}` TO `{$new}`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange
			}
		}
		$wpdb->update( $wpdb->postmeta, array( 'meta_key' => '_wpconn_source_url' ), array( 'meta_key' => '_wpc_source_url' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		wp_clear_scheduled_hook( 'wpc_daily_cleanup' );
		delete_option( 'wpc_db_version' );
		WPConn_Settings::flush();
	}

	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();
		$t = self::tables();
		dbDelta(
			"CREATE TABLE {$t['log']} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				created datetime NOT NULL,
				token varchar(100) NOT NULL DEFAULT '',
				tool varchar(64) NOT NULL DEFAULT '',
				target varchar(255) NOT NULL DEFAULT '',
				ok tinyint(1) NOT NULL DEFAULT 1,
				is_write tinyint(1) NOT NULL DEFAULT 0,
				message text NULL,
				input longtext NULL,
				backup_id bigint(20) unsigned NULL,
				PRIMARY KEY  (id),
				KEY created (created),
				KEY tool (tool)
			) $c;"
		);
		dbDelta(
			"CREATE TABLE {$t['backups']} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				created datetime NOT NULL,
				root varchar(32) NOT NULL DEFAULT '',
				path varchar(255) NOT NULL DEFAULT '',
				bytes int(10) unsigned NOT NULL DEFAULT 0,
				md5 char(32) NOT NULL DEFAULT '',
				content longblob NULL,
				PRIMARY KEY  (id),
				KEY file (root, path(191))
			) $c;"
		);
		dbDelta(
			"CREATE TABLE {$t['history']} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				created datetime NOT NULL,
				session varchar(64) NOT NULL DEFAULT '',
				token varchar(100) NOT NULL DEFAULT '',
				type varchar(16) NOT NULL DEFAULT '',
				object_id bigint(20) unsigned NOT NULL DEFAULT 0,
				item varchar(255) NOT NULL DEFAULT '',
				item_key varchar(255) NOT NULL DEFAULT '',
				had_old tinyint(1) NOT NULL DEFAULT 0,
				old_value longtext NULL,
				too_big tinyint(1) NOT NULL DEFAULT 0,
				undone tinyint(1) NOT NULL DEFAULT 0,
				summary varchar(500) NOT NULL DEFAULT '',
				PRIMARY KEY  (id),
				KEY created (created),
				KEY session (session)
			) $c;"
		);
		update_option( 'wpconn_db_version', WPCONN_DB_VERSION, false );
	}

	/**
	 * Remove every piece of data this plugin created. Touches nothing else.
	 */
	public static function remove_all_data() {
		global $wpdb;
		foreach ( self::tables() as $table ) {
			// Table names are built from $wpdb->prefix and fixed strings only.
			$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" ); // phpcs:ignore
		}
		foreach ( self::OPTIONS as $o ) {
			delete_option( $o );
		}
		$like = $wpdb->esc_like( '_transient_wpconn_' ) . '%';
		$like2 = $wpdb->esc_like( '_transient_timeout_wpconn_' ) . '%';
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $like, $like2 ) ); // phpcs:ignore
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $wpdb->esc_like( 'wpconn_' ) . '%' ) ); // phpcs:ignore
		delete_site_transient( 'wpconn_gh_releases' );
		wp_clear_scheduled_hook( self::CRON );
		wp_cache_flush();
	}
}
