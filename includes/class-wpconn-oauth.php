<?php
/**
 * OAuth 2.1 sign-in for AI apps that can't send a custom header.
 *
 * Off by default (Access tab → Sign-in methods). Implements what MCP clients use:
 * - Protected resource metadata   /.well-known/oauth-protected-resource
 * - Authorization server metadata /.well-known/oauth-authorization-server
 * - Dynamic client registration   POST /wp-json/wpconn-oauth/v1/register
 * - Authorization (consent page)  /wpconn-oauth/authorize  (or /?wpconn_oauth=authorize)
 * - Token endpoint (PKCE S256)    POST /wp-json/wpconn-oauth/v1/token
 *
 * Public clients only (no client secret), PKCE required, codes are single-use and
 * expire after 10 minutes. Redirect URIs must be on an allowed host or loopback.
 * The access token is a normal WP Connection token, so it shows on the Access
 * tab, can be revoked there and follows the same domain, expiry and rate rules.
 */

defined( 'ABSPATH' ) || exit;

class WPConn_OAuth {

	/** Sign-in callback domains of the main AI apps. Every sign-in still needs an administrator to approve it. */
	const DEFAULT_REDIRECT_HOSTS = array( 'claude.ai', 'claude.com', 'chatgpt.com' );

	const CLIENTS = 'wpconn_oauth_clients';
	const NS      = 'wpconn-oauth/v1';

	public static function init() {
		add_action( 'parse_request', array( __CLASS__, 'front_routes' ), 0 );
		add_action( 'shutdown', array( __CLASS__, 'trace' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'rest_routes' ) );
		add_filter( 'rest_post_dispatch', array( __CLASS__, 'challenge' ), 20, 3 );
	}

	public static function enabled() {
		return WPConn_Settings::get( 'oauth_on' ) && WPConn_Settings::get( 'enabled' ) && ! WPConn_Guard::is_blocked();
	}

	/* -------------------------------------------------------------- URLs */

	public static function issuer() {
		return untrailingslashit( home_url() );
	}

	public static function resource() {
		return rest_url( WPConn_Auth::route_namespace() . '/mcp' );
	}

	public static function authorize_url() {
		return get_option( 'permalink_structure' ) ? home_url( '/wpconn-oauth/authorize' ) : add_query_arg( 'wpconn_oauth', 'authorize', home_url( '/' ) );
	}

	public static function resource_metadata_url() {
		return home_url( '/.well-known/oauth-protected-resource' );
	}

	/* ------------------------------------------------------------ clients */

	public static function clients() {
		$c = get_option( self::CLIENTS, array() );
		return is_array( $c ) ? $c : array();
	}

	/**
	 * Look up an app by client_id: a registered app (dynamic registration), or a
	 * Client ID Metadata Document, where the client_id is an https URL that
	 * describes the app (what Claude calls "Use Claude's published identity").
	 */
	public static function client( $id ) {
		$id      = (string) $id;
		$clients = self::clients();
		if ( isset( $clients[ $id ] ) ) {
			return $clients[ $id ];
		}
		if ( 0 !== strpos( $id, 'https://' ) || strlen( $id ) > 500 ) {
			return null;
		}
		$key  = 'wpconn_cimd_' . md5( $id );
		$doc  = get_transient( $key );
		if ( ! is_array( $doc ) ) {
			$res = wp_safe_remote_get( $id, array( 'timeout' => 10, 'redirection' => 0, 'limit_response_size' => 65536, 'headers' => array( 'Accept' => 'application/json' ) ) );
			$doc = is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ? null : json_decode( (string) wp_remote_retrieve_body( $res ), true );
			if ( ! is_array( $doc ) || ( $doc['client_id'] ?? '' ) !== $id || empty( $doc['redirect_uris'] ) || ! is_array( $doc['redirect_uris'] ) ) {
				self::note( 'oauth-client', (string) wp_parse_url( $id, PHP_URL_HOST ), false, 'Could not read the app’s published identity (client ID metadata document).' );
				return null;
			}
			set_transient( $key, $doc, HOUR_IN_SECONDS );
		}
		$uris = array_values( array_filter( array_map( 'strval', $doc['redirect_uris'] ), array( __CLASS__, 'redirect_ok' ) ) );
		if ( ! $uris ) {
			return null;
		}
		$name = sanitize_text_field( (string) ( $doc['client_name'] ?? '' ) );
		return array( 'name' => $name ? mb_substr( $name, 0, 80 ) : (string) wp_parse_url( $id, PHP_URL_HOST ), 'redirect_uris' => $uris, 'published' => true );
	}

	/**
	 * Record every request an app makes to a sign-in address, with its answer code,
	 * so the Activity log shows exactly where a connection stops.
	 */
	public static function trace() {
		if ( is_user_logged_in() ) {
			return;
		}
		$rel = untrailingslashit( self::rel_path() );
		if ( ! preg_match( '#^(/\.well-known/|/wp-json/' . preg_quote( self::NS, '#' ) . '|/wpconn-oauth/|/register$|/token$|/authorize$)#', $rel ) ) {
			return;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		$code   = (int) http_response_code();
		self::note( 'oauth-request', $method . ' ' . substr( $rel, 0, 60 ), $code < 400, 'Answered ' . $code );
	}

	/** Log a step of the sign-in flow (at most once per step, IP and 10 minutes). */
	private static function note( $step, $target, $ok, $message ) {
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key = 'wpconn_oanote_' . md5( $step . $target . $ok . $ip );
		if ( get_transient( $key ) ) {
			return;
		}
		set_transient( $key, 1, 10 * MINUTE_IN_SECONDS );
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		WPConn_Log::add( $step, $target, $ok, $message . ( $ip ? ' From ' . $ip : '' ) . ( $ua ? ' (' . mb_substr( $ua, 0, 60 ) . ')' : '' ) . '.' );
	}

	public static function remove_client( $id ) {
		$c = self::clients();
		unset( $c[ $id ] );
		update_option( self::CLIENTS, $c, false );
	}

	/** Loopback (native/desktop apps) or https on an allowed host. */
	public static function redirect_ok( $uri ) {
		$p = wp_parse_url( $uri );
		if ( ! $p || empty( $p['scheme'] ) || empty( $p['host'] ) || isset( $p['fragment'] ) ) {
			return false;
		}
		$host = strtolower( trim( $p['host'], '[]' ) );
		if ( in_array( $host, array( 'localhost', '127.0.0.1', '::1' ), true ) ) {
			return in_array( $p['scheme'], array( 'http', 'https' ), true );
		}
		$hosts = WPConn_Settings::lines( 'oauth_redirect_hosts' );
		if ( ! $hosts ) {
			$hosts = self::DEFAULT_REDIRECT_HOSTS; // An empty list (saved before 1.3.2) means the known AI apps.
		}
		return 'https' === $p['scheme'] && in_array( $host, $hosts, true );
	}

	/* ----------------------------------------------------- front endpoints */

	private static function rel_path() {
		$path = (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/', PHP_URL_PATH ); // phpcs:ignore
		$home = untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
		if ( $home && 0 === strpos( $path, $home ) ) {
			$path = substr( $path, strlen( $home ) );
		}
		return '/' . ltrim( $path, '/' );
	}

	public static function front_routes() {
		$rel = self::rel_path();
		if ( 0 === strpos( $rel, '/.well-known/oauth-' ) || 0 === strpos( $rel, '/.well-known/openid-configuration' ) ) {
			self::note( 'oauth-discovery', substr( $rel, 13, 40 ), self::enabled(), self::enabled() ? 'App read the sign-in details' : 'App looked for sign-in, but OAuth sign-in is switched off' );
		}
		if ( 0 === strpos( $rel, '/.well-known/oauth-protected-resource' ) ) {
			self::json( self::enabled() ? self::resource_metadata() : array( 'error' => 'not_found' ), self::enabled() ? 200 : 404 );
		}
		if ( 0 === strpos( $rel, '/.well-known/oauth-authorization-server' ) || 0 === strpos( $rel, '/.well-known/openid-configuration' ) ) {
			self::json( self::enabled() ? self::server_metadata() : array( 'error' => 'not_found' ), self::enabled() ? 200 : 404 );
		}
		// Default endpoints from the MCP spec, used by apps that could not read the server
		// metadata: /register, /token and /authorize at the root of the site.
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		if ( 'POST' === $method && in_array( untrailingslashit( $rel ), array( '/register', '/token' ), true ) ) {
			self::note( 'oauth-fallback', untrailingslashit( $rel ), true, 'App used the default sign-in address' );
			$route = untrailingslashit( $rel );
			$req   = new WP_REST_Request( 'POST', '/' . self::NS . $route );
			$type  = isset( $_SERVER['CONTENT_TYPE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['CONTENT_TYPE'] ) ) : '';
			$req->set_header( 'Content-Type', $type );
			$req->set_body( (string) file_get_contents( 'php://input' ) );
			$req->set_body_params( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- OAuth endpoint, verified by PKCE and client checks.
			$res = '/register' === $route ? self::register( $req ) : self::token( $req );
			self::json( $res->get_data(), $res->get_status() );
		}
		if ( '/authorize' === untrailingslashit( $rel ) && isset( $_GET['client_id'], $_GET['response_type'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			self::note( 'oauth-fallback', '/authorize', true, 'App used the default sign-in address' );
			self::authorize();
		}
		$q = isset( $_GET['wpconn_oauth'] ) ? sanitize_key( wp_unslash( $_GET['wpconn_oauth'] ) ) : ''; // phpcs:ignore
		if ( '/wpconn-oauth/authorize' === untrailingslashit( $rel ) || 'authorize' === $q ) {
			self::authorize();
		}
	}

	public static function resource_metadata() {
		return array(
			'resource'                 => self::resource(),
			'authorization_servers'    => array( self::issuer() ),
			'bearer_methods_supported' => array( 'header' ),
			'resource_name'            => get_bloginfo( 'name' ) . ' (WP Connection)',
		);
	}

	public static function server_metadata() {
		return array(
			'issuer'                                => self::issuer(),
			'authorization_endpoint'                => self::authorize_url(),
			'token_endpoint'                        => rest_url( self::NS . '/token' ),
			'registration_endpoint'                 => rest_url( self::NS . '/register' ),
			'response_types_supported'              => array( 'code' ),
			'grant_types_supported'                 => array( 'authorization_code' ),
			'code_challenge_methods_supported'      => array( 'S256' ),
			'token_endpoint_auth_methods_supported' => array( 'none' ),
			'scopes_supported'                      => array( 'mcp' ),
			'client_id_metadata_document_supported' => true,
		);
	}

	private static function json( $data, $status = 200 ) {
		status_header( $status );
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Access-Control-Allow-Origin: *' );
		echo wp_json_encode( $data ); // phpcs:ignore
		exit;
	}

	/* ---------------------------------------------------- consent screen */

	private static function authorize() {
		$p = array();
		foreach ( array( 'response_type', 'client_id', 'redirect_uri', 'code_challenge', 'code_challenge_method', 'state', 'scope', 'resource' ) as $k ) {
			$p[ $k ] = isset( $_REQUEST[ $k ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ $k ] ) ) : ''; // phpcs:ignore
		}
		// The redirect URI is used raw (it was validated at registration and must match exactly).
		$p['redirect_uri'] = isset( $_REQUEST['redirect_uri'] ) ? trim( wp_unslash( $_REQUEST['redirect_uri'] ) ) : ''; // phpcs:ignore

		if ( ! self::enabled() ) {
			self::page( 'Sign-in is switched off', '<p>OAuth sign-in is not enabled for WP Connection on this site.</p>' );
		}
		$client = self::client( $p['client_id'] );
		self::note( 'oauth-authorize', $client ? $client['name'] : 'unknown app', (bool) $client, $client ? 'Sign-in page opened' : 'Sign-in page opened by an unknown app' );
		if ( ! $client || ! in_array( $p['redirect_uri'], $client['redirect_uris'], true ) || ! self::redirect_ok( $p['redirect_uri'] ) ) {
			self::page( 'Unknown app', '<p>This app is not registered here, or its return address does not match. Start the connection again from the app.</p>' );
		}
		// From here on, errors go back to the app.
		if ( 'code' !== $p['response_type'] ) {
			self::back( $p, array( 'error' => 'unsupported_response_type' ) );
		}
		if ( '' === $p['code_challenge'] || 'S256' !== $p['code_challenge_method'] ) {
			self::back( $p, array( 'error' => 'invalid_request', 'error_description' => 'PKCE with S256 is required.' ) );
		}
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url( self::current_url( $p ) ) );
			exit;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			self::page( 'Administrator needed', '<p>Only an administrator can connect an AI app. Log in with an administrator account.</p>' );
		}

		$nonce_action = 'wpconn_oauth_consent_' . $p['client_id'];
		if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { // phpcs:ignore
			check_admin_referer( $nonce_action );
			if ( empty( $_POST['approve'] ) ) {
				WPConn_Log::add( 'oauth-denied', $client['name'], false, 'Sign-in denied in the browser', null, true );
				self::back( $p, array( 'error' => 'access_denied' ) );
			}
			$preset = isset( $_POST['preset'] ) && 'readonly' === sanitize_key( wp_unslash( $_POST['preset'] ) ) ? 'readonly' : 'build';
			$days   = isset( $_POST['days'] ) ? absint( wp_unslash( $_POST['days'] ) ) : 30;
			$days   = in_array( $days, array( 0, 7, 30, 90 ), true ) ? $days : 30;
			$code   = bin2hex( random_bytes( 32 ) );
			set_transient(
				'wpconn_oac_' . hash( 'sha256', $code ),
				array(
					'client_id' => $p['client_id'],
					'redirect'  => $p['redirect_uri'],
					'challenge' => $p['code_challenge'],
					'user_id'   => get_current_user_id(),
					'preset'    => $preset,
					'days'      => $days,
				),
				10 * MINUTE_IN_SECONDS
			);
			WPConn_Log::add( 'oauth-approved', $client['name'], true, 'Sign-in approved in the browser', null, true );
			self::back( $p, array( 'code' => $code ) );
		}

		$host = wp_parse_url( $p['redirect_uri'], PHP_URL_HOST );
		ob_start();
		?>
		<p><strong><?php echo esc_html( $client['name'] ); ?></strong> wants to connect to <strong><?php echo esc_html( get_bloginfo( 'name' ) ); ?></strong> through WP Connection and act as <strong><?php echo esc_html( wp_get_current_user()->user_login ); ?></strong>.</p>
		<p class="muted">The app named itself. After approval you return to <strong><?php echo esc_html( $host ); ?></strong>. Only approve if you started this connection.</p>
		<form method="post">
			<?php wp_nonce_field( $nonce_action ); ?>
			<label>Permissions<select name="preset"><option value="build">Build (uses the Tools tab switches)</option><option value="readonly">Read-only</option></select></label>
			<label>Access expires<select name="days"><option value="30">After 30 days</option><option value="7">After 7 days</option><option value="90">After 90 days</option><option value="0">Never</option></select></label>
			<div class="btns"><button class="primary" name="approve" value="1">Approve</button><button name="deny" value="1">Deny</button></div>
		</form>
		<p class="muted">You can revoke this access at any time on Tools → WP Connection → Access.</p>
		<?php
		self::page( 'Connect an AI app', ob_get_clean() );
	}

	private static function current_url( $p ) {
		return add_query_arg( array_map( 'rawurlencode', array_filter( $p ) ), self::authorize_url() );
	}

	/** Redirect back to the app's validated redirect URI. */
	private static function back( $p, $args ) {
		if ( '' !== $p['state'] ) {
			$args['state'] = $p['state'];
		}
		$args['iss'] = self::issuer();
		$sep = false === strpos( $p['redirect_uri'], '?' ) ? '?' : '&';
		wp_redirect( $p['redirect_uri'] . $sep . http_build_query( $args, '', '&', PHP_QUERY_RFC3986 ) ); // phpcs:ignore -- external app URL, validated against the registered list.
		exit;
	}

	private static function page( $title, $body ) {
		nocache_headers();
		header( 'X-Frame-Options: DENY' );
		header( "Content-Security-Policy: frame-ancestors 'none'" );
		header( 'Content-Type: text/html; charset=utf-8' );
		?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title><?php echo esc_html( $title ); ?> · WP Connection</title>
<?php wp_register_style( 'wpconn-oauth', WPCONN_URL . 'assets/oauth.css', array(), WPCONN_VERSION ); wp_print_styles( 'wpconn-oauth' ); ?>
</head><body><main><div class="brand">WP Connection</div><h1><?php echo esc_html( $title ); ?></h1><?php echo $body; // phpcs:ignore -- built from escaped parts above. ?></main></body></html>
		<?php
		exit;
	}

	/* ----------------------------------------------------- REST endpoints */

	public static function rest_routes() {
		register_rest_route( self::NS, '/register', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'register' ), 'permission_callback' => '__return_true' ) );
		register_rest_route( self::NS, '/token', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'token' ), 'permission_callback' => '__return_true' ) );
	}

	private static function oauth_error( $code, $desc, $status = 400 ) {
		self::note( 'oauth-error', $code, false, $desc );
		$r = new WP_REST_Response( array( 'error' => $code, 'error_description' => $desc ), $status );
		$r->header( 'Cache-Control', 'no-store' );
		return $r;
	}

	/** RFC 7591 dynamic client registration (public clients). */
	public static function register( WP_REST_Request $req ) {
		if ( ! self::enabled() ) {
			return self::oauth_error( 'access_denied', 'OAuth sign-in is switched off.', 403 );
		}
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key = 'wpconn_oareg_' . md5( $ip . gmdate( 'YmdH' ) );
		$n   = (int) get_transient( $key );
		if ( $n >= 20 ) {
			return self::oauth_error( 'slow_down', 'Too many registrations. Try again later.', 429 );
		}
		set_transient( $key, $n + 1, HOUR_IN_SECONDS );

		$body = $req->get_json_params();
		$uris = is_array( $body['redirect_uris'] ?? null ) ? array_values( array_filter( array_map( 'strval', $body['redirect_uris'] ) ) ) : array();
		if ( ! $uris || count( $uris ) > 10 ) {
			return self::oauth_error( 'invalid_redirect_uri', 'Give 1 to 10 redirect_uris.' );
		}
		foreach ( $uris as $u ) {
			if ( strlen( $u ) > 500 || ! self::redirect_ok( $u ) ) {
				$h = wp_parse_url( $u, PHP_URL_HOST );
				WPConn_Log::add( 'oauth-register', (string) $h, false, 'Redirect host not allowed' );
				return self::oauth_error( 'invalid_redirect_uri', 'Redirect host "' . $h . '" is not allowed. An administrator can add it on Tools → WP Connection → Access → Allowed redirect hosts.' );
			}
		}
		$clients = self::clients();
		if ( count( $clients ) >= 50 ) {
			return self::oauth_error( 'invalid_client_metadata', 'Too many registered apps. Remove unused ones on the Access tab.' );
		}
		$name = sanitize_text_field( (string) ( $body['client_name'] ?? '' ) );
		$name = $name ? mb_substr( $name, 0, 80 ) : (string) wp_parse_url( $uris[0], PHP_URL_HOST );
		$id   = 'wpconn_' . bin2hex( random_bytes( 12 ) );
		$clients[ $id ] = array( 'name' => $name, 'redirect_uris' => $uris, 'created' => time() );
		update_option( self::CLIENTS, $clients, false );
		WPConn_Log::add( 'oauth-register', $name, true, 'App registered for OAuth sign-in' );

		$r = new WP_REST_Response(
			array(
				'client_id'                  => $id,
				'client_id_issued_at'        => time(),
				'client_name'                => $name,
				'redirect_uris'              => $uris,
				'grant_types'                => array( 'authorization_code' ),
				'response_types'             => array( 'code' ),
				'token_endpoint_auth_method' => 'none',
			),
			201
		);
		$r->header( 'Cache-Control', 'no-store' );
		return $r;
	}

	/** Authorization code + PKCE → WP Connection access token. */
	public static function token( WP_REST_Request $req ) {
		if ( ! self::enabled() ) {
			return self::oauth_error( 'access_denied', 'OAuth sign-in is switched off.', 403 );
		}
		if ( 'authorization_code' !== (string) $req->get_param( 'grant_type' ) ) {
			return self::oauth_error( 'unsupported_grant_type', 'Only authorization_code is supported.' );
		}
		$code = (string) $req->get_param( 'code' );
		$key  = 'wpconn_oac_' . hash( 'sha256', $code );
		$data = '' !== $code ? get_transient( $key ) : false;
		delete_transient( $key ); // Single use, even when the checks below fail.
		if ( ! is_array( $data ) ) {
			return self::oauth_error( 'invalid_grant', 'The code is invalid, used or expired.' );
		}
		$verifier = (string) $req->get_param( 'code_verifier' );
		$expected = rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' );
		if ( (string) $req->get_param( 'client_id' ) !== $data['client_id']
			|| (string) $req->get_param( 'redirect_uri' ) !== $data['redirect']
			|| strlen( $verifier ) < 43 || ! hash_equals( $data['challenge'], $expected ) ) {
			return self::oauth_error( 'invalid_grant', 'client_id, redirect_uri or code_verifier does not match.' );
		}
		$client = self::client( $data['client_id'] );
		if ( ! $client || ! user_can( (int) $data['user_id'], 'manage_options' ) ) {
			return self::oauth_error( 'invalid_grant', 'The app or the approving user is no longer allowed.' );
		}
		$name  = $client['name'] . ' (OAuth)';
		$token = WPConn_Auth::create( $name, (int) $data['user_id'], (int) $data['days'], $data['preset'], $data['client_id'] );
		WPConn_Log::add( 'token-created', $name, true, 'Token issued through OAuth sign-in', null, true );
		$out = array( 'access_token' => $token, 'token_type' => 'Bearer', 'scope' => 'mcp' );
		if ( $data['days'] > 0 ) {
			$out['expires_in'] = (int) $data['days'] * DAY_IN_SECONDS;
		}
		$r = new WP_REST_Response( $out, 200 );
		$r->header( 'Cache-Control', 'no-store' );
		$r->header( 'Pragma', 'no-cache' );
		return $r;
	}

	/** Tell MCP clients where to sign in when they call without a valid token. */
	public static function challenge( $response, $server, $request ) {
		if ( ! self::enabled() || ! WPConn_Auth::is_mcp_request() || WPConn_Auth::is_token_request() || ! $response instanceof WP_HTTP_Response ) {
			return $response;
		}
		if ( in_array( (int) $response->get_status(), array( 401, 403 ), true ) ) {
			$response->set_status( 401 );
			$response->header( 'WWW-Authenticate', 'Bearer resource_metadata="' . self::resource_metadata_url() . '"' );
		}
		return $response;
	}
}
