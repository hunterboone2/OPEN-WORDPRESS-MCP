<?php
/**
 * Labs Module: Media Library (12 tools)
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Open_MCP_Module_Media {

	/** @var Open_MCP_Core */
	private $core;

	public function __construct( Open_MCP_Core $core ) {
		$this->core = $core;
	}

	public function register() {
		$this->core->register_module(
			'media',
			array(
				'name'        => 'Media Library',
				'description' => 'Upload, inspect, search, update alt text, assign featured images, and audit media assets.',
				'category'    => 'Media',
				'instance'    => $this,
			)
		);

		$tools = array(
			array(
				'name'        => 'media_list',
				'description' => 'List media library attachments with optional MIME type and search filters.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'mime_type' => array( 'type' => 'string' ),
						'search'    => array( 'type' => 'string' ),
						'limit'     => array(
							'type'    => 'integer',
							'default' => 25,
						),
						'paged'     => array(
							'type'    => 'integer',
							'default' => 1,
						),
					),
				),
				'callback'    => array( $this, 'media_list' ),
			),
			array(
				'name'        => 'media_get',
				'description' => 'Get full metadata, URL, alt text, and dimensions of a media attachment.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'attachment_id' ),
					'properties' => array( 'attachment_id' => array( 'type' => 'integer' ) ),
				),
				'callback'    => array( $this, 'media_get' ),
			),
			array(
				'name'        => 'media_update',
				'description' => 'Update title, caption, description, or alt text on a media item.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'attachment_id' ),
					'properties' => array(
						'attachment_id' => array( 'type' => 'integer' ),
						'title'         => array( 'type' => 'string' ),
						'caption'       => array( 'type' => 'string' ),
						'description'   => array( 'type' => 'string' ),
						'alt_text'      => array( 'type' => 'string' ),
					),
				),
				'callback'    => array( $this, 'media_update' ),
			),
			array(
				'name'        => 'media_delete',
				'description' => 'Permanently delete a media attachment.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'attachment_id' ),
					'properties' => array( 'attachment_id' => array( 'type' => 'integer' ) ),
				),
				'callback'    => array( $this, 'media_delete' ),
			),
			array(
				'name'        => 'media_upload_from_url',
				'description' => 'Sideload an image or file from a remote URL into the Media Library.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'url' ),
					'properties' => array(
						'url'      => array( 'type' => 'string' ),
						'post_id'  => array(
							'type'    => 'integer',
							'default' => 0,
						),
						'title'    => array( 'type' => 'string' ),
						'alt_text' => array( 'type' => 'string' ),
					),
				),
				'callback'    => array( $this, 'media_upload_from_url' ),
			),
			array(
				'name'        => 'media_upload_base64',
				'description' => 'Upload a base64-encoded file into the Media Library.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'filename', 'base64_data' ),
					'properties' => array(
						'filename'    => array( 'type' => 'string' ),
						'base64_data' => array( 'type' => 'string' ),
						'title'       => array( 'type' => 'string' ),
						'alt_text'    => array( 'type' => 'string' ),
					),
				),
				'callback'    => array( $this, 'media_upload_base64' ),
			),
			array(
				'name'        => 'media_set_featured_image',
				'description' => 'Set a media attachment as the featured image for a post or page.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'post_id', 'attachment_id' ),
					'properties' => array(
						'post_id'       => array( 'type' => 'integer' ),
						'attachment_id' => array( 'type' => 'integer' ),
					),
				),
				'callback'    => array( $this, 'set_featured_image' ),
			),
			array(
				'name'        => 'media_remove_featured_image',
				'description' => 'Remove the featured image from a post or page.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'post_id' ),
					'properties' => array( 'post_id' => array( 'type' => 'integer' ) ),
				),
				'callback'    => array( $this, 'remove_featured_image' ),
			),
			array(
				'name'        => 'media_get_sizes',
				'description' => 'List all registered WordPress image sizes and dimensions.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => new stdClass(),
				),
				'callback'    => array( $this, 'get_sizes' ),
			),
			array(
				'name'        => 'media_search_unattached',
				'description' => 'Find media library items that are not attached to any parent post.',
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
				'callback'    => array( $this, 'search_unattached' ),
			),
			array(
				'name'        => 'media_update_alt_text',
				'description' => 'Quickly set or update alt text for an image attachment.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'attachment_id', 'alt_text' ),
					'properties' => array(
						'attachment_id' => array( 'type' => 'integer' ),
						'alt_text'      => array( 'type' => 'string' ),
					),
				),
				'callback'    => array( $this, 'update_alt_text' ),
			),
			array(
				'name'        => 'media_stats',
				'description' => 'Get Media Library summary counts by MIME type and missing alt text count.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => new stdClass(),
				),
				'callback'    => array( $this, 'media_stats' ),
			),
		);

		foreach ( $tools as $tool ) {
			$tool['module'] = 'media';
			$this->core->register_tool( $tool );
		}
	}

	public function media_list( $args ) {
		$q = new WP_Query(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'post_mime_type' => ! empty( $args['mime_type'] ) ? sanitize_text_field( $args['mime_type'] ) : '',
				's'              => ! empty( $args['search'] ) ? sanitize_text_field( $args['search'] ) : '',
				'posts_per_page' => min( 100, max( 1, isset( $args['limit'] ) ? absint( $args['limit'] ) : 25 ) ),
				'paged'          => max( 1, isset( $args['paged'] ) ? absint( $args['paged'] ) : 1 ),
			)
		);
		return array_map(
			function ( $a ) {
				return array(
					'id'        => $a->ID,
					'title'     => $a->post_title,
					'mime_type' => $a->post_mime_type,
					'url'       => wp_get_attachment_url( $a->ID ),
					'alt_text'  => get_post_meta( $a->ID, '_wp_attachment_image_alt', true ),
					'date'      => $a->post_date,
				);
			},
			$q->posts
		);
	}

	public function media_get( $args ) {
		$id   = absint( $args['attachment_id'] );
		$post = get_post( $id );
		if ( ! $post || 'attachment' !== $post->post_type ) {
			return new WP_Error( 'not_found', 'Attachment not found.' );
		}
		return array(
			'id'          => $id,
			'title'       => $post->post_title,
			'caption'     => $post->post_excerpt,
			'description' => $post->post_content,
			'mime_type'   => $post->post_mime_type,
			'url'         => wp_get_attachment_url( $id ),
			'alt_text'    => get_post_meta( $id, '_wp_attachment_image_alt', true ),
			'metadata'    => wp_get_attachment_metadata( $id ),
		);
	}

	/**
	 * Make sure an ID really is a media item, so media tools can't edit pages or posts by mistake.
	 *
	 * @param int $id Attachment ID.
	 * @return true|WP_Error
	 */
	private function check_attachment( $id ) {
		$post = get_post( $id );
		if ( ! $post || 'attachment' !== $post->post_type ) {
			return new WP_Error( 'not_found', 'Attachment not found.' );
		}
		return true;
	}

	public function media_update( $args ) {
		$id    = absint( $args['attachment_id'] );
		$check = $this->check_attachment( $id );
		if ( is_wp_error( $check ) ) {
			return $check;
		}
		$update = array( 'ID' => $id );
		if ( isset( $args['title'] ) ) {
			$update['post_title'] = sanitize_text_field( $args['title'] );
		}
		if ( isset( $args['caption'] ) ) {
			$update['post_excerpt'] = sanitize_textarea_field( $args['caption'] );
		}
		if ( isset( $args['description'] ) ) {
			$update['post_content'] = wp_kses_post( $args['description'] );
		}
		$res = wp_update_post( wp_slash( $update ), true );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( isset( $args['alt_text'] ) ) {
			update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( sanitize_text_field( $args['alt_text'] ) ) );
		}
		return array(
			'updated'       => true,
			'attachment_id' => $id,
		);
	}

	public function media_delete( $args ) {
		$res = wp_delete_attachment( absint( $args['attachment_id'] ), true );
		if ( ! $res ) {
			return new WP_Error( 'delete_failed', 'Could not delete attachment.' );
		}
		return array( 'deleted' => true );
	}

	public function media_upload_from_url( $args ) {
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$url     = esc_url_raw( (string) $args['url'] );
		$post_id = isset( $args['post_id'] ) ? absint( $args['post_id'] ) : 0;
		$desc    = isset( $args['title'] ) ? sanitize_text_field( (string) $args['title'] ) : null;
		$id      = media_sideload_image( $url, $post_id, $desc, 'id' );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		if ( ! empty( $args['alt_text'] ) ) {
			update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( sanitize_text_field( $args['alt_text'] ) ) );
		}
		return array(
			'attachment_id' => $id,
			'url'           => wp_get_attachment_url( $id ),
		);
	}

	public function media_upload_base64( $args ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$decoded = base64_decode( (string) $args['base64_data'], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decoding an uploaded file sent by the MCP client.
		if ( false === $decoded ) {
			return new WP_Error( 'invalid_base64', 'Invalid base64 data.' );
		}
		$filename = sanitize_file_name( (string) $args['filename'] );
		if ( '' === $filename || '' === $decoded ) {
			return new WP_Error( 'open_mcp_invalid_params', __( 'A filename and non-empty file data are required.', 'open-mcp' ) );
		}
		$upload = wp_upload_bits( $filename, null, $decoded );
		if ( ! empty( $upload['error'] ) ) {
			return new WP_Error( 'upload_error', $upload['error'] );
		}
		// Check that the bytes match the extension (a script renamed to .jpg is rejected), as wp-admin uploads do.
		$real = wp_check_filetype_and_ext( $upload['file'], $filename );
		if ( empty( $real['type'] ) || empty( $real['ext'] ) ) {
			wp_delete_file( $upload['file'] );
			return new WP_Error( 'upload_error', __( 'The file contents do not match an allowed file type for this site.', 'open-mcp' ) );
		}
		$filetype = array( 'type' => $real['type'] );
		$attach   = wp_insert_attachment(
			array(
				'post_mime_type' => $filetype['type'],
				'post_title'     => ! empty( $args['title'] ) ? sanitize_text_field( $args['title'] ) : preg_replace( '/\.[^.]+$/', '', $filename ),
				'post_status'    => 'inherit',
			),
			$upload['file'],
			0,
			true
		);
		if ( is_wp_error( $attach ) || ! $attach ) {
			wp_delete_file( $upload['file'] );
			return is_wp_error( $attach ) ? $attach : new WP_Error( 'upload_error', __( 'The media library entry could not be created.', 'open-mcp' ) );
		}
		$meta = wp_generate_attachment_metadata( $attach, $upload['file'] );
		wp_update_attachment_metadata( $attach, $meta );
		if ( ! empty( $args['alt_text'] ) ) {
			update_post_meta( $attach, '_wp_attachment_image_alt', wp_slash( sanitize_text_field( $args['alt_text'] ) ) );
		}
		return array(
			'attachment_id' => $attach,
			'url'           => $upload['url'],
		);
	}

	public function set_featured_image( $args ) {
		$check = $this->check_attachment( absint( $args['attachment_id'] ) );
		if ( is_wp_error( $check ) ) {
			return $check;
		}
		$ok = set_post_thumbnail( absint( $args['post_id'] ), absint( $args['attachment_id'] ) );
		return array( 'updated' => (bool) $ok );
	}

	public function remove_featured_image( $args ) {
		$ok = delete_post_thumbnail( absint( $args['post_id'] ) );
		return array( 'removed' => (bool) $ok );
	}

	public function get_sizes() {
		return wp_get_registered_image_subsizes();
	}

	public function search_unattached( $args ) {
		$posts = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'post_parent'    => 0,
				'posts_per_page' => min( 100, max( 1, isset( $args['limit'] ) ? absint( $args['limit'] ) : 30 ) ),
			)
		);
		return array_map(
			function ( $p ) {
				return array(
					'id'    => $p->ID,
					'title' => $p->post_title,
					'url'   => wp_get_attachment_url( $p->ID ),
				);
			},
			$posts
		);
	}

	public function update_alt_text( $args ) {
		$check = $this->check_attachment( absint( $args['attachment_id'] ) );
		if ( is_wp_error( $check ) ) {
			return $check;
		}
		update_post_meta( absint( $args['attachment_id'] ), '_wp_attachment_image_alt', wp_slash( sanitize_text_field( (string) $args['alt_text'] ) ) );
		return array(
			'updated'       => true,
			'attachment_id' => absint( $args['attachment_id'] ),
		);
	}

	public function media_stats() {
		$counts = (array) wp_count_attachments();
		return array(
			'total'        => array_sum( $counts ),
			'by_mime_type' => $counts,
		);
	}
}
