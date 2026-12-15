<?php
/**
 * Open MCP Admin REST API
 *
 * Powers the wp-admin Dashboard, Models & Clients, Modules, Web Editor
 * Approval Queue, Workspace Snapshots, Playground, and Audit Log.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Open_MCP_Rest {

	/** @var Open_MCP_Core */
	private $core;

	/**
	 * Constructor.
	 *
	 * @param Open_MCP_Core $core Core engine.
	 */
	public function __construct( Open_MCP_Core $core ) {
		$this->core = $core;
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Admin capability check.
	 *
	 * @return bool|WP_Error
	 */
	public function check_admin() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}
		// Honor the "Allow Application Passwords" switch here too, so turning it off really closes that door.
		$settings = $this->core->get_settings();
		if ( empty( $settings['allow_app_password'] ) && did_action( 'application_password_did_authenticate' ) ) {
			return new WP_Error( 'open_mcp_app_password_disabled', __( 'Application Password authentication is disabled in Open MCP settings.', 'open-mcp' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * Register internal admin endpoints.
	 */
	public function register_routes() {
		$ns = OPEN_MCP_NAMESPACE;

		register_rest_route(
			$ns,
			'/admin/state',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_state' ),
				'permission_callback' => array( $this, 'check_admin' ),
			)
		);

		register_rest_route(
			$ns,
			'/admin/settings',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'save_settings' ),
				'permission_callback' => array( $this, 'check_admin' ),
			)
		);

		register_rest_route(
			$ns,
			'/admin/rotate-oauth-secret',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'rotate_oauth_secret' ),
				'permission_callback' => array( $this, 'check_admin' ),
			)
		);

		register_rest_route(
			$ns,
			'/admin/rotate-token',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'rotate_token' ),
				'permission_callback' => array( $this, 'check_admin' ),
			)
		);

		// Live Connections status routes.
		register_rest_route(
			$ns,
			'/admin/connections',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_connections' ),
				'permission_callback' => array( $this, 'check_admin' ),
			)
		);

		register_rest_route(
			$ns,
			'/admin/connections/rename',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'rename_connection' ),
				'permission_callback' => array( $this, 'check_admin' ),
			)
		);

		register_rest_route(
			$ns,
			'/admin/connections/revoke',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'revoke_connection' ),
				'permission_callback' => array( $this, 'check_admin' ),
			)
		);

		// Multi-Client routes.
		register_rest_route(
			$ns,
			'/admin/clients',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'get_clients' ),
					'permission_callback' => array( $this, 'check_admin' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'save_client' ),
					'permission_callback' => array( $this, 'check_admin' ),
				),
			)
		);

		register_rest_route(
			$ns,
			'/admin/clients/(?P<id>[a-zA-Z0-9_-]+)/rotate',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'rotate_client_token' ),
				'permission_callback' => array( $this, 'check_admin' ),
			)
		);

		register_rest_route(
			$ns,
			'/admin/usage',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_usage' ),
				'permission_callback' => array( $this, 'check_admin' ),
			)
		);

		register_rest_route(
			$ns,
			'/admin/usage/limit',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'set_usage_limit' ),
				'permission_callback' => array( $this, 'check_admin' ),
			)
		);

		register_rest_route(
			$ns,
			'/admin/usage/reset',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'reset_usage' ),
				'permission_callback' => array( $this, 'check_admin' ),
			)
		);

		register_rest_route(
			$ns,
			'/admin/clients/(?P<id>[a-zA-Z0-9_-]+)/reset-usage',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'reset_client_usage' ),
				'permission_callback' => array( $this, 'check_admin' ),
			)
		);

		register_rest_route(
			$ns,
			'/admin/clients/(?P<id>[a-zA-Z0-9_-]+)',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( $this, 'delete_client' ),
				'permission_callback' => array( $this, 'check_admin' ),
			)
		);

		// Multi-Model routes.
		register_rest_route(
			$ns,
			'/admin/models',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'get_models' ),
					'permission_callback' => array( $this, 'check_admin' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'save_model' ),
					'permission_callback' => array( $this, 'check_admin' ),
				),
			)
		);

		register_rest_route(
			$ns,
			'/admin/models/(?P<id>[a-zA-Z0-9_-]+)/test',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'test_model' ),
				'permission_callback' => array( $this, 'check_admin' ),
			)
		);

		register_rest_route(
			$ns,
			'/admin/models/(?P<id>[a-zA-Z0-9_-]+)',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( $this, 'delete_model' ),
				'permission_callback' => array( $this, 'check_admin' ),
			)
		);

		register_rest_route(
			$ns,
			'/admin/run-tool',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'run_tool' ),
				'permission_callback' => array( $this, 'check_admin' ),
			)
		);

		register_rest_route(
			$ns,
			'/admin/edits',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_edits' ),
				'permission_callback' => array( $this, 'check_admin' ),
			)
		);

		register_rest_route(
			$ns,
			'/admin/edits/(?P<id>\d+)/(?P<action>approve|reject|undo)',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_edit_action' ),
				'permission_callback' => array( $this, 'check_admin' ),
			)
		);

		register_rest_route(
			$ns,
			'/admin/workspaces',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'get_workspaces' ),
					'permission_callback' => array( $this, 'check_admin' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'create_workspace' ),
					'permission_callback' => array( $this, 'check_admin' ),
				),
			)
		);

		register_rest_route(
			$ns,
			'/admin/workspaces/(?P<id>\d+)/snapshot',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'create_snapshot' ),
				'permission_callback' => array( $this, 'check_admin' ),
			)
		);

		register_rest_route(
			$ns,
			'/admin/snapshots/(?P<id>\d+)/restore',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'restore_snapshot' ),
				'permission_callback' => array( $this, 'check_admin' ),
			)
		);

		register_rest_route(
			$ns,
			'/admin/logs',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'get_logs' ),
					'permission_callback' => array( $this, 'check_admin' ),
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( $this, 'clear_logs' ),
					'permission_callback' => array( $this, 'check_admin' ),
				),
			)
		);
	}

	/**
	 * Return full dashboard state.
	 *
	 * @return WP_REST_Response
	 */
	public function get_state() {
		$tools_out = array();
		foreach ( $this->core->get_tools( true ) as $tool ) {
			$tools_out[] = array(
				'name'        => $tool['name'],
				'module'      => $tool['module'],
				'description' => $tool['description'],
				'read_only'   => ! empty( $tool['read_only'] ),
				'enabled'     => $this->core->is_module_enabled( $tool['module'] ),
				'inputSchema' => $tool['inputSchema'],
			);
		}

		return new WP_REST_Response(
			array(
				'version'     => OPEN_MCP_VERSION,
				'endpoint'    => rest_url( OPEN_MCP_NAMESPACE . '/rpc' ),
				'settings'    => $this->core->get_public_settings(),
				'modules'     => array_values( $this->core->get_modules() ),
				'tools'       => $tools_out,
				'clients'     => $this->core->get_clients_for_ui(),
				'usage'       => $this->core->get_usage_rows(),
				'connections' => $this->core->get_active_connections(),
				'models'      => array_values( $this->core->get_models( true ) ),
				'oauth'       => $this->core->oauth ? $this->core->oauth->ensure_static_credentials() : array(),
			),
			200
		);
	}

	/**
	 * Save plugin settings & module toggles.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function save_settings( WP_REST_Request $request ) {
		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			return new WP_REST_Response( array( 'error' => 'Invalid payload' ), 400 );
		}

		$clean = array();
		$bools = array( 'enabled', 'allow_app_password', 'allow_query_token', 'read_only_mode', 'require_approval', 'audit_logging', 'allow_dangerous_tools' );
		foreach ( $bools as $key ) {
			if ( array_key_exists( $key, $body ) ) {
				$clean[ $key ] = (bool) $body[ $key ];
			}
		}

		if ( isset( $body['cors_origins'] ) ) {
			$raw = trim( (string) $body['cors_origins'] );
			if ( '*' === $raw ) {
				$clean['cors_origins'] = '*';
			} else {
				$list = array();
				foreach ( preg_split( '/[\s,]+/', $raw, -1, PREG_SPLIT_NO_EMPTY ) as $item ) {
					$norm = Open_MCP_Server::normalize_origin( $item );
					if ( '' === $norm ) {
						/* translators: %s: invalid origin value. */
						return new WP_REST_Response( array( 'error' => sprintf( __( 'Invalid origin: %s', 'open-mcp' ), $item ) ), 400 );
					}
					$list[] = $norm;
				}
				$clean['cors_origins'] = implode( "\n", array_unique( $list ) );
			}
		}

		if ( isset( $body['oauth_static_redirect_uris'] ) ) {
			$list = array();
			foreach ( preg_split( '/[\s,]+/', (string) $body['oauth_static_redirect_uris'], -1, PREG_SPLIT_NO_EMPTY ) as $item ) {
				if ( ! Open_MCP_OAuth::is_valid_redirect_uri( $item ) ) {
					/* translators: %s: invalid redirect URI. */
					return new WP_REST_Response( array( 'error' => sprintf( __( 'Invalid redirect URI: %s', 'open-mcp' ), $item ) ), 400 );
				}
				$list[] = $item;
			}
			$clean['oauth_static_redirect_uris'] = implode( "\n", array_unique( $list ) );
		}

		if ( isset( $body['log_retention_days'] ) ) {
			$clean['log_retention_days'] = min( 365, max( 1, absint( $body['log_retention_days'] ) ) );
		}

		if ( isset( $body['enabled_modules'] ) && is_array( $body['enabled_modules'] ) ) {
			$mods = array();
			foreach ( $body['enabled_modules'] as $k => $v ) {
				$mods[ sanitize_key( $k ) ] = (bool) $v;
			}
			$clean['enabled_modules'] = $mods;
		}

		$this->core->update_settings( $clean );
		return new WP_REST_Response( array( 'settings' => $this->core->get_public_settings() ), 200 );
	}

	/**
	 * Rotate master Bearer token.
	 *
	 * @return WP_REST_Response
	 */
	public function rotate_token() {
		$token = $this->core->rotate_token();
		return new WP_REST_Response(
			array(
				'bearer_token' => $token,
				'settings'     => $this->core->get_public_settings(),
			),
			200
		);
	}

	public function rotate_oauth_secret() {
		$creds = $this->core->oauth ? $this->core->oauth->rotate_static_secret() : array();
		return new WP_REST_Response( array( 'oauth' => $creds ), 200 );
	}

	public function get_connections() {
		return new WP_REST_Response( array( 'connections' => $this->core->get_active_connections() ), 200 );
	}

	public function rename_connection( WP_REST_Request $request ) {
		$body = $request->get_json_params();
		$key  = isset( $body['key'] ) ? (string) $body['key'] : '';
		$name = isset( $body['name'] ) ? (string) $body['name'] : '';
		$res  = $this->core->rename_connection( $key, $name );
		if ( is_wp_error( $res ) ) {
			return new WP_REST_Response(
				array(
					'ok'    => false,
					'error' => $res->get_error_message(),
				),
				400
			);
		}
		return new WP_REST_Response( $res, 200 );
	}

	public function revoke_connection( WP_REST_Request $request ) {
		$body = $request->get_json_params();
		$key  = isset( $body['key'] ) ? sanitize_key( (string) $body['key'] ) : '';
		if ( '' === $key ) {
			return new WP_REST_Response(
				array(
					'ok'    => false,
					'error' => 'Missing connection key.',
				),
				400
			);
		}
		$res = $this->core->revoke_connection( $key );
		return new WP_REST_Response(
			array(
				'ok'          => true,
				'connections' => $res['connections'],
				'clients'     => $this->core->get_clients_for_ui(),
			),
			200
		);
	}

	public function get_clients() {
		return new WP_REST_Response( array( 'clients' => $this->core->get_clients_for_ui() ), 200 );
	}

	public function save_client( WP_REST_Request $request ) {
		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			return new WP_REST_Response(
				array(
					'ok'    => false,
					'error' => 'Invalid payload',
				),
				400
			);
		}
		$client = $this->core->save_client( $body );
		if ( is_wp_error( $client ) ) {
			return new WP_REST_Response(
				array(
					'ok'    => false,
					'error' => $client->get_error_message(),
				),
				400
			);
		}
		return new WP_REST_Response(
			array(
				'ok'      => true,
				'client'  => $client,
				'clients' => $this->core->get_clients_for_ui(),
			),
			200
		);
	}

	public function rotate_client_token( WP_REST_Request $request ) {
		$client = $this->core->rotate_client_token( (string) $request['id'] );
		if ( is_wp_error( $client ) ) {
			return new WP_REST_Response(
				array(
					'ok'    => false,
					'error' => $client->get_error_message(),
				),
				404
			);
		}
		return new WP_REST_Response(
			array(
				'ok'      => true,
				'client'  => $client,
				'clients' => $this->core->get_clients_for_ui(),
			),
			200
		);
	}

	/**
	 * Usage and limits for every connection.
	 *
	 * @return WP_REST_Response
	 */
	public function get_usage() {
		return new WP_REST_Response( array( 'usage' => $this->core->get_usage_rows() ), 200 );
	}

	/**
	 * Set one connection's usage limit.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function set_usage_limit( WP_REST_Request $request ) {
		$body = $request->get_json_params();
		$body = is_array( $body ) ? $body : array();
		$res  = $this->core->set_usage_limit(
			isset( $body['key'] ) ? (string) $body['key'] : '',
			isset( $body['limit_calls'] ) ? $body['limit_calls'] : 0,
			isset( $body['limit_period'] ) ? (string) $body['limit_period'] : 'day'
		);
		return $this->usage_response( $res );
	}

	/**
	 * Clear one connection's usage counters.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function reset_usage( WP_REST_Request $request ) {
		$body = $request->get_json_params();
		$res  = $this->core->reset_usage( is_array( $body ) && isset( $body['key'] ) ? (string) $body['key'] : '' );
		return $this->usage_response( $res );
	}

	/**
	 * Shared reply for the usage routes.
	 *
	 * @param true|WP_Error $res Result.
	 * @return WP_REST_Response
	 */
	private function usage_response( $res ) {
		if ( is_wp_error( $res ) ) {
			return new WP_REST_Response(
				array(
					'ok'    => false,
					'error' => $res->get_error_message(),
				),
				'not_found' === $res->get_error_code() ? 404 : 400
			);
		}
		return new WP_REST_Response(
			array(
				'ok'      => true,
				'usage'   => $this->core->get_usage_rows(),
				'clients' => $this->core->get_clients_for_ui(),
			),
			200
		);
	}

	public function reset_client_usage( WP_REST_Request $request ) {
		$res = $this->core->reset_client_usage( (string) $request['id'] );
		if ( is_wp_error( $res ) ) {
			return new WP_REST_Response(
				array(
					'ok'    => false,
					'error' => $res->get_error_message(),
				),
				404
			);
		}
		return new WP_REST_Response(
			array(
				'ok'      => true,
				'clients' => $this->core->get_clients_for_ui(),
			),
			200
		);
	}

	public function delete_client( WP_REST_Request $request ) {
		$this->core->delete_client( (string) $request['id'] );
		return new WP_REST_Response(
			array(
				'ok'      => true,
				'clients' => $this->core->get_clients_for_ui(),
			),
			200
		);
	}

	public function get_models() {
		return new WP_REST_Response( array( 'models' => array_values( $this->core->get_models( true ) ) ), 200 );
	}

	public function save_model( WP_REST_Request $request ) {
		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			return new WP_REST_Response(
				array(
					'ok'    => false,
					'error' => 'Invalid payload',
				),
				400
			);
		}
		$model = $this->core->save_model( $body );
		if ( is_wp_error( $model ) ) {
			return new WP_REST_Response(
				array(
					'ok'    => false,
					'error' => $model->get_error_message(),
				),
				400
			);
		}
		return new WP_REST_Response(
			array(
				'ok'     => true,
				'model'  => $model,
				'models' => array_values( $this->core->get_models( true ) ),
			),
			200
		);
	}

	public function test_model( WP_REST_Request $request ) {
		$res = $this->core->test_model( (string) $request['id'] );
		if ( is_wp_error( $res ) ) {
			return new WP_REST_Response(
				array(
					'ok'    => false,
					'error' => $res->get_error_message(),
				),
				200
			);
		}
		return new WP_REST_Response( $res, 200 );
	}

	public function delete_model( WP_REST_Request $request ) {
		$this->core->delete_model( (string) $request['id'] );
		return new WP_REST_Response(
			array(
				'ok'     => true,
				'models' => array_values( $this->core->get_models( true ) ),
			),
			200
		);
	}

	/**
	 * Execute a tool directly from the Playground UI.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function run_tool( WP_REST_Request $request ) {
		$body = $request->get_json_params();
		$name = isset( $body['name'] ) ? sanitize_key( (string) $body['name'] ) : '';
		$args = isset( $body['arguments'] ) && is_array( $body['arguments'] ) ? $body['arguments'] : array();

		$start  = microtime( true );
		$result = $this->core->execute_tool( $name, $args );
		$ms     = (int) round( ( microtime( true ) - $start ) * 1000 );

		if ( is_wp_error( $result ) ) {
			return new WP_REST_Response(
				array(
					'ok'          => false,
					'duration_ms' => $ms,
					'error'       => $result->get_error_message(),
				),
				200
			);
		}

		return new WP_REST_Response(
			array(
				'ok'          => true,
				'duration_ms' => $ms,
				'result'      => $result,
			),
			200
		);
	}

	/**
	 * Fetch Web Editor approval & undo queue.
	 *
	 * @return WP_REST_Response
	 */
	public function get_edits() {
		global $wpdb;
		$table = $wpdb->prefix . 'open_mcp_edits';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT 100', $table ), ARRAY_A );
		foreach ( $rows as &$row ) {
			$post               = get_post( (int) $row['post_id'] );
			$row['post_title']  = $post ? $post->post_title : '(Deleted Post #' . $row['post_id'] . ')';
			$row['before_data'] = json_decode( (string) $row['before_data'], true );
			$row['after_data']  = json_decode( (string) $row['after_data'], true );
		}
		return new WP_REST_Response( array( 'edits' => $rows ), 200 );
	}

	/**
	 * Approve, reject, or undo an edit queue item.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function handle_edit_action( WP_REST_Request $request ) {
		$id     = absint( $request['id'] );
		$action = sanitize_key( (string) $request['action'] );
		$body   = $request->get_json_params();
		$force  = is_array( $body ) && ! empty( $body['force'] );

		if ( 'approve' === $action ) {
			$res = $this->core->execute_tool(
				'editor_approve_edit',
				array(
					'edit_id' => $id,
					'force'   => $force,
				)
			);
		} elseif ( 'reject' === $action ) {
			$res = $this->core->execute_tool( 'editor_reject_edit', array( 'edit_id' => $id ) );
		} else {
			$res = $this->core->execute_tool(
				'editor_undo_last_edit',
				array(
					'edit_id' => $id,
					'force'   => $force,
				)
			);
		}

		if ( is_wp_error( $res ) ) {
			return new WP_REST_Response(
				array(
					'ok'       => false,
					'error'    => $res->get_error_message(),
					'conflict' => 'open_mcp_edit_conflict' === $res->get_error_code(),
				),
				'open_mcp_edit_conflict' === $res->get_error_code() ? 409 : 400
			);
		}
		return new WP_REST_Response(
			array(
				'ok'     => true,
				'result' => $res,
			),
			200
		);
	}

	/**
	 * List workspaces and snapshots.
	 *
	 * @return WP_REST_Response
	 */
	public function get_workspaces() {
		$workspaces = $this->core->execute_tool( 'workspace_list', array() );
		$snapshots  = $this->core->execute_tool( 'workspace_list_snapshots', array() );
		return new WP_REST_Response(
			array(
				'workspaces' => is_wp_error( $workspaces ) ? array() : $workspaces,
				'snapshots'  => is_wp_error( $snapshots ) ? array() : $snapshots,
			),
			200
		);
	}

	/**
	 * Create a workspace from admin UI.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function create_workspace( WP_REST_Request $request ) {
		$body = $request->get_json_params();
		$res  = $this->core->execute_tool(
			'workspace_create',
			array(
				'name'        => isset( $body['name'] ) ? (string) $body['name'] : '',
				'description' => isset( $body['description'] ) ? (string) $body['description'] : '',
			)
		);
		if ( is_wp_error( $res ) ) {
			return new WP_REST_Response(
				array(
					'ok'    => false,
					'error' => $res->get_error_message(),
				),
				400
			);
		}
		return new WP_REST_Response(
			array(
				'ok'        => true,
				'workspace' => $res,
			),
			200
		);
	}

	/**
	 * Create a workspace snapshot from admin UI.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function create_snapshot( WP_REST_Request $request ) {
		$body = $request->get_json_params();
		$res  = $this->core->execute_tool(
			'workspace_create_snapshot',
			array(
				'workspace_id' => absint( $request['id'] ),
				'label'        => isset( $body['label'] ) ? (string) $body['label'] : 'Manual Snapshot',
			)
		);
		if ( is_wp_error( $res ) ) {
			return new WP_REST_Response(
				array(
					'ok'    => false,
					'error' => $res->get_error_message(),
				),
				400
			);
		}
		return new WP_REST_Response(
			array(
				'ok'       => true,
				'snapshot' => $res,
			),
			200
		);
	}

	/**
	 * Restore a snapshot from admin UI.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function restore_snapshot( WP_REST_Request $request ) {
		$res = $this->core->execute_tool(
			'workspace_restore_snapshot',
			array( 'snapshot_id' => absint( $request['id'] ) )
		);
		if ( is_wp_error( $res ) ) {
			return new WP_REST_Response(
				array(
					'ok'    => false,
					'error' => $res->get_error_message(),
				),
				400
			);
		}
		return new WP_REST_Response(
			array(
				'ok'     => true,
				'result' => $res,
			),
			200
		);
	}

	/**
	 * Fetch recent audit logs.
	 *
	 * @return WP_REST_Response
	 */
	public function get_logs() {
		global $wpdb;
		$table = $wpdb->prefix . 'open_mcp_logs';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, tool_name, method, status, duration_ms, user_id, client, LEFT(request_args, 600) AS request_args, LEFT(response_summary, 300) AS response_summary, created_at FROM %i ORDER BY id DESC LIMIT 100', $table ), ARRAY_A );
		return new WP_REST_Response( array( 'logs' => $rows ), 200 );
	}

	/**
	 * Clear audit logs.
	 *
	 * @return WP_REST_Response
	 */
	public function clear_logs() {
		global $wpdb;
		$table = $wpdb->prefix . 'open_mcp_logs';
		$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return new WP_REST_Response( array( 'ok' => true ), 200 );
	}
}
