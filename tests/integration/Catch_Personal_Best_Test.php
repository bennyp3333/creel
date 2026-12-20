<?php
/**
 * Tests for creel's pick of each species' personal best, and the trophy that flags it.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Look;
use Creel\Position;
use Creel\Public_View;
use Creel\Species;

/**
 * A species' personal best is the first of its published catches in the Biggest sort: by weight,
 * weighed or estimated from the length, the earlier catch first of two as big. Only the current
 * one is flagged, wherever the catch shows as a card, a List row, Catch facts or in All Catches.
 */
final class Catch_Personal_Best_Test extends Journal_Test_Case {

	public function set_up(): void {
		parent::set_up();
		$this->sign_in_as( 'administrator' );
	}

	public function test_a_species_personal_best_is_its_first_published_catch_in_the_biggest_sort_an_estimate_included(): void {
		$this->publish_catch( $this->walleye( '2026-05-01', array( 'weight_kg' => 2.0 ) ) );
		$measured = $this->publish_catch( $this->walleye( '2026-05-02', array( 'length_cm' => 70.0 ) ) );
		$this->publish_catch( $this->walleye( '2026-05-03' ) );
		$perch = $this->publish_catch(
			array(
				'species'    => 'Yellow Perch',
				'local_date' => '2026-05-04',
				'weight_kg'  => 0.4,
			)
		);

		$this->assertSame(
			array(
				$this->species_id( 'Walleye' )      => $measured,
				$this->species_id( 'Yellow Perch' ) => $perch,
			),
			$this->bests(),
			'A 70 cm walleye\'s estimated weight beats a weighed 2 kg one.'
		);
	}

	public function test_of_two_as_big_the_earlier_catch_is_the_personal_best_whenever_it_was_logged(): void {
		$this->publish_catch( $this->walleye( '2026-05-03', array( 'weight_kg' => 2.0 ) ) );
		$earlier = $this->publish_catch( $this->walleye( '2026-05-01', array( 'weight_kg' => 2.0 ) ) );

		$this->assertSame( array( $this->species_id( 'Walleye' ) => $earlier ), $this->bests() );
	}

	public function test_only_published_catches_count_so_a_bigger_draft_or_trashed_fish_takes_nothing(): void {
		$published = $this->publish_catch( $this->walleye( '2026-05-01', array( 'weight_kg' => 2.0 ) ) );
		Catches::create( $this->walleye( '2026-05-02', array( 'weight_kg' => 5.0 ) ) );
		$trashed = $this->publish_catch( $this->walleye( '2026-05-03', array( 'weight_kg' => 6.0 ) ) );
		wp_trash_post( $trashed );

		$this->assertSame( array( $this->species_id( 'Walleye' ) => $published ), $this->bests() );
	}

	public function test_a_new_best_takes_over_as_soon_as_the_journal_changes(): void {
		$old = $this->publish_catch( $this->walleye( '2026-05-01', array( 'weight_kg' => 2.0 ) ) );
		$this->assertSame( array( $this->species_id( 'Walleye' ) => $old ), $this->bests() );

		$new = $this->publish_catch( $this->walleye( '2026-05-02', array( 'weight_kg' => 2.5 ) ) );
		$this->assertSame( array( $this->species_id( 'Walleye' ) => $new ), $this->bests(), 'A bigger fish published takes over.' );

		$this->assertTrue( Catches::update( $old, array( 'weight_kg' => 3.0 ) ) );
		$this->assertSame( array( $this->species_id( 'Walleye' ) => $old ), $this->bests(), 'A fish weighed again can take it back.' );

		$this->assertTrue( Catches::update( $old, array( 'species' => 'Sauger' ) ) );
		$this->assertSame(
			array(
				$this->species_id( 'Walleye' ) => $new,
				$this->species_id( 'Sauger' )  => $old,
			),
			$this->bests(),
			'A fish moved to another species takes its size with it.'
		);

		wp_trash_post( $new );
		$this->assertSame( array( $this->species_id( 'Sauger' ) => $old ), $this->bests(), 'A species left with no published fish has none.' );
	}

	public function test_every_species_best_is_worked_out_at_once_in_as_many_queries_for_many_species_as_for_one(): void {
		global $wpdb;
		$this->publish_catch( $this->walleye( '2026-05-01', array( 'weight_kg' => 2.0 ) ) );
		$this->publish_catch( $this->walleye( '2026-05-02', array( 'length_cm' => 50.0 ) ) );
		$queries_for = function () use ( $wpdb ): int {
			wp_cache_flush();
			$before = $wpdb->num_queries;
			$this->bests();

			return $wpdb->num_queries - $before;
		};
		$for_one     = $queries_for();

		foreach ( array( 'Yellow Perch', 'Sauger', 'Northern Pike', 'Smallmouth Bass' ) as $number => $species ) {
			$this->publish_catch(
				array(
					'species'    => $species,
					'local_date' => '2026-05-0' . ( 3 + $number ),
					'length_cm'  => 40.0,
				)
			);
		}

		$this->assertCount( 5, $this->bests() );
		$this->assertSame( $for_one, $queries_for() );

		$before = $wpdb->num_queries;
		$this->bests();
		$this->assertSame( $before, $wpdb->num_queries, 'Asked again with nothing changed, they take no query: every card asks.' );
	}

	public function test_the_best_ones_card_carries_the_trophy_on_a_ribbon_in_the_top_corner_and_only_while_it_stands(): void {
		$best  = $this->publish_catch( $this->walleye( '2026-05-01', array( 'weight_kg' => 2.5 ) ) );
		$other = $this->publish_catch( $this->walleye( '2026-05-02', array( 'weight_kg' => 2.0 ) ) );
		$list  = '<!-- wp:creel/catch-list {"source":"all"} /-->';

		$cards = $this->items( 'creel-catch-card', $this->page_holding( $list ) );
		$flag  = $this->flag_in( $cards[ $best ] );
		$this->assertSame( array( 'creel-ribbon' ), $this->classes( $flag ), 'The trophy sits on a ribbon.' );
		$top = $this->find( $cards[ $best ], './/*[' . $this->has_class( 'creel-catch-card-top' ) . ']' )[0];
		$this->assertSame( $top, $flag->parentNode, 'It takes the top corner across from the date.' ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
		$this->assertSame( $this->text_of( $this->find( $top, './/time' )[0] ), $this->text_of( $top ), 'It has no words of its own beside the date.' );
		$this->assertCount( 0, $this->flags_in( $cards[ $other ] ) );

		$new   = $this->publish_catch( $this->walleye( '2026-05-03', array( 'weight_kg' => 3.0 ) ) );
		$cards = $this->items( 'creel-catch-card', $this->page_holding( $list ) );
		$this->assertCount( 1, $this->flags_in( $cards[ $new ] ), 'A bigger fish takes the flag.' );
		$this->assertCount( 0, $this->flags_in( $cards[ $best ] ), 'The old best loses it.' );
	}

	public function test_the_best_ones_list_row_shows_the_plain_trophy_after_its_made_title_a_hidden_ones_too(): void {
		$hidden = $this->publish_catch(
			$this->walleye(
				'2026-05-01',
				array(
					'weight_kg'     => 2.5,
					'privacy_level' => 'hidden',
				)
			)
		);
		$other  = $this->publish_catch( $this->walleye( '2026-05-02', array( 'weight_kg' => 2.0 ) ) );

		$rows  = $this->items( 'creel-catch-row', $this->page_holding( '<!-- wp:creel/catch-list {"source":"all","display":"list"} /-->' ) );
		$title = $this->find( $rows[ $hidden ], './/*[' . $this->has_class( 'creel-catch-row-title' ) . ']' )[0];
		$flag  = $this->flag_in( $title );
		$this->assertSame( 'svg', $flag->tagName, 'The trophy alone, on no ribbon.' ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
		$end = $title->lastChild; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
		$this->assertSame( $flag, $end->lastChild, 'It comes after the made title.' ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
		$this->assertContains( 'creel-catch-row-title-end', $this->classes( $end ) );
		$this->assertStringEndsWith( ' ' . $this->text_of( $end ), get_the_title( $hidden ), 'Held to the title\'s last word.' );
		$this->assertSame( get_the_title( $hidden ), $this->text_of( $title ) );
		$this->assertCount( 0, $this->flags_in( $rows[ $other ] ) );
	}

	public function test_the_best_ones_catch_facts_say_personal_best_beside_the_species_under_the_ribbon(): void {
		$best  = $this->publish_catch( $this->walleye( '2026-05-01', array( 'weight_kg' => 2.5 ) ) );
		$other = $this->publish_catch( $this->walleye( '2026-05-02', array( 'weight_kg' => 2.0 ) ) );
		wp_set_current_user( 0 );

		$facts = $this->catch_facts( $best );
		$this->assertSame( 'Walleye Personal best', $this->text_of( $this->find( $facts, './/*[' . $this->has_class( 'creel-card-head' ) . ']/dd' )[0] ) );
		$ribbons = $this->find( $facts, './*[' . $this->has_class( 'creel-ribbon' ) . ']' );
		$this->assertCount( 1, $ribbons, 'The ribbon hangs from the card itself.' );
		$this->assertCount( 1, $this->find( $ribbons[0], './/*[' . $this->has_class( 'creel-icon-trophy' ) . ']' ) );
		$this->assertSame( 'true', $ribbons[0]->getAttribute( 'aria-hidden' ), 'The words say it, once.' );

		$facts = $this->catch_facts( $other );
		$this->assertStringNotContainsString( 'Personal best', $this->text_of( $facts ) );
		$this->assertCount( 0, $this->find( $facts, './/*[' . $this->has_class( 'creel-ribbon' ) . ']' ) );
	}

	public function test_all_catches_shows_the_plain_trophy_after_the_best_ones_title_in_the_sites_icon_style(): void {
		$best  = $this->publish_catch( $this->walleye( '2026-05-01', array( 'weight_kg' => 2.5 ) ) );
		$other = $this->publish_catch( $this->walleye( '2026-05-02', array( 'weight_kg' => 2.0 ) ) );
		$draft = Catches::create( $this->walleye( '2026-05-03', array( 'weight_kg' => 4.0 ) ) );
		$perch = $this->publish_catch(
			array(
				'species'    => 'Yellow Perch',
				'local_date' => '2026-05-04',
				'weight_kg'  => 0.4,
				'featured'   => true,
			)
		);

		$document = new DOMDocument();
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $this->catch_list(), LIBXML_NOERROR | LIBXML_NOWARNING );
		// The title's cell: a td, or from WordPress 7.2 the row's header, a th.
		$title_of = fn( int $catch_id ): DOMElement => ( new DOMXPath( $document ) )->query( "//tr[@id='post-{$catch_id}']/*[" . $this->has_class( 'column-title' ) . ']/strong' )[0];

		$flag = $this->flag_in( $title_of( $best ) );
		$this->assertSame( 'svg', $flag->tagName, 'The trophy alone, on no ribbon.' ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
		$this->assertSame( 'row-title', $this->find( $flag, 'preceding-sibling::*[1]' )[0]->getAttribute( 'class' ), 'It comes straight after the title.' );
		$this->assertCount( 0, $this->flags_in( $title_of( $other ) ) );
		$this->assertCount( 0, $this->flags_in( $title_of( $draft ) ), 'A draft is never flagged, however big.' );
		$labels = $this->find( $this->flag_in( $title_of( $perch ) ), 'following-sibling::*[' . $this->has_class( 'post-state' ) . ']' );
		$this->assertSame( 'Featured', $this->text_of( $labels[0] ), 'Its labels follow the trophy.' );

		set_current_screen( 'edit-' . Catches::POST_TYPE );
		do_action( 'admin_enqueue_scripts', 'edit.php' );
		$this->assertTrue( wp_style_is( Look::STYLE, 'enqueued' ), 'The trophy is drawn in the icon style.' );
		$this->assertStringContainsString( ':root{--creel-icon-colour:', implode( '', (array) wp_styles()->get_data( Look::STYLE, 'after' ) ), 'And the site\'s icon colour.' );
		$this->assertTrue( wp_style_is( 'global-styles-css-custom-properties', 'enqueued' ), 'Which is one of the theme\'s colours.' );
	}

	public function test_the_flag_shows_nowhere_else_not_in_feeds_titles_map_popups_or_the_photo_viewer(): void {
		$best = $this->publish_catch(
			$this->walleye(
				'2026-05-01',
				array(
					'weight_kg' => 2.5,
					'position'  => new Position( 16.1591357, -44.7531357 ),
				)
			)
		);
		$this->add_file_to( $this->catch_photo(), 'best-walleye.jpg', $best );
		self::factory()->post->create( array( 'post_content' => '<!-- wp:creel/catch-list {"source":"all"} /-->' ) );
		wp_set_current_user( 0 );

		$page = $this->request_page( get_permalink( $best ) )['html'];
		$this->assertSame( 1, substr_count( $page, 'creel-icon-trophy' ), 'On its page, only Catch facts carries it: not the photo viewer, nor its title.' );
		$this->assertSame( 1, preg_match( '#<title>([^<]*)</title>#', $page, $title ) );
		$this->assertStringNotContainsString( 'Personal best', $title[1] );

		$map = $this->map_data( $this->page_holding( '<!-- wp:creel/map /-->' ) );
		$this->assertSame( get_permalink( $best ), $map['cells'][0]['newest'][0]['link'], 'The map should show the catch.' );
		$this->assertDoesNotMatchRegularExpression( '/trophy|personal.best/i', (string) wp_json_encode( $map ), 'Its pop-up carries no flag.' );

		$feed = $this->request_feed( home_url( '/feed/' ) );
		$this->assertStringContainsString( get_the_title( $best ), $feed, 'The feed should hold the catch, and the post listing it.' );
		$this->assertDoesNotMatchRegularExpression( '/trophy|personal.best/i', $feed, 'No feed item carries the flag.' );
	}

	/**
	 * A walleye's fields, as Catches::create() takes them.
	 *
	 * @param string               $local_date The day it was caught.
	 * @param array<string, mixed> $fields     More fields.
	 * @return array<string, mixed>
	 */
	private function walleye( string $local_date, array $fields = array() ): array {
		return $fields + array(
			'species'    => 'Walleye',
			'local_date' => $local_date,
			'local_time' => '07:00',
		);
	}

	/**
	 * A species' term ID.
	 *
	 * @param string $name Its name.
	 */
	private function species_id( string $name ): int {
		return (int) Species::named( $name );
	}

	/**
	 * The catches a page lists, each as its card or row.
	 *
	 * @param string $class_name The class of each, such as creel-catch-card.
	 * @param string $html       The page.
	 * @return array<int, DOMElement> Each card or row, by its catch's ID.
	 */
	private function items( string $class_name, string $html ): array {
		$document = new DOMDocument();
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING );
		$items = array();
		foreach ( ( new DOMXPath( $document ) )->query( '//li[' . $this->has_class( $class_name ) . ']' ) as $item ) {
			$items[ url_to_postid( $this->find( $item, './/a' )[0]->getAttribute( 'href' ) ) ] = $item;
		}

		return $items;
	}

	/**
	 * A catch's Catch facts, as a visitor gets its page.
	 *
	 * @param int $catch_id The catch.
	 * @return DOMElement The block's card.
	 */
	private function catch_facts( int $catch_id ): DOMElement {
		$document = new DOMDocument();
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $this->section( 'catch-facts', $this->request_page( get_permalink( $catch_id ) )['html'] ), LIBXML_NOERROR | LIBXML_NOWARNING );

		return ( new DOMXPath( $document ) )->query( '//div[' . $this->has_class( 'wp-block-creel-catch-facts' ) . ']' )[0];
	}

	/**
	 * The personal best's flags in an element: each image screen readers hear as "Personal best".
	 *
	 * @param DOMElement $element The element, such as a card.
	 * @return array<int, DOMElement>
	 */
	private function flags_in( DOMElement $element ): array {
		return $this->find( $element, './/*[@role="img"][@aria-label="Personal best"]' );
	}

	/**
	 * The one personal best's flag in an element, holding the trophy.
	 *
	 * @param DOMElement $element The element, such as a card.
	 */
	private function flag_in( DOMElement $element ): DOMElement {
		$flags = $this->flags_in( $element );
		$this->assertCount( 1, $flags, 'It should be flagged once.' );
		$this->assertCount( 1, $this->find( $flags[0], 'descendant-or-self::*[local-name()="svg"][' . $this->has_class( 'creel-icon-trophy' ) . ']' ), 'The flag is the trophy.' );

		return $flags[0];
	}

	/**
	 * Each species' personal best, as the public sees it, sorted by species.
	 *
	 * @return array<int, int> The catch's ID, by the species' term ID.
	 */
	private function bests(): array {
		$bests = Public_View::stats()->personal_bests;
		ksort( $bests );

		return $bests;
	}
}
