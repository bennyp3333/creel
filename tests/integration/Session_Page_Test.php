<?php
/**
 * Tests for a fishing session's page, and the Fishing session section of a catch's page.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Locations;
use Creel\Privacy_Rules;
use Creel\Public_View;

/**
 * On a block theme, a session's page uses creel's session layout: its title, Session details and
 * Notes (the story). A catch's page links to its session and the session's other catches. A Hidden
 * catch and its session are kept apart.
 */
final class Session_Page_Test extends Journal_Test_Case {

	public function set_up(): void {
		parent::set_up();
		update_option( 'date_format', 'F j, Y' );
		update_option( 'time_format', 'g:i a' );
	}

	public function test_a_session_page_shows_its_title_details_and_story(): void {
		$session_id = $this->publish_session(
			array(
				'local_date' => '2026-12-11',
				'start_time' => '06:00',
				'end_time'   => '11:30',
				'location'   => 'Milwaukee River',
				'story'      => "Fog on the water.\n\nThe walleye bit at first light.",
			)
		);

		$page = $this->request_page( get_permalink( $session_id ) );

		$this->assertSame( 200, $page['status'] );
		$this->assertMatchesRegularExpression( '#<h1[^>]*wp-block-post-title[^>]*>Milwaukee River · 11 Dec 2026</h1>#', $page['html'] );
		$details = $this->section( 'session-details', $page['html'] );
		$this->assertStringContainsString( 'December 11, 2026', $details );
		$this->assertStringContainsString( '6:00 am to 11:30 am', $details );
		$this->assertStringContainsString( '>Milwaukee River</a>', $details, 'The location links to its page.' );
		$notes = $this->section( 'notes', $page['html'] );
		$this->assertStringContainsString( '<p>Fog on the water.</p>', $notes );
		$this->assertStringContainsString( 'The walleye bit at first light.', $notes );
	}

	public function test_a_location_named_only_by_a_session_has_a_page(): void {
		$session_id = $this->publish_session(
			array(
				'local_date' => '2026-12-11',
				'location'   => 'Milwaukee River',
			)
		);

		$location = get_term_by( 'name', 'Milwaukee River', Locations::TAXONOMY );
		$page     = $this->request_page( get_term_link( $location ) );

		$this->assertSame( 200, $page['status'] );
		$this->assertStringContainsString( 'Milwaukee River', $page['html'] );
		$this->assertNotFalse( get_permalink( $session_id ) );
	}

	public function test_session_details_say_an_end_before_the_start_is_the_next_day(): void {
		$session_id = $this->publish_session(
			array(
				'local_date' => '2026-12-11',
				'start_time' => '22:00',
				'end_time'   => '02:00',
			)
		);

		$details = $this->section( 'session-details', $this->request_page( get_permalink( $session_id ) )['html'] );

		$this->assertStringContainsString( '10:00 pm to 2:00 am the next day', $details );
	}

	public function test_session_details_leave_out_a_hidden_location(): void {
		$hushwater  = Locations::create( 'Hushwater Pond', array( 'privacy_level' => Privacy_Rules::HIDDEN ) );
		$session_id = $this->publish_session(
			array(
				'local_date' => '2026-12-11',
				'location'   => $hushwater,
			)
		);

		$page = $this->request_page( get_permalink( $session_id ) );

		$this->assertSame( 200, $page['status'] );
		$this->assertStringContainsString( 'December 11, 2026', $this->section( 'session-details', $page['html'] ) );
		$this->assertStringNotContainsString( 'Hushwater', $page['html'] );
	}

	public function test_a_password_protected_sessions_story_isnt_shown(): void {
		$session_id = $this->publish_session(
			array(
				'local_date' => '2026-12-11',
				'story'      => 'The secret weed bed off the point.',
			)
		);
		wp_update_post(
			array(
				'ID'            => $session_id,
				'post_password' => 'trout',
			)
		);

		$page = $this->request_page( get_permalink( $session_id ) );

		$this->assertStringNotContainsString( 'secret weed bed', $page['html'] );
	}

	public function test_a_story_that_holds_the_notes_block_shows_once(): void {
		$session_id = $this->publish_session(
			array(
				'local_date' => '2026-12-11',
				'story'      => "Calm morning.\n\n<!-- wp:creel/notes /-->",
			)
		);

		$page = $this->request_page( get_permalink( $session_id ) );

		$this->assertSame( 1, substr_count( $page['html'], 'Calm morning.' ) );
	}

	public function test_the_public_sees_a_sessions_published_catches_but_not_a_hidden_one(): void {
		$session_id = $this->publish_session( array( 'local_date' => '2026-12-11' ) );
		$dawn       = $this->catch_in( $session_id, array( 'title' => 'Dawn walleye' ) );
		$second     = $this->catch_in( $session_id, array( 'title' => 'Second walleye' ) );
		$this->catch_in(
			$session_id,
			array(
				'title'         => 'Secret pike',
				'privacy_level' => Privacy_Rules::HIDDEN,
			)
		);
		Catches::create(
			array(
				'species' => 'Perch',
				'title'   => 'Draft perch',
				'session' => $session_id,
			)
		);

		$this->assertSame( array( $dawn, $second ), Public_View::session( $session_id )->catches );
	}

	public function test_a_session_page_has_no_fishing_session_section(): void {
		$session_id = $this->publish_session( array( 'local_date' => '2026-12-11' ) );
		$this->catch_in( $session_id, array( 'title' => 'Dawn walleye' ) );

		$page = $this->request_page( get_permalink( $session_id ) );

		$this->assertSame( 200, $page['status'] );
		$this->assertStringNotContainsString( 'wp-block-creel-fishing-session', $page['html'] );
	}

	public function test_a_catch_page_links_to_its_session_and_shows_the_sessions_other_catches_as_photo_cards(): void {
		$session_id = $this->publish_session(
			array(
				'local_date' => '2026-12-11',
				'location'   => 'Milwaukee River',
			)
		);
		$walleye    = $this->catch_in( $session_id, array( 'title' => 'Dawn walleye' ) );
		$second     = $this->catch_in( $session_id, array( 'title' => 'Second walleye' ) );
		$hidden     = $this->catch_in(
			$session_id,
			array(
				'title'         => 'Secret pike',
				'privacy_level' => Privacy_Rules::HIDDEN,
			)
		);

		$section = $this->section( 'fishing-session', $this->request_page( get_permalink( $walleye ) )['html'] );

		$this->assertStringContainsString( 'href="' . esc_url( get_permalink( $session_id ) ) . '"', $section );
		$this->assertStringContainsString( 'Milwaukee River · 11 Dec 2026', $section );
		$this->assertMatchesRegularExpression( '#wp-block-creel-catch-list.*<ul class="creel-catch-cards[^"]*">#s', $section, 'The Catch list shows them as Photo cards.' );
		$this->assertStringContainsString( 'href="' . esc_url( get_permalink( $second ) ) . '"', $section );
		$this->assertStringNotContainsString( 'href="' . esc_url( get_permalink( $walleye ) ) . '"', $section, 'Only the other catches are listed.' );
		$this->assertStringNotContainsString( 'href="' . esc_url( get_permalink( $hidden ) ) . '"', $section );
	}

	public function test_a_hidden_catch_page_has_no_fishing_session_section(): void {
		$session_id = $this->publish_session( array( 'local_date' => '2026-12-11' ) );
		$this->catch_in( $session_id, array( 'title' => 'Dawn walleye' ) );
		$hidden = $this->catch_in(
			$session_id,
			array(
				'title'         => 'Secret pike',
				'privacy_level' => Privacy_Rules::HIDDEN,
			)
		);

		$page = $this->request_page( get_permalink( $hidden ) );

		$this->assertSame( 200, $page['status'] );
		$this->assertStringNotContainsString( 'wp-block-creel-fishing-session', $page['html'] );
		$this->assertStringNotContainsString( 'Dawn walleye', $page['html'] );
	}

	public function test_a_catch_in_a_draft_session_has_no_fishing_session_section(): void {
		$session_id = Creel\Sessions::create( array( 'local_date' => '2026-12-11' ) );
		$catch_id   = $this->catch_in( $session_id, array( 'title' => 'Dawn walleye' ) );

		$page = $this->request_page( get_permalink( $catch_id ) );

		$this->assertSame( 200, $page['status'] );
		$this->assertStringNotContainsString( 'wp-block-creel-fishing-session', $page['html'] );
	}

	public function test_the_session_layout_is_offered_in_the_site_editor(): void {
		$this->sign_in_as( 'administrator' );

		$templates = $this->rest( 'GET', '/wp/v2/templates' )->get_data();

		$session_layout = current( wp_list_filter( $templates, array( 'slug' => 'single-creel_session' ) ) );
		$this->assertNotFalse( $session_layout, 'The Site Editor should list the session layout.' );
		$this->assertSame( 'Fishing session', $session_layout['title']['rendered'] );
		$this->assertSame( 'creel', $session_layout['plugin'] );
	}

	public function test_in_the_site_editor_the_session_blocks_show_what_goes_there(): void {
		$this->sign_in_as( 'administrator' );

		foreach ( array(
			'session-details' => 'Date',
			'fishing-session' => 'Fishing session',
		) as $block => $shown ) {
			$preview = $this->rest( 'GET', "/wp/v2/block-renderer/creel/{$block}", array( 'context' => 'edit' ) );

			$this->assertSame( 200, $preview->get_status(), $block );
			$this->assertStringContainsString( "wp-block-creel-{$block}", $preview->get_data()['rendered'] );
			$this->assertStringContainsString( $shown, $preview->get_data()['rendered'] );
		}
	}

	public function test_the_session_blocks_print_nothing_outside_a_session_or_catch(): void {
		$post_id = self::factory()->post->create( array( 'post_content' => '<!-- wp:creel/session-details /--><!-- wp:creel/fishing-session /-->' ) );

		$page = $this->request_page( get_permalink( $post_id ) );

		$this->assertSame( 200, $page['status'] );
		$this->assertStringNotContainsString( 'wp-block-creel-session-details', $page['html'] );
		$this->assertStringNotContainsString( 'wp-block-creel-fishing-session', $page['html'] );
	}

	/**
	 * Adds a published catch to a session.
	 *
	 * @param int                  $session_id The session's ID.
	 * @param array<string, mixed> $fields     The catch's other fields.
	 * @return int The catch's ID.
	 */
	private function catch_in( int $session_id, array $fields ): int {
		return $this->publish_catch(
			$fields + array(
				'species'    => 'Walleye',
				'local_date' => '2026-12-11',
				'session'    => $session_id,
			)
		);
	}
}
