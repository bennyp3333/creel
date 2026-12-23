<?php
/**
 * Tests for the Catches page's filters, as its address holds them.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catch_Filters;
use Creel\Cell;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * The Catches page keeps its filters in its address, as a plain form sends them: each species,
 * location, year, month, sun stage and moon phase picked as its own species=, location=, year=,
 * month=, sun= or moon=, then the sort and how many pages of catches are shown. A map's popup adds
 * the square it's for. The same filters make the addresses of its chips, Clear all, Load more and
 * the map.
 */
final class Catch_Filters_Test extends TestCase {

	public function test_filters_are_read_from_the_address_as_a_form_sends_them(): void {
		$filters = Catch_Filters::from_query( 'species=walleye&species=yellow-perch&location=breakwater-light&year=2025&year=2024&sort=biggest&pages=3' );

		$this->assertSame( array( 'walleye', 'yellow-perch' ), $filters->species );
		$this->assertSame( array( 'breakwater-light' ), $filters->locations );
		$this->assertSame( array( 2025, 2024 ), $filters->years );
		$this->assertSame( 'biggest', $filters->sort );
		$this->assertSame( 3, $filters->pages );
	}

	public function test_sun_stages_and_moon_phases_are_read_from_the_address_as_a_form_sends_them(): void {
		$filters = Catch_Filters::from_query( 'sun=dawn&sun=dusk&moon=new-moon&moon=full-moon' );

		$this->assertSame( array( 'dawn', 'dusk' ), $filters->sun_stages );
		$this->assertSame( array( 'new-moon', 'full-moon' ), $filters->moon_phases );
		$this->assertTrue( $filters->is_filtered() );
		$this->assertTrue( Catch_Filters::from_query( 'moon=full-moon' )->is_filtered() );
	}

	public function test_a_sun_stage_or_moon_phase_that_isnt_one_is_left_out(): void {
		$filters = Catch_Filters::from_query( 'sun=Dawn&sun=noon&sun=dawn&sun=dawn&sun=&moon=full&moon=blue-moon&moon=last-quarter&moon=last-quarter' );

		$this->assertSame( array( 'dawn' ), $filters->sun_stages );
		$this->assertSame( array( 'last-quarter' ), $filters->moon_phases );
		$this->assertFalse( Catch_Filters::from_query( 'sun=noon&moon=blue-moon' )->is_filtered() );
	}

	public function test_sun_stages_and_moon_phases_are_kept_in_the_address_after_the_year_as_the_form_has_them(): void {
		$filters = Catch_Filters::from_query( 'moon=full-moon&sun=dawn&year=2025&species=walleye&square=1km-8320-11872-4&moon=new-moon&sort=oldest&pages=2' );

		$this->assertSame( '/catches/?species=walleye&year=2025&sun=dawn&moon=full-moon&moon=new-moon&square=1km-8320-11872-4&sort=oldest&pages=2', $filters->address( '/catches/' ) );
		$this->assertSame( '/catches/?species=walleye&year=2025&sun=dawn&moon=full-moon&moon=new-moon&square=1km-8320-11872-4&sort=oldest&pages=3', $filters->next_page()->address( '/catches/' ), 'Load more keeps them.' );
		$this->assertSame( '/map/?species=walleye&year=2025&sun=dawn&moon=full-moon&moon=new-moon', $filters->for_map()->address( '/map/' ), 'The map takes them.' );
	}

	public function test_a_sun_stage_or_moon_phase_chip_takes_it_away_and_clear_all_takes_them_all(): void {
		$filters = Catch_Filters::from_query( 'sun=dawn&sun=dusk&moon=full-moon&moon=new-moon&sort=biggest&pages=2' );

		$this->assertSame( '/catches/?sun=dusk&moon=full-moon&moon=new-moon&sort=biggest', $filters->without( 'sun', 'dawn' )->address( '/catches/' ) );
		$this->assertSame( '/catches/?sun=dawn&sun=dusk&moon=new-moon&sort=biggest', $filters->without( 'moon', 'full-moon' )->address( '/catches/' ) );
		$this->assertSame( '/catches/?sun=dawn&sun=dusk&moon=full-moon&moon=new-moon&sort=biggest', $filters->without( 'year', '2025' )->address( '/catches/' ), 'Another chip keeps them.' );
		$this->assertSame( '/catches/?sort=biggest', $filters->cleared()->address( '/catches/' ) );
	}

	public function test_sun_stages_and_moon_phases_no_catch_has_are_left_out(): void {
		$filters = Catch_Filters::from_query( 'sun=dawn&sun=night&moon=full-moon&moon=last-quarter' );

		$known = $filters->among( array(), array(), array(), array(), array( 'night', 'day' ), array( 'last-quarter' ) );

		$this->assertSame( array( 'night' ), $known->sun_stages );
		$this->assertSame( array( 'last-quarter' ), $known->moon_phases );
	}

	public function test_months_are_read_from_the_address_as_numbers_from_1_to_12(): void {
		$filters = Catch_Filters::from_query( 'month=6&month=12&month=1&month=6' );

		$this->assertSame( array( 6, 12, 1 ), $filters->months );
		$this->assertTrue( $filters->is_filtered() );
	}

	public function test_a_month_that_isnt_1_to_12_is_left_out(): void {
		$filters = Catch_Filters::from_query( 'month=0&month=13&month=06&month=june&month=6.5&month=-6&month=&month[]=6&month=7' );

		$this->assertSame( array( 7 ), $filters->months );
		$this->assertFalse( Catch_Filters::from_query( 'month=13' )->is_filtered() );
	}

	public function test_months_are_kept_in_the_address_right_after_the_year(): void {
		$filters = Catch_Filters::from_query( 'moon=full-moon&month=7&year=2025&species=walleye&month=6&square=1km-8320-11872-4&sort=oldest&pages=2' );

		$this->assertSame( '/catches/?species=walleye&year=2025&month=7&month=6&moon=full-moon&square=1km-8320-11872-4&sort=oldest&pages=2', $filters->address( '/catches/' ) );
		$this->assertSame( '/catches/?species=walleye&year=2025&month=7&month=6&moon=full-moon&square=1km-8320-11872-4&sort=oldest&pages=3', $filters->next_page()->address( '/catches/' ), 'Load more keeps them.' );
		$this->assertSame( '/map/?species=walleye&year=2025&month=7&month=6&moon=full-moon', $filters->for_map()->address( '/map/' ), 'The map takes them.' );
		$this->assertSame( '/catches/?month=6', Catch_Filters::from_query( 'month=6' )->address( '/catches/' ) );
	}

	public function test_a_month_chip_takes_that_month_away_and_leaves_the_year(): void {
		$filters = Catch_Filters::from_query( 'year=2026&month=6&month=7&sort=biggest&pages=2' );

		$this->assertSame( '/catches/?year=2026&month=7&sort=biggest', $filters->without( 'month', '6' )->address( '/catches/' ) );
		$this->assertSame( '/catches/?month=6&month=7&sort=biggest', $filters->without( 'year', '2026' )->address( '/catches/' ), 'The year\'s chip leaves the months.' );
		$this->assertSame( '/catches/?sort=biggest', $filters->cleared()->address( '/catches/' ) );
	}

	public function test_months_no_catch_has_are_left_out(): void {
		$filters = Catch_Filters::from_query( 'month=6&month=2&month=7&sort=oldest' );

		$known = $filters->among( array(), array(), array(), array( 6, 7, 8 ), array(), array() );

		$this->assertSame( array( 6, 7 ), $known->months );
		$this->assertSame( 'oldest', $known->sort );
	}

	public function test_a_month_lists_its_catches_of_every_year_or_with_a_year_of_that_year(): void {
		$catches = array(
			$this->caught( 1, year: 2026, month: 7 ),
			$this->caught( 2, year: 2026, month: 6 ),
			$this->caught( 3, year: 2026, month: 5 ),
			$this->caught( 4, year: 2025, month: 7 ),
			$this->caught( 5, year: 2025, month: 6 ),
			$this->caught( 6, year: 2024, month: 6 ),
			$this->caught( 7, year: 0, month: 0 ),
		);

		$this->assertSame( array( 2, 5, 6 ), $this->ids( Catch_Filters::from_query( 'month=6' )->apply( $catches ) ), 'June of every year; a catch with no date is in no month.' );
		$this->assertSame( array( 2 ), $this->ids( Catch_Filters::from_query( 'year=2026&month=6' )->apply( $catches ) ) );
		$this->assertSame( array( 1, 2, 4, 5 ), $this->ids( Catch_Filters::from_query( 'year=2025&year=2026&month=6&month=7' )->apply( $catches ) ), 'Both months of both years.' );
		$this->assertSame( array( 2, 5, 6 ), $this->ids( Catch_Filters::from_query( 'month=6&species=walleye' )->apply( $catches ) ) );
		$this->assertSame( array(), $this->ids( Catch_Filters::from_query( 'month=6&species=yellow-perch' )->apply( $catches ) ), 'Every filter must match.' );
	}

	public function test_an_address_without_filters_shows_the_first_page_newest_first(): void {
		$filters = Catch_Filters::from_query( '' );

		$this->assertSame( array(), $filters->species );
		$this->assertSame( array(), $filters->locations );
		$this->assertSame( array(), $filters->years );
		$this->assertSame( 'newest', $filters->sort );
		$this->assertSame( 1, $filters->pages );
		$this->assertFalse( $filters->is_filtered() );
	}

	public function test_values_no_filter_takes_are_left_out(): void {
		$filters = Catch_Filters::from_query( 'species=Walleye&species=walleye&species=walleye&species=%3Cb%3E&species[]=perch&location=&year=25&year=2025.5&year=2025&sort=largest&pages=0&utm_source=feed' );

		$this->assertSame( array( 'walleye' ), $filters->species, 'A slug is lower case, and each is taken once.' );
		$this->assertSame( array(), $filters->locations );
		$this->assertSame( array( 2025 ), $filters->years );
		$this->assertSame( 'newest', $filters->sort );
		$this->assertSame( 1, $filters->pages );
	}

	public function test_the_address_holds_the_filters_as_a_form_sends_them_leaving_out_defaults(): void {
		$filters = Catch_Filters::from_query( 'year=2025&species=walleye&species=yellow-perch&location=breakwater-light&sort=biggest&pages=2' );

		$this->assertSame( 'https://fish.example/catches/?species=walleye&species=yellow-perch&location=breakwater-light&year=2025&sort=biggest&pages=2', $filters->address( 'https://fish.example/catches/' ) );
		$this->assertSame( 'https://fish.example/catches/', Catch_Filters::from_query( 'sort=newest&pages=1' )->address( 'https://fish.example/catches/' ) );
		$this->assertSame( 'https://fish.example/?post_type=creel_catch&year=2025', Catch_Filters::from_query( 'year=2025' )->address( 'https://fish.example/?post_type=creel_catch' ), 'Plain addresses keep their own query.' );
		$this->assertSame( 'https://fish.example/catches/?species=ruffe-caf%25c3%25a9', Catch_Filters::from_query( 'species=ruffe-caf%25c3%25a9' )->address( 'https://fish.example/catches/' ) );
	}

	public function test_a_chip_takes_its_filter_away_and_goes_back_to_the_first_page(): void {
		$filters = Catch_Filters::from_query( 'species=walleye&species=yellow-perch&location=breakwater-light&year=2025&sort=oldest&pages=3' );

		$this->assertSame( '/catches/?species=yellow-perch&location=breakwater-light&year=2025&sort=oldest', $filters->without( 'species', 'walleye' )->address( '/catches/' ) );
		$this->assertSame( '/catches/?species=walleye&species=yellow-perch&year=2025&sort=oldest', $filters->without( 'location', 'breakwater-light' )->address( '/catches/' ) );
		$this->assertSame( '/catches/?species=walleye&species=yellow-perch&location=breakwater-light&sort=oldest', $filters->without( 'year', '2025' )->address( '/catches/' ) );
	}

	public function test_clear_all_takes_every_filter_away_and_keeps_the_sort(): void {
		$filters = Catch_Filters::from_query( 'species=walleye&location=breakwater-light&year=2025&sort=biggest&pages=3' );

		$this->assertSame( '/catches/?sort=biggest', $filters->cleared()->address( '/catches/' ) );
	}

	public function test_load_more_shows_one_more_page(): void {
		$this->assertSame( '/catches/?species=walleye&pages=2', Catch_Filters::from_query( 'species=walleye' )->next_page()->address( '/catches/' ) );
		$this->assertSame( '/catches/?sort=oldest&pages=4', Catch_Filters::from_query( 'sort=oldest&pages=3' )->next_page()->address( '/catches/' ) );
	}

	public function test_the_map_takes_the_species_locations_and_years_picked(): void {
		$filters = Catch_Filters::from_query( 'species=walleye&location=breakwater-light&year=2025&square=1km-8321-11873&sort=biggest&pages=2' );

		$this->assertSame( '/map/?species=walleye&location=breakwater-light&year=2025', $filters->for_map()->address( '/map/' ) );
	}

	public function test_a_square_from_a_maps_popup_is_kept_in_the_address_until_its_chip_takes_it_away(): void {
		$filters = Catch_Filters::from_query( 'species=walleye&square=1km-8320-11872-4&sort=oldest&pages=2' );

		$this->assertSame( '1km-8320-11872-4', $filters->square->id() );
		$this->assertTrue( Catch_Filters::from_query( 'square=1km-8321-11873' )->is_filtered() );
		$this->assertSame( '/catches/?species=walleye&square=1km-8320-11872-4&sort=oldest&pages=2', $filters->address( '/catches/' ) );
		$this->assertSame( '/catches/?species=walleye&sort=oldest', $filters->without( 'square', '1km-8320-11872-4' )->address( '/catches/' ) );
		$this->assertSame( '/catches/?square=1km-8320-11872-4&sort=oldest', $filters->without( 'species', 'walleye' )->address( '/catches/' ), 'Another chip keeps it.' );
		$this->assertSame( '/catches/?species=walleye&square=1km-8320-11872-4&sort=oldest&pages=3', $filters->next_page()->address( '/catches/' ) );
		$this->assertSame( '/catches/?sort=oldest', $filters->cleared()->address( '/catches/' ) );
		$this->assertSame( '1km-8320-11872-4', $filters->among( array( 'walleye' ), array(), array(), array(), array(), array() )->square->id(), 'Any square of the grid may hold catches.' );
		$this->assertNull( Catch_Filters::from_query( 'square=1km-8320-11872-3' )->square, 'One that isn\'t a square is left out.' );
	}

	public function test_values_the_journal_lacks_are_left_out(): void {
		$filters = Catch_Filters::from_query( 'species=walleye&species=moonscale-sculpin&location=hushwater-pond&location=breakwater-light&year=1999&year=2025&sort=oldest&pages=2' );

		$known = $filters->among( array( 'walleye', 'yellow-perch' ), array( 'breakwater-light' ), array( 2025, 2024 ), array(), array(), array() );

		$this->assertSame( array( 'walleye' ), $known->species );
		$this->assertSame( array( 'breakwater-light' ), $known->locations );
		$this->assertSame( array( 2025 ), $known->years );
		$this->assertSame( 'oldest', $known->sort );
		$this->assertSame( 2, $known->pages );
	}

	public function test_a_catch_matches_any_value_picked_in_a_filter_and_every_filter_picked(): void {
		$catches = array(
			$this->caught( 1, 'walleye', 'breakwater-light', 2026 ),
			$this->caught( 2, 'yellow-perch', 'breakwater-light', 2025 ),
			$this->caught( 3, 'walleye', '', 2025 ),
			$this->caught( 4, 'rock-bass', 'mill-pond', 2025 ),
			$this->caught( 5, 'walleye', 'mill-pond', 2024 ),
		);

		$this->assertSame( array( 1, 2, 3, 5 ), $this->ids( Catch_Filters::from_query( 'species=walleye&species=yellow-perch' )->apply( $catches ) ) );
		$this->assertSame( array( 2, 3 ), $this->ids( Catch_Filters::from_query( 'species=walleye&species=yellow-perch&year=2025' )->apply( $catches ) ) );
		$this->assertSame( array( 1, 2, 5 ), $this->ids( Catch_Filters::from_query( 'location=breakwater-light&location=mill-pond&species=walleye&species=yellow-perch' )->apply( $catches ) ), 'A catch that shows no location is never at one.' );
		$this->assertSame( array( 1, 2, 3, 4, 5 ), $this->ids( Catch_Filters::from_query( '' )->apply( $catches ) ) );
	}

	public function test_a_catch_matches_any_sun_stage_or_moon_phase_picked_and_never_one_it_lacks(): void {
		$catches = array(
			$this->caught( 1, sun_stage: 'dawn', moon_phase: 'full-moon' ),
			$this->caught( 2, sun_stage: 'day', moon_phase: 'full-moon' ),
			$this->caught( 3, sun_stage: '', moon_phase: 'new-moon' ),
			$this->caught( 4, species: 'yellow-perch', sun_stage: 'dusk', moon_phase: 'waxing-crescent' ),
			$this->caught( 5, sun_stage: 'dawn', moon_phase: '' ),
			$this->caught( 6, sun_stage: 'night', moon_phase: 'new-moon' ),
		);

		$this->assertSame( array( 1, 4, 5 ), $this->ids( Catch_Filters::from_query( 'sun=dawn&sun=dusk' )->apply( $catches ) ) );
		$this->assertSame( array( 1, 2, 3, 6 ), $this->ids( Catch_Filters::from_query( 'moon=new-moon&moon=full-moon' )->apply( $catches ) ), 'A catch with no moon phase never matches.' );
		$this->assertSame( array( 1 ), $this->ids( Catch_Filters::from_query( 'sun=dawn&moon=full-moon&moon=new-moon' )->apply( $catches ) ), 'A catch with no sun stage never matches.' );
		$this->assertSame( array( 1, 5 ), $this->ids( Catch_Filters::from_query( 'species=walleye&sun=dawn&sun=dusk' )->apply( $catches ) ) );
	}

	public function test_a_square_lists_the_catches_whose_cell_is_within_it(): void {
		$catches = array(
			$this->caught( 1, cell: new Cell( '1km', 8320, 11872 ) ),
			$this->caught( 2, cell: new Cell( '1km', 8324, 11872 ) ),
			$this->caught( 3, cell: null ),
			$this->caught( 4, species: 'yellow-perch', cell: new Cell( '1km', 8323, 11875 ) ),
			$this->caught( 5, cell: new Cell( '250m', 33290, 47500 ) ),
		);

		$this->assertSame( array( 1, 4, 5 ), $this->ids( Catch_Filters::from_query( 'square=1km-8320-11872-4' )->apply( $catches ) ), 'A catch that shows no cell is in no square.' );
		$this->assertSame( array( 1, 5 ), $this->ids( Catch_Filters::from_query( 'species=walleye&square=1km-8320-11872-4' )->apply( $catches ) ) );
	}

	public function test_oldest_first_reverses_the_newest_first_order(): void {
		$catches = array( $this->caught( 1 ), $this->caught( 2 ), $this->caught( 3 ) );

		$this->assertSame( array( 3, 2, 1 ), $this->ids( Catch_Filters::from_query( 'sort=oldest' )->apply( $catches ) ) );
	}

	public function test_biggest_lists_fish_by_weight_weighed_or_estimated_then_by_length_then_the_rest_newest_first(): void {
		$catches = array(
			$this->caught( 1, length_cm: 80.0, weight_kg: 1.2 ),
			$this->caught( 2, length_cm: 55.0, estimated_weight_kg: 2.5 ),
			$this->caught( 3 ),
			$this->caught( 4, weight_kg: 3.4 ),
			$this->caught( 5, length_cm: 60.0 ),
			$this->caught( 6, weight_kg: 1.2 ),
			$this->caught( 7, length_cm: 75.0 ),
			$this->caught( 8 ),
			$this->caught( 9, length_cm: 12.0, estimated_weight_kg: 0.02 ),
		);

		$this->assertSame( array( 4, 2, 6, 1, 9, 7, 5, 3, 8 ), $this->ids( Catch_Filters::from_query( 'sort=biggest' )->apply( $catches ) ), 'A fish with both figures goes by its weight, however long.' );
	}

	public function test_of_two_as_big_the_earlier_catch_comes_first(): void {
		$catches = array(
			$this->caught( 1, weight_kg: 2.0 ),
			$this->caught( 2, length_cm: 50.0, estimated_weight_kg: 2.0 ),
			$this->caught( 3, length_cm: 40.0 ),
			$this->caught( 4, length_cm: 40.0 ),
			$this->caught( 5 ),
			$this->caught( 6 ),
		);

		$this->assertSame( array( 2, 1, 4, 3, 5, 6 ), $this->ids( Catch_Filters::from_query( 'sort=biggest' )->apply( $catches ) ), 'Fish with no size stay newest first.' );
	}

	public function test_biggest_ranks_the_catches_the_filters_list(): void {
		$catches = array(
			$this->caught( 1, weight_kg: 1.0 ),
			$this->caught( 2, species: 'yellow-perch', weight_kg: 5.0 ),
			$this->caught( 3, weight_kg: 2.0 ),
		);

		$this->assertSame( array( 3, 1 ), $this->ids( Catch_Filters::from_query( 'species=walleye&sort=biggest' )->apply( $catches ) ) );
	}

	public function test_each_species_personal_best_is_its_first_catch_in_the_biggest_sort_an_estimate_included(): void {
		$catches = array(
			$this->caught( 1, weight_kg: 1.4 ),
			$this->caught( 2, species: 'yellow-perch', length_cm: 30.0 ),
			$this->caught( 3, length_cm: 62.0, estimated_weight_kg: 2.3 ),
			$this->caught( 4, weight_kg: 2.1 ),
			$this->caught( 5, species: 'yellow-perch', length_cm: 33.0 ),
		);

		$this->assertSame(
			array(
				'walleye'      => 3,
				'yellow-perch' => 5,
			),
			Catch_Filters::personal_bests( $catches ),
			'A measured fish whose estimate beats every weighed one is the best.'
		);
	}

	public function test_of_two_as_big_the_earlier_catch_stays_the_personal_best(): void {
		$catches = array(
			$this->caught( 1, weight_kg: 2.0 ),
			$this->caught( 2, length_cm: 50.0, estimated_weight_kg: 2.0 ),
			$this->caught( 3, weight_kg: 1.0 ),
		);

		$this->assertSame( array( 'walleye' => 2 ), Catch_Filters::personal_bests( $catches ) );
	}

	public function test_a_fish_with_no_size_is_never_a_personal_best(): void {
		$catches = array(
			$this->caught( 1 ),
			$this->caught( 2, species: 'yellow-perch' ),
			$this->caught( 3, species: 'yellow-perch', length_cm: 20.0 ),
			$this->caught( 4, species: '' ),
		);

		$this->assertSame( array( 'yellow-perch' => 3 ), Catch_Filters::personal_bests( $catches ), 'Nor does a catch with no species have one.' );
	}

	public function test_a_species_hand_pick_is_its_personal_best_whatever_its_size_and_the_biggest_sort_ignores_it(): void {
		$catches = array(
			$this->caught( 1, weight_kg: 4.0 ),
			$this->caught( 2, picked: true ),
			$this->caught( 3, species: 'yellow-perch', weight_kg: 0.4 ),
			$this->caught( 4, species: 'yellow-perch', weight_kg: 0.3, picked: true ),
			$this->caught( 5, species: 'sauger', length_cm: 40.0 ),
		);

		$this->assertSame(
			array(
				'walleye'      => 2,
				'yellow-perch' => 4,
				'sauger'       => 5,
			),
			Catch_Filters::personal_bests( $catches ),
			'A fish never measured can be one by hand; a species with no hand pick keeps creel\'s.'
		);
		$this->assertSame(
			array(
				'walleye'      => 1,
				'yellow-perch' => 3,
				'sauger'       => 5,
			),
			Catch_Filters::creels_picks( $catches ),
			'creel\'s own pick ignores the angler\'s.'
		);
		$this->assertSame(
			array(
				'yellow-perch' => 4,
				'walleye'      => 2,
			),
			Catch_Filters::hand_picks( $catches ),
			'In the Biggest sort\'s order: a fish never measured comes last.'
		);
		$this->assertSame( array( 1, 3, 4, 5, 2 ), $this->ids( Catch_Filters::biggest_first( $catches ) ) );
	}

	public function test_of_two_hand_picks_of_a_species_the_first_in_the_biggest_sort_stands(): void {
		$catches = array(
			$this->caught( 1, weight_kg: 2.0, picked: true ),
			$this->caught( 2, weight_kg: 3.0, picked: true ),
			$this->caught( 3, weight_kg: 5.0 ),
		);

		$this->assertSame( array( 'walleye' => 2 ), Catch_Filters::personal_bests( $catches ) );
	}

	public function test_an_old_heaviest_or_longest_address_falls_back_to_newest_first(): void {
		$catches = array(
			$this->caught( 1, length_cm: 30.0 ),
			$this->caught( 2, weight_kg: 4.0, length_cm: 70.0 ),
		);

		foreach ( array( 'heaviest', 'longest' ) as $old ) {
			$filters = Catch_Filters::from_query( 'species=walleye&sort=' . $old );

			$this->assertSame( 'newest', $filters->sort );
			$this->assertSame( array( 1, 2 ), $this->ids( $filters->apply( $catches ) ) );
			$this->assertSame( '/catches/?species=walleye', $filters->address( '/catches/' ) );
		}
		$this->assertSame( array( 'newest', 'oldest', 'biggest' ), Catch_Filters::SORTS );
	}

	public function test_a_slug_written_out_by_a_form_is_read_as_the_slug(): void {
		// WordPress writes a slug's accented letters as %c3%a9, which a form sends as %25c3%25a9.
		$this->assertSame( array( 'ruffe-caf%c3%a9' ), Catch_Filters::from_query( 'species=ruffe-caf%25c3%25a9' )->species );
	}

	/**
	 * A catch as the public sees it in a list.
	 *
	 * @param int        $id                  Its ID.
	 * @param string     $species             Its species' slug.
	 * @param string     $location            The slug of the location it shows, or '' for none.
	 * @param int        $year                The year it was caught.
	 * @param float|null $length_cm           Its length, or null if it wasn't measured.
	 * @param float|null $weight_kg           Its weight, or null if it wasn't weighed.
	 * @param float|null $estimated_weight_kg Its weight estimated from its length, or null for none.
	 * @param Cell|null  $cell                The cell it shows, or null for none.
	 * @param string     $sun_stage           Its sun stage, or '' for none.
	 * @param string     $moon_phase          Its moon phase, or '' for none.
	 * @param bool       $picked              Whether the angler picked it as its species' personal best.
	 * @param int        $month               The month it was caught, 1 to 12, or 0 for none.
	 * @return array{id: int, species: string, location: string, year: int, month: int, sun_stage: string, moon_phase: string, length_cm: ?float, weight_kg: ?float, estimated_weight_kg: ?float, cell: ?Cell, picked: bool}
	 */
	private function caught( int $id, string $species = 'walleye', string $location = '', int $year = 2026, ?float $length_cm = null, ?float $weight_kg = null, ?float $estimated_weight_kg = null, ?Cell $cell = null, string $sun_stage = 'day', string $moon_phase = 'full-moon', bool $picked = false, int $month = 6 ): array {
		return compact( 'id', 'species', 'location', 'year', 'month', 'sun_stage', 'moon_phase', 'length_cm', 'weight_kg', 'estimated_weight_kg', 'cell', 'picked' );
	}

	/**
	 * The IDs of catches, in order.
	 *
	 * @param array<int, array{id: int}> $catches The catches.
	 * @return int[]
	 */
	private function ids( array $catches ): array {
		return array_column( $catches, 'id' );
	}
}
