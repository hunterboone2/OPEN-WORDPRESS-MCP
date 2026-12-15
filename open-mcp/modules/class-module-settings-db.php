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
						'limit'   => array( 'type' => 'integer', 'default' => 30 ),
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
						'expiration' => array( 'type' => 'integer', 'default' => 3600 ),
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
				'inputSchema' => array( 'type' => 'object', 'properties' => new stdClass() ),
				'callback'    => array( $this, 'transients_flush_expired' ),
			),
			array(
				'name'        => 'cron_list',
				'description' => 'List scheduled WP-Cron events and their next run timestamps.',
				'read_only'   => true,
				'inputSchema' => array( 'type' => 'object', 'properties' => new stdClass() ),
				'callback'    => array( $this, 'cron_list' ),
			),
			array(
				'name'        => 'cron_schedule_single',
				'description' => 'Schedule a one-time WP-Cron hook.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'hook', 'delay_seconds' ),
					'properties' => array(
						'hook'          => array( 'type' => 'string' ),
						'delay_seconds' => array( 'type' => 'integer', 'default' => 60 ),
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
				'inputSchema' => array( 'type' => 'object', 'properties' => new stdClass() ),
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
				'description' => 'Run a strictly read-only SQL SELECT query (max 100 rows; write statements blocked).',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'sql' ),
					'properties' => array(
						'sql'   => array( 'type' => 'string' ),
						'limit' => array( 'type' => 'integer', 'default' => 50 ),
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

	private function is_protected_option( $name ) {
		$lower = strtolower( (string) $name );
		foreach ( array( 'open_mcp_settings', 'open_mcp_clients', 'open_mcp_models', 'open_mcp_oauth_static', 'open_mcp_oauth_clients', 'open_mcp_oauth_tokens', 'open_mcp_connections', 'auth_key', 'secure_auth', 'logged_in_key', 'nonce_key', 'password', 'secret', 'api_key', 'token' ) as $bad ) {
			if ( strpos( $lower, $bad ) !== false ) {
				return true;
			}
		}
		return false;
	}

	public function options_get( $args ) {
		$opt = sanitize_text_field( (string) $args['option'] );
		if ( $this->is_protected_option( $opt ) ) {
			return new WP_Error( 'protected_option', 'Sensitive options cannot be read via MCP.' );
		}
		return array( 'option' => $opt, 'value' => get_option( $opt, null ) );
	}

	public function options_set( $args ) {
		$opt = sanitize_text_field( (string) $args['option'] );
		if ( $this->is_protected_option( $opt ) || in_array( $opt, array( 'siteurl', 'home', 'active_plugins', 'users_can_register', 'default_role' ), true ) ) {
			return new WP_Error( 'protected_option', 'This option is protected from direct MCP modification.' );
		}
		update_option( $opt, $args['value'] );
		return array( 'updated' => true, 'option' => $opt );
	}

	public function options_delete( $args ) {
		$opt = sanitize_text_field( (string) $args['option'] );
		if ( $this->is_protected_option( $opt ) ) {
			return new WP_Error( 'protected_option', 'Protected option cannot be deleted.' );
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
		return array( 'name' => (string) $args['name'], 'value' => get_transient( sanitize_key( $args['name'] ) ) );
	}

	public function transients_set( $args ) {
		$ok = set_transient( sanitize_key( (string) $args['name'] ), $args['value'], isset( $args['expiration'] ) ? absint( $args['expiration'] ) : 3600 );
		return array( 'saved' => (bool) $ok );
	}

	public function transients_delete( $args ) {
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
							'hook'      => $hook,
							'next_run'  => gmdate( 'Y-m-d H:i:s', $timestamp ),
							'schedule'  => isset( $data['schedule'] ) ? $data['schedule'] : 'single',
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
		return array( 'scheduled' => (bool) $ok, 'timestamp' => $ts );
	}

	public function cron_unschedule( $args ) {
		$count = wp_clear_scheduled_hook( sanitize_key( (string) $args['hook'] ) );
		return array( 'cleared' => $count );
	}

	public function db_list_tables() {
		global $wpdb;
		return $wpdb->get_col( 'SHOW TABLES' );
	}

	public function db_describe_table( $args ) {
		global $wpdb;
		$table  = preg_replace( '/[^a-zA-Z0-9_]/', '', (string) $args['table'] );
		$tables = $wpdb->get_col( 'SHOW TABLES' );
		if ( ! in_array( $table, $tables, true ) ) {
			return new WP_Error( 'invalid_table', 'Table not found.' );
		}
		return $wpdb->get_results( "DESCRIBE `{$table}`", ARRAY_A );
	}

	public function db_query_select( $args ) {
		global $wpdb;
		$sql = trim( (string) $args['sql'] );
		if ( stripos( $sql, 'SELECT ' ) !== 0 ) {
			return new WP_Error( 'read_only_sql', 'Only SELECT queries are permitted.' );
		}
		if ( preg_match( '/\b(INSERT|UPDATE|DELETE|DROP|ALTER|TRUNCATE|CREATE|REPLACE|GRANT|REVOKE|INTO\s+OUTFILE)\b/i', $sql ) ) {
			return new WP_Error( 'forbidden_sql', 'Write or DDL SQL keywords are not permitted.' );
		}
		if ( strpos( $sql, ';' ) !== false ) {
			return new WP_Error( 'multi_statement', 'Multiple SQL statements are not permitted.' );
		}
		if ( stripos( $sql, ' LIMIT ' ) === false ) {
			$limit = min( 100, max( 1, isset( $args['limit'] ) ? absint( $args['limit'] ) : 50 ) );
			$sql  .= ' LIMIT ' . $limit;
		}
		$rows = $wpdb->get_results( $sql, ARRAY_A );
		if ( $wpdb->last_error ) {
			return new WP_Error( 'sql_error', $wpdb->last_error );
		}
		return array( 'count' => count( $rows ), 'rows' => $rows );
	}
}
