<?php
/**
 * Labs Module: Elementor Website Builder (18 tools)
 *
 * Full read/write page design, container & widget manipulation, global kit
 * design token inspection, templates, page settings, and CSS cache management.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Open_MCP_Module_Elementor {

	/** @var Open_MCP_Core */
	private $core;

	public function __construct( Open_MCP_Core $core ) {
		$this->core = $core;
	}

	public function register() {
		$this->core->register_module(
			'elementor',
			array(
				'name'        => 'Elementor Website Builder',
				'description' => 'Read and design Elementor pages/posts: inspect element trees, add containers & widgets, update styles/settings, read Global Kit tokens, manage templates, and clear CSS cache.',
				'category'    => 'Page Builder',
				'instance'    => $this,
			)
		);

		$tools = array(
			array(
				'name'        => 'elementor_get_status',
				'description' => 'Check Elementor & Elementor Pro installation, version, active Global Kit ID, and registered widget count.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => new stdClass(),
				),
				'callback'    => array( $this, 'get_status' ),
			),
			array(
				'name'        => 'elementor_list_pages',
				'description' => 'List all posts, pages, and templates built with Elementor.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'post_type' => array(
							'type'    => 'string',
							'default' => 'any',
						),
						'limit'     => array(
							'type'    => 'integer',
							'default' => 30,
						),
					),
				),
				'callback'    => array( $this, 'list_pages' ),
			),
			array(
				'name'        => 'elementor_get_data',
				'description' => 'Get the full raw Elementor JSON layout tree (_elementor_data) and page settings for a post or page.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'post_id' ),
					'properties' => array( 'post_id' => array( 'type' => 'integer' ) ),
				),
				'callback'    => array( $this, 'get_data' ),
			),
			array(
				'name'        => 'elementor_get_tree',
				'description' => 'Get a compact, readable structural outline of all containers, sections, columns, and widgets on an Elementor page.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'post_id' ),
					'properties' => array( 'post_id' => array( 'type' => 'integer' ) ),
				),
				'callback'    => array( $this, 'get_tree' ),
			),
			array(
				'name'        => 'elementor_set_data',
				'description' => 'Replace the full Elementor JSON layout (_elementor_data) for a post/page, enable Elementor mode, and regenerate CSS cache.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'post_id', 'elements' ),
					'properties' => array(
						'post_id'  => array( 'type' => 'integer' ),
						'elements' => array(
							'type'        => 'array',
							'description' => 'Array of top-level Elementor container/section objects.',
						),
						'template' => array(
							'type'        => 'string',
							'description' => 'Optional WP page template, e.g. elementor_header_footer or elementor_canvas.',
						),
					),
				),
				'callback'    => array( $this, 'set_data' ),
			),
			array(
				'name'        => 'elementor_get_element',
				'description' => 'Find and inspect a single Elementor container, section, column, or widget by its element_id.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'post_id', 'element_id' ),
					'properties' => array(
						'post_id'    => array( 'type' => 'integer' ),
						'element_id' => array( 'type' => 'string' ),
					),
				),
				'callback'    => array( $this, 'get_element' ),
			),
			array(
				'name'        => 'elementor_update_element',
				'description' => 'Merge new settings (text, links, colors, typography, spacing, layout) into an Elementor element by element_id.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'post_id', 'element_id', 'settings' ),
					'properties' => array(
						'post_id'    => array( 'type' => 'integer' ),
						'element_id' => array( 'type' => 'string' ),
						'settings'   => array( 'type' => 'object' ),
					),
				),
				'callback'    => array( $this, 'update_element' ),
			),
			array(
				'name'        => 'elementor_add_container',
				'description' => 'Add a new Elementor Flexbox Container (top-level or nested inside parent_id) with optional settings and child widgets.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'post_id' ),
					'properties' => array(
						'post_id'   => array( 'type' => 'integer' ),
						'parent_id' => array(
							'type'        => 'string',
							'description' => 'Optional parent container ID; omit for top-level.',
						),
						'position'  => array(
							'type'        => 'integer',
							'description' => 'Optional 0-based insert index.',
						),
						'settings'  => array(
							'type'        => 'object',
							'description' => 'Elementor container settings (flex_direction, padding, background_color, etc.).',
						),
						'elements'  => array(
							'type'        => 'array',
							'description' => 'Optional child elements/widgets.',
						),
					),
				),
				'callback'    => array( $this, 'add_container' ),
			),
			array(
				'name'        => 'elementor_add_widget',
				'description' => 'Insert a new Elementor widget (heading, text-editor, image, button, icon-box, spacer, divider, html, shortcode, etc.) into a container or column.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'post_id', 'parent_id', 'widget_type' ),
					'properties' => array(
						'post_id'     => array( 'type' => 'integer' ),
						'parent_id'   => array(
							'type'        => 'string',
							'description' => 'Target container or column element_id.',
						),
						'widget_type' => array(
							'type'        => 'string',
							'description' => 'e.g. heading, text-editor, image, button, video, spacer, html.',
						),
						'settings'    => array( 'type' => 'object' ),
						'position'    => array( 'type' => 'integer' ),
					),
				),
				'callback'    => array( $this, 'add_widget' ),
			),
			array(
				'name'        => 'elementor_delete_element',
				'description' => 'Delete an Elementor container, section, column, or widget by element_id.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'post_id', 'element_id' ),
					'properties' => array(
						'post_id'    => array( 'type' => 'integer' ),
						'element_id' => array( 'type' => 'string' ),
					),
				),
				'callback'    => array( $this, 'delete_element' ),
			),
			array(
				'name'        => 'elementor_move_element',
				'description' => 'Move an Elementor element to a different container/column (or reorder at top level).',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'post_id', 'element_id' ),
					'properties' => array(
						'post_id'          => array( 'type' => 'integer' ),
						'element_id'       => array( 'type' => 'string' ),
						'target_parent_id' => array(
							'type'        => 'string',
							'description' => 'Omit or empty for top-level.',
						),
						'position'         => array( 'type' => 'integer' ),
					),
				),
				'callback'    => array( $this, 'move_element' ),
			),
			array(
				'name'        => 'elementor_duplicate_element',
				'description' => 'Deep-clone an Elementor container, section, or widget (with fresh unique IDs) immediately after the original.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'post_id', 'element_id' ),
					'properties' => array(
						'post_id'    => array( 'type' => 'integer' ),
						'element_id' => array( 'type' => 'string' ),
					),
				),
				'callback'    => array( $this, 'duplicate_element' ),
			),
			array(
				'name'        => 'elementor_find_and_replace_text',
				'description' => 'Find and replace text across the settings of every element on an Elementor page (element IDs and types are never touched). Use a specific search string: short words can also match setting values such as alignment or URLs.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'post_id', 'search', 'replace' ),
					'properties' => array(
						'post_id' => array( 'type' => 'integer' ),
						'search'  => array( 'type' => 'string' ),
						'replace' => array( 'type' => 'string' ),
					),
				),
				'callback'    => array( $this, 'find_and_replace_text' ),
			),
			array(
				'name'        => 'elementor_get_page_settings',
				'description' => 'Read Elementor page-level settings (_elementor_page_settings) and WordPress page template.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'post_id' ),
					'properties' => array( 'post_id' => array( 'type' => 'integer' ) ),
				),
				'callback'    => array( $this, 'get_page_settings' ),
			),
			array(
				'name'        => 'elementor_update_page_settings',
				'description' => 'Update Elementor page-level settings (hide_title, background, custom_css) and/or page template (elementor_header_footer, elementor_canvas).',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'post_id' ),
					'properties' => array(
						'post_id'       => array( 'type' => 'integer' ),
						'page_settings' => array( 'type' => 'object' ),
						'wp_template'   => array( 'type' => 'string' ),
					),
				),
				'callback'    => array( $this, 'update_page_settings' ),
			),
			array(
				'name'        => 'elementor_get_kit_styles',
				'description' => 'Read the active Elementor Global Kit colors, typography, container width, and global design tokens.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => new stdClass(),
				),
				'callback'    => array( $this, 'get_kit_styles' ),
			),
			array(
				'name'        => 'elementor_list_templates',
				'description' => 'List saved Elementor Library templates (pages, sections, containers, headers, footers).',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'limit' => array(
							'type'    => 'integer',
							'default' => 30,
						),
					),
				),
				'callback'    => array( $this, 'list_templates' ),
			),
			array(
				'name'        => 'elementor_clear_css_cache',
				'description' => 'Clear and regenerate Elementor compiled CSS cache for a specific post_id or site-wide.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array( 'post_id' => array( 'type' => 'integer' ) ),
				),
				'callback'    => array( $this, 'clear_css_cache' ),
			),
		);

		foreach ( $tools as $tool ) {
			$tool['module'] = 'elementor';
			$this->core->register_tool( $tool );
		}
	}

	/**
	 * Whether an element type may sit at the top level of a page.
	 *
	 * Classic layouts use container/section; Elementor 4 atomic layouts use e-flexbox, e-div-block, e-grid.
	 * Widgets and columns always need a parent.
	 *
	 * @param string $type Element type (elType).
	 * @return bool
	 */
	private function can_be_top_level( $type ) {
		if ( '' === $type || 'widget' === $type || 'column' === $type ) {
			return false;
		}
		if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->elements_manager ) ) {
			try {
				return null !== \Elementor\Plugin::$instance->elements_manager->get_element_types( $type );
			} catch ( Throwable $e ) {
				return false;
			}
		}
		return in_array( $type, array( 'container', 'section', 'e-flexbox', 'e-div-block', 'e-grid' ), true );
	}

	/**
	 * Widget types in a tree that the running Elementor does not know. Elementor silently skips these on render.
	 *
	 * @param array $elements Elements array.
	 * @return string[] Unknown widget type names (empty when Elementor is inactive, as nothing can be checked).
	 */
	private function unknown_widget_types( $elements ) {
		if ( ! class_exists( '\Elementor\Plugin' ) || ! isset( \Elementor\Plugin::$instance->widgets_manager ) || ! is_array( $elements ) ) {
			return array();
		}
		$unknown = array();
		foreach ( $elements as $el ) {
			if ( ! is_array( $el ) ) {
				continue;
			}
			if ( isset( $el['elType'] ) && 'widget' === $el['elType'] ) {
				$type = isset( $el['widgetType'] ) ? (string) $el['widgetType'] : '';
				try {
					if ( '' === $type || ! \Elementor\Plugin::$instance->widgets_manager->get_widget_types( $type ) ) {
						$unknown[] = $type;
					}
				} catch ( Throwable $e ) {
					$unknown[] = $type;
				}
			}
			if ( ! empty( $el['elements'] ) ) {
				$unknown = array_merge( $unknown, $this->unknown_widget_types( $el['elements'] ) );
			}
		}
		return array_values( array_unique( $unknown ) );
	}

	/**
	 * Add a warning to a tool result when a layout uses widget types Elementor will not render.
	 *
	 * @param array $result   Tool result.
	 * @param array $elements Elements that were just saved.
	 * @return array
	 */
	private function with_widget_warning( $result, $elements ) {
		$unknown = $this->unknown_widget_types( $elements );
		if ( $unknown ) {
			/* translators: %s: comma-separated widget type names. */
			$result['warning'] = sprintf( __( 'Saved, but this site\'s Elementor does not have these widget types and will not show them: %s', 'open-mcp' ), implode( ', ', $unknown ) );
		}
		return $result;
	}

	/**
	 * Generate a unique 7-character hex Elementor element ID.
	 *
	 * @return string
	 */
	private function generate_id() {
		return substr( md5( uniqid( wp_generate_password( 8, false ), true ) ), 0, 7 );
	}

	/**
	 * Normalize an Elementor element tree recursively so every node has a valid ID, settings, and elements array.
	 *
	 * @param array $elements Elements array.
	 * @param bool  $force_new_ids Regenerate all IDs (used when duplicating).
	 * @return array
	 */
	private function normalize_elements( $elements, $force_new_ids = false ) {
		if ( ! is_array( $elements ) ) {
			return array();
		}
		$out = array();
		foreach ( $elements as $el ) {
			if ( ! is_array( $el ) ) {
				continue;
			}
			$el['id']       = ( $force_new_ids || empty( $el['id'] ) ) ? $this->generate_id() : sanitize_key( (string) $el['id'] );
			$el['elType']   = ! empty( $el['elType'] ) ? sanitize_key( (string) $el['elType'] ) : 'container';
			$el['settings'] = ( isset( $el['settings'] ) && is_array( $el['settings'] ) ) ? $el['settings'] : array();
			$el['elements'] = isset( $el['elements'] ) ? $this->normalize_elements( $el['elements'], $force_new_ids ) : array();
			$out[]          = $el;
		}
		return $out;
	}

	/**
	 * Read decoded _elementor_data array for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array
	 */
	private function read_elements( $post_id ) {
		$raw = get_post_meta( $post_id, '_elementor_data', true );
		if ( is_array( $raw ) ) {
			return $raw;
		}
		if ( is_string( $raw ) && '' !== trim( $raw ) ) {
			$decoded = json_decode( $raw, true );
			if ( is_array( $decoded ) ) {
				return $decoded;
			}
		}
		return array();
	}

	/**
	 * Load the post and its element tree for a write.
	 *
	 * Refuses missing posts and revisions, and refuses to continue when the stored layout exists but cannot
	 * be decoded: carrying on would save an (almost) empty tree over a page that might still be recoverable.
	 *
	 * @param int $post_id Post ID.
	 * @return array|WP_Error Elements array.
	 */
	private function load_elements_for_write( $post_id ) {
		$post = $this->get_target_post( $post_id );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$raw = get_post_meta( $post_id, '_elementor_data', true );
		if ( is_string( $raw ) && '' !== trim( $raw ) && ! is_array( json_decode( $raw, true ) ) ) {
			return new WP_Error( 'corrupt_elementor_data', __( 'The stored Elementor layout for this post could not be decoded, so nothing was changed. Restore a revision or snapshot, or replace the whole layout with elementor_set_data.', 'open-mcp' ) );
		}
		return $this->read_elements( $post_id );
	}

	/**
	 * Get a post that Elementor data may be written to.
	 *
	 * @param int $post_id Post ID.
	 * @return WP_Post|WP_Error
	 */
	private function get_target_post( $post_id ) {
		$post = $post_id > 0 ? get_post( $post_id ) : null;
		if ( ! $post ) {
			return new WP_Error( 'not_found', 'Post not found.' );
		}
		if ( in_array( $post->post_type, array( 'revision', 'attachment', 'nav_menu_item' ), true ) ) {
			return new WP_Error( 'invalid_post', __( 'Elementor layouts cannot be written to revisions, attachments or menu items.', 'open-mcp' ) );
		}
		return $post;
	}

	/**
	 * Validate a WordPress page template name.
	 *
	 * @param string  $template Template file or slug.
	 * @param WP_Post $post     Post it will be applied to.
	 * @return string|WP_Error
	 */
	private function check_template( $template, $post ) {
		$template = sanitize_text_field( (string) $template );
		if ( '' === $template || 'default' === $template ) {
			return 'default';
		}
		$known = array_merge( array( 'elementor_canvas', 'elementor_header_footer', 'elementor_theme' ), array_keys( wp_get_theme()->get_page_templates( $post, $post->post_type ) ) );
		if ( 0 !== validate_file( $template ) || ! in_array( $template, $known, true ) ) {
			/* translators: %s: comma-separated template names. */
			return new WP_Error( 'invalid_template', sprintf( __( 'Unknown page template. Available: %s', 'open-mcp' ), implode( ', ', array_merge( array( 'default' ), $known ) ) ) );
		}
		return $template;
	}

	/**
	 * Save Elementor JSON data safely using wp_slash() and clear Elementor CSS cache.
	 *
	 * @param int    $post_id  Post ID.
	 * @param array  $elements Normalized Elementor elements array.
	 * @param string $template Optional WP page template.
	 * @return true|WP_Error
	 */
	private function save_elements( $post_id, $elements, $template = '' ) {
		$post = $this->get_target_post( $post_id );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		if ( '' !== $template ) {
			$template = $this->check_template( $template, $post );
			if ( is_wp_error( $template ) ) {
				return $template;
			}
		}

		$normalized = Open_MCP_Core::filter_untrusted_html( $this->normalize_elements( $elements, false ) );
		$json       = wp_json_encode( $normalized );
		if ( false === $json ) {
			return new WP_Error( 'json_encode_failed', 'Failed to encode Elementor JSON data.' );
		}

		// wp_slash() is required because update_post_meta() calls wp_unslash() internally.
		update_post_meta( $post_id, '_elementor_data', wp_slash( $json ) );
		update_post_meta( $post_id, '_elementor_edit_mode', 'builder' );

		if ( ! get_post_meta( $post_id, '_elementor_template_type', true ) ) {
			$tpl_type = ( 'page' === $post->post_type ) ? 'wp-page' : 'wp-post';
			update_post_meta( $post_id, '_elementor_template_type', $tpl_type );
		}

		// Record the real Elementor version; only invent one if the page has none (Elementor is inactive).
		if ( defined( 'ELEMENTOR_VERSION' ) ) {
			update_post_meta( $post_id, '_elementor_version', ELEMENTOR_VERSION );
		} elseif ( ! get_post_meta( $post_id, '_elementor_version', true ) ) {
			update_post_meta( $post_id, '_elementor_version', '3.25.0' );
		}

		// Touch post_modified so caches and revisions stay fresh.
		wp_update_post(
			array(
				'ID'                => $post_id,
				'post_modified'     => current_time( 'mysql' ),
				'post_modified_gmt' => current_time( 'mysql', 1 ),
			)
		);

		// Set after wp_update_post(), which resets templates the active theme does not list.
		if ( '' !== $template ) {
			update_post_meta( $post_id, '_wp_page_template', $template );
		}

		$this->flush_elementor_css( $post_id );
		return true;
	}

	/**
	 * Clear compiled Elementor CSS cache for a post (or globally).
	 *
	 * @param int $post_id Optional post ID.
	 */
	public function flush_elementor_css( $post_id = 0 ) {
		if ( $post_id > 0 ) {
			delete_post_meta( $post_id, '_elementor_css' );
			// Elementor serves rendered HTML and asset lists from these; left in place, visitors keep seeing the old layout.
			delete_post_meta( $post_id, '_elementor_element_cache' );
			delete_post_meta( $post_id, '_elementor_page_assets' );
			if ( class_exists( '\Elementor\Core\Files\CSS\Post' ) ) {
				try {
					$css_file = \Elementor\Core\Files\CSS\Post::create( $post_id );
					if ( $css_file && method_exists( $css_file, 'update' ) ) {
						$css_file->update();
					}
				} catch ( Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
					// Ignore if Elementor CSS generator throws in headless context.
				}
			}
		}
		// Regenerating every page's CSS is expensive; only do it for an explicit site-wide clear.
		if ( $post_id <= 0 && class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) ) {
			try {
				\Elementor\Plugin::$instance->files_manager->clear_cache();
			} catch ( Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
				// Non-fatal.
			}
		}
	}

	/**
	 * Recursive helper: build a compact outline of elements.
	 *
	 * @param array $elements Elements array.
	 * @param int   $depth    Nesting depth.
	 * @return array
	 */
	private function build_tree_outline( $elements, $depth = 0 ) {
		$out = array();
		foreach ( $elements as $idx => $el ) {
			$settings = isset( $el['settings'] ) && is_array( $el['settings'] ) ? $el['settings'] : array();
			$preview  = '';
			if ( isset( $settings['title'] ) ) {
				$preview = wp_strip_all_tags( (string) $settings['title'] );
			} elseif ( isset( $settings['editor'] ) ) {
				$preview = wp_trim_words( wp_strip_all_tags( (string) $settings['editor'] ), 18 );
			} elseif ( isset( $settings['text'] ) ) {
				$preview = wp_strip_all_tags( (string) $settings['text'] );
			} elseif ( isset( $settings['image']['url'] ) ) {
				$preview = (string) $settings['image']['url'];
			}

			$node = array(
				'id'         => isset( $el['id'] ) ? $el['id'] : '',
				'index'      => $idx,
				'depth'      => $depth,
				'elType'     => isset( $el['elType'] ) ? $el['elType'] : '',
				'widgetType' => isset( $el['widgetType'] ) ? $el['widgetType'] : null,
				'preview'    => $preview,
			);
			if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) ) {
				$node['children'] = $this->build_tree_outline( $el['elements'], $depth + 1 );
			}
			$out[] = $node;
		}
		return $out;
	}

	private function find_element_recursive( $elements, $target_id ) {
		foreach ( $elements as $el ) {
			if ( isset( $el['id'] ) && $el['id'] === $target_id ) {
				return $el;
			}
			if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) ) {
				$found = $this->find_element_recursive( $el['elements'], $target_id );
				if ( null !== $found ) {
					return $found;
				}
			}
		}
		return null;
	}

	private function update_element_recursive( &$elements, $target_id, $new_settings ) {
		foreach ( $elements as &$el ) {
			if ( isset( $el['id'] ) && $el['id'] === $target_id ) {
				$current        = isset( $el['settings'] ) && is_array( $el['settings'] ) ? $el['settings'] : array();
				$el['settings'] = array_merge( $current, $new_settings );
				return true;
			}
			if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) ) {
				if ( $this->update_element_recursive( $el['elements'], $target_id, $new_settings ) ) {
					return true;
				}
			}
		}
		return false;
	}

	private function insert_into_parent_recursive( &$elements, $parent_id, $new_el, $position = null ) {
		foreach ( $elements as &$el ) {
			if ( isset( $el['id'] ) && $el['id'] === $parent_id ) {
				// Ordinary widgets cannot contain elements; Elementor's nested widgets (tabs, accordion) can.
				if ( isset( $el['elType'] ) && 'widget' === $el['elType'] && empty( $el['elements'] ) && 0 !== strpos( isset( $el['widgetType'] ) ? (string) $el['widgetType'] : '', 'nested-' ) ) {
					return false;
				}
				if ( ! isset( $el['elements'] ) || ! is_array( $el['elements'] ) ) {
					$el['elements'] = array();
				}
				if ( null !== $position && is_numeric( $position ) ) {
					array_splice( $el['elements'], max( 0, (int) $position ), 0, array( $new_el ) );
				} else {
					$el['elements'][] = $new_el;
				}
				return true;
			}
			if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) ) {
				if ( $this->insert_into_parent_recursive( $el['elements'], $parent_id, $new_el, $position ) ) {
					return true;
				}
			}
		}
		return false;
	}

	private function remove_element_recursive( &$elements, $target_id ) {
		$elements = array_values( $elements ); // array_splice() works on positions, so make keys match them.
		foreach ( $elements as $idx => &$el ) {
			if ( isset( $el['id'] ) && $el['id'] === $target_id ) {
				$removed = $el;
				unset( $el );
				array_splice( $elements, $idx, 1 );
				return $removed;
			}
			if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) ) {
				$removed = $this->remove_element_recursive( $el['elements'], $target_id );
				if ( null !== $removed ) {
					return $removed;
				}
			}
		}
		return null;
	}

	private function duplicate_element_recursive( &$elements, $target_id ) {
		$elements = array_values( $elements );
		foreach ( $elements as $idx => &$el ) {
			if ( isset( $el['id'] ) && $el['id'] === $target_id ) {
				$cloned_list = $this->normalize_elements( array( $el ), true );
				$clone       = $cloned_list[0];
				unset( $el );
				array_splice( $elements, $idx + 1, 0, array( $clone ) );
				return $clone['id'];
			}
			if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) ) {
				$new_id = $this->duplicate_element_recursive( $el['elements'], $target_id );
				if ( null !== $new_id ) {
					return $new_id;
				}
			}
		}
		return null;
	}

	/**
	 * Find and replace inside element settings only, walking the tree. Structural fields (id, elType,
	 * widgetType, isInner) are left alone so a search for "container" or "heading" can't break the layout.
	 *
	 * @param array  $elements Elements.
	 * @param string $search   Search string.
	 * @param string $replace  Replacement.
	 * @param int    $count    Replacement counter.
	 * @return array
	 */
	private function replace_in_settings( $elements, $search, $replace, &$count ) {
		foreach ( $elements as $i => $el ) {
			if ( ! is_array( $el ) ) {
				continue;
			}
			if ( isset( $el['settings'] ) && is_array( $el['settings'] ) ) {
				$elements[ $i ]['settings'] = $this->replace_strings_recursive( $el['settings'], $search, $replace, $count );
			}
			if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) ) {
				$elements[ $i ]['elements'] = $this->replace_in_settings( $el['elements'], $search, $replace, $count );
			}
		}
		return $elements;
	}

	private function replace_strings_recursive( $value, $search, $replace, &$count ) {
		if ( is_string( $value ) ) {
			$c      = 0;
			$out    = str_replace( $search, $replace, $value, $c );
			$count += $c;
			return $out;
		}
		if ( is_array( $value ) ) {
			foreach ( $value as $k => $v ) {
				$value[ $k ] = $this->replace_strings_recursive( $v, $search, $replace, $count );
			}
		}
		return $value;
	}

	// ---- Tool Callbacks ----

	public function get_status() {
		$active     = defined( 'ELEMENTOR_VERSION' );
		$pro_active = defined( 'ELEMENTOR_PRO_VERSION' );
		$kit_id     = (int) get_option( 'elementor_active_kit', 0 );
		$widgets    = 0;
		if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->widgets_manager ) ) {
			$widgets = count( \Elementor\Plugin::$instance->widgets_manager->get_widget_types() );
		}
		return array(
			'elementor_active'      => $active,
			'elementor_version'     => $active ? ELEMENTOR_VERSION : null,
			'elementor_pro_active'  => $pro_active,
			'elementor_pro_version' => $pro_active ? ELEMENTOR_PRO_VERSION : null,
			'active_kit_id'         => $kit_id,
			'registered_widgets'    => $widgets,
		);
	}

	public function list_pages( $args ) {
		$q = new WP_Query(
			array(
				'post_type'      => ! empty( $args['post_type'] ) ? sanitize_key( $args['post_type'] ) : 'any',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'posts_per_page' => min( 100, max( 1, isset( $args['limit'] ) ? absint( $args['limit'] ) : 30 ) ),
				'meta_key'       => '_elementor_edit_mode',
				'meta_value'     => 'builder',
			)
		);
		return array_map(
			function ( $p ) {
				return array(
					'id'       => $p->ID,
					'title'    => $p->post_title,
					'type'     => $p->post_type,
					'status'   => $p->post_status,
					'template' => get_post_meta( $p->ID, '_wp_page_template', true ),
					'modified' => $p->post_modified,
					'url'      => get_permalink( $p->ID ),
					'edit_url' => admin_url( 'post.php?post=' . $p->ID . '&action=elementor' ),
				);
			},
			$q->posts
		);
	}

	public function get_data( $args ) {
		$post_id = absint( $args['post_id'] );
		$post    = get_post( $post_id );
		if ( ! $post ) {
			return new WP_Error( 'not_found', 'Post not found.' );
		}
		return array(
			'post_id'       => $post_id,
			'title'         => $post->post_title,
			'edit_mode'     => get_post_meta( $post_id, '_elementor_edit_mode', true ),
			'template_type' => get_post_meta( $post_id, '_elementor_template_type', true ),
			'wp_template'   => get_post_meta( $post_id, '_wp_page_template', true ),
			'page_settings' => is_array( get_post_meta( $post_id, '_elementor_page_settings', true ) ) ? get_post_meta( $post_id, '_elementor_page_settings', true ) : array(),
			'elements'      => $this->read_elements( $post_id ),
		);
	}

	public function get_tree( $args ) {
		$post_id = absint( $args['post_id'] );
		$post    = get_post( $post_id );
		if ( ! $post ) {
			return new WP_Error( 'not_found', 'Post not found.' );
		}
		$elements = $this->read_elements( $post_id );
		return array(
			'post_id'   => $post_id,
			'title'     => $post->post_title,
			'edit_mode' => get_post_meta( $post_id, '_elementor_edit_mode', true ),
			'tree'      => $this->build_tree_outline( $elements ),
		);
	}

	public function set_data( $args ) {
		$post_id  = absint( $args['post_id'] );
		$elements = isset( $args['elements'] ) && is_array( $args['elements'] ) ? $args['elements'] : array();
		$template = isset( $args['template'] ) ? (string) $args['template'] : '';

		// Elementor only renders containers or sections at the top level of a page; anything else breaks the editor.
		foreach ( $elements as $top ) {
			$type = ( is_array( $top ) && ! empty( $top['elType'] ) ) ? sanitize_key( (string) $top['elType'] ) : 'container';
			if ( ! is_array( $top ) || ! $this->can_be_top_level( $type ) ) {
				return new WP_Error( 'invalid_structure', __( 'Top-level Elementor elements must be layout elements such as container, section, e-flexbox or e-div-block. Put widgets inside one of those.', 'open-mcp' ) );
			}
		}

		$res = $this->save_elements( $post_id, $elements, $template );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return $this->with_widget_warning(
			array(
				'updated'            => true,
				'post_id'            => $post_id,
				'top_level_elements' => count( $elements ),
				'url'                => get_permalink( $post_id ),
				'elementor_edit_url' => admin_url( 'post.php?post=' . $post_id . '&action=elementor' ),
			),
			$elements
		);
	}

	public function get_element( $args ) {
		if ( ! get_post( absint( $args['post_id'] ) ) ) {
			return new WP_Error( 'not_found', 'Post not found.' );
		}
		$elements = $this->read_elements( absint( $args['post_id'] ) );
		$found    = $this->find_element_recursive( $elements, (string) $args['element_id'] );
		if ( null === $found ) {
			return new WP_Error( 'not_found', 'Element ID not found on this page.' );
		}
		return $found;
	}

	public function update_element( $args ) {
		$post_id  = absint( $args['post_id'] );
		$elements = $this->load_elements_for_write( $post_id );
		if ( is_wp_error( $elements ) ) {
			return $elements;
		}
		$settings = isset( $args['settings'] ) && is_array( $args['settings'] ) ? $args['settings'] : array();

		if ( ! $this->update_element_recursive( $elements, (string) $args['element_id'], $settings ) ) {
			return new WP_Error( 'not_found', 'Element ID not found on this page.' );
		}
		$res = $this->save_elements( $post_id, $elements );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return array(
			'updated'    => true,
			'post_id'    => $post_id,
			'element_id' => (string) $args['element_id'],
		);
	}

	public function add_container( $args ) {
		$post_id  = absint( $args['post_id'] );
		$elements = $this->load_elements_for_write( $post_id );
		if ( is_wp_error( $elements ) ) {
			return $elements;
		}
		$new_id   = $this->generate_id();
		$children = isset( $args['elements'] ) && is_array( $args['elements'] ) ? $this->normalize_elements( $args['elements'] ) : array();

		$container = array(
			'id'       => $new_id,
			'elType'   => 'container',
			'settings' => isset( $args['settings'] ) && is_array( $args['settings'] ) ? $args['settings'] : array(),
			'elements' => $children,
			'isInner'  => ! empty( $args['parent_id'] ),
		);

		$pos = isset( $args['position'] ) ? $args['position'] : null;
		if ( ! empty( $args['parent_id'] ) ) {
			if ( ! $this->insert_into_parent_recursive( $elements, (string) $args['parent_id'], $container, $pos ) ) {
				return new WP_Error( 'parent_not_found', 'Parent container ID not found (or it is a widget, which cannot hold other elements).' );
			}
		} elseif ( null !== $pos && is_numeric( $pos ) ) {
				array_splice( $elements, max( 0, (int) $pos ), 0, array( $container ) );
		} else {
			$elements[] = $container;
		}

		$res = $this->save_elements( $post_id, $elements );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return array(
			'added'        => true,
			'post_id'      => $post_id,
			'container_id' => $new_id,
		);
	}

	public function add_widget( $args ) {
		$post_id  = absint( $args['post_id'] );
		$elements = $this->load_elements_for_write( $post_id );
		if ( is_wp_error( $elements ) ) {
			return $elements;
		}
		$new_id = $this->generate_id();
		if ( '' === sanitize_key( (string) $args['widget_type'] ) ) {
			return new WP_Error( 'open_mcp_invalid_params', __( 'widget_type is required, for example heading or text-editor.', 'open-mcp' ) );
		}

		$widget = array(
			'id'         => $new_id,
			'elType'     => 'widget',
			'widgetType' => sanitize_key( (string) $args['widget_type'] ),
			'settings'   => isset( $args['settings'] ) && is_array( $args['settings'] ) ? $args['settings'] : array(),
			'elements'   => array(),
		);

		$pos = isset( $args['position'] ) ? $args['position'] : null;
		if ( ! $this->insert_into_parent_recursive( $elements, (string) $args['parent_id'], $widget, $pos ) ) {
			return new WP_Error( 'parent_not_found', 'Target parent container/column ID not found (or it is a widget, which cannot hold other elements).' );
		}

		$res = $this->save_elements( $post_id, $elements );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return $this->with_widget_warning(
			array(
				'added'       => true,
				'post_id'     => $post_id,
				'widget_id'   => $new_id,
				'widget_type' => $widget['widgetType'],
			),
			array( $widget )
		);
	}

	public function delete_element( $args ) {
		$post_id  = absint( $args['post_id'] );
		$elements = $this->load_elements_for_write( $post_id );
		if ( is_wp_error( $elements ) ) {
			return $elements;
		}
		$removed = $this->remove_element_recursive( $elements, (string) $args['element_id'] );
		if ( null === $removed ) {
			return new WP_Error( 'not_found', 'Element ID not found.' );
		}
		$res = $this->save_elements( $post_id, $elements );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return array(
			'deleted'    => true,
			'post_id'    => $post_id,
			'element_id' => (string) $args['element_id'],
		);
	}

	public function move_element( $args ) {
		$post_id  = absint( $args['post_id'] );
		$elements = $this->load_elements_for_write( $post_id );
		if ( is_wp_error( $elements ) ) {
			return $elements;
		}
		$removed = $this->remove_element_recursive( $elements, (string) $args['element_id'] );
		if ( null === $removed ) {
			return new WP_Error( 'not_found', 'Element ID not found.' );
		}

		$pos       = isset( $args['position'] ) ? $args['position'] : null;
		$target_id = isset( $args['target_parent_id'] ) ? (string) $args['target_parent_id'] : '';
		if ( '' === $target_id && ( ! isset( $removed['elType'] ) || ! $this->can_be_top_level( (string) $removed['elType'] ) ) ) {
			return new WP_Error( 'invalid_structure', __( 'Only containers and sections can sit at the top level. Give a target_parent_id for widgets and columns.', 'open-mcp' ) );
		}
		if ( isset( $removed['elType'] ) && 'container' === $removed['elType'] ) {
			$removed['isInner'] = ( '' !== $target_id );
		}
		if ( '' !== $target_id ) {
			if ( ! $this->insert_into_parent_recursive( $elements, $target_id, $removed, $pos ) ) {
				return new WP_Error( 'target_not_found', 'Target parent not found. It must be a container or column that is not inside the element being moved.' );
			}
		} elseif ( null !== $pos && is_numeric( $pos ) ) {
				array_splice( $elements, max( 0, (int) $pos ), 0, array( $removed ) );
		} else {
			$elements[] = $removed;
		}

		$res = $this->save_elements( $post_id, $elements );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return array(
			'moved'      => true,
			'post_id'    => $post_id,
			'element_id' => (string) $args['element_id'],
		);
	}

	public function duplicate_element( $args ) {
		$post_id  = absint( $args['post_id'] );
		$elements = $this->load_elements_for_write( $post_id );
		if ( is_wp_error( $elements ) ) {
			return $elements;
		}
		$new_id = $this->duplicate_element_recursive( $elements, (string) $args['element_id'] );
		if ( null === $new_id ) {
			return new WP_Error( 'not_found', 'Element ID not found.' );
		}
		$res = $this->save_elements( $post_id, $elements );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return array(
			'duplicated'     => true,
			'source_id'      => (string) $args['element_id'],
			'new_element_id' => $new_id,
		);
	}

	public function find_and_replace_text( $args ) {
		$post_id  = absint( $args['post_id'] );
		$elements = $this->load_elements_for_write( $post_id );
		if ( is_wp_error( $elements ) ) {
			return $elements;
		}
		if ( '' === (string) $args['search'] ) {
			return new WP_Error( 'open_mcp_invalid_params', __( 'The search string cannot be empty.', 'open-mcp' ) );
		}
		$count   = 0;
		$updated = $this->replace_in_settings( $elements, (string) $args['search'], (string) $args['replace'], $count );
		if ( 0 === $count ) {
			return array(
				'updated'      => false,
				'replacements' => 0,
			);
		}
		$res = $this->save_elements( $post_id, $updated );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return array(
			'updated'      => true,
			'post_id'      => $post_id,
			'replacements' => $count,
		);
	}

	public function get_page_settings( $args ) {
		$post_id = absint( $args['post_id'] );
		if ( ! get_post( $post_id ) ) {
			return new WP_Error( 'not_found', 'Post not found.' );
		}
		return array(
			'post_id'       => $post_id,
			'wp_template'   => get_post_meta( $post_id, '_wp_page_template', true ),
			'page_settings' => is_array( get_post_meta( $post_id, '_elementor_page_settings', true ) ) ? get_post_meta( $post_id, '_elementor_page_settings', true ) : array(),
		);
	}

	public function update_page_settings( $args ) {
		$post_id = absint( $args['post_id'] );
		$post    = $this->get_target_post( $post_id );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$template = '';
		if ( ! empty( $args['wp_template'] ) ) {
			$template = $this->check_template( (string) $args['wp_template'], $post );
			if ( is_wp_error( $template ) ) {
				return $template;
			}
		}
		if ( '' === $template && ( ! isset( $args['page_settings'] ) || ! is_array( $args['page_settings'] ) || ! $args['page_settings'] ) ) {
			return new WP_Error( 'nothing_to_update', __( 'Pass page_settings (an object) and/or wp_template.', 'open-mcp' ) );
		}
		if ( isset( $args['page_settings'] ) && is_array( $args['page_settings'] ) ) {
			$current = get_post_meta( $post_id, '_elementor_page_settings', true );
			$merged  = array_merge( is_array( $current ) ? $current : array(), Open_MCP_Core::filter_untrusted_html( $args['page_settings'] ) );
			update_post_meta( $post_id, '_elementor_page_settings', wp_slash( $merged ) );
		}
		if ( '' !== $template ) {
			update_post_meta( $post_id, '_wp_page_template', $template );
		}
		$this->flush_elementor_css( $post_id );
		return array(
			'updated' => true,
			'post_id' => $post_id,
		);
	}

	public function get_kit_styles() {
		$kit_id = (int) get_option( 'elementor_active_kit', 0 );
		if ( ! $kit_id ) {
			return array(
				'active_kit_id' => 0,
				'settings'      => array(),
			);
		}
		$settings = get_post_meta( $kit_id, '_elementor_page_settings', true );
		return array(
			'active_kit_id' => $kit_id,
			'settings'      => is_array( $settings ) ? $settings : array(),
		);
	}

	public function list_templates( $args ) {
		$posts = get_posts(
			array(
				'post_type'      => 'elementor_library',
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => min( 100, max( 1, isset( $args['limit'] ) ? absint( $args['limit'] ) : 30 ) ),
			)
		);
		return array_map(
			function ( $p ) {
				return array(
					'id'            => $p->ID,
					'title'         => $p->post_title,
					'template_type' => get_post_meta( $p->ID, '_elementor_template_type', true ),
					'modified'      => $p->post_modified,
				);
			},
			$posts
		);
	}

	public function clear_css_cache( $args ) {
		$post_id = ! empty( $args['post_id'] ) ? absint( $args['post_id'] ) : 0;
		$this->flush_elementor_css( $post_id );
		return array(
			'cleared' => true,
			'post_id' => $post_id,
		);
	}
}
