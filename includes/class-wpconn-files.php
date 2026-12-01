<?php
/**
 * Sandboxed file access with backups of overwritten files.
 */

defined( 'ABSPATH' ) || exit;

class WPConn_Files {

	const BLOCKED = '#(^|/)(wp-config\.php|\.htaccess|\.user\.ini|php\.ini|\.env)$#i';

	/** root => [path, writable, label]. */
	public static function roots() {
		$s     = WPConn_Settings::all();
		$roots = array();
		$w     = class_exists( 'WPConn_Dev_Tools' ); // Only the GitHub build can write files.
		if ( $s['theme_on'] && $s['theme_slug'] ) {
			$roots['theme'] = array( get_theme_root() . '/' . sanitize_file_name( $s['theme_slug'] ), $w, 'themes/' . $s['theme_slug'] );
		}
		if ( $s['calc_on'] && $s['calc_slug'] ) {
			$roots['calculator'] = array( WP_PLUGIN_DIR . '/' . sanitize_file_name( $s['calc_slug'] ), $w, 'plugins/' . $s['calc_slug'] );
		}
		if ( $s['mu_on'] ) {
			$roots['mu-plugins'] = array( WPMU_PLUGIN_DIR, $w, 'mu-plugins (' . $s['mu_prefix'] . '*.php)' );
		}
		foreach ( WPConn_Settings::lines( 'extra_roots' ) as $i => $rel ) {
			$rel = trim( str_replace( '\\', '/', $rel ), '/' );
			if ( '' === $rel || preg_match( '#(^|/)\.\.(/|$)#', $rel ) || preg_match( '#^(uploads|upgrade)(/|$)#', $rel ) ) {
				continue;
			}
			$roots[ 'extra-' . ( $i + 1 ) ] = array( WP_CONTENT_DIR . '/' . $rel, $w, $rel );
		}
		if ( $s['read_content'] ) {
			$roots['content'] = array( WP_CONTENT_DIR, false, 'wp-content (read-only)' );
		}
		return $roots;
	}

	public static function resolve( $root, $rel, $for_write ) {
		$roots = self::roots();
		if ( ! isset( $roots[ $root ] ) ) {
			return new WP_Error( 'wpconn_bad_root', 'Unknown or disabled folder. Available: ' . implode( ', ', array_keys( $roots ) ) );
		}
		list( $base, $writable ) = $roots[ $root ];
		if ( $for_write && ! $writable ) {
			return new WP_Error( 'wpconn_read_only', "Folder '$root' is read-only." );
		}
		$rel = ltrim( str_replace( '\\', '/', (string) $rel ), '/' );
		if ( false !== strpos( $rel, "\0" ) || preg_match( '#(^|/)\.\.(/|$)#', $rel ) ) {
			return new WP_Error( 'wpconn_bad_path', 'Path may not contain ".." or null bytes.' );
		}
		if ( preg_match( self::BLOCKED, $rel ) ) {
			return new WP_Error( 'wpconn_bad_path', 'That file is always blocked.' );
		}
		if ( 'content' === $root && preg_match( '#^uploads(/|$)#', $rel ) ) {
			return new WP_Error( 'wpconn_bad_path', 'Use the media tools for uploads.' );
		}
		if ( 'mu-plugins' === $root && $for_write ) {
			$p = (string) WPConn_Settings::get( 'mu_prefix' );
			if ( false !== strpos( $rel, '/' ) || ( $p && 0 !== strpos( $rel, $p ) ) || '.php' !== substr( $rel, -4 ) ) {
				return new WP_Error( 'wpconn_bad_path', "mu-plugins files must be top-level, start with \"$p\" and end in .php." );
			}
		}
		$abs = rtrim( $base, '/' ) . ( '' === $rel ? '' : '/' . $rel );
		// Symlink escape check: the deepest existing part must stay inside the root.
		$check = $abs;
		while ( ! file_exists( $check ) && dirname( $check ) !== $check ) {
			$check = dirname( $check );
		}
		$rc = realpath( $check );
		$rb = file_exists( $base ) ? realpath( $base ) : null;
		if ( $rb && $rc ) {
			$inside   = 0 === strpos( rtrim( $rc, '/' ) . '/', rtrim( $rb, '/' ) . '/' );
			$ancestor = 0 === strpos( rtrim( $rb, '/' ) . '/', rtrim( $rc, '/' ) . '/' );
			if ( ! $inside && ! $ancestor ) {
				return new WP_Error( 'wpconn_bad_path', 'Path resolves outside the allowed folder.' );
			}
		}
		return $abs;
	}

	public static function rel( $root, $abs ) {
		$base = rtrim( self::roots()[ $root ][0], '/' );
		return ltrim( substr( $abs, strlen( $base ) ), '/' );
	}

	public static function read( $root, $rel, $max = 1048576 ) {
		$abs = self::resolve( $root, $rel, false );
		if ( is_wp_error( $abs ) ) {
			return $abs;
		}
		if ( ! is_file( $abs ) ) {
			return new WP_Error( 'wpconn_not_found', 'File not found.' );
		}
		$size = filesize( $abs );
		$data = file_get_contents( $abs, false, null, 0, min( $size, $max ) ); // phpcs:ignore
		$text = mb_check_encoding( $data, 'UTF-8' );
		return array( 'path' => self::rel( $root, $abs ), 'bytes' => $size, 'truncated' => $size > $max, 'encoding' => $text ? 'utf8' : 'base64', 'content' => $text ? $data : base64_encode( $data ), 'md5' => md5_file( $abs ) );
	}

	public static function list_dir( $root, $rel, $recursive, $limit = 2000 ) {
		$abs = self::resolve( $root, $rel, false );
		if ( is_wp_error( $abs ) ) {
			return $abs;
		}
		if ( ! is_dir( $abs ) ) {
			return array( 'exists' => false, 'entries' => array() );
		}
		$out = array();
		if ( $recursive ) {
			$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $abs, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::SELF_FIRST );
			$it->setMaxDepth( 8 );
		} else {
			$it = new FilesystemIterator( $abs, FilesystemIterator::SKIP_DOTS );
		}
		foreach ( $it as $f ) {
			if ( count( $out ) >= $limit ) {
				break;
			}
			$p = $f->getPathname();
			if ( 'content' === $root && preg_match( '#^/?uploads(/|$)#', substr( $p, strlen( WP_CONTENT_DIR ) ) ) ) {
				continue;
			}
			$out[] = array( 'path' => self::rel( $root, $p ), 'type' => $f->isDir() ? 'dir' : 'file', 'size' => $f->isFile() ? $f->getSize() : null, 'modified' => gmdate( 'c', $f->getMTime() ) );
		}
		return array( 'exists' => true, 'truncated' => count( $out ) >= $limit, 'entries' => $out );
	}
}
