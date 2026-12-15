<?php
/**
 * Labs Module: Advanced Workspace & Snapshots (12 tools)
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Open_MCP_Module_Workspace {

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
				'description' => 'Compare a saved snapshot against the current live posts in WordPress.',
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
				'description' => 'Restore all posts and custom CSS captured in a snapshot.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'snapshot_id' ),
					'properties' => array( 'snapshot_id' => array( 'type' => 'integer' ) ),
				),
				'callback'    => array( $this, 'restore_snapshot' ),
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
		$row['items']     = json_decode( (string) $row['items'], true );
			$row['items'] = is_array( $row['items'] ) ? $row['items'] : array();
		$row['notes']     = json_decode( (string) $row['notes'], true );
			$row['notes'] = is_array( $row['notes'] ) ? $row['notes'] : array();
		return $row;
	}

	public function workspace_delete( $args ) {
		global $wpdb;
		$table = $wpdb->prefix . 'open_mcp_workspaces';
		$wpdb->delete( $table, array( 'id' => absint( $args['workspace_id'] ) ) );
		return array( 'deleted' => true );
	}

	public function workspace_add_item( $args ) {
		global $wpdb;
		$ws = $this->workspace_get( $args );
		if ( is_wp_error( $ws ) ) {
			return $ws;
		}
		$post_id = absint( $args['post_id'] );
		if ( ! in_array( $post_id, $ws['items'], true ) ) {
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
			'text'       => sanitize_textarea_field( (string) $args['note'] ),
			'created_at' => current_time( 'mysql' ),
		);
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

	public function create_snapshot( $args ) {
		global $wpdb;
		$ws_id    = isset( $args['workspace_id'] ) ? absint( $args['workspace_id'] ) : 0;
		$label    = ! empty( $args['label'] ) ? sanitize_text_field( (string) $args['label'] ) : 'Snapshot ' . current_time( 'mysql' );
		$post_ids = isset( $args['post_ids'] ) && is_array( $args['post_ids'] ) ? array_map( 'absint', $args['post_ids'] ) : array();

		if ( empty( $post_ids ) && $ws_id > 0 ) {
			$ws = $this->workspace_get( array( 'workspace_id' => $ws_id ) );
			if ( ! is_wp_error( $ws ) ) {
				$post_ids = $ws['items'];
			}
		}

		// If still empty, snapshot the 10 most recently modified posts/pages.
		if ( empty( $post_ids ) ) {
			$recent   = get_posts(
				array(
					'post_type'      => array( 'post', 'page' ),
					'post_status'    => 'any',
					'posts_per_page' => 10,
					'fields'         => 'ids',
				)
			);
			$post_ids = array_map( 'absint', $recent );
		}

		$captured = array();
		foreach ( $post_ids as $pid ) {
			$p = get_post( $pid );
			if ( $p ) {
				$captured[ $pid ] = array(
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
		}

		$payload = array(
			'posts'      => $captured,
			'custom_css' => wp_get_custom_css(),
		);

		$table = $wpdb->prefix . 'open_mcp_snapshots';
		$wpdb->insert(
			$table,
			array(
				'workspace_id' => $ws_id,
				'label'        => $label,
				'payload'      => wp_json_encode( $payload ),
				'created_at'   => current_time( 'mysql' ),
			)
		);

		return array(
			'snapshot_id'  => (int) $wpdb->insert_id,
			'workspace_id' => $ws_id,
			'label'        => $label,
			'posts_saved'  => count( $captured ),
		);
	}

	public function list_snapshots( $args ) {
		global $wpdb;
		$table = $wpdb->prefix . 'open_mcp_snapshots';
		if ( ! empty( $args['workspace_id'] ) ) {
			return $wpdb->get_results( $wpdb->prepare( 'SELECT id, workspace_id, label, created_at FROM %i WHERE workspace_id = %d ORDER BY id DESC LIMIT 50', $table, absint( $args['workspace_id'] ) ), ARRAY_A );
		}
		return $wpdb->get_results( $wpdb->prepare( 'SELECT id, workspace_id, label, created_at FROM %i ORDER BY id DESC LIMIT 50', $table ), ARRAY_A );
	}

	public function diff_snapshot( $args ) {
		global $wpdb;
		$table = $wpdb->prefix . 'open_mcp_snapshots';
		$row   = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, absint( $args['snapshot_id'] ) ), ARRAY_A );
		if ( ! $row ) {
			return new WP_Error( 'not_found', 'Snapshot not found.' );
		}
		$payload = json_decode( (string) $row['payload'], true );
		$changes = array();
		if ( ! empty( $payload['posts'] ) ) {
			foreach ( $payload['posts'] as $pid => $saved ) {
				$live = get_post( (int) $pid );
				if ( ! $live ) {
					$changes[] = array(
						'post_id' => (int) $pid,
						'status'  => 'deleted_in_live',
					);
					continue;
				}
				$diff_fields = array();
				if ( $live->post_title !== $saved['post_title'] ) {
					$diff_fields[] = 'title';
				}
				if ( $live->post_content !== $saved['post_content'] ) {
					$diff_fields[] = 'content';
				}
				if ( $live->post_status !== $saved['post_status'] ) {
					$diff_fields[] = 'status';
				}
				if ( ! empty( $diff_fields ) ) {
					$changes[] = array(
						'post_id'        => (int) $pid,
						'title'          => $live->post_title,
						'changed_fields' => $diff_fields,
					);
				}
			}
		}
		$css_changed = ( isset( $payload['custom_css'] ) && wp_get_custom_css() !== $payload['custom_css'] );
		return array(
			'snapshot_id' => (int) $row['id'],
			'label'       => $row['label'],
			'css_changed' => $css_changed,
			'changes'     => $changes,
		);
	}

	public function restore_snapshot( $args ) {
		global $wpdb;
		$table = $wpdb->prefix . 'open_mcp_snapshots';
		$row   = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, absint( $args['snapshot_id'] ) ), ARRAY_A );
		if ( ! $row ) {
			return new WP_Error( 'not_found', 'Snapshot not found.' );
		}
		$payload  = json_decode( (string) $row['payload'], true );
		$restored = array();
		if ( ! empty( $payload['posts'] ) ) {
			foreach ( $payload['posts'] as $pid => $saved ) {
				$res = wp_update_post(
					wp_slash(
						array(
							'ID'           => (int) $pid,
							'post_title'   => $saved['post_title'],
							'post_content' => $saved['post_content'],
							'post_excerpt' => $saved['post_excerpt'],
							'post_status'  => $saved['post_status'],
						)
					),
					true
				);
				if ( ! is_wp_error( $res ) ) {
					if ( isset( $saved['elementor_data'] ) && '' !== $saved['elementor_data'] ) {
						update_post_meta( (int) $pid, '_elementor_data', wp_slash( (string) $saved['elementor_data'] ) );
						delete_post_meta( (int) $pid, '_elementor_css' );
					}
					if ( ! empty( $saved['elementor_edit_mode'] ) ) {
						update_post_meta( (int) $pid, '_elementor_edit_mode', (string) $saved['elementor_edit_mode'] );
					}
					if ( isset( $saved['elementor_page_settings'] ) && is_array( $saved['elementor_page_settings'] ) ) {
						update_post_meta( (int) $pid, '_elementor_page_settings', wp_slash( $saved['elementor_page_settings'] ) );
					}
					if ( ! empty( $saved['wp_page_template'] ) ) {
						update_post_meta( (int) $pid, '_wp_page_template', (string) $saved['wp_page_template'] );
					}
					$restored[] = (int) $pid;
				}
			}
		}
		if ( isset( $payload['custom_css'] ) ) {
			wp_update_custom_css_post( (string) $payload['custom_css'] );
		}
		return array(
			'restored'       => true,
			'snapshot_id'    => (int) $row['id'],
			'restored_posts' => $restored,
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
