<?php
/**
 * Tests for the Catch list's Photo cards.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Locations;
use Creel\Species;
use Creel\Starting_Content;

/**
 * A catch card shows its text over the photo: the date in a top corner, and the species, the size
 * and the location at its foot, all inside one link. Each Catch list sets how many columns it has.
 */
final class Catch_List_Cards_Test extends Journal_Test_Case {

	public function set_up(): void {
		parent::set_up();
		update_option( 'date_format', 'F j, Y' );
		update_option( 'time_format', 'g:i a' );
		// Photos are added as the angler adds them.
		$this->sign_in_as( 'administrator' );
	}

	public function test_a_card_shows_the_date_in_a_top_corner_and_species_size_and_location_at_its_foot(): void {
		$catch_id = $this->publish_catch(
			array(
				'species'          => 'Walleye',
				'title'            => 'Dawn walleye',
				'local_date'       => '2025-11-15',
				'length_cm'        => 55.88,
				'weight_kg'        => 1.81436948,
				'kept_or_released' => 'released',
				'location'         => 'Breakwater Light',
				'featured'         => true,
			)
		);
		$photo    = $this->add_file_to( $this->catch_photo(), 'dawn-walleye.jpg', $catch_id );

		$card = $this->cards( $this->page_holding( '<!-- wp:creel/catch-list {"source":"featured"} /-->' ) )[0];

		$links = $this->find( $card, './/a' );
		$this->assertCount( 1, $links, 'The whole card is one link.' );
		$this->assertSame( get_permalink( $catch_id ), $links[0]->getAttribute( 'href' ) );
		$this->assertStringStartsWith( 'Dawn walleye', $this->text_of( $links[0] ), 'The link\'s name starts with the catch\'s title, for screen readers.' );
		$this->assertSame( wp_get_attachment_image_url( $photo, 'medium_large' ), $this->find( $card, './/*[' . $this->has_class( 'creel-catch-card-cover' ) . ']//img' )[0]->getAttribute( 'src' ) );
		$this->assertSame( 'Nov 15, 2025', $this->text_of( $this->part( $card, 'top' ) ), 'Another year\'s date is short, with its year.' );
		$this->assertSame( '2025-11-15', $this->find( $card, './/time' )[0]->getAttribute( 'datetime' ) );
		$this->assertSame( array( 'Walleye', '22 in · 4 lb', 'Breakwater Light' ), $this->lines( $this->part( $card, 'foot' ) ) );
		$this->assertStringNotContainsString( 'Released', $this->text_of( $card ), 'Kept or Released stays in Catch facts.' );
	}

	public function test_a_date_in_this_year_leaves_the_year_off(): void {
		$this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => current_time( 'Y' ) . '-01-05',
				'featured'   => true,
			)
		);

		$card = $this->cards( $this->page_holding( '<!-- wp:creel/catch-list {"source":"featured"} /-->' ) )[0];

		$this->assertSame( 'Jan 5', $this->text_of( $this->part( $card, 'top' ) ) );
	}

	public function test_on_a_sessions_page_each_card_shows_the_time_caught_in_place_of_the_date(): void {
		$session_id = $this->publish_session( array( 'local_date' => '2025-06-03' ) );
		$this->publish_catch(
			array(
				'species'    => 'Walleye',
				'session'    => $session_id,
				'local_time' => '06:40',
			)
		);
		$this->publish_catch(
			array(
				'species' => 'Yellow Perch',
				'session' => $session_id,
			)
		);

		$cards = $this->cards( $this->request_page( get_permalink( $session_id ) )['html'] );

		$this->assertSame( '6:40 am', $this->text_of( $this->part( $cards[0], 'top' ) ) );
		$this->assertSame( '2025-06-03T06:40', $this->find( $cards[0], './/time' )[0]->getAttribute( 'datetime' ) );
		$this->assertSame( '', $this->text_of( $this->part( $cards[1], 'top' ) ), 'A catch with no time caught leaves the corner empty: the page says the date.' );

		$elsewhere = $this->cards( $this->page_holding( '<!-- wp:creel/catch-list {"source":"session","sessionId":' . $session_id . '} /-->' ) );
		$this->assertSame( 'Jun 3, 2025', $this->text_of( $this->part( $elsewhere[0], 'top' ) ), 'Away from the session\'s page, the cards show the date.' );
	}

	public function test_each_catch_list_sets_its_columns_from_2_to_6_and_4_by_default(): void {
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-03',
			)
		);
		$chosen   = array(
			'source'   => 'chosen',
			'catchIds' => array( $catch_id ),
		);
		$list     = static fn( array $settings ): string => '<!-- wp:creel/catch-list ' . wp_json_encode( $settings + $chosen ) . ' /-->';

		$page = $this->page_holding( $list( array() ) . $list( array( 'columns' => 6 ) ) . $list( array( 'columns' => 2 ) ) . $list( array( 'columns' => 9 ) ) . $list( array( 'columns' => 1 ) ) . $list( array( 'count' => 1 ) ) );

		preg_match_all( '#<ul class="creel-catch-cards ([^"]*)"#', $page, $lists );
		$this->assertSame(
			array( 'is-shape-3-4 is-columns-4', 'is-shape-3-4 is-columns-6', 'is-shape-3-4 is-columns-2', 'is-shape-3-4 is-columns-4', 'is-shape-3-4 is-columns-4', 'is-shape-3-4 is-single' ),
			$lists[1],
			'A number out of range takes the default, and one large card has no columns.'
		);
	}

	public function test_the_block_takes_columns_from_2_to_6_and_4_by_default(): void {
		$columns = WP_Block_Type_Registry::get_instance()->get_registered( 'creel/catch-list' )->attributes['columns'];

		$this->assertSame(
			array(
				'type'    => 'integer',
				'minimum' => 2,
				'maximum' => 6,
				'default' => 4,
			),
			$columns
		);
	}

	public function test_the_catches_page_takes_its_lists_columns(): void {
		$this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-03',
			)
		);

		$page = $this->page_holding( '<!-- wp:creel/catch-list {"source":"all","count":24,"showFilters":true,"columns":5} /-->' );

		$this->assertStringContainsString( '<ul class="creel-catch-cards is-shape-3-4 is-columns-5">', $page );
	}

	public function test_in_the_editor_an_unpublished_catchs_card_carries_a_chip(): void {
		$published = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => current_time( 'Y' ) . '-06-10',
			)
		);
		$draft     = Catches::create(
			array(
				'species'    => 'Northern Pike',
				'local_date' => current_time( 'Y' ) . '-06-08',
			)
		);

		$cards = $this->cards(
			$this->preview_block(
				'creel/catch-list',
				array(
					'source'   => 'chosen',
					'catchIds' => array( $published, $draft ),
				)
			)
		);

		$chip = './/a//*[' . $this->has_class( 'creel-catch-card-top' ) . ']/*[' . $this->has_class( 'creel-catch-card-chip' ) . ']';
		$this->assertSame( array(), $this->find( $cards[0], $chip ) );
		$this->assertCount( 1, $this->find( $cards[1], $chip ), 'The chip is on the card, in its top corner.' );
		$this->assertSame( 'Not published', $this->text_of( $this->find( $cards[1], $chip )[0] ) );
	}

	public function test_creels_pages_and_layouts_set_their_lists_columns(): void {
		$this->activate_fresh_journal();
		$session_id = $this->publish_session( array( 'local_date' => '2025-06-03' ) );
		$this->publish_catch(
			array(
				'species'    => 'Walleye',
				'location'   => 'Breakwater Light',
				'session'    => $session_id,
				'local_time' => '06:40',
			)
		);
		$columns = function ( string $address ): int {
			$this->assertSame( 1, preg_match( '#<ul class="creel-catch-cards [^"]*\bis-columns-(\d)\b#', $this->request_page( $address )['html'], $found ), $address );

			return (int) $found[1];
		};

		$this->assertSame( 4, $columns( get_permalink( Starting_Content::catches_page() ) ), 'The Catches page' );
		$this->assertSame( 3, $columns( get_permalink( $session_id ) ), 'A session\'s page' );
		$this->assertSame( 3, $columns( get_term_link( get_term_by( 'name', 'Walleye', Species::TAXONOMY ) ) ), 'A species\' page' );
		$this->assertSame( 3, $columns( get_term_link( get_term_by( 'name', 'Breakwater Light', Locations::TAXONOMY ) ) ), 'A location\'s page' );
	}

	/**
	 * The Photo cards on a page, as DOM elements.
	 *
	 * @param string $html The page.
	 * @return array<int, DOMElement> Its cards, in order.
	 */
	private function cards( string $html ): array {
		$document = new DOMDocument();
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $this->section( 'catch-list', $html ), LIBXML_NOERROR | LIBXML_NOWARNING );

		return iterator_to_array( ( new DOMXPath( $document ) )->query( '//li[' . $this->has_class( 'creel-catch-card' ) . ']' ) );
	}

	/**
	 * A part of a card's text over the photo: the top corners or the foot.
	 *
	 * @param DOMElement $card The card.
	 * @param string     $part top or foot.
	 */
	private function part( DOMElement $card, string $part ): DOMElement {
		$found = $this->find( $card, './/*[' . $this->has_class( 'creel-catch-card-' . $part ) . ']' );
		$this->assertCount( 1, $found, "The card should have one {$part}." );

		return $found[0];
	}

	/**
	 * The lines of a card's foot, in order.
	 *
	 * @param DOMElement $foot The foot.
	 * @return string[] Each line's text.
	 */
	private function lines( DOMElement $foot ): array {
		$lines = array();
		foreach ( $this->find( $foot, './*' ) as $line ) {
			$lines[] = $this->text_of( $line );
		}

		return $lines;
	}
}
