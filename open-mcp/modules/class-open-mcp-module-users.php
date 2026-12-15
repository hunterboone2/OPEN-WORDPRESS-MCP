<?php
/**
 * Labs Module: Users & Roles (10 tools)
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Open_MCP_Module_Users {

	/** @var Open_MCP_Core */
	private $core;

	public function __construct( Open_MCP_Core $core ) {
		$this->core = $core;
	}

	public function register() {
		$this->core->register_module(
			'users',
			array(
				'name'        => 'Users & Roles',
				'description' => 'List, create, update users, inspect roles and capabilities, and manage user metadata.',
				'category'    => 'Admin',
				'instance'    => $this,
			)
		);

		$tools = array(
			array(
				'name'        => 'users_list',
				'description' => 'List WordPress users with optional role and search filters.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'role'   => array( 'type' => 'string' ),
						'search' => array( 'type' => 'string' ),
						'number' => array(
							'type'    => 'integer',
							'default' => 30,
						),
					),
				),
				'callback'    => array( $this, 'users_list' ),
			),
			array(
				'name'        => 'users_get',
				'description' => 'Get profile details for a user by ID, login, or email.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'user_id' => array( 'type' => 'integer' ),
						'email'   => array( 'type' => 'string' ),
						'login'   => array( 'type' => 'string' ),
					),
				),
				'callback'    => array( $this, 'users_get' ),
			),
			array(
				'name'        => 'users_create',
				'description' => 'Create a new WordPress user.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'username', 'email' ),
					'properties' => array(
						'username'     => array( 'type' => 'string' ),
						'email'        => array( 'type' => 'string' ),
						'password'     => array( 'type' => 'string' ),
						'role'         => array(
							'type'    => 'string',
							'default' => 'subscriber',
						),
						'display_name' => array( 'type' => 'string' ),
					),
				),
				'callback'    => array( $this, 'users_create' ),
			),
			array(
				'name'        => 'users_update',
				'description' => 'Update an existing user profile or role.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'user_id' ),
					'properties' => array(
						'user_id'      => array( 'type' => 'integer' ),
						'display_name' => array( 'type' => 'string' ),
						'email'        => array( 'type' => 'string' ),
						'role'         => array( 'type' => 'string' ),
						'description'  => array( 'type' => 'string' ),
					),
				),
				'callback'    => array( $this, 'users_update' ),
			),
			array(
				'name'        => 'users_delete',
				'description' => 'Delete a WordPress user and optionally reassign their posts.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'user_id' ),
					'properties' => array(
						'user_id'  => array( 'type' => 'integer' ),
						'reassign' => array( 'type' => 'integer' ),
					),
				),
				'callback'    => array( $this, 'users_delete' ),
			),
			array(
				'name'        => 'users_list_roles',
				'description' => 'List all registered WordPress roles and their names.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => new stdClass(),
				),
				'callback'    => array( $this, 'list_roles' ),
			),
			array(
				'name'        => 'users_get_capabilities',
				'description' => 'List all granted capabilities for a specific user ID.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'user_id' ),
					'properties' => array( 'user_id' => array( 'type' => 'integer' ) ),
				),
				'callback'    => array( $this, 'get_capabilities' ),
			),
			array(
				'name'        => 'users_get_meta',
				'description' => 'Get a user meta key (sensitive auth keys are excluded).',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'user_id', 'key' ),
					'properties' => array(
						'user_id' => array( 'type' => 'integer' ),
						'key'     => array( 'type' => 'string' ),
					),
				),
				'callback'    => array( $this, 'get_meta' ),
			),
			array(
				'name'        => 'users_set_meta',
				'description' => 'Set a non-sensitive user meta value.',
				'read_only'   => false,
				'dangerous'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'user_id', 'key', 'value' ),
					'properties' => array(
						'user_id' => array( 'type' => 'integer' ),
						'key'     => array( 'type' => 'string' ),
						'value'   => array( 'type' => 'string' ),
					),
				),
				'callback'    => array( $this, 'set_meta' ),
			),
			array(
				'name'        => 'users_count',
				'description' => 'Return total user counts broken down by role.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => new stdClass(),
				),
				'callback'    => array( $this, 'users_count' ),
			),
		);

		foreach ( $tools as $tool ) {
			$tool['module'] = 'users';
			$this->core->register_tool( $tool );
		}
	}

	private function format_user( $u ) {
		return array(
			'id'           => $u->ID,
			'login'        => $u->user_login,
			'email'        => $u->user_email,
			'display_name' => $u->display_name,
			'roles'        => $u->roles,
			'registered'   => $u->user_registered,
		);
	}

	public function users_list( $args ) {
		$q = array(
			'number' => min( 100, max( 1, isset( $args['number'] ) ? absint( $args['number'] ) : 30 ) ),
		);
		if ( ! empty( $args['role'] ) ) {
			$q['role'] = sanitize_key( $args['role'] );
		}
		if ( ! empty( $args['search'] ) ) {
			$q['search'] = '*' . sanitize_text_field( $args['search'] ) . '*';
		}
		return array_map( array( $this, 'format_user' ), get_users( $q ) );
	}

	public function users_get( $args ) {
		$u = false;
		if ( ! empty( $args['user_id'] ) ) {
			$u = get_user_by( 'id', absint( $args['user_id'] ) );
		} elseif ( ! empty( $args['email'] ) ) {
			$u = get_user_by( 'email', sanitize_email( $args['email'] ) );
		} elseif ( ! empty( $args['login'] ) ) {
			$u = get_user_by( 'login', sanitize_user( $args['login'] ) );
		}
		if ( ! $u ) {
			return new WP_Error( 'not_found', 'User not found.' );
		}
		return $this->format_user( $u );
	}

	public function users_create( $args ) {
		$pass = ! empty( $args['password'] ) ? (string) $args['password'] : wp_generate_password( 20, true, false );
		$id   = wp_insert_user(
			array(
				'user_login'   => sanitize_user( (string) $args['username'] ),
				'user_email'   => sanitize_email( (string) $args['email'] ),
				'user_pass'    => $pass,
				'role'         => ! empty( $args['role'] ) ? sanitize_key( $args['role'] ) : 'subscriber',
				'display_name' => ! empty( $args['display_name'] ) ? sanitize_text_field( $args['display_name'] ) : '',
			)
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		return array( 'user_id' => $id );
	}

	public function users_update( $args ) {
		$data = array( 'ID' => absint( $args['user_id'] ) );
		if ( isset( $args['display_name'] ) ) {
			$data['display_name'] = sanitize_text_field( $args['display_name'] );
		}
		if ( isset( $args['email'] ) ) {
			$data['user_email'] = sanitize_email( $args['email'] );
		}
		if ( isset( $args['role'] ) ) {
			$data['role'] = sanitize_key( $args['role'] );
		}
		if ( isset( $args['description'] ) ) {
			$data['description'] = sanitize_textarea_field( $args['description'] );
		}
		$res = wp_update_user( $data );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return array(
			'updated' => true,
			'user_id' => $res,
		);
	}

	public function users_delete( $args ) {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		$reassign = ! empty( $args['reassign'] ) ? absint( $args['reassign'] ) : null;
		$ok       = wp_delete_user( absint( $args['user_id'] ), $reassign );
		return array( 'deleted' => (bool) $ok );
	}

	public function list_roles() {
		$wp_roles = wp_roles();
		return $wp_roles->get_names();
	}

	public function get_capabilities( $args ) {
		$u = get_user_by( 'id', absint( $args['user_id'] ) );
		if ( ! $u ) {
			return new WP_Error( 'not_found', 'User not found.' );
		}
		return array_keys( array_filter( $u->allcaps ) );
	}

	public function get_meta( $args ) {
		$key = sanitize_text_field( (string) $args['key'] );
		if ( stripos( $key, 'token' ) !== false || stripos( $key, 'password' ) !== false || stripos( $key, 'session' ) !== false ) {
			return new WP_Error( 'restricted_key', 'Sensitive user meta keys cannot be read via MCP.' );
		}
		return array( 'value' => get_user_meta( absint( $args['user_id'] ), $key, true ) );
	}

	public function set_meta( $args ) {
		$key = sanitize_text_field( (string) $args['key'] );
		if ( stripos( $key, 'capabilities' ) !== false || stripos( $key, 'session' ) !== false || stripos( $key, 'password' ) !== false ) {
			return new WP_Error( 'restricted_key', 'Restricted user meta key.' );
		}
		update_user_meta( absint( $args['user_id'] ), $key, wp_slash( $args['value'] ) );
		return array( 'updated' => true );
	}

	public function users_count() {
		return count_users();
	}
}
