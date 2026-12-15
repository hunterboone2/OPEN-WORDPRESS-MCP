<?php
/**
 * Labs Module: Options, Transients, Cron & Read-Only DB (14 tools)
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Open_MCP_Module_Settings_DB {

	/** @var Open_MCP_Core */
	private $core;

	public function __construct( Open_MCP_Core $core ) {
		$this->core = $core;
	}

	public function register() {
		$this->core->register_module(
			'settings_db',
			array(
				'name'        => 'Settings, Cron & Database',
				'description' => 'Manage WordPress options, transients, WP-Cron schedules, and run safe read-only SQL SELECT queries.',
				'category'    => 'System',
				'instance'    => $this,
			)
		);

		$tools = array(
			array(
				'name'        => 'options_get',
				'description' => 'Get a WordPress option value by name (sensitive keys are blocked).',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'option' ),
					'properties' => array( 'option' => array( 'type' => 'string' ) ),
				),
				'callback'    => array( $this, 'options_get' ),
			),
			array(
				'name'        => 'options_set',
				'description' => 'Update a WordPress option value.',
				'read_only'   => false,
				'dangerous'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'option', 'value' ),
					'properties' => array(
						'option' => array( 'type' => 'string' ),
						'value'  => array( 'type' => 'string' ),
					),
				),
				'callback'    => array( $this, 'options_set' ),
			),
			array(
				'name'        => 'options_delete',
				'description' => 'Delete a WordPress option.',
				'read_only'   => false,
				'dangerous'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'option' ),
					'properties' => array( 'option' => array( 'type' => 'string' ) ),
				),
				'callback'    => array( $this, 'options_delete' ),
			),
			array(
				'name'        => 'options_search',
				'description' => 'Search option names matching a prefix or substring.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'pattern' ),
					'properties' => array(
						'pattern' => array( 'type' => 'string' ),
						'limit'   => array(
							'type'    => 'integer',
							'default' => 30,
						),
					),
				),
				'callback'    => array( $this, 'options_search' ),
			),
			array(
				'name'        => 'transients_get',
				'description' => 'Get a WordPress transient value.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'name' ),
					'properties' => array( 'name' => array( 'type' => 'string' ) ),
				),
				'callback'    => array( $this, 'transients_get' ),
			),
			array(
				'name'        => 'transients_set',
				'description' => 'Set a WordPress transient with expiration in seconds.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'name', 'value' ),
					'properties' => array(
						'name'       => array( 'type' => 'string' ),
						'value'      => array( 'type' => 'string' ),
						'expiration' => array(
							'type'    => 'integer',
							'default' => 3600,
						),
					),
				),
				'callback'    => array( $this, 'transients_set' ),
			),
			array(
				'name'        => 'transients_delete',
				'description' => 'Delete a transient by name.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'name' ),
					'properties' => array( 'name' => array( 'type' => 'string' ) ),
				),
				'callback'    => array( $this, 'transients_delete' ),
			),
			array(
				'name'        => 'transients_flush_expired',
				'description' => 'Delete expired transients from the wp_options table.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => new stdClass(),
				),
				'callback'    => array( $this, 'transients_flush_expired' ),
			),
			array(
				'name'        => 'cron_list',
				'description' => 'List scheduled WP-Cron events and their next run timestamps.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => new stdClass(),
				),
				'callback'    => array( $this, 'cron_list' ),
			),
			array(
				'name'        => 'cron_schedule_single',
				'description' => 'Schedule a one-time WP-Cron hook.',
				'read_only'   => false,
				'dangerous'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'hook', 'delay_seconds' ),
					'properties' => array(
						'hook'          => array( 'type' => 'string' ),
						'delay_seconds' => array(
							'type'    => 'integer',
							'default' => 60,
						),
					),
				),
				'callback'    => array( $this, 'cron_schedule_single' ),
			),
			array(
				'name'        => 'cron_unschedule',
				'description' => 'Clear all scheduled WP-Cron events for a hook name.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'hook' ),
					'properties' => array( 'hook' => array( 'type' => 'string' ) ),
				),
				'callback'    => array( $this, 'cron_unschedule' ),
			),
			array(
				'name'        => 'db_list_tables',
				'description' => 'List all tables in the WordPress database.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => new stdClass(),
				),
				'callback'    => array( $this, 'db_list_tables' ),
			),
			array(
				'name'        => 'db_describe_table',
				'description' => 'Describe columns and types for a WordPress database table.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'table' ),
					'properties' => array( 'table' => array( 'type' => 'string' ) ),
				),
				'callback'    => array( $this, 'db_describe_table' ),
			),
			array(
				'name'        => 'db_query_select',
				'description' => 'Advanced: run one read-only SQL SELECT (max 500 rows). Credential tables (users, usermeta, options) and Open MCP tables are blocked. Disabled unless an administrator enables advanced tools.',
				'read_only'   => false,
				'dangerous'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'sql' ),
					'properties' => array(
						'sql'   => array( 'type' => 'string' ),
						'limit' => array(
							'type'    => 'integer',
							'default' => 50,
						),
					),
				),
				'callback'    => array( $this, 'db_query_select' ),
			),
		);

		foreach ( $tools as $tool ) {
			$tool['module'] = 'settings_db';
			$this->core->register_tool( $tool );
		}
	}

	/**
	 * Options that may never be read, written, or deleted via MCP (substring match).
	 *
	 * @param string $name Option name.
	 * @return bool
	 */
	private function is_protected_option( $name ) {
		$lower = strtolower( (string) $name );
		foreach ( array( 'open_mcp_', 'auth_key', 'auth_salt', 'secure_auth', 'logged_in_key', 'logged_in_salt', 'nonce_key', 'nonce_salt', 'password', 'passwd', 'secret', 'api_key', 'apikey', 'token', 'license', 'private', 'credential' ) as $bad ) {
			if ( strpos( $lower, $bad ) !== false ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Core options that control site identity, access, or code loading; writes would let an MCP client
	 * escalate privileges or take the site over, so they are blocked even with advanced tools enabled.
	 *
	 * @param string $name Option name.
	 * @return bool
	 */
	private function is_write_protected_option( $name ) {
		global $wpdb;
		$blocked = array(
			'siteurl',
			'home',
			'admin_email',
			'new_admin_email',
			'users_can_register',
			'default_role',
			'active_plugins',
			'active_sitewide_plugins',
			'recently_activated',
			'uninstall_plugins',
			'auto_update_plugins',
			'auto_update_themes',
			'template',
			'stylesheet',
			'cron',
			'rewrite_rules',
			'permalink_structure',
			'upload_path',
			'upload_url_path',
			'db_version',
			'initial_db_version',
			$wpdb->prefix . 'user_roles',
			$wpdb->base_prefix . 'user_roles',
		);
		return in_array( strtolower( (string) $name ), $blocked, true );
	}

	public function options_get( $args ) {
		$opt = sanitize_text_field( (string) $args['option'] );
		if ( $this->is_protected_option( $opt ) ) {
			return new WP_Error( 'protected_option', __( 'Sensitive options cannot be read via MCP.', 'open-mcp' ) );
		}
		return array(
			'option' => $opt,
			'value'  => get_option( $opt, null ),
		);
	}

	public function options_set( $args ) {
		$opt = sanitize_text_field( (string) $args['option'] );
		if ( $this->is_protected_option( $opt ) || $this->is_write_protected_option( $opt ) ) {
			return new WP_Error( 'protected_option', __( 'This option is protected from direct MCP modification.', 'open-mcp' ) );
		}
		$value = $args['value'];
		update_option( $opt, $value );
		return array(
			'updated' => true,
			'option'  => $opt,
		);
	}

	public function options_delete( $args ) {
		$opt = sanitize_text_field( (string) $args['option'] );
		if ( $this->is_protected_option( $opt ) || $this->is_write_protected_option( $opt ) ) {
			return new WP_Error( 'protected_option', __( 'Protected option cannot be deleted.', 'open-mcp' ) );
		}
		return array( 'deleted' => (bool) delete_option( $opt ) );
	}

	public function options_search( $args ) {
		global $wpdb;
		$like  = '%' . $wpdb->esc_like( sanitize_text_field( (string) $args['pattern'] ) ) . '%';
		$limit = min( 100, max( 1, isset( $args['limit'] ) ? absint( $args['limit'] ) : 30 ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, autoload FROM {$wpdb->options} WHERE option_name LIKE %s LIMIT %d", $like, $limit ), ARRAY_A );
		return array_values(
			array_filter(
				$rows,
				function ( $r ) {
					return ! $this->is_protected_option( $r['option_name'] );
				}
			)
		);
	}

	public function transients_get( $args ) {
		$name = sanitize_key( (string) $args['name'] );
		if ( $this->is_protected_option( $name ) || 0 === strpos( $name, 'omcp_' ) ) {
			return new WP_Error( 'protected_transient', __( 'Sensitive transients cannot be read via MCP.', 'open-mcp' ) );
		}
		return array(
			'name'  => $name,
			'value' => get_transient( $name ),
		);
	}

	public function transients_set( $args ) {
		if ( 0 === strpos( sanitize_key( (string) $args['name'] ), 'omcp_' ) ) {
			return new WP_Error( 'protected_transient', __( 'Open MCP internal transients cannot be modified.', 'open-mcp' ) );
		}
		$ok = set_transient( sanitize_key( (string) $args['name'] ), $args['value'], isset( $args['expiration'] ) ? absint( $args['expiration'] ) : 3600 );
		return array( 'saved' => (bool) $ok );
	}

	public function transients_delete( $args ) {
		if ( 0 === strpos( sanitize_key( (string) $args['name'] ), 'omcp_' ) ) {
			return new WP_Error( 'protected_transient', __( 'Open MCP internal transients cannot be modified.', 'open-mcp' ) );
		}
		return array( 'deleted' => (bool) delete_transient( sanitize_key( (string) $args['name'] ) ) );
	}

	public function transients_flush_expired() {
		if ( function_exists( 'delete_expired_transients' ) ) {
			delete_expired_transients( true );
		}
		return array( 'flushed' => true );
	}

	public function cron_list() {
		$crons = _get_cron_array();
		$out   = array();
		if ( is_array( $crons ) ) {
			foreach ( $crons as $timestamp => $hooks ) {
				foreach ( $hooks as $hook => $events ) {
					foreach ( $events as $data ) {
						$out[] = array(
							'hook'     => $hook,
							'next_run' => gmdate( 'Y-m-d H:i:s', $timestamp ),
							'schedule' => isset( $data['schedule'] ) ? $data['schedule'] : 'single',
						);
					}
				}
			}
		}
		return $out;
	}

	public function cron_schedule_single( $args ) {
		$ts = time() + max( 5, absint( $args['delay_seconds'] ) );
		$ok = wp_schedule_single_event( $ts, sanitize_key( (string) $args['hook'] ) );
		return array(
			'scheduled' => (bool) $ok,
			'timestamp' => $ts,
		);
	}

	public function cron_unschedule( $args ) {
		$count = wp_clear_scheduled_hook( sanitize_key( (string) $args['hook'] ) );
		return array( 'cleared' => $count );
	}

	public function db_list_tables() {
		global $wpdb;
		return $wpdb->get_col( 'SHOW TABLES' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public function db_describe_table( $args ) {
		global $wpdb;
		$table  = preg_replace( '/[^a-zA-Z0-9_]/', '', (string) $args['table'] );
		$tables = $wpdb->get_col( 'SHOW TABLES' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( ! in_array( $table, $tables, true ) ) {
			return new WP_Error( 'invalid_table', __( 'Table not found.', 'open-mcp' ) );
		}
		return $wpdb->get_results( $wpdb->prepare( 'DESCRIBE %i', $table ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Tables that hold credentials or plugin secrets and are never queryable via db_query_select.
	 *
	 * @return string[] Lower-case table names.
	 */
	private function denied_tables() {
		global $wpdb;
		$deny = array( $wpdb->users, $wpdb->usermeta, $wpdb->options, $wpdb->sitemeta ?? '', $wpdb->prefix . 'open_mcp_logs', $wpdb->prefix . 'open_mcp_edits', $wpdb->prefix . 'open_mcp_snapshots', $wpdb->prefix . 'open_mcp_workspaces' );
		return array_values( array_filter( array_map( 'strtolower', $deny ) ) );
	}

	/**
	 * Run a single read-only SELECT. Advanced tool: disabled unless an administrator enables advanced tools.
	 *
	 * @param array $args Arguments.
	 * @return array|WP_Error
	 */
	public function db_query_select( $args ) {
		global $wpdb;
		$sql = trim( (string) $args['sql'] );
		$sql = rtrim( $sql );

		if ( ! preg_match( '/^SELECT\s/i', $sql ) ) {
			return new WP_Error( 'read_only_sql', __( 'Only SELECT queries are permitted.', 'open-mcp' ) );
		}
		if ( strpos( $sql, ';' ) !== false || preg_match( '/(--|#|\/\*)/', $sql ) ) {
			return new WP_Error( 'multi_statement', __( 'Multiple statements and SQL comments are not permitted.', 'open-mcp' ) );
		}
		if ( preg_match( '/\b(INSERT|UPDATE|DELETE|DROP|ALTER|TRUNCATE|CREATE|REPLACE|GRANT|REVOKE|RENAME|HANDLER|LOCK|UNLOCK|CALL|INTO|OUTFILE|DUMPFILE|LOAD_FILE|SLEEP|BENCHMARK|GET_LOCK|RELEASE_LOCK|PASSWORD)\b/i', $sql ) ) {
			return new WP_Error( 'forbidden_sql', __( 'Write, file, locking, and timing keywords are not permitted.', 'open-mcp' ) );
		}
		if ( preg_match( '/\b(information_schema|performance_schema|mysql|sys)\s*\./i', $sql ) ) {
			return new WP_Error( 'forbidden_sql', __( 'System schemas cannot be queried.', 'open-mcp' ) );
		}
		$lower = strtolower( str_replace( '`', '', $sql ) );
		foreach ( $this->denied_tables() as $table ) {
			if ( preg_match( '/\b' . preg_quote( $table, '/' ) . '\b/', $lower ) ) {
				/* translators: %s: table name. */
				return new WP_Error( 'forbidden_table', sprintf( __( 'Table %s contains credentials or plugin secrets and cannot be queried. Use the users_* and options_* tools instead.', 'open-mcp' ), $table ) );
			}
		}

		$max   = 500;
		$limit = min( $max, max( 1, isset( $args['limit'] ) ? absint( $args['limit'] ) : 50 ) );
		if ( preg_match( '/\bLIMIT\s+(\d+)(\s*,\s*(\d+))?(\s+OFFSET\s+\d+)?\s*$/i', $sql, $m ) ) {
			$count = isset( $m[3] ) && '' !== $m[3] ? (int) $m[3] : (int) $m[1];
			if ( $count > $max ) {
				/* translators: %d: maximum rows. */
				return new WP_Error( 'limit_too_large', sprintf( __( 'LIMIT may not exceed %d rows.', 'open-mcp' ), $max ) );
			}
		} else {
			$sql .= ' LIMIT ' . $limit;
		}

		$wpdb->suppress_errors( true );
		$rows = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery -- Validated read-only SELECT from an administrator-enabled advanced tool.
		$wpdb->suppress_errors( false );
		if ( $wpdb->last_error ) {
			return new WP_Error( 'sql_error', $wpdb->last_error );
		}
		return array(
			'count' => count( (array) $rows ),
			'rows'  => (array) $rows,
		);
	}
}
