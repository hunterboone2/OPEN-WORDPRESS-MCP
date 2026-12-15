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

	public function create_comment( $args ) {
		$user = wp_get_current_user();
		$id   = wp_insert_comment(
			wp_slash(
				array(
					'comment_post_ID'      => absint( $args['post_id'] ),
					'comment_content'      => wp_kses_post( (string) $args['content'] ),
					'comment_author'       => ! empty( $args['author'] ) ? sanitize_text_field( $args['author'] ) : $user->display_name,
					'comment_author_email' => ! empty( $args['email'] ) ? sanitize_email( $args['email'] ) : $user->user_email,
					'user_id'              => $user->ID,
					'comment_approved'     => 1,
				)
			)
		);
		return array( 'comment_id' => $id );
	}

	public function update_comment( $args ) {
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
		return array( 'approved' => (bool) wp_set_comment_status( absint( $args['comment_id'] ), 'approve' ) );
	}

	public function spam_comment( $args ) {
		return array( 'spammed' => (bool) wp_spam_comment( absint( $args['comment_id'] ) ) );
	}

	public function trash_comment( $args ) {
		return array( 'trashed' => (bool) wp_trash_comment( absint( $args['comment_id'] ) ) );
	}

	public function delete_comment( $args ) {
		return array( 'deleted' => (bool) wp_delete_comment( absint( $args['comment_id'] ), true ) );
	}

	public function reply_comment( $args ) {
		$parent = get_comment( absint( $args['comment_id'] ) );
		if ( ! $parent ) {
			return new WP_Error( 'not_found', 'Parent comment not found.' );
		}
		$user = wp_get_current_user();
		$id   = wp_insert_comment(
			wp_slash(
				array(
					'comment_post_ID'      => (int) $parent->comment_post_ID,
					'comment_parent'       => (int) $parent->comment_ID,
					'comment_content'      => wp_kses_post( (string) $args['content'] ),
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
