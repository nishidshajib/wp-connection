<?php
/**
 * Connection doctor: finds out why an AI app can't connect.
 *
 * Runs checks on this server, sends a test request to its own MCP address
 * (through the web server, like an AI app would) to see whether the API key and
 * Authorization headers survive, whether responses are cached and how fast they
 * are, and reads recent refused connections from the activity log.
 * It can't test from the internet itself: a firewall that only blocks cloud
 * servers shows up as "AI app requests never reach WordPress".
 *
 * Also handles the emergency-stop link (?wpconn-stop=<secret>).
 */

defined( 'ABSPATH' ) || exit;

class WPConn_Doctor {

	const PROBE_HEADER = 'HTTP_X_WPCONN_DOCTOR';

	public static function init() {
		add_action( 'plugins_loaded', array( __CLASS__, 'emergency_stop' ), 1 );
		add_action( 'plugins_loaded', array( __CLASS__, 'note_probe' ), 2 );
	}

	/* ------------------------------------------------------ emergency stop */

	public static function emergency_stop() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the secret in the link is the check (it must work when logged out).
		$param = ! empty( $_GET['wpconn-stop'] ) ? 'wpconn-stop' : ( ! empty( $_GET['wpc-stop'] ) ? 'wpc-stop' : '' ); // wpc-stop: links made before 1.3.1.
		if ( '' === $param ) {
			return;
		}
		$given = sanitize_text_field( wp_unslash( $_GET[ $param ] ) );
		// phpcs:enable
		$key   = (string) WPConn_Settings::get( 'stop_key' );
		if ( strlen( $key ) < 20 || ! hash_equals( $key, $given ) ) {
			return;
		}
		WPConn_Settings::save( array( 'enabled' => false ) );
		if ( class_exists( 'WPConn_Log' ) ) {
			WPConn_Log::add( 'emergency-stop', 'all', true, 'All AI connections switched off with the emergency-stop link', null, true );
		}
		nocache_headers();
		wp_die( '<h1>WP Connection is switched off</h1><p>No AI app can use this site now. Switch connections back on in Tools → WP Connection.</p>', 'WP Connection stopped', array( 'response' => 200 ) );
	}

	public static function stop_url() {
		return add_query_arg( 'wpconn-stop', WPConn_Settings::stop_key(), home_url( '/' ) );
	}

	/* ------------------------------------------------------------- probe */

	public static function is_probe() {
		$n = isset( $_SERVER[ self::PROBE_HEADER ] ) ? sanitize_key( wp_unslash( $_SERVER[ self::PROBE_HEADER ] ) ) : ''; // phpcs:ignore
		return $n && false !== get_transient( 'wpconn_probe_' . $n );
	}

	/** On the test request: record which headers arrived. */
	public static function note_probe() {
		if ( ! self::is_probe() ) {
			return;
		}
		$n = sanitize_key( wp_unslash( $_SERVER[ self::PROBE_HEADER ] ) ); // phpcs:ignore
		$auth = '';
		foreach ( array( 'HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION' ) as $h ) {
			if ( ! empty( $_SERVER[ $h ] ) ) {
				$auth = sanitize_text_field( wp_unslash( $_SERVER[ $h ] ) );
			}
		}
		set_transient(
			'wpconn_probe_' . $n,
			array(
				'reached'   => true,
				'api_key'   => isset( $_SERVER['HTTP_X_API_KEY'] ) && 'wpconn_doctorprobe' === sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_API_KEY'] ) ),
				'authz'     => 'Bearer wpconn_doctorprobe' === $auth,
			),
			5 * MINUTE_IN_SECONDS
		);
	}

	/* ------------------------------------------------------------- checks */

	private static function c( $name, $detail, $status, $result ) {
		return compact( 'name', 'detail', 'status', 'result' );
	}

	/** Run every check. Returns list of [name, detail, status ok|warn|bad|info, result]. */
	public static function run() {
		$out   = array();
		$url   = rest_url( WPConn_Auth::route_namespace() . '/mcp' );
		$https = 0 === strpos( home_url(), 'https://' );
		$out[] = self::c( 'HTTPS', home_url(), $https ? 'ok' : 'bad', $https ? 'Yes' : 'No: AI apps need https' );
		$pretty = (bool) get_option( 'permalink_structure' );
		$out[] = self::c( 'Pretty permalinks', 'Settings → Permalinks', $pretty ? 'ok' : 'warn', $pretty ? 'On' : 'Off: OAuth sign-in needs them' );
		$mcp = class_exists( '\WP\MCP\Core\McpAdapter' );
		$out[] = self::c( 'MCP Adapter plugin', 'Provides the MCP server', $mcp ? 'ok' : 'bad', $mcp ? 'Active' : 'Not active' );
		$routes = rest_get_server()->get_routes();
		$reg = isset( $routes[ '/' . WPConn_Auth::route_namespace() . '/mcp' ] );
		$out[] = self::c( 'MCP route registered', $url, $reg ? 'ok' : 'bad', $reg ? 'Yes' : 'No' );
		$on = WPConn_Settings::get( 'enabled' );
		$out[] = self::c( 'Connections switched on', 'Header button on this screen', $on ? 'ok' : 'bad', $on ? 'On' : 'Off' );
		if ( WPConn_Settings::get( 'read_mode' ) ) {
			$out[] = self::c( 'Read Mode', 'Safety tab', 'info', 'On: only read tools work' );
		}
		$tokens = WPConn_Auth::tokens();
		$out[] = self::c( 'Tokens', 'Access & tokens tab', $tokens || WPConn_Settings::get( 'oauth_on' ) ? 'ok' : 'bad', $tokens ? count( $tokens ) . ' active' : ( WPConn_Settings::get( 'oauth_on' ) ? 'None yet (OAuth sign-in is on)' : 'None: create one' ) );

		// Test request through the web server.
		$nonce = strtolower( wp_generate_password( 16, false, false ) );
		set_transient( 'wpconn_probe_' . $nonce, array( 'reached' => false ), 5 * MINUTE_IN_SECONDS );
		$t0  = microtime( true );
		$res = wp_remote_post(
			$url,
			array(
				'timeout'   => 15,
				'sslverify' => apply_filters( 'https_local_ssl_verify', false ),
				'headers'   => array(
					'Content-Type'  => 'application/json',
					'Accept'        => 'application/json, text/event-stream',
					'X-WPConn-Doctor'  => $nonce,
					'x-api-key'     => 'wpconn_doctorprobe',
					'Authorization' => 'Bearer wpconn_doctorprobe',
				),
				'body'      => wp_json_encode( array( 'jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => array( 'protocolVersion' => '2025-06-18', 'capabilities' => new stdClass(), 'clientInfo' => array( 'name' => 'wpconn-doctor', 'version' => WPCONN_VERSION ) ) ) ),
			)
		);
		$ms   = (int) round( ( microtime( true ) - $t0 ) * 1000 );
		// The test request ran in another PHP process. Without a persistent object cache this
		// process still holds the value it set above, so drop that copy before reading.
		if ( ! wp_using_ext_object_cache() ) {
			wp_cache_delete( '_transient_wpconn_probe_' . $nonce, 'options' );
			wp_cache_delete( '_transient_timeout_wpconn_probe_' . $nonce, 'options' );
		}
		$seen = get_transient( 'wpconn_probe_' . $nonce );
		delete_transient( 'wpconn_probe_' . $nonce );
		if ( is_wp_error( $res ) ) {
			$out[] = self::c( 'Test request to the MCP address', 'Sent from this server through the web server', 'warn', 'Could not run: ' . $res->get_error_message() . ' (some hosts block requests to themselves; this doesn’t affect AI apps)' );
		} else {
			$code    = (int) wp_remote_retrieve_response_code( $res );
			$reached = is_array( $seen ) && ! empty( $seen['reached'] );
			if ( ! $reached && false !== strpos( (string) wp_remote_retrieve_body( $res ), '"code":"wpconn_' ) ) {
				// WP Connection itself answered, so the request did reach WordPress; only the header check is unknown.
				$reached = true;
				$seen    = array( 'reached' => true, 'api_key' => null, 'authz' => null );
			}
			if ( ! $reached ) {
				$out[] = self::c( 'Test request reaches WordPress', 'Answer: HTTP ' . $code, 'bad', 'Blocked before WordPress: the server or a firewall answered ' . $code . '. Ask your host to allow /wp-json/' . WPConn_Auth::route_namespace() . '/mcp' );
			} else {
				$out[] = self::c( 'Test request reaches WordPress', 'Answer: HTTP ' . $code . ' (401 is expected for the test key)', 401 === $code ? 'ok' : 'warn', 401 === $code ? 'Yes' : 'Reached, but answered ' . $code );
				if ( null === $seen['api_key'] ) {
					$out[] = self::c( 'Headers arrive', 'x-api-key and Authorization', 'info', 'Not checked on this host. If an app with a correct token is refused with “No API key sent”, the server removed the header.' );
				} else {
					$out[] = self::c( 'x-api-key header arrives', 'Some servers strip custom headers', $seen['api_key'] ? 'ok' : 'bad', $seen['api_key'] ? 'Yes' : 'Removed by the server: ask the host to pass the x-api-key header' );
					$out[] = self::c( 'Authorization header arrives', 'Needed for OAuth and Bearer tokens', $seen['authz'] ? 'ok' : 'warn', $seen['authz'] ? 'Yes' : 'Removed by the server: use x-api-key, or add "CGIPassAuth On" (Apache)' );
				}
			}
			$cache = strtolower( (string) wp_remote_retrieve_header( $res, 'x-cache' ) . ' ' . (string) wp_remote_retrieve_header( $res, 'cf-cache-status' ) . ' ' . (string) wp_remote_retrieve_header( $res, 'x-litespeed-cache' ) . ' ' . (string) wp_remote_retrieve_header( $res, 'x-proxy-cache' ) );
			$cached = false !== strpos( $cache, 'hit' );
			$out[] = self::c( 'Not cached', 'MCP answers must never come from a cache', $cached ? 'bad' : 'ok', $cached ? 'A cache answered: exclude /wp-json/ from caching' : 'OK' );
			$out[] = self::c( 'Response time', 'Test request', $ms > 3000 ? 'warn' : 'ok', $ms . ' ms' . ( $ms > 3000 ? ' (slow: some AI apps give up after a few seconds)' : '' ) );
		}

		if ( WPConn_Settings::get( 'oauth_on' ) ) {
			$w = wp_remote_get( home_url( '/.well-known/oauth-protected-resource' ), array( 'timeout' => 10, 'sslverify' => apply_filters( 'https_local_ssl_verify', false ) ) );
			$ok = ! is_wp_error( $w ) && 200 === (int) wp_remote_retrieve_response_code( $w ) && false !== strpos( (string) wp_remote_retrieve_body( $w ), 'authorization_servers' );
			$out[] = self::c( 'OAuth discovery', '/.well-known/oauth-protected-resource', $ok ? 'ok' : 'bad', $ok ? 'Found' : 'Not reachable: WordPress must be at the domain root with pretty permalinks' );
		}

		// What actually happened with real AI apps.
		$good = WPConn_Log::stats_24h();
		$ref  = WPConn_Log::query( array( 'tool' => 'auth-refused', 'limit' => 1 ) );
		$last_ok = self::last_ai_success();
		$out[] = self::c( 'Last successful AI request', 'From the activity log', $last_ok ? 'ok' : 'warn', $last_ok ? get_date_from_gmt( $last_ok, 'Y-m-d H:i' ) : 'Never' );
		$out[] = self::c( 'Last refused connection', $ref ? $ref[0]['target'] : 'From the activity log', $ref ? 'warn' : 'ok', $ref ? get_date_from_gmt( $ref[0]['created'], 'Y-m-d H:i' ) . ': ' . $ref[0]['message'] : 'None' );
		if ( ! $last_ok && ! $ref ) {
			$out[] = self::c( 'Requests from AI apps', 'If your app says it “couldn’t reach” the server', 'info', 'No AI request has reached WordPress yet. If the app reports an error, your host’s firewall is probably blocking cloud servers. Send the report below to your host.' );
		}
		set_transient( 'wpconn_doctor_last', array( 'time' => time(), 'checks' => $out ), DAY_IN_SECONDS );
		return $out;
	}

	private static function last_ai_success() {
		global $wpdb;
		$t = WPConn_Log::table();
		return $wpdb->get_var( "SELECT MAX(created) FROM {$t} WHERE ok = 1 AND token <> '' AND tool NOT IN ('token-created','token-revoked','test-connection','oauth-register','install-mcp-adapter','undo','emergency-stop')" ); // phpcs:ignore
	}

	public static function last() {
		$l = get_transient( 'wpconn_doctor_last' );
		return is_array( $l ) ? $l : null;
	}

	/** Plain-text report to send to a hosting provider. */
	public static function report( $checks ) {
		$lines = array( 'Connection report for ' . home_url() . ' (WP Connection ' . WPCONN_VERSION . ', ' . gmdate( 'Y-m-d H:i' ) . ' UTC)', 'MCP endpoint: ' . rest_url( WPConn_Auth::route_namespace() . '/mcp' ) . ' (POST, JSON, header x-api-key)', '' );
		foreach ( $checks as $c ) {
			$lines[] = '[' . strtoupper( $c['status'] ) . '] ' . $c['name'] . ': ' . $c['result'];
		}
		$lines[] = '';
		$lines[] = 'Please allow requests from AI services (Anthropic, OpenAI, Google) to the endpoint above, and pass the x-api-key and Authorization headers through unchanged.';
		return implode( "\n", $lines );
	}
}
