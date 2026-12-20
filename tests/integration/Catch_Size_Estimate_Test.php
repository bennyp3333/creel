<?php
/**
 * Tests for size estimates where they show.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Species;

/**
 * A catch with a length but no weight shows an estimated weight, and one with a weight but no
 * length an estimated length, from its species' standard-weight formula (Size_Estimates_Test
 * works them out): with "~" in front, greyed and rounded coarsely, on Catch facts, catch cards,
 * List rows and All Catches' Size column, and never in feed items or made titles.
 *
 * A 20 in (50.8 cm) largemouth bass weighs 4.69 lb (2.127 kg) by its formula.
 */
final class Catch_Size_Estimate_Test extends Journal_Test_Case {

	use List_Screen_Reading;

	public function set_up(): void {
		parent::set_up();
		update_option( 'creel_settings', array( 'units' => 'imperial' ) );
	}

	public function test_a_measured_fish_s_catch_facts_show_its_estimated_weight_greyed_with_a_tilde(): void {
		$catch_id = $this->bass( array( 'length_cm' => 50.8 ) );

		$facts = $this->facts( $this->page_as_visitor( $catch_id ) );

		$this->assertSame( '20 in', $this->text_of( $facts['Length'] ) );
		$this->assertSame( '~4 lb 12 oz', $this->text_of( $facts['Weight'], false ), 'Rounded to the nearest 4 oz.' );
		$this->assertSame( '~4 lb 12 oz (estimated)', $this->text_of( $facts['Weight'] ), 'Screen readers hear that it\'s an estimate.' );
		$this->assertCount( 1, $this->estimates( $facts['Weight'] ), 'It\'s greyed.' );
		$this->assertCount( 0, $this->estimates( $facts['Length'] ), 'The figure taken isn\'t.' );
	}

	public function test_a_weighed_fish_s_catch_facts_show_its_estimated_length_rounded_to_a_centimetre_on_a_metric_site(): void {
		update_option( 'creel_settings', array( 'units' => 'metric' ) );
		$catch_id = $this->bass( array( 'weight_kg' => 2.1273 ) );

		$facts = $this->facts( $this->page_as_visitor( $catch_id ) );

		$this->assertSame( '~51 cm', $this->text_of( $facts['Length'], false ) );
		$this->assertSame( '2.13 kg', $this->text_of( $facts['Weight'] ) );
	}

	public function test_a_catch_card_shows_the_estimate_after_the_figure_taken(): void {
		$catch_id = $this->bass( array( 'length_cm' => 50.8 ) );

		$card = $this->first( $this->page_holding( '<!-- wp:creel/catch-list {"source":"chosen","catchIds":[' . $catch_id . ']} /-->' ), 'creel-catch-card-size' );

		$this->assertSame( '20 in · ~4 lb 12 oz', $this->text_of( $card, false ) );
		$this->assertSame( array( '~4 lb 12 oz (estimated)' ), array_map( fn( DOMElement $estimate ): string => $this->text_of( $estimate ), $this->estimates( $card ) ) );
	}

	public function test_a_list_row_shows_the_estimate_its_made_title_lacks_ahead_of_the_date_and_location(): void {
		$catch_id = $this->bass(
			array(
				'length_cm'  => 50.8,
				'local_date' => '2025-06-03',
				'location'   => 'Mill Pond',
			)
		);

		$page  = $this->page_holding( '<!-- wp:creel/catch-list {"source":"chosen","catchIds":[' . $catch_id . '],"display":"list"} /-->' );
		$title = $this->first( $page, 'creel-catch-row-title' );
		$facts = $this->first( $page, 'creel-catch-row-facts' );

		$this->assertSame( 'Largemouth Bass · 20 in', $this->text_of( $title ), 'The made title keeps to the figures taken.' );
		$this->assertSame( '~4 lb 12 oz · Jun 3, 2025 · Mill Pond', $this->text_of( $facts, false ) );
		$this->assertCount( 1, $this->estimates( $facts ) );
	}

	public function test_all_catches_size_column_shows_the_estimate_greyed(): void {
		$catch_id = $this->bass( array( 'length_cm' => 50.8 ) );
		$this->sign_in_as( 'editor' );

		$cell = $this->cell( $this->rows( $this->catch_list() )[ $catch_id ], 'creel_size' );

		$this->assertSame( '20 in · ~4 lb 12 oz', $this->text_of( $cell, false ) );
		$this->assertCount( 1, $this->estimates( $cell ) );
	}

	public function test_estimates_never_show_in_feed_items_or_made_titles(): void {
		$measured = $this->bass(
			array(
				'length_cm'  => 50.8,
				'local_date' => $this->days_ago( 2 ),
			)
		);
		$weighed  = $this->bass(
			array(
				'weight_kg'  => 2.1273,
				'local_date' => $this->days_ago( 3 ),
			)
		);

		$this->assertSame( 'Largemouth Bass · 20 in', get_the_title( $measured ) );
		$this->assertSame( 'Largemouth Bass · 4 lb 11 oz', get_the_title( $weighed ) );
		$items = wp_list_pluck( $this->main_feed_items(), 'content', 'link' );
		$this->assertStringContainsString( 'Largemouth Bass · 20 in ·', html_entity_decode( $items[ get_permalink( $measured ) ], ENT_QUOTES | ENT_HTML5 ) );
		$this->assertStringContainsString( 'Largemouth Bass · 4 lb 11 oz ·', html_entity_decode( $items[ get_permalink( $weighed ) ], ENT_QUOTES | ENT_HTML5 ) );
		foreach ( $items as $content ) {
			$this->assertStringNotContainsString( '~', $content );
			$this->assertStringNotContainsString( '4 lb 12 oz', $content );
		}
	}

	public function test_there_is_no_estimate_with_no_formula_outside_its_range_or_with_estimates_off(): void {
		$coho  = $this->publish_catch(
			array(
				'species'    => 'Coho Salmon',
				'local_date' => '2026-06-14',
				'length_cm'  => 60,
			)
		);
		$small = $this->bass( array( 'length_cm' => 12.7 ) );
		$off   = $this->publish_catch(
			array(
				'species'    => 'Saugeye',
				'local_date' => '2026-06-14',
				'length_cm'  => 50,
			)
		);
		$this->assertTrue( Species::update( (int) Catches::get( $off )->species->term_id, array( 'size_estimates' => 'off' ) ) );

		foreach ( array( $coho, $small, $off ) as $catch_id ) {
			$this->assertArrayNotHasKey( 'Weight', $this->facts( $this->page_as_visitor( $catch_id ) ) );
		}
	}

	public function test_a_species_from_the_list_takes_its_list_fish_s_formula_and_another_can_be_picked(): void {
		$this->use_species_list( array( 'itis:161989', 'Oncorhynchus mykiss', 71, array( 'en' => array( 'Rainbow Trout', 'Steelhead' ) ) ) );
		$species_id = Species::create_from_list( 'itis:161989' );
		$catch_id   = $this->publish_catch(
			array(
				'species'    => $species_id,
				'local_date' => '2026-06-14',
				'length_cm'  => 50.8,
			)
		);

		// A 20 in rainbow trout weighs 3.18 lb by the rivers formula, 3.43 lb by the lakes one.
		$this->assertSame( '~3 lb 4 oz', $this->text_of( $this->facts( $this->page_as_visitor( $catch_id ) )['Weight'], false ), 'The rivers formula, where there\'s no overall one.' );
		$this->assertTrue( Species::update( $species_id, array( 'size_estimates' => 'rainbow-trout/lentic' ) ) );
		$this->assertSame( '~3 lb 8 oz', $this->text_of( $this->facts( $this->page_as_visitor( $catch_id ) )['Weight'], false ) );
	}

	public function test_the_species_route_sends_each_species_formula_for_the_editor(): void {
		$this->sign_in_as( 'editor' );
		$bass     = Species::create( array( 'name' => 'Largemouth Bass' ) );
		$coho     = Species::create( array( 'name' => 'Coho Salmon' ) );
		$saugeye  = Species::create( array( 'name' => 'Saugeye' ) );
		$switched = Species::create( array( 'name' => 'Wiper' ) );
		$this->assertTrue( Species::update( $saugeye, array( 'size_estimates' => 'off' ) ) );

		$mine = wp_list_pluck( $this->rest( 'GET', '/creel/v1/species/mine' )->get_data(), 'size_formula', 'id' );

		$this->assertSame(
			array(
				'a'   => -5.528,
				'b'   => 3.273,
				'q'   => 0.0,
				'min' => 150,
				'max' => null,
			),
			$mine[ $bass ]
		);
		$this->assertNull( $mine[ $coho ] );
		$this->assertNull( $mine[ $saugeye ] );
		$this->assertSame( -5.201, $mine[ $switched ]['a'], 'Wiper takes palmetto bass\'s formula.' );

		$added = $this->rest( 'POST', '/creel/v1/species', array( 'name' => 'Tiger Muskie' ) )->get_data();
		$this->assertSame( -6.126, $added['size_formula']['a'], 'A species added from the editor comes with its formula.' );
	}

	/**
	 * Publishes a largemouth bass, added by hand.
	 *
	 * @param array<string, mixed> $fields Its other fields, such as its size.
	 * @return int The catch's ID.
	 */
	private function bass( array $fields ): int {
		return $this->publish_catch(
			$fields + array(
				'species'    => 'Largemouth Bass',
				'local_date' => '2026-06-14',
			)
		);
	}

	/**
	 * The values of a catch's page's Catch facts, by label.
	 *
	 * @param string $html The page.
	 * @return array<string, DOMElement> Each fact's value.
	 */
	private function facts( string $html ): array {
		$facts = array();
		foreach ( $this->find( $this->document( $this->section( 'catch-facts', $html ) ), '//div[' . $this->has_class( 'creel-fact' ) . ']' ) as $fact ) {
			$facts[ $this->text_of( $this->find( $fact, './dt' )[0] ) ] = $this->find( $fact, './dd' )[0];
		}

		return $facts;
	}

	/**
	 * The first element with a class on a page.
	 *
	 * @param string $html       The page.
	 * @param string $class_name The class.
	 */
	private function first( string $html, string $class_name ): DOMElement {
		$found = $this->find( $this->document( $html ), '//*[' . $this->has_class( $class_name ) . ']' );
		$this->assertNotEmpty( $found, "The page should have a {$class_name}." );

		return $found[0];
	}

	/**
	 * The estimates in an element, greyed.
	 *
	 * @param DOMElement $element The element.
	 * @return array<int, DOMElement>
	 */
	private function estimates( DOMElement $element ): array {
		return $this->find( $element, './/*[' . $this->has_class( 'creel-estimate' ) . ']' );
	}

	/**
	 * Some HTML as a document's root element.
	 *
	 * @param string $html The HTML.
	 */
	private function document( string $html ): DOMElement {
		$document = new DOMDocument();
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING );

		return $document->documentElement; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
	}
}
