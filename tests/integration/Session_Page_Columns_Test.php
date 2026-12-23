<?php
/**
 * Tests for a fishing session's page's two columns, and its layout for a long story.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Position;
use Creel\Sessions;

/**
 * On a computer, a session's page sets its blocks in two columns (decided in #184), in one of two
 * layouts creel picks for it. A session with a long story (Long_Story) takes "Fishing session with
 * a long story": the title, Session details and the story on the left; Map, Conditions and the
 * Catch list on the right. Any other takes "Fishing session": the title, Session details, its
 * notes and the Catch list on the left; Conditions and Map on the right. Posts, Like and the
 * comments sit under both. Each block carries its place in the one column the page folds into on a
 * narrower window, today's order, and a page whose column has nothing to show is marked to stay in
 * that one column. The CSS that lays them out is the browser's to check (session-page.spec.js).
 *
 * The positions are made up, out at sea.
 */
final class Session_Page_Columns_Test extends Journal_Test_Case {

	use Page_Columns_Reading;

	public function test_a_session_with_a_long_story_sets_its_title_details_and_story_on_the_left_its_map_conditions_and_catches_on_the_right_and_posts_like_and_comments_under_both(): void {
		$session_id = $this->publish_full_session( $this->long_story() );
		$this->post_linking_to( $session_id );

		$page = $this->columns_of( $this->page_as_visitor( $session_id ) );

		$this->assertContains( 'alignwide', $page['classes'] );
		$this->assertNotContains( 'creel-one-column', $page['classes'] );
		$this->assertSame( array( 'post-title', 'session-details', 'notes' ), $page['left'] );
		$this->assertSame( array( 'map', 'conditions', 'catch-list' ), $page['right'] );
		$this->assertSame( array( 'posts', 'like', 'comments' ), $page['under'] );
	}

	public function test_any_other_session_sets_its_title_details_notes_and_catches_on_the_left_its_conditions_and_map_on_the_right_and_posts_like_and_comments_under_both(): void {
		$session_id = $this->publish_full_session( $this->short_story() );
		$this->post_linking_to( $session_id );

		$page = $this->columns_of( $this->page_as_visitor( $session_id ) );

		$this->assertContains( 'alignwide', $page['classes'] );
		$this->assertNotContains( 'creel-one-column', $page['classes'] );
		$this->assertSame( array( 'post-title', 'session-details', 'notes', 'catch-list' ), $page['left'] );
		$this->assertSame( array( 'conditions', 'map' ), $page['right'] );
		$this->assertSame( array( 'posts', 'like', 'comments' ), $page['under'] );
	}

	public function test_a_short_story_with_a_photo_placed_in_it_takes_the_long_story_layout(): void {
		$session_id = $this->publish_full_session( $this->short_story() );
		$photo_id   = $this->add_file_to( Sample_Image::jpeg( 1200, 900 )->bytes(), 'fog.jpg', $session_id );
		$this->assertTrue( Sessions::update( $session_id, array( 'story' => $this->short_story() . "\n\n" . get_image_send_to_editor( $photo_id, '', '', 'none', '', false, 'large', '' ) ) ) );

		$page = $this->columns_of( $this->page_as_visitor( $session_id ) );

		$this->assertSame( array( 'post-title', 'session-details', 'notes' ), $page['left'] );
		$this->assertSame( array( 'map', 'conditions', 'catch-list' ), $page['right'] );
	}

	public function test_the_site_editor_offers_both_session_layouts_each_saying_when_creel_uses_it(): void {
		$this->sign_in_as( 'administrator' );
		$templates = $this->rest( 'GET', '/wp/v2/templates' )->get_data();

		$short = current( wp_list_filter( $templates, array( 'slug' => 'single-creel_session' ) ) );
		$long  = current( wp_list_filter( $templates, array( 'slug' => 'creel-session-long-story' ) ) );

		$this->assertNotFalse( $long, 'The Site Editor should list the long-story layout.' );
		$this->assertSame( 'Fishing session with a long story', $long['title']['rendered'] );
		$this->assertSame( 'creel', $long['plugin'] );
		$this->assertStringContainsString( 'over about 100 words, or with a photo or video placed in it', $long['description'] );
		$this->assertSame( 'Fishing session', $short['title']['rendered'] );
		$this->assertStringContainsString( 'without a long story', $short['description'] );
		// It's never given to a session by hand: creel picks it.
		$this->assertSame( array(), $long['post_types'] ?? array() );
	}

	public function test_in_the_site_editor_both_session_layouts_columns_are_wordpresss_columns_block_across_the_wide_width_in_even_halves_48_px_apart(): void {
		foreach ( array( 'single-creel_session', 'creel-session-long-story' ) as $slug ) {
			$this->assert_creels_columns( $this->columns_in_site_editor( $slug ) );
		}
	}

	public function test_in_one_column_either_layouts_blocks_take_todays_order(): void {
		foreach ( array(
			'a long story'  => $this->long_story(),
			'a short story' => $this->short_story(),
		) as $with => $story ) {
			$session_id = $this->publish_full_session( $story );

			$page = $this->columns_of( $this->page_as_visitor( $session_id ) );

			$this->assertSame(
				array( 'post-title', 'session-details', 'notes', 'map', 'catch-list', 'conditions' ),
				$this->in_one_column( $page['places'] ),
				$with
			);
		}
	}

	public function test_a_session_with_no_conditions_and_no_map_stays_one_column_in_todays_order(): void {
		foreach ( array(
			'a long story'  => $this->long_story(),
			'a short story' => $this->short_story(),
		) as $with => $story ) {
			// No catch, so no map, conditions or catch list.
			$session_id = $this->publish_session(
				array(
					'local_date' => '2026-06-14',
					'location'   => 'Cedar Lake',
					'story'      => $story,
				)
			);

			$page = $this->columns_of( $this->page_as_visitor( $session_id ) );

			$this->assertSame( array(), $page['right'], $with );
			$this->assertContains( 'creel-one-column', $page['classes'], $with );
			$this->assertSame( array( 'post-title', 'session-details', 'notes' ), $this->in_one_column( $page['places'] ), $with );
		}
	}

	/**
	 * A story of a few words, and nothing placed in it.
	 */
	private function short_story(): string {
		return 'Fog on the water.';
	}

	/**
	 * A story of over 100 words, and nothing placed in it.
	 */
	private function long_story(): string {
		return str_repeat( "Fog on the water, and the walleye bit at first light off the weed edge.\n\n", 8 );
	}

	/**
	 * A session with every section: its story, and a catch with an exact position and a time, so
	 * it has a map, conditions (the sun stage and moon) and a catch list.
	 *
	 * @param string $story Its story.
	 * @return int The session's ID.
	 */
	private function publish_full_session( string $story ): int {
		$this->sign_in_as( 'administrator' );
		$session_id = $this->publish_session(
			array(
				'local_date' => '2026-06-14',
				'location'   => 'Cedar Lake',
				'story'      => $story,
			)
		);
		$this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
				'local_time' => '07:10',
				'position'   => new Position( 12.3456789, -45.6789123 ),
				'session'    => $session_id,
			)
		);

		return $session_id;
	}
}
