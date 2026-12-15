<?php
/**
 * Open MCP Core Engine
 *
 * Single core singleton managing settings, Labs modules, MCP tools,
 * MCP resources, MCP prompts, authentication, and audit logging.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Open_MCP_Core {

	/** @var Open_MCP_Core|null */
	private static $instance = null;

	/** @var array<string, array> */
	private $modules = array();

	/** @var array<string, array> */
	private $tools = array();

	/** @var array<string, array> */
	private $resources = array();

	/** @var array<string, array> */
	private $prompts = array();

	/** @var Open_MCP_OAuth|null */
	public $oauth = null;

	/** @var Open_MCP_Server|null */
	public $server = null;

	/** @var Open_MCP_Rest|null */
	public $rest = null;

	/** @var Open_MCP_Admin|null */
	public $admin = null;

	/** @var bool */
	private $booted = false;

	/** @var array|null */
	private $active_client = null;

	/** @var array|null */
	private $active_connection_meta = null;

	/**
	 * Singleton accessor.
	 *
	 * @return Open_MCP_Core
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function default_settings() {
		return array(
			'enabled'            => true,
			'bearer_token'       => '',
			'allow_app_password' => true,
			'allow_query_token'  => false,
			'read_only_mode'     => false,
			'require_approval'   => false,
			'audit_logging'      => true,
			'cors_origins'       => '*',
			'enabled_modules'    => array(
				'content'        => true,
				'editor'         => true,
				'elementor'      => true,
				'revslider'      => true,
				'media'          => true,
				'taxonomies'     => true,
				'users'          => true,
				'comments'       => true,
				'menus_widgets'  => true,
				'themes_plugins' => true,
				'settings_db'    => true,
				'site_seo'       => true,
				'workspace'      => true,
				'playground'     => true,
			),
		);
	}

	/**
	 * Activation: create custom tables and initialize settings/token.
	 */
	public static function activate() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();

		$logs_table = $wpdb->prefix . 'open_mcp_logs';
		$sql_logs   = "CREATE TABLE {$logs_table} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			tool_name VARCHAR(120) NOT NULL,
			method VARCHAR(60) NOT NULL DEFAULT 'tools/call',
			status VARCHAR(20) NOT NULL DEFAULT 'ok',
			duration_ms INT(11) NOT NULL DEFAULT 0,
			user_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			request_args LONGTEXT NULL,
			response_summary LONGTEXT NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			KEY tool_name (tool_name),
			KEY created_at (created_at)
		) {$charset};";

		$edits_table = $wpdb->prefix . 'open_mcp_edits';
		$sql_edits   = "CREATE TABLE {$edits_table} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			post_id BIGINT(20) UNSIGNED NOT NULL,
			action_type VARCHAR(40) NOT NULL DEFAULT 'update_post',
			status VARCHAR(20) NOT NULL DEFAULT 'pending',
			summary VARCHAR(255) NOT NULL DEFAULT '',
			before_data LONGTEXT NULL,
			after_data LONGTEXT NULL,
			proposed_by VARCHAR(80) NOT NULL DEFAULT 'mcp',
			reviewed_by BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			KEY post_id (post_id),
			KEY status (status)
		) {$charset};";

		$workspaces_table = $wpdb->prefix . 'open_mcp_workspaces';
		$sql_workspaces   = "CREATE TABLE {$workspaces_table} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			name VARCHAR(150) NOT NULL,
			slug VARCHAR(150) NOT NULL,
			description TEXT NULL,
			items LONGTEXT NULL,
			notes LONGTEXT NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			UNIQUE KEY slug (slug)
		) {$charset};";

		$snapshots_table = $wpdb->prefix . 'open_mcp_snapshots';
		$sql_snapshots   = "CREATE TABLE {$snapshots_table} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			workspace_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			label VARCHAR(180) NOT NULL,
			payload LONGTEXT NOT NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			KEY workspace_id (workspace_id)
		) {$charset};";

		dbDelta( $sql_logs );
		dbDelta( $sql_edits );
		dbDelta( $sql_workspaces );
		dbDelta( $sql_snapshots );

		$settings = get_option( 'open_mcp_settings', array() );
		$defaults = self::default_settings();
		$merged   = wp_parse_args( is_array( $settings ) ? $settings : array(), $defaults );
		if ( empty( $merged['bearer_token'] ) ) {
			$merged['bearer_token'] = 'omcp_' . wp_generate_password( 40, false, false );
		}
		update_option( 'open_mcp_settings', $merged );
		update_option( 'open_mcp_db_version', OPEN_MCP_VERSION );
		flush_rewrite_rules();
	}

	/**
	 * Boot core engine, modules, REST/MCP servers, and admin UI.
	 */
	public function boot() {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		// Ensure tables exist if upgraded without reactivation.
		if ( get_option( 'open_mcp_db_version' ) !== OPEN_MCP_VERSION ) {
			self::activate();
		}

		$this->register_default_resources_and_prompts();
		$this->load_labs_modules();

		$this->oauth  = new Open_MCP_OAuth( $this );
		$this->server = new Open_MCP_Server( $this );
		$this->rest   = new Open_MCP_Rest( $this );

		if ( is_admin() ) {
			$this->admin = new Open_MCP_Admin( $this );
		}

		do_action( 'open_mcp_booted', $this );
	}

	/**
	 * Get plugin settings merged with defaults.
	 *
	 * @return array
	 */
	public function get_settings() {
		$saved    = get_option( 'open_mcp_settings', array() );
		$defaults = self::default_settings();
		$settings = wp_parse_args( is_array( $saved ) ? $saved : array(), $defaults );

		if ( ! isset( $settings['enabled_modules'] ) || ! is_array( $settings['enabled_modules'] ) ) {
			$settings['enabled_modules'] = $defaults['enabled_modules'];
		} else {
			$settings['enabled_modules'] = wp_parse_args( $settings['enabled_modules'], $defaults['enabled_modules'] );
		}

		if ( is_array( $this->active_client ) && isset( $this->active_client['permission_mode'] ) && 'approval' === $this->active_client['permission_mode'] ) {
			$settings['require_approval'] = true;
		}

		return $settings;
	}

	/**
	 * Update plugin settings.
	 *
	 * @param array $new_settings Settings to merge.
	 * @return array
	 */
	public function update_settings( $new_settings ) {
		$current = $this->get_settings();
		$merged  = wp_parse_args( $new_settings, $current );
		if ( isset( $new_settings['enabled_modules'] ) && is_array( $new_settings['enabled_modules'] ) ) {
			$merged['enabled_modules'] = wp_parse_args( $new_settings['enabled_modules'], $current['enabled_modules'] );
		}
		update_option( 'open_mcp_settings', $merged );
		return $merged;
	}

	/**
	 * Rotate the Bearer token.
	 *
	 * @return string
	 */
	public function rotate_token() {
		$token = 'omcp_' . wp_generate_password( 40, false, false );
		$this->update_settings( array( 'bearer_token' => $token ) );
		return $token;
	}

	/**
	 * Register a Labs module.
	 *
	 * @param string $id          Module slug.
	 * @param array  $meta        Module metadata (name, description, category, instance).
	 */
	public function register_module( $id, $meta ) {
		$this->modules[ $id ] = wp_parse_args(
			$meta,
			array(
				'id'          => $id,
				'name'        => ucfirst( $id ),
				'description' => '',
				'category'    => 'Core',
				'instance'    => null,
			)
		);
	}

	/**
	 * Check whether a Labs module is enabled.
	 *
	 * @param string $id Module slug.
	 * @return bool
	 */
	public function is_module_enabled( $id ) {
		$settings = $this->get_settings();
		return ! empty( $settings['enabled_modules'][ $id ] );
	}

	/**
	 * Return all registered modules with tool counts and enabled flags.
	 *
	 * @return array
	 */
	public function get_modules() {
		$out = array();
		foreach ( $this->modules as $id => $mod ) {
			$count = 0;
			foreach ( $this->tools as $tool ) {
				if ( $tool['module'] === $id ) {
					$count++;
				}
			}
			$out[ $id ] = array(
				'id'          => $id,
				'name'        => $mod['name'],
				'description' => $mod['description'],
				'category'    => $mod['category'],
				'enabled'     => $this->is_module_enabled( $id ),
				'tool_count'  => $count,
			);
		}
		return $out;
	}

	/**
	 * Load all built-in Labs module classes.
	 */
	private function load_labs_modules() {
		$classes = array(
			'Open_MCP_Module_Content',
			'Open_MCP_Module_Editor',
			'Open_MCP_Module_Elementor',
			'Open_MCP_Module_RevSlider',
			'Open_MCP_Module_Media',
			'Open_MCP_Module_Taxonomies',
			'Open_MCP_Module_Users',
			'Open_MCP_Module_Comments',
			'Open_MCP_Module_Menus_Widgets',
			'Open_MCP_Module_Themes_Plugins',
			'Open_MCP_Module_Settings_DB',
			'Open_MCP_Module_Site_SEO',
			'Open_MCP_Module_Workspace',
			'Open_MCP_Module_Playground',
		);

		foreach ( $classes as $class_name ) {
			if ( class_exists( $class_name ) ) {
				$module = new $class_name( $this );
				if ( method_exists( $module, 'register' ) ) {
					$module->register();
				}
			}
		}
	}

	/**
	 * Register an MCP tool.
	 *
	 * @param array $definition Tool definition.
	 */
	public function register_tool( $definition ) {
		if ( empty( $definition['name'] ) || empty( $definition['callback'] ) ) {
			return;
		}
		$name = sanitize_key( str_replace( '-', '_', $definition['name'] ) );
		$this->tools[ $name ] = wp_parse_args(
			$definition,
			array(
				'name'        => $name,
				'module'      => 'core',
				'description' => '',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => new stdClass(),
				),
				'callback'    => null,
			)
		);
	}

	/**
	 * Get active MCP tools (filtered by enabled modules).
	 *
	 * @param bool $include_disabled Include tools from disabled modules.
	 * @return array
	 */
	public function get_tools( $include_disabled = false ) {
		$result = array();
		foreach ( $this->tools as $name => $tool ) {
			if ( ! $include_disabled && ! $this->is_module_enabled( $tool['module'] ) ) {
				continue;
			}
			$result[ $name ] = $tool;
		}
		return $result;
	}

	/**
	 * Execute a registered MCP tool with read-only checks and audit logging.
	 *
	 * @param string $name Tool name.
	 * @param array  $args Tool arguments.
	 * @return array|WP_Error
	 */
	public function execute_tool( $name, $args = array() ) {
		$start    = microtime( true );
		$settings = $this->get_settings();
		$tools    = $this->get_tools( false );

		if ( ! isset( $tools[ $name ] ) ) {
			return new WP_Error( 'open_mcp_tool_not_found', sprintf( 'Tool "%s" is not registered or its module is disabled.', $name ) );
		}

		$tool = $tools[ $name ];

		$client_ro = ( is_array( $this->active_client ) && isset( $this->active_client['permission_mode'] ) && 'read_only' === $this->active_client['permission_mode'] );
		if ( ( ! empty( $settings['read_only_mode'] ) || $client_ro ) && empty( $tool['read_only'] ) ) {
			$reason = $client_ro ? 'per-client Read-Only mode is enabled for this MCP client' : 'Read-Only Mode is enabled in Open MCP settings';
			$err    = new WP_Error( 'open_mcp_read_only', sprintf( 'Tool "%s" is blocked because %s.', $name, $reason ) );
			$this->log_call( $name, 'tools/call', 'blocked', 0, $args, $err->get_error_message() );
			return $err;
		}

		if ( ! is_callable( $tool['callback'] ) ) {
			return new WP_Error( 'open_mcp_invalid_callback', sprintf( 'Tool "%s" callback is not callable.', $name ) );
		}

		try {
			$result   = call_user_func( $tool['callback'], is_array( $args ) ? $args : array() );
			$duration = (int) round( ( microtime( true ) - $start ) * 1000 );

			if ( is_wp_error( $result ) ) {
				$this->log_call( $name, 'tools/call', 'error', $duration, $args, $result->get_error_message() );
				return $result;
			}

			$summary = is_string( $result ) ? $result : wp_json_encode( $result );
			if ( strlen( (string) $summary ) > 1000 ) {
				$summary = substr( (string) $summary, 0, 1000 ) . '...';
			}
			$this->log_call( $name, 'tools/call', 'ok', $duration, $args, $summary );
			return $result;
		} catch ( Throwable $e ) {
			$duration = (int) round( ( microtime( true ) - $start ) * 1000 );
			$this->log_call( $name, 'tools/call', 'exception', $duration, $args, $e->getMessage() );
			return new WP_Error( 'open_mcp_tool_exception', $e->getMessage() );
		}
	}

	/**
	 * Register an MCP Resource.
	 *
	 * @param array $resource Resource definition.
	 */
	public function register_resource( $resource ) {
		if ( empty( $resource['uri'] ) || empty( $resource['callback'] ) ) {
			return;
		}
		$this->resources[ $resource['uri'] ] = wp_parse_args(
			$resource,
			array(
				'uri'         => '',
				'name'        => '',
				'description' => '',
				'mimeType'    => 'application/json',
				'callback'    => null,
			)
		);
	}

	/**
	 * List all MCP Resources.
	 *
	 * @return array
	 */
	public function get_resources() {
		return $this->resources;
	}

	/**
	 * Read an MCP Resource by URI.
	 *
	 * @param string $uri Resource URI.
	 * @return array|WP_Error
	 */
	public function read_resource( $uri ) {
		if ( ! isset( $this->resources[ $uri ] ) ) {
			return new WP_Error( 'open_mcp_resource_not_found', sprintf( 'Resource "%s" not found.', $uri ) );
		}
		$res  = $this->resources[ $uri ];
		$data = call_user_func( $res['callback'] );
		return array(
			'uri'      => $res['uri'],
			'mimeType' => $res['mimeType'],
			'text'     => is_string( $data ) ? $data : wp_json_encode( $data, JSON_PRETTY_PRINT ),
		);
	}

	/**
	 * Register an MCP Prompt.
	 *
	 * @param array $prompt Prompt definition.
	 */
	public function register_prompt( $prompt ) {
		if ( empty( $prompt['name'] ) || empty( $prompt['callback'] ) ) {
			return;
		}
		$this->prompts[ $prompt['name'] ] = wp_parse_args(
			$prompt,
			array(
				'name'        => '',
				'description' => '',
				'arguments'   => array(),
				'callback'    => null,
			)
		);
	}

	/**
	 * List all MCP Prompts.
	 *
	 * @return array
	 */
	public function get_prompts() {
		return $this->prompts;
	}

	/**
	 * Render an MCP Prompt.
	 *
	 * @param string $name Prompt name.
	 * @param array  $args Arguments.
	 * @return array|WP_Error
	 */
	public function get_prompt( $name, $args = array() ) {
		if ( ! isset( $this->prompts[ $name ] ) ) {
			return new WP_Error( 'open_mcp_prompt_not_found', sprintf( 'Prompt "%s" not found.', $name ) );
		}
		return call_user_func( $this->prompts[ $name ]['callback'], is_array( $args ) ? $args : array() );
	}

	/**
	 * Built-in MCP Resources and Prompts.
	 */
	private function register_default_resources_and_prompts() {
		$this->register_resource(
			array(
				'uri'         => 'wordpress://site/info',
				'name'        => 'Site Overview',
				'description' => 'Core WordPress site metadata, active theme, and version details.',
				'mimeType'    => 'application/json',
				'callback'    => function () {
					return array(
						'name'        => get_bloginfo( 'name' ),
						'description' => get_bloginfo( 'description' ),
						'url'         => home_url(),
						'admin_url'   => admin_url(),
						'wp_version'  => get_bloginfo( 'version' ),
						'php_version' => PHP_VERSION,
						'theme'       => wp_get_theme()->get( 'Name' ),
						'timezone'    => wp_timezone_string(),
					);
				},
			)
		);

		$this->register_resource(
			array(
				'uri'         => 'wordpress://posts/recent',
				'name'        => 'Recent Posts & Pages',
				'description' => 'The 20 most recently modified posts and pages.',
				'mimeType'    => 'application/json',
				'callback'    => function () {
					$posts = get_posts(
						array(
							'post_type'      => array( 'post', 'page' ),
							'post_status'    => array( 'publish', 'draft', 'pending' ),
							'posts_per_page' => 20,
							'orderby'        => 'modified',
							'order'          => 'DESC',
						)
					);
					return array_map(
						function ( $p ) {
							return array(
								'id'       => $p->ID,
								'title'    => $p->post_title,
								'type'     => $p->post_type,
								'status'   => $p->post_status,
								'modified' => $p->post_modified,
								'url'      => get_permalink( $p->ID ),
							);
						},
						$posts
					);
				},
			)
		);

		$this->register_resource(
			array(
				'uri'         => 'wordpress://editor/pending',
				'name'        => 'Pending Editor Approvals',
				'description' => 'All MCP-proposed edits awaiting approval in the Web Editor queue.',
				'mimeType'    => 'application/json',
				'callback'    => function () {
					global $wpdb;
					$table = $wpdb->prefix . 'open_mcp_edits';
					return $wpdb->get_results( "SELECT id, post_id, action_type, status, summary, created_at FROM {$table} WHERE status = 'pending' ORDER BY id DESC LIMIT 50", ARRAY_A );
				},
			)
		);

		$this->register_prompt(
			array(
				'name'        => 'safe_page_redesign',
				'description' => 'Safely snapshot a page into a workspace, inspect its Gutenberg blocks, and propose edits for approval.',
				'arguments'   => array(
					array(
						'name'        => 'post_id',
						'description' => 'WordPress post or page ID to redesign.',
						'required'    => true,
					),
					array(
						'name'        => 'goal',
						'description' => 'Redesign objective or layout goal.',
						'required'    => true,
					),
				),
				'callback'    => function ( $args ) {
					$post_id = isset( $args['post_id'] ) ? absint( $args['post_id'] ) : 0;
					$goal    = isset( $args['goal'] ) ? sanitize_text_field( $args['goal'] ) : 'Improve structure and clarity';
					return array(
						'description' => 'Safe page redesign workflow using Workspace snapshots and Editor approval queue.',
						'messages'    => array(
							array(
								'role'    => 'user',
								'content' => array(
									'type' => 'text',
									'text' => sprintf(
										'Please redesign post ID %d with the goal: "%s". First create a Workspace snapshot using workspace_create_snapshot, then inspect the block structure with editor_get_block_tree, and submit your proposed revision via editor_propose_edit so I can review and approve it in wp-admin.',
										$post_id,
										$goal
									),
								),
							),
						),
					);
				},
			)
		);

		$this->register_prompt(
			array(
				'name'        => 'seo_site_audit',
				'description' => 'Audit posts and pages for missing SEO titles, meta descriptions, and broken or missing alt text.',
				'arguments'   => array(),
				'callback'    => function () {
					return array(
						'description' => 'Run an SEO & media accessibility audit across published content.',
						'messages'    => array(
							array(
								'role'    => 'user',
								'content' => array(
									'type' => 'text',
									'text' => 'Run seo_audit_missing_meta and seo_audit_broken_images, summarize the highest-impact gaps, and propose concrete fixes for my approval.',
								),
							),
						),
					);
				},
			)
		);
	}

	/**
	 * Record an audit log entry.
	 *
	 * @param string $tool_name Tool or method name.
	 * @param string $method    MCP method.
	 * @param string $status    ok|error|blocked|exception.
	 * @param int    $duration  Milliseconds.
	 * @param mixed  $args      Arguments.
	 * @param string $summary   Response summary.
	 */
	public function log_call( $tool_name, $method, $status, $duration, $args, $summary ) {
		$settings = $this->get_settings();
		if ( empty( $settings['audit_logging'] ) ) {
			return;
		}
		global $wpdb;
		$table = $wpdb->prefix . 'open_mcp_logs';
		$wpdb->insert(
			$table,
			array(
				'tool_name'        => sanitize_text_field( (string) $tool_name ),
				'method'           => sanitize_text_field( (string) $method ),
				'status'           => sanitize_text_field( (string) $status ),
				'duration_ms'      => absint( $duration ),
				'user_id'          => get_current_user_id(),
				'request_args'     => wp_json_encode( $args ),
				'response_summary' => (string) $summary,
				'created_at'       => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%s', '%d', '%d', '%s', '%s', '%s' )
		);
	}

	/**
	 * Helper: authenticate an incoming MCP request.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return true|WP_Error
	 */
	public function authenticate_request( $request ) {
		$settings = $this->get_settings();

		if ( empty( $settings['enabled'] ) ) {
			return new WP_Error( 'open_mcp_disabled', 'Open MCP server is currently disabled.', array( 'status' => 503 ) );
		}

		// 1. Logged-in administrator (used by wp-admin Playground / Application Passwords).
		if ( is_user_logged_in() && current_user_can( 'manage_options' ) ) {
			return true;
		}

		// 2. Bearer token or X-Open-MCP-Token header.
		$expected = isset( $settings['bearer_token'] ) ? (string) $settings['bearer_token'] : '';
		$provided = '';

		$auth_header = $request->get_header( 'authorization' );
		if ( is_string( $auth_header ) && stripos( $auth_header, 'Bearer ' ) === 0 ) {
			$provided = trim( substr( $auth_header, 7 ) );
		}

		if ( '' === $provided ) {
			$custom_header = $request->get_header( 'x-open-mcp-token' );
			if ( is_string( $custom_header ) ) {
				$provided = trim( $custom_header );
			}
		}

		if ( '' === $provided && ! empty( $settings['allow_query_token'] ) ) {
			$q_token = $request->get_param( 'token' );
			if ( is_string( $q_token ) ) {
				$provided = trim( $q_token );
			}
		}

		if ( '' !== $expected && '' !== $provided && hash_equals( $expected, $provided ) ) {
			$ua = is_string( $request->get_header( 'user-agent' ) ) ? sanitize_text_field( $request->get_header( 'user-agent' ) ) : 'MCP Client';
			$this->active_connection_meta = array(
				'key'         => 'master_' . substr( md5( $ua ), 0, 10 ),
				'name'        => $this->guess_client_name_from_ua( $ua, 'Master Token Client' ),
				'auth_method' => 'Master Token',
				'ref_id'      => 'master',
				'user_agent'  => $ua,
			);
			$this->record_connection( $this->active_connection_meta );
			// Elevate context to first administrator so WP capability checks inside tools work cleanly.
			$admins = get_users(
				array(
					'role'   => 'administrator',
					'number' => 1,
					'fields' => 'ID',
				)
			);
			if ( ! empty( $admins[0] ) ) {
				wp_set_current_user( (int) $admins[0] );
			}
			return true;
		}

		// 3. Per-client Bearer tokens from Models & Clients tab.
		if ( '' !== $provided ) {
			$clients = $this->get_clients();
			foreach ( $clients as $cid => $client ) {
				if ( empty( $client['enabled'] ) || empty( $client['token'] ) ) {
					continue;
				}
				if ( hash_equals( (string) $client['token'], $provided ) ) {
					$this->active_client          = $client;
					$ua                           = is_string( $request->get_header( 'user-agent' ) ) ? sanitize_text_field( $request->get_header( 'user-agent' ) ) : '';
					$this->active_connection_meta = array(
						'key'         => 'client_' . $cid,
						'name'        => $client['name'],
						'auth_method' => 'Client Token',
						'ref_id'      => $cid,
						'user_agent'  => $ua,
					);
					$this->record_connection( $this->active_connection_meta );
					$clients[ $cid ]['last_seen'] = current_time( 'mysql' );
					$clients[ $cid ]['call_count']= isset( $client['call_count'] ) ? ( (int) $client['call_count'] + 1 ) : 1;
					update_option( 'open_mcp_clients', $clients );

					$admins = get_users(
						array(
							'role'   => 'administrator',
							'number' => 1,
							'fields' => 'ID',
						)
					);
					if ( ! empty( $admins[0] ) ) {
						wp_set_current_user( (int) $admins[0] );
					}
					return true;
				}
			}
		}

		// 4. OAuth 2.1 access token (Gemini Custom Connected Apps / OAuth MCP clients).
		if ( '' !== $provided && $this->oauth ) {
			$oauth_uid = $this->oauth->validate_access_token( $provided );
			if ( false !== $oauth_uid ) {
				$oauth_info = method_exists( $this->oauth, 'get_token_info' ) ? $this->oauth->get_token_info( $provided ) : array();
				$ocid       = ! empty( $oauth_info['client_id'] ) ? (string) $oauth_info['client_id'] : 'oauth_client';
				$ua         = is_string( $request->get_header( 'user-agent' ) ) ? sanitize_text_field( $request->get_header( 'user-agent' ) ) : '';
				$this->active_connection_meta = array(
					'key'         => 'oauth_' . sanitize_key( $ocid ),
					'name'        => ! empty( $oauth_info['client_name'] ) ? $oauth_info['client_name'] : $this->guess_client_name_from_ua( $ua, 'OAuth 2.1 Client' ),
					'auth_method' => 'OAuth 2.1',
					'ref_id'      => $ocid,
					'user_agent'  => $ua,
				);
				$this->record_connection( $this->active_connection_meta );
				wp_set_current_user( (int) $oauth_uid );
				return true;
			}
		}

		header( 'WWW-Authenticate: Bearer resource_metadata="' . untrailingslashit( home_url() ) . '/.well-known/oauth-protected-resource"' );
		return new WP_Error(
			'open_mcp_unauthorized',
			'Unauthorized. Provide a valid Authorization: Bearer <token> header or WordPress Application Password.',
			array( 'status' => 401 )
		);
	}

	/**
	 * Get all configured MCP clients.
	 *
	 * @return array
	 */
	public function get_clients() {
		$clients = get_option( 'open_mcp_clients', array() );
		return is_array( $clients ) ? $clients : array();
	}

	/**
	 * Create or update an MCP client.
	 *
	 * @param array $data Client fields.
	 * @return array|WP_Error
	 */
	public function save_client( $data ) {
		$name = isset( $data['name'] ) ? sanitize_text_field( (string) $data['name'] ) : '';
		if ( '' === $name ) {
			return new WP_Error( 'invalid_client', 'Client name is required.' );
		}
		$clients  = $this->get_clients();
		$id       = ! empty( $data['id'] ) ? sanitize_key( (string) $data['id'] ) : 'cli_' . strtolower( wp_generate_password( 10, false, false ) );
		$existing = isset( $clients[ $id ] ) ? $clients[ $id ] : array();
		$mode     = isset( $data['permission_mode'] ) ? sanitize_key( (string) $data['permission_mode'] ) : 'full';
		if ( ! in_array( $mode, array( 'full', 'approval', 'read_only' ), true ) ) {
			$mode = 'full';
		}

		$client = array(
			'id'              => $id,
			'name'            => $name,
			'slug'            => sanitize_title( $name ),
			'type'            => ! empty( $data['type'] ) ? sanitize_key( (string) $data['type'] ) : 'custom',
			'permission_mode' => $mode,
			'enabled'         => isset( $data['enabled'] ) ? (bool) $data['enabled'] : true,
			'token'           => ! empty( $existing['token'] ) ? $existing['token'] : 'omcp_cli_' . wp_generate_password( 36, false, false ),
			'call_count'      => isset( $existing['call_count'] ) ? (int) $existing['call_count'] : 0,
			'last_seen'       => isset( $existing['last_seen'] ) ? (string) $existing['last_seen'] : '',
			'created_at'      => isset( $existing['created_at'] ) ? (string) $existing['created_at'] : current_time( 'mysql' ),
		);

		$clients[ $id ] = $client;
		update_option( 'open_mcp_clients', $clients );
		return $client;
	}

	/**
	 * Rotate an individual MCP client token.
	 *
	 * @param string $id Client ID.
	 * @return array|WP_Error
	 */
	public function rotate_client_token( $id ) {
		$id      = sanitize_key( $id );
		$clients = $this->get_clients();
		if ( ! isset( $clients[ $id ] ) ) {
			return new WP_Error( 'not_found', 'Client not found.' );
		}
		$clients[ $id ]['token'] = 'omcp_cli_' . wp_generate_password( 36, false, false );
		update_option( 'open_mcp_clients', $clients );
		return $clients[ $id ];
	}

	/**
	 * Delete an MCP client.
	 *
	 * @param string $id Client ID.
	 */
	public function delete_client( $id ) {
		$id      = sanitize_key( $id );
		$clients = $this->get_clients();
		if ( isset( $clients[ $id ] ) ) {
			unset( $clients[ $id ] );
			update_option( 'open_mcp_clients', $clients );
		}
	}

	/**
	 * Get all configured AI models/providers.
	 *
	 * @param bool $mask_keys Mask API keys for UI display.
	 * @return array
	 */
	public function get_models( $mask_keys = false ) {
		$models = get_option( 'open_mcp_models', array() );
		if ( ! is_array( $models ) ) {
			return array();
		}
		if ( ! $mask_keys ) {
			return $models;
		}
		$out = array();
		foreach ( $models as $id => $m ) {
			$key                 = isset( $m['api_key'] ) ? (string) $m['api_key'] : '';
			$m['api_key_masked'] = ( strlen( $key ) > 8 ) ? ( substr( $key, 0, 4 ) . '••••' . substr( $key, -4 ) ) : ( '' !== $key ? '••••' : '' );
			unset( $m['api_key'] );
			$out[ $id ] = $m;
		}
		return $out;
	}

	/**
	 * Create or update an AI model/provider config.
	 *
	 * @param array $data Model fields.
	 * @return array|WP_Error
	 */
	public function save_model( $data ) {
		$label = isset( $data['label'] ) ? sanitize_text_field( (string) $data['label'] ) : '';
		if ( '' === $label ) {
			return new WP_Error( 'invalid_model', 'Model display name is required.' );
		}
		$models   = $this->get_models( false );
		$id       = ! empty( $data['id'] ) ? sanitize_key( (string) $data['id'] ) : 'mod_' . strtolower( wp_generate_password( 10, false, false ) );
		$existing = isset( $models[ $id ] ) ? $models[ $id ] : array();
		$is_def   = ! empty( $data['is_default'] );

		if ( $is_def ) {
			foreach ( $models as $k => $m ) {
				$models[ $k ]['is_default'] = false;
			}
		}

		$api_key = isset( $data['api_key'] ) && '' !== trim( (string) $data['api_key'] )
			? sanitize_text_field( (string) $data['api_key'] )
			: ( isset( $existing['api_key'] ) ? (string) $existing['api_key'] : '' );

		$models[ $id ] = array(
			'id'         => $id,
			'label'      => $label,
			'provider'   => ! empty( $data['provider'] ) ? sanitize_key( (string) $data['provider'] ) : 'custom',
			'model_id'   => isset( $data['model_id'] ) ? sanitize_text_field( (string) $data['model_id'] ) : '',
			'endpoint'   => isset( $data['endpoint'] ) ? esc_url_raw( (string) $data['endpoint'] ) : '',
			'api_key'    => $api_key,
			'is_default' => $is_def || empty( $models ),
			'created_at' => isset( $existing['created_at'] ) ? (string) $existing['created_at'] : current_time( 'mysql' ),
		);

		update_option( 'open_mcp_models', $models );
		$masked = $this->get_models( true );
		return $masked[ $id ];
	}

	/**
	 * Delete an AI model config.
	 *
	 * @param string $id Model ID.
	 */
	public function delete_model( $id ) {
		$id     = sanitize_key( $id );
		$models = $this->get_models( false );
		if ( isset( $models[ $id ] ) ) {
			unset( $models[ $id ] );
			update_option( 'open_mcp_models', $models );
		}
	}

	/**
	 * Test connectivity to a configured AI model endpoint.
	 *
	 * @param string $id Model ID.
	 * @return array|WP_Error
	 */
	public function test_model( $id ) {
		$id     = sanitize_key( $id );
		$models = $this->get_models( false );
		if ( ! isset( $models[ $id ] ) ) {
			return new WP_Error( 'not_found', 'Model not found.' );
		}
		$m = $models[ $id ];
		if ( empty( $m['endpoint'] ) ) {
			return new WP_Error( 'missing_endpoint', 'Model endpoint URL is empty.' );
		}

		$start   = microtime( true );
		$headers = array( 'Content-Type' => 'application/json' );
		if ( 'anthropic' === $m['provider'] ) {
			if ( ! empty( $m['api_key'] ) ) {
				$headers['x-api-key'] = $m['api_key'];
			}
			$headers['anthropic-version'] = '2023-06-01';
			$payload                      = array(
				'model'      => $m['model_id'],
				'max_tokens' => 8,
				'messages'   => array( array( 'role' => 'user', 'content' => 'ping' ) ),
			);
		} else {
			if ( ! empty( $m['api_key'] ) ) {
				$headers['Authorization'] = 'Bearer ' . $m['api_key'];
			}
			$payload = array(
				'model'      => $m['model_id'],
				'max_tokens' => 8,
				'messages'   => array( array( 'role' => 'user', 'content' => 'ping' ) ),
			);
		}

		$res = wp_remote_post(
			$m['endpoint'],
			array(
				'timeout' => 12,
				'headers' => $headers,
				'body'    => wp_json_encode( $payload ),
			)
		);
		$ms = (int) round( ( microtime( true ) - $start ) * 1000 );

		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		if ( $code >= 200 && $code < 300 ) {
			return array( 'ok' => true, 'http_code' => $code, 'duration_ms' => $ms );
		}
		$body = substr( (string) wp_remote_retrieve_body( $res ), 0, 220 );
		return array( 'ok' => false, 'http_code' => $code, 'duration_ms' => $ms, 'error' => 'HTTP ' . $code . ': ' . $body );
	}

	/**
	 * Infer a friendly client name from HTTP User-Agent when MCP clientInfo hasn't been sent yet.
	 *
	 * @param string $ua       User-Agent string.
	 * @param string $fallback Default label.
	 * @return string
	 */
	private function guess_client_name_from_ua( $ua, $fallback = 'MCP Client' ) {
		$low = strtolower( (string) $ua );
		if ( strpos( $low, 'gemini' ) !== false || strpos( $low, 'google' ) !== false ) {
			return 'Google Gemini';
		}
		if ( strpos( $low, 'lmstudio' ) !== false || strpos( $low, 'lm studio' ) !== false || strpos( $low, 'electron' ) !== false ) {
			return 'LM Studio';
		}
		if ( strpos( $low, 'claude' ) !== false || strpos( $low, 'anthropic' ) !== false ) {
			return 'Claude';
		}
		if ( strpos( $low, 'cursor' ) !== false ) {
			return 'Cursor';
		}
		if ( strpos( $low, 'openai' ) !== false || strpos( $low, 'chatgpt' ) !== false ) {
			return 'ChatGPT / OpenAI';
		}
		return $fallback;
	}

	/**
	 * Record or update an active MCP client connection.
	 *
	 * @param array  $meta        Connection metadata.
	 * @param string $client_name Optional explicit MCP clientInfo name.
	 */
	public function record_connection( $meta, $client_name = '' ) {
		if ( empty( $meta['key'] ) ) {
			return;
		}
		$conns = get_option( 'open_mcp_connections', array() );
		$conns = is_array( $conns ) ? $conns : array();
		$key   = sanitize_key( (string) $meta['key'] );
		$prev  = isset( $conns[ $key ] ) && is_array( $conns[ $key ] ) ? $conns[ $key ] : array();
		$now   = current_time( 'mysql' );
		$ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		$resolved_name = '' !== $client_name
			? sanitize_text_field( $client_name )
			: ( ! empty( $prev['explicit_name'] ) ? $prev['name'] : sanitize_text_field( (string) ( $meta['name'] ?? 'MCP Client' ) ) );

		$conns[ $key ] = array(
			'key'           => $key,
			'name'          => $resolved_name,
			'explicit_name' => ( '' !== $client_name ) || ! empty( $prev['explicit_name'] ),
			'auth_method'   => sanitize_text_field( (string) ( $meta['auth_method'] ?? 'Bearer' ) ),
			'ref_id'        => sanitize_text_field( (string) ( $meta['ref_id'] ?? '' ) ),
			'user_agent'    => sanitize_text_field( (string) ( $meta['user_agent'] ?? '' ) ),
			'ip'            => $ip,
			'call_count'    => isset( $prev['call_count'] ) ? ( (int) $prev['call_count'] + 1 ) : 1,
			'first_seen'    => isset( $prev['first_seen'] ) ? $prev['first_seen'] : $now,
			'last_seen'     => $now,
		);

		update_option( 'open_mcp_connections', $conns );
	}

	/**
	 * Update the active connection's display name when MCP initialize provides clientInfo.
	 *
	 * @param string $client_name    Client name from initialize.params.clientInfo.name.
	 * @param string $client_version Optional version string.
	 */
	public function note_initialized_client( $client_name, $client_version = '' ) {
		if ( ! is_array( $this->active_connection_meta ) || '' === trim( (string) $client_name ) ) {
			return;
		}
		$label = trim( (string) $client_name ) . ( '' !== trim( (string) $client_version ) ? ' v' . trim( (string) $client_version ) : '' );
		$this->record_connection( $this->active_connection_meta, $label );
	}

	/**
	 * Get all active connections (merging live seen connections + active OAuth 2.1 grants).
	 *
	 * @return array
	 */
	public function get_active_connections() {
		$conns = get_option( 'open_mcp_connections', array() );
		$conns = is_array( $conns ) ? $conns : array();

		// Also surface any active OAuth 2.1 grants even if they haven't called a tool since upgrading.
		$oauth_tokens  = get_option( 'open_mcp_oauth_tokens', array() );
		$oauth_clients = get_option( 'open_mcp_oauth_clients', array() );
		if ( is_array( $oauth_tokens ) ) {
			$seen_oauth_clients = array();
			foreach ( $oauth_tokens as $rec ) {
				if ( empty( $rec['client_id'] ) ) {
					continue;
				}
				if ( ! empty( $rec['expires_at'] ) && time() > (int) $rec['expires_at'] ) {
					continue;
				}
				$cid = (string) $rec['client_id'];
				if ( isset( $seen_oauth_clients[ $cid ] ) ) {
					continue;
				}
				$seen_oauth_clients[ $cid ] = true;
				$key                        = 'oauth_' . sanitize_key( $cid );
				if ( ! isset( $conns[ $key ] ) ) {
					$cname = ( is_array( $oauth_clients ) && ! empty( $oauth_clients[ $cid ]['client_name'] ) )
						? $oauth_clients[ $cid ]['client_name']
						: 'OAuth 2.1 App (' . substr( $cid, 0, 14 ) . ')';
					$conns[ $key ] = array(
						'key'         => $key,
						'name'        => $cname,
						'auth_method' => 'OAuth 2.1',
						'ref_id'      => $cid,
						'user_agent'  => '',
						'ip'          => '',
						'call_count'  => 0,
						'first_seen'  => current_time( 'mysql' ),
						'last_seen'   => 'Authorized',
					);
				}
			}
		}

		// Sort by last_seen descending.
		uasort(
			$conns,
			function ( $a, $b ) {
				return strcmp( (string) ( $b['last_seen'] ?? '' ), (string) ( $a['last_seen'] ?? '' ) );
			}
		);

		return array_values( $conns );
	}

	/**
	 * Revoke an active connection (removes OAuth tokens, disables client token, or clears session record).
	 *
	 * @param string $key Connection key.
	 * @return array
	 */
	public function revoke_connection( $key ) {
		$key   = sanitize_key( (string) $key );
		$conns = get_option( 'open_mcp_connections', array() );
		$conns = is_array( $conns ) ? $conns : array();
		$item  = isset( $conns[ $key ] ) ? $conns[ $key ] : null;

		// If OAuth 2.1, revoke all tokens belonging to that client_id.
		if ( strpos( $key, 'oauth_' ) === 0 ) {
			$ref_id = $item && ! empty( $item['ref_id'] ) ? (string) $item['ref_id'] : substr( $key, 6 );
			$tokens = get_option( 'open_mcp_oauth_tokens', array() );
			if ( is_array( $tokens ) ) {
				foreach ( $tokens as $h => $rec ) {
					if ( ! empty( $rec['client_id'] ) && ( (string) $rec['client_id'] === $ref_id || sanitize_key( (string) $rec['client_id'] ) === $ref_id ) ) {
						unset( $tokens[ $h ] );
					}
				}
				update_option( 'open_mcp_oauth_tokens', $tokens );
			}
		} elseif ( strpos( $key, 'client_' ) === 0 ) {
			$cid     = $item && ! empty( $item['ref_id'] ) ? (string) $item['ref_id'] : substr( $key, 7 );
			$clients = $this->get_clients();
			if ( isset( $clients[ $cid ] ) ) {
				$clients[ $cid ]['enabled'] = false;
				update_option( 'open_mcp_clients', $clients );
			}
		}

		if ( isset( $conns[ $key ] ) ) {
			unset( $conns[ $key ] );
			update_option( 'open_mcp_connections', $conns );
		}

		return array(
			'revoked'     => true,
			'key'         => $key,
			'connections' => $this->get_active_connections(),
		);
	}

	/**
	 * Rename an active connection display label (persisted across future calls).
	 *
	 * @param string $key      Connection key.
	 * @param string $new_name New friendly name.
	 * @return array|WP_Error
	 */
	public function rename_connection( $key, $new_name ) {
		$key      = sanitize_key( (string) $key );
		$new_name = sanitize_text_field( trim( (string) $new_name ) );
		if ( '' === $key || '' === $new_name ) {
			return new WP_Error( 'invalid_args', 'Connection key and name are required.' );
		}
		$conns = get_option( 'open_mcp_connections', array() );
		$conns = is_array( $conns ) ? $conns : array();

		if ( isset( $conns[ $key ] ) ) {
			$conns[ $key ]['name']          = $new_name;
			$conns[ $key ]['explicit_name'] = true;
		} else {
			// Seed from active OAuth grant if it hasn't called a tool yet.
			$all = $this->get_active_connections();
			foreach ( $all as $c ) {
				if ( $c['key'] === $key ) {
					$c['name']          = $new_name;
					$c['explicit_name'] = true;
					$conns[ $key ]      = $c;
					break;
				}
			}
		}

		update_option( 'open_mcp_connections', $conns );
		return array(
			'ok'          => true,
			'connections' => $this->get_active_connections(),
		);
	}
}
