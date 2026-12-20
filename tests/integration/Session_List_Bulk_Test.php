<?php
/**
 * Session_List_Bulk_Test: All Sessions' bulk actions.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Sessions;

/**
 * All Sessions publishes sessions in bulk, leaving their draft catches drafts and saying why any
 * that can't be published stayed drafts, and allows comments on them or turns them off. It keeps
 * Move to Trash, and has no Bulk edit or Move to draft.
 */
final class Session_List_Bulk_Test extends Journal_Test_Case {

	use List_Screen_Reading;

	public function test_the_list_offers_publish_comments_then_the_trash(): void {
		$this->sign_in_as( 'editor' );
		Sessions::create( array( 'local_date' => '2026-06-14' ) );
		wp_trash_post( Sessions::create( array( 'local_date' => '2026-06-15' ) ) );

		$this->assertSame( array( 'Bulk actions', 'Publish', 'Allow comments', 'Turn off comments', 'Move to Trash' ), $this->top_level_actions( $this->session_list() ), 'No Bulk edit, and no Move to draft: unpublishing is in the editor.' );
		$this->assertSame( array( 'Bulk actions', 'Restore', 'Delete permanently' ), $this->top_level_actions( $this->session_list( array( 'post_status' => 'trash' ) ) ), 'The Trash has only WordPress\'s own.' );
	}

	public function test_publishing_in_bulk_publishes_the_sessions_that_can_be_their_draft_catches_staying_drafts(): void {
		$this->sign_in_as( 'editor' );
		$evening   = Sessions::create(
			array(
				'title'      => 'Opening evening',
				'local_date' => '2026-06-14',
			)
		);
		$morning   = Sessions::create( array( 'local_date' => '2026-06-15' ) );
		$undated   = Sessions::create( array( 'title' => 'Some evening' ) );
		$published = $this->publish_session( array( 'local_date' => '2026-06-16' ) );
		$draft     = Catches::create(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
				'session'    => $evening,
			)
		);

		$back_to = $this->bulk_action( 'creel_publish', array( $evening, $morning, $undated, $published ), Sessions::POST_TYPE );

		$this->assertSame( array( 'publish', 'publish', 'draft', 'publish' ), array_map( 'get_post_status', array( $evening, $morning, $undated, $published ) ) );
		$this->assertSame( 'draft', get_post_status( $draft ), 'A session\'s draft catches stay drafts.' );
		$notices = $this->list_notices( $back_to );
		$this->assertStringContainsString( '2 fishing sessions published.', $notices );
		$this->assertStringContainsString( 'Some evening</a> stayed a draft: it needs a date.', $notices );
		$this->assertSame( array( 'Some evening' => get_edit_post_link( $undated, 'url' ) ), $this->links( $notices ), 'It links to its editor.' );
	}

	public function test_publishing_sessions_already_published_says_there_was_nothing_to_publish(): void {
		$this->sign_in_as( 'editor' );
		$published = $this->publish_session( array( 'local_date' => '2026-06-14' ) );

		$notices = $this->list_notices( $this->bulk_action( 'creel_publish', array( $published ), Sessions::POST_TYPE ) );

		$this->assertStringContainsString( 'Nothing to publish: the sessions ticked are published already.', $notices );
		$this->assertDoesNotMatchRegularExpression( '/\d+ fishing sessions? published/', $notices, 'No count of none.' );
	}

	public function test_the_list_forgets_a_bulk_actions_notice_once_shown_so_the_next_goes_back_without_it(): void {
		$this->sign_in_as( 'editor' );
		$session_id = Sessions::create( array( 'local_date' => '2026-06-14' ) );

		foreach ( array(
			'creel_publish'        => array( '1 fishing session published.', 'creel_published' ),
			'creel_allow_comments' => array( 'Comments allowed on 1 fishing session.', 'creel_comments' ),
		) as $action => [ $notice, $its_arguments ] ) {
			$back_to = $this->bulk_action( $action, array( $session_id ), Sessions::POST_TYPE );
			$query   = (string) wp_parse_url( $back_to, PHP_URL_QUERY );

			// The list WordPress goes back to, as wp-admin/edit.php loads it, then prints its form.
			$server = $_SERVER;
			wp_parse_str( $query, $_GET );
			$_SERVER['REQUEST_URI'] = '/wp-admin/edit.php?' . $query;
			set_current_screen( 'edit-' . Sessions::POST_TYPE );
			try {
				do_action( 'load-edit.php' ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- WordPress's own hook.
				$this->assertStringContainsString( $notice, $this->list_notices( $back_to ), 'The notice still shows.' );
				$goes_back_to = wp_referer_field( false );
			} finally {
				$_SERVER = $server; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated -- Put back as it was.
				$_GET    = array();
			}

			$this->assertStringContainsString( 'post_type=creel_session', $goes_back_to );
			$this->assertStringNotContainsString( $its_arguments, $goes_back_to, "The next bulk action goes back to the list without {$action}'s notice." );
		}
	}

	public function test_allowing_or_turning_off_comments_in_bulk_sets_the_allow_comments_tick_of_each_session_ticked(): void {
		$this->sign_in_as( 'editor' );
		update_option( 'default_comment_status', 'open' );
		$ticked = array(
			Sessions::create( array( 'local_date' => '2026-06-14' ) ),
			$this->publish_session( array( 'local_date' => '2026-06-15' ) ),
		);
		$left   = $this->publish_session( array( 'local_date' => '2026-06-16' ) );

		$turned_off = $this->bulk_action( 'creel_turn_off_comments', $ticked, Sessions::POST_TYPE );

		$this->assertSame( array( 'closed', 'closed', 'open' ), array_map( fn( int $session_id ): string => $this->comment_status_of( $session_id ), array( ...$ticked, $left ) ) );
		$this->assertSame( array( 'draft', 'publish' ), array_map( 'get_post_status', $ticked ), 'Each session stays a draft or published.' );
		$this->assertStringContainsString( 'Comments turned off on 2 fishing sessions.', $this->list_notices( $turned_off ) );

		$allowed = $this->bulk_action( 'creel_allow_comments', $ticked, Sessions::POST_TYPE );

		$this->assertSame( array( 'open', 'open' ), array_map( fn( int $session_id ): string => $this->comment_status_of( $session_id ), $ticked ) );
		$this->assertStringContainsString( 'Comments allowed on 2 fishing sessions.', $this->list_notices( $allowed ) );
	}

	public function test_comments_change_in_bulk_only_on_the_sessions_the_user_may_edit_and_are_counted_on_those(): void {
		$this->sign_in_as( 'editor' );
		update_option( 'default_comment_status', 'open' );
		$theirs = $this->publish_session( array( 'local_date' => '2026-06-14' ) );
		$locked = $this->publish_session( array( 'local_date' => '2026-06-15' ) );
		// As another plugin might keep the user from editing one session.
		$lock = fn( array $caps, string $cap, int $user_id, array $args ): array => 'edit_post' === $cap && (int) ( $args[0] ?? 0 ) === $locked ? array( 'do_not_allow' ) : $caps;
		add_filter( 'map_meta_cap', $lock, 10, 4 );

		$turned_off = $this->bulk_action( 'creel_turn_off_comments', array( $theirs, $locked ), Sessions::POST_TYPE );

		$this->assertStringContainsString( 'Comments turned off on 1 fishing session.', $this->list_notices( $turned_off ) );
		remove_filter( 'map_meta_cap', $lock );
		$this->assertSame( array( 'closed', 'open' ), array( $this->comment_status_of( $theirs ), $this->comment_status_of( $locked ) ) );
	}

	public function test_only_those_who_may_edit_sessions_publish_them_or_change_their_comments(): void {
		$this->sign_in_as( 'editor' );
		$session_id = Sessions::create( array( 'local_date' => '2026-06-14' ) );
		wp_get_current_user()->add_cap( 'creel_edit_sessions', false );

		$this->assertSame( array(), array_intersect( array( 'Publish', 'Allow comments', 'Turn off comments' ), $this->top_level_actions( $this->session_list() ) ) );
		foreach ( array( 'creel_publish', 'creel_allow_comments', 'creel_turn_off_comments' ) as $action ) {
			try {
				$this->bulk_action( $action, array( $session_id ), Sessions::POST_TYPE );
				$this->fail( "{$action} should be refused." );
			} catch ( WPDieException $refused ) {
				$this->assertNotSame( '', $refused->getMessage(), "{$action} should say why it was refused." );
			}
		}
	}
}
