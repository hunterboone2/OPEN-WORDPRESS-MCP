<?php
/**
 * Labs Module: Web Editor, Gutenberg Blocks & Approval/Undo Queue (16 tools)
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Open_MCP_Module_Editor {

	/** @var Open_MCP_Core */
	private $core;

	public function __construct( Open_MCP_Core $core ) {
		$this->core = $core;
	}

	public function register() {
		$this->core->register_module(
			'editor',
			array(
				'name'        => 'Web Editor & Approval Queue',
				'description' => 'Gutenberg block-level editing, block tree inspection, staged edit proposals with diff approval, and one-click undo.',
				'category'    => 'Editor',
				'instance'    => $this,
			)
		);

		$tools = array(
			array(
				'name'        => 'editor_parse_blocks',
				'description' => 'Parse a post or raw Gutenberg markup into structured block arrays.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'post_id' => array( 'type' => 'integer' ),
						'content' => array( 'type' => 'string' ),
					),
				),
				'callback'    => array( $this, 'parse_blocks_tool' ),
			),
			array(
				'name'        => 'editor_get_block_tree',
				'description' => 'Get a compact indexed outline of all Gutenberg blocks on a post/page.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'post_id' ),
					'properties' => array( 'post_id' => array( 'type' => 'integer' ) ),
				),
				'callback'    => array( $this, 'get_block_tree' ),
			),
			array(
				'name'           => 'editor_insert_block',
				'description'    => 'Insert a Gutenberg block at a specific index (or append) on a post/page.',
				'read_only'      => false,
				'approval_aware' => true,
				'inputSchema'    => array(
					'type'       => 'object',
					'required'   => array( 'post_id', 'block_name' ),
					'properties' => array(
						'post_id'    => array( 'type' => 'integer' ),
						'block_name' => array(
							'type'        => 'string',
							'description' => 'e.g. core/paragraph, core/heading',
						),
						'attrs'      => array( 'type' => 'object' ),
						'inner_html' => array( 'type' => 'string' ),
						'position'   => array(
							'type'        => 'integer',
							'description' => '0-based index; omit to append',
						),
					),
				),
				'callback'       => array( $this, 'insert_block' ),
			),
			array(
				'name'           => 'editor_update_block',
				'description'    => 'Update attributes or inner HTML of a top-level block by index.',
				'read_only'      => false,
				'approval_aware' => true,
				'inputSchema'    => array(
					'type'       => 'object',
					'required'   => array( 'post_id', 'block_index' ),
					'properties' => array(
						'post_id'     => array( 'type' => 'integer' ),
						'block_index' => array( 'type' => 'integer' ),
						'attrs'       => array( 'type' => 'object' ),
						'inner_html'  => array( 'type' => 'string' ),
					),
				),
				'callback'       => array( $this, 'update_block' ),
			),
			array(
				'name'           => 'editor_delete_block',
				'description'    => 'Remove a top-level Gutenberg block at a given index.',
				'read_only'      => false,
				'approval_aware' => true,
				'inputSchema'    => array(
					'type'       => 'object',
					'required'   => array( 'post_id', 'block_index' ),
					'properties' => array(
						'post_id'     => array( 'type' => 'integer' ),
						'block_index' => array( 'type' => 'integer' ),
					),
				),
				'callback'       => array( $this, 'delete_block' ),
			),
			array(
				'name'           => 'editor_move_block',
				'description'    => 'Move a top-level Gutenberg block from one index to another.',
				'read_only'      => false,
				'approval_aware' => true,
				'inputSchema'    => array(
					'type'       => 'object',
					'required'   => array( 'post_id', 'from_index', 'to_index' ),
					'properties' => array(
						'post_id'    => array( 'type' => 'integer' ),
						'from_index' => array( 'type' => 'integer' ),
						'to_index'   => array( 'type' => 'integer' ),
					),
				),
				'callback'       => array( $this, 'move_block' ),
			),
			array(
				'name'           => 'editor_replace_block_text',
				'description'    => 'Find and replace text inside a post while preserving Gutenberg block structure.',
				'read_only'      => false,
				'approval_aware' => true,
				'inputSchema'    => array(
					'type'       => 'object',
					'required'   => array( 'post_id', 'search', 'replace' ),
					'properties' => array(
						'post_id' => array( 'type' => 'integer' ),
						'search'  => array( 'type' => 'string' ),
						'replace' => array( 'type' => 'string' ),
					),
				),
				'callback'       => array( $this, 'replace_block_text' ),
			),
			array(
				'name'        => 'editor_render_blocks',
				'description' => 'Render Gutenberg block markup to final HTML.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'post_id' => array( 'type' => 'integer' ),
						'content' => array( 'type' => 'string' ),
					),
				),
				'callback'    => array( $this, 'render_blocks_tool' ),
			),
			array(
				'name'        => 'editor_list_block_types',
				'description' => 'List registered Gutenberg block types.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array( 'namespace' => array( 'type' => 'string' ) ),
				),
				'callback'    => array( $this, 'list_block_types' ),
			),
			array(
				'name'        => 'editor_list_patterns',
				'description' => 'List registered Gutenberg block patterns.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => new stdClass(),
				),
				'callback'    => array( $this, 'list_patterns' ),
			),
			array(
				'name'           => 'editor_propose_edit',
				'description'    => 'Stage a proposed post/page edit in the Web Editor Approval Queue for human review.',
				'read_only'      => false,
				'approval_aware' => true,
				'inputSchema'    => array(
					'type'       => 'object',
					'required'   => array( 'post_id' ),
					'properties' => array(
						'post_id'     => array( 'type' => 'integer' ),
						'title'       => array( 'type' => 'string' ),
						'content'     => array( 'type' => 'string' ),
						'excerpt'     => array( 'type' => 'string' ),
						'post_status' => array( 'type' => 'string' ),
						'summary'     => array( 'type' => 'string' ),
					),
				),
				'callback'       => array( $this, 'propose_edit' ),
			),
			array(
				'name'        => 'editor_list_pending_edits',
				'description' => 'List edits in the Web Editor approval/undo queue.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'status' => array(
							'type'    => 'string',
							'default' => 'pending',
						),
					),
				),
				'callback'    => array( $this, 'list_pending_edits' ),
			),
			array(
				'name'        => 'editor_get_pending_edit',
				'description' => 'Inspect a specific edit queue item including before/after content.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'edit_id' ),
					'properties' => array( 'edit_id' => array( 'type' => 'integer' ) ),
				),
				'callback'    => array( $this, 'get_pending_edit' ),
			),
			array(
				'name'        => 'editor_approve_edit',
				'description' => 'Approve and apply a pending edit from the Web Editor queue. Fails if the post changed after the edit was proposed unless force is true. Not available to MCP clients in Approval Mode.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'edit_id' ),
					'properties' => array(
						'edit_id' => array( 'type' => 'integer' ),
						'force'   => array( 'type' => 'boolean' ),
					),
				),
				'callback'    => array( $this, 'approve_edit' ),
			),
			array(
				'name'        => 'editor_reject_edit',
				'description' => 'Reject a pending edit in the Web Editor queue.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'edit_id' ),
					'properties' => array( 'edit_id' => array( 'type' => 'integer' ) ),
				),
				'callback'    => array( $this, 'reject_edit' ),
			),
			array(
				'name'        => 'editor_undo_last_edit',
				'description' => 'Undo an applied edit by edit_id, or the most recent applied edit for a post_id (one of the two is required). Fails if the post changed after the edit unless force is true.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'edit_id' => array( 'type' => 'integer' ),
						'post_id' => array( 'type' => 'integer' ),
						'force'   => array( 'type' => 'boolean' ),
					),
				),
				'callback'    => array( $this, 'undo_last_edit' ),
			),
		);

		foreach ( $tools as $tool ) {
			$tool['module'] = 'editor';
			$this->core->register_tool( $tool );
		}
	}

	/**
	 * Helper: save an already-applied edit snapshot for Undo history.
	 *
	 * @param WP_Post $post    Original post before edit.
	 * @param array   $after   New fields.
	 * @param string  $summary Description.
	 */
	/**
	 * Snapshot the editable fields of a post.
	 *
	 * @param WP_Post $post Post.
	 * @return array
	 */
	public static function snapshot_post( $post ) {
		return array(
			'title'       => $post->post_title,
			'content'     => $post->post_content,
			'excerpt'     => $post->post_excerpt,
			'post_status' => $post->post_status,
		);
	}

	/**
	 * Whether the post still matches a stored snapshot.
	 *
	 * @param int   $post_id  Post ID.
	 * @param array $snapshot Snapshot from snapshot_post().
	 * @return bool
	 */
	private static function post_matches( $post_id, $snapshot ) {
		clean_post_cache( $post_id );
		$post = get_post( $post_id );
		if ( ! $post || ! is_array( $snapshot ) ) {
			return false;
		}
		foreach ( self::snapshot_post( $post ) as $key => $value ) {
			if ( array_key_exists( $key, $snapshot ) && (string) $snapshot[ $key ] !== (string) $value ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Apply a snapshot to a post (with slashing, since wp_update_post() unslashes).
	 *
	 * @param int   $post_id  Post ID.
	 * @param array $snapshot Snapshot.
	 * @return int|WP_Error
	 */
	private static function apply_snapshot( $post_id, $snapshot ) {
		$update = array( 'ID' => (int) $post_id );
		$map    = array(
			'title'       => 'post_title',
			'content'     => 'post_content',
			'excerpt'     => 'post_excerpt',
			'post_status' => 'post_status',
		);
		foreach ( $map as $key => $field ) {
			if ( isset( $snapshot[ $key ] ) ) {
				$update[ $field ] = (string) $snapshot[ $key ];
			}
		}
		return wp_update_post( wp_slash( $update ), true );
	}

	/**
	 * Record an applied (direct) edit for undo. Call after the update succeeded.
	 *
	 * @param WP_Post $post    Post as it was BEFORE the update.
	 * @param array   $after   Requested changes (unused; the stored state is re-read).
	 * @param string  $summary Summary.
	 */
	public static function record_applied_edit( $post, $after, $summary = 'Direct MCP edit' ) {
		global $wpdb;
		$table = $wpdb->prefix . 'open_mcp_edits';
		clean_post_cache( $post->ID );
		$current = get_post( $post->ID );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$table,
			array(
				'post_id'     => (int) $post->ID,
				'action_type' => 'direct_update',
				'status'      => 'applied',
				'summary'     => sanitize_text_field( $summary ),
				'before_data' => wp_json_encode( self::snapshot_post( $post ) ),
				'after_data'  => wp_json_encode( $current ? self::snapshot_post( $current ) : array() ),
				'proposed_by' => 'mcp',
				'reviewed_by' => get_current_user_id(),
				'created_at'  => current_time( 'mysql' ),
				'updated_at'  => current_time( 'mysql' ),
			)
		);
	}

	private function save_post_content_safely( $post, $new_content, $summary ) {
		$settings = $this->core->get_settings();
		if ( ! empty( $settings['require_approval'] ) ) {
			return $this->propose_edit(
				array(
					'post_id' => $post->ID,
					'content' => $new_content,
					'summary' => $summary,
				)
			);
		}
		$res = wp_update_post(
			wp_slash(
				array(
					'ID'           => $post->ID,
					'post_content' => $new_content,
				)
			),
			true
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		self::record_applied_edit( $post, array( 'content' => $new_content ), $summary );
		return array(
			'updated' => true,
			'post_id' => $post->ID,
			'summary' => $summary,
		);
	}

	public function parse_blocks_tool( $args ) {
		$content = '';
		if ( ! empty( $args['post_id'] ) ) {
			$post = get_post( absint( $args['post_id'] ) );
			if ( ! $post ) {
				return new WP_Error( 'not_found', 'Post not found.' );
			}
			$content = $post->post_content;
		} elseif ( isset( $args['content'] ) ) {
			$content = (string) $args['content'];
		}
		return array_values(
			array_filter(
				parse_blocks( $content ),
				function ( $b ) {
					return ! empty( $b['blockName'] );
				}
			)
		);
	}

	public function get_block_tree( $args ) {
		$post = get_post( absint( $args['post_id'] ) );
		if ( ! $post ) {
			return new WP_Error( 'not_found', 'Post not found.' );
		}
		$blocks = array_values(
			array_filter(
				parse_blocks( $post->post_content ),
				function ( $b ) {
					return ! empty( $b['blockName'] );
				}
			)
		);
		$tree   = array();
		foreach ( $blocks as $i => $b ) {
			$tree[] = array(
				'index'           => $i,
				'blockName'       => $b['blockName'],
				'attrs'           => $b['attrs'],
				'preview'         => wp_trim_words( wp_strip_all_tags( $b['innerHTML'] ), 20 ),
				'innerBlockCount' => count( $b['innerBlocks'] ),
			);
		}
		return array(
			'post_id' => $post->ID,
			'title'   => $post->post_title,
			'count'   => count( $tree ),
			'blocks'  => $tree,
		);
	}

	public function insert_block( $args ) {
		$post = get_post( absint( $args['post_id'] ) );
		if ( ! $post ) {
			return new WP_Error( 'not_found', 'Post not found.' );
		}
		$blocks = array_values(
			array_filter(
				parse_blocks( $post->post_content ),
				function ( $b ) {
					return ! empty( $b['blockName'] );
				}
			)
		);
		$html   = isset( $args['inner_html'] ) ? (string) $args['inner_html'] : '';
		$new    = array(
			'blockName'    => sanitize_text_field( (string) $args['block_name'] ),
			'attrs'        => isset( $args['attrs'] ) && is_array( $args['attrs'] ) ? $args['attrs'] : array(),
			'innerBlocks'  => array(),
			'innerHTML'    => $html,
			'innerContent' => array( $html ),
		);
		if ( isset( $args['position'] ) && is_numeric( $args['position'] ) ) {
			array_splice( $blocks, max( 0, (int) $args['position'] ), 0, array( $new ) );
		} else {
			$blocks[] = $new;
		}
		$serialized = serialize_blocks( $blocks );
		return $this->save_post_content_safely( $post, $serialized, 'Inserted block ' . $new['blockName'] );
	}

	public function update_block( $args ) {
		$post = get_post( absint( $args['post_id'] ) );
		if ( ! $post ) {
			return new WP_Error( 'not_found', 'Post not found.' );
		}
		$blocks = array_values(
			array_filter(
				parse_blocks( $post->post_content ),
				function ( $b ) {
					return ! empty( $b['blockName'] );
				}
			)
		);
		$idx    = (int) $args['block_index'];
		if ( ! isset( $blocks[ $idx ] ) ) {
			return new WP_Error( 'invalid_index', 'Block index out of range.' );
		}
		if ( isset( $args['attrs'] ) && is_array( $args['attrs'] ) ) {
			$blocks[ $idx ]['attrs'] = array_merge( $blocks[ $idx ]['attrs'], $args['attrs'] );
		}
		if ( isset( $args['inner_html'] ) ) {
			$html                           = (string) $args['inner_html'];
			$blocks[ $idx ]['innerHTML']    = $html;
			$blocks[ $idx ]['innerContent'] = array( $html );
		}
		return $this->save_post_content_safely( $post, serialize_blocks( $blocks ), 'Updated block #' . $idx );
	}

	public function delete_block( $args ) {
		$post = get_post( absint( $args['post_id'] ) );
		if ( ! $post ) {
			return new WP_Error( 'not_found', 'Post not found.' );
		}
		$blocks = array_values(
			array_filter(
				parse_blocks( $post->post_content ),
				function ( $b ) {
					return ! empty( $b['blockName'] );
				}
			)
		);
		$idx    = (int) $args['block_index'];
		if ( ! isset( $blocks[ $idx ] ) ) {
			return new WP_Error( 'invalid_index', 'Block index out of range.' );
		}
		array_splice( $blocks, $idx, 1 );
		return $this->save_post_content_safely( $post, serialize_blocks( $blocks ), 'Deleted block #' . $idx );
	}

	public function move_block( $args ) {
		$post = get_post( absint( $args['post_id'] ) );
		if ( ! $post ) {
			return new WP_Error( 'not_found', 'Post not found.' );
		}
		$blocks = array_values(
			array_filter(
				parse_blocks( $post->post_content ),
				function ( $b ) {
					return ! empty( $b['blockName'] );
				}
			)
		);
		$from   = (int) $args['from_index'];
		$to     = (int) $args['to_index'];
		if ( ! isset( $blocks[ $from ] ) ) {
			return new WP_Error( 'invalid_index', 'from_index out of range.' );
		}
		$item = array_splice( $blocks, $from, 1 );
		array_splice( $blocks, max( 0, $to ), 0, $item );
		return $this->save_post_content_safely( $post, serialize_blocks( $blocks ), sprintf( 'Moved block %d -> %d', $from, $to ) );
	}

	public function replace_block_text( $args ) {
		$post = get_post( absint( $args['post_id'] ) );
		if ( ! $post ) {
			return new WP_Error( 'not_found', 'Post not found.' );
		}
		$count       = 0;
		$new_content = str_replace( (string) $args['search'], (string) $args['replace'], $post->post_content, $count );
		if ( 0 === $count ) {
			return array(
				'updated'      => false,
				'replacements' => 0,
			);
		}
		$res = $this->save_post_content_safely( $post, $new_content, sprintf( 'Replaced %d occurrence(s)', $count ) );
		if ( is_array( $res ) ) {
			$res['replacements'] = $count;
		}
		return $res;
	}

	public function render_blocks_tool( $args ) {
		$content = isset( $args['content'] ) ? (string) $args['content'] : '';
		if ( ! empty( $args['post_id'] ) ) {
			$post = get_post( absint( $args['post_id'] ) );
			if ( $post ) {
				$content = $post->post_content;
			}
		}
		return array( 'html' => do_blocks( $content ) );
	}

	public function list_block_types( $args ) {
		$registry = WP_Block_Type_Registry::get_instance();
		$all      = $registry->get_all_registered();
		$ns       = ! empty( $args['namespace'] ) ? (string) $args['namespace'] : '';
		$out      = array();
		foreach ( $all as $name => $type ) {
			if ( '' !== $ns && strpos( $name, $ns . '/' ) !== 0 ) {
				continue;
			}
			$out[] = array(
				'name'        => $name,
				'title'       => $type->title,
				'category'    => $type->category,
				'description' => $type->description,
			);
		}
		return $out;
	}

	public function list_patterns() {
		if ( ! class_exists( 'WP_Block_Patterns_Registry' ) ) {
			return array();
		}
		$patterns = WP_Block_Patterns_Registry::get_instance()->get_all_registered();
		return array_map(
			function ( $p ) {
				return array(
					'name'       => isset( $p['name'] ) ? $p['name'] : '',
					'title'      => isset( $p['title'] ) ? $p['title'] : '',
					'categories' => isset( $p['categories'] ) ? $p['categories'] : array(),
				);
			},
			$patterns
		);
	}

	public function propose_edit( $args ) {
		global $wpdb;
		$post = get_post( absint( $args['post_id'] ) );
		if ( ! $post ) {
			return new WP_Error( 'not_found', 'Post not found.' );
		}
		if ( 'revision' === $post->post_type ) {
			return new WP_Error( 'invalid_post', __( 'Revisions cannot be edited; propose the edit on the parent post.', 'open-mcp' ) );
		}
		if ( isset( $args['post_status'] ) ) {
			$status = Open_MCP_Module_Content::check_post_status( $args['post_status'] );
			if ( is_wp_error( $status ) ) {
				return $status;
			}
			$args['post_status'] = $status;
		}
		// Keep the queue reviewable: one client can't bury the administrator under thousands of proposals.
		$pending = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status = 'pending'", $wpdb->prefix . 'open_mcp_edits' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( $pending >= 500 ) {
			return new WP_Error( 'queue_full', __( 'The approval queue already holds 500 pending edits. An administrator must review or reject some first.', 'open-mcp' ) );
		}
		$before = self::snapshot_post( $post );
		$after  = array(
			'title'       => isset( $args['title'] ) ? (string) $args['title'] : $post->post_title,
			'content'     => isset( $args['content'] ) ? (string) $args['content'] : $post->post_content,
			'excerpt'     => isset( $args['excerpt'] ) ? (string) $args['excerpt'] : $post->post_excerpt,
			'post_status' => isset( $args['post_status'] ) ? (string) $args['post_status'] : $post->post_status,
		);

		$table = $wpdb->prefix . 'open_mcp_edits';
		$ok    = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$table,
			array(
				'post_id'     => $post->ID,
				'action_type' => 'proposed_edit',
				'status'      => 'pending',
				'summary'     => isset( $args['summary'] ) ? sanitize_text_field( (string) $args['summary'] ) : 'Proposed edit',
				'before_data' => wp_json_encode( $before ),
				'after_data'  => wp_json_encode( $after ),
				'proposed_by' => 'mcp',
				'created_at'  => current_time( 'mysql' ),
				'updated_at'  => current_time( 'mysql' ),
			)
		);

		if ( ! $ok ) {
			return new WP_Error( 'db_error', __( 'The proposed edit could not be saved to the approval queue.', 'open-mcp' ) );
		}

		return array(
			'queued'  => true,
			'edit_id' => (int) $wpdb->insert_id,
			'post_id' => $post->ID,
			'status'  => 'pending',
			'message' => 'Edit staged in Open MCP -> Web Editor for approval.',
		);
	}

	public function list_pending_edits( $args ) {
		global $wpdb;
		$table  = $wpdb->prefix . 'open_mcp_edits';
		$status = ! empty( $args['status'] ) ? sanitize_key( $args['status'] ) : 'pending';
		if ( 'all' === $status ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return $wpdb->get_results( $wpdb->prepare( 'SELECT id, post_id, action_type, status, summary, created_at FROM %i ORDER BY id DESC LIMIT 50', $table ), ARRAY_A );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $wpdb->get_results( $wpdb->prepare( 'SELECT id, post_id, action_type, status, summary, created_at FROM %i WHERE status = %s ORDER BY id DESC LIMIT 50', $table, $status ), ARRAY_A );
	}

	public function get_pending_edit( $args ) {
		global $wpdb;
		$table = $wpdb->prefix . 'open_mcp_edits';
		$row   = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, absint( $args['edit_id'] ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( ! $row ) {
			return new WP_Error( 'not_found', 'Edit queue item not found.' );
		}
		$row['before_data'] = json_decode( (string) $row['before_data'], true );
		$row['after_data']  = json_decode( (string) $row['after_data'], true );
		return $row;
	}

	/**
	 * Load an edit row.
	 *
	 * @param int $id Edit ID.
	 * @return array|null
	 */
	private function get_edit_row( $id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'open_mcp_edits';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, absint( $id ) ), ARRAY_A );
	}

	/**
	 * Set an edit's status (and optionally its before snapshot).
	 *
	 * @param int        $id          Edit ID.
	 * @param string     $status      New status.
	 * @param array|null $before_data New before snapshot.
	 */
	private function set_edit_status( $id, $status, $before_data = null ) {
		global $wpdb;
		$data = array(
			'status'      => $status,
			'reviewed_by' => get_current_user_id(),
			'updated_at'  => current_time( 'mysql' ),
		);
		if ( null !== $before_data ) {
			$data['before_data'] = wp_json_encode( $before_data );
		}
		$wpdb->update( $wpdb->prefix . 'open_mcp_edits', $data, array( 'id' => absint( $id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public function approve_edit( $args ) {
		$row = $this->get_edit_row( $args['edit_id'] );
		if ( ! $row ) {
			return new WP_Error( 'not_found', __( 'Edit item not found.', 'open-mcp' ) );
		}
		if ( 'pending' !== $row['status'] ) {
			/* translators: %s: current edit status. */
			return new WP_Error( 'invalid_state', sprintf( __( 'Only pending edits can be approved (this one is %s).', 'open-mcp' ), $row['status'] ) );
		}
		$post = get_post( (int) $row['post_id'] );
		if ( ! $post ) {
			return new WP_Error( 'not_found', __( 'The post for this edit no longer exists.', 'open-mcp' ) );
		}
		$proposed_from = json_decode( (string) $row['before_data'], true );
		if ( empty( $args['force'] ) && ! self::post_matches( $post->ID, $proposed_from ) ) {
			return new WP_Error( 'open_mcp_edit_conflict', __( 'The post was changed after this edit was proposed. Review the current content, then approve with force to overwrite it.', 'open-mcp' ) );
		}

		// Undo must restore the state right before this approval, not the state at proposal time.
		$before_now = self::snapshot_post( get_post( $post->ID ) );
		$after      = json_decode( (string) $row['after_data'], true );
		$res        = self::apply_snapshot( $post->ID, is_array( $after ) ? $after : array() );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$this->set_edit_status( (int) $row['id'], 'applied', $before_now );
		return array(
			'approved' => true,
			'edit_id'  => (int) $row['id'],
			'post_id'  => (int) $row['post_id'],
		);
	}

	public function reject_edit( $args ) {
		$row = $this->get_edit_row( $args['edit_id'] );
		if ( ! $row ) {
			return new WP_Error( 'not_found', __( 'Edit item not found.', 'open-mcp' ) );
		}
		if ( 'pending' !== $row['status'] ) {
			/* translators: %s: current edit status. */
			return new WP_Error( 'invalid_state', sprintf( __( 'Only pending edits can be rejected (this one is %s).', 'open-mcp' ), $row['status'] ) );
		}
		$this->set_edit_status( (int) $row['id'], 'rejected' );
		return array(
			'rejected' => true,
			'edit_id'  => (int) $row['id'],
		);
	}

	public function undo_last_edit( $args ) {
		global $wpdb;
		$table = $wpdb->prefix . 'open_mcp_edits';
		if ( ! empty( $args['edit_id'] ) ) {
			$row = $this->get_edit_row( $args['edit_id'] );
		} elseif ( ! empty( $args['post_id'] ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE post_id = %d AND status = 'applied' ORDER BY id DESC LIMIT 1", $table, absint( $args['post_id'] ) ), ARRAY_A );
		} else {
			return new WP_Error( 'open_mcp_invalid_params', __( 'Provide edit_id or post_id to choose which edit to undo.', 'open-mcp' ) );
		}
		if ( ! $row ) {
			return new WP_Error( 'not_found', __( 'No applied edit found to undo.', 'open-mcp' ) );
		}
		if ( 'applied' !== $row['status'] ) {
			/* translators: %s: current edit status. */
			return new WP_Error( 'invalid_state', sprintf( __( 'Only applied edits can be undone (this one is %s).', 'open-mcp' ), $row['status'] ) );
		}
		// Undo edits for a post newest-first, so an older undo can't silently discard a newer change.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$newer = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE post_id = %d AND status = 'applied' AND id > %d", $table, (int) $row['post_id'], (int) $row['id'] ) );
		$after = json_decode( (string) $row['after_data'], true );
		if ( empty( $args['force'] ) && ( $newer > 0 || ! self::post_matches( (int) $row['post_id'], $after ) ) ) {
			return new WP_Error( 'open_mcp_edit_conflict', __( 'The post was changed after this edit (by a newer edit or in WordPress). Undo the newer edits first, or undo with force to overwrite the current content.', 'open-mcp' ) );
		}

		$before = json_decode( (string) $row['before_data'], true );
		$res    = self::apply_snapshot( (int) $row['post_id'], is_array( $before ) ? $before : array() );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$this->set_edit_status( (int) $row['id'], 'reverted' );
		return array(
			'reverted' => true,
			'edit_id'  => (int) $row['id'],
			'post_id'  => (int) $row['post_id'],
		);
	}
}
