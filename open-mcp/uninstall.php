<?php
/**
 * Open MCP uninstall: remove custom tables, options, transients, and scheduled events.
 *
 * Runs only when the plugin is deleted from the Plugins screen.
 *
 * @package Open_MCP
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove Open MCP data for the current site.
 */
function open_mcp_uninstall_site() {
	global $wpdb;

	$tables = array( 'open_mcp_logs', 'open_mcp_edits', 'open_mcp_workspaces', 'open_mcp_snapshots', 'open_mcp_usage' );
	foreach ( $tables as $table ) {
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	$options = array(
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
	foreach ( $options as $option ) {
		delete_option( $option );
	}

	// OAuth authorization codes and registration rate-limit counters.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( '_transient_omcp_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_omcp_' ) . '%'
		)
	);

	wp_clear_scheduled_hook( 'open_mcp_daily_cleanup' );
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $open_mcp_site_id ) {
		switch_to_blog( $open_mcp_site_id );
		open_mcp_uninstall_site();
		restore_current_blog();
	}
} else {
	open_mcp_uninstall_site();
}
