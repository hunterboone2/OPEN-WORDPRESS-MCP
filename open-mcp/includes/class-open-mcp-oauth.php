<?php
/**
 * Open MCP OAuth 2.1 Authorization Server
 *
 * Implements RFC 9728 Protected Resource Metadata, RFC 8414 Authorization
 * Server Metadata, RFC 7591 Dynamic Client Registration, a static OAuth
 * Client ID/Secret, mandatory PKCE (S256), exact redirect URI matching,
 * scopes, and rotating refresh tokens.
 *
 * @package Open_MCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * OAuth 2.1 authorization server for MCP clients.
 */
class Open_MCP_OAuth {

	const SUPPORTED_SCOPES   = array( 'mcp:read', 'mcp:write' );
	const ACCESS_TTL         = DAY_IN_SECONDS;
	const REFRESH_TTL        = 180 * DAY_IN_SECONDS;
	const CODE_TTL           = 300;
	const ROTATED_TTL        = 30 * DAY_IN_SECONDS;
	const MAX_DCR_CLIENTS    = 200;
	const DCR_PER_IP_PER_HR  = 10;
	const DCR_UNUSED_MAX_AGE = 30 * DAY_IN_SECONDS;

	/**
	 * Core engine.
	 *
	 * @var Open_MCP_Core
	 */
	private $core;

	/**
	 * Constructor.
	 *
	 * @param Open_MCP_Core $core Core engine.
	 */
	public function __construct( Open_MCP_Core $core ) {
		$this->core = $core;
		add_action( 'init', array( $this, 'handle_well_known_requests' ), 1 );
		add_action( 'init', array( $this, 'handle_authorize_frontend' ), 20 );
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/*
	 * ---------------------------------------------------------------------
	 * Static client credentials
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Load (and create or migrate) the stored static credentials.
	 *
	 * @return array
	 */
	private function load_static() {
		$creds   = get_option( 'open_mcp_oauth_static', array() );
		$creds   = is_array( $creds ) ? $creds : array();
		$changed = false;

		if ( empty( $creds['client_id'] ) ) {
			$secret  = 'omcp_sec_' . wp_generate_password( 40, false, false );
			$creds   = array(
				'client_id'   => 'omcp_oauth_' . strtolower( wp_generate_password( 20, false, false ) ),
				'secret_hash' => Open_MCP_Core::hash_token( $secret ),
				'secret_hint' => substr( $secret, -4 ),
				'created_at'  => current_time( 'mysql' ),
			);
			$changed = true;
		}

		// 2.5.2 migration: hash the plaintext secret.
		if ( ! empty( $creds['client_secret'] ) ) {
			$creds['secret_hash'] = Open_MCP_Core::hash_token( (string) $creds['client_secret'] );
			$creds['secret_hint'] = substr( (string) $creds['client_secret'], -4 );
			unset( $creds['client_secret'] );
			$changed = true;
		}

		if ( $changed ) {
			update_option( 'open_mcp_oauth_static', $creds );
		}
		return $creds;
	}

	/**
	 * Public view of the static credentials for the admin UI (never includes the secret).
	 *
	 * @return array
	 */
	public function ensure_static_credentials() {
		$creds = $this->load_static();
		return array(
			'client_id'            => $creds['client_id'],
			'client_secret_masked' => 'omcp_sec_' . str_repeat( '•', 12 ) . ( isset( $creds['secret_hint'] ) ? $creds['secret_hint'] : '' ),
			'redirect_uris'        => $this->static_redirect_uris(),
		);
	}

	/**
	 * Rotate the static OAuth Client Secret. The plain secret is returned once.
	 *
	 * @return array
	 */
	public function rotate_static_secret() {
		$creds                = $this->load_static();
		$secret               = 'omcp_sec_' . wp_generate_password( 40, false, false );
		$creds['secret_hash'] = Open_MCP_Core::hash_token( $secret );
		$creds['secret_hint'] = substr( $secret, -4 );
		$creds['rotated_at']  = current_time( 'mysql' );
		update_option( 'open_mcp_oauth_static', $creds );

		$out                  = $this->ensure_static_credentials();
		$out['client_secret'] = $secret;
		return $out;
	}

	/**
	 * Redirect URIs an administrator allowed for the static client.
	 *
	 * @return string[]
	 */
	private function static_redirect_uris() {
		$settings = $this->core->get_settings();
		$raw      = isset( $settings['oauth_static_redirect_uris'] ) ? (string) $settings['oauth_static_redirect_uris'] : '';
		$list     = preg_split( '/[\s,]+/', $raw, -1, PREG_SPLIT_NO_EMPTY );
		return array_values( array_filter( array_map( 'trim', (array) $list ), array( __CLASS__, 'is_valid_redirect_uri' ) ) );
	}

	/*
	 * ---------------------------------------------------------------------
	 * Helpers
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Whether a host is a loopback address.
	 *
	 * @param string $host Host.
	 * @return bool
	 */
	private static function is_loopback_host( $host ) {
		$host = strtolower( trim( (string) $host, '[]' ) );
		return in_array( $host, array( 'localhost', '127.0.0.1', '::1' ), true );
	}

	/**
	 * Validate a redirect URI: https, http on loopback only, or a private-use native-app scheme (RFC 8252).
	 *
	 * @param string $uri URI.
	 * @return bool
	 */
	public static function is_valid_redirect_uri( $uri ) {
		$uri = (string) $uri;
		// No whitespace, control characters, quotes, backslashes or fragments. Browsers and PHP disagree on how
		// some of these parse, and the consent screen must show the host the browser will really go to.
		if ( '' === $uri || strlen( $uri ) > 2000 || preg_match( '/[\x00-\x20\x7f<>"\'`\\\\^{}|#]/', $uri ) ) {
			return false;
		}
		$parts = wp_parse_url( $uri );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) ) {
			return false;
		}
		// user:pass@host URLs make "trusted.example@evil.example" look-alikes possible.
		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return false;
		}
		// The redirect is sent with wp_redirect(), which strips characters it considers unsafe. Refuse any URI
		// that would be altered on the way out, so what was validated is exactly what the browser receives.
		if ( wp_sanitize_redirect( $uri ) !== $uri ) {
			return false;
		}
		$scheme = strtolower( $parts['scheme'] );
		if ( 'https' === $scheme ) {
			return ! empty( $parts['host'] );
		}
		if ( 'http' === $scheme ) {
			return ! empty( $parts['host'] ) && self::is_loopback_host( $parts['host'] );
		}
		if ( in_array( $scheme, array( 'javascript', 'data', 'vbscript', 'file', 'about', 'blob', 'ftp', 'ws', 'wss' ), true ) ) {
			return false;
		}
		// Private-use URI schemes for native apps: reverse-DNS style (com.example.app:/cb) or known MCP desktop clients.
		$reverse_dns = (bool) preg_match( '/^[a-z][a-z0-9+\-]*(\.[a-z0-9+\-]+)+$/', $scheme );
		$known_apps  = in_array( $scheme, array( 'cursor', 'vscode', 'vscode-insiders', 'claude', 'lmstudio', 'windsurf' ), true );
		return $reverse_dns || $known_apps;
	}

	/**
	 * Exact-match a redirect URI against a registered list. Loopback http URIs may differ by port (RFC 8252 §7.3).
	 *
	 * @param string   $uri        Requested URI.
	 * @param string[] $registered Registered URIs.
	 * @return bool
	 */
	private static function redirect_matches( $uri, $registered ) {
		foreach ( (array) $registered as $allowed ) {
			if ( hash_equals( (string) $allowed, (string) $uri ) ) {
				return true;
			}
			$a = wp_parse_url( (string) $allowed );
			$b = wp_parse_url( (string) $uri );
			if ( ! is_array( $a ) || ! is_array( $b ) || ! isset( $a['scheme'], $b['scheme'], $a['host'], $b['host'] ) ) {
				continue;
			}
			$both_http     = 'http' === strtolower( $a['scheme'] ) && 'http' === strtolower( $b['scheme'] );
			$same_loopback = self::is_loopback_host( $a['host'] ) && strtolower( $a['host'] ) === strtolower( $b['host'] );
			$same_rest     = ( $a['path'] ?? '' ) === ( $b['path'] ?? '' ) && ( $a['query'] ?? '' ) === ( $b['query'] ?? '' );
			if ( $both_http && $same_loopback && $same_rest ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Normalize a requested scope string to supported scopes. Empty request means all supported scopes.
	 *
	 * @param string $scope Space-delimited scope.
	 * @return string[]|false False if an unsupported scope was requested.
	 */
	private static function parse_scopes( $scope ) {
		$requested = preg_split( '/\s+/', trim( (string) $scope ), -1, PREG_SPLIT_NO_EMPTY );
		if ( empty( $requested ) ) {
			return self::SUPPORTED_SCOPES;
		}
		foreach ( $requested as $s ) {
			if ( ! in_array( $s, self::SUPPORTED_SCOPES, true ) ) {
				return false;
			}
		}
		return array_values( array_unique( $requested ) );
	}

	/**
	 * Get the issuer URL.
	 *
	 * @return string
	 */
	private function issuer() {
		return untrailingslashit( home_url() );
	}

	/**
	 * Return the non-REST authorization URL so WordPress login cookies work normally.
	 *
	 * @return string
	 */
	public function get_authorize_url() {
		return $this->issuer() . '/open-mcp-oauth/authorize';
	}

	/**
	 * JSON error response for the token/registration endpoints.
	 *
	 * @param string $error       OAuth error code.
	 * @param string $description Description.
	 * @param int    $status      HTTP status.
	 * @return WP_REST_Response
	 */
	private function oauth_error( $error, $description, $status = 400 ) {
		$res = new WP_REST_Response(
			array(
				'error'             => $error,
				'error_description' => $description,
			),
			$status
		);
		$res->header( 'Cache-Control', 'no-store' );
		return $res;
	}

	/**
	 * Load the token store.
	 *
	 * @return array
	 */
	private function get_tokens() {
		$tokens = get_option( 'open_mcp_oauth_tokens', array() );
		return is_array( $tokens ) ? $tokens : array();
	}

	/**
	 * Save the token store, dropping expired entries.
	 *
	 * @param array $tokens Tokens keyed by sha256 hash.
	 */
	private function save_tokens( $tokens ) {
		$now = time();
		foreach ( $tokens as $h => $rec ) {
			if ( ! empty( $rec['expires_at'] ) && $now > (int) $rec['expires_at'] ) {
				unset( $tokens[ $h ] );
			}
		}
		update_option( 'open_mcp_oauth_tokens', $tokens, false );
	}

	/**
	 * Registered dynamic clients.
	 *
	 * @return array
	 */
	private function get_dcr_clients() {
		$registered = get_option( 'open_mcp_oauth_clients', array() );
		return is_array( $registered ) ? $registered : array();
	}

	/**
	 * Remove expired tokens and dynamic clients that hold no tokens and are older than 30 days.
	 */
	public function purge_stale() {
		$this->save_tokens( $this->get_tokens() );
		$tokens = $this->get_tokens();

		$in_use = array();
		foreach ( $tokens as $rec ) {
			if ( ! empty( $rec['client_id'] ) ) {
				$in_use[ (string) $rec['client_id'] ] = true;
			}
		}
		$clients = $this->get_dcr_clients();
		$changed = false;
		foreach ( $clients as $cid => $c ) {
			$age = time() - (int) ( $c['created_at'] ?? 0 );
			if ( empty( $in_use[ $cid ] ) && $age > self::DCR_UNUSED_MAX_AGE ) {
				unset( $clients[ $cid ] );
				$changed = true;
			}
		}
		if ( $changed ) {
			update_option( 'open_mcp_oauth_clients', $clients, false );
		}
	}

	/**
	 * When the registration table is full, drop the oldest clients nobody ever authorized (at least an hour old),
	 * so a burst of junk registrations can't lock real clients out for 30 days.
	 */
	private function evict_unauthorized_clients() {
		$in_use = array();
		foreach ( $this->get_tokens() as $rec ) {
			if ( ! empty( $rec['client_id'] ) ) {
				$in_use[ (string) $rec['client_id'] ] = true;
			}
		}
		$clients = $this->get_dcr_clients();
		$idle    = array();
		foreach ( $clients as $cid => $c ) {
			$created = (int) ( $c['created_at'] ?? 0 );
			if ( empty( $in_use[ $cid ] ) && ( time() - $created ) > HOUR_IN_SECONDS ) {
				$idle[ $cid ] = $created;
			}
		}
		if ( empty( $idle ) ) {
			return;
		}
		asort( $idle );
		$drop = array_slice( array_keys( $idle ), 0, (int) ceil( self::MAX_DCR_CLIENTS / 4 ) );
		foreach ( $drop as $cid ) {
			unset( $clients[ $cid ] );
		}
		update_option( 'open_mcp_oauth_clients', $clients, false );
	}

	/**
	 * Look up a client (static or dynamically registered).
	 *
	 * @param string $client_id Client ID.
	 * @return array|null Client with client_id, client_name, redirect_uris, secret_hash, is_static.
	 */
	private function lookup_client( $client_id ) {
		$client_id = (string) $client_id;
		if ( '' === $client_id ) {
			return null;
		}
		$static = $this->load_static();
		if ( hash_equals( (string) $static['client_id'], $client_id ) ) {
			return array(
				'client_id'     => $static['client_id'],
				'client_name'   => __( 'Open MCP Static OAuth Client', 'open-mcp' ),
				'redirect_uris' => $this->static_redirect_uris(),
				'secret_hash'   => (string) $static['secret_hash'],
				'is_static'     => true,
			);
		}
		$registered = $this->get_dcr_clients();
		if ( ! isset( $registered[ $client_id ] ) ) {
			return null;
		}
		$c = $registered[ $client_id ];
		// 2.5.2 migration: hash plaintext DCR secrets.
		if ( ! empty( $c['client_secret'] ) ) {
			$c['secret_hash'] = Open_MCP_Core::hash_token( (string) $c['client_secret'] );
			unset( $c['client_secret'] );
			$registered[ $client_id ] = $c;
			update_option( 'open_mcp_oauth_clients', $registered, false );
		}
		$c['secret_hash']   = isset( $c['secret_hash'] ) ? (string) $c['secret_hash'] : '';
		$c['redirect_uris'] = array_values( array_filter( (array) ( $c['redirect_uris'] ?? array() ), array( __CLASS__, 'is_valid_redirect_uri' ) ) );
		$c['is_static']     = false;
		return $c;
	}

	/**
	 * Authenticate the client at the token endpoint.
	 *
	 * @param array  $client        Client record.
	 * @param string $client_secret Provided secret.
	 * @return bool
	 */
	private function client_authenticated( $client, $client_secret ) {
		if ( '' === $client['secret_hash'] ) {
			return true; // Public client (token_endpoint_auth_method=none); PKCE protects the code.
		}
		return '' !== $client_secret && hash_equals( $client['secret_hash'], Open_MCP_Core::hash_token( $client_secret ) );
	}

	/**
	 * Nonce action for one specific consent request, so an approval can't be replayed for another client,
	 * redirect URI or PKCE challenge.
	 *
	 * @param string $client_id      Client ID.
	 * @param string $redirect_uri   Redirect URI.
	 * @param string $code_challenge PKCE challenge.
	 * @return string
	 */
	private static function consent_nonce_action( $client_id, $redirect_uri, $code_challenge ) {
		return 'omcp_oauth_consent_' . hash( 'sha256', $client_id . '|' . $redirect_uri . '|' . $code_challenge );
	}

	/**
	 * Read a request parameter as a string; arrays and objects become an empty string.
	 *
	 * @param array  $params Parameters.
	 * @param string $key    Key.
	 * @return string
	 */
	private static function str_param( $params, $key ) {
		return ( is_array( $params ) && isset( $params[ $key ] ) && is_scalar( $params[ $key ] ) ) ? (string) $params[ $key ] : '';
	}

	/**
	 * Send headers that stop the consent page from being framed or cached.
	 */
	private function send_page_security_headers() {
		nocache_headers();
		header( 'X-Frame-Options: DENY' );
		header( "Content-Security-Policy: frame-ancestors 'none'" );
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Content-Type-Options: nosniff' );
	}

	/*
	 * ---------------------------------------------------------------------
	 * Discovery
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Serve /.well-known/oauth-protected-resource and /.well-known/oauth-authorization-server
	 * directly at the domain root so MCP clients discover OAuth cleanly.
	 */
	public function handle_well_known_requests() {
		if ( empty( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}
		$path = wp_parse_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH );
		if ( ! is_string( $path ) ) {
			return;
		}
		$path = rtrim( $path, '/' );

		$is_protected = ( '/.well-known/oauth-protected-resource' === $path || strpos( $path, '/.well-known/oauth-protected-resource/' ) === 0 );
		$is_auth_meta = ( '/.well-known/oauth-authorization-server' === $path || strpos( $path, '/.well-known/oauth-authorization-server/' ) === 0 || '/.well-known/openid-configuration' === $path );

		if ( ! $is_protected && ! $is_auth_meta ) {
			return;
		}

		nocache_headers();
		header( 'Access-Control-Allow-Origin: *' );
		header( 'Access-Control-Allow-Methods: GET, OPTIONS' );
		header( 'Access-Control-Allow-Headers: Authorization, Content-Type, MCP-Protocol-Version' );

		if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'OPTIONS' === strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) ) {
			status_header( 204 );
			exit;
		}

		header( 'Content-Type: application/json; charset=utf-8' );
		status_header( 200 );

		$issuer = $this->issuer();

		if ( $is_protected ) {
			echo wp_json_encode(
				array(
					'resource'                 => rest_url( OPEN_MCP_NAMESPACE . '/rpc' ),
					'authorization_servers'    => array( $issuer ),
					'bearer_methods_supported' => array( 'header' ),
					'scopes_supported'         => self::SUPPORTED_SCOPES,
				),
				JSON_UNESCAPED_SLASHES
			);
			exit;
		}

		echo wp_json_encode(
			array(
				'issuer'                                => $issuer,
				'authorization_endpoint'                => $this->get_authorize_url(),
				'token_endpoint'                        => rest_url( OPEN_MCP_NAMESPACE . '/oauth/token' ),
				'registration_endpoint'                 => rest_url( OPEN_MCP_NAMESPACE . '/oauth/register' ),
				'revocation_endpoint'                   => rest_url( OPEN_MCP_NAMESPACE . '/oauth/revoke' ),
				'response_types_supported'              => array( 'code' ),
				'grant_types_supported'                 => array( 'authorization_code', 'refresh_token' ),
				'code_challenge_methods_supported'      => array( 'S256' ),
				'token_endpoint_auth_methods_supported' => array( 'client_secret_post', 'client_secret_basic', 'none' ),
				'scopes_supported'                      => self::SUPPORTED_SCOPES,
				'authorization_response_iss_parameter_supported' => true,
			),
			JSON_UNESCAPED_SLASHES
		);
		exit;
	}

	/*
	 * ---------------------------------------------------------------------
	 * Authorization endpoint (consent screen)
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Redirect back to the (already validated) client redirect URI with OAuth parameters.
	 *
	 * @param string $redirect_uri Validated redirect URI.
	 * @param array  $params       Query parameters.
	 */
	private function redirect_to_client( $redirect_uri, $params ) {
		$params = array_filter(
			$params,
			function ( $v ) {
				return '' !== $v && null !== $v;
			}
		);
		$target = add_query_arg( array_map( 'rawurlencode', $params ), $redirect_uri );
		// The redirect URI was exact-matched against the client's registered URIs, so an external redirect is intended.
		wp_redirect( $target ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
		exit;
	}

	/**
	 * Handle /open-mcp-oauth/authorize (and redirect legacy /wp-json/open-mcp/v1/oauth/authorize)
	 * outside the WordPress REST API so normal browser auth cookies are never stripped.
	 */
	public function handle_authorize_frontend() {
		if ( empty( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}
		$raw_uri = esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ); // Only used for path/query parsing.
		$path    = wp_parse_url( $raw_uri, PHP_URL_PATH );
		if ( ! is_string( $path ) ) {
			return;
		}
		$path      = rtrim( $path, '/' );
		$home_path = rtrim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );

		// Redirect legacy REST authorize URL to the non-REST authorize URL.
		if ( $home_path . '/wp-json/' . OPEN_MCP_NAMESPACE . '/oauth/authorize' === $path ) {
			$query  = wp_parse_url( $raw_uri, PHP_URL_QUERY );
			$target = $this->get_authorize_url() . ( $query ? '?' . $query : '' );
			nocache_headers();
			wp_safe_redirect( $target );
			exit;
		}

		if ( $home_path . '/open-mcp-oauth/authorize' !== $path ) {
			return;
		}

		$this->send_page_security_headers();

		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		// The nonce is verified below before any state change; parameters must be read first to validate the client.
		$src = ( 'POST' === $method ) ? $_POST : $_GET; // phpcs:ignore WordPress.Security.NonceVerification

		$get = function ( $key ) use ( $src ) {
			return isset( $src[ $key ] ) && is_string( $src[ $key ] ) ? trim( wp_unslash( $src[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized/validated by each caller.
		};

		$client_id             = sanitize_text_field( $get( 'client_id' ) );
		$redirect_uri          = $get( 'redirect_uri' );
		$response_type         = sanitize_text_field( $get( 'response_type' ) );
		$state                 = sanitize_text_field( $get( 'state' ) );
		$scope                 = sanitize_text_field( $get( 'scope' ) );
		$code_challenge        = sanitize_text_field( $get( 'code_challenge' ) );
		$code_challenge_method = sanitize_text_field( $get( 'code_challenge_method' ) );

		$client = $this->lookup_client( $client_id );
		if ( ! $client ) {
			wp_die( esc_html__( 'Unknown OAuth client_id.', 'open-mcp' ), esc_html__( 'Open MCP OAuth Error', 'open-mcp' ), array( 'response' => 400 ) );
		}

		// Never redirect anywhere until the redirect URI is proven to belong to this client.
		if ( ! self::is_valid_redirect_uri( $redirect_uri ) || ! self::redirect_matches( $redirect_uri, $client['redirect_uris'] ) ) {
			if ( $client['is_static'] ) {
				$msg = sprintf(
					/* translators: %s: redirect URI requested by the client. */
					__( 'This redirect URI is not allowed for the static OAuth client: %s. An administrator can add it under Open MCP → Dashboard → OAuth allowed redirect URIs.', 'open-mcp' ),
					$redirect_uri
				);
			} else {
				$msg = __( 'The redirect_uri does not match any URI registered for this client.', 'open-mcp' );
			}
			wp_die( esc_html( $msg ), esc_html__( 'Open MCP OAuth Error', 'open-mcp' ), array( 'response' => 400 ) );
		}

		// From here on, errors go back to the client.
		if ( 'code' !== $response_type ) {
			$this->redirect_to_client(
				$redirect_uri,
				array(
					'error' => 'unsupported_response_type',
					'state' => $state,
				)
			);
		}
		if ( 'S256' !== $code_challenge_method || ! preg_match( '/^[A-Za-z0-9\-._~]{43,128}$/', $code_challenge ) ) {
			$this->redirect_to_client(
				$redirect_uri,
				array(
					'error'             => 'invalid_request',
					'error_description' => 'PKCE with code_challenge_method=S256 is required.',
					'state'             => $state,
				)
			);
		}
		$scopes = self::parse_scopes( $scope );
		if ( false === $scopes ) {
			$this->redirect_to_client(
				$redirect_uri,
				array(
					'error' => 'invalid_scope',
					'state' => $state,
				)
			);
		}

		// Require a logged-in WordPress administrator.
		if ( ! is_user_logged_in() ) {
			$current_url = add_query_arg(
				array_map(
					'rawurlencode',
					array(
						'client_id'             => $client_id,
						'redirect_uri'          => $redirect_uri,
						'response_type'         => $response_type,
						'state'                 => $state,
						'scope'                 => $scope,
						'code_challenge'        => $code_challenge,
						'code_challenge_method' => $code_challenge_method,
					)
				),
				$this->get_authorize_url()
			);
			wp_safe_redirect( wp_login_url( $current_url ) );
			exit;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Only WordPress administrators can authorize Open MCP connections.', 'open-mcp' ), esc_html__( 'Forbidden', 'open-mcp' ), array( 'response' => 403 ) );
		}

		// Handle consent form POST.
		if ( 'POST' === $method ) {
			$nonce = isset( $_POST['omcp_oauth_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['omcp_oauth_nonce'] ) ) : '';
			if ( ! wp_verify_nonce( $nonce, self::consent_nonce_action( $client['client_id'], $redirect_uri, $code_challenge ) ) ) {
				wp_die( esc_html__( 'Security check failed. Please go back and try again.', 'open-mcp' ), esc_html__( 'Invalid Nonce', 'open-mcp' ), array( 'response' => 403 ) );
			}
			$decision = isset( $_POST['decision'] ) ? sanitize_key( wp_unslash( $_POST['decision'] ) ) : '';
			if ( 'approve' !== $decision ) {
				$this->redirect_to_client(
					$redirect_uri,
					array(
						'error' => 'access_denied',
						'state' => $state,
					)
				);
			}

			// The admin can narrow the grant to read-only at consent time.
			if ( ! empty( $_POST['read_only'] ) ) {
				$scopes = array( 'mcp:read' );
			}

			$code = 'omcp_code_' . wp_generate_password( 40, false, false );
			set_transient(
				'omcp_oauth_code_' . hash( 'sha256', $code ),
				array(
					'client_id'      => $client['client_id'],
					'redirect_uri'   => $redirect_uri,
					'code_challenge' => $code_challenge,
					'scopes'         => $scopes,
					'user_id'        => get_current_user_id(),
				),
				self::CODE_TTL
			);

			$this->redirect_to_client(
				$redirect_uri,
				array(
					'code'  => $code,
					'state' => $state,
					'iss'   => $this->issuer(),
				)
			);
		}

		$this->render_consent( $client, $redirect_uri, $state, $scope, $scopes, $code_challenge, $code_challenge_method );
		exit;
	}

	/**
	 * Render the consent screen.
	 *
	 * @param array    $client                Client record.
	 * @param string   $redirect_uri          Validated redirect URI.
	 * @param string   $state                 State.
	 * @param string   $scope                 Raw scope.
	 * @param string[] $scopes                Parsed scopes.
	 * @param string   $code_challenge        PKCE challenge.
	 * @param string   $code_challenge_method PKCE method.
	 */
	private function render_consent( $client, $redirect_uri, $state, $scope, $scopes, $code_challenge, $code_challenge_method ) {
		status_header( 200 );
		header( 'Content-Type: text/html; charset=utf-8' );
		$site_name     = get_bloginfo( 'name' );
		$client_name   = ! empty( $client['client_name'] ) ? $client['client_name'] : $client['client_id'];
		$redirect_host = (string) wp_parse_url( $redirect_uri, PHP_URL_HOST );
		if ( '' === $redirect_host ) {
			$redirect_host = (string) wp_parse_url( $redirect_uri, PHP_URL_SCHEME ) . ':';
		}
		$user      = wp_get_current_user();
		$can_write = in_array( 'mcp:write', $scopes, true );
		?>
		<!DOCTYPE html>
		<html <?php language_attributes(); ?>>
		<head>
			<meta charset="utf-8" />
			<meta name="viewport" content="width=device-width, initial-scale=1" />
			<meta name="robots" content="noindex,nofollow" />
			<title>
			<?php
			/* translators: %s: site name. */
			echo esc_html( sprintf( __( 'Authorize Open MCP — %s', 'open-mcp' ), $site_name ) );
			?>
			</title>
			<style>
				body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; background: #0f172a; color: #f8fafc; display: flex; align-items: center; justify-content: center; min-height: 100vh; margin: 0; padding: 16px; }
				.card { background: #1e293b; border: 1px solid #334155; border-radius: 14px; max-width: 460px; width: 100%; padding: 28px; box-shadow: 0 20px 40px rgba(0,0,0,0.4); }
				h1 { font-size: 20px; margin: 0 0 8px; }
				p { font-size: 14px; color: #cbd5e1; line-height: 1.5; }
				.dest { background: #422006; border: 1px solid #a16207; color: #fde68a; border-radius: 8px; padding: 12px; font-size: 14px; margin: 16px 0; }
				.dest strong { font-size: 16px; color: #fff; word-break: break-all; }
				.meta { background: #0f172a; border-radius: 8px; padding: 12px; font-size: 12px; color: #94a3b8; margin: 16px 0; word-break: break-all; }
				.ro { font-size: 13px; color: #cbd5e1; display: flex; gap: 8px; align-items: center; }
				.actions { display: flex; gap: 10px; margin-top: 20px; }
				button { flex: 1; padding: 11px 16px; border-radius: 8px; font-size: 14px; font-weight: 600; cursor: pointer; border: none; }
				.approve { background: #2563eb; color: #fff; }
				.approve:hover { background: #1d4ed8; }
				.deny { background: #334155; color: #e2e8f0; }
			</style>
		</head>
		<body>
			<div class="card">
				<h1><?php esc_html_e( 'Authorize Open MCP', 'open-mcp' ); ?></h1>
				<p>
					<?php
					echo wp_kses(
						sprintf(
							/* translators: 1: user login, 2: client name, 3: site name. */
							__( 'Signed in as <strong>%1$s</strong>. An app calling itself <strong>%2$s</strong> wants administrator-level MCP access to <strong>%3$s</strong>.', 'open-mcp' ),
							esc_html( $user->user_login ),
							esc_html( $client_name ),
							esc_html( $site_name )
						),
						array( 'strong' => array() )
					);
					?>
				</p>
				<div class="dest">
					<?php esc_html_e( 'Access will be sent to:', 'open-mcp' ); ?><br />
					<strong><?php echo esc_html( $redirect_host ); ?></strong><br />
					<?php esc_html_e( 'Only approve if you started this connection yourself and recognize this address.', 'open-mcp' ); ?>
				</div>
				<div class="meta">
					<div><strong><?php esc_html_e( 'Client ID:', 'open-mcp' ); ?></strong> <?php echo esc_html( $client['client_id'] ); ?></div>
					<div><strong><?php esc_html_e( 'Redirect URI:', 'open-mcp' ); ?></strong> <?php echo esc_html( $redirect_uri ); ?></div>
					<div><strong><?php esc_html_e( 'Requested scopes:', 'open-mcp' ); ?></strong> <?php echo esc_html( implode( ' ', $scopes ) ); ?></div>
				</div>
				<form method="post" action="<?php echo esc_url( $this->get_authorize_url() ); ?>">
					<?php wp_nonce_field( self::consent_nonce_action( $client['client_id'], $redirect_uri, $code_challenge ), 'omcp_oauth_nonce', false ); ?>
					<input type="hidden" name="client_id" value="<?php echo esc_attr( $client['client_id'] ); ?>" />
					<input type="hidden" name="redirect_uri" value="<?php echo esc_attr( $redirect_uri ); ?>" />
					<input type="hidden" name="response_type" value="code" />
					<input type="hidden" name="state" value="<?php echo esc_attr( $state ); ?>" />
					<input type="hidden" name="scope" value="<?php echo esc_attr( $scope ); ?>" />
					<input type="hidden" name="code_challenge" value="<?php echo esc_attr( $code_challenge ); ?>" />
					<input type="hidden" name="code_challenge_method" value="<?php echo esc_attr( $code_challenge_method ); ?>" />
					<?php if ( $can_write ) : ?>
						<label class="ro"><input type="checkbox" name="read_only" value="1" /> <?php esc_html_e( 'Grant read-only access (mcp:read)', 'open-mcp' ); ?></label>
					<?php endif; ?>
					<div class="actions">
						<button type="submit" name="decision" value="deny" class="deny"><?php esc_html_e( 'Deny', 'open-mcp' ); ?></button>
						<button type="submit" name="decision" value="approve" class="approve"><?php esc_html_e( 'Approve & Connect', 'open-mcp' ); ?></button>
					</div>
				</form>
			</div>
		</body>
		</html>
		<?php
	}

	/*
	 * ---------------------------------------------------------------------
	 * REST endpoints: register, token, revoke
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Register OAuth 2.1 backend REST routes (register, token, revoke).
	 */
	public function register_routes() {
		$ns = OPEN_MCP_NAMESPACE;

		register_rest_route(
			$ns,
			'/oauth/register',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_register' ),
				'permission_callback' => '__return_true', // Public per RFC 7591; rate limited in the callback.
			)
		);

		register_rest_route(
			$ns,
			'/oauth/token',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_token' ),
				'permission_callback' => '__return_true', // Client authentication happens in the callback.
			)
		);

		register_rest_route(
			$ns,
			'/oauth/revoke',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_revoke' ),
				'permission_callback' => '__return_true', // Possession of the token is the credential (RFC 7009).
			)
		);
	}

	/**
	 * Client IP for rate limiting.
	 *
	 * @return string
	 */
	private function client_ip() {
		return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
	}

	/**
	 * RFC 7591 Dynamic Client Registration.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function handle_register( WP_REST_Request $request ) {
		$settings = $this->core->get_settings();
		if ( empty( $settings['enabled'] ) ) {
			return $this->oauth_error( 'temporarily_unavailable', 'Open MCP is disabled.', 503 );
		}

		$rl_key = 'omcp_dcr_rl_' . md5( $this->client_ip() );
		$count  = (int) get_transient( $rl_key );
		if ( $count >= self::DCR_PER_IP_PER_HR ) {
			return $this->oauth_error( 'too_many_requests', 'Too many client registrations from this address. Try again later.', 429 );
		}
		set_transient( $rl_key, $count + 1, HOUR_IN_SECONDS );

		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			$body = $request->get_body_params();
		}

		$uris = isset( $body['redirect_uris'] ) && is_array( $body['redirect_uris'] ) ? $body['redirect_uris'] : array();
		$uris = array_values( array_unique( array_filter( array_map( 'strval', array_slice( $uris, 0, 10 ) ) ) ) );
		if ( empty( $uris ) ) {
			return $this->oauth_error( 'invalid_redirect_uri', 'At least one redirect_uri is required.' );
		}
		foreach ( $uris as $uri ) {
			if ( ! self::is_valid_redirect_uri( $uri ) ) {
				return $this->oauth_error( 'invalid_redirect_uri', 'Redirect URIs must use https, http on localhost, or a private-use app scheme.' );
			}
		}

		$clients = $this->get_dcr_clients();
		if ( count( $clients ) >= self::MAX_DCR_CLIENTS ) {
			$this->purge_stale();
			$this->evict_unauthorized_clients();
			$clients = $this->get_dcr_clients();
			if ( count( $clients ) >= self::MAX_DCR_CLIENTS ) {
				return $this->oauth_error( 'temporarily_unavailable', 'Client registration limit reached. An administrator must revoke unused OAuth apps.', 503 );
			}
		}

		$client_name = ! empty( $body['client_name'] ) ? substr( sanitize_text_field( (string) $body['client_name'] ), 0, 100 ) : 'MCP OAuth Client';
		$auth_method = ! empty( $body['token_endpoint_auth_method'] ) ? sanitize_key( (string) $body['token_endpoint_auth_method'] ) : 'client_secret_post';
		if ( ! in_array( $auth_method, array( 'none', 'client_secret_post', 'client_secret_basic' ), true ) ) {
			return $this->oauth_error( 'invalid_client_metadata', 'Unsupported token_endpoint_auth_method.' );
		}
		$client_id     = 'omcp_dcr_' . strtolower( wp_generate_password( 24, false, false ) );
		$client_secret = ( 'none' === $auth_method ) ? '' : 'omcp_sec_' . wp_generate_password( 40, false, false );

		$clients[ $client_id ] = array(
			'client_id'                  => $client_id,
			'secret_hash'                => '' !== $client_secret ? Open_MCP_Core::hash_token( $client_secret ) : '',
			'client_name'                => $client_name,
			'redirect_uris'              => $uris,
			'token_endpoint_auth_method' => $auth_method,
			'created_at'                 => time(),
		);
		update_option( 'open_mcp_oauth_clients', $clients, false );

		$resp = array(
			'client_id'                  => $client_id,
			'client_name'                => $client_name,
			'redirect_uris'              => $uris,
			'grant_types'                => array( 'authorization_code', 'refresh_token' ),
			'response_types'             => array( 'code' ),
			'token_endpoint_auth_method' => $auth_method,
			'client_id_issued_at'        => time(),
		);
		if ( '' !== $client_secret ) {
			$resp['client_secret']            = $client_secret;
			$resp['client_secret_expires_at'] = 0;
		}
		$res = new WP_REST_Response( $resp, 201 );
		$res->header( 'Cache-Control', 'no-store' );
		return $res;
	}

	/**
	 * Read client credentials from the body or HTTP Basic auth.
	 *
	 * @param WP_REST_Request $request Request.
	 * @param array           $params  Body params.
	 * @return array Two items: client_id, client_secret.
	 */
	private function read_client_credentials( WP_REST_Request $request, $params ) {
		$client_id     = sanitize_text_field( self::str_param( $params, 'client_id' ) );
		$client_secret = self::str_param( $params, 'client_secret' );

		$auth_header = $request->get_header( 'authorization' );
		if ( is_string( $auth_header ) && stripos( $auth_header, 'Basic ' ) === 0 ) {
			$decoded = base64_decode( trim( substr( $auth_header, 6 ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- HTTP Basic client auth (RFC 6749 2.3.1).
			if ( is_string( $decoded ) && strpos( $decoded, ':' ) !== false ) {
				list( $b_id, $b_sec ) = explode( ':', $decoded, 2 );
				$b_id                 = rawurldecode( $b_id );
				$b_sec                = rawurldecode( $b_sec );
				if ( '' !== $client_id && $client_id !== $b_id ) {
					return array( '', '' );
				}
				$client_id     = $b_id;
				$client_secret = $b_sec;
			}
		}
		return array( $client_id, $client_secret );
	}

	/**
	 * Issue a new access + refresh token pair.
	 *
	 * @param array  $tokens    Token store (modified).
	 * @param string $client_id Client ID.
	 * @param int    $user_id   User ID.
	 * @param array  $scopes    Scopes.
	 * @return array Token response.
	 */
	private function issue_tokens( &$tokens, $client_id, $user_id, $scopes ) {
		$access_token  = 'omcp_at_' . wp_generate_password( 48, false, false );
		$refresh_token = 'omcp_rt_' . wp_generate_password( 48, false, false );
		$r_hash        = hash( 'sha256', $refresh_token );

		$tokens[ hash( 'sha256', $access_token ) ] = array(
			'type'         => 'access',
			'client_id'    => $client_id,
			'user_id'      => (int) $user_id,
			'scopes'       => array_values( $scopes ),
			'refresh_hash' => $r_hash,
			'expires_at'   => time() + self::ACCESS_TTL,
		);

		$tokens[ $r_hash ] = array(
			'type'       => 'refresh',
			'client_id'  => $client_id,
			'user_id'    => (int) $user_id,
			'scopes'     => array_values( $scopes ),
			'expires_at' => time() + self::REFRESH_TTL,
		);

		return array(
			'access_token'  => $access_token,
			'token_type'    => 'Bearer',
			'expires_in'    => self::ACCESS_TTL,
			'refresh_token' => $refresh_token,
			'scope'         => implode( ' ', $scopes ),
		);
	}

	/**
	 * Remove a refresh token and every access token minted from it.
	 *
	 * @param array  $tokens Token store (modified).
	 * @param string $r_hash Refresh token hash.
	 */
	private function revoke_family( &$tokens, $r_hash ) {
		unset( $tokens[ $r_hash ] );
		foreach ( $tokens as $h => $rec ) {
			if ( isset( $rec['refresh_hash'] ) && $rec['refresh_hash'] === $r_hash ) {
				unset( $tokens[ $h ] );
			}
		}
	}

	/**
	 * Revoke everything descended from a spent refresh token: follow the rotation chain to the live token
	 * and remove it together with its access tokens.
	 *
	 * @param array  $tokens Token store (modified).
	 * @param string $r_hash Hash of the replayed refresh token.
	 */
	private function revoke_chain( &$tokens, $r_hash ) {
		$guard = 0;
		while ( isset( $tokens[ $r_hash ] ) && $guard++ < 1000 ) {
			$next = isset( $tokens[ $r_hash ]['next'] ) ? (string) $tokens[ $r_hash ]['next'] : '';
			$this->revoke_family( $tokens, $r_hash );
			if ( '' === $next ) {
				break;
			}
			$r_hash = $next;
		}
	}

	/**
	 * OAuth 2.1 Token endpoint (authorization_code with PKCE + rotating refresh_token).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function handle_token( WP_REST_Request $request ) {
		$params = $request->get_body_params();
		if ( empty( $params ) ) {
			$json = $request->get_json_params();
			if ( is_array( $json ) ) {
				$params = $json;
			}
		}

		$grant_type = sanitize_text_field( self::str_param( $params, 'grant_type' ) );
		$creds      = $this->read_client_credentials( $request, $params );

		$client = $this->lookup_client( $creds[0] );
		if ( ! $client || ! $this->client_authenticated( $client, $creds[1] ) ) {
			return $this->oauth_error( 'invalid_client', 'Client authentication failed.', 401 );
		}

		$settings = $this->core->get_settings();
		if ( empty( $settings['enabled'] ) ) {
			return $this->oauth_error( 'temporarily_unavailable', 'Open MCP is disabled.', 503 );
		}

		$tokens = $this->get_tokens();

		if ( 'authorization_code' === $grant_type ) {
			$code          = self::str_param( $params, 'code' );
			$code_verifier = self::str_param( $params, 'code_verifier' );
			$redirect_uri  = self::str_param( $params, 'redirect_uri' );

			$t_key = 'omcp_oauth_code_' . hash( 'sha256', $code );
			$saved = '' !== $code ? get_transient( $t_key ) : false;
			if ( ! is_array( $saved ) ) {
				return $this->oauth_error( 'invalid_grant', 'Authorization code expired or invalid.' );
			}
			// Single use. If two requests race for the same code, only the one that actually deletes it continues.
			if ( ! delete_transient( $t_key ) ) {
				return $this->oauth_error( 'invalid_grant', 'Authorization code expired or invalid.' );
			}

			if ( ! hash_equals( (string) $saved['client_id'], $client['client_id'] ) ) {
				return $this->oauth_error( 'invalid_grant', 'Authorization code was issued to another client.' );
			}
			if ( '' === $redirect_uri || ! hash_equals( (string) $saved['redirect_uri'], $redirect_uri ) ) {
				return $this->oauth_error( 'invalid_grant', 'Redirect URI mismatch.' );
			}
			if ( ! preg_match( '/^[A-Za-z0-9\-._~]{43,128}$/', $code_verifier ) ) {
				return $this->oauth_error( 'invalid_grant', 'A valid PKCE code_verifier is required.' );
			}
			$computed = rtrim( strtr( base64_encode( hash( 'sha256', $code_verifier, true ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- PKCE S256 (RFC 7636).
			if ( ! hash_equals( (string) $saved['code_challenge'], $computed ) ) {
				return $this->oauth_error( 'invalid_grant', 'PKCE verification failed.' );
			}
			if ( ! user_can( (int) $saved['user_id'], 'manage_options' ) ) {
				return $this->oauth_error( 'invalid_grant', 'The authorizing user is no longer an administrator.' );
			}

			$scopes = isset( $saved['scopes'] ) && is_array( $saved['scopes'] ) ? $saved['scopes'] : self::SUPPORTED_SCOPES;
			$body   = $this->issue_tokens( $tokens, $client['client_id'], (int) $saved['user_id'], $scopes );
			$this->save_tokens( $tokens );

			$res = new WP_REST_Response( $body, 200 );
			$res->header( 'Cache-Control', 'no-store' );
			return $res;
		}

		if ( 'refresh_token' === $grant_type ) {
			$refresh_token = self::str_param( $params, 'refresh_token' );
			$r_hash        = hash( 'sha256', $refresh_token );
			if ( '' !== $refresh_token && isset( $tokens[ $r_hash ] ) && 'rotated' === $tokens[ $r_hash ]['type'] ) {
				// A refresh token that was already exchanged is being replayed: either it leaked or the client is
				// confused. OAuth 2.1 says to assume theft and end the whole chain, so the admin must reconnect.
				$this->revoke_chain( $tokens, $r_hash );
				$this->save_tokens( $tokens );
				return $this->oauth_error( 'invalid_grant', 'Refresh token was already used. The connection has been revoked; please authorize again.' );
			}
			if ( '' === $refresh_token || ! isset( $tokens[ $r_hash ] ) || 'refresh' !== $tokens[ $r_hash ]['type'] ) {
				return $this->oauth_error( 'invalid_grant', 'Invalid refresh token.' );
			}
			$record = $tokens[ $r_hash ];
			if ( ! hash_equals( (string) $record['client_id'], $client['client_id'] ) ) {
				return $this->oauth_error( 'invalid_grant', 'Refresh token was issued to another client.' );
			}
			if ( ! empty( $record['expires_at'] ) && time() > (int) $record['expires_at'] ) {
				$this->revoke_family( $tokens, $r_hash );
				$this->save_tokens( $tokens );
				return $this->oauth_error( 'invalid_grant', 'Refresh token expired.' );
			}
			if ( ! user_can( (int) $record['user_id'], 'manage_options' ) ) {
				$this->revoke_family( $tokens, $r_hash );
				$this->save_tokens( $tokens );
				return $this->oauth_error( 'invalid_grant', 'The authorizing user is no longer an administrator.' );
			}

			$scopes = isset( $record['scopes'] ) && is_array( $record['scopes'] ) ? $record['scopes'] : self::SUPPORTED_SCOPES;
			if ( ! empty( $params['scope'] ) ) {
				$narrow = self::parse_scopes( self::str_param( $params, 'scope' ) );
				if ( false === $narrow || array_diff( $narrow, $scopes ) ) {
					return $this->oauth_error( 'invalid_scope', 'Requested scope exceeds the original grant.' );
				}
				$scopes = $narrow;
			}

			// Rotate: the old refresh token and its access tokens stop working.
			$this->revoke_family( $tokens, $r_hash );
			$body = $this->issue_tokens( $tokens, $client['client_id'], (int) $record['user_id'], $scopes );
			// Remember the spent token (hash only) so a replay can be recognised and the chain shut down.
			$tokens[ $r_hash ] = array(
				'type'       => 'rotated',
				'client_id'  => $client['client_id'],
				'next'       => hash( 'sha256', $body['refresh_token'] ),
				'expires_at' => time() + self::ROTATED_TTL,
			);
			$this->save_tokens( $tokens );

			$res = new WP_REST_Response( $body, 200 );
			$res->header( 'Cache-Control', 'no-store' );
			return $res;
		}

		return $this->oauth_error( 'unsupported_grant_type', 'Only authorization_code and refresh_token are supported.' );
	}

	/**
	 * OAuth 2.0 Token Revocation (RFC 7009). Revoking a refresh token also revokes its access tokens.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function handle_revoke( WP_REST_Request $request ) {
		$params = $request->get_body_params();
		if ( empty( $params ) ) {
			$json   = $request->get_json_params();
			$params = is_array( $json ) ? $json : array();
		}
		$token     = self::str_param( $params, 'token' );
		$creds     = $this->read_client_credentials( $request, $params );
		$client_id = $creds[0];

		if ( '' !== $token ) {
			$tokens = $this->get_tokens();
			$hash   = hash( 'sha256', $token );
			if ( isset( $tokens[ $hash ] ) && ( '' === $client_id || hash_equals( (string) $tokens[ $hash ]['client_id'], $client_id ) ) ) {
				if ( 'refresh' === $tokens[ $hash ]['type'] ) {
					$this->revoke_family( $tokens, $hash );
				} else {
					unset( $tokens[ $hash ] );
				}
				$this->save_tokens( $tokens );
			}
		}
		// Always 200 so the endpoint can't be used to probe token validity.
		return new WP_REST_Response( array( 'revoked' => true ), 200 );
	}

	/**
	 * Validate an OAuth Bearer access token.
	 *
	 * @param string $token Access token.
	 * @return array|false Array with user_id, client_id, client_name, scopes; or false.
	 */
	public function validate_access_token( $token ) {
		if ( strpos( (string) $token, 'omcp_at_' ) !== 0 ) {
			return false;
		}
		$tokens = $this->get_tokens();
		$hash   = hash( 'sha256', (string) $token );
		if ( ! isset( $tokens[ $hash ] ) ) {
			return false;
		}
		$rec = $tokens[ $hash ];
		if ( 'access' !== $rec['type'] || empty( $rec['user_id'] ) ) {
			return false;
		}
		if ( ! empty( $rec['expires_at'] ) && time() > (int) $rec['expires_at'] ) {
			return false;
		}
		// The authorizing user must still be an administrator.
		if ( ! user_can( (int) $rec['user_id'], 'manage_options' ) ) {
			return false;
		}

		$cid        = isset( $rec['client_id'] ) ? (string) $rec['client_id'] : '';
		$registered = $this->get_dcr_clients();
		$cname      = ! empty( $registered[ $cid ]['client_name'] ) ? $registered[ $cid ]['client_name'] : __( 'OAuth 2.1 Client', 'open-mcp' );
		if ( ! isset( $registered[ $cid ] ) ) {
			$static = $this->load_static();
			if ( ! hash_equals( (string) $static['client_id'], $cid ) ) {
				return false; // The client this token was issued to no longer exists.
			}
			$cname = __( 'Open MCP Static OAuth Client', 'open-mcp' );
		}

		return array(
			'user_id'     => (int) $rec['user_id'],
			'client_id'   => $cid,
			'client_name' => $cname,
			// Tokens issued before 2.5.2 have no scopes recorded; they were full-access grants.
			'scopes'      => isset( $rec['scopes'] ) && is_array( $rec['scopes'] ) ? $rec['scopes'] : self::SUPPORTED_SCOPES,
		);
	}
}
