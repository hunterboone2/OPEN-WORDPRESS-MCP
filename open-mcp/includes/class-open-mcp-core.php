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
	 * OAuth scopes granted to the current request, or null when not an OAuth request.
	 *
	 * @var string[]|null
	 */
	private $active_scopes = null;

	/**
	 * Where the current tool call comes from: 'admin' (wp-admin UI, WP-CLI, other code) or 'mcp' (JSON-RPC endpoint).
	 *
	 * @var string
	 */
	private $context = 'admin';

	/**
	 * Nesting depth of execute_tool(), so a tool that runs another tool is counted once.
	 *
	 * @var int
	 */
	private $exec_depth = 0;

	/**
	 * Per-request cache of current usage counters.
	 *
	 * @var array|null
	 */
	private $usage_cache = null;

	/**
	 * Option names owned by this plugin (used by upgrade + uninstall).
	 */
	const OPTION_NAMES = array(
		'open_mcp_settings',
		'open_mcp_db_version',
		'open_mcp_clients',
		'open_mcp_models',
		'open_mcp_connections',
		'open_mcp_oauth_static',
		'open_mcp_oauth_clients',
		'open_mcp_oauth_tokens',
		'open_mcp_usage_limits',
		'open_mcp_usage_backfilled',
	);

	/**
	 * Maximum number of connection records kept.
	 */
	const MAX_CONNECTIONS = 50;

	/**
	 * Cron hook for daily housekeeping.
	 */
	const CRON_HOOK = 'open_mcp_daily_cleanup';

	/**
	 * Periods a per-client usage limit can be measured over.
	 */
	const USAGE_PERIODS = array( 'hour', 'day', 'month' );

	/**
	 * Highest per-client usage limit that can be set.
	 */
	const MAX_USAGE_LIMIT = 1000000;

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
			'enabled'                    => true,
			'bearer_token_hash'          => '',
			'bearer_token_hint'          => '',
			'allow_app_password'         => true,
			'allow_query_token'          => false,
			'read_only_mode'             => false,
			'require_approval'           => false,
			'audit_logging'              => true,
			'log_retention_days'         => 30,
			'allow_dangerous_tools'      => false,
			'cors_origins'               => '',
			'oauth_static_redirect_uris' => '',
			'enabled_modules'            => array(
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
	public static function activate( $network_wide = false ) {
		if ( is_multisite() && $network_wide ) {
			foreach ( get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			) as $site_id ) {
				switch_to_blog( $site_id );
				self::install_site();
				restore_current_blog();
			}
			return;
		}
		self::install_site();
	}

	/**
	 * Create tables, migrate settings, and schedule housekeeping for the current site.
	 */
	public static function install_site() {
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
			client VARCHAR(120) NOT NULL DEFAULT '',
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

		$usage_table = $wpdb->prefix . 'open_mcp_usage';
		$sql_usage   = "CREATE TABLE {$usage_table} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			client_key VARCHAR(120) NOT NULL,
			window_key VARCHAR(20) NOT NULL,
			calls BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			UNIQUE KEY client_window (client_key,window_key)
		) {$charset};";

		dbDelta( $sql_logs );
		dbDelta( $sql_usage );
		self::backfill_usage();
		dbDelta( $sql_edits );
		dbDelta( $sql_workspaces );
		dbDelta( $sql_snapshots );

		$settings = get_option( 'open_mcp_settings', array() );
		$defaults = self::default_settings();
		$merged   = wp_parse_args( is_array( $settings ) ? $settings : array(), $defaults );

		// 2.5.2 migration: store the master token as a hash only.
		if ( ! empty( $merged['bearer_token'] ) ) {
			$merged['bearer_token_hash'] = self::hash_token( (string) $merged['bearer_token'] );
			$merged['bearer_token_hint'] = substr( (string) $merged['bearer_token'], -4 );
		}
		unset( $merged['bearer_token'] );
		if ( empty( $merged['bearer_token_hash'] ) ) {
			$token                       = 'omcp_' . wp_generate_password( 40, false, false );
			$merged['bearer_token_hash'] = self::hash_token( $token );
			$merged['bearer_token_hint'] = substr( $token, -4 );
		}
		update_option( 'open_mcp_settings', $merged );

		// 2.5.2 migration: hash per-client tokens.
		$clients = get_option( 'open_mcp_clients', array() );
		if ( is_array( $clients ) ) {
			foreach ( $clients as $cid => $client ) {
				if ( ! empty( $client['token'] ) ) {
					$clients[ $cid ]['token_hash'] = self::hash_token( (string) $client['token'] );
					$clients[ $cid ]['token_hint'] = substr( (string) $client['token'], -4 );
					unset( $clients[ $cid ]['token'] );
				}
			}
			update_option( 'open_mcp_clients', $clients, false );
		}

		// 2.5.2 migration: hash OAuth client secrets (static + dynamically registered).
		$static = get_option( 'open_mcp_oauth_static', array() );
		if ( is_array( $static ) && ! empty( $static['client_secret'] ) ) {
			$static['secret_hash'] = self::hash_token( (string) $static['client_secret'] );
			$static['secret_hint'] = substr( (string) $static['client_secret'], -4 );
			unset( $static['client_secret'] );
			update_option( 'open_mcp_oauth_static', $static );
		}
		$dcr = get_option( 'open_mcp_oauth_clients', array() );
		if ( is_array( $dcr ) ) {
			foreach ( $dcr as $cid => $c ) {
				if ( ! empty( $c['client_secret'] ) ) {
					$dcr[ $cid ]['secret_hash'] = self::hash_token( (string) $c['client_secret'] );
					unset( $dcr[ $cid ]['client_secret'] );
				}
			}
			update_option( 'open_mcp_oauth_clients', $dcr, false );
		}

		// Large or frequently-written options should never be autoloaded.
		foreach ( array( 'open_mcp_connections', 'open_mcp_oauth_clients', 'open_mcp_oauth_tokens', 'open_mcp_models' ) as $opt ) {
			$val = get_option( $opt, null );
			if ( null !== $val ) {
				delete_option( $opt );
				add_option( $opt, $val, '', false );
			}
		}

		update_option( 'open_mcp_db_version', OPEN_MCP_VERSION );

		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * One-time fill of the usage counters from the audit log, so usage made before 2.5.5 (or before an
	 * upgrade) shows up straight away. Master-token sessions are merged into one "master" counter.
	 * Windows that already have a counter are left alone, so nothing is counted twice.
	 */
	private static function backfill_usage() {
		global $wpdb;
		if ( get_option( 'open_mcp_usage_backfilled' ) ) {
			return;
		}
		$usage = $wpdb->prefix . 'open_mcp_usage';
		$logs  = $wpdb->prefix . 'open_mcp_logs';
		$since = gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'mysql' ) ) - 40 * DAY_IN_SECONDS );
		$now   = current_time( 'mysql' );

		// 2.5.5 counted each master-token user agent separately; merge them.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( "INSERT INTO %i (client_key, window_key, calls, updated_at) SELECT 'master', window_key, SUM(calls), MAX(updated_at) FROM %i WHERE client_key LIKE %s GROUP BY window_key ON DUPLICATE KEY UPDATE calls = calls + VALUES(calls)", $usage, $usage, $wpdb->esc_like( 'master_' ) . '%' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE client_key LIKE %s', $usage, $wpdb->esc_like( 'master_' ) . '%' ) );

		$formats = array(
			'h' => '%Y%m%d%H',
			'd' => '%Y%m%d',
			'm' => '%Y%m',
		);
		foreach ( $formats as $prefix => $format ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->query(
				$wpdb->prepare(
					"INSERT IGNORE INTO %i (client_key, window_key, calls, updated_at)
					SELECT IF(client LIKE %s, 'master', client) AS ck, CONCAT(%s, DATE_FORMAT(created_at, %s)) AS wk, COUNT(*), %s
					FROM %i WHERE method = 'tools/call' AND status <> 'blocked' AND created_at >= %s AND client <> '' AND client NOT IN ('wp-admin', 'wp-session')
					GROUP BY ck, wk",
					$usage,
					$wpdb->esc_like( 'master_' ) . '%',
					$prefix,
					$format,
					$now,
					$logs,
					$since
				)
			);
		}
		update_option( 'open_mcp_usage_backfilled', 1, false );
	}

	/**
	 * Hash a bearer secret for storage. Tokens are long random strings, so a fast hash is appropriate.
	 *
	 * @param string $token Plain token.
	 * @return string
	 */
	public static function hash_token( $token ) {
		return hash( 'sha256', (string) $token );
	}

	/**
	 * Daily housekeeping: prune audit logs, expired OAuth tokens and stale dynamic clients.
	 */
	public function daily_cleanup() {
		global $wpdb;
		$settings = $this->get_settings();
		$days     = max( 1, absint( $settings['log_retention_days'] ) );
		$table    = $wpdb->prefix . 'open_mcp_logs';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', $table, gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) );

		// Usage counters: the longest window is a month, so anything older is no longer shown or enforced.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE updated_at < %s', $wpdb->prefix . 'open_mcp_usage', gmdate( 'Y-m-d H:i:s', time() - 40 * DAY_IN_SECONDS ) ) );

		if ( $this->oauth ) {
			$this->oauth->purge_stale();
		}
	}

	/**
	 * Boot core engine, modules, REST/MCP servers, and admin UI.
	 */
	public function boot() {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		// Ensure tables exist and data is migrated if upgraded without reactivation.
		if ( get_option( 'open_mcp_db_version' ) !== OPEN_MCP_VERSION ) {
			self::install_site();
		}

		add_action( self::CRON_HOOK, array( $this, 'daily_cleanup' ) );
		add_action(
			'wp_initialize_site',
			function ( $site ) {
				if ( is_plugin_active_for_network( plugin_basename( OPEN_MCP_FILE ) ) ) {
					switch_to_blog( $site->blog_id );
					self::install_site();
					restore_current_blog();
				}
			},
			20
		);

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
	 * Settings safe to send to the admin UI (no secret hashes).
	 *
	 * @return array
	 */
	public function get_public_settings() {
		$s = $this->get_settings();
		unset( $s['bearer_token_hash'] );
		$s['bearer_token_masked'] = '' !== $s['bearer_token_hint'] ? 'omcp_' . str_repeat( '•', 12 ) . $s['bearer_token_hint'] : '';
		return $s;
	}

	/**
	 * Set where tool calls originate from for this request.
	 *
	 * @param string $context 'admin' or 'mcp'.
	 */
	public function set_context( $context ) {
		$this->context = ( 'mcp' === $context ) ? 'mcp' : 'admin';
	}

	/**
	 * Whether a tool should be treated as read-only for the current caller, and why.
	 *
	 * @return string Empty string if writes are allowed, otherwise the reason.
	 */
	private function read_only_reason() {
		$settings = $this->get_settings();
		if ( ! empty( $settings['read_only_mode'] ) ) {
			return __( 'Read-Only Mode is enabled in Open MCP settings', 'open-mcp' );
		}
		if ( is_array( $this->active_client ) && isset( $this->active_client['permission_mode'] ) && 'read_only' === $this->active_client['permission_mode'] ) {
			return __( 'per-client Read-Only mode is enabled for this MCP client', 'open-mcp' );
		}
		if ( is_array( $this->active_scopes ) && ! in_array( 'mcp:write', $this->active_scopes, true ) ) {
			return __( 'this OAuth token was only granted the mcp:read scope', 'open-mcp' );
		}
		return '';
	}

	/**
	 * Whether MCP writes must go through the Web Editor approval queue.
	 *
	 * @return bool
	 */
	public function is_approval_mode() {
		$settings = $this->get_settings();
		return ! empty( $settings['require_approval'] );
	}

	/**
	 * WordPress capability a tool needs, on top of the administrator check at the door.
	 *
	 * On a normal single site an administrator holds all of these. They matter on multisite (where a
	 * site administrator cannot create users, activate plugins or post unfiltered HTML) and when the
	 * `open_mcp_token_user_id` filter maps tokens to a dedicated, lower-privileged account.
	 *
	 * @param array $tool Tool definition.
	 * @return string Capability name.
	 */
	public function tool_capability( $tool ) {
		$name = (string) $tool['name'];
		$map  = array(
			'users_list'               => 'list_users',
			'users_get'                => 'list_users',
			'users_count'              => 'list_users',
			'users_get_capabilities'   => 'list_users',
			'users_get_meta'           => 'edit_users',
			'users_set_meta'           => 'edit_users',
			'users_create'             => 'create_users',
			'users_update'             => 'edit_users',
			'users_delete'             => 'delete_users',
			'plugins_activate'         => 'activate_plugins',
			'plugins_deactivate'       => 'activate_plugins',
			'themes_update_custom_css' => 'edit_css',
			'media_upload_from_url'    => 'upload_files',
			'media_upload_base64'      => 'upload_files',
			'media_delete'             => 'delete_others_posts',
			'wp_delete_post'           => 'delete_others_posts',
			'comments_delete'          => 'moderate_comments',
			'menus_create'             => 'edit_theme_options',
			'menus_delete'             => 'edit_theme_options',
			'menus_add_item'           => 'edit_theme_options',
			'menus_update_item'        => 'edit_theme_options',
			'menus_delete_item'        => 'edit_theme_options',
		);
		if ( isset( $map[ $name ] ) ) {
			$cap = $map[ $name ];
		} elseif ( ! empty( $tool['capability'] ) ) {
			$cap = (string) $tool['capability'];
		} elseif ( empty( $tool['read_only'] ) && in_array( $tool['module'], array( 'content', 'editor', 'elementor', 'revslider', 'workspace', 'media', 'taxonomies', 'site_seo' ), true ) ) {
			// Page-builder data and raw block markup can carry scripts, so writes need more than an Author can do.
			$cap = 'edit_others_posts';
		} else {
			$cap = 'manage_options';
		}
		/**
		 * Filter the capability required to run a tool.
		 *
		 * @param string $cap  Capability.
		 * @param string $name Tool name.
		 * @param array  $tool Tool definition.
		 */
		return (string) apply_filters( 'open_mcp_tool_capability', $cap, $name, $tool );
	}

	/**
	 * Why the current caller may not run a tool, or an empty string if it may.
	 *
	 * Used both to refuse the call and to leave unusable tools out of tools/list.
	 *
	 * @param array $tool Tool definition.
	 * @return array{0:string,1:string} Error code and human-readable reason; both empty when allowed.
	 */
	public function tool_block_reason( $tool ) {
		$settings = $this->get_settings();
		$name     = (string) $tool['name'];

		if ( ! empty( $tool['dangerous'] ) && empty( $settings['allow_dangerous_tools'] ) ) {
			/* translators: %s: tool name. */
			return array( 'open_mcp_dangerous_disabled', sprintf( __( 'Tool "%s" is an advanced tool and is disabled. An administrator can enable "Advanced (dangerous) tools" in Open MCP settings.', 'open-mcp' ), $name ) );
		}

		if ( empty( $tool['read_only'] ) ) {
			$reason = $this->read_only_reason();
			if ( '' !== $reason ) {
				/* translators: 1: tool name, 2: reason. */
				return array( 'open_mcp_read_only', sprintf( __( 'Tool "%1$s" is blocked because %2$s.', 'open-mcp' ), $name, $reason ) );
			}
			if ( 'mcp' === $this->context && $this->is_approval_mode() && empty( $tool['approval_aware'] ) ) {
				/* translators: %s: tool name. */
				return array( 'open_mcp_approval_required', sprintf( __( 'Tool "%s" is blocked because Approval Mode is on for this client. Submit changes with editor_propose_edit (or wp_update_post / editor block tools, which are queued automatically) and an administrator will review them in wp-admin.', 'open-mcp' ), $name ) );
			}
		}

		$cap = $this->tool_capability( $tool );
		if ( ! current_user_can( $cap ) ) {
			/* translators: 1: tool name, 2: capability name. */
			return array( 'open_mcp_forbidden', sprintf( __( 'Tool "%1$s" is blocked because the WordPress account this connection runs as lacks the "%2$s" capability.', 'open-mcp' ), $name, $cap ) );
		}

		return array( '', '' );
	}

	/**
	 * Tools the current caller can actually run (used for tools/list).
	 *
	 * @return array
	 */
	public function get_callable_tools() {
		$out = array();
		foreach ( $this->get_tools( false ) as $name => $tool ) {
			$block = $this->tool_block_reason( $tool );
			if ( '' === $block[0] ) {
				$out[ $name ] = $tool;
			}
		}
		return $out;
	}

	/**
	 * Filter HTML that is written straight to post meta or plugin tables, bypassing WordPress's own filters.
	 *
	 * Accounts without the unfiltered_html capability (site administrators on multisite, for example) must not
	 * be able to store scripts through a page builder tool when they could not through the editor.
	 *
	 * @param mixed $value String or nested array of strings.
	 * @return mixed
	 */
	public static function filter_untrusted_html( $value ) {
		if ( current_user_can( 'unfiltered_html' ) ) {
			return $value;
		}
		return map_deep(
			$value,
			function ( $v ) {
				return is_string( $v ) ? wp_kses_post( $v ) : $v;
			}
		);
	}

	/**
	 * Whether advanced (dangerous) tools are enabled. Modules use this to gate privilege-changing arguments.
	 *
	 * @return bool
	 */
	public function dangerous_tools_enabled() {
		$settings = $this->get_settings();
		return ! empty( $settings['allow_dangerous_tools'] );
	}

	/**
	 * Validate tool arguments against the tool's inputSchema (required keys + top-level types).
	 *
	 * @param array $tool Tool definition.
	 * @param array $args Arguments (coerced in place).
	 * @return true|WP_Error
	 */
	private function validate_args( $tool, &$args ) {
		$schema = isset( $tool['inputSchema'] ) && is_array( $tool['inputSchema'] ) ? $tool['inputSchema'] : array();
		$props  = isset( $schema['properties'] ) && is_array( $schema['properties'] ) ? $schema['properties'] : array();
		$req    = isset( $schema['required'] ) && is_array( $schema['required'] ) ? $schema['required'] : array();

		foreach ( $req as $key ) {
			if ( ! array_key_exists( $key, $args ) || null === $args[ $key ] ) {
				/* translators: %s: argument name. */
				return new WP_Error( 'open_mcp_invalid_params', sprintf( __( 'Missing required argument "%s".', 'open-mcp' ), $key ) );
			}
		}

		foreach ( $props as $key => $def ) {
			if ( ! array_key_exists( $key, $args ) || ! is_array( $def ) || empty( $def['type'] ) || null === $args[ $key ] ) {
				continue;
			}
			$val  = $args[ $key ];
			$type = $def['type'];
			$ok   = true;
			switch ( $type ) {
				case 'integer':
					if ( is_string( $val ) && preg_match( '/^-?\d+$/', $val ) ) {
						$args[ $key ] = (int) $val;
					} elseif ( is_float( $val ) && floor( $val ) === $val && abs( $val ) < PHP_INT_MAX ) {
						$args[ $key ] = (int) $val;
					} else {
						$ok = is_int( $val );
					}
					break;
				case 'number':
					if ( is_string( $val ) && is_numeric( $val ) ) {
						$args[ $key ] = $val + 0;
					} else {
						$ok = is_int( $val ) || is_float( $val );
					}
					break;
				case 'boolean':
					if ( in_array( $val, array( 'true', 'false', 0, 1, '0', '1' ), true ) ) {
						$args[ $key ] = filter_var( $val, FILTER_VALIDATE_BOOLEAN );
					} else {
						$ok = is_bool( $val );
					}
					break;
				case 'string':
					if ( is_int( $val ) || is_float( $val ) ) {
						$args[ $key ] = (string) $val;
					} else {
						$ok = is_string( $val );
					}
					break;
				case 'array':
					$ok = is_array( $val ) && ( array() === $val || array_keys( $val ) === range( 0, count( $val ) - 1 ) );
					break;
				case 'object':
					$ok = is_array( $val ) || is_object( $val );
					break;
			}
			if ( ! $ok ) {
				/* translators: 1: argument name, 2: expected JSON type. */
				return new WP_Error( 'open_mcp_invalid_params', sprintf( __( 'Argument "%1$s" must be of type %2$s.', 'open-mcp' ), $key, is_string( $type ) ? $type : 'valid' ) );
			}
		}
		return true;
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
		$this->update_settings(
			array(
				'bearer_token_hash' => self::hash_token( $token ),
				'bearer_token_hint' => substr( $token, -4 ),
			)
		);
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
					++$count;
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
		if ( ! isset( $definition['destructive'] ) ) {
			$definition['destructive'] = empty( $definition['read_only'] ) && (bool) preg_match( '/_(delete|trash|remove|restore|set_data|merge|deactivate|unschedule|flush|clear|spam|reject|undo)/', $name );
		}
		$this->tools[ $name ] = wp_parse_args(
			$definition,
			array(
				'name'           => $name,
				'module'         => 'core',
				'description'    => '',
				'read_only'      => true,
				'dangerous'      => false,
				'destructive'    => false,
				'approval_aware' => false,
				'inputSchema'    => array(
					'type'       => 'object',
					'properties' => new stdClass(),
				),
				'callback'       => null,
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
		$start = microtime( true );
		$tools = $this->get_tools( false );
		$args  = is_array( $args ) ? $args : array();

		if ( ! isset( $tools[ $name ] ) ) {
			/* translators: %s: tool name. */
			return new WP_Error( 'open_mcp_tool_not_found', sprintf( __( 'Tool "%s" is not registered or its module is disabled.', 'open-mcp' ), $name ) );
		}

		$tool = $tools[ $name ];

		$block = $this->tool_block_reason( $tool );
		if ( '' !== $block[0] ) {
			$err = new WP_Error( $block[0], $block[1] );
			$this->log_call( $name, 'tools/call', 'blocked', 0, $args, $err->get_error_message() );
			return $err;
		}

		$valid = $this->validate_args( $tool, $args );
		if ( is_wp_error( $valid ) ) {
			$this->log_call( $name, 'tools/call', 'error', 0, $args, $valid->get_error_message() );
			return $valid;
		}

		if ( ! is_callable( $tool['callback'] ) ) {
			/* translators: %s: tool name. */
			return new WP_Error( 'open_mcp_invalid_callback', sprintf( __( 'Tool "%s" callback is not callable.', 'open-mcp' ), $name ) );
		}

		$quota = $this->consume_usage();
		if ( is_wp_error( $quota ) ) {
			$this->log_call( $name, 'tools/call', 'blocked', 0, $args, $quota->get_error_message() );
			return $quota;
		}

		try {
			++$this->exec_depth;
			$result   = call_user_func( $tool['callback'], $args );
			$duration = (int) round( ( microtime( true ) - $start ) * 1000 );

			if ( is_wp_error( $result ) ) {
				$this->log_call( $name, 'tools/call', 'error', $duration, $args, $result->get_error_message() );
				return $result;
			}

			$summary = is_string( $result ) ? $result : wp_json_encode( $result );
			$this->log_call( $name, 'tools/call', 'ok', $duration, $args, $summary );
			return $result;
		} catch ( Throwable $e ) {
			$duration = (int) round( ( microtime( true ) - $start ) * 1000 );
			$this->log_call( $name, 'tools/call', 'exception', $duration, $args, $e->getMessage() );
			return new WP_Error( 'open_mcp_tool_exception', $e->getMessage() );
		} finally {
			--$this->exec_depth;
		}
	}

	/**
	 * Keys of the usage windows that are open right now, in the site's time zone.
	 *
	 * @param int|null $timestamp Unix time; defaults to now.
	 * @return array{hour:string,day:string,month:string}
	 */
	public static function usage_window_keys( $timestamp = null ) {
		$timestamp = null === $timestamp ? time() : (int) $timestamp;
		return array(
			'hour'  => 'h' . wp_date( 'YmdH', $timestamp ),
			'day'   => 'd' . wp_date( 'Ymd', $timestamp ),
			'month' => 'm' . wp_date( 'Ym', $timestamp ),
		);
	}

	/**
	 * When the current usage window of a period ends.
	 *
	 * @param string   $period    hour|day|month.
	 * @param int|null $timestamp Unix time; defaults to now.
	 * @return int Unix time.
	 */
	public static function usage_window_reset( $period, $timestamp = null ) {
		$now = new DateTimeImmutable( '@' . ( null === $timestamp ? time() : (int) $timestamp ) );
		$now = $now->setTimezone( wp_timezone() );
		if ( 'hour' === $period ) {
			$next = $now->setTime( (int) $now->format( 'G' ), 0, 0 )->modify( '+1 hour' );
		} elseif ( 'month' === $period ) {
			$next = $now->modify( 'first day of next month' )->setTime( 0, 0, 0 );
		} else {
			$next = $now->modify( 'tomorrow' );
		}
		return $next->getTimestamp();
	}

	/**
	 * Count one MCP tool call against the calling client, refusing it when the client is at its limit.
	 *
	 * Only calls that arrive over the MCP endpoint with a token are counted; wp-admin, WP-CLI and tools
	 * run by other tools are not. The limit check and the increment are a single conditional UPDATE, so
	 * parallel requests cannot push a client past its limit.
	 *
	 * @return true|WP_Error
	 */
	private function consume_usage() {
		if ( 'mcp' !== $this->context || $this->exec_depth > 0 || ! is_array( $this->active_connection_meta ) || empty( $this->active_connection_meta['key'] ) ) {
			return true;
		}
		global $wpdb;
		$table   = $wpdb->prefix . 'open_mcp_usage';
		$key     = self::usage_key( (string) $this->active_connection_meta['key'] );
		$windows = self::usage_window_keys();
		$now     = current_time( 'mysql' );
		$rule    = $this->get_usage_limit( $key );
		$limit   = $rule['limit'];

		if ( $limit > 0 ) {
			$period = $rule['period'];
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (client_key, window_key, calls, updated_at) VALUES (%s, %s, 0, %s)', $table, $key, $windows[ $period ], $now ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$updated = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET calls = calls + 1, updated_at = %s WHERE client_key = %s AND window_key = %s AND calls < %d', $table, $now, $key, $windows[ $period ], $limit ) );
			if ( 0 === $updated ) {
				$labels = array(
					'hour'  => __( 'hour', 'open-mcp' ),
					'day'   => __( 'day', 'open-mcp' ),
					'month' => __( 'month', 'open-mcp' ),
				);
				return new WP_Error(
					'open_mcp_usage_limit',
					sprintf(
						/* translators: 1: number of calls, 2: period (hour, day or month), 3: date and time the limit resets. */
						__( 'Usage limit reached: this connection is allowed %1$d tool calls per %2$s. The limit resets at %3$s. An administrator can raise it under Open MCP → Models & Clients.', 'open-mcp' ),
						$limit,
						$labels[ $period ],
						wp_date( 'Y-m-d H:i T', self::usage_window_reset( $period ) )
					)
				);
			}
			unset( $windows[ $period ] );
		}

		foreach ( $windows as $window_key ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->query( $wpdb->prepare( 'INSERT INTO %i (client_key, window_key, calls, updated_at) VALUES (%s, %s, 1, %s) ON DUPLICATE KEY UPDATE calls = calls + 1, updated_at = VALUES(updated_at)', $table, $key, $window_key, $now ) );
		}
		$this->usage_cache = null;
		return true;
	}

	/**
	 * Calls made in the current hour, day and month, per connection key.
	 *
	 * @return array<string, array{hour:int,day:int,month:int}>
	 */
	public function get_current_usage() {
		if ( is_array( $this->usage_cache ) ) {
			return $this->usage_cache;
		}
		global $wpdb;
		$windows = self::usage_window_keys();
		$periods = array_flip( $windows );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT client_key, window_key, calls FROM %i WHERE window_key IN (%s, %s, %s)', $wpdb->prefix . 'open_mcp_usage', $windows['hour'], $windows['day'], $windows['month'] ), ARRAY_A );
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$ckey = (string) $row['client_key'];
			if ( ! isset( $out[ $ckey ] ) ) {
				$out[ $ckey ] = array(
					'hour'  => 0,
					'day'   => 0,
					'month' => 0,
				);
			}
			$out[ $ckey ][ $periods[ $row['window_key'] ] ] = (int) $row['calls'];
		}
		$this->usage_cache = $out;
		return $out;
	}

	/**
	 * Key that usage is counted and limited under: one per client token, one per OAuth app, one for the master token.
	 *
	 * @param string $connection_key Connection key (client_x, oauth_x, master_<ua hash>).
	 * @return string
	 */
	public static function usage_key( $connection_key ) {
		$key = substr( sanitize_key( (string) $connection_key ), 0, 120 );
		return 0 === strpos( $key, 'master' ) ? 'master' : $key;
	}

	/**
	 * Limit for a usage key. Client-token limits live on the client; others in the open_mcp_usage_limits option.
	 *
	 * @param string $key Usage key.
	 * @return array{limit:int,period:string}
	 */
	public function get_usage_limit( $key ) {
		$rule = array();
		if ( 0 === strpos( $key, 'client_' ) ) {
			$clients = $this->get_clients();
			$cid     = substr( $key, 7 );
			$rule    = isset( $clients[ $cid ] ) ? $clients[ $cid ] : array();
		} else {
			$all  = get_option( 'open_mcp_usage_limits', array() );
			$rule = is_array( $all ) && isset( $all[ $key ] ) && is_array( $all[ $key ] ) ? $all[ $key ] : array();
		}
		return array(
			'limit'  => isset( $rule['limit_calls'] ) ? max( 0, (int) $rule['limit_calls'] ) : 0,
			'period' => isset( $rule['limit_period'] ) && in_array( $rule['limit_period'], self::USAGE_PERIODS, true ) ? $rule['limit_period'] : 'day',
		);
	}

	/**
	 * Validate a limit and period from user input.
	 *
	 * @param mixed $limit  Calls (0 = no limit).
	 * @param mixed $period hour|day|month.
	 * @return array{0:int,1:string}|WP_Error
	 */
	private static function clean_limit( $limit, $period ) {
		if ( ! is_numeric( $limit ) || (int) $limit < 0 || (int) $limit > self::MAX_USAGE_LIMIT || (float) (int) $limit !== (float) $limit ) {
			/* translators: %d: highest allowed limit. */
			return new WP_Error( 'invalid_limit', sprintf( __( 'The usage limit must be a whole number between 0 (no limit) and %d.', 'open-mcp' ), self::MAX_USAGE_LIMIT ) );
		}
		$period = sanitize_key( (string) $period );
		return array( (int) $limit, in_array( $period, self::USAGE_PERIODS, true ) ? $period : 'day' );
	}

	/**
	 * Usage figures for one usage key, ready for a progress bar.
	 *
	 * @param string $key Usage key.
	 * @return array
	 */
	public function usage_summary( $key ) {
		$usage  = $this->get_current_usage();
		$counts = isset( $usage[ $key ] ) ? $usage[ $key ] : array(
			'hour'  => 0,
			'day'   => 0,
			'month' => 0,
		);
		$rule   = $this->get_usage_limit( $key );
		$limit  = $rule['limit'];
		$period = $rule['period'];
		$used   = $counts[ $period ];
		$reset  = self::usage_window_reset( $period );
		return array(
			'limit'     => $limit,
			'period'    => $period,
			'used'      => $used,
			'remaining' => $limit > 0 ? max( 0, $limit - $used ) : null,
			'percent'   => $limit > 0 ? (int) min( 100, floor( $used * 100 / $limit ) ) : 0,
			'resets_at' => wp_date( 'Y-m-d H:i', $reset ),
			'resets_in' => human_time_diff( time(), $reset ),
			'hour'      => $counts['hour'],
			'day'       => $counts['day'],
			'month'     => $counts['month'],
		);
	}

	/**
	 * Usage figures for one client token.
	 *
	 * @param array $client Client record.
	 * @return array
	 */
	public function client_usage_summary( $client ) {
		return $this->usage_summary( 'client_' . ( isset( $client['id'] ) ? (string) $client['id'] : '' ) );
	}

	/**
	 * Every connection that usage can be shown and limited for: the master token, each enabled client
	 * token, and each OAuth app that has signed in or still holds a valid grant.
	 *
	 * @return array<int, array{key:string,name:string,kind:string,usage:array}>
	 */
	public function get_usage_rows() {
		$rows     = array();
		$settings = $this->get_settings();
		if ( ! empty( $settings['bearer_token_hash'] ) ) {
			$rows['master'] = array(
				'key'  => 'master',
				'name' => __( 'Master token', 'open-mcp' ),
				'kind' => 'master',
			);
		}
		foreach ( $this->get_clients() as $cid => $client ) {
			if ( empty( $client['enabled'] ) ) {
				continue;
			}
			$rows[ 'client_' . $cid ] = array(
				'key'  => 'client_' . $cid,
				'name' => (string) $client['name'],
				'kind' => 'client',
			);
		}
		foreach ( $this->get_active_connections() as $conn ) {
			$ckey = (string) $conn['key'];
			if ( 0 === strpos( $ckey, 'oauth_' ) && ! isset( $rows[ $ckey ] ) ) {
				$rows[ $ckey ] = array(
					'key'  => $ckey,
					'name' => (string) $conn['name'],
					'kind' => 'oauth',
				);
			}
		}
		foreach ( $rows as $key => $row ) {
			$rows[ $key ]['usage'] = $this->usage_summary( $key );
		}
		return array_values( $rows );
	}

	/**
	 * Set the usage limit of one connection.
	 *
	 * @param string $key    Usage key from get_usage_rows().
	 * @param mixed  $limit  Calls (0 = no limit).
	 * @param mixed  $period hour|day|month.
	 * @return true|WP_Error
	 */
	public function set_usage_limit( $key, $limit, $period ) {
		$key   = self::usage_key( $key );
		$clean = self::clean_limit( $limit, $period );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}
		if ( ! in_array( $key, wp_list_pluck( $this->get_usage_rows(), 'key' ), true ) ) {
			return new WP_Error( 'not_found', __( 'Connection not found.', 'open-mcp' ) );
		}
		if ( 0 === strpos( $key, 'client_' ) ) {
			$clients = $this->get_clients();
			$cid     = substr( $key, 7 );

			$clients[ $cid ]['limit_calls']  = $clean[0];
			$clients[ $cid ]['limit_period'] = $clean[1];
			update_option( 'open_mcp_clients', $clients, false );
		} else {
			$all = get_option( 'open_mcp_usage_limits', array() );
			$all = is_array( $all ) ? $all : array();
			if ( 0 === $clean[0] ) {
				unset( $all[ $key ] );
			} else {
				$all[ $key ] = array(
					'limit_calls'  => $clean[0],
					'limit_period' => $clean[1],
				);
			}
			update_option( 'open_mcp_usage_limits', $all, false );
		}
		$this->usage_cache = null;
		return true;
	}

	/**
	 * Clear one connection's usage counters so it can make calls again before its window resets.
	 *
	 * @param string $key Usage key from get_usage_rows().
	 * @return true|WP_Error
	 */
	public function reset_usage( $key ) {
		$key = self::usage_key( $key );
		if ( ! in_array( $key, wp_list_pluck( $this->get_usage_rows(), 'key' ), true ) ) {
			return new WP_Error( 'not_found', __( 'Connection not found.', 'open-mcp' ) );
		}
		$this->delete_usage( $key );
		return true;
	}

	/**
	 * Clear a client's usage counters so it can make calls again before its window resets.
	 *
	 * @param string $id Client ID.
	 * @return true|WP_Error
	 */
	public function reset_client_usage( $id ) {
		$id      = sanitize_key( (string) $id );
		$clients = $this->get_clients();
		if ( ! isset( $clients[ $id ] ) ) {
			return new WP_Error( 'not_found', __( 'Client not found.', 'open-mcp' ) );
		}
		$this->delete_usage( 'client_' . $id );
		return true;
	}

	/**
	 * Delete all usage counters of one connection key.
	 *
	 * @param string $key Connection key.
	 */
	private function delete_usage( $key ) {
		global $wpdb;
		$wpdb->delete( $wpdb->prefix . 'open_mcp_usage', array( 'client_key' => $key ), array( '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->usage_cache = null;
	}

	/**
	 * Figures for the wp-admin Dashboard widget.
	 *
	 * @return array
	 */
	public function get_dashboard_summary() {
		global $wpdb;
		$settings = $this->get_settings();
		$usage    = $this->get_current_usage();
		$totals   = array(
			'hour'  => 0,
			'day'   => 0,
			'month' => 0,
		);
		foreach ( $usage as $counts ) {
			foreach ( $totals as $period => $unused ) {
				$totals[ $period ] += $counts[ $period ];
			}
		}

		$clients = $this->get_usage_rows();
		// Connections closest to their limit first, then the busiest unlimited ones.
		usort(
			$clients,
			function ( $a, $b ) {
				if ( $a['usage']['percent'] !== $b['usage']['percent'] ) {
					return $b['usage']['percent'] - $a['usage']['percent'];
				}
				return $b['usage']['day'] - $a['usage']['day'];
			}
		);

		$names = array();
		$conns = get_option( 'open_mcp_connections', array() );
		foreach ( is_array( $conns ) ? $conns : array() as $ckey => $conn ) {
			$names[ $ckey ] = isset( $conn['name'] ) ? (string) $conn['name'] : $ckey;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$pending = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status = 'pending'", $wpdb->prefix . 'open_mcp_edits' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT tool_name, status, client, created_at FROM %i ORDER BY id DESC LIMIT 5', $wpdb->prefix . 'open_mcp_logs' ), ARRAY_A );
		$recent = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$ckey     = (string) $row['client'];
			$recent[] = array(
				'tool'   => (string) $row['tool_name'],
				'status' => (string) $row['status'],
				'client' => '' === $ckey ? __( 'unknown client', 'open-mcp' ) : ( isset( $names[ $ckey ] ) ? $names[ $ckey ] : $ckey ),
				'time'   => (string) $row['created_at'],
			);
		}

		return array(
			'enabled'       => ! empty( $settings['enabled'] ),
			'read_only'     => ! empty( $settings['read_only_mode'] ),
			'approval'      => ! empty( $settings['require_approval'] ),
			'audit_logging' => ! empty( $settings['audit_logging'] ),
			'calls'         => $totals,
			'connections'   => count( $names ),
			'pending'       => $pending,
			'clients'       => $clients,
			'recent'        => $recent,
		);
	}

	/**
	 * Redact secrets and shrink large values before they are written to the audit log.
	 *
	 * @param mixed $value Value to clean.
	 * @param int   $depth Recursion depth.
	 * @return mixed
	 */
	public static function redact_for_log( $value, $depth = 0 ) {
		if ( $depth > 6 ) {
			return '[…]';
		}
		if ( is_array( $value ) ) {
			$out = array();
			foreach ( $value as $k => $v ) {
				if ( is_string( $k ) && preg_match( '/pass|secret|token|api_?key|auth(?!or)|base64|private|cookie|nonce|credential|license/i', $k ) ) {
					$out[ $k ] = '[redacted]';
					continue;
				}
				$out[ $k ] = self::redact_for_log( $v, $depth + 1 );
			}
			return $out;
		}
		if ( is_string( $value ) && strlen( $value ) > 500 ) {
			return substr( $value, 0, 500 ) . '… [' . strlen( $value ) . ' bytes]';
		}
		return $value;
	}

	/**
	 * Register an MCP Resource.
	 *
	 * @param array $resource Resource definition.
	 */
	public function register_resource( $resource ) { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.resourceFound -- MCP terminology.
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
					return $wpdb->get_results( $wpdb->prepare( "SELECT id, post_id, action_type, status, summary, created_at FROM %i WHERE status = 'pending' ORDER BY id DESC LIMIT 50", $table ), ARRAY_A );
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
		$table   = $wpdb->prefix . 'open_mcp_logs';
		$summary = (string) $summary;
		if ( strlen( $summary ) > 1000 ) {
			$summary = substr( $summary, 0, 1000 ) . '...';
		}
		if ( is_array( $this->active_connection_meta ) ) {
			$client = (string) $this->active_connection_meta['key'];
		} else {
			$client = 'mcp' === $this->context ? 'wp-session' : 'wp-admin';
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$table,
			array(
				'tool_name'        => sanitize_text_field( (string) $tool_name ),
				'method'           => sanitize_text_field( (string) $method ),
				'status'           => sanitize_text_field( (string) $status ),
				'duration_ms'      => absint( $duration ),
				'user_id'          => get_current_user_id(),
				'client'           => substr( sanitize_text_field( $client ), 0, 120 ),
				'request_args'     => wp_json_encode( self::redact_for_log( $args ) ),
				'response_summary' => $summary,
				'created_at'       => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%s', '%d', '%d', '%s', '%s', '%s', '%s' )
		);
	}

	/**
	 * Resolve the WordPress user that token-authenticated requests run as.
	 *
	 * Defaults to the lowest-ID administrator; filter `open_mcp_token_user_id` to use a dedicated account.
	 *
	 * @param string $auth_method Auth method label.
	 * @return int
	 */
	private function token_user_id( $auth_method ) {
		$admins = get_users(
			array(
				'role'    => 'administrator',
				'number'  => 1,
				'orderby' => 'ID',
				'order'   => 'ASC',
				'fields'  => 'ID',
			)
		);
		$uid    = ! empty( $admins[0] ) ? (int) $admins[0] : 0;
		return (int) apply_filters( 'open_mcp_token_user_id', $uid, $auth_method );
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
			return new WP_Error( 'open_mcp_disabled', __( 'Open MCP server is currently disabled.', 'open-mcp' ), array( 'status' => 503 ) );
		}

		// 1. Logged-in administrator (wp-admin Playground with REST nonce, or Application Passwords).
		if ( is_user_logged_in() && current_user_can( 'manage_options' ) ) {
			$via_app_password = (bool) did_action( 'application_password_did_authenticate' );
			if ( ! $via_app_password || ! empty( $settings['allow_app_password'] ) ) {
				return true;
			}
			return new WP_Error( 'open_mcp_app_password_disabled', __( 'Application Password authentication is disabled in Open MCP settings.', 'open-mcp' ), array( 'status' => 401 ) );
		}

		// 2. Bearer token or X-Open-MCP-Token header.
		$provided    = '';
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

		$ua = is_string( $request->get_header( 'user-agent' ) ) ? sanitize_text_field( $request->get_header( 'user-agent' ) ) : '';

		if ( '' !== $provided ) {
			$provided_hash = self::hash_token( $provided );

			// 2a. Master token.
			$expected = isset( $settings['bearer_token_hash'] ) ? (string) $settings['bearer_token_hash'] : '';
			if ( '' !== $expected && hash_equals( $expected, $provided_hash ) ) {
				$this->active_connection_meta = array(
					'key'         => 'master_' . substr( md5( $ua ), 0, 10 ),
					'name'        => $this->guess_client_name_from_ua( $ua, 'Master Token Client' ),
					'auth_method' => 'Master Token',
					'ref_id'      => 'master',
					'user_agent'  => $ua,
				);
				$this->record_connection( $this->active_connection_meta );
				wp_set_current_user( $this->token_user_id( 'master' ) );
				return true;
			}

			// 2b. Per-client tokens from the Models & Clients tab.
			foreach ( $this->get_clients() as $cid => $client ) {
				if ( empty( $client['enabled'] ) || empty( $client['token_hash'] ) ) {
					continue;
				}
				if ( hash_equals( (string) $client['token_hash'], $provided_hash ) ) {
					$this->active_client          = $client;
					$this->active_connection_meta = array(
						'key'         => 'client_' . $cid,
						'name'        => $client['name'],
						'auth_method' => 'Client Token',
						'ref_id'      => $cid,
						'user_agent'  => $ua,
					);
					$this->record_connection( $this->active_connection_meta );
					wp_set_current_user( $this->token_user_id( 'client' ) );
					return true;
				}
			}

			// 2c. OAuth 2.1 access token.
			if ( $this->oauth ) {
				$info = $this->oauth->validate_access_token( $provided );
				if ( is_array( $info ) ) {
					$ocid                         = (string) $info['client_id'];
					$this->active_scopes          = $info['scopes'];
					$this->active_connection_meta = array(
						'key'         => 'oauth_' . sanitize_key( $ocid ),
						'name'        => ! empty( $info['client_name'] ) ? $info['client_name'] : $this->guess_client_name_from_ua( $ua, 'OAuth 2.1 Client' ),
						'auth_method' => 'OAuth 2.1',
						'ref_id'      => $ocid,
						'user_agent'  => $ua,
					);
					$this->record_connection( $this->active_connection_meta );
					wp_set_current_user( (int) $info['user_id'] );
					return true;
				}
			}
		}

		header( 'WWW-Authenticate: Bearer resource_metadata="' . esc_url_raw( untrailingslashit( home_url() ) . '/.well-known/oauth-protected-resource' ) . '"' );
		return new WP_Error(
			'open_mcp_unauthorized',
			__( 'Unauthorized. Provide a valid Authorization: Bearer <token> header or WordPress Application Password.', 'open-mcp' ),
			array( 'status' => 401 )
		);
	}

	/**
	 * Get all configured MCP clients (with token hashes; never sent to the browser).
	 *
	 * @return array
	 */
	public function get_clients() {
		$clients = get_option( 'open_mcp_clients', array() );
		return is_array( $clients ) ? $clients : array();
	}

	/**
	 * Clients for display: hashes removed, usage stats merged in from connection records.
	 *
	 * @return array
	 */
	public function get_clients_for_ui() {
		$conns = get_option( 'open_mcp_connections', array() );
		$conns = is_array( $conns ) ? $conns : array();
		$out   = array();
		foreach ( $this->get_clients() as $cid => $client ) {
			unset( $client['token_hash'], $client['token'] );
			$ckey                   = 'client_' . $cid;
			$client['call_count']   = isset( $conns[ $ckey ]['call_count'] ) ? (int) $conns[ $ckey ]['call_count'] : ( isset( $client['call_count'] ) ? (int) $client['call_count'] : 0 );
			$client['last_seen']    = isset( $conns[ $ckey ]['last_seen'] ) ? (string) $conns[ $ckey ]['last_seen'] : ( isset( $client['last_seen'] ) ? (string) $client['last_seen'] : '' );
			$client['token_masked'] = ! empty( $client['token_hint'] ) ? 'omcp_cli_' . str_repeat( '•', 12 ) . $client['token_hint'] : '';
			$client['usage']        = $this->client_usage_summary( $client );
			$client['limit_calls']  = $client['usage']['limit'];
			$client['limit_period'] = $client['usage']['period'];
			$out[]                  = $client;
		}
		return $out;
	}

	/**
	 * Create or update an MCP client.
	 *
	 * @param array $data Client fields.
	 * @return array|WP_Error Client for display; includes plain `token` only when a new token was issued.
	 */
	public function save_client( $data ) {
		$name = isset( $data['name'] ) ? sanitize_text_field( (string) $data['name'] ) : '';
		if ( '' === $name ) {
			return new WP_Error( 'invalid_client', __( 'Client name is required.', 'open-mcp' ) );
		}
		$clients  = $this->get_clients();
		$id       = ! empty( $data['id'] ) ? sanitize_key( (string) $data['id'] ) : 'cli_' . strtolower( wp_generate_password( 10, false, false ) );
		$existing = isset( $clients[ $id ] ) ? $clients[ $id ] : array();
		$mode     = isset( $data['permission_mode'] ) ? sanitize_key( (string) $data['permission_mode'] ) : 'full';
		if ( ! in_array( $mode, array( 'full', 'approval', 'read_only' ), true ) ) {
			$mode = 'full';
		}

		// Usage limit: 0 means unlimited. Fields left out of an update keep their saved value.
		$limit  = isset( $existing['limit_calls'] ) ? (int) $existing['limit_calls'] : 0;
		$period = isset( $existing['limit_period'] ) ? (string) $existing['limit_period'] : 'day';
		if ( isset( $data['limit_calls'] ) || isset( $data['limit_period'] ) ) {
			$clean = self::clean_limit( isset( $data['limit_calls'] ) ? $data['limit_calls'] : $limit, isset( $data['limit_period'] ) ? $data['limit_period'] : $period );
			if ( is_wp_error( $clean ) ) {
				return new WP_Error( 'invalid_client', $clean->get_error_message() );
			}
			list( $limit, $period ) = $clean;
		}
		if ( ! in_array( $period, self::USAGE_PERIODS, true ) ) {
			$period = 'day';
		}

		$new_token = '';
		if ( empty( $existing['token_hash'] ) ) {
			$new_token = 'omcp_cli_' . wp_generate_password( 36, false, false );
		}

		$client = array(
			'id'              => $id,
			'name'            => $name,
			'slug'            => sanitize_title( $name ),
			'type'            => ! empty( $data['type'] ) ? sanitize_key( (string) $data['type'] ) : 'custom',
			'permission_mode' => $mode,
			'enabled'         => isset( $data['enabled'] ) ? (bool) $data['enabled'] : true,
			'limit_calls'     => $limit,
			'limit_period'    => $period,
			'token_hash'      => '' !== $new_token ? self::hash_token( $new_token ) : $existing['token_hash'],
			'token_hint'      => '' !== $new_token ? substr( $new_token, -4 ) : ( isset( $existing['token_hint'] ) ? $existing['token_hint'] : '' ),
			'created_at'      => isset( $existing['created_at'] ) ? (string) $existing['created_at'] : current_time( 'mysql' ),
		);

		$clients[ $id ] = $client;
		update_option( 'open_mcp_clients', $clients, false );

		unset( $client['token_hash'] );
		if ( '' !== $new_token ) {
			$client['token'] = $new_token;
		}
		return $client;
	}

	/**
	 * Rotate an individual MCP client token.
	 *
	 * @param string $id Client ID.
	 * @return array|WP_Error Client including the new plain `token` (shown once).
	 */
	public function rotate_client_token( $id ) {
		$id      = sanitize_key( $id );
		$clients = $this->get_clients();
		if ( ! isset( $clients[ $id ] ) ) {
			return new WP_Error( 'not_found', __( 'Client not found.', 'open-mcp' ) );
		}
		$token                        = 'omcp_cli_' . wp_generate_password( 36, false, false );
		$clients[ $id ]['token_hash'] = self::hash_token( $token );
		$clients[ $id ]['token_hint'] = substr( $token, -4 );
		update_option( 'open_mcp_clients', $clients, false );
		$out = $clients[ $id ];
		unset( $out['token_hash'] );
		$out['token'] = $token;
		return $out;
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
			update_option( 'open_mcp_clients', $clients, false );
			$this->delete_usage( 'client_' . $id );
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

		update_option( 'open_mcp_models', $models, false );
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
			update_option( 'open_mcp_models', $models, false );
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
				'messages'   => array(
					array(
						'role'    => 'user',
						'content' => 'ping',
					),
				),
			);
		} else {
			if ( ! empty( $m['api_key'] ) ) {
				$headers['Authorization'] = 'Bearer ' . $m['api_key'];
			}
			$payload = array(
				'model'      => $m['model_id'],
				'max_tokens' => 8,
				'messages'   => array(
					array(
						'role'    => 'user',
						'content' => 'ping',
					),
				),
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
		$ms  = (int) round( ( microtime( true ) - $start ) * 1000 );

		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		if ( $code >= 200 && $code < 300 ) {
			return array(
				'ok'          => true,
				'http_code'   => $code,
				'duration_ms' => $ms,
			);
		}
		$body = substr( (string) wp_remote_retrieve_body( $res ), 0, 220 );
		return array(
			'ok'          => false,
			'http_code'   => $code,
			'duration_ms' => $ms,
			'error'       => 'HTTP ' . $code . ': ' . $body,
		);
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

		if ( count( $conns ) > self::MAX_CONNECTIONS ) {
			uasort(
				$conns,
				function ( $x, $y ) {
					return strcmp( (string) ( $y['last_seen'] ?? '' ), (string) ( $x['last_seen'] ?? '' ) );
				}
			);
			$conns = array_slice( $conns, 0, self::MAX_CONNECTIONS, true );
		}

		update_option( 'open_mcp_connections', $conns, false );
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
				if ( empty( $rec['client_id'] ) || ( isset( $rec['type'] ) && 'rotated' === $rec['type'] ) ) {
					continue; // Spent refresh-token markers are not live grants.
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
					$cname         = ( is_array( $oauth_clients ) && ! empty( $oauth_clients[ $cid ]['client_name'] ) )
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
				update_option( 'open_mcp_oauth_tokens', $tokens, false );
			}
		} elseif ( strpos( $key, 'client_' ) === 0 ) {
			$cid     = $item && ! empty( $item['ref_id'] ) ? (string) $item['ref_id'] : substr( $key, 7 );
			$clients = $this->get_clients();
			if ( isset( $clients[ $cid ] ) ) {
				$clients[ $cid ]['enabled'] = false;
				update_option( 'open_mcp_clients', $clients, false );
			}
		}

		if ( isset( $conns[ $key ] ) ) {
			unset( $conns[ $key ] );
			update_option( 'open_mcp_connections', $conns, false );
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

		update_option( 'open_mcp_connections', $conns, false );
		return array(
			'ok'          => true,
			'connections' => $this->get_active_connections(),
		);
	}
}
