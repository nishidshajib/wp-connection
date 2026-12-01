<?php
/**
 * Site context, skills and memory: what the AI should know before it changes anything.
 *
 * - Site instructions: free text set by an admin (setting site_instructions).
 * - Skills: Markdown playbooks. Built-in ones ship in /skills/*.md (frontmatter:
 *   name, description); site skills live in option wpconn_skills. Each can be off.
 * - Memory: short facts the AI saves about the site (option wpconn_memory), visible
 *   and removable in wp-admin. Only used when the memory setting is on.
 */

defined( 'ABSPATH' ) || exit;

class WPConn_Context {

	const SKILLS = 'wpconn_skills';
	const MEMORY = 'wpconn_memory';
	const MAX_MEMORY = 200;

	/* -------------------------------------------------------------- skills */

	/** id => [ name, description, body, source (builtin|site), on ] */
	public static function skills() {
		$out  = array();
		$off  = (array) WPConn_Settings::get( 'skills_off' );
		foreach ( glob( WPCONN_DIR . '/skills/*.md' ) ?: array() as $file ) {
			$id  = 'builtin-' . basename( $file, '.md' );
			$md  = (string) file_get_contents( $file ); // phpcs:ignore
			$fm  = self::frontmatter( $md );
			$out[ $id ] = array(
				'name'        => $fm['name'] ?? basename( $file, '.md' ),
				'description' => $fm['description'] ?? '',
				'body'        => $fm['body'],
				'source'      => 'builtin',
				'on'          => ! in_array( $id, $off, true ),
			);
		}
		$site = get_option( self::SKILLS, array() );
		foreach ( is_array( $site ) ? $site : array() as $id => $s ) {
			$out[ $id ] = array(
				'name'        => (string) ( $s['name'] ?? $id ),
				'description' => (string) ( $s['description'] ?? '' ),
				'body'        => (string) ( $s['body'] ?? '' ),
				'source'      => 'site',
				'on'          => ! in_array( $id, $off, true ),
			);
		}
		return $out;
	}

	private static function frontmatter( $md ) {
		$out = array( 'body' => $md );
		if ( preg_match( '/^---\s*\n(.*?)\n---\s*\n(.*)$/s', $md, $m ) ) {
			foreach ( preg_split( '/\r?\n/', $m[1] ) as $line ) {
				if ( preg_match( '/^([a-z_]+):\s*(.*)$/i', $line, $kv ) ) {
					$out[ strtolower( $kv[1] ) ] = trim( $kv[2], " \"'" );
				}
			}
			$out['body'] = ltrim( $m[2] );
		}
		return $out;
	}

	public static function save_skill( $id, $name, $description, $body ) {
		$site = get_option( self::SKILLS, array() );
		$site = is_array( $site ) ? $site : array();
		$id   = $id ? sanitize_key( $id ) : 'site-' . sanitize_title( $name );
		if ( 0 === strpos( $id, 'builtin-' ) ) {
			return new WP_Error( 'wpconn_skill', 'Built-in skills can’t be changed. Save a copy under a new name instead.' );
		}
		if ( '' === trim( $name ) || '' === trim( $body ) ) {
			return new WP_Error( 'wpconn_skill', 'A skill needs a name and a body.' );
		}
		if ( strlen( $body ) > 50000 ) {
			return new WP_Error( 'wpconn_skill', 'Skills are limited to 50 KB.' );
		}
		$site[ $id ] = array(
			'name'        => sanitize_text_field( $name ),
			'description' => sanitize_text_field( $description ),
			'body'        => wp_kses_no_null( str_replace( "\r", '', $body ) ),
			'updated'     => time(),
		);
		update_option( self::SKILLS, $site, false );
		return $id;
	}

	public static function delete_skill( $id ) {
		$site = get_option( self::SKILLS, array() );
		unset( $site[ $id ] );
		update_option( self::SKILLS, $site, false );
	}

	public static function set_skill_on( $id, $on ) {
		$off = array_values( array_diff( (array) WPConn_Settings::get( 'skills_off' ), array( $id ) ) );
		if ( ! $on ) {
			$off[] = $id;
		}
		WPConn_Settings::save( array( 'skills_off' => $off ) );
	}

	/* -------------------------------------------------------------- memory */

	public static function memory() {
		$m = get_option( self::MEMORY, array() );
		return is_array( $m ) ? $m : array();
	}

	public static function remember( $key, $value ) {
		if ( ! WPConn_Settings::get( 'memory_on' ) ) {
			return new WP_Error( 'wpconn_memory_off', 'Memory is switched off on this site (Context & skills tab).' );
		}
		$key   = mb_substr( sanitize_text_field( $key ), 0, 80 );
		$value = mb_substr( sanitize_textarea_field( $value ), 0, 1000 );
		if ( '' === $key || '' === $value ) {
			return new WP_Error( 'wpconn_input', 'Give a short key and a value.' );
		}
		$m = self::memory();
		$id = sanitize_title( $key );
		$m[ $id ] = array( 'key' => $key, 'value' => $value, 'updated' => time(), 'by' => WPConn_Auth::current_name() );
		if ( count( $m ) > self::MAX_MEMORY ) {
			uasort( $m, function ( $a, $b ) { return $a['updated'] <=> $b['updated']; } );
			$m = array_slice( $m, -self::MAX_MEMORY, null, true );
		}
		update_option( self::MEMORY, $m, false );
		return $id;
	}

	public static function forget( $id ) {
		$m = self::memory();
		$found = isset( $m[ $id ] );
		unset( $m[ $id ] );
		update_option( self::MEMORY, $m, false );
		return $found;
	}

	public static function clear_memory() {
		delete_option( self::MEMORY );
	}

	/* ------------------------------------------------------------- context */

	/** Plain-text briefing the AI reads first (also previewed in wp-admin). */
	public static function briefing() {
		global $wp_version;
		$s     = WPConn_Settings::all();
		$theme = wp_get_theme();
		$lines = array();
		$lines[] = 'Site: ' . get_bloginfo( 'name' ) . ' (' . home_url() . ') · WordPress ' . $wp_version . ' · PHP ' . PHP_VERSION;
		$lines[] = 'Theme: ' . $theme->get( 'Name' ) . ( $theme->parent() ? ' (child of ' . $theme->parent()->get( 'Name' ) . ')' : '' );
		$stack = array();
		foreach ( array(
			'Elementor'     => defined( 'ELEMENTOR_VERSION' ),
			'Bricks'        => defined( 'BRICKS_VERSION' ),
			'Divi'          => defined( 'ET_BUILDER_VERSION' ),
			'Beaver Builder' => class_exists( 'FLBuilder' ),
			'Breakdance'    => defined( '__BREAKDANCE_VERSION' ),
			'Oxygen'        => defined( 'CT_VERSION' ),
			'WooCommerce'   => class_exists( 'WooCommerce' ),
			'ACF'           => class_exists( 'ACF' ),
			'JetEngine'     => class_exists( 'Jet_Engine' ),
			'Meta Box'      => defined( 'RWMB_VER' ),
			'WPML'          => defined( 'ICL_SITEPRESS_VERSION' ),
		) as $name => $on ) {
			if ( $on ) {
				$stack[] = $name;
			}
		}
		$seo = class_exists( 'WPConn_SEO' ) ? array_values( WPConn_SEO::active() ) : array();
		$lines[] = 'Builder & plugins: ' . ( $stack ? implode( ', ', $stack ) : 'none detected (block editor)' ) . ( $seo ? ' · SEO: ' . implode( ', ', $seo ) : '' );
		$lines[] = 'Mode: ' . ( ! empty( $s['read_mode'] ) ? 'READ MODE: only read tools work.' : 'read and write' ) . ' · New posts and pages start as drafts unless the user asks to publish.';
		$lines[] = 'Every change you make is recorded in Change history and can be undone by the site owner.';
		$instr = trim( (string) $s['site_instructions'] );
		if ( '' !== $instr ) {
			$lines[] = '';
			$lines[] = 'Site instructions from the owner (follow these):';
			$lines[] = $instr;
		}
		$skills = array_filter( self::skills(), function ( $k ) { return $k['on']; } );
		if ( $skills ) {
			$lines[] = '';
			$lines[] = 'Skills (call get-skill with the id before doing that kind of task):';
			foreach ( $skills as $id => $k ) {
				$lines[] = '- ' . $id . ': ' . $k['name'] . ( $k['description'] ? ' — ' . $k['description'] : '' );
			}
		}
		if ( ! empty( $s['memory_on'] ) ) {
			$mem = self::memory();
			$lines[] = '';
			$lines[] = $mem ? 'What you remembered about this site:' : 'Memory is on but empty. Use remember to save facts you learn (builder, fonts, templates, conventions).';
			foreach ( $mem as $id => $m ) {
				$lines[] = '- ' . $m['key'] . ': ' . $m['value'];
			}
		}
		return implode( "\n", $lines );
	}
}
