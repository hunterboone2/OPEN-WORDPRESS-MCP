<?php
/**
 * Labs Module: Content & Custom Post Types (20 tools)
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Open_MCP_Module_Content {

	/** @var Open_MCP_Core */
	private $core;

	public function __construct( Open_MCP_Core $core ) {
		$this->core = $core;
	}

	public function register() {
		$this->core->register_module(
			'content',
			array(
				'name'        => 'Content & CPTs',
				'description' => 'Full CRUD, search, revisions, post meta, scheduling, and bulk actions for posts, pages, and custom post types.',
				'category'    => 'Core',
				'instance'    => $this,
			)
		);

		$tools = array(
			array(
				'name'        => 'wp_list_posts',
				'description' => 'List posts, pages, or custom post types with filtering and pagination.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'post_type'      => array(
							'type'    => 'string',
							'default' => 'post',
						),
						'post_status'    => array(
							'type'    => 'string',
							'default' => 'any',
						),
						'posts_per_page' => array(
							'type'    => 'integer',
							'default' => 20,
						),
						'paged'          => array(
							'type'    => 'integer',
							'default' => 1,
						),
						'search'         => array( 'type' => 'string' ),
						'orderby'        => array(
							'type'    => 'string',
							'default' => 'date',
						),
						'order'          => array(
							'type'    => 'string',
							'default' => 'DESC',
						),
					),
				),
				'callback'    => array( $this, 'list_posts' ),
			),
			array(
				'name'        => 'wp_get_post',
				'description' => 'Get full details, content, excerpt, and metadata for a post or page by ID or slug.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'post_id'   => array( 'type' => 'integer' ),
						'slug'      => array( 'type' => 'string' ),
						'post_type' => array(
							'type'    => 'string',
							'default' => 'post',
						),
					),
				),
				'callback'    => array( $this, 'get_post' ),
			),
			array(
				'name'        => 'wp_create_post',
				'description' => 'Create a new post, page, or custom post type.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'title' ),
					'properties' => array(
						'title'       => array( 'type' => 'string' ),
						'content'     => array(
							'type'    => 'string',
							'default' => '',
						),
						'excerpt'     => array(
							'type'    => 'string',
							'default' => '',
						),
						'post_type'   => array(
							'type'    => 'string',
							'default' => 'post',
						),
						'post_status' => array(
							'type'    => 'string',
							'default' => 'draft',
						),
						'slug'        => array( 'type' => 'string' ),
						'parent_id'   => array( 'type' => 'integer' ),
						'meta'        => array( 'type' => 'object' ),
					),
				),
				'callback'    => array( $this, 'create_post' ),
			),
			array(
				'name'           => 'wp_update_post',
				'description'    => 'Update a post or page. Respects Require Approval mode when enabled.',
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
						'slug'        => array( 'type' => 'string' ),
						'summary'     => array( 'type' => 'string' ),
					),
				),
				'callback'       => array( $this, 'update_post' ),
			),
			array(
				'name'        => 'wp_delete_post',
				'description' => 'Permanently delete a post by ID.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'post_id' ),
					'properties' => array(
						'post_id' => array( 'type' => 'integer' ),
					),
				),
				'callback'    => array( $this, 'delete_post' ),
			),
			array(
				'name'        => 'wp_trash_post',
				'description' => 'Move a post or page to Trash.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'post_id' ),
					'properties' => array( 'post_id' => array( 'type' => 'integer' ) ),
				),
				'callback'    => array( $this, 'trash_post' ),
			),
			array(
				'name'        => 'wp_restore_post',
				'description' => 'Restore a trashed post or page.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'post_id' ),
					'properties' => array( 'post_id' => array( 'type' => 'integer' ) ),
				),
				'callback'    => array( $this, 'restore_post' ),
			),
			array(
				'name'        => 'wp_duplicate_post',
				'description' => 'Clone an existing post or page (including meta and taxonomies) as a new draft.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'post_id' ),
					'properties' => array(
						'post_id'   => array( 'type' => 'integer' ),
						'new_title' => array( 'type' => 'string' ),
					),
				),
				'callback'    => array( $this, 'duplicate_post' ),
			),
			array(
				'name'        => 'wp_search_content',
				'description' => 'Full-text search across all public post types.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'query' ),
					'properties' => array(
						'query' => array( 'type' => 'string' ),
						'limit' => array(
							'type'    => 'integer',
							'default' => 20,
						),
					),
				),
				'callback'    => array( $this, 'search_content' ),
			),
			array(
				'name'        => 'wp_list_post_types',
				'description' => 'List all registered WordPress post types and their capabilities.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => new stdClass(),
				),
				'callback'    => array( $this, 'list_post_types' ),
			),
			array(
				'name'        => 'wp_get_post_meta',
				'description' => 'Get all or a specific post meta key for a post.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'post_id' ),
					'properties' => array(
						'post_id' => array( 'type' => 'integer' ),
						'key'     => array( 'type' => 'string' ),
					),
				),
				'callback'    => array( $this, 'get_post_meta' ),
			),
			array(
				'name'        => 'wp_set_post_meta',
				'description' => 'Create or update a post meta key/value.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'post_id', 'key', 'value' ),
					'properties' => array(
						'post_id' => array( 'type' => 'integer' ),
						'key'     => array( 'type' => 'string' ),
						'value'   => array( 'type' => 'string' ),
					),
				),
				'callback'    => array( $this, 'set_post_meta' ),
			),
			array(
				'name'        => 'wp_delete_post_meta',
				'description' => 'Delete a post meta key from a post.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'post_id', 'key' ),
					'properties' => array(
						'post_id' => array( 'type' => 'integer' ),
						'key'     => array( 'type' => 'string' ),
					),
				),
				'callback'    => array( $this, 'delete_post_meta' ),
			),
			array(
				'name'        => 'wp_list_revisions',
				'description' => 'List saved WordPress revisions for a post.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'post_id' ),
					'properties' => array( 'post_id' => array( 'type' => 'integer' ) ),
				),
				'callback'    => array( $this, 'list_revisions' ),
			),
			array(
				'name'        => 'wp_get_revision',
				'description' => 'Get the content and metadata of a specific revision ID.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'revision_id' ),
					'properties' => array( 'revision_id' => array( 'type' => 'integer' ) ),
				),
				'callback'    => array( $this, 'get_revision' ),
			),
			array(
				'name'        => 'wp_restore_revision',
				'description' => 'Restore a post to a specific WordPress revision ID.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'revision_id' ),
					'properties' => array( 'revision_id' => array( 'type' => 'integer' ) ),
				),
				'callback'    => array( $this, 'restore_revision' ),
			),
			array(
				'name'        => 'wp_bulk_update_status',
				'description' => 'Update the post_status for multiple post IDs at once.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'post_ids', 'post_status' ),
					'properties' => array(
						'post_ids'    => array(
							'type'  => 'array',
							'items' => array( 'type' => 'integer' ),
						),
						'post_status' => array( 'type' => 'string' ),
					),
				),
				'callback'    => array( $this, 'bulk_update_status' ),
			),
			array(
				'name'        => 'wp_count_posts',
				'description' => 'Get counts by status for a given post type.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'post_type' => array(
							'type'    => 'string',
							'default' => 'post',
						),
					),
				),
				'callback'    => array( $this, 'count_posts' ),
			),
			array(
				'name'        => 'wp_get_permalink',
				'description' => 'Get the public permalink and edit URL for a post ID.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'post_id' ),
					'properties' => array( 'post_id' => array( 'type' => 'integer' ) ),
				),
				'callback'    => array( $this, 'get_permalink' ),
			),
			array(
				'name'        => 'wp_schedule_post',
				'description' => 'Schedule a post for future publication (YYYY-MM-DD HH:MM:SS).',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'post_id', 'publish_date' ),
					'properties' => array(
						'post_id'      => array( 'type' => 'integer' ),
						'publish_date' => array( 'type' => 'string' ),
					),
				),
				'callback'    => array( $this, 'schedule_post' ),
			),
		);

		foreach ( $tools as $tool ) {
			$tool['module'] = 'content';
			$this->core->register_tool( $tool );
		}
	}

	public function list_posts( $args ) {
		$query = new WP_Query(
			array(
				'post_type'      => ! empty( $args['post_type'] ) ? sanitize_key( $args['post_type'] ) : 'post',
				'post_status'    => ! empty( $args['post_status'] ) ? sanitize_key( $args['post_status'] ) : 'any',
				'posts_per_page' => min( 100, max( 1, isset( $args['posts_per_page'] ) ? absint( $args['posts_per_page'] ) : 20 ) ),
				'paged'          => max( 1, isset( $args['paged'] ) ? absint( $args['paged'] ) : 1 ),
				's'              => isset( $args['search'] ) ? sanitize_text_field( $args['search'] ) : '',
				'orderby'        => ! empty( $args['orderby'] ) ? sanitize_key( $args['orderby'] ) : 'date',
				'order'          => ( ! empty( $args['order'] ) && strtoupper( $args['order'] ) === 'ASC' ) ? 'ASC' : 'DESC',
			)
		);

		$items = array();
		foreach ( $query->posts as $p ) {
			$items[] = array(
				'id'       => $p->ID,
				'title'    => $p->post_title,
				'slug'     => $p->post_name,
				'type'     => $p->post_type,
				'status'   => $p->post_status,
				'date'     => $p->post_date,
				'modified' => $p->post_modified,
				'url'      => get_permalink( $p->ID ),
			);
		}
		return array(
			'total' => (int) $query->found_posts,
			'pages' => (int) $query->max_num_pages,
			'posts' => $items,
		);
	}

	public function get_post( $args ) {
		$post = null;
		if ( ! empty( $args['post_id'] ) ) {
			$post = get_post( absint( $args['post_id'] ) );
		} elseif ( ! empty( $args['slug'] ) ) {
			$type  = ! empty( $args['post_type'] ) ? sanitize_key( $args['post_type'] ) : 'post';
			$found = get_posts(
				array(
					'name'           => sanitize_title( $args['slug'] ),
					'post_type'      => $type,
					'post_status'    => 'any',
					'posts_per_page' => 1,
				)
			);
			$post  = ! empty( $found[0] ) ? $found[0] : null;
		}
		if ( ! $post ) {
			return new WP_Error( 'not_found', 'Post not found.' );
		}
		return array(
			'id'             => $post->ID,
			'title'          => $post->post_title,
			'slug'           => $post->post_name,
			'type'           => $post->post_type,
			'status'         => $post->post_status,
			'content'        => $post->post_content,
			'excerpt'        => $post->post_excerpt,
			'author'         => (int) $post->post_author,
			'parent_id'      => (int) $post->post_parent,
			'featured_image' => (int) get_post_thumbnail_id( $post->ID ),
			'date'           => $post->post_date,
			'modified'       => $post->post_modified,
			'url'            => get_permalink( $post->ID ),
		);
	}

	/**
	 * Validate a post status. An unknown status makes a post disappear from every list in wp-admin.
	 *
	 * @param string $status Requested status.
	 * @return string|WP_Error Sanitized status.
	 */
	public static function check_post_status( $status ) {
		$status = sanitize_key( (string) $status );
		if ( ! in_array( $status, get_post_stati(), true ) || in_array( $status, array( 'auto-draft', 'inherit' ), true ) ) {
			/* translators: %s: post status. */
			return new WP_Error( 'invalid_status', sprintf( __( '"%s" is not a valid post status. Use draft, pending, private, publish, future or trash.', 'open-mcp' ), $status ) );
		}
		return $status;
	}

	/**
	 * Meta keys that point at files on disk; rewriting them can make WordPress serve or delete the wrong file.
	 *
	 * @param string $key Meta key.
	 * @return bool
	 */
	private static function is_protected_meta_key( $key ) {
		return in_array( (string) $key, array( '_wp_attached_file', '_wp_attachment_metadata', '_wp_attachment_backup_sizes' ), true );
	}

	public function create_post( $args ) {
		$type = ! empty( $args['post_type'] ) ? sanitize_key( $args['post_type'] ) : 'post';
		if ( ! post_type_exists( $type ) ) {
			return new WP_Error( 'invalid_post_type', __( 'That post type is not registered. Use wp_list_post_types to see the available types.', 'open-mcp' ) );
		}
		$status = self::check_post_status( ! empty( $args['post_status'] ) ? $args['post_status'] : 'draft' );
		if ( is_wp_error( $status ) ) {
			return $status;
		}
		$data = array(
			'post_title'   => sanitize_text_field( (string) $args['title'] ),
			'post_content' => isset( $args['content'] ) ? (string) $args['content'] : '',
			'post_excerpt' => isset( $args['excerpt'] ) ? sanitize_textarea_field( (string) $args['excerpt'] ) : '',
			'post_type'    => $type,
			'post_status'  => $status,
		);
		if ( ! empty( $args['slug'] ) ) {
			$data['post_name'] = sanitize_title( $args['slug'] );
		}
		if ( ! empty( $args['parent_id'] ) ) {
			$data['post_parent'] = absint( $args['parent_id'] );
		}

		// wp_insert_post() unslashes its input, so slash it to keep backslashes in block attributes intact.
		$id = wp_insert_post( wp_slash( $data ), true );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		if ( ! empty( $args['meta'] ) && is_array( $args['meta'] ) ) {
			foreach ( $args['meta'] as $k => $v ) {
				if ( '' === sanitize_key( $k ) || self::is_protected_meta_key( $k ) ) {
					continue;
				}
				update_post_meta( $id, sanitize_key( $k ), wp_slash( $v ) );
			}
		}
		return array(
			'id'  => $id,
			'url' => get_permalink( $id ),
		);
	}

	public function update_post( $args ) {
		$post_id = absint( $args['post_id'] );
		$post    = get_post( $post_id );
		if ( ! $post ) {
			return new WP_Error( 'not_found', 'Post not found.' );
		}
		if ( isset( $args['post_status'] ) ) {
			$status = self::check_post_status( $args['post_status'] );
			if ( is_wp_error( $status ) ) {
				return $status;
			}
		}

		$settings = $this->core->get_settings();
		if ( ! empty( $settings['require_approval'] ) ) {
			return $this->core->execute_tool(
				'editor_propose_edit',
				array(
					'post_id'     => $post_id,
					'title'       => isset( $args['title'] ) ? (string) $args['title'] : $post->post_title,
					'content'     => isset( $args['content'] ) ? (string) $args['content'] : $post->post_content,
					'excerpt'     => isset( $args['excerpt'] ) ? (string) $args['excerpt'] : $post->post_excerpt,
					'post_status' => isset( $args['post_status'] ) ? (string) $args['post_status'] : $post->post_status,
					'summary'     => isset( $args['summary'] ) ? (string) $args['summary'] : 'Proposed update via wp_update_post',
				)
			);
		}

		$update = array( 'ID' => $post_id );
		if ( isset( $args['title'] ) ) {
			$update['post_title'] = sanitize_text_field( (string) $args['title'] );
		}
		if ( isset( $args['content'] ) ) {
			$update['post_content'] = (string) $args['content'];
		}
		if ( isset( $args['excerpt'] ) ) {
			$update['post_excerpt'] = sanitize_textarea_field( (string) $args['excerpt'] );
		}
		if ( isset( $args['post_status'] ) ) {
			$update['post_status'] = sanitize_key( (string) $args['post_status'] );
		}
		if ( isset( $args['slug'] ) ) {
			$update['post_name'] = sanitize_title( (string) $args['slug'] );
		}

		// wp_update_post() unslashes its input, so slash it to keep backslashes intact.
		$res = wp_update_post( wp_slash( $update ), true );
		if ( is_wp_error( $res ) ) {
			return $res;
		}

		// Record the undo entry only after the update succeeded.
		Open_MCP_Module_Editor::record_applied_edit( $post, $args, isset( $args['summary'] ) ? (string) $args['summary'] : 'Direct update via wp_update_post' );

		return array(
			'id'      => $post_id,
			'updated' => true,
			'url'     => get_permalink( $post_id ),
		);
	}

	public function delete_post( $args ) {
		$res = wp_delete_post( absint( $args['post_id'] ), true );
		if ( ! $res ) {
			return new WP_Error( 'delete_failed', 'Failed to delete post.' );
		}
		return array(
			'deleted' => true,
			'post_id' => absint( $args['post_id'] ),
		);
	}

	public function trash_post( $args ) {
		$res = wp_trash_post( absint( $args['post_id'] ) );
		if ( ! $res ) {
			return new WP_Error( 'trash_failed', 'Failed to trash post.' );
		}
		return array(
			'trashed' => true,
			'post_id' => absint( $args['post_id'] ),
		);
	}

	public function restore_post( $args ) {
		$res = wp_untrash_post( absint( $args['post_id'] ) );
		if ( ! $res ) {
			return new WP_Error( 'restore_failed', 'Failed to restore post.' );
		}
		// WordPress restores trashed posts as drafts unless they were never published; report where it landed.
		return array(
			'restored' => true,
			'post_id'  => absint( $args['post_id'] ),
			'status'   => get_post_status( absint( $args['post_id'] ) ),
		);
	}

	public function duplicate_post( $args ) {
		$orig = get_post( absint( $args['post_id'] ) );
		if ( ! $orig ) {
			return new WP_Error( 'not_found', 'Source post not found.' );
		}
		$copy   = array(
			'post_title'   => ! empty( $args['new_title'] ) ? sanitize_text_field( $args['new_title'] ) : $orig->post_title . ' (Copy)',
			'post_content' => $orig->post_content,
			'post_excerpt' => $orig->post_excerpt,
			'post_type'    => $orig->post_type,
			'post_status'  => 'draft',
			'post_parent'  => $orig->post_parent,
		);
		$new_id = wp_insert_post( wp_slash( $copy ), true );
		if ( is_wp_error( $new_id ) ) {
			return $new_id;
		}
		$meta = get_post_meta( $orig->ID );
		foreach ( $meta as $k => $vals ) {
			// Skip editor locks, trash bookkeeping, old slugs and Elementor's compiled CSS (it is tied to the source ID).
			if ( in_array( $k, array( '_edit_lock', '_edit_last', '_wp_old_slug', '_wp_old_date', '_wp_desired_post_slug', '_elementor_css', '_elementor_page_assets', '_elementor_element_cache' ), true ) || 0 === strpos( $k, '_wp_trash_meta_' ) ) {
				continue;
			}
			foreach ( $vals as $v ) {
				// Meta functions unslash their input; slash it so JSON (e.g. _elementor_data) survives the copy.
				add_post_meta( $new_id, $k, wp_slash( maybe_unserialize( $v ) ) );
			}
		}
		// Carry categories, tags and custom taxonomy terms over too.
		foreach ( get_object_taxonomies( $orig->post_type ) as $taxonomy ) {
			$term_ids = wp_get_object_terms( $orig->ID, $taxonomy, array( 'fields' => 'ids' ) );
			if ( ! is_wp_error( $term_ids ) && ! empty( $term_ids ) ) {
				wp_set_object_terms( $new_id, array_map( 'intval', $term_ids ), $taxonomy );
			}
		}
		return array(
			'source_id' => $orig->ID,
			'new_id'    => $new_id,
			'url'       => get_permalink( $new_id ),
		);
	}

	public function search_content( $args ) {
		$query = new WP_Query(
			array(
				's'              => sanitize_text_field( (string) $args['query'] ),
				'post_type'      => get_post_types( array( 'public' => true ) ),
				'post_status'    => array( 'publish', 'draft', 'pending' ),
				'posts_per_page' => min( 50, max( 1, isset( $args['limit'] ) ? absint( $args['limit'] ) : 20 ) ),
			)
		);
		return array_map(
			function ( $p ) {
				return array(
					'id'      => $p->ID,
					'title'   => $p->post_title,
					'type'    => $p->post_type,
					'status'  => $p->post_status,
					'excerpt' => wp_trim_words( wp_strip_all_tags( $p->post_content ), 30 ),
					'url'     => get_permalink( $p->ID ),
				);
			},
			$query->posts
		);
	}

	public function list_post_types() {
		$types = get_post_types( array(), 'objects' );
		$out   = array();
		foreach ( $types as $slug => $obj ) {
			$out[] = array(
				'slug'         => $slug,
				'label'        => $obj->label,
				'public'       => (bool) $obj->public,
				'hierarchical' => (bool) $obj->hierarchical,
				'rest_base'    => $obj->rest_base,
			);
		}
		return $out;
	}

	/**
	 * Whether a post meta key looks like it stores a credential (payment keys, API tokens, passwords).
	 *
	 * Such values are never needed to manage content, and read-only clients can call wp_get_post_meta.
	 *
	 * @param string $key Meta key.
	 * @return bool
	 */
	public static function is_secret_meta_key( $key ) {
		return (bool) preg_match( '/pass(word|wd)?($|_)|pwd|secret|token|api[_-]?key|private[_-]?key|credential|license[_-]?key|(^|_)auth($|_)/i', $key );
	}

	public function get_post_meta( $args ) {
		$post_id = absint( $args['post_id'] );
		if ( ! get_post( $post_id ) ) {
			return new WP_Error( 'not_found', __( 'Post not found.', 'open-mcp' ) );
		}
		if ( ! empty( $args['key'] ) ) {
			$key = (string) $args['key'];
			return array(
				'post_id' => $post_id,
				'key'     => $key,
				'value'   => self::is_secret_meta_key( $key ) ? '[redacted]' : get_post_meta( $post_id, $key, true ),
			);
		}
		$all = get_post_meta( $post_id );
		foreach ( $all as $key => $values ) {
			if ( self::is_secret_meta_key( (string) $key ) ) {
				$all[ $key ] = array( '[redacted]' );
			}
		}
		return $all;
	}

	public function set_post_meta( $args ) {
		$key = sanitize_text_field( (string) $args['key'] );
		if ( ! get_post( absint( $args['post_id'] ) ) ) {
			return new WP_Error( 'not_found', 'Post not found.' );
		}
		if ( '' === $key || self::is_protected_meta_key( $key ) ) {
			return new WP_Error( 'protected_meta', __( 'This meta key is empty or protected (it controls which file an attachment points to).', 'open-mcp' ) );
		}
		update_post_meta( absint( $args['post_id'] ), $key, wp_slash( $args['value'] ) );
		return array(
			'updated' => true,
			'post_id' => absint( $args['post_id'] ),
			'key'     => (string) $args['key'],
		);
	}

	public function delete_post_meta( $args ) {
		$key = sanitize_text_field( (string) $args['key'] );
		if ( '' === $key || self::is_protected_meta_key( $key ) ) {
			return new WP_Error( 'protected_meta', __( 'This meta key is empty or protected (it controls which file an attachment points to).', 'open-mcp' ) );
		}
		$ok = delete_post_meta( absint( $args['post_id'] ), $key );
		return array( 'deleted' => (bool) $ok );
	}

	public function list_revisions( $args ) {
		$revs = wp_get_post_revisions( absint( $args['post_id'] ) );
		$out  = array();
		foreach ( $revs as $rev ) {
			$out[] = array(
				'id'       => $rev->ID,
				'title'    => $rev->post_title,
				'author'   => (int) $rev->post_author,
				'modified' => $rev->post_modified,
			);
		}
		return $out;
	}

	public function get_revision( $args ) {
		$rev = wp_get_post_revision( absint( $args['revision_id'] ) );
		if ( ! $rev ) {
			return new WP_Error( 'not_found', 'Revision not found.' );
		}
		return array(
			'id'        => $rev->ID,
			'parent_id' => (int) $rev->post_parent,
			'title'     => $rev->post_title,
			'content'   => $rev->post_content,
			'modified'  => $rev->post_modified,
		);
	}

	public function restore_revision( $args ) {
		$res = wp_restore_post_revision( absint( $args['revision_id'] ) );
		if ( ! $res ) {
			return new WP_Error( 'restore_failed', 'Failed to restore revision.' );
		}
		return array( 'restored_post_id' => (int) $res );
	}

	public function bulk_update_status( $args ) {
		$ids    = isset( $args['post_ids'] ) && is_array( $args['post_ids'] ) ? array_values( array_unique( array_filter( array_map( 'absint', $args['post_ids'] ) ) ) ) : array();
		$status = self::check_post_status( $args['post_status'] );
		if ( is_wp_error( $status ) ) {
			return $status;
		}
		if ( count( $ids ) > 200 ) {
			return new WP_Error( 'too_many', __( 'At most 200 posts can be updated per call.', 'open-mcp' ) );
		}
		$updated = array();
		foreach ( $ids as $id ) {
			$res = wp_update_post(
				array(
					'ID'          => $id,
					'post_status' => $status,
				),
				true
			);
			if ( ! is_wp_error( $res ) ) {
				$updated[] = $id;
			}
		}
		return array(
			'updated_ids' => $updated,
			'status'      => $status,
		);
	}

	public function count_posts( $args ) {
		$type = ! empty( $args['post_type'] ) ? sanitize_key( $args['post_type'] ) : 'post';
		return (array) wp_count_posts( $type );
	}

	public function get_permalink( $args ) {
		$id = absint( $args['post_id'] );
		return array(
			'post_id'   => $id,
			'permalink' => get_permalink( $id ),
			'edit_url'  => get_edit_post_link( $id, 'raw' ),
		);
	}

	public function schedule_post( $args ) {
		$post_id = absint( $args['post_id'] );
		$date    = sanitize_text_field( (string) $args['publish_date'] );
		$ts      = strtotime( $date );
		if ( false === $ts ) {
			return new WP_Error( 'invalid_date', __( 'publish_date must be a date like 2026-01-31 09:00:00 (site time zone).', 'open-mcp' ) );
		}
		// A date with an explicit zone (Z, +02:00) is converted to site time; a bare date is already site time.
		$date = preg_match( '/(Z|[+-]\d{2}:?\d{2})$/i', $date ) ? wp_date( 'Y-m-d H:i:s', $ts ) : gmdate( 'Y-m-d H:i:s', $ts );
		$gmt  = get_gmt_from_date( $date );
		if ( strtotime( $gmt . ' +0000' ) <= time() ) {
			return new WP_Error( 'invalid_date', __( 'publish_date must be in the future (site time zone).', 'open-mcp' ) );
		}
		if ( ! get_post( $post_id ) ) {
			return new WP_Error( 'not_found', __( 'Post not found.', 'open-mcp' ) );
		}
		// edit_date is required: without it WordPress discards the date on drafts and publishes them at once.
		$res = wp_update_post(
			array(
				'ID'            => $post_id,
				'post_status'   => 'future',
				'post_date'     => $date,
				'post_date_gmt' => $gmt,
				'edit_date'     => true,
			),
			true
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( 'future' !== get_post_status( $post_id ) ) {
			return new WP_Error( 'schedule_failed', __( 'WordPress did not schedule the post. Check its current status.', 'open-mcp' ) );
		}
		return array(
			'scheduled'    => true,
			'post_id'      => $post_id,
			'publish_date' => $date,
		);
	}
}
