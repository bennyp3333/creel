<?php
/**
 * Tests for a catch page's two columns.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Gear;
use Creel\Position;

/**
 * On a computer, creel's catch layout sets the page's blocks in two columns (decided in #184):
 * WordPress's Columns block, with creel's class, across the theme's wide width. Photos & videos,
 * Notes and Map are on the left; the title, Catch facts, Conditions, Gear used and Fishing session
 * on the right; Posts, Like and the comments under both. Each block carries its place in the one
 * column the page folds into on a narrower window, today's order, and a page whose column has
 * nothing to show is marked to stay in that one column. The CSS that lays them out is the
 * browser's to check (catch-page.spec.js).
 *
 * The positions are made up, out at sea.
 */
final class Catch_Page_Columns_Test extends Journal_Test_Case {

	use Page_Columns_Reading;

	public function test_a_catch_page_sets_its_photos_notes_and_map_on_the_left_its_title_facts_conditions_gear_and_session_on_the_right_and_posts_like_and_comments_under_both(): void {
		$catch_id = $this->publish_full_catch();
		$this->post_linking_to( $catch_id );

		$page = $this->columns_of( $this->page_as_visitor( $catch_id ) );

		$this->assertContains( 'alignwide', $page['classes'] );
		$this->assertNotContains( 'creel-one-column', $page['classes'] );
		$this->assertSame( array( 'photos-and-videos', 'notes', 'map' ), $page['left'] );
		$this->assertSame( array( 'post-title', 'catch-facts', 'conditions', 'gear-used', 'fishing-session' ), $page['right'] );
		$this->assertSame( array( 'posts', 'like', 'comments' ), $page['under'] );
	}

	public function test_in_the_site_editor_the_columns_are_wordpresss_columns_block_across_the_wide_width_in_even_halves_48_px_apart(): void {
		$this->assert_creels_columns( $this->columns_in_site_editor( 'single-creel_catch' ) );
	}

	public function test_in_one_column_the_blocks_take_todays_order(): void {
		$catch_id = $this->publish_full_catch();

		$page = $this->columns_of( $this->page_as_visitor( $catch_id ) );

		$this->assertSame(
			array( 'post-title', 'catch-facts', 'notes', 'photos-and-videos', 'conditions', 'map', 'gear-used', 'fishing-session' ),
			$this->in_one_column( $page['places'] )
		);
	}

	public function test_a_block_the_angler_adds_keeps_its_place_after_the_block_above_it_in_one_column(): void {
		$catch_id = $this->publish_full_catch();
		// creel's layout, with a paragraph added under Notes, and a heading over the title.
		$this->customise_catch_layout(
			str_replace(
				array( '<!-- wp:creel/notes /-->', '<!-- wp:post-title {"level":1} /-->' ),
				array(
					"<!-- wp:creel/notes /-->\n<!-- wp:paragraph -->\n<p>Tight lines.</p>\n<!-- /wp:paragraph -->",
					"<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">A walleye</h2>\n<!-- /wp:heading -->\n<!-- wp:post-title {\"level\":1} /-->",
				),
				$this->creels_catch_layout()
			)
		);

		$page = $this->columns_of( $this->page_as_visitor( $catch_id ) );

		$this->assertSame( array( 'photos-and-videos', 'notes', 'paragraph', 'map' ), $page['left'] );
		$this->assertSame(
			array( 'heading', 'post-title', 'catch-facts', 'notes', 'paragraph', 'photos-and-videos', 'conditions', 'map', 'gear-used', 'fishing-session' ),
			$this->in_one_column( $page['places'] )
		);
	}

	public function test_a_column_with_none_of_creels_blocks_comes_after_the_column_before_in_one_column(): void {
		$catch_id = $this->publish_full_catch();
		// The left column's Map moved over its Notes, and only a paragraph on the right.
		$this->customise_catch_layout(
			'<!-- wp:group {"tagName":"main","layout":{"type":"constrained"}} --><main class="wp-block-group">'
			. '<!-- wp:columns {"align":"wide","className":"creel-page-columns"} --><div class="wp-block-columns alignwide creel-page-columns">'
			. '<!-- wp:column --><div class="wp-block-column"><!-- wp:creel/photos-and-videos /--><!-- wp:creel/map {"source":"catch"} /--><!-- wp:creel/notes /--></div><!-- /wp:column -->'
			. '<!-- wp:column --><div class="wp-block-column"><!-- wp:paragraph --><p>Tight lines.</p><!-- /wp:paragraph --></div><!-- /wp:column -->'
			. '</div><!-- /wp:columns --></main><!-- /wp:group -->'
		);

		$page = $this->columns_of( $this->page_as_visitor( $catch_id ) );

		$this->assertSame( array( 'notes', 'photos-and-videos', 'map', 'paragraph' ), $this->in_one_column( $page['places'] ) );
	}

	public function test_a_catch_with_no_photos_or_notes_and_its_location_hidden_stays_one_column_in_todays_order(): void {
		$catch_id = $this->publish_full_catch(
			array(
				'notes'         => '',
				'privacy_level' => 'hidden',
			),
			with_photo: false
		);

		$page = $this->columns_of( $this->page_as_visitor( $catch_id ) );

		$this->assertSame( array(), $page['left'] );
		$this->assertContains( 'creel-one-column', $page['classes'] );
		// A Hidden catch is kept apart from its fishing session.
		$this->assertSame( array( 'post-title', 'catch-facts', 'conditions', 'gear-used' ), $this->in_one_column( $page['places'] ) );
	}

	public function test_a_column_the_angler_emptied_turns_the_page_to_one_column(): void {
		$catch_id = $this->publish_full_catch();
		$this->customise_catch_layout( str_replace( array( '<!-- wp:creel/photos-and-videos /-->', '<!-- wp:creel/notes /-->', '<!-- wp:creel/map {"source":"catch"} /-->' ), '', $this->creels_catch_layout() ) );

		$page = $this->columns_of( $this->page_as_visitor( $catch_id ) );

		$this->assertContains( 'creel-one-column', $page['classes'] );
		$this->assertSame( array( 'post-title', 'catch-facts', 'conditions', 'gear-used', 'fishing-session' ), $this->in_one_column( $page['places'] ) );
	}

	public function test_a_catch_with_only_its_map_on_the_left_keeps_two_columns(): void {
		$catch_id = $this->publish_full_catch( array( 'notes' => '' ), with_photo: false );

		$page = $this->columns_of( $this->page_as_visitor( $catch_id ) );

		$this->assertSame( array( 'map' ), $page['left'] );
		$this->assertNotContains( 'creel-one-column', $page['classes'] );
	}

	/**
	 * creel's catch layout, as the Site Editor's Reset brings it back.
	 */
	private function creels_catch_layout(): string {
		return (string) file_get_contents( dirname( __DIR__, 2 ) . '/templates/single-creel_catch.html' );
	}

	/**
	 * A catch with every section: notes, a photo, an exact position and a time (so Conditions has
	 * the sun stage and moon), gear and a fishing session.
	 *
	 * @param array<string, mixed> $fields     Fields to change.
	 * @param bool                 $with_photo Whether it has its photo.
	 * @return int The catch's ID.
	 */
	private function publish_full_catch( array $fields = array(), bool $with_photo = true ): int {
		$this->sign_in_as( 'administrator' );
		$session_id = $this->publish_session(
			array(
				'local_date' => '2026-06-14',
				'location'   => 'Cedar Lake',
			)
		);
		$catch_id   = $this->publish_catch(
			$fields + array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
				'local_time' => '07:10',
				'title'      => 'Walleye off the weed edge',
				'notes'      => 'Took a jig off the weed edge.',
				'position'   => new Position( 12.3456789, -45.6789123 ),
				'bait'       => Gear::create(
					array(
						'name' => 'Glow Grub',
						'kind' => 'bait',
					)
				),
				'session'    => $session_id,
			)
		);
		if ( $with_photo ) {
			$this->add_file_to( Sample_Image::jpeg( 1200, 900 )->bytes(), 'walleye.jpg', $catch_id );
		}

		return $catch_id;
	}
}
