<?php
/**
 * Developer tools for the GitHub build only: writing, deleting and restoring files,
 * and installing plugins from a zip URL. The WordPress.org build ships without this
 * file (see bin/build.sh), so those tools don't exist there.
 */

defined( 'ABSPATH' ) || exit;

class WPConn_Dev_Tools {

	public static function init() {
		add_filter( 'wpconn_tools', array( __CLASS__, 'tools' ) );
		add_filter( 'wpconn_ability_definitions', array( __CLASS__, 'abilities' ) );
	}

	public static function tools( $tools ) {
		$tools['install_zip']  = array( 'Install from zip URL', 'For premium plugins you have a download link for (https only).', 'write', 'plugins', true );
		$tools['write_files']  = array( 'Write files', 'Create, overwrite or restore files in writable folders.', 'write', 'files', true );
		$tools['delete_files'] = array( 'Delete files', 'Remove files in writable folders.', 'destructive', 'files', true );
		return $tools;
	}

	public static function abilities( $defs ) {
		$str  = array( 'type' => 'string' );
		$int  = array( 'type' => 'integer' );
		$root = array( 'type' => 'string', 'description' => 'Folder key. Call site-info to see available folders.' );
		$defs['install-plugin-zip'] = array( 'Install plugin from zip URL', 'Install (or update with overwrite=true) a plugin from an https zip URL, e.g. a premium plugin download link. Optionally activate it.', array( 'zip_url' => $str, 'overwrite' => array( 'type' => 'boolean' ), 'activate' => array( 'type' => 'boolean' ) ), array( 'zip_url' ), array( __CLASS__, 'do_install_zip' ), false, false, array( 'install_zip' ) );
		$defs['write-file']   = array( 'Write file', 'Create or overwrite a file in a writable folder. PHP is syntax-checked first; the previous version is backed up. encoding: utf8 (default) or base64 for binary files.', array( 'root' => $root, 'path' => $str, 'content' => $str, 'encoding' => $str ), array( 'root', 'path', 'content' ), array( __CLASS__, 'do_write_file' ), false, false, array( 'write_files' ) );
		$defs['list-backups'] = array( 'List file backups', 'Previous versions stored for a file.', array( 'root' => $root, 'path' => $str ), array( 'root', 'path' ), array( __CLASS__, 'do_list_backups' ), true, false, array( 'read_files' ) );
		$defs['restore-file'] = array( 'Restore file backup', 'Put back a previous version of a file by backup id.', array( 'backup_id' => $int ), array( 'backup_id' ), array( __CLASS__, 'do_restore_file' ), false, false, array( 'write_files' ) );
		$defs['delete-file']  = array( 'Delete file', 'Delete a file (backed up first) or an empty folder in a writable folder.', array( 'root' => $root, 'path' => $str ), array( 'root', 'path' ), array( __CLASS__, 'do_delete_file' ), false, true, array( 'delete_files' ) );
		return $defs;
	}

	public static function do_install_zip( $in ) {
		$pkg = esc_url_raw( (string) ( $in['zip_url'] ?? '' ) );
		if ( 0 !== strpos( $pkg, 'https://' ) ) {
			return new WP_Error( 'wpconn_url', 'zip_url must be https.' );
		}
		return WPConn_Abilities::install_package( $pkg, $in );
	}

	public static function do_write_file( $in ) {
		return self::write( $in['root'], $in['path'], $in['content'], $in['encoding'] ?? 'utf8' );
	}

	public static function do_restore_file( $in ) {
		return self::restore( (int) $in['backup_id'] );
	}

	public static function do_list_backups( $in ) {
		return self::backups_for( $in['root'], ltrim( (string) $in['path'], '/' ) );
	}

	public static function do_delete_file( $in ) {
		return self::delete( $in['root'], $in['path'] );
	}

	public static function php_syntax_ok( $code ) {
		try {
			token_get_all( $code, TOKEN_PARSE );
			return true;
		} catch ( ParseError $e ) {
			return new WP_Error( 'wpconn_php_syntax', 'PHP syntax error on line ' . $e->getLine() . ': ' . $e->getMessage() );
		}
	}

	/** Store the current file as a backup; returns backup id or null. */
	private static function backup( $root, $rel, $abs ) {
		global $wpdb;
		if ( ! WPConn_Settings::get( 'backups_on' ) || ! is_file( $abs ) ) {
			return null;
		}
		$t    = WPConn_Install::tables()['backups'];
		$data = file_get_contents( $abs ); // phpcs:ignore
		$wpdb->insert( $t, array( 'created' => current_time( 'mysql', true ), 'root' => $root, 'path' => $rel, 'bytes' => strlen( $data ), 'md5' => md5( $data ), 'content' => $data ) ); // phpcs:ignore
		$id   = (int) $wpdb->insert_id;
		$keep = max( 1, (int) WPConn_Settings::get( 'backups_keep' ) );
		$old  = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$t} WHERE root = %s AND path = %s ORDER BY id DESC LIMIT 1000 OFFSET %d", $root, $rel, $keep ) ); // phpcs:ignore
		if ( $old ) {
			$wpdb->query( "DELETE FROM {$t} WHERE id IN (" . implode( ',', array_map( 'intval', $old ) ) . ')' ); // phpcs:ignore
		}
		return $id;
	}

	public static function write( $root, $rel, $content, $encoding = 'utf8' ) {
		$abs = WPConn_Files::resolve( $root, $rel, true );
		if ( is_wp_error( $abs ) ) {
			return $abs;
		}
		if ( 'base64' === $encoding ) {
			$content = base64_decode( (string) $content, true );
			if ( false === $content ) {
				return new WP_Error( 'wpconn_bad_base64', 'Content is not valid base64.' );
			}
		}
		$max = max( 1, (int) WPConn_Settings::get( 'max_mb' ) ) * 1048576;
		if ( strlen( $content ) > $max ) {
			return new WP_Error( 'wpconn_too_big', 'File exceeds the size limit.' );
		}
		if ( WPConn_Settings::get( 'php_check' ) && preg_match( '/\.php$/i', $abs ) ) {
			$ok = self::php_syntax_ok( $content );
			if ( is_wp_error( $ok ) ) {
				return $ok;
			}
		}
		if ( ! wp_mkdir_p( dirname( $abs ) ) ) {
			return new WP_Error( 'wpconn_mkdir', 'Could not create folder (check permissions).' );
		}
		$rel_clean = WPConn_Files::rel( $root, $abs );
		$backup    = self::backup( $root, $rel_clean, $abs );
		$tmp       = $abs . '.wpconn-tmp';
		if ( false === file_put_contents( $tmp, $content ) ) { // phpcs:ignore
			return new WP_Error( 'wpconn_write', 'Could not write file (check permissions).' );
		}
		rename( $tmp, $abs );
		if ( function_exists( 'opcache_invalidate' ) ) {
			@opcache_invalidate( $abs, true ); // phpcs:ignore
		}
		return array( 'root' => $root, 'path' => $rel_clean, 'bytes' => strlen( $content ), 'md5' => md5( $content ), 'backup_id' => $backup );
	}

	public static function delete( $root, $rel ) {
		$abs = WPConn_Files::resolve( $root, $rel, true );
		if ( is_wp_error( $abs ) ) {
			return $abs;
		}
		if ( is_dir( $abs ) ) {
			if ( count( scandir( $abs ) ) > 2 ) {
				return new WP_Error( 'wpconn_not_empty', 'Folder is not empty; delete its files first.' );
			}
			rmdir( $abs );
			return array( 'deleted' => WPConn_Files::rel( $root, $abs ), 'type' => 'dir' );
		}
		if ( ! is_file( $abs ) ) {
			return new WP_Error( 'wpconn_not_found', 'File not found.' );
		}
		$rel_clean = WPConn_Files::rel( $root, $abs );
		$backup    = self::backup( $root, $rel_clean, $abs );
		unlink( $abs ); // phpcs:ignore
		return array( 'deleted' => $rel_clean, 'type' => 'file', 'backup_id' => $backup );
	}

	public static function restore( $backup_id ) {
		global $wpdb;
		$t   = WPConn_Install::tables()['backups'];
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $backup_id ), ARRAY_A ); // phpcs:ignore
		if ( ! $row ) {
			return new WP_Error( 'wpconn_not_found', 'Backup not found.' );
		}
		return self::write( $row['root'], $row['path'], $row['content'] );
	}

	public static function backups_for( $root, $rel ) {
		global $wpdb;
		$t = WPConn_Install::tables()['backups'];
		return $wpdb->get_results( $wpdb->prepare( "SELECT id, created, bytes, md5 FROM {$t} WHERE root = %s AND path = %s ORDER BY id DESC", $root, $rel ), ARRAY_A ); // phpcs:ignore
	}
}
