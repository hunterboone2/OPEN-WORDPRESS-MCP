<?php
/**
 * Labs Module: Menus, Navigation & Sidebars (10 tools)
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Open_MCP_Module_Menus_Widgets {

	/** @var Open_MCP_Core */
	private $core;

	public function __construct( Open_MCP_Core $core ) {
		$this->core = $core;
	}

	public function register() {
		$this->core->register_module(
			'menus_widgets',
			array(
				'name'        => 'Menus & Widgets',
				'description' => 'Manage classic navigation menus, menu items, theme menu locations, and registered sidebars/widgets.',
				'category'    => 'Appearance',
				'instance'    => $this,
			)
		);

		$tools = array(
			array(
				'name'        => 'menus_list',
				'description' => 'List all navigation menus.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => new stdClass(),
				),
				'callback'    => array( $this, 'menus_list' ),
			),
			array(
				'name'        => 'menus_get_items',
				'description' => 'Get all items in a navigation menu by menu ID or name.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'menu' ),
					'properties' => array( 'menu' => array( 'type' => 'string' ) ),
				),
				'callback'    => array( $this, 'menus_get_items' ),
			),
			array(
				'name'        => 'menus_create',
				'description' => 'Create a new navigation menu.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'name' ),
					'properties' => array( 'name' => array( 'type' => 'string' ) ),
				),
				'callback'    => array( $this, 'menus_create' ),
			),
			array(
				'name'        => 'menus_delete',
				'description' => 'Delete a navigation menu by ID or name.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'menu' ),
					'properties' => array( 'menu' => array( 'type' => 'string' ) ),
				),
				'callback'    => array( $this, 'menus_delete' ),
			),
			array(
				'name'        => 'menus_add_item',
				'description' => 'Add a custom link or page/post item to a navigation menu.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'menu_id', 'title' ),
					'properties' => array(
						'menu_id'   => array( 'type' => 'integer' ),
						'title'     => array( 'type' => 'string' ),
						'url'       => array( 'type' => 'string' ),
						'object_id' => array( 'type' => 'integer' ),
						'parent_id' => array(
							'type'    => 'integer',
							'default' => 0,
						),
					),
				),
				'callback'    => array( $this, 'menus_add_item' ),
			),
			array(
				'name'        => 'menus_update_item',
				'description' => 'Update an existing menu item title, URL, or position.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'menu_id', 'item_id' ),
					'properties' => array(
						'menu_id'  => array( 'type' => 'integer' ),
						'item_id'  => array( 'type' => 'integer' ),
						'title'    => array( 'type' => 'string' ),
						'url'      => array( 'type' => 'string' ),
						'position' => array( 'type' => 'integer' ),
					),
				),
				'callback'    => array( $this, 'menus_update_item' ),
			),
			array(
				'name'        => 'menus_delete_item',
				'description' => 'Delete a single menu item post by item_id.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'item_id' ),
					'properties' => array( 'item_id' => array( 'type' => 'integer' ) ),
				),
				'callback'    => array( $this, 'menus_delete_item' ),
			),
			array(
				'name'        => 'menus_list_locations',
				'description' => 'List theme menu locations and which menu IDs are assigned.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => new stdClass(),
				),
				'callback'    => array( $this, 'menus_list_locations' ),
			),
			array(
				'name'        => 'widgets_list_sidebars',
				'description' => 'List registered widget sidebars and active widgets.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => new stdClass(),
				),
				'callback'    => array( $this, 'list_sidebars' ),
			),
			array(
				'name'        => 'widgets_list_registered',
				'description' => 'List all registered widget types.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => new stdClass(),
				),
				'callback'    => array( $this, 'list_widgets' ),
			),
		);

		foreach ( $tools as $tool ) {
			$tool['module'] = 'menus_widgets';
			$this->core->register_tool( $tool );
		}
	}

	public function menus_list() {
		return array_map(
			function ( $m ) {
				return array(
					'term_id' => $m->term_id,
					'name'    => $m->name,
					'slug'    => $m->slug,
					'count'   => $m->count,
				);
			},
			wp_get_nav_menus()
		);
	}

	public function menus_get_items( $args ) {
		$items = wp_get_nav_menu_items( $args['menu'] );
		if ( ! is_array( $items ) ) {
			return array();
		}
		return array_map(
			function ( $i ) {
				return array(
					'id'        => (int) $i->ID,
					'title'     => $i->title,
					'url'       => $i->url,
					'parent_id' => (int) $i->menu_item_parent,
					'order'     => (int) $i->menu_order,
					'object'    => $i->object,
				);
			},
			$items
		);
	}

	public function menus_create( $args ) {
		$id = wp_create_nav_menu( sanitize_text_field( (string) $args['name'] ) );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		return array( 'menu_id' => $id );
	}

	public function menus_delete( $args ) {
		return array( 'deleted' => (bool) wp_delete_nav_menu( $args['menu'] ) );
	}

	public function menus_add_item( $args ) {
		$data = array(
			'menu-item-title'     => sanitize_text_field( (string) $args['title'] ),
			'menu-item-status'    => 'publish',
			'menu-item-parent-id' => isset( $args['parent_id'] ) ? absint( $args['parent_id'] ) : 0,
		);
		if ( ! empty( $args['object_id'] ) ) {
			$post = get_post( absint( $args['object_id'] ) );
			if ( $post ) {
				$data['menu-item-object-id'] = $post->ID;
				$data['menu-item-object']    = $post->post_type;
				$data['menu-item-type']      = 'post_type';
			}
		} else {
			$data['menu-item-url']  = ! empty( $args['url'] ) ? esc_url_raw( (string) $args['url'] ) : '#';
			$data['menu-item-type'] = 'custom';
		}
		if ( ! wp_get_nav_menu_object( absint( $args['menu_id'] ) ) ) {
			return new WP_Error( 'not_found', 'Menu not found.' );
		}
		$id = wp_update_nav_menu_item( absint( $args['menu_id'] ), 0, wp_slash( $data ) );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		return array( 'item_id' => $id );
	}

	public function menus_update_item( $args ) {
		$item = get_post( absint( $args['item_id'] ) );
		if ( ! $item || 'nav_menu_item' !== $item->post_type ) {
			return new WP_Error( 'not_found', 'Menu item not found.' );
		}
		// wp_update_nav_menu_item() resets every field that is not passed (a page link would silently become an
		// empty custom link), so start from the item's current values and overlay the requested changes.
		$current = wp_setup_nav_menu_item( $item );
		$data    = array(
			'menu-item-db-id'       => $item->ID,
			'menu-item-object-id'   => $current->object_id,
			'menu-item-object'      => $current->object,
			'menu-item-parent-id'   => $current->menu_item_parent,
			'menu-item-position'    => $item->menu_order,
			'menu-item-type'        => $current->type,
			'menu-item-title'       => $current->post_title,
			'menu-item-url'         => $current->url,
			'menu-item-description' => $current->description,
			'menu-item-attr-title'  => $current->attr_title,
			'menu-item-target'      => $current->target,
			'menu-item-classes'     => implode( ' ', (array) $current->classes ),
			'menu-item-xfn'         => $current->xfn,
			'menu-item-status'      => 'publish',
		);
		if ( isset( $args['title'] ) ) {
			$data['menu-item-title'] = sanitize_text_field( (string) $args['title'] );
		}
		if ( isset( $args['url'] ) ) {
			$data['menu-item-url'] = esc_url_raw( (string) $args['url'] );
		}
		if ( isset( $args['position'] ) ) {
			$data['menu-item-position'] = absint( $args['position'] );
		}
		$id = wp_update_nav_menu_item( absint( $args['menu_id'] ), absint( $args['item_id'] ), wp_slash( $data ) );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		return array(
			'updated' => true,
			'item_id' => $id,
		);
	}

	public function menus_delete_item( $args ) {
		// wp_delete_post() deletes anything; make sure this ID is a menu item and not a page.
		$item = get_post( absint( $args['item_id'] ) );
		if ( ! $item || 'nav_menu_item' !== $item->post_type ) {
			return new WP_Error( 'not_found', 'Menu item not found.' );
		}
		return array( 'deleted' => (bool) wp_delete_post( $item->ID, true ) );
	}

	public function menus_list_locations() {
		return array(
			'registered' => get_registered_nav_menus(),
			'assigned'   => get_nav_menu_locations(),
		);
	}

	public function list_sidebars() {
		global $wp_registered_sidebars;
		return array(
			'sidebars' => is_array( $wp_registered_sidebars ) ? array_values( $wp_registered_sidebars ) : array(),
			'active'   => $this->sidebars_widgets(),
		);
	}

	/**
	 * Widget IDs per sidebar, read from the sidebars_widgets option
	 * (wp_get_sidebars_widgets() is marked private in core).
	 *
	 * @return array
	 */
	private function sidebars_widgets() {
		$sidebars = get_option( 'sidebars_widgets', array() );
		if ( ! is_array( $sidebars ) ) {
			return array();
		}
		unset( $sidebars['array_version'] );
		return $sidebars;
	}

	public function list_widgets() {
		global $wp_widget_factory;
		$out = array();
		if ( isset( $wp_widget_factory->widgets ) && is_array( $wp_widget_factory->widgets ) ) {
			foreach ( $wp_widget_factory->widgets as $class => $w ) {
				$out[] = array(
					'class' => $class,
					'id'    => $w->id_base,
					'name'  => $w->name,
				);
			}
		}
		return $out;
	}
}
