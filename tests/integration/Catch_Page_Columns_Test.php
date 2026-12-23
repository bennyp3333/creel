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

	public function test_a_catch_page_sets_its_photos_notes_and_map_on_the_left_its_title_facts_conditions_gear_and_session_on_the_right_and_posts_like_and_comments_under_both(): void {
		$catch_id = $this->publish_full_catch();
		// A post linking to the catch, so the catch page lists it under Posts.
		$post = $this->rest(
			'POST',
			'/wp/v2/posts',
			array(
				'title'   => 'Walleye season',
				'content' => '<!-- wp:paragraph --><p>The <a href="' . esc_url( get_permalink( $catch_id ) ) . '">first walleye</a>.</p><!-- /wp:paragraph -->',
				'status'  => 'publish',
			)
		);
		$this->assertSame( 201, $post->get_status(), $this->refusal( $post ) );

		$page = $this->columns_of( $this->page_as_visitor( $catch_id ) );

		$this->assertContains( 'alignwide', $page['classes'] );
		$this->assertNotContains( 'creel-one-column', $page['classes'] );
		$this->assertSame( array( 'photos-and-videos', 'notes', 'map' ), $page['left'] );
		$this->assertSame( array( 'post-title', 'catch-facts', 'conditions', 'gear-used', 'fishing-session' ), $page['right'] );
		$this->assertSame( array( 'posts', 'like', 'comments' ), $page['under'] );
	}

	public function test_in_the_site_editor_the_columns_are_wordpresss_columns_block_across_the_wide_width_in_even_halves_48_px_apart(): void {
		$this->sign_in_as( 'administrator' );
		$layout = current( wp_list_filter( $this->rest( 'GET', '/wp/v2/templates' )->get_data(), array( 'slug' => 'single-creel_catch' ) ) );

		$main    = current( wp_list_filter( parse_blocks( $layout['content']['raw'] ), array( 'blockName' => 'core/group' ) ) );
		$columns = current( wp_list_filter( $main['innerBlocks'], array( 'blockName' => 'core/columns' ) ) );

		$this->assertNotFalse( $columns, 'The layout\'s main part should hold a Columns block.' );
		$this->assertSame( 'creel-page-columns', $columns['attrs']['className'] );
		$this->assertSame( 'wide', $columns['attrs']['align'] );
		$this->assertSame( array( 'left' => '48px' ), $columns['attrs']['style']['spacing']['blockGap'] );
		$this->assertSame( array( 'core/column', 'core/column' ), array_column( $columns['innerBlocks'], 'blockName' ) );
		// Neither has a width of its own, so they share the width evenly.
		$this->assertSame( array( array(), array() ), array_column( $columns['innerBlocks'], 'attrs' ) );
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
	 * The blocks of the columns in the order their places give them in one column: as a flexbox
	 * orders its items, by place, then as they come.
	 *
	 * @param array<int, array{string, int|null}> $places Each block's name and place, in the order the columns hold them.
	 * @return string[]
	 */
	private function in_one_column( array $places ): array {
		foreach ( $places as list( $name, $place ) ) {
			$this->assertNotNull( $place, "{$name} should have its place in one column." );
		}
		usort( $places, fn( array $one, array $other ): int => $one[1] <=> $other[1] );

		return array_column( $places, 0 );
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

	/**
	 * The page's two columns, as creel's catch layout draws them: the Columns block's classes, the
	 * blocks in each column, the blocks under them in the page's main part, and each block's place
	 * in one column (each named as its wp-block- class is, without creel-).
	 *
	 * @param string $html The page.
	 * @return array{classes: string[], left: string[], right: string[], under: string[], places: array<int, array{string, int|null}>}
	 */
	private function columns_of( string $html ): array {
		$document = new DOMDocument();
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING );
		$main    = $document->getElementsByTagName( 'main' )->item( 0 );
		$columns = $this->find( $main, './/*[' . $this->has_class( 'creel-page-columns' ) . ']' );
		$this->assertCount( 1, $columns, 'The page should have creel\'s two columns.' );
		$sides = $this->find( $columns[0], './*[' . $this->has_class( 'wp-block-column' ) . ']' );
		$this->assertCount( 2, $sides, 'The columns should be two.' );

		$names  = fn( array $blocks ): array => array_map( array( $this, 'block_name' ), $blocks );
		$under  = $this->find( $columns[0], 'following-sibling::*' );
		$places = array();
		foreach ( array( ...$this->find( $sides[0], './*' ), ...$this->find( $sides[1], './*' ) ) as $block ) {
			$places[] = array( $this->block_name( $block ), preg_match( '/--creel-place:\s*(\d+)/', $block->getAttribute( 'style' ), $place ) ? (int) $place[1] : null );
		}

		return array(
			'classes' => $this->classes( $columns[0] ),
			'left'    => $names( $this->find( $sides[0], './*' ) ),
			'right'   => $names( $this->find( $sides[1], './*' ) ),
			'under'   => $names( $under ),
			'places'  => $places,
		);
	}

	/**
	 * A block's name, as its wp-block- class says it, without creel-: catch-facts, post-title.
	 *
	 * @param DOMElement $block The block's element.
	 */
	private function block_name( DOMElement $block ): string {
		foreach ( $this->classes( $block ) as $class_name ) {
			if ( str_starts_with( $class_name, 'wp-block-' ) ) {
				return preg_replace( '/^wp-block-(creel-)?/', '', $class_name );
			}
		}

		return $block->tagName; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
	}
}
