<?php
/**
 * Plugin Name:       Open MCP
 * Plugin URI:        https://hunterboone.com
 * Description:       Open-source Model Context Protocol (MCP) server for WordPress with 170+ modular tools, OAuth 2.1, a Web Editor approval & undo workflow, Workspace snapshots, and an interactive Playground.
 * Version:           2.5.2
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Hunter Boone
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       open-mcp
 * Domain Path:       /languages
 *
 * @package Open_MCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'OPEN_MCP_VERSION', '2.5.2' );
define( 'OPEN_MCP_FILE', __FILE__ );
define( 'OPEN_MCP_PATH', plugin_dir_path( __FILE__ ) );
define( 'OPEN_MCP_URL', plugin_dir_url( __FILE__ ) );
define( 'OPEN_MCP_NAMESPACE', 'open-mcp/v1' );

// Load core classes.
require_once OPEN_MCP_PATH . 'includes/class-open-mcp-core.php';
require_once OPEN_MCP_PATH . 'includes/class-open-mcp-oauth.php';
require_once OPEN_MCP_PATH . 'includes/class-open-mcp-server.php';
require_once OPEN_MCP_PATH . 'includes/class-open-mcp-rest.php';
require_once OPEN_MCP_PATH . 'admin/class-open-mcp-admin.php';

// Load Labs modules.
$open_mcp_module_files = array(
	'modules/class-open-mcp-module-content.php',
	'modules/class-open-mcp-module-editor.php',
	'modules/class-open-mcp-module-elementor.php',
	'modules/class-open-mcp-module-revslider.php',
	'modules/class-open-mcp-module-media.php',
	'modules/class-open-mcp-module-taxonomies.php',
	'modules/class-open-mcp-module-users.php',
	'modules/class-open-mcp-module-comments.php',
	'modules/class-open-mcp-module-menus-widgets.php',
	'modules/class-open-mcp-module-themes-plugins.php',
	'modules/class-open-mcp-module-settings-db.php',
	'modules/class-open-mcp-module-site-seo.php',
	'modules/class-open-mcp-module-workspace.php',
	'modules/class-open-mcp-module-playground.php',
);

foreach ( $open_mcp_module_files as $open_mcp_file ) {
	$open_mcp_full = OPEN_MCP_PATH . $open_mcp_file;
	if ( file_exists( $open_mcp_full ) ) {
		require_once $open_mcp_full;
	}
}

/**
 * Plugin activation hook: create tables and default settings.
 *
 * @param bool $network_wide Whether the plugin is being network-activated.
 */
function open_mcp_activate( $network_wide = false ) {
	Open_MCP_Core::activate( $network_wide );
}
register_activation_hook( __FILE__, 'open_mcp_activate' );

/**
 * Plugin deactivation hook.
 */
function open_mcp_deactivate() {
	wp_clear_scheduled_hook( Open_MCP_Core::CRON_HOOK );
}
register_deactivation_hook( __FILE__, 'open_mcp_deactivate' );

/**
 * Initialize plugin on plugins_loaded.
 */
function open_mcp_bootstrap() {
	Open_MCP_Core::instance()->boot();
}
add_action( 'plugins_loaded', 'open_mcp_bootstrap' );
