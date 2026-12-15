<?php
/**
 * Labs Module: Themes, Templates, Custom CSS & Plugins (12 tools)
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Open_MCP_Module_Themes_Plugins {

	/** @var Open_MCP_Core */
	private $core;

	public function __construct( Open_MCP_Core $core ) {
		$this->core = $core;
	}

	public function register() {
		$this->core->register_module(
			'themes_plugins',
			array(
				'name'        => 'Themes, Templates & Plugins',
				'description' => 'Inspect themes, FSE block templates, global styles, custom CSS, shortcodes, and manage plugins.',
				'category'    => 'Appearance',
				'instance'    => $this,
			)
		);

		$tools = array(
			array(
				'name'        => 'themes_list',
				'description' => 'List all installed WordPress themes.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => new stdClass(),
				),
				'callback'    => array( $this, 'themes_list' ),
			),
			array(
				'name'        => 'themes_get_active',
				'description' => 'Get details of the currently active theme (and parent theme if child theme).',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => new stdClass(),
				),
				'callback'    => array( $this, 'themes_get_active' ),
			),
			array(
				'name'        => 'themes_get_templates',
				'description' => 'List Full Site Editing (FSE) block templates.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => new stdClass(),
				),
				'callback'    => array( $this, 'get_templates' ),
			),
			array(
				'name'        => 'themes_get_template_parts',
				'description' => 'List Full Site Editing (FSE) block template parts (header, footer, etc.).',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => new stdClass(),
				),
				'callback'    => array( $this, 'get_template_parts' ),
			),
			array(
				'name'        => 'themes_get_global_styles',
				'description' => 'Get theme.json / Global Styles settings and color/typography presets.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => new stdClass(),
				),
				'callback'    => array( $this, 'get_global_styles' ),
			),
			array(
				'name'        => 'themes_get_custom_css',
				'description' => 'Read the active theme Additional CSS (Customizer custom CSS).',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => new stdClass(),
				),
				'callback'    => array( $this, 'get_custom_css' ),
			),
			array(
				'name'        => 'themes_update_custom_css',
				'description' => 'Update or append to the active theme Additional CSS.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'css' ),
					'properties' => array(
						'css'    => array( 'type' => 'string' ),
						'append' => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
				),
				'callback'    => array( $this, 'update_custom_css' ),
			),
			array(
				'name'        => 'plugins_list',
				'description' => 'List all installed plugins and their active status.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => new stdClass(),
				),
				'callback'    => array( $this, 'plugins_list' ),
			),
			array(
				'name'        => 'plugins_get_info',
				'description' => 'Get metadata for a specific plugin file (e.g. akismet/akismet.php).',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'plugin_file' ),
					'properties' => array( 'plugin_file' => array( 'type' => 'string' ) ),
				),
				'callback'    => array( $this, 'plugins_get_info' ),
			),
			array(
				'name'        => 'plugins_activate',
				'description' => 'Activate an installed plugin by plugin_file path.',
				'read_only'   => false,
				'dangerous'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'plugin_file' ),
					'properties' => array( 'plugin_file' => array( 'type' => 'string' ) ),
				),
				'callback'    => array( $this, 'plugins_activate' ),
			),
			array(
				'name'        => 'plugins_deactivate',
				'description' => 'Deactivate an active plugin (cannot deactivate Open MCP itself).',
				'read_only'   => false,
				'dangerous'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'plugin_file' ),
					'properties' => array( 'plugin_file' => array( 'type' => 'string' ) ),
				),
				'callback'    => array( $this, 'plugins_deactivate' ),
			),
			array(
				'name'        => 'shortcodes_list',
				'description' => 'List all registered WordPress shortcode tags.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => new stdClass(),
				),
				'callback'    => array( $this, 'shortcodes_list' ),
			),
		);

		foreach ( $tools as $tool ) {
			$tool['module'] = 'themes_plugins';
			$this->core->register_tool( $tool );
		}
	}

	public function themes_list() {
		$active = get_stylesheet();
		$out    = array();
		foreach ( wp_get_themes() as $slug => $theme ) {
			$out[] = array(
				'stylesheet' => $slug,
				'name'       => $theme->get( 'Name' ),
				'version'    => $theme->get( 'Version' ),
				'is_block'   => method_exists( $theme, 'is_block_theme' ) ? $theme->is_block_theme() : false,
				'active'     => ( $slug === $active ),
			);
		}
		return $out;
	}

	public function themes_get_active() {
		$t = wp_get_theme();
		return array(
			'name'       => $t->get( 'Name' ),
			'stylesheet' => $t->get_stylesheet(),
			'template'   => $t->get_template(),
			'version'    => $t->get( 'Version' ),
			'is_block'   => method_exists( $t, 'is_block_theme' ) ? $t->is_block_theme() : false,
		);
	}

	public function get_templates() {
		if ( ! function_exists( 'get_block_templates' ) ) {
			return array();
		}
		return array_map(
			function ( $tpl ) {
				return array(
					'id'    => $tpl->id,
					'slug'  => $tpl->slug,
					'title' => $tpl->title,
					'type'  => $tpl->type,
				);
			},
			get_block_templates( array(), 'wp_template' )
		);
	}

	public function get_template_parts() {
		if ( ! function_exists( 'get_block_templates' ) ) {
			return array();
		}
		return array_map(
			function ( $tpl ) {
				return array(
					'id'    => $tpl->id,
					'slug'  => $tpl->slug,
					'title' => $tpl->title,
					'area'  => isset( $tpl->area ) ? $tpl->area : '',
				);
			},
			get_block_templates( array(), 'wp_template_part' )
		);
	}

	public function get_global_styles() {
		if ( ! function_exists( 'wp_get_global_settings' ) ) {
			return array( 'supported' => false );
		}
		return array(
			'settings' => wp_get_global_settings(),
			'styles'   => function_exists( 'wp_get_global_styles' ) ? wp_get_global_styles() : array(),
		);
	}

	public function get_custom_css() {
		return array( 'css' => wp_get_custom_css() );
	}

	public function update_custom_css( $args ) {
		$css = (string) $args['css'];
		// Same rule the Customizer applies: CSS must not contain markup.
		if ( preg_match( '#</?\w+#', $css ) ) {
			return new WP_Error( 'illegal_markup', __( 'Markup is not allowed in CSS.', 'open-mcp' ) );
		}
		if ( ! empty( $args['append'] ) ) {
			$css = trim( wp_get_custom_css() ) . "\n\n" . $css;
		}
		$res = wp_update_custom_css_post( $css );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return array(
			'updated' => true,
			'post_id' => $res->ID,
		);
	}

	public function plugins_list() {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$all    = get_plugins();
		$active = (array) get_option( 'active_plugins', array() );
		$out    = array();
		foreach ( $all as $file => $data ) {
			$out[] = array(
				'file'    => $file,
				'name'    => $data['Name'],
				'version' => $data['Version'],
				'active'  => in_array( $file, $active, true ),
			);
		}
		return $out;
	}

	public function plugins_get_info( $args ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$all  = get_plugins();
		$file = (string) $args['plugin_file'];
		if ( ! isset( $all[ $file ] ) ) {
			return new WP_Error( 'not_found', 'Plugin not found.' );
		}
		return $all[ $file ];
	}

	public function plugins_activate( $args ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$res = activate_plugin( (string) $args['plugin_file'] );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return array(
			'activated'   => true,
			'plugin_file' => (string) $args['plugin_file'],
		);
	}

	public function plugins_deactivate( $args ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$file = (string) $args['plugin_file'];
		if ( plugin_basename( OPEN_MCP_FILE ) === $file ) {
			return new WP_Error( 'protected', 'Cannot deactivate Open MCP via MCP.' );
		}
		if ( 0 !== validate_file( $file ) || ! is_plugin_active( $file ) ) {
			return new WP_Error( 'not_found', 'That plugin is not active.' );
		}
		deactivate_plugins( $file );
		return array(
			'deactivated' => true,
			'plugin_file' => $file,
		);
	}

	public function shortcodes_list() {
		global $shortcode_tags;
		return is_array( $shortcode_tags ) ? array_keys( $shortcode_tags ) : array();
	}
}
