<?php
/**
 * Labs Module: Site Health, Diagnostics & SEO Audits (12 tools)
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Open_MCP_Module_Site_SEO {

	/** @var Open_MCP_Core */
	private $core;

	public function __construct( Open_MCP_Core $core ) {
		$this->core = $core;
	}

	public function register() {
		$this->core->register_module(
			'site_seo',
			array(
				'name'        => 'Site Health & SEO',
				'description' => 'Site diagnostics, rewrite rules, REST route discovery, debug logs, and SEO/accessibility audits.',
				'category'    => 'Diagnostics',
				'instance'    => $this,
			)
		);

		$tools = array(
			array(
				'name'        => 'site_get_info',
				'description' => 'Get comprehensive WordPress site metadata, versions, URLs, and environment info.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => new stdClass(),
				),
				'callback'    => array( $this, 'site_get_info' ),
			),
			array(
				'name'        => 'site_health_summary',
				'description' => 'Check PHP memory limit, upload limit, SSL status, debug mode, and permalink structure.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => new stdClass(),
				),
				'callback'    => array( $this, 'health_summary' ),
			),
			array(
				'name'        => 'site_list_rewrite_rules',
				'description' => 'List active WordPress rewrite rules (optional filter).',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array( 'filter' => array( 'type' => 'string' ) ),
				),
				'callback'    => array( $this, 'list_rewrite_rules' ),
			),
			array(
				'name'        => 'site_flush_rewrites',
				'description' => 'Flush WordPress permalink rewrite rules.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => new stdClass(),
				),
				'callback'    => array( $this, 'flush_rewrites' ),
			),
			array(
				'name'        => 'site_get_debug_log',
				'description' => 'Tail the last N lines of wp-content/debug.log if present.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'lines' => array(
							'type'    => 'integer',
							'default' => 50,
						),
					),
				),
				'callback'    => array( $this, 'get_debug_log' ),
			),
			array(
				'name'        => 'site_list_rest_routes',
				'description' => 'List registered WordPress REST API namespaces and routes.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array( 'namespace' => array( 'type' => 'string' ) ),
				),
				'callback'    => array( $this, 'list_rest_routes' ),
			),
			array(
				'name'        => 'seo_get_post_meta',
				'description' => 'Get SEO title & description meta (compatible with Yoast, Rank Math, AIOSEO, and Open MCP meta).',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'post_id' ),
					'properties' => array( 'post_id' => array( 'type' => 'integer' ) ),
				),
				'callback'    => array( $this, 'seo_get_meta' ),
			),
			array(
				'name'        => 'seo_set_post_meta',
				'description' => 'Set SEO title and meta description for a post (updates active SEO plugin keys and Open MCP SEO meta).',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'post_id' ),
					'properties' => array(
						'post_id'     => array( 'type' => 'integer' ),
						'title'       => array( 'type' => 'string' ),
						'description' => array( 'type' => 'string' ),
					),
				),
				'callback'    => array( $this, 'seo_set_meta' ),
			),
			array(
				'name'        => 'seo_audit_missing_meta',
				'description' => 'Find published posts and pages missing excerpts or SEO meta descriptions.',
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
				'callback'    => array( $this, 'audit_missing_meta' ),
			),
			array(
				'name'        => 'seo_audit_broken_images',
				'description' => 'Audit image attachments missing alt text.',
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
				'callback'    => array( $this, 'audit_missing_alt' ),
			),
			array(
				'name'        => 'seo_generate_sitemap_preview',
				'description' => 'Generate a list of published public URLs and last-modified dates.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'limit' => array(
							'type'    => 'integer',
							'default' => 50,
						),
					),
				),
				'callback'    => array( $this, 'sitemap_preview' ),
			),
			array(
				'name'        => 'site_check_url_status',
				'description' => 'Perform a lightweight HTTP HEAD request on a URL on this site to check its status code.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'url' ),
					'properties' => array( 'url' => array( 'type' => 'string' ) ),
				),
				'callback'    => array( $this, 'check_url_status' ),
			),
		);

		foreach ( $tools as $tool ) {
			$tool['module'] = 'site_seo';
			$this->core->register_tool( $tool );
		}
	}

	public function site_get_info() {
		return array(
			'name'        => get_bloginfo( 'name' ),
			'tagline'     => get_bloginfo( 'description' ),
			'home_url'    => home_url(),
			'site_url'    => site_url(),
			'wp_version'  => get_bloginfo( 'version' ),
			'php_version' => PHP_VERSION,
			'language'    => get_locale(),
			'timezone'    => wp_timezone_string(),
			'multisite'   => is_multisite(),
			'theme'       => wp_get_theme()->get( 'Name' ),
		);
	}

	public function health_summary() {
		return array(
			'is_ssl'              => is_ssl(),
			'wp_debug'            => defined( 'WP_DEBUG' ) && WP_DEBUG,
			'memory_limit'        => ini_get( 'memory_limit' ),
			'max_execution_time'  => ini_get( 'max_execution_time' ),
			'upload_max_filesize' => ini_get( 'upload_max_filesize' ),
			'permalink_structure' => get_option( 'permalink_structure' ),
			'active_plugins'      => count( (array) get_option( 'active_plugins', array() ) ),
			'open_mcp_version'    => OPEN_MCP_VERSION,
		);
	}

	public function list_rewrite_rules( $args ) {
		global $wp_rewrite;
		$rules  = $wp_rewrite ? (array) $wp_rewrite->wp_rewrite_rules() : array();
		$filter = ! empty( $args['filter'] ) ? (string) $args['filter'] : '';
		if ( '' !== $filter ) {
			$out = array();
			foreach ( $rules as $k => $v ) {
				if ( stripos( $k, $filter ) !== false || stripos( $v, $filter ) !== false ) {
					$out[ $k ] = $v;
				}
			}
			return $out;
		}
		return array_slice( $rules, 0, 100, true );
	}

	public function flush_rewrites() {
		flush_rewrite_rules();
		return array( 'flushed' => true );
	}

	public function get_debug_log( $args ) {
		$path = ( defined( 'WP_DEBUG_LOG' ) && is_string( WP_DEBUG_LOG ) ) ? WP_DEBUG_LOG : WP_CONTENT_DIR . '/debug.log';
		if ( ! file_exists( $path ) || ! is_readable( $path ) ) {
			return array(
				'exists' => false,
				'lines'  => array(),
			);
		}
		$count = min( 200, max( 1, isset( $args['lines'] ) ? absint( $args['lines'] ) : 50 ) );

		// Read only the tail of the file so large logs don't exhaust memory.
		$size  = (int) filesize( $path );
		$chunk = min( $size, 256 * 1024 );
		$file  = new SplFileObject( $path, 'r' );
		$file->fseek( max( 0, $size - $chunk ) );
		$data  = (string) $file->fread( max( 1, $chunk ) );
		$lines = preg_split( '/\r\n|\n|\r/', rtrim( $data ) );
		if ( $size > $chunk ) {
			array_shift( $lines ); // First line is probably partial.
		}
		return array(
			'exists'     => true,
			'size_bytes' => $size,
			'lines'      => array_slice( (array) $lines, -$count ),
		);
	}

	public function list_rest_routes( $args ) {
		$server = rest_get_server();
		$routes = array_keys( $server->get_routes() );
		if ( ! empty( $args['namespace'] ) ) {
			$ns     = '/' . ltrim( (string) $args['namespace'], '/' );
			$routes = array_values(
				array_filter(
					$routes,
					function ( $r ) use ( $ns ) {
						return strpos( $r, $ns ) === 0;
					}
				)
			);
		}
		return array(
			'count'  => count( $routes ),
			'routes' => array_slice( $routes, 0, 150 ),
		);
	}

	public function seo_get_meta( $args ) {
		$id = absint( $args['post_id'] );
		return array(
			'post_id'   => $id,
			'yoast'     => array(
				'title'       => get_post_meta( $id, '_yoast_wpseo_title', true ),
				'description' => get_post_meta( $id, '_yoast_wpseo_metadesc', true ),
			),
			'rank_math' => array(
				'title'       => get_post_meta( $id, 'rank_math_title', true ),
				'description' => get_post_meta( $id, 'rank_math_description', true ),
			),
			'open_mcp'  => array(
				'title'       => get_post_meta( $id, '_open_mcp_seo_title', true ),
				'description' => get_post_meta( $id, '_open_mcp_seo_description', true ),
			),
		);
	}

	public function seo_set_meta( $args ) {
		$id = absint( $args['post_id'] );
		if ( ! get_post( $id ) ) {
			return new WP_Error( 'not_found', __( 'Post not found.', 'open-mcp' ) );
		}
		if ( ! isset( $args['title'] ) && ! isset( $args['description'] ) ) {
			return new WP_Error( 'open_mcp_invalid_params', __( 'Pass title and/or description.', 'open-mcp' ) );
		}
		if ( isset( $args['title'] ) ) {
			$t = sanitize_text_field( (string) $args['title'] );
			update_post_meta( $id, '_open_mcp_seo_title', wp_slash( $t ) );
			if ( defined( 'WPSEO_VERSION' ) ) {
				update_post_meta( $id, '_yoast_wpseo_title', wp_slash( $t ) );
			}
			if ( defined( 'RANK_MATH_VERSION' ) ) {
				update_post_meta( $id, 'rank_math_title', wp_slash( $t ) );
			}
		}
		if ( isset( $args['description'] ) ) {
			$d = sanitize_textarea_field( (string) $args['description'] );
			update_post_meta( $id, '_open_mcp_seo_description', wp_slash( $d ) );
			if ( defined( 'WPSEO_VERSION' ) ) {
				update_post_meta( $id, '_yoast_wpseo_metadesc', wp_slash( $d ) );
			}
			if ( defined( 'RANK_MATH_VERSION' ) ) {
				update_post_meta( $id, 'rank_math_description', wp_slash( $d ) );
			}
		}
		return array(
			'updated' => true,
			'post_id' => $id,
		);
	}

	public function audit_missing_meta( $args ) {
		$limit = min( 100, max( 1, isset( $args['limit'] ) ? absint( $args['limit'] ) : 30 ) );
		$posts = get_posts(
			array(
				'post_type'      => array( 'post', 'page' ),
				'post_status'    => 'publish',
				'posts_per_page' => $limit,
			)
		);
		$gaps  = array();
		foreach ( $posts as $p ) {
			$desc = get_post_meta( $p->ID, '_yoast_wpseo_metadesc', true );
			if ( ! $desc ) {
				$desc = get_post_meta( $p->ID, 'rank_math_description', true );
			}
			if ( ! $desc ) {
				$desc = get_post_meta( $p->ID, '_open_mcp_seo_description', true );
			}
			if ( empty( $desc ) || empty( $p->post_excerpt ) ) {
				$gaps[] = array(
					'id'              => $p->ID,
					'title'           => $p->post_title,
					'type'            => $p->post_type,
					'missing_meta'    => empty( $desc ),
					'missing_excerpt' => empty( $p->post_excerpt ),
					'url'             => get_permalink( $p->ID ),
				);
			}
		}
		return $gaps;
	}

	public function audit_missing_alt( $args ) {
		$limit   = min( 100, max( 1, isset( $args['limit'] ) ? absint( $args['limit'] ) : 30 ) );
		$images  = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_mime_type' => 'image',
				'post_status'    => 'inherit',
				'posts_per_page' => $limit,
			)
		);
		$missing = array();
		foreach ( $images as $img ) {
			$alt = get_post_meta( $img->ID, '_wp_attachment_image_alt', true );
			if ( '' === trim( (string) $alt ) ) {
				$missing[] = array(
					'id'    => $img->ID,
					'title' => $img->post_title,
					'url'   => wp_get_attachment_url( $img->ID ),
				);
			}
		}
		return $missing;
	}

	public function sitemap_preview( $args ) {
		$limit = min( 200, max( 1, isset( $args['limit'] ) ? absint( $args['limit'] ) : 50 ) );
		$posts = get_posts(
			array(
				'post_type'      => array( 'post', 'page' ),
				'post_status'    => 'publish',
				'posts_per_page' => $limit,
			)
		);
		return array_map(
			function ( $p ) {
				return array(
					'loc'     => get_permalink( $p->ID ),
					'lastmod' => $p->post_modified_gmt,
					'type'    => $p->post_type,
				);
			},
			$posts
		);
	}

	public function check_url_status( $args ) {
		$url  = esc_url_raw( (string) $args['url'] );
		$home = wp_parse_url( home_url() );
		$req  = wp_parse_url( $url );
		$same = is_array( $req ) && is_array( $home )
			&& isset( $req['host'], $home['host'], $req['scheme'] )
			&& in_array( strtolower( $req['scheme'] ), array( 'http', 'https' ), true )
			&& strtolower( $req['host'] ) === strtolower( $home['host'] )
			&& ( $req['port'] ?? null ) === ( $home['port'] ?? null );
		if ( ! $same ) {
			return new WP_Error( 'same_origin_only', __( 'For security, only URLs on this WordPress site\'s own host can be checked.', 'open-mcp' ) );
		}
		$res = wp_safe_remote_head(
			$url,
			array(
				'timeout'     => 5,
				'redirection' => 0,
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return array(
			'url'         => $url,
			'status_code' => wp_remote_retrieve_response_code( $res ),
			'location'    => (string) wp_remote_retrieve_header( $res, 'location' ),
		);
	}
}
