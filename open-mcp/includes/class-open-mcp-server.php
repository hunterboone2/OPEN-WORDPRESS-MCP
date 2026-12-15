<?php
/**
 * Open MCP Protocol Server
 *
 * Implements JSON-RPC 2.0 over Streamable HTTP at /wp-json/open-mcp/v1/rpc.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Open_MCP_Server {

	/**
	 * Core engine.
	 *
	 * @var Open_MCP_Core
	 */
	private $core;

	/**
	 * MCP protocol revisions this server understands, newest last.
	 */
	const PROTOCOL_VERSIONS = array( '2024-11-05', '2025-03-26', '2025-06-18', '2025-11-25' );

	/**
	 * Maximum JSON-RPC batch size.
	 */
	const MAX_BATCH = 25;

	/**
	 * Constructor.
	 *
	 * @param Open_MCP_Core $core Core engine.
	 */
	public function __construct( Open_MCP_Core $core ) {
		$this->core = $core;
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		// Priority 20: WordPress core adds its own permissive CORS headers at priority 10; ours must have the last word.
		add_filter( 'rest_pre_serve_request', array( $this, 'maybe_add_cors_headers' ), 20, 4 );
	}

	/**
	 * Register MCP RPC route.
	 */
	public function register_routes() {
		register_rest_route(
			OPEN_MCP_NAMESPACE,
			'/rpc',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'handle_rpc' ),
					'permission_callback' => array( $this, 'check_rpc_permission' ),
				),
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'handle_discovery' ),
					'permission_callback' => '__return_true',
				),
				array(
					'methods'             => 'OPTIONS',
					'callback'            => array( $this, 'handle_options' ),
					'permission_callback' => '__return_true',
				),
			)
		);
	}

	/**
	 * Parse the configured CORS allowlist into normalized origins (scheme://host[:port]).
	 *
	 * @return array{wildcard:bool,origins:string[]}
	 */
	private function allowed_origins() {
		$settings = $this->core->get_settings();
		$raw      = isset( $settings['cors_origins'] ) ? trim( (string) $settings['cors_origins'] ) : '';
		if ( '*' === $raw ) {
			return array(
				'wildcard' => true,
				'origins'  => array(),
			);
		}
		$origins = array();
		foreach ( preg_split( '/[\s,]+/', $raw, -1, PREG_SPLIT_NO_EMPTY ) as $item ) {
			$norm = self::normalize_origin( $item );
			if ( '' !== $norm ) {
				$origins[] = $norm;
			}
		}
		$origins[] = self::normalize_origin( home_url() );
		$origins[] = self::normalize_origin( admin_url() );
		return array(
			'wildcard' => false,
			'origins'  => array_values( array_unique( array_filter( $origins ) ) ),
		);
	}

	/**
	 * Normalize a URL to an origin string.
	 *
	 * @param string $url URL or origin.
	 * @return string
	 */
	public static function normalize_origin( $url ) {
		$p = wp_parse_url( trim( (string) $url ) );
		if ( ! is_array( $p ) || empty( $p['scheme'] ) || empty( $p['host'] ) || ! in_array( strtolower( $p['scheme'] ), array( 'http', 'https' ), true ) ) {
			return '';
		}
		return strtolower( $p['scheme'] ) . '://' . strtolower( $p['host'] ) . ( isset( $p['port'] ) ? ':' . (int) $p['port'] : '' );
	}

	/**
	 * Whether a request Origin is allowed.
	 *
	 * @param string $origin Origin header value.
	 * @return bool
	 */
	private function origin_allowed( $origin ) {
		$cfg = $this->allowed_origins();
		if ( $cfg['wildcard'] ) {
			return true;
		}
		return in_array( self::normalize_origin( $origin ), $cfg['origins'], true );
	}

	/**
	 * Set CORS headers on Open MCP's public routes (RPC + OAuth).
	 *
	 * WordPress core reflects every Origin with Access-Control-Allow-Credentials on all REST routes. On these
	 * routes that is replaced: only allow-listed origins are reflected ('*' must be chosen explicitly), credentials
	 * are never allowed cross-origin (clients authenticate with a Bearer token, not cookies), and the MCP request
	 * headers are permitted. The wp-admin routes under /admin/ keep core's behavior.
	 *
	 * @param bool             $served  Whether request has been served.
	 * @param WP_HTTP_Response $result  Response object.
	 * @param WP_REST_Request  $request Request object.
	 * @param WP_REST_Server   $server  Server object.
	 * @return bool
	 */
	public function maybe_add_cors_headers( $served, $result, $request, $server ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Filter signature.
		$route = $request->get_route();
		if ( strpos( $route, '/' . OPEN_MCP_NAMESPACE . '/' ) !== 0 || strpos( $route, '/' . OPEN_MCP_NAMESPACE . '/admin/' ) === 0 ) {
			return $served;
		}

		// Drop what core sent for this response; it is rebuilt below for allowed origins only.
		foreach ( array( 'Access-Control-Allow-Origin', 'Access-Control-Allow-Credentials', 'Access-Control-Allow-Methods', 'Access-Control-Allow-Headers', 'Access-Control-Expose-Headers' ) as $name ) {
			header_remove( $name );
		}
		header( 'Vary: Origin', false );

		$origin = $request->get_header( 'origin' );
		if ( ! is_string( $origin ) || '' === $origin ) {
			return $served;
		}
		$cfg = $this->allowed_origins();
		if ( $cfg['wildcard'] ) {
			header( 'Access-Control-Allow-Origin: *' );
		} elseif ( $this->origin_allowed( $origin ) ) {
			header( 'Access-Control-Allow-Origin: ' . self::normalize_origin( $origin ) );
		} else {
			return $served;
		}
		header( 'Access-Control-Allow-Methods: GET, POST, OPTIONS' );
		header( 'Access-Control-Allow-Headers: Authorization, Content-Type, X-Open-MCP-Token, X-WP-Nonce, Mcp-Session-Id, MCP-Protocol-Version' );
		header( 'Access-Control-Expose-Headers: Mcp-Session-Id, WWW-Authenticate' );
		header( 'Access-Control-Max-Age: 600' );
		return $served;
	}

	/**
	 * Permission callback for the RPC endpoint: Origin validation (DNS-rebinding protection) + authentication.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function check_rpc_permission( WP_REST_Request $request ) {
		$origin = $request->get_header( 'origin' );
		if ( is_string( $origin ) && '' !== $origin && 'null' !== $origin && ! $this->origin_allowed( $origin ) ) {
			return new WP_Error( 'open_mcp_origin_forbidden', __( 'This Origin is not allowed to call Open MCP. Add it under Open MCP → Dashboard → Allowed CORS origins.', 'open-mcp' ), array( 'status' => 403 ) );
		}
		return $this->core->authenticate_request( $request );
	}

	/**
	 * OPTIONS preflight handler.
	 *
	 * @return WP_REST_Response
	 */
	public function handle_options() {
		return new WP_REST_Response( null, 204 );
	}

	/**
	 * GET discovery endpoint for health checks.
	 *
	 * @return WP_REST_Response
	 */
	public function handle_discovery( WP_REST_Request $request ) {
		// Streamable HTTP: this server does not offer a server-initiated SSE stream.
		$accept = (string) $request->get_header( 'accept' );
		if ( false !== stripos( $accept, 'text/event-stream' ) ) {
			$res = new WP_REST_Response( null, 405 );
			$res->header( 'Allow', 'POST, OPTIONS' );
			return $res;
		}
		// Anonymous callers only learn that an MCP endpoint lives here, not the version or tool inventory.
		return new WP_REST_Response(
			array(
				'name'     => 'Open MCP',
				'protocol' => 'MCP JSON-RPC 2.0 (Streamable HTTP)',
				'endpoint' => rest_url( OPEN_MCP_NAMESPACE . '/rpc' ),
				'status'   => 'ready',
			),
			200
		);
	}

	/**
	 * Main JSON-RPC 2.0 dispatcher.
	 *
	 * @param WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response
	 */
	public function handle_rpc( WP_REST_Request $request ) {
		$this->core->set_context( 'mcp' );
		$raw  = $request->get_body();
		$body = json_decode( $raw, true );

		if ( ! is_array( $body ) ) {
			return $this->rpc_error( null, -32700, 'Parse error: Invalid JSON payload.' );
		}
		if ( array() === $body ) {
			return $this->rpc_error( null, -32600, 'Invalid Request: empty request.' );
		}

		// Handle JSON-RPC batch requests.
		if ( array_keys( $body ) === range( 0, count( $body ) - 1 ) ) {
			if ( count( $body ) > self::MAX_BATCH ) {
				return $this->rpc_error( null, -32600, sprintf( 'Invalid Request: batch exceeds %d calls.', self::MAX_BATCH ) );
			}
			$responses = array();
			foreach ( $body as $single ) {
				if ( ! is_array( $single ) ) {
					$responses[] = $this->format_error( null, -32600, 'Invalid Request: batch items must be objects.' );
					continue;
				}
				$res = $this->dispatch_single( $single );
				if ( null !== $res ) {
					$responses[] = $res;
				}
			}
			if ( empty( $responses ) ) {
				return new WP_REST_Response( null, 202 ); // A batch of notifications has nothing to answer.
			}
			return new WP_REST_Response( $responses, 200 );
		}

		$res = $this->dispatch_single( $body );
		if ( null === $res ) {
			return new WP_REST_Response( null, 202 );
		}

		return new WP_REST_Response( $res, 200 );
	}

	/**
	 * Dispatch a single JSON-RPC 2.0 request object.
	 *
	 * @param array $payload Request object.
	 * @return array|null
	 */
	public function dispatch_single( $payload ) {
		if ( ! is_array( $payload ) ) {
			return $this->format_error( null, -32600, 'Invalid Request.' );
		}
		$id     = array_key_exists( 'id', $payload ) ? $payload['id'] : null;
		$method = isset( $payload['method'] ) ? (string) $payload['method'] : '';
		$params = isset( $payload['params'] ) && is_array( $payload['params'] ) ? $payload['params'] : array();

		if ( '' === $method ) {
			return $this->format_error( $id, -32600, 'Invalid Request: missing method.' );
		}

		// Notifications have no id and expect no JSON-RPC body.
		if ( strpos( $method, 'notifications/' ) === 0 && null === $id ) {
			return null;
		}

		switch ( $method ) {
			case 'initialize':
				if ( ! empty( $params['clientInfo']['name'] ) ) {
					$this->core->note_initialized_client(
						(string) $params['clientInfo']['name'],
						isset( $params['clientInfo']['version'] ) ? (string) $params['clientInfo']['version'] : ''
					);
				}
				$client_version = isset( $params['protocolVersion'] ) ? (string) $params['protocolVersion'] : '';
				$latest         = self::PROTOCOL_VERSIONS[ count( self::PROTOCOL_VERSIONS ) - 1 ];
				$protocol       = in_array( $client_version, self::PROTOCOL_VERSIONS, true ) ? $client_version : $latest;

				return $this->format_result(
					$id,
					array(
						'protocolVersion' => $protocol,
						'capabilities'    => array(
							'tools'     => array( 'listChanged' => false ),
							'resources' => array(
								'subscribe'   => false,
								'listChanged' => false,
							),
							'prompts'   => array( 'listChanged' => false ),
						),
						'serverInfo'      => array(
							'name'    => 'Open MCP for WordPress',
							'version' => OPEN_MCP_VERSION,
						),
					)
				);

			case 'ping':
				return $this->format_result( $id, new stdClass() );

			case 'tools/list':
				$tools = array();
				// Only tools this caller may actually run are listed (read-only, approval and advanced-tool rules applied).
				foreach ( $this->core->get_callable_tools() as $tool ) {
					$schema = $tool['inputSchema'];
					if ( isset( $schema['properties'] ) && is_array( $schema['properties'] ) && empty( $schema['properties'] ) ) {
						$schema['properties'] = new stdClass();
					}
					$title   = ucwords( str_replace( '_', ' ', $tool['name'] ) );
					$tools[] = array(
						'name'        => $tool['name'],
						'title'       => $title,
						'description' => $tool['description'],
						'inputSchema' => $schema,
						'annotations' => array(
							'title'           => $title,
							'readOnlyHint'    => ! empty( $tool['read_only'] ),
							'destructiveHint' => empty( $tool['read_only'] ) && ! empty( $tool['destructive'] ),
							'openWorldHint'   => false,
						),
					);
				}
				return $this->format_result( $id, array( 'tools' => $tools ) );

			case 'tools/call':
				$tool_name = isset( $params['name'] ) ? sanitize_key( (string) $params['name'] ) : '';
				$tool_args = isset( $params['arguments'] ) && is_array( $params['arguments'] ) ? $params['arguments'] : array();

				if ( '' === $tool_name ) {
					return $this->format_error( $id, -32602, 'Invalid params: missing tool name.' );
				}

				$output = $this->core->execute_tool( $tool_name, $tool_args );

				if ( is_wp_error( $output ) && in_array( $output->get_error_code(), array( 'open_mcp_tool_not_found', 'open_mcp_invalid_params' ), true ) ) {
					return $this->format_error( $id, -32602, $output->get_error_message() );
				}

				if ( is_wp_error( $output ) ) {
					return $this->format_result(
						$id,
						array(
							'isError' => true,
							'content' => array(
								array(
									'type' => 'text',
									'text' => $output->get_error_message(),
								),
							),
						)
					);
				}

				$text = is_string( $output ) ? $output : wp_json_encode( $output, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
				return $this->format_result(
					$id,
					array(
						'isError' => false,
						'content' => array(
							array(
								'type' => 'text',
								'text' => $text,
							),
						),
					)
				);

			case 'resources/list':
				$list = array();
				foreach ( $this->core->get_resources() as $res ) {
					$list[] = array(
						'uri'         => $res['uri'],
						'name'        => $res['name'],
						'description' => $res['description'],
						'mimeType'    => $res['mimeType'],
					);
				}
				return $this->format_result( $id, array( 'resources' => $list ) );

			case 'resources/read':
				$uri = isset( $params['uri'] ) ? (string) $params['uri'] : '';
				$res = $this->core->read_resource( $uri );
				if ( is_wp_error( $res ) ) {
					return $this->format_error( $id, -32602, $res->get_error_message() );
				}
				return $this->format_result( $id, array( 'contents' => array( $res ) ) );

			case 'prompts/list':
				$list = array();
				foreach ( $this->core->get_prompts() as $prompt ) {
					$list[] = array(
						'name'        => $prompt['name'],
						'description' => $prompt['description'],
						'arguments'   => $prompt['arguments'],
					);
				}
				return $this->format_result( $id, array( 'prompts' => $list ) );

			case 'prompts/get':
				$pname = isset( $params['name'] ) ? (string) $params['name'] : '';
				$pargs = isset( $params['arguments'] ) && is_array( $params['arguments'] ) ? $params['arguments'] : array();
				$res   = $this->core->get_prompt( $pname, $pargs );
				if ( is_wp_error( $res ) ) {
					return $this->format_error( $id, -32602, $res->get_error_message() );
				}
				return $this->format_result( $id, $res );

			default:
				return $this->format_error( $id, -32601, sprintf( 'Method not found: %s', $method ) );
		}
	}

	/**
	 * Build JSON-RPC success array.
	 *
	 * @param mixed $id     Request ID.
	 * @param mixed $result Result data.
	 * @return array
	 */
	private function format_result( $id, $result ) {
		return array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'result'  => $result,
		);
	}

	/**
	 * Build JSON-RPC error array.
	 *
	 * @param mixed  $id      Request ID.
	 * @param int    $code    Error code.
	 * @param string $message Error message.
	 * @return array
	 */
	private function format_error( $id, $code, $message ) {
		return array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'error'   => array(
				'code'    => $code,
				'message' => $message,
			),
		);
	}

	/**
	 * Return a WP_REST_Response wrapping a JSON-RPC error.
	 *
	 * @param mixed  $id      Request ID.
	 * @param int    $code    Error code.
	 * @param string $message Error message.
	 * @return WP_REST_Response
	 */
	private function rpc_error( $id, $code, $message ) {
		return new WP_REST_Response( $this->format_error( $id, $code, $message ), 200 );
	}
}
