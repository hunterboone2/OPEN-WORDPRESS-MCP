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
				'description' => 'Create a new WordPress user. Creating an account with an administrator-level role needs "Advanced (dangerous) tools" enabled.',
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
				'description' => 'Update an existing user profile or role. Changing an administrator, or granting an administrator-level role, needs "Advanced (dangerous) tools" enabled.',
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
				'description' => 'Delete a WordPress user and optionally reassign their posts. The account this connection runs as can never be deleted; deleting an administrator needs "Advanced (dangerous) tools" enabled.',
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

	/**
	 * Capabilities that make an account able to take over the site.
	 */
	const PRIVILEGED_CAPS = array( 'manage_options', 'edit_users', 'promote_users', 'create_users', 'delete_users', 'activate_plugins', 'install_plugins', 'edit_plugins', 'edit_themes', 'switch_themes', 'manage_network' );

	/**
	 * Whether a role can take over the site.
	 *
	 * @param string $role Role slug.
	 * @return bool
	 */
	private function is_privileged_role( $role ) {
		$obj = get_role( $role );
		if ( ! $obj ) {
			return false;
		}
		foreach ( self::PRIVILEGED_CAPS as $cap ) {
			if ( ! empty( $obj->capabilities[ $cap ] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a user can take over the site.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	private function is_privileged_user( $user_id ) {
		if ( is_multisite() && is_super_admin( $user_id ) ) {
			return true;
		}
		foreach ( self::PRIVILEGED_CAPS as $cap ) {
			if ( user_can( $user_id, $cap ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Error returned when a privilege-changing request arrives while advanced tools are off.
	 *
	 * A token that can mint or hijack an administrator account keeps its access after the token is revoked,
	 * so these changes sit behind the same switch as the other advanced tools.
	 *
	 * @return WP_Error
	 */
	private function privileged_change_error() {
		return new WP_Error( 'open_mcp_dangerous_disabled', __( 'Creating, changing, or deleting administrator-level accounts is an advanced action. An administrator can enable "Advanced (dangerous) tools" in Open MCP settings.', 'open-mcp' ) );
	}

	/**
	 * User meta keys that hold credentials, sessions, 2FA secrets or roles.
	 *
	 * @param string $key Meta key.
	 * @return bool
	 */
	private function is_sensitive_meta_key( $key ) {
		return (bool) preg_match( '/pass|token|session|secret|capabilities|user_level|two[_-]?factor|2fa|totp|otp|backup_codes|recovery|api[_-]?key|(^|_)key$|private|credential|nonce|hash|auth(?!or)|activation|oauth|license/i', (string) $key );
	}

	public function users_create( $args ) {
		$role = ! empty( $args['role'] ) ? sanitize_key( $args['role'] ) : 'subscriber';
		if ( ! get_role( $role ) ) {
			return new WP_Error( 'invalid_role', __( 'That role does not exist. Use users_list_roles to see the available roles.', 'open-mcp' ) );
		}
		if ( $this->is_privileged_role( $role ) && ! $this->core->dangerous_tools_enabled() ) {
			return $this->privileged_change_error();
		}
		$pass = ! empty( $args['password'] ) ? (string) $args['password'] : wp_generate_password( 20, true, false );
		$id   = wp_insert_user(
			array(
				'user_login'   => sanitize_user( (string) $args['username'] ),
				'user_email'   => sanitize_email( (string) $args['email'] ),
				'user_pass'    => $pass,
				'role'         => $role,
				'display_name' => ! empty( $args['display_name'] ) ? sanitize_text_field( $args['display_name'] ) : '',
			)
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		return array( 'user_id' => $id );
	}

	public function users_update( $args ) {
		$user_id = absint( $args['user_id'] );
		if ( ! get_userdata( $user_id ) ) {
			return new WP_Error( 'not_found', 'User not found.' );
		}
		if ( isset( $args['role'] ) && ! get_role( sanitize_key( $args['role'] ) ) ) {
			return new WP_Error( 'invalid_role', __( 'That role does not exist. Use users_list_roles to see the available roles.', 'open-mcp' ) );
		}
		// Changing an administrator's e-mail is enough to take the account over with a password reset.
		$touches_privilege = ( isset( $args['role'] ) && $this->is_privileged_role( sanitize_key( $args['role'] ) ) )
			|| ( ( isset( $args['role'] ) || isset( $args['email'] ) ) && $this->is_privileged_user( $user_id ) );
		if ( $touches_privilege && ! $this->core->dangerous_tools_enabled() ) {
			return $this->privileged_change_error();
		}
		if ( isset( $args['role'] ) && get_current_user_id() === $user_id ) {
			return new WP_Error( 'protected_user', __( 'The account this connection runs as cannot change its own role.', 'open-mcp' ) );
		}
		$data = array( 'ID' => $user_id );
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
		$user_id  = absint( $args['user_id'] );
		$reassign = ! empty( $args['reassign'] ) ? absint( $args['reassign'] ) : null;
		if ( ! get_userdata( $user_id ) ) {
			return new WP_Error( 'not_found', 'User not found.' );
		}
		if ( get_current_user_id() === $user_id ) {
			return new WP_Error( 'protected_user', __( 'The account this connection runs as cannot be deleted.', 'open-mcp' ) );
		}
		if ( $this->is_privileged_user( $user_id ) && ! $this->core->dangerous_tools_enabled() ) {
			return $this->privileged_change_error();
		}
		if ( null !== $reassign && ( $reassign === $user_id || ! get_userdata( $reassign ) ) ) {
			return new WP_Error( 'invalid_reassign', __( 'The reassign user does not exist or is the user being deleted.', 'open-mcp' ) );
		}
		$ok = wp_delete_user( $user_id, $reassign );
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
		// An empty key would make get_user_meta() return every key, including sessions and 2FA secrets.
		if ( '' === $key ) {
			return new WP_Error( 'open_mcp_invalid_params', __( 'A meta key is required.', 'open-mcp' ) );
		}
		if ( $this->is_sensitive_meta_key( $key ) ) {
			return new WP_Error( 'restricted_key', 'Sensitive user meta keys cannot be read via MCP.' );
		}
		return array( 'value' => get_user_meta( absint( $args['user_id'] ), $key, true ) );
	}

	public function set_meta( $args ) {
		$key = sanitize_text_field( (string) $args['key'] );
		if ( '' === $key || $this->is_sensitive_meta_key( $key ) ) {
			return new WP_Error( 'restricted_key', 'Restricted user meta key.' );
		}
		update_user_meta( absint( $args['user_id'] ), $key, wp_slash( $args['value'] ) );
		return array( 'updated' => true );
	}

	public function users_count() {
		return count_users();
	}
}
