<?php
/**
 * Labs Module: Code & Query Playground (8 tools)
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Open_MCP_Module_Playground {

	/** @var Open_MCP_Core */
	private $core;

	public function __construct( Open_MCP_Core $core ) {
		$this->core = $core;
	}

	public function register() {
		$this->core->register_module(
			'playground',
			array(
				'name'        => 'Code & Query Playground',
				'description' => 'Safely test WP_Query arguments, render shortcodes and blocks, test regex, inspect WP hooks, and run MCP self-tests.',
				'category'    => 'Developer',
				'instance'    => $this,
			)
		);

		$tools = array(
			array(
				'name'        => 'playground_run_wp_query',
				'description' => 'Run a sandboxed WP_Query with custom JSON arguments and inspect matching posts and SQL.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'query_args' ),
					'properties' => array(
						'query_args' => array( 'type' => 'object' ),
					),
				),
				'callback'    => array( $this, 'run_wp_query' ),
			),
			array(
				'name'        => 'playground_render_shortcode',
				'description' => 'Render any WordPress shortcode string and inspect its HTML output.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'shortcode' ),
					'properties' => array( 'shortcode' => array( 'type' => 'string' ) ),
				),
				'callback'    => array( $this, 'render_shortcode' ),
			),
			array(
				'name'        => 'playground_render_blocks',
				'description' => 'Render raw Gutenberg block markup and return both parsed blocks and rendered HTML.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'markup' ),
					'properties' => array( 'markup' => array( 'type' => 'string' ) ),
				),
				'callback'    => array( $this, 'render_blocks' ),
			),
			array(
				'name'        => 'playground_test_regex',
				'description' => 'Test a PCRE regex pattern against sample text or a post content.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'pattern' ),
					'properties' => array(
						'pattern' => array( 'type' => 'string' ),
						'text'    => array( 'type' => 'string' ),
						'post_id' => array( 'type' => 'integer' ),
					),
				),
				'callback'    => array( $this, 'test_regex' ),
			),
			array(
				'name'        => 'playground_inspect_hooks',
				'description' => 'Inspect callbacks attached to a WordPress action or filter hook.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'hook' ),
					'properties' => array( 'hook' => array( 'type' => 'string' ) ),
				),
				'callback'    => array( $this, 'inspect_hooks' ),
			),
			array(
				'name'        => 'playground_eval_template_tags',
				'description' => 'Inspect common WordPress template tags for a given post_id (title, excerpt, permalink, author, date).',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'post_id' ),
					'properties' => array( 'post_id' => array( 'type' => 'integer' ) ),
				),
				'callback'    => array( $this, 'eval_template_tags' ),
			),
			array(
				'name'        => 'playground_get_logs',
				'description' => 'Retrieve recent Open MCP audit log entries.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'limit' => array(
							'type'    => 'integer',
							'default' => 25,
						),
					),
				),
				'callback'    => array( $this, 'get_logs' ),
			),
			array(
				'name'        => 'playground_mcp_self_test',
				'description' => 'Run an internal health check on Open MCP tables, modules, tool count, and RPC endpoint.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => new stdClass(),
				),
				'callback'    => array( $this, 'mcp_self_test' ),
			),
		);

		foreach ( $tools as $tool ) {
			$tool['module'] = 'playground';
			$this->core->register_tool( $tool );
		}
	}

	public function run_wp_query( $args ) {
		$qargs                   = is_array( $args['query_args'] ) ? $args['query_args'] : array();
		$qargs['posts_per_page'] = isset( $qargs['posts_per_page'] ) ? min( 50, max( 1, absint( $qargs['posts_per_page'] ) ) ) : 10;
		// These would bypass the 50-post cap or return something other than post objects.
		unset( $qargs['nopaging'], $qargs['fields'], $qargs['posts_per_archive_page'], $qargs['showposts'] );
		$qargs['nopaging'] = false;
		$query             = new WP_Query( $qargs );

		return array(
			'found_posts' => (int) $query->found_posts,
			'sql'         => $query->request,
			'posts'       => array_map(
				function ( $p ) {
					return array(
						'id'     => $p->ID,
						'title'  => $p->post_title,
						'type'   => $p->post_type,
						'status' => $p->post_status,
						'url'    => get_permalink( $p->ID ),
					);
				},
				$query->posts
			),
		);
	}

	public function render_shortcode( $args ) {
		return array(
			'shortcode' => (string) $args['shortcode'],
			'output'    => do_shortcode( (string) $args['shortcode'] ),
		);
	}

	public function render_blocks( $args ) {
		$markup = (string) $args['markup'];
		return array(
			'parsed' => parse_blocks( $markup ),
			'html'   => do_blocks( $markup ),
		);
	}

	public function test_regex( $args ) {
		$subject = isset( $args['text'] ) ? (string) $args['text'] : '';
		if ( ! empty( $args['post_id'] ) ) {
			$p = get_post( absint( $args['post_id'] ) );
			if ( $p ) {
				$subject = $p->post_content;
			}
		}
		$pattern = (string) $args['pattern'];
		if ( strlen( $pattern ) > 1000 || strlen( $subject ) > 200000 ) {
			return new WP_Error( 'too_large', __( 'Pattern must be under 1,000 characters and text under 200 KB.', 'open-mcp' ) );
		}
		$matches = array();
		// Cap backtracking so a catastrophic pattern fails fast instead of hanging the request.
		$prev_limit = ini_get( 'pcre.backtrack_limit' );
		ini_set( 'pcre.backtrack_limit', '100000' ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		set_error_handler( '__return_true' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Turn invalid-pattern warnings into a WP_Error.
		$count = preg_match_all( $pattern, $subject, $matches );
		restore_error_handler();
		ini_set( 'pcre.backtrack_limit', (string) $prev_limit ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		if ( false === $count && PREG_BACKTRACK_LIMIT_ERROR === preg_last_error() ) {
			return new WP_Error( 'regex_too_complex', __( 'The pattern backtracked too much and was stopped.', 'open-mcp' ) );
		}
		if ( false === $count ) {
			return new WP_Error( 'invalid_regex', 'Invalid PCRE regex pattern. Make sure to include delimiters like /pattern/i.' );
		}
		return array(
			'count'   => $count,
			'matches' => $matches[0],
		);
	}

	public function inspect_hooks( $args ) {
		global $wp_filter;
		$hook = sanitize_text_field( (string) $args['hook'] );
		if ( ! isset( $wp_filter[ $hook ] ) ) {
			return array(
				'hook'      => $hook,
				'callbacks' => array(),
			);
		}
		$list = array();
		foreach ( $wp_filter[ $hook ]->callbacks as $priority => $cbs ) {
			foreach ( $cbs as $cb ) {
				$fn = $cb['function'];
				if ( is_string( $fn ) ) {
					$name = $fn;
				} elseif ( is_array( $fn ) ) {
					$cls  = is_object( $fn[0] ) ? get_class( $fn[0] ) : (string) $fn[0];
					$name = $cls . '::' . (string) $fn[1];
				} else {
					$name = 'Closure';
				}
				$list[] = array(
					'priority'      => (int) $priority,
					'callback'      => $name,
					'accepted_args' => (int) $cb['accepted_args'],
				);
			}
		}
		return array(
			'hook'      => $hook,
			'callbacks' => $list,
		);
	}

	public function eval_template_tags( $args ) {
		$id = absint( $args['post_id'] );
		$p  = get_post( $id );
		if ( ! $p ) {
			return new WP_Error( 'not_found', 'Post not found.' );
		}
		return array(
			'title'     => get_the_title( $id ),
			'permalink' => get_permalink( $id ),
			'excerpt'   => get_the_excerpt( $id ),
			'author'    => get_the_author_meta( 'display_name', $p->post_author ),
			'date'      => get_the_date( '', $id ),
			'thumbnail' => get_the_post_thumbnail_url( $id, 'full' ),
		);
	}

	public function get_logs( $args ) {
		global $wpdb;
		$table = $wpdb->prefix . 'open_mcp_logs';
		$limit = min( 100, max( 1, isset( $args['limit'] ) ? absint( $args['limit'] ) : 25 ) );
		return $wpdb->get_results( $wpdb->prepare( 'SELECT id, tool_name, status, duration_ms, created_at FROM %i ORDER BY id DESC LIMIT %d', $table, $limit ), ARRAY_A );
	}

	public function mcp_self_test() {
		global $wpdb;
		$tables = array( 'open_mcp_logs', 'open_mcp_edits', 'open_mcp_workspaces', 'open_mcp_snapshots' );
		$checks = array();
		foreach ( $tables as $t ) {
			$full         = $wpdb->prefix . $t;
			$checks[ $t ] = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $full ) ) === $full );
		}
		return array(
			'status'         => 'ok',
			'version'        => OPEN_MCP_VERSION,
			'endpoint'       => rest_url( OPEN_MCP_NAMESPACE . '/rpc' ),
			'active_tools'   => count( $this->core->get_tools( false ) ),
			'total_tools'    => count( $this->core->get_tools( true ) ),
			'modules'        => count( $this->core->get_modules() ),
			'tables_healthy' => $checks,
		);
	}
}
