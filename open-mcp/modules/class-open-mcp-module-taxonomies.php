<?php
/**
 * Labs Module: Taxonomies, Categories & Tags (12 tools)
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Open_MCP_Module_Taxonomies {

	/** @var Open_MCP_Core */
	private $core;

	public function __construct( Open_MCP_Core $core ) {
		$this->core = $core;
	}

	public function register() {
		$this->core->register_module(
			'taxonomies',
			array(
				'name'        => 'Taxonomies & Terms',
				'description' => 'Manage categories, tags, custom taxonomies, term meta, and term assignments.',
				'category'    => 'Core',
				'instance'    => $this,
			)
		);

		$tools = array(
			array(
				'name'        => 'tax_list_taxonomies',
				'description' => 'List all registered taxonomies.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => new stdClass(),
				),
				'callback'    => array( $this, 'list_taxonomies' ),
			),
			array(
				'name'        => 'tax_list_terms',
				'description' => 'List terms in a taxonomy (e.g. category, post_tag).',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'taxonomy'   => array(
							'type'    => 'string',
							'default' => 'category',
						),
						'hide_empty' => array(
							'type'    => 'boolean',
							'default' => false,
						),
						'search'     => array( 'type' => 'string' ),
					),
				),
				'callback'    => array( $this, 'list_terms' ),
			),
			array(
				'name'        => 'tax_get_term',
				'description' => 'Get a single term by term_id and taxonomy.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'term_id', 'taxonomy' ),
					'properties' => array(
						'term_id'  => array( 'type' => 'integer' ),
						'taxonomy' => array( 'type' => 'string' ),
					),
				),
				'callback'    => array( $this, 'get_term' ),
			),
			array(
				'name'        => 'tax_create_term',
				'description' => 'Create a new term in a taxonomy.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'name', 'taxonomy' ),
					'properties' => array(
						'name'        => array( 'type' => 'string' ),
						'taxonomy'    => array( 'type' => 'string' ),
						'slug'        => array( 'type' => 'string' ),
						'description' => array( 'type' => 'string' ),
						'parent'      => array( 'type' => 'integer' ),
					),
				),
				'callback'    => array( $this, 'create_term' ),
			),
			array(
				'name'        => 'tax_update_term',
				'description' => 'Update an existing term.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'term_id', 'taxonomy' ),
					'properties' => array(
						'term_id'     => array( 'type' => 'integer' ),
						'taxonomy'    => array( 'type' => 'string' ),
						'name'        => array( 'type' => 'string' ),
						'slug'        => array( 'type' => 'string' ),
						'description' => array( 'type' => 'string' ),
					),
				),
				'callback'    => array( $this, 'update_term' ),
			),
			array(
				'name'        => 'tax_delete_term',
				'description' => 'Delete a term from a taxonomy.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'term_id', 'taxonomy' ),
					'properties' => array(
						'term_id'  => array( 'type' => 'integer' ),
						'taxonomy' => array( 'type' => 'string' ),
					),
				),
				'callback'    => array( $this, 'delete_term' ),
			),
			array(
				'name'        => 'tax_assign_terms',
				'description' => 'Assign terms (by names or IDs) to a post.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'post_id', 'taxonomy', 'terms' ),
					'properties' => array(
						'post_id'  => array( 'type' => 'integer' ),
						'taxonomy' => array( 'type' => 'string' ),
						'terms'    => array( 'type' => 'array' ),
						'append'   => array(
							'type'    => 'boolean',
							'default' => true,
						),
					),
				),
				'callback'    => array( $this, 'assign_terms' ),
			),
			array(
				'name'        => 'tax_remove_terms',
				'description' => 'Remove specific terms from a post.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'post_id', 'taxonomy', 'terms' ),
					'properties' => array(
						'post_id'  => array( 'type' => 'integer' ),
						'taxonomy' => array( 'type' => 'string' ),
						'terms'    => array( 'type' => 'array' ),
					),
				),
				'callback'    => array( $this, 'remove_terms' ),
			),
			array(
				'name'        => 'tax_get_post_terms',
				'description' => 'Get all terms assigned to a post for a taxonomy.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'post_id', 'taxonomy' ),
					'properties' => array(
						'post_id'  => array( 'type' => 'integer' ),
						'taxonomy' => array( 'type' => 'string' ),
					),
				),
				'callback'    => array( $this, 'get_post_terms' ),
			),
			array(
				'name'        => 'tax_get_term_meta',
				'description' => 'Get metadata for a term.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'term_id' ),
					'properties' => array(
						'term_id' => array( 'type' => 'integer' ),
						'key'     => array( 'type' => 'string' ),
					),
				),
				'callback'    => array( $this, 'get_term_meta' ),
			),
			array(
				'name'        => 'tax_set_term_meta',
				'description' => 'Update metadata on a term.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'term_id', 'key', 'value' ),
					'properties' => array(
						'term_id' => array( 'type' => 'integer' ),
						'key'     => array( 'type' => 'string' ),
						'value'   => array( 'type' => 'string' ),
					),
				),
				'callback'    => array( $this, 'set_term_meta' ),
			),
			array(
				'name'        => 'tax_merge_terms',
				'description' => 'Reassign all posts from source_term_id to target_term_id and delete source_term_id.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'taxonomy', 'source_term_id', 'target_term_id' ),
					'properties' => array(
						'taxonomy'       => array( 'type' => 'string' ),
						'source_term_id' => array( 'type' => 'integer' ),
						'target_term_id' => array( 'type' => 'integer' ),
					),
				),
				'callback'    => array( $this, 'merge_terms' ),
			),
		);

		foreach ( $tools as $tool ) {
			$tool['module'] = 'taxonomies';
			$this->core->register_tool( $tool );
		}
	}

	public function list_taxonomies() {
		$taxes = get_taxonomies( array(), 'objects' );
		$out   = array();
		foreach ( $taxes as $slug => $obj ) {
			$out[] = array(
				'slug'         => $slug,
				'label'        => $obj->label,
				'hierarchical' => (bool) $obj->hierarchical,
				'object_type'  => $obj->object_type,
			);
		}
		return $out;
	}

	public function list_terms( $args ) {
		$terms = get_terms(
			array(
				'taxonomy'   => ! empty( $args['taxonomy'] ) ? sanitize_key( $args['taxonomy'] ) : 'category',
				'hide_empty' => ! empty( $args['hide_empty'] ),
				'search'     => isset( $args['search'] ) ? sanitize_text_field( $args['search'] ) : '',
			)
		);
		if ( is_wp_error( $terms ) ) {
			return $terms;
		}
		return array_map(
			function ( $t ) {
				return array(
					'term_id'     => $t->term_id,
					'name'        => $t->name,
					'slug'        => $t->slug,
					'count'       => $t->count,
					'parent'      => $t->parent,
					'description' => $t->description,
				);
			},
			$terms
		);
	}

	public function get_term( $args ) {
		$term = get_term( absint( $args['term_id'] ), sanitize_key( (string) $args['taxonomy'] ) );
		if ( is_wp_error( $term ) || ! $term ) {
			return new WP_Error( 'not_found', 'Term not found.' );
		}
		return (array) $term;
	}

	public function create_term( $args ) {
		$opts = array();
		if ( ! empty( $args['slug'] ) ) {
			$opts['slug'] = sanitize_title( $args['slug'] );
		}
		if ( isset( $args['description'] ) ) {
			$opts['description'] = sanitize_textarea_field( $args['description'] );
		}
		if ( ! empty( $args['parent'] ) ) {
			$opts['parent'] = absint( $args['parent'] );
		}
		return wp_insert_term( wp_slash( sanitize_text_field( (string) $args['name'] ) ), sanitize_key( (string) $args['taxonomy'] ), wp_slash( $opts ) );
	}

	public function update_term( $args ) {
		$opts = array();
		foreach ( array( 'name', 'slug', 'description' ) as $k ) {
			if ( isset( $args[ $k ] ) ) {
				$opts[ $k ] = sanitize_text_field( (string) $args[ $k ] );
			}
		}
		return wp_update_term( absint( $args['term_id'] ), sanitize_key( (string) $args['taxonomy'] ), wp_slash( $opts ) );
	}

	public function delete_term( $args ) {
		$res = wp_delete_term( absint( $args['term_id'] ), sanitize_key( (string) $args['taxonomy'] ) );
		return array( 'deleted' => (bool) $res );
	}

	public function assign_terms( $args ) {
		return wp_set_object_terms( absint( $args['post_id'] ), $args['terms'], sanitize_key( (string) $args['taxonomy'] ), ! isset( $args['append'] ) || (bool) $args['append'] );
	}

	public function remove_terms( $args ) {
		$res = wp_remove_object_terms( absint( $args['post_id'] ), $args['terms'], sanitize_key( (string) $args['taxonomy'] ) );
		return array( 'removed' => (bool) $res );
	}

	public function get_post_terms( $args ) {
		$terms = wp_get_object_terms( absint( $args['post_id'] ), sanitize_key( (string) $args['taxonomy'] ) );
		if ( is_wp_error( $terms ) ) {
			return $terms;
		}
		return array_map(
			function ( $t ) {
				return array(
					'term_id' => $t->term_id,
					'name'    => $t->name,
					'slug'    => $t->slug,
				);
			},
			$terms
		);
	}

	public function get_term_meta( $args ) {
		$id = absint( $args['term_id'] );
		if ( ! empty( $args['key'] ) ) {
			return get_term_meta( $id, sanitize_text_field( $args['key'] ), true );
		}
		return get_term_meta( $id );
	}

	public function set_term_meta( $args ) {
		update_term_meta( absint( $args['term_id'] ), sanitize_text_field( (string) $args['key'] ), wp_slash( $args['value'] ) );
		return array( 'updated' => true );
	}

	public function merge_terms( $args ) {
		$tax    = sanitize_key( (string) $args['taxonomy'] );
		$source = absint( $args['source_term_id'] );
		$target = absint( $args['target_term_id'] );
		if ( $source === $target ) {
			return new WP_Error( 'open_mcp_invalid_params', __( 'Source and target are the same term; merging would delete it.', 'open-mcp' ) );
		}
		if ( ! term_exists( $source, $tax ) || ! term_exists( $target, $tax ) ) {
			return new WP_Error( 'not_found', __( 'Both terms must exist in that taxonomy.', 'open-mcp' ) );
		}
		$objs = get_objects_in_term( $source, $tax );
		if ( is_wp_error( $objs ) ) {
			return $objs;
		}
		foreach ( $objs as $post_id ) {
			wp_set_object_terms( (int) $post_id, array( $target ), $tax, true );
		}
		wp_delete_term( $source, $tax );
		return array(
			'merged_objects' => count( $objs ),
			'target_term_id' => $target,
		);
	}
}
