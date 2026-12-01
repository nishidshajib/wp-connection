<?php
/**
 * Change history with undo.
 *
 * While an AI app is making a request (a valid WP Connection token), every change
 * to posts, post meta, term meta, terms and options is recorded with its previous
 * value, whichever tool caused it. Changes made by people in wp-admin are not
 * recorded. One change, or everything from one AI session, can be undone.
 *
 * Table {prefix}wpconn_change_history. Kept for the number of days in settings
 * (history_days, default 30); old rows are removed by the daily cleanup.
 */

defined( 'ABSPATH' ) || exit;

class WPConn_History {

	/** Options never recorded (noise or secrets). */
	const SKIP_OPTIONS = '/^(_transient_|_site_transient_|cron$|rewrite_rules$|wpconn_|elementor_.*_cache|.*_lock$|recently_activated$|active_plugins$|_wp_session_|auto_core_update|can_compress_scripts$)/';
	/** Meta keys never recorded. */
	const SKIP_META = '/^(_edit_lock|_edit_last|_wp_old_slug|_elementor_css|_elementor_page_assets|_wpconn_|_encloseme|_pingme)$/';
	const MAX_BYTES = 2097152; // Larger old values are not stored (undo not offered).

	private static $session = null;

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'wpconn_change_history';
	}

	public static function init() {
		add_action( WPConn_Install::CRON, array( __CLASS__, 'cleanup' ) );
		add_action( 'post_updated', array( __CLASS__, 'post_updated' ), 10, 3 );
		add_action( 'wp_insert_post', array( __CLASS__, 'post_inserted' ), 10, 3 );
		add_action( 'transition_post_status', array( __CLASS__, 'status_changed' ), 10, 3 );
		foreach ( array( 'post', 'term' ) as $type ) {
			add_filter( "update_{$type}_metadata", array( __CLASS__, 'meta_update' ), PHP_INT_MAX, 5 );
			add_filter( "add_{$type}_metadata", array( __CLASS__, 'meta_add' ), PHP_INT_MAX, 5 );
			add_filter( "delete_{$type}_metadata", array( __CLASS__, 'meta_delete' ), PHP_INT_MAX, 5 );
		}
		add_filter( 'pre_update_option', array( __CLASS__, 'option_update' ), PHP_INT_MAX, 3 );
		add_action( 'add_option', array( __CLASS__, 'option_add' ), 10, 2 );
		add_action( 'edit_terms', array( __CLASS__, 'term_before' ), 10, 2 );
		add_action( 'created_term', array( __CLASS__, 'term_created' ), 10, 3 );
	}

	/** Only changes made during an AI request are recorded, and never while undoing. */
	private static $undoing = false;

	private static function active() {
		return ! self::$undoing && class_exists( 'WPConn_Auth' ) && WPConn_Auth::current();
	}

	private static function session() {
		if ( null === self::$session ) {
			$sid = isset( $_SERVER['HTTP_MCP_SESSION_ID'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_MCP_SESSION_ID'] ) ) : ''; // phpcs:ignore
			$tok = WPConn_Auth::current();
			self::$session = substr( $sid ? $sid : ( ( $tok['id'] ?? 'x' ) . '-' . gmdate( 'YmdH' ) ), 0, 64 );
		}
		return self::$session;
	}

	private static function record( $type, $object_id, $item, $key, $old, $new, $summary ) {
		global $wpdb;
		$old_s = null === $old ? null : maybe_serialize( $old );
		$wpdb->insert(
			self::table(),
			array(
				'created'   => current_time( 'mysql', true ),
				'session'   => self::session(),
				'token'     => mb_substr( WPConn_Auth::current_name(), 0, 100 ),
				'type'      => $type,
				'object_id' => (int) $object_id,
				'item'      => mb_substr( (string) $item, 0, 255 ),
				'item_key'  => mb_substr( (string) $key, 0, 255 ),
				'had_old'   => null === $old ? 0 : 1,
				'old_value' => null !== $old_s && strlen( $old_s ) <= self::MAX_BYTES ? $old_s : null,
				'too_big'   => null !== $old_s && strlen( $old_s ) > self::MAX_BYTES ? 1 : 0,
				'summary'   => mb_substr( (string) $summary, 0, 500 ),
			)
		); // phpcs:ignore
	}

	private static function short( $v ) {
		if ( is_array( $v ) || is_object( $v ) ) {
			return '[' . strlen( (string) wp_json_encode( $v ) ) . ' bytes]';
		}
		$v = wp_strip_all_tags( (string) $v );
		return mb_strlen( $v ) > 80 ? mb_substr( $v, 0, 77 ) . '…' : ( '' === $v ? '(empty)' : $v );
	}

	/* ------------------------------------------------------------- posts */

	const POST_FIELDS = array( 'post_title' => 'Title', 'post_content' => 'Content', 'post_excerpt' => 'Excerpt', 'post_name' => 'Slug', 'post_parent' => 'Parent', 'menu_order' => 'Order', 'post_date' => 'Date', 'post_author' => 'Author', 'comment_status' => 'Comments' );

	public static function post_updated( $id, $after, $before ) {
		if ( ! self::active() || 'revision' === $after->post_type ) {
			return;
		}
		$old = array();
		$changed = array();
		foreach ( self::POST_FIELDS as $f => $label ) {
			if ( (string) $before->$f !== (string) $after->$f ) {
				$old[ $f ]  = $before->$f;
				$changed[] = 'post_content' === $f ? $label . ' changed' : $label . ': ' . self::short( $before->$f ) . ' → ' . self::short( $after->$f );
			}
		}
		if ( $old ) {
			self::record( 'post', $id, $after->post_title, 'fields', $old, null, implode( '; ', $changed ) );
		}
	}

	public static function status_changed( $new, $old, $post ) {
		if ( ! self::active() || $new === $old || 'new' === $old || 'auto-draft' === $old || 'revision' === $post->post_type ) {
			return;
		}
		self::record( 'post', $post->ID, $post->post_title, 'status', $old, $new, 'Status: ' . $old . ' → ' . $new );
	}

	public static function post_inserted( $id, $post, $update ) {
		if ( $update || ! self::active() || in_array( $post->post_type, array( 'revision', 'nav_menu_item' ), true ) || 'auto-draft' === $post->post_status ) {
			return;
		}
		self::record( 'post', $id, $post->post_title, 'created', null, null, 'Created ' . $post->post_type . ' (' . $post->post_status . ')' );
	}

	/* -------------------------------------------------------------- meta */

	private static function meta_type_from_filter() {
		return 0 === strpos( current_filter(), 'update_term' ) || 0 === strpos( current_filter(), 'add_term' ) || 0 === strpos( current_filter(), 'delete_term' ) ? 'term' : 'post';
	}

	private static function label( $mt, $id ) {
		if ( 'term' === $mt ) {
			$t = get_term( $id );
			return $t && ! is_wp_error( $t ) ? $t->name : '#' . $id;
		}
		$p = get_post( $id );
		return $p ? $p->post_title : '#' . $id;
	}

	private static function meta_before( $mt, $id, $key, $summary ) {
		if ( ! self::active() || preg_match( self::SKIP_META, $key ) ) {
			return;
		}
		$old = get_metadata_raw( $mt, $id, $key, false );
		self::record( $mt . 'meta', $id, self::label( $mt, $id ), $key, $old ? $old : null, null, $summary );
	}

	public static function meta_update( $check, $id, $key, $value, $prev ) {
		if ( null === $check ) {
			$mt = self::meta_type_from_filter();
			if ( ! metadata_exists( $mt, $id, $key ) ) {
				return $check; // update_metadata() will call add_metadata(), which records it.
			}
			$cur = get_metadata_raw( $mt, $id, $key, true );
			if ( $cur !== $value && maybe_serialize( $cur ) !== maybe_serialize( $value ) ) {
				self::meta_before( $mt, $id, $key, $key . ': ' . self::short( $cur ) . ' → ' . self::short( $value ) );
			}
		}
		return $check;
	}

	public static function meta_add( $check, $id, $key, $value, $unique ) {
		if ( null === $check ) {
			self::meta_before( self::meta_type_from_filter(), $id, $key, $key . ' added: ' . self::short( $value ) );
		}
		return $check;
	}

	public static function meta_delete( $check, $id, $key, $value, $all ) {
		if ( null === $check && $id ) {
			self::meta_before( self::meta_type_from_filter(), $id, $key, $key . ' deleted' );
		}
		return $check;
	}

	/* ----------------------------------------------------------- options */

	public static function option_update( $value, $option, $old ) {
		if ( false !== $old && self::active() && ! preg_match( self::SKIP_OPTIONS, $option ) && maybe_serialize( $value ) !== maybe_serialize( $old ) ) {
			self::record( 'option', 0, $option, $option, $old, null, $option . ': ' . self::short( $old ) . ' → ' . self::short( $value ) );
		}
		return $value;
	}

	public static function option_add( $option, $value ) {
		if ( self::active() && ! preg_match( self::SKIP_OPTIONS, $option ) ) {
			self::record( 'option', 0, $option, $option, null, null, $option . ' added: ' . self::short( $value ) );
		}
	}

	/* ------------------------------------------------------------- terms */

	public static function term_before( $term_id, $taxonomy ) {
		if ( ! self::active() ) {
			return;
		}
		$t = get_term( $term_id, $taxonomy );
		if ( $t && ! is_wp_error( $t ) ) {
			self::record( 'term', $term_id, $t->name, $taxonomy, array( 'name' => $t->name, 'slug' => $t->slug, 'description' => $t->description, 'parent' => $t->parent ), null, $taxonomy . ' “' . $t->name . '” edited' );
		}
	}

	public static function term_created( $term_id, $tt_id, $taxonomy ) {
		if ( self::active() ) {
			$t = get_term( $term_id, $taxonomy );
			self::record( 'term', $term_id, $t ? $t->name : '#' . $term_id, $taxonomy, null, null, 'Created ' . $taxonomy . ( $t ? ' “' . $t->name . '”' : '' ) );
		}
	}

	/* ------------------------------------------------------- read & undo */

	public static function query( $args = array() ) {
		global $wpdb;
		$t     = self::table();
		$where = array( '1=1' );
		$vals  = array();
		if ( ! empty( $args['type'] ) ) {
			$where[] = 'type LIKE %s';
			$vals[]  = $wpdb->esc_like( $args['type'] ) . '%';
		}
		if ( ! empty( $args['session'] ) ) {
			$where[] = 'session = %s';
			$vals[]  = $args['session'];
		}
		$limit = max( 1, min( 1000, (int) ( $args['limit'] ?? 200 ) ) );
		$sql   = "SELECT id, created, session, token, type, object_id, item, item_key, had_old, too_big, undone, summary FROM {$t} WHERE " . implode( ' AND ', $where ) . " ORDER BY id DESC LIMIT {$limit}";
		return $wpdb->get_results( $vals ? $wpdb->prepare( $sql, $vals ) : $sql, ARRAY_A ); // phpcs:ignore
	}

	/** Undo one change. Returns true or WP_Error. */
	public static function undo( $id ) {
		global $wpdb;
		$r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore
		if ( ! $r ) {
			return new WP_Error( 'wpconn_history', 'Change not found.' );
		}
		if ( $r['undone'] ) {
			return new WP_Error( 'wpconn_history', 'Already undone.' );
		}
		if ( $r['too_big'] ) {
			return new WP_Error( 'wpconn_history', 'The previous value was too large to keep, so this change can’t be undone here.' );
		}
		$old = $r['had_old'] ? maybe_unserialize( $r['old_value'] ) : null;
		$id_ = (int) $r['object_id'];
		self::$undoing = true;
		switch ( $r['type'] ) {
			case 'post':
				if ( 'created' === $r['item_key'] ) {
					$res = wp_trash_post( $id_ ) ? true : new WP_Error( 'wpconn_history', 'Could not move the post to the trash.' );
				} elseif ( 'status' === $r['item_key'] ) {
					$res = wp_update_post( array( 'ID' => $id_, 'post_status' => (string) $old ), true );
				} else {
					$res = wp_update_post( wp_slash( array( 'ID' => $id_ ) + (array) $old ), true );
				}
				break;
			case 'postmeta':
			case 'termmeta':
				$mt = 'postmeta' === $r['type'] ? 'post' : 'term';
				delete_metadata( $mt, $id_, $r['item_key'] );
				foreach ( (array) $old as $v ) {
					add_metadata( $mt, $id_, $r['item_key'], wp_slash( maybe_unserialize( $v ) ) );
				}
				$res = true;
				break;
			case 'option':
				$res = null === $old ? delete_option( $r['item_key'] ) : update_option( $r['item_key'], $old );
				$res = true;
				break;
			case 'term':
				if ( null === $old ) {
					$res = wp_delete_term( $id_, $r['item_key'] );
				} else {
					$res = wp_update_term( $id_, $r['item_key'], (array) $old );
				}
				$res = is_wp_error( $res ) ? $res : true;
				break;
			default:
				$res = new WP_Error( 'wpconn_history', 'Unknown change type.' );
		}
		self::$undoing = false;
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$wpdb->update( self::table(), array( 'undone' => 1 ), array( 'id' => $r['id'] ) ); // phpcs:ignore
		if ( in_array( $r['type'], array( 'post', 'postmeta' ), true ) ) {
			clean_post_cache( $id_ );
		}
		WPConn_Log::add( 'undo', $r['summary'], true, 'Undone in wp-admin', null, true );
		return true;
	}

	/** Undo every change of one session, newest first. Returns [done, failed]. */
	public static function undo_session( $session ) {
		$done = 0;
		$fail = 0;
		foreach ( self::query( array( 'session' => $session, 'limit' => 1000 ) ) as $r ) {
			if ( $r['undone'] ) {
				continue;
			}
			is_wp_error( self::undo( (int) $r['id'] ) ) ? $fail++ : $done++;
		}
		return array( $done, $fail );
	}

	public static function cleanup() {
		global $wpdb;
		$days = max( 1, (int) WPConn_Settings::get( 'history_days' ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table() . ' WHERE created < %s', gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) ); // phpcs:ignore
	}
}
