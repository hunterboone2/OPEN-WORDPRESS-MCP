<?php
/**
 * Labs Module: Comments & Moderation (10 tools)
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Open_MCP_Module_Comments {

	/** @var Open_MCP_Core */
	private $core;

	public function __construct( Open_MCP_Core $core ) {
		$this->core = $core;
	}

	public function register() {
		$this->core->register_module(
			'comments',
			array(
				'name'        => 'Comments & Moderation',
				'description' => 'Read, reply, approve, mark as spam, trash, and moderate WordPress comments.',
				'category'    => 'Engagement',
				'instance'    => $this,
			)
		);

		$tools = array(
			array(
				'name'        => 'comments_list',
				'description' => 'List comments filtered by post_id or status (approve, hold, spam, trash, all).',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'post_id' => array( 'type' => 'integer' ),
						'status'  => array(
							'type'    => 'string',
							'default' => 'all',
						),
						'number'  => array(
							'type'    => 'integer',
							'default' => 25,
						),
					),
				),
				'callback'    => array( $this, 'list_comments' ),
			),
			array(
				'name'        => 'comments_get',
				'description' => 'Get a single comment by comment_id.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'comment_id' ),
					'properties' => array( 'comment_id' => array( 'type' => 'integer' ) ),
				),
				'callback'    => array( $this, 'get_comment' ),
			),
			array(
				'name'        => 'comments_create',
				'description' => 'Create a new comment on a post.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'post_id', 'content' ),
					'properties' => array(
						'post_id' => array( 'type' => 'integer' ),
						'content' => array( 'type' => 'string' ),
						'author'  => array( 'type' => 'string' ),
						'email'   => array( 'type' => 'string' ),
					),
				),
				'callback'    => array( $this, 'create_comment' ),
			),
			array(
				'name'        => 'comments_update',
				'description' => 'Update the text content of a comment.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'comment_id', 'content' ),
					'properties' => array(
						'comment_id' => array( 'type' => 'integer' ),
						'content'    => array( 'type' => 'string' ),
					),
				),
				'callback'    => array( $this, 'update_comment' ),
			),
			array(
				'name'        => 'comments_approve',
				'description' => 'Approve a pending comment.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'comment_id' ),
					'properties' => array( 'comment_id' => array( 'type' => 'integer' ) ),
				),
				'callback'    => array( $this, 'approve_comment' ),
			),
			array(
				'name'        => 'comments_spam',
				'description' => 'Mark a comment as spam.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'comment_id' ),
					'properties' => array( 'comment_id' => array( 'type' => 'integer' ) ),
				),
				'callback'    => array( $this, 'spam_comment' ),
			),
			array(
				'name'        => 'comments_trash',
				'description' => 'Move a comment to Trash.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'comment_id' ),
					'properties' => array( 'comment_id' => array( 'type' => 'integer' ) ),
				),
				'callback'    => array( $this, 'trash_comment' ),
			),
			array(
				'name'        => 'comments_delete',
				'description' => 'Permanently delete a comment.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'comment_id' ),
					'properties' => array( 'comment_id' => array( 'type' => 'integer' ) ),
				),
				'callback'    => array( $this, 'delete_comment' ),
			),
			array(
				'name'        => 'comments_reply',
				'description' => 'Post an admin reply to an existing comment.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'comment_id', 'content' ),
					'properties' => array(
						'comment_id' => array( 'type' => 'integer' ),
						'content'    => array( 'type' => 'string' ),
					),
				),
				'callback'    => array( $this, 'reply_comment' ),
			),
			array(
				'name'        => 'comments_counts',
				'description' => 'Get site-wide or post-specific comment status counts.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'post_id' => array(
							'type'    => 'integer',
							'default' => 0,
						),
					),
				),
				'callback'    => array( $this, 'counts' ),
			),
		);

		foreach ( $tools as $tool ) {
			$tool['module'] = 'comments';
			$this->core->register_tool( $tool );
		}
	}

	public function list_comments( $args ) {
		$q = array(
			'status' => ! empty( $args['status'] ) ? sanitize_key( $args['status'] ) : 'all',
			'number' => min( 100, max( 1, isset( $args['number'] ) ? absint( $args['number'] ) : 25 ) ),
		);
		if ( ! empty( $args['post_id'] ) ) {
			$q['post_id'] = absint( $args['post_id'] );
		}
		return array_map(
			function ( $c ) {
				return array(
					'id'       => (int) $c->comment_ID,
					'post_id'  => (int) $c->comment_post_ID,
					'author'   => $c->comment_author,
					'content'  => $c->comment_content,
					'approved' => $c->comment_approved,
					'date'     => $c->comment_date,
				);
			},
			get_comments( $q )
		);
	}

	public function get_comment( $args ) {
		$c = get_comment( absint( $args['comment_id'] ) );
		if ( ! $c ) {
			return new WP_Error( 'not_found', 'Comment not found.' );
		}
		return (array) $c;
	}

	/**
	 * Get a comment or a not-found error.
	 *
	 * @param mixed $comment_id Comment ID.
	 * @return WP_Comment|WP_Error
	 */
	private function find_comment( $comment_id ) {
		$c = get_comment( absint( $comment_id ) );
		return $c ? $c : new WP_Error( 'not_found', __( 'Comment not found.', 'open-mcp' ) );
	}

	public function create_comment( $args ) {
		$user    = wp_get_current_user();
		$post    = get_post( absint( $args['post_id'] ) );
		$content = wp_kses_post( (string) $args['content'] );
		if ( ! $post || in_array( $post->post_type, array( 'revision', 'nav_menu_item' ), true ) ) {
			return new WP_Error( 'not_found', __( 'Post not found.', 'open-mcp' ) );
		}
		if ( '' === trim( wp_strip_all_tags( $content ) ) ) {
			return new WP_Error( 'open_mcp_invalid_params', __( 'Comment content is empty.', 'open-mcp' ) );
		}
		// A comment written under another name is a guest comment, not one by the acting account.
		$as_guest = ! empty( $args['author'] ) || ! empty( $args['email'] );
		$id       = wp_insert_comment(
			wp_slash(
				array(
					'comment_post_ID'      => $post->ID,
					'comment_content'      => $content,
					'comment_author'       => ! empty( $args['author'] ) ? sanitize_text_field( $args['author'] ) : $user->display_name,
					'comment_author_email' => ! empty( $args['email'] ) ? sanitize_email( $args['email'] ) : ( $as_guest ? '' : $user->user_email ),
					'user_id'              => $as_guest ? 0 : $user->ID,
					'comment_approved'     => 1,
				)
			)
		);
		if ( ! $id ) {
			return new WP_Error( 'insert_failed', __( 'WordPress could not save the comment.', 'open-mcp' ) );
		}
		return array( 'comment_id' => (int) $id );
	}

	public function update_comment( $args ) {
		$c = $this->find_comment( $args['comment_id'] );
		if ( is_wp_error( $c ) ) {
			return $c;
		}
		$ok = wp_update_comment(
			wp_slash(
				array(
					'comment_ID'      => absint( $args['comment_id'] ),
					'comment_content' => wp_kses_post( (string) $args['content'] ),
				)
			)
		);
		return array( 'updated' => (bool) $ok );
	}

	public function approve_comment( $args ) {
		$c = $this->find_comment( $args['comment_id'] );
		if ( is_wp_error( $c ) ) {
			return $c;
		}
		// wp_set_comment_status() returns false when nothing changes, so an approved comment is already a success.
		return array( 'approved' => '1' === (string) $c->comment_approved || (bool) wp_set_comment_status( (int) $c->comment_ID, 'approve' ) );
	}

	public function spam_comment( $args ) {
		$c = $this->find_comment( $args['comment_id'] );
		if ( is_wp_error( $c ) ) {
			return $c;
		}
		return array( 'spammed' => (bool) wp_spam_comment( (int) $c->comment_ID ) );
	}

	public function trash_comment( $args ) {
		$c = $this->find_comment( $args['comment_id'] );
		if ( is_wp_error( $c ) ) {
			return $c;
		}
		return array( 'trashed' => (bool) wp_trash_comment( (int) $c->comment_ID ) );
	}

	public function delete_comment( $args ) {
		$c = $this->find_comment( $args['comment_id'] );
		if ( is_wp_error( $c ) ) {
			return $c;
		}
		return array( 'deleted' => (bool) wp_delete_comment( (int) $c->comment_ID, true ) );
	}

	public function reply_comment( $args ) {
		$parent = get_comment( absint( $args['comment_id'] ) );
		if ( ! $parent ) {
			return new WP_Error( 'not_found', 'Parent comment not found.' );
		}
		$content = wp_kses_post( (string) $args['content'] );
		if ( '' === trim( wp_strip_all_tags( $content ) ) ) {
			return new WP_Error( 'open_mcp_invalid_params', __( 'Comment content is empty.', 'open-mcp' ) );
		}
		$user = wp_get_current_user();
		$id   = wp_insert_comment(
			wp_slash(
				array(
					'comment_post_ID'      => (int) $parent->comment_post_ID,
					'comment_parent'       => (int) $parent->comment_ID,
					'comment_content'      => $content,
					'comment_author'       => $user->display_name,
					'comment_author_email' => $user->user_email,
					'user_id'              => $user->ID,
					'comment_approved'     => 1,
				)
			)
		);
		return array( 'reply_id' => $id );
	}

	public function counts( $args ) {
		$post_id = ! empty( $args['post_id'] ) ? absint( $args['post_id'] ) : 0;
		return (array) wp_count_comments( $post_id );
	}
}
