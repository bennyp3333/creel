<?php
/**
 * Tests for comments on catches and fishing sessions.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Sessions;

/**
 * Visitors comment on catches and fishing sessions with WordPress's own comments, under the site's
 * Discussion settings and moderation, as on posts. The catch and session layouts end with
 * WordPress's Comments block. The catch editor's Allow comments tick saves a catch's comment status
 * through the catches route.
 */
final class Record_Comments_Test extends Journal_Test_Case {

	public function set_up(): void {
		parent::set_up();
		$this->sign_in_as( 'administrator' );
	}

	public function test_new_catches_and_sessions_take_comments_as_the_discussion_settings_say(): void {
		update_option( 'default_comment_status', 'open' );
		$this->assertTrue( comments_open( $this->a_catch( '2026-06-14' ) ), 'A new catch should take comments.' );
		$this->assertTrue( comments_open( $this->a_session( '2026-06-14' ) ), 'A new session should take comments.' );

		update_option( 'default_comment_status', 'closed' );
		$this->assertFalse( comments_open( $this->a_catch( '2026-06-15' ) ), 'A new catch should take none.' );
		$this->assertFalse( comments_open( $this->a_session( '2026-06-15' ) ), 'A new session should take none.' );
	}

	public function test_comments_close_on_old_catches_and_sessions_as_the_discussion_settings_say(): void {
		$old_catch   = $this->a_catch( '2026-01-10' );
		$old_session = $this->a_session( '2026-01-10' );
		$new_catch   = $this->a_catch( gmdate( 'Y-m-d' ) );
		$new_session = $this->a_session( gmdate( 'Y-m-d' ) );
		$this->assertTrue( comments_open( $old_catch ), 'Comments stay open until the setting is on.' );

		update_option( 'close_comments_for_old_posts', 1 );
		update_option( 'close_comments_days_old', 14 );

		$this->assertFalse( comments_open( $old_catch ), 'An old catch should take no more comments.' );
		$this->assertFalse( comments_open( $old_session ), 'An old session should take no more comments.' );
		$this->assertTrue( comments_open( $new_catch ), 'A recent catch should still take comments.' );
		$this->assertTrue( comments_open( $new_session ), 'A recent session should still take comments.' );
	}

	public function test_the_catch_editor_starts_a_new_catch_with_comments_as_the_discussion_settings_say(): void {
		foreach ( array( 'open', 'closed' ) as $default ) {
			update_option( 'default_comment_status', $default );
			// As Add New makes the catch the editor opens, which saving keeps; and as photo import
			// makes one.
			$added = get_default_post_to_edit( Catches::POST_TYPE, true )->ID;
			$this->assertSame( $default, $this->comment_status_of( $added ), "Add New's catch should start {$default}." );
			$this->save_catch(
				$added,
				array(
					'status'     => 'draft',
					'local_date' => '2026-06-14',
				)
			);
			$imported = Catches::create( array( 'species' => 'Walleye' ) );

			$this->assertSame( $default, $this->comment_status_of( $added ), "Add New's catch should stay {$default} once saved." );
			$this->assertSame( $default, $this->comment_status_of( $imported ), "An imported catch should start {$default}." );
		}
	}

	public function test_allow_comments_saves_the_catchs_comment_status_through_rest(): void {
		update_option( 'default_comment_status', 'open' );
		$catch_id = $this->a_catch( gmdate( 'Y-m-d' ) );

		$this->save_catch( $catch_id, array( 'comment_status' => 'closed' ) );
		$this->assertSame( 'closed', $this->comment_status_of( $catch_id ) );
		$this->assertFalse( comments_open( $catch_id ), 'Unticked, the catch should take no comments.' );

		$this->save_catch( $catch_id, array( 'comment_status' => 'open' ) );
		$this->assertSame( 'open', $this->comment_status_of( $catch_id ) );
		$this->assertTrue( comments_open( $catch_id ), 'Ticked again, it should take them.' );
	}

	public function test_the_session_editor_starts_a_new_session_with_comments_as_the_discussion_settings_say(): void {
		foreach ( array( 'open', 'closed' ) as $default ) {
			update_option( 'default_comment_status', $default );
			// As Add New makes the session the editor opens, which saving keeps.
			$added = get_default_post_to_edit( Sessions::POST_TYPE, true )->ID;
			$this->assertSame( $default, $this->comment_status_of( $added ), "Add New's session should start {$default}." );
			$this->assertSame( 200, $this->rest( 'POST', "/wp/v2/sessions/{$added}", array( 'status' => 'draft' ) )->get_status() );

			$this->assertSame( $default, $this->comment_status_of( $added ), "Add New's session should stay {$default} once saved." );
		}
	}

	public function test_allow_comments_saves_the_sessions_comment_status_through_rest(): void {
		update_option( 'default_comment_status', 'open' );
		$session_id = $this->a_session( gmdate( 'Y-m-d' ) );

		$this->assertSame( 200, $this->rest( 'POST', "/wp/v2/sessions/{$session_id}", array( 'comment_status' => 'closed' ) )->get_status() );
		$this->assertFalse( comments_open( $session_id ), 'Unticked, the session should take no comments.' );

		$this->assertSame( 200, $this->rest( 'POST', "/wp/v2/sessions/{$session_id}", array( 'comment_status' => 'open' ) )->get_status() );
		$this->assertTrue( comments_open( $session_id ), 'Ticked again, it should take them.' );
	}

	public function test_comments_close_on_an_old_catch_that_allows_them_as_the_discussion_settings_say(): void {
		$catch_id = $this->a_catch( '2026-01-10' );
		$this->save_catch( $catch_id, array( 'comment_status' => 'open' ) );

		update_option( 'close_comments_for_old_posts', 1 );
		update_option( 'close_comments_days_old', 14 );

		$this->assertSame( 'open', $this->comment_status_of( $catch_id ), 'The tick should stay as the angler left it.' );
		$this->assertFalse( comments_open( $catch_id ), 'The old catch should take no more comments all the same.' );
	}

	public function test_a_visitors_comment_on_a_catch_waits_for_approval_then_shows_on_its_page(): void {
		$catch_id = $this->a_catch( '2026-06-14' );

		$comment = $this->visitor_comments( $catch_id, 'What a fish! Which lure was it?' );

		$this->assertSame( '0', $comment->comment_approved, 'A first comment should wait, as the Discussion settings say.' );
		$page = $this->page_as_visitor( $catch_id );
		$this->assertStringNotContainsString( 'Which lure was it?', $page );
		$this->assertMatchesRegularExpression( '#<form[^>]*id="commentform"#', $page, 'The page should take comments.' );

		wp_set_comment_status( $comment->comment_ID, 'approve' );

		$this->assertStringContainsString( 'Which lure was it?', $this->section_of_comments( $this->page_as_visitor( $catch_id ) ) );
	}

	public function test_a_visitors_comment_on_a_session_shows_on_its_page_once_approved(): void {
		$session_id = $this->a_session( '2026-06-14' );

		$comment = $this->visitor_comments( $session_id, 'Lovely morning for it.' );
		wp_set_comment_status( $comment->comment_ID, 'approve' );

		$this->assertStringContainsString( 'Lovely morning for it.', $this->section_of_comments( $this->page_as_visitor( $session_id ) ) );
	}

	public function test_wordpress_comments_route_leaves_out_comments_on_catches_and_sessions_for_everyone(): void {
		$catch_id   = $this->a_catch( '2026-06-14' );
		$draft_id   = Catches::create(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-15',
			)
		);
		$session_id = $this->a_session( '2026-06-14' );
		$post_id    = self::factory()->post->create();
		foreach ( array( $catch_id, $draft_id, $session_id, $post_id ) as $record_id ) {
			self::factory()->comment->create(
				array(
					'comment_post_ID'  => $record_id,
					'comment_content'  => "Comment on record {$record_id}",
					'comment_approved' => 1,
				)
			);
		}

		foreach ( array(
			'a visitor' => 0,
			'the owner' => get_current_user_id(),
		) as $who => $user ) {
			wp_set_current_user( $user );
			$listed = wp_list_pluck( $this->rest( 'GET', '/wp/v2/comments' )->get_data(), 'post' );
			$this->assertSame( array( $post_id ), $listed, "{$who} should get only the post's comment." );
			$this->assertSame( array(), $this->rest( 'GET', '/wp/v2/comments', array( 'post' => $catch_id ) )->get_data(), "{$who} should get none of the catch's." );
		}
	}

	/**
	 * A record's comment status, as its editor reads it: open or closed.
	 *
	 * @param int $record_id The catch or fishing session.
	 */
	private function comment_status_of( int $record_id ): string {
		$response = $this->rest(
			'GET',
			Catches::POST_TYPE === get_post_type( $record_id ) ? "/wp/v2/catches/{$record_id}" : "/wp/v2/sessions/{$record_id}",
			array( 'context' => 'edit' )
		);
		$this->assertSame( 200, $response->get_status(), $this->refusal( $response ) );

		return $response->get_data()['comment_status'];
	}

	/**
	 * Comments on a record as a visitor does, through the page's comment form.
	 *
	 * @param int    $record_id The catch or session.
	 * @param string $text      What they write.
	 * @return WP_Comment The comment.
	 */
	private function visitor_comments( int $record_id, string $text ): WP_Comment {
		$user = get_current_user_id();
		wp_set_current_user( 0 );
		$comment = wp_handle_comment_submission(
			array(
				'comment_post_ID' => $record_id,
				'author'          => 'Pat Visitor',
				'email'           => 'pat@example.com',
				'comment'         => $text,
			)
		);
		wp_set_current_user( $user );
		$this->assertInstanceOf( WP_Comment::class, $comment, is_wp_error( $comment ) ? $comment->get_error_message() : '' );

		return $comment;
	}

	/**
	 * WordPress's Comments block on a page.
	 *
	 * @param string $html The page.
	 * @return string The block's HTML, to the end of the page's main part.
	 */
	private function section_of_comments( string $html ): string {
		$found = preg_match( '#<div[^>]*class="[^"]*wp-block-comments\b.*</main>#s', $html, $section );
		$this->assertSame( 1, $found, 'The page should end with the Comments block.' );

		return $section[0];
	}

	/**
	 * Publishes a catch through creel's data layer.
	 *
	 * @param string $local_date The day it was caught.
	 * @return int The catch's ID.
	 */
	private function a_catch( string $local_date ): int {
		return $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => $local_date,
			)
		);
	}

	/**
	 * Publishes a fishing session through creel's data layer.
	 *
	 * @param string $local_date Its day.
	 * @return int The session's ID.
	 */
	private function a_session( string $local_date ): int {
		return $this->publish_session( array( 'local_date' => $local_date ) );
	}
}
