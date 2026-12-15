<?php
/**
 * Labs Module: Advanced Workspace & Snapshots (13 tools)
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Open_MCP_Module_Workspace {

	/**
	 * Most posts one snapshot may hold (snapshots store full content and Elementor layouts).
	 */
	const MAX_SNAPSHOT_POSTS = 100;

	/**
	 * Most notes kept per workspace.
	 */
	const MAX_NOTES = 500;

	/** @var Open_MCP_Core */
	private $core;

	public function __construct( Open_MCP_Core $core ) {
		$this->core = $core;
	}

	public function register() {
		$this->core->register_module(
			'workspace',
			array(
				'name'        => 'Advanced Workspace',
				'description' => 'Organize projects into named workspaces, pin posts/pages, keep notes, take full Snapshots, diff changes, and restore.',
				'category'    => 'Workspace',
				'instance'    => $this,
			)
		);

		$tools = array(
			array(
				'name'        => 'workspace_list',
				'description' => 'List all saved Workspaces.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => new stdClass(),
				),
				'callback'    => array( $this, 'workspace_list' ),
			),
			array(
				'name'        => 'workspace_create',
				'description' => 'Create a new Workspace for grouping pages, notes, and snapshots.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'name' ),
					'properties' => array(
						'name'        => array( 'type' => 'string' ),
						'description' => array(
							'type'    => 'string',
							'default' => '',
						),
					),
				),
				'callback'    => array( $this, 'workspace_create' ),
			),
			array(
				'name'        => 'workspace_get',
				'description' => 'Get a Workspace with its pinned items, notes, and snapshots.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'workspace_id' ),
					'properties' => array( 'workspace_id' => array( 'type' => 'integer' ) ),
				),
				'callback'    => array( $this, 'workspace_get' ),
			),
			array(
				'name'        => 'workspace_delete',
				'description' => 'Delete a Workspace by ID.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'workspace_id' ),
					'properties' => array( 'workspace_id' => array( 'type' => 'integer' ) ),
				),
				'callback'    => array( $this, 'workspace_delete' ),
			),
			array(
				'name'        => 'workspace_add_item',
				'description' => 'Pin a WordPress post or page ID to a Workspace.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'workspace_id', 'post_id' ),
					'properties' => array(
						'workspace_id' => array( 'type' => 'integer' ),
						'post_id'      => array( 'type' => 'integer' ),
					),
				),
				'callback'    => array( $this, 'workspace_add_item' ),
			),
			array(
				'name'        => 'workspace_remove_item',
				'description' => 'Remove a pinned post ID from a Workspace.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'workspace_id', 'post_id' ),
					'properties' => array(
						'workspace_id' => array( 'type' => 'integer' ),
						'post_id'      => array( 'type' => 'integer' ),
					),
				),
				'callback'    => array( $this, 'workspace_remove_item' ),
			),
			array(
				'name'        => 'workspace_add_note',
				'description' => 'Append a timestamped note or checklist entry to a Workspace.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'workspace_id', 'note' ),
					'properties' => array(
						'workspace_id' => array( 'type' => 'integer' ),
						'note'         => array( 'type' => 'string' ),
					),
				),
				'callback'    => array( $this, 'workspace_add_note' ),
			),
			array(
				'name'        => 'workspace_create_snapshot',
				'description' => 'Snapshot all posts pinned in a Workspace (or specific post_ids) plus active custom CSS.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'workspace_id' => array(
							'type'    => 'integer',
							'default' => 0,
						),
						'label'        => array(
							'type'    => 'string',
							'default' => 'Snapshot',
						),
						'post_ids'     => array(
							'type'  => 'array',
							'items' => array( 'type' => 'integer' ),
						),
					),
				),
				'callback'    => array( $this, 'create_snapshot' ),
			),
			array(
				'name'        => 'workspace_list_snapshots',
				'description' => 'List saved Workspace snapshots.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array( 'workspace_id' => array( 'type' => 'integer' ) ),
				),
				'callback'    => array( $this, 'list_snapshots' ),
			),
			array(
				'name'        => 'workspace_diff_snapshot',
				'description' => 'Compare a saved snapshot against the current live posts in WordPress (title, content, excerpt, status, Elementor layout and settings, page template, custom CSS).',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'snapshot_id' ),
					'properties' => array( 'snapshot_id' => array( 'type' => 'integer' ) ),
				),
				'callback'    => array( $this, 'diff_snapshot' ),
			),
			array(
				'name'        => 'workspace_restore_snapshot',
				'description' => 'Restore all posts (content, status, Elementor layout, page template) and custom CSS captured in a snapshot. A backup snapshot of the current state is taken first and its ID is returned.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'snapshot_id' ),
					'properties' => array( 'snapshot_id' => array( 'type' => 'integer' ) ),
				),
				'callback'    => array( $this, 'restore_snapshot' ),
			),
			array(
				'name'        => 'workspace_delete_snapshot',
				'description' => 'Permanently delete a saved snapshot by ID.',
				'read_only'   => false,
				'destructive' => true,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'snapshot_id' ),
					'properties' => array( 'snapshot_id' => array( 'type' => 'integer' ) ),
				),
				'callback'    => array( $this, 'delete_snapshot' ),
			),
			array(
				'name'        => 'workspace_export_json',
				'description' => 'Export a Workspace (metadata, pinned posts, notes, snapshots) as portable JSON.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'workspace_id' ),
					'properties' => array( 'workspace_id' => array( 'type' => 'integer' ) ),
				),
				'callback'    => array( $this, 'export_json' ),
			),
		);

		foreach ( $tools as $tool ) {
			$tool['module'] = 'workspace';
			$this->core->register_tool( $tool );
		}
	}

	public function workspace_list() {
		global $wpdb;
		$table = $wpdb->prefix . 'open_mcp_workspaces';
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC', $table ), ARRAY_A );
		foreach ( $rows as &$r ) {
			$r['items'] = json_decode( (string) $r['items'], true );
			$r['items'] = is_array( $r['items'] ) ? $r['items'] : array();
			$r['notes'] = json_decode( (string) $r['notes'], true );
			$r['notes'] = is_array( $r['notes'] ) ? $r['notes'] : array();
		}
		return $rows;
	}

	public function workspace_create( $args ) {
		global $wpdb;
		$name = sanitize_text_field( (string) $args['name'] );
		if ( '' === $name ) {
			return new WP_Error( 'invalid_name', 'Workspace name is required.' );
		}
		$slug  = sanitize_title( $name ) . '-' . substr( wp_generate_password( 6, false, false ), 0, 6 );
		$table = $wpdb->prefix . 'open_mcp_workspaces';
		$wpdb->insert(
			$table,
			array(
				'name'        => $name,
				'slug'        => $slug,
				'description' => isset( $args['description'] ) ? sanitize_textarea_field( (string) $args['description'] ) : '',
				'items'       => wp_json_encode( array() ),
				'notes'       => wp_json_encode( array() ),
				'created_at'  => current_time( 'mysql' ),
				'updated_at'  => current_time( 'mysql' ),
			)
		);
		return array(
			'id'   => (int) $wpdb->insert_id,
			'name' => $name,
			'slug' => $slug,
		);
	}

	public function workspace_get( $args ) {
		global $wpdb;
		$table = $wpdb->prefix . 'open_mcp_workspaces';
		$row   = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, absint( $args['workspace_id'] ) ), ARRAY_A );
		if ( ! $row ) {
			return new WP_Error( 'not_found', 'Workspace not found.' );
		}
		$row['items'] = json_decode( (string) $row['items'], true );
		$row['items'] = is_array( $row['items'] ) ? array_values( array_map( 'absint', $row['items'] ) ) : array();
		$row['notes'] = json_decode( (string) $row['notes'], true );
		$row['notes'] = is_array( $row['notes'] ) ? $row['notes'] : array();
		return $row;
	}

	public function workspace_delete( $args ) {
		global $wpdb;
		$table   = $wpdb->prefix . 'open_mcp_workspaces';
		$deleted = $wpdb->delete( $table, array( 'id' => absint( $args['workspace_id'] ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( ! $deleted ) {
			return new WP_Error( 'not_found', 'Workspace not found.' );
		}
		// Its snapshots are kept (they can still be restored or deleted individually).
		return array( 'deleted' => true );
	}

	public function workspace_add_item( $args ) {
		global $wpdb;
		$ws = $this->workspace_get( $args );
		if ( is_wp_error( $ws ) ) {
			return $ws;
		}
		$post_id = absint( $args['post_id'] );
		if ( ! get_post( $post_id ) ) {
			return new WP_Error( 'not_found', 'Post not found.' );
		}
		if ( ! in_array( $post_id, $ws['items'], true ) ) {
			if ( count( $ws['items'] ) >= self::MAX_SNAPSHOT_POSTS ) {
				/* translators: %d: maximum number of posts. */
				return new WP_Error( 'too_many', sprintf( __( 'A workspace can pin at most %d posts.', 'open-mcp' ), self::MAX_SNAPSHOT_POSTS ) );
			}
			$ws['items'][] = $post_id;
		}
		$table = $wpdb->prefix . 'open_mcp_workspaces';
		$wpdb->update(
			$table,
			array(
				'items'      => wp_json_encode( $ws['items'] ),
				'updated_at' => current_time( 'mysql' ),
			),
			array( 'id' => (int) $ws['id'] )
		);
		return array(
			'workspace_id' => (int) $ws['id'],
			'items'        => $ws['items'],
		);
	}

	public function workspace_remove_item( $args ) {
		global $wpdb;
		$ws = $this->workspace_get( $args );
		if ( is_wp_error( $ws ) ) {
			return $ws;
		}
		$post_id     = absint( $args['post_id'] );
		$ws['items'] = array_values( array_diff( $ws['items'], array( $post_id ) ) );
		$table       = $wpdb->prefix . 'open_mcp_workspaces';
		$wpdb->update(
			$table,
			array(
				'items'      => wp_json_encode( $ws['items'] ),
				'updated_at' => current_time( 'mysql' ),
			),
			array( 'id' => (int) $ws['id'] )
		);
		return array(
			'workspace_id' => (int) $ws['id'],
			'items'        => $ws['items'],
		);
	}

	public function workspace_add_note( $args ) {
		global $wpdb;
		$ws = $this->workspace_get( $args );
		if ( is_wp_error( $ws ) ) {
			return $ws;
		}
		$ws['notes'][] = array(
			'text'       => substr( sanitize_textarea_field( (string) $args['note'] ), 0, 5000 ),
			'created_at' => current_time( 'mysql' ),
		);
		$ws['notes']   = array_slice( $ws['notes'], -self::MAX_NOTES ); // Keep the newest notes.
		$table         = $wpdb->prefix . 'open_mcp_workspaces';
		$wpdb->update(
			$table,
			array(
				'notes'      => wp_json_encode( $ws['notes'] ),
				'updated_at' => current_time( 'mysql' ),
			),
			array( 'id' => (int) $ws['id'] )
		);
		return array(
			'workspace_id' => (int) $ws['id'],
			'notes_count'  => count( $ws['notes'] ),
		);
	}

	/**
	 * Capture the restorable state of one post.
	 *
	 * @param WP_Post $p Post.
	 * @return array
	 */
	private function capture_post( $p ) {
		return array(
			'ID'                      => $p->ID,
			'post_title'              => $p->post_title,
			'post_content'            => $p->post_content,
			'post_excerpt'            => $p->post_excerpt,
			'post_status'             => $p->post_status,
			'elementor_data'          => get_post_meta( $p->ID, '_elementor_data', true ),
			'elementor_edit_mode'     => get_post_meta( $p->ID, '_elementor_edit_mode', true ),
			'elementor_page_settings' => get_post_meta( $p->ID, '_elementor_page_settings', true ),
			'wp_page_template'        => get_post_meta( $p->ID, '_wp_page_template', true ),
		);
	}

	/**
	 * Store a snapshot row.
	 *
	 * @param int    $ws_id    Workspace ID (0 for none).
	 * @param string $label    Label.
	 * @param int[]  $post_ids Posts to capture.
	 * @return array|WP_Error
	 */
	private function store_snapshot( $ws_id, $label, $post_ids ) {
		global $wpdb;
		$captured = array();
		foreach ( $post_ids as $pid ) {
			$p = get_post( $pid );
			if ( $p && 'revision' !== $p->post_type ) {
				$captured[ $p->ID ] = $this->capture_post( $p );
			}
		}
		if ( empty( $captured ) ) {
			return new WP_Error( 'nothing_to_snapshot', __( 'None of the requested posts exist, so no snapshot was taken.', 'open-mcp' ) );
		}

		$payload = wp_json_encode(
			array(
				'posts'      => $captured,
				'custom_css' => wp_get_custom_css(),
			)
		);
		if ( false === $payload || '' === $payload ) {
			return new WP_Error( 'encode_failed', __( 'The snapshot could not be encoded, so nothing was saved.', 'open-mcp' ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$ok = $wpdb->insert(
			$wpdb->prefix . 'open_mcp_snapshots',
			array(
				'workspace_id' => $ws_id,
				'label'        => substr( $label, 0, 180 ),
				'payload'      => $payload,
				'created_at'   => current_time( 'mysql' ),
			)
		);
		if ( ! $ok ) {
			return new WP_Error( 'db_error', __( 'The snapshot could not be saved (it may be too large for the database).', 'open-mcp' ) );
		}

		return array(
			'snapshot_id'  => (int) $wpdb->insert_id,
			'workspace_id' => $ws_id,
			'label'        => $label,
			'posts_saved'  => count( $captured ),
		);
	}

	public function create_snapshot( $args ) {
		$ws_id    = isset( $args['workspace_id'] ) ? absint( $args['workspace_id'] ) : 0;
		$label    = ! empty( $args['label'] ) ? sanitize_text_field( (string) $args['label'] ) : 'Snapshot ' . current_time( 'mysql' );
		$post_ids = isset( $args['post_ids'] ) && is_array( $args['post_ids'] ) ? array_values( array_unique( array_filter( array_map( 'absint', $args['post_ids'] ) ) ) ) : array();

		if ( $ws_id > 0 ) {
			$ws = $this->workspace_get( array( 'workspace_id' => $ws_id ) );
			if ( is_wp_error( $ws ) ) {
				return $ws; // Don't silently snapshot something else when the workspace ID is wrong.
			}
			if ( empty( $post_ids ) ) {
				$post_ids = array_map( 'absint', $ws['items'] );
			}
		}

		// If still empty, snapshot the 10 most recently modified posts/pages.
		if ( empty( $post_ids ) ) {
			$recent   = get_posts(
				array(
					'post_type'      => array( 'post', 'page' ),
					'post_status'    => 'any',
					'posts_per_page' => 10,
					'orderby'        => 'modified',
					'order'          => 'DESC',
					'fields'         => 'ids',
				)
			);
			$post_ids = array_map( 'absint', $recent );
		}
		if ( count( $post_ids ) > self::MAX_SNAPSHOT_POSTS ) {
			/* translators: %d: maximum number of posts. */
			return new WP_Error( 'too_many', sprintf( __( 'A snapshot can hold at most %d posts.', 'open-mcp' ), self::MAX_SNAPSHOT_POSTS ) );
		}

		return $this->store_snapshot( $ws_id, $label, $post_ids );
	}

	public function list_snapshots( $args ) {
		global $wpdb;
		$table = $wpdb->prefix . 'open_mcp_snapshots';
		if ( ! empty( $args['workspace_id'] ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return $wpdb->get_results( $wpdb->prepare( 'SELECT id, workspace_id, label, created_at FROM %i WHERE workspace_id = %d ORDER BY id DESC LIMIT 50', $table, absint( $args['workspace_id'] ) ), ARRAY_A );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $wpdb->get_results( $wpdb->prepare( 'SELECT id, workspace_id, label, created_at FROM %i ORDER BY id DESC LIMIT 50', $table ), ARRAY_A );
	}

	/**
	 * Load a snapshot row with its decoded payload.
	 *
	 * @param int $id Snapshot ID.
	 * @return array|WP_Error Row with 'posts' and 'custom_css' keys added.
	 */
	private function load_snapshot( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $wpdb->prefix . 'open_mcp_snapshots', absint( $id ) ), ARRAY_A );
		if ( ! $row ) {
			return new WP_Error( 'not_found', 'Snapshot not found.' );
		}
		$payload = json_decode( (string) $row['payload'], true );
		if ( ! is_array( $payload ) ) {
			return new WP_Error( 'corrupt_snapshot', __( 'This snapshot is damaged and cannot be read.', 'open-mcp' ) );
		}
		$row['posts']      = ( isset( $payload['posts'] ) && is_array( $payload['posts'] ) ) ? $payload['posts'] : array();
		$row['custom_css'] = array_key_exists( 'custom_css', $payload ) ? (string) $payload['custom_css'] : null;
		unset( $row['payload'] );
		return $row;
	}

	public function diff_snapshot( $args ) {
		$row = $this->load_snapshot( $args['snapshot_id'] );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		$changes = array();
		foreach ( $row['posts'] as $pid => $saved ) {
			$live = get_post( (int) $pid );
			if ( ! $live ) {
				$changes[] = array(
					'post_id' => (int) $pid,
					'status'  => 'deleted_in_live',
				);
				continue;
			}
			$now         = $this->capture_post( $live );
			$labels      = array(
				'post_title'              => 'title',
				'post_content'            => 'content',
				'post_excerpt'            => 'excerpt',
				'post_status'             => 'status',
				'elementor_data'          => 'elementor_layout',
				'elementor_edit_mode'     => 'elementor_mode',
				'elementor_page_settings' => 'elementor_page_settings',
				'wp_page_template'        => 'page_template',
			);
			$diff_fields = array();
			foreach ( $labels as $field => $label ) {
				if ( ! array_key_exists( $field, $saved ) ) {
					continue; // Older snapshots did not record every field.
				}
				// Compare by value: stored JSON and live meta can differ in type (string vs array) without differing in content.
				if ( wp_json_encode( $saved[ $field ] ) !== wp_json_encode( $now[ $field ] ) ) {
					$diff_fields[] = $label;
				}
			}
			if ( ! empty( $diff_fields ) ) {
				$changes[] = array(
					'post_id'        => (int) $pid,
					'title'          => $live->post_title,
					'changed_fields' => $diff_fields,
				);
			}
		}
		return array(
			'snapshot_id' => (int) $row['id'],
			'label'       => $row['label'],
			'css_changed' => ( null !== $row['custom_css'] && wp_get_custom_css() !== $row['custom_css'] ),
			'changes'     => $changes,
		);
	}

	public function restore_snapshot( $args ) {
		$row = $this->load_snapshot( $args['snapshot_id'] );
		if ( is_wp_error( $row ) ) {
			return $row;
		}

		// Safety net: capture what is about to be overwritten, so a restore can itself be undone.
		$backup = $this->store_snapshot(
			(int) $row['workspace_id'],
			/* translators: 1: snapshot ID, 2: snapshot label. */
			sprintf( __( 'Auto-backup before restoring #%1$d (%2$s)', 'open-mcp' ), (int) $row['id'], $row['label'] ),
			array_map( 'absint', array_keys( $row['posts'] ) )
		);

		$restored = array();
		$failed   = array();
		foreach ( $row['posts'] as $pid => $saved ) {
			$pid = (int) $pid;
			if ( ! is_array( $saved ) || ! get_post( $pid ) ) {
				$failed[] = $pid; // Deleted posts are not recreated.
				continue;
			}
			$update = array( 'ID' => $pid );
			foreach ( array( 'post_title', 'post_content', 'post_excerpt', 'post_status' ) as $field ) {
				if ( isset( $saved[ $field ] ) && is_string( $saved[ $field ] ) ) {
					$update[ $field ] = $saved[ $field ];
				}
			}
			$res = wp_update_post( wp_slash( $update ), true );
			// WordPress reports a page template the active theme does not list only after saving the post,
			// and the template itself is put back below, so that one error is not a failure.
			if ( is_wp_error( $res ) && 'invalid_page_template' !== $res->get_error_code() ) {
				$failed[] = $pid;
				continue;
			}

			// Put each piece of builder state back exactly as it was, including "was not there".
			$meta = array(
				'elementor_data'          => '_elementor_data',
				'elementor_edit_mode'     => '_elementor_edit_mode',
				'elementor_page_settings' => '_elementor_page_settings',
				'wp_page_template'        => '_wp_page_template',
			);
			foreach ( $meta as $field => $meta_key ) {
				if ( ! array_key_exists( $field, $saved ) ) {
					continue;
				}
				$value = $saved[ $field ];
				if ( '' === $value || null === $value || array() === $value ) {
					delete_post_meta( $pid, $meta_key );
				} else {
					// wp_slash() handles both the JSON string Elementor stores and array values.
					update_post_meta( $pid, $meta_key, wp_slash( $value ) );
				}
			}
			delete_post_meta( $pid, '_elementor_css' );
			if ( class_exists( '\Elementor\Core\Files\CSS\Post' ) ) {
				try {
					\Elementor\Core\Files\CSS\Post::create( $pid )->update();
				} catch ( Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
					// Elementor will rebuild the CSS on the next page view.
				}
			}
			$restored[] = $pid;
		}
		if ( null !== $row['custom_css'] ) {
			wp_update_custom_css_post( $row['custom_css'] );
		}
		return array(
			'restored'           => ! empty( $restored ) || empty( $row['posts'] ),
			'snapshot_id'        => (int) $row['id'],
			'restored_posts'     => $restored,
			'failed_posts'       => $failed,
			'backup_snapshot_id' => is_wp_error( $backup ) ? 0 : (int) $backup['snapshot_id'],
		);
	}

	public function delete_snapshot( $args ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$deleted = $wpdb->delete( $wpdb->prefix . 'open_mcp_snapshots', array( 'id' => absint( $args['snapshot_id'] ) ) );
		if ( ! $deleted ) {
			return new WP_Error( 'not_found', 'Snapshot not found.' );
		}
		return array(
			'deleted'     => true,
			'snapshot_id' => absint( $args['snapshot_id'] ),
		);
	}

	public function export_json( $args ) {
		$ws = $this->workspace_get( $args );
		if ( is_wp_error( $ws ) ) {
			return $ws;
		}
		$ws['snapshots'] = $this->list_snapshots( array( 'workspace_id' => (int) $ws['id'] ) );
		return $ws;
	}
}
