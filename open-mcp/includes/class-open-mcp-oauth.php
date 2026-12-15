<?php
/**
 * Open MCP OAuth 2.1 Authorization Server
 *
 * Implements RFC 9728 Protected Resource Metadata, RFC 8414 Authorization
 * Server Metadata, RFC 7591 Dynamic Client Registration, static OAuth Client
 * ID/Secret, PKCE (S256), and Persistent Refresh Tokens for Gemini Custom
 * Connected Apps and other OAuth 2.1 MCP clients.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Open_MCP_OAuth {

	/** @var Open_MCP_Core */
	private $core;

	public function __construct( Open_MCP_Core $core ) {
		$this->core = $core;
		$this->ensure_static_credentials();
		add_action( 'init', array( $this, 'handle_well_known_requests' ), 1 );
		add_action( 'init', array( $this, 'handle_authorize_frontend' ), 20 );
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Ensure a static OAuth Client ID and Client Secret exist.
	 *
	 * @return array
	 */
	public function ensure_static_credentials() {
		$creds = get_option( 'open_mcp_oauth_static', array() );
		if ( ! is_array( $creds ) || empty( $creds['client_id'] ) || empty( $creds['client_secret'] ) ) {
			$creds = array(
				'client_id'     => 'omcp_oauth_' . strtolower( wp_generate_password( 20, false, false ) ),
				'client_secret' => 'omcp_sec_' . wp_generate_password( 40, false, false ),
				'created_at'    => current_time( 'mysql' ),
			);
			update_option( 'open_mcp_oauth_static', $creds );
		}
		return $creds;
	}

	/**
	 * Rotate the static OAuth Client Secret.
	 *
	 * @return array
	 */
	public function rotate_static_secret() {
		$creds                  = $this->ensure_static_credentials();
		$creds['client_secret'] = 'omcp_sec_' . wp_generate_password( 40, false, false );
		$creds['rotated_at']    = current_time( 'mysql' );
		update_option( 'open_mcp_oauth_static', $creds );
		return $creds;
	}

	/**
	 * Return the non-REST authorization URL so WordPress login cookies work normally.
	 *
	 * @return string
	 */
	public function get_authorize_url() {
		return untrailingslashit( home_url() ) . '/open-mcp-oauth/authorize';
	}

	/**
	 * Serve /.well-known/oauth-protected-resource and /.well-known/oauth-authorization-server
	 * directly at the domain root so Gemini and MCP clients discover OAuth cleanly.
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
		$is_auth_meta = ( '/.well-known/oauth-authorization-server' === $path || '/.well-known/openid-configuration' === $path );

		if ( ! $is_protected && ! $is_auth_meta ) {
			return;
		}

		nocache_headers();
		header( 'Access-Control-Allow-Origin: *' );
		header( 'Access-Control-Allow-Methods: GET, OPTIONS' );
		header( 'Access-Control-Allow-Headers: Authorization, Content-Type' );

		if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'OPTIONS' === strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) ) {
			status_header( 204 );
			exit;
		}

		header( 'Content-Type: application/json; charset=utf-8' );
		status_header( 200 );

		$issuer = untrailingslashit( home_url() );

		if ( $is_protected ) {
			echo wp_json_encode(
				array(
					'resource'                 => rest_url( OPEN_MCP_NAMESPACE . '/rpc' ),
					'authorization_servers'    => array( $issuer ),
					'bearer_methods_supported' => array( 'header' ),
					'scopes_supported'         => array( 'mcp:read', 'mcp:write' ),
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
				'scopes_supported'                      => array( 'mcp:read', 'mcp:write' ),
			),
			JSON_UNESCAPED_SLASHES
		);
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
		$raw_uri = wp_unslash( $_SERVER['REQUEST_URI'] );
		$path    = wp_parse_url( $raw_uri, PHP_URL_PATH );
		if ( ! is_string( $path ) ) {
			return;
		}
		$path = rtrim( $path, '/' );

		// Redirect legacy REST authorize URL cleanly to the non-REST authorize URL.
		if ( '/wp-json/' . OPEN_MCP_NAMESPACE . '/oauth/authorize' === $path ) {
			$query  = wp_parse_url( $raw_uri, PHP_URL_QUERY );
			$target = $this->get_authorize_url() . ( $query ? '?' . $query : '' );
			nocache_headers();
			wp_safe_redirect( $target );
			exit;
		}

		if ( '/open-mcp-oauth/authorize' !== $path ) {
			return;
		}

		nocache_headers();

		$method                = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		$src                   = ( 'POST' === $method ) ? $_POST : $_GET;
		$client_id             = isset( $src['client_id'] ) ? sanitize_text_field( wp_unslash( (string) $src['client_id'] ) ) : '';
		$redirect_uri          = isset( $src['redirect_uri'] ) ? esc_url_raw( wp_unslash( (string) $src['redirect_uri'] ) ) : '';
		$state                 = isset( $src['state'] ) ? sanitize_text_field( wp_unslash( (string) $src['state'] ) ) : '';
		$scope                 = isset( $src['scope'] ) ? sanitize_text_field( wp_unslash( (string) $src['scope'] ) ) : '';
		$code_challenge        = isset( $src['code_challenge'] ) ? sanitize_text_field( wp_unslash( (string) $src['code_challenge'] ) ) : '';
		$code_challenge_method = isset( $src['code_challenge_method'] ) ? sanitize_text_field( wp_unslash( (string) $src['code_challenge_method'] ) ) : '';

		$client = $this->lookup_client( $client_id );
		if ( ! $client || '' === $redirect_uri ) {
			wp_die( 'Invalid OAuth client_id or redirect_uri.', 'Open MCP OAuth Error', array( 'response' => 400 ) );
		}

		// Require logged-in WordPress administrator (standard WP cookie auth works here!).
		if ( ! is_user_logged_in() ) {
			$current_url = ( is_ssl() ? 'https://' : 'http://' ) . sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ?? '' ) ) . $raw_uri;
			wp_safe_redirect( wp_login_url( $current_url ) );
			exit;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Only WordPress administrators can authorize Open MCP connections.', 'Forbidden', array( 'response' => 403 ) );
		}

		// Handle consent form POST.
		if ( 'POST' === $method ) {
			$nonce = isset( $_POST['omcp_oauth_nonce'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['omcp_oauth_nonce'] ) ) : '';
			if ( ! wp_verify_nonce( $nonce, 'omcp_oauth_consent' ) ) {
				wp_die( 'Security check failed. Please go back and try again.', 'Invalid Nonce', array( 'response' => 403 ) );
			}
			$decision = isset( $_POST['decision'] ) ? sanitize_key( wp_unslash( (string) $_POST['decision'] ) ) : '';
			if ( 'approve' !== $decision ) {
				$deny_url = add_query_arg(
					array(
						'error' => 'access_denied',
						'state' => $state,
					),
					$redirect_uri
				);
				wp_redirect( $deny_url );
				exit;
			}

			$code = 'omcp_code_' . wp_generate_password( 32, false, false );
			set_transient(
				'omcp_oauth_code_' . md5( $code ),
				array(
					'client_id'             => $client_id,
					'redirect_uri'          => $redirect_uri,
					'code_challenge'        => $code_challenge,
					'code_challenge_method' => $code_challenge_method,
					'scope'                 => $scope,
					'user_id'               => get_current_user_id(),
				),
				300
			);

			$callback = add_query_arg(
				array_filter(
					array(
						'code'  => $code,
						'state' => $state,
					),
					function ( $v ) {
						return '' !== $v;
					}
				),
				$redirect_uri
			);
			wp_redirect( $callback );
			exit;
		}

		// Render consent screen HTML.
		status_header( 200 );
		header( 'Content-Type: text/html; charset=utf-8' );
		$site_name   = get_bloginfo( 'name' );
		$client_name = isset( $client['client_name'] ) ? $client['client_name'] : $client_id;
		$action_url  = $this->get_authorize_url();
		$nonce_val   = wp_create_nonce( 'omcp_oauth_consent' );
		$user        = wp_get_current_user();
		?>
		<!DOCTYPE html>
		<html lang="en">
		<head>
			<meta charset="utf-8" />
			<meta name="viewport" content="width=device-width, initial-scale=1" />
			<title>Authorize Open MCP &mdash; <?php echo esc_html( $site_name ); ?></title>
			<style>
				body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; background: #0f172a; color: #f8fafc; display: flex; align-items: center; justify-content: center; min-height: 100vh; margin: 0; padding: 16px; }
				.card { background: #1e293b; border: 1px solid #334155; border-radius: 14px; max-width: 440px; width: 100%; padding: 28px; box-shadow: 0 20px 40px rgba(0,0,0,0.4); }
				h1 { font-size: 20px; margin: 0 0 8px; }
				p { font-size: 14px; color: #cbd5e1; line-height: 1.5; }
				.meta { background: #0f172a; border-radius: 8px; padding: 12px; font-size: 12px; color: #94a3b8; margin: 16px 0; word-break: break-all; }
				.actions { display: flex; gap: 10px; margin-top: 20px; }
				button { flex: 1; padding: 11px 16px; border-radius: 8px; font-size: 14px; font-weight: 600; cursor: pointer; border: none; }
				.approve { background: #2563eb; color: #fff; }
				.approve:hover { background: #1d4ed8; }
				.deny { background: #334155; color: #e2e8f0; }
			</style>
		</head>
		<body>
			<div class="card">
				<h1>Authorize Open MCP</h1>
				<p>Signed in as <strong><?php echo esc_html( $user->user_login ); ?></strong>. <strong><?php echo esc_html( $client_name ); ?></strong> wants to connect to <strong><?php echo esc_html( $site_name ); ?></strong> via Open MCP.</p>
				<div class="meta">
					<div><strong>Client ID:</strong> <?php echo esc_html( $client_id ); ?></div>
					<div><strong>Redirect URI:</strong> <?php echo esc_html( $redirect_uri ); ?></div>
				</div>
				<form method="post" action="<?php echo esc_url( $action_url ); ?>">
					<input type="hidden" name="omcp_oauth_nonce" value="<?php echo esc_attr( $nonce_val ); ?>" />
					<input type="hidden" name="client_id" value="<?php echo esc_attr( $client_id ); ?>" />
					<input type="hidden" name="redirect_uri" value="<?php echo esc_attr( $redirect_uri ); ?>" />
					<input type="hidden" name="state" value="<?php echo esc_attr( $state ); ?>" />
					<input type="hidden" name="scope" value="<?php echo esc_attr( $scope ); ?>" />
					<input type="hidden" name="code_challenge" value="<?php echo esc_attr( $code_challenge ); ?>" />
					<input type="hidden" name="code_challenge_method" value="<?php echo esc_attr( $code_challenge_method ); ?>" />
					<div class="actions">
						<button type="submit" name="decision" value="deny" class="deny">Deny</button>
						<button type="submit" name="decision" value="approve" class="approve">Approve &amp; Connect</button>
					</div>
				</form>
			</div>
		</body>
		</html>
		<?php
		exit;
	}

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
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			$ns,
			'/oauth/token',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_token' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			$ns,
			'/oauth/revoke',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_revoke' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * RFC 7591 Dynamic Client Registration.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function handle_register( WP_REST_Request $request ) {
		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			$body = $request->get_body_params();
		}
		$redirect_uris = isset( $body['redirect_uris'] ) && is_array( $body['redirect_uris'] )
			? array_values( array_map( 'esc_url_raw', $body['redirect_uris'] ) )
			: array();

		$client_name   = ! empty( $body['client_name'] ) ? sanitize_text_field( (string) $body['client_name'] ) : 'MCP OAuth Client';
		$auth_method   = ! empty( $body['token_endpoint_auth_method'] ) ? sanitize_text_field( (string) $body['token_endpoint_auth_method'] ) : 'client_secret_post';
		$client_id     = 'omcp_dcr_' . strtolower( wp_generate_password( 20, false, false ) );
		$client_secret = ( 'none' === $auth_method ) ? '' : 'omcp_sec_' . wp_generate_password( 36, false, false );

		$registered               = get_option( 'open_mcp_oauth_clients', array() );
		$registered               = is_array( $registered ) ? $registered : array();
		$registered[ $client_id ] = array(
			'client_id'                  => $client_id,
			'client_secret'              => $client_secret,
			'client_name'                => $client_name,
			'redirect_uris'              => $redirect_uris,
			'token_endpoint_auth_method' => $auth_method,
			'created_at'                 => time(),
		);
		update_option( 'open_mcp_oauth_clients', $registered );

		$resp = array(
			'client_id'                  => $client_id,
			'client_name'                => $client_name,
			'redirect_uris'              => $redirect_uris,
			'grant_types'                => array( 'authorization_code', 'refresh_token' ),
			'response_types'             => array( 'code' ),
			'token_endpoint_auth_method' => $auth_method,
			'client_id_issued_at'        => time(),
		);
		if ( '' !== $client_secret ) {
			$resp['client_secret']            = $client_secret;
			$resp['client_secret_expires_at'] = 0;
		}
		return new WP_REST_Response( $resp, 201 );
	}

	/**
	 * Verify client_id exists (either static credentials or DCR client).
	 *
	 * @param string $client_id Client ID.
	 * @return array|null
	 */
	private function lookup_client( $client_id ) {
		$static = $this->ensure_static_credentials();
		if ( '' !== $client_id && hash_equals( $static['client_id'], $client_id ) ) {
			return array(
				'client_id'     => $static['client_id'],
				'client_secret' => $static['client_secret'],
				'client_name'   => 'Open MCP Static OAuth Client',
				'redirect_uris' => array(),
			);
		}
		$registered = get_option( 'open_mcp_oauth_clients', array() );
		if ( is_array( $registered ) && isset( $registered[ $client_id ] ) ) {
			return $registered[ $client_id ];
		}
		return null;
	}

	/**
	 * OAuth 2.1 Token endpoint (authorization_code with PKCE + persistent refresh_token).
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

		$grant_type    = isset( $params['grant_type'] ) ? sanitize_text_field( (string) $params['grant_type'] ) : '';
		$client_id     = isset( $params['client_id'] ) ? sanitize_text_field( (string) $params['client_id'] ) : '';
		$client_secret = isset( $params['client_secret'] ) ? (string) $params['client_secret'] : '';

		$auth_header = $request->get_header( 'authorization' );
		if ( is_string( $auth_header ) && stripos( $auth_header, 'Basic ' ) === 0 ) {
			$decoded = base64_decode( trim( substr( $auth_header, 6 ) ), true );
			if ( is_string( $decoded ) && strpos( $decoded, ':' ) !== false ) {
				list( $b_id, $b_sec ) = explode( ':', $decoded, 2 );
				if ( '' === $client_id ) {
					$client_id = $b_id;
				}
				if ( '' === $client_secret ) {
					$client_secret = $b_sec;
				}
			}
		}

		$tokens = get_option( 'open_mcp_oauth_tokens', array() );
		$tokens = is_array( $tokens ) ? $tokens : array();

		if ( 'authorization_code' === $grant_type ) {
			$code          = isset( $params['code'] ) ? (string) $params['code'] : '';
			$code_verifier = isset( $params['code_verifier'] ) ? (string) $params['code_verifier'] : '';
			$redirect_uri  = isset( $params['redirect_uri'] ) ? esc_url_raw( (string) $params['redirect_uri'] ) : '';

			$t_key = 'omcp_oauth_code_' . md5( $code );
			$saved = get_transient( $t_key );
			if ( ! is_array( $saved ) ) {
				return new WP_REST_Response( array( 'error' => 'invalid_grant', 'error_description' => 'Authorization code expired or invalid.' ), 400 );
			}
			delete_transient( $t_key );

			if ( '' !== $client_id && $saved['client_id'] !== $client_id ) {
				return new WP_REST_Response( array( 'error' => 'invalid_client', 'error_description' => 'Client ID mismatch.' ), 401 );
			}

			$client = $this->lookup_client( $saved['client_id'] );
			if ( $client && ! empty( $client['client_secret'] ) && '' !== $client_secret && ! hash_equals( $client['client_secret'], $client_secret ) ) {
				return new WP_REST_Response( array( 'error' => 'invalid_client', 'error_description' => 'Invalid client secret.' ), 401 );
			}

			if ( '' !== $redirect_uri && $saved['redirect_uri'] !== $redirect_uri ) {
				return new WP_REST_Response( array( 'error' => 'invalid_grant', 'error_description' => 'Redirect URI mismatch.' ), 400 );
			}

			if ( ! empty( $saved['code_challenge'] ) ) {
				$computed = rtrim( strtr( base64_encode( hash( 'sha256', $code_verifier, true ) ), '+/', '-_' ), '=' );
				if ( ! hash_equals( $saved['code_challenge'], $computed ) ) {
					return new WP_REST_Response( array( 'error' => 'invalid_grant', 'error_description' => 'PKCE verification failed.' ), 400 );
				}
			}

			$access_token  = 'omcp_at_' . wp_generate_password( 42, false, false );
			$refresh_token = 'omcp_rt_' . wp_generate_password( 42, false, false );
			$expires_in    = 86400;

			$tokens[ hash( 'sha256', $access_token ) ] = array(
				'type'         => 'access',
				'client_id'    => $saved['client_id'],
				'user_id'      => (int) $saved['user_id'],
				'refresh_hash' => hash( 'sha256', $refresh_token ),
				'expires_at'   => time() + $expires_in,
			);
			$tokens[ hash( 'sha256', $refresh_token ) ] = array(
				'type'       => 'refresh',
				'client_id'  => $saved['client_id'],
				'user_id'    => (int) $saved['user_id'],
				'expires_at' => time() + ( 180 * DAY_IN_SECONDS ),
			);
			update_option( 'open_mcp_oauth_tokens', $tokens );

			return new WP_REST_Response(
				array(
					'access_token'  => $access_token,
					'token_type'    => 'Bearer',
					'expires_in'    => $expires_in,
					'refresh_token' => $refresh_token,
					'scope'         => ! empty( $saved['scope'] ) ? $saved['scope'] : 'mcp:read mcp:write',
				),
				200
			);
		}

		if ( 'refresh_token' === $grant_type ) {
			$refresh_token = isset( $params['refresh_token'] ) ? (string) $params['refresh_token'] : '';
			$r_hash        = hash( 'sha256', $refresh_token );
			if ( ! isset( $tokens[ $r_hash ] ) || 'refresh' !== $tokens[ $r_hash ]['type'] ) {
				return new WP_REST_Response( array( 'error' => 'invalid_grant', 'error_description' => 'Invalid refresh token.' ), 400 );
			}
			$record = $tokens[ $r_hash ];
			if ( ! empty( $record['expires_at'] ) && time() > (int) $record['expires_at'] ) {
				unset( $tokens[ $r_hash ] );
				update_option( 'open_mcp_oauth_tokens', $tokens );
				return new WP_REST_Response( array( 'error' => 'invalid_grant', 'error_description' => 'Refresh token expired.' ), 400 );
			}

			$tokens[ $r_hash ]['expires_at'] = time() + ( 180 * DAY_IN_SECONDS );
			$access_token                    = 'omcp_at_' . wp_generate_password( 42, false, false );
			$expires_in                      = 86400;

			$tokens[ hash( 'sha256', $access_token ) ] = array(
				'type'         => 'access',
				'client_id'    => $record['client_id'],
				'user_id'      => (int) $record['user_id'],
				'refresh_hash' => $r_hash,
				'expires_at'   => time() + $expires_in,
			);
			update_option( 'open_mcp_oauth_tokens', $tokens );

			return new WP_REST_Response(
				array(
					'access_token'  => $access_token,
					'token_type'    => 'Bearer',
					'expires_in'    => $expires_in,
					'refresh_token' => $refresh_token,
				),
				200
			);
		}

		return new WP_REST_Response( array( 'error' => 'unsupported_grant_type' ), 400 );
	}

	/**
	 * OAuth 2.1 Revocation endpoint.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function handle_revoke( WP_REST_Request $request ) {
		$token = (string) $request->get_param( 'token' );
		if ( '' !== $token ) {
			$tokens = get_option( 'open_mcp_oauth_tokens', array() );
			$hash   = hash( 'sha256', $token );
			if ( is_array( $tokens ) && isset( $tokens[ $hash ] ) ) {
				unset( $tokens[ $hash ] );
				update_option( 'open_mcp_oauth_tokens', $tokens );
			}
		}
		return new WP_REST_Response( array( 'revoked' => true ), 200 );
	}

	/**
	 * Validate an OAuth Bearer access token.
	 *
	 * @param string $token Access token.
	 * @return int|false WordPress user ID if valid, false otherwise.
	 */
	public function validate_access_token( $token ) {
		if ( strpos( $token, 'omcp_at_' ) !== 0 ) {
			return false;
		}
		$tokens = get_option( 'open_mcp_oauth_tokens', array() );
		$hash   = hash( 'sha256', $token );
		if ( ! is_array( $tokens ) || ! isset( $tokens[ $hash ] ) ) {
			return false;
		}
		$rec = $tokens[ $hash ];
		if ( 'access' !== $rec['type'] ) {
			return false;
		}
		if ( ! empty( $rec['expires_at'] ) && time() > (int) $rec['expires_at'] ) {
			return false;
		}
		return ! empty( $rec['user_id'] ) ? (int) $rec['user_id'] : false;
	}

	/**
	 * Return metadata for a valid OAuth access token.
	 *
	 * @param string $token Access token.
	 * @return array
	 */
	public function get_token_info( $token ) {
		$tokens = get_option( 'open_mcp_oauth_tokens', array() );
		$hash   = hash( 'sha256', (string) $token );
		if ( ! is_array( $tokens ) || ! isset( $tokens[ $hash ] ) ) {
			return array();
		}
		$rec        = $tokens[ $hash ];
		$cid        = isset( $rec['client_id'] ) ? (string) $rec['client_id'] : '';
		$registered = get_option( 'open_mcp_oauth_clients', array() );
		$cname      = ( is_array( $registered ) && ! empty( $registered[ $cid ]['client_name'] ) ) ? $registered[ $cid ]['client_name'] : 'Google Gemini (OAuth 2.1)';
		return array(
			'client_id'   => $cid,
			'client_name' => $cname,
			'user_id'     => isset( $rec['user_id'] ) ? (int) $rec['user_id'] : 0,
		);
	}
}
