<?php
/**
 * Tests for the angler's species as the species field reads them.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Species;

/**
 * The species field asks once for the angler's species (creel/v1/species/mine), with their other
 * names, the list fish they came from and when the angler last gave each to a catch, and searches
 * them in the browser. Its recent-species chips are the ones last used.
 */
final class Species_Mine_Test extends Journal_Test_Case {

	public function test_the_angler_gets_every_species_with_its_names_list_fish_and_size_formula(): void {
		$this->sign_in_as( 'editor' );
		$striped = Species::create_from_list( 'itis:167680' );
		$tiger   = Species::create( array( 'name' => 'Tiger Muskie' ) );
		Species::update( $tiger, array( 'other_names' => array( 'Tiger Musky' ) ) );

		$answer = $this->rest( 'GET', '/creel/v1/species/mine' );

		$this->assertSame( 200, $answer->get_status() );
		$this->assertSame(
			array(
				array(
					'id'              => $striped,
					'name'            => 'Striped Bass',
					'scientific_name' => 'Morone saxatilis',
					'other_names'     => array(),
					'list_fish'       => 'itis:167680',
					'last_used'       => null,
					'size_formula'    => array(
						'a'   => -4.924,
						'b'   => 3.007,
						'q'   => 0.0,
						'min' => 150,
						'max' => null,
					),
				),
				array(
					'id'              => $tiger,
					'name'            => 'Tiger Muskie',
					'scientific_name' => '',
					'other_names'     => array( 'Tiger Musky' ),
					'list_fish'       => null,
					'last_used'       => null,
					'size_formula'    => array(
						'a'   => -6.126,
						'b'   => 3.337,
						'q'   => 0.0,
						'min' => 240,
						'max' => null,
					),
				),
			),
			$answer->get_data()
		);
	}

	public function test_giving_a_catch_a_species_notes_when_the_angler_last_used_it(): void {
		$angler  = $this->sign_in_as( 'editor' );
		$walleye = Species::create( array( 'name' => 'Walleye' ) );
		Species::create( array( 'name' => 'Yellow Perch' ) );

		Catches::create( array( 'species' => $walleye ) );

		$used = $this->last_used();
		$this->assertEqualsWithDelta( time(), strtotime( $used['Walleye'] ), 5 );
		$this->assertMatchesRegularExpression( '/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d\+00:00$/', $used['Walleye'] );
		$this->assertNull( $used['Yellow Perch'] );

		// Each angler's own: another editor hasn't used it.
		$this->sign_in_as( 'editor' );
		$this->assertNull( $this->last_used()['Walleye'] );
		wp_set_current_user( $angler );
		$this->assertNotNull( $this->last_used()['Walleye'] );
	}

	public function test_a_species_given_by_name_on_any_screen_counts_as_used(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create( array() );

		// As WordPress's own saves give it, such as WP-CLI's wp post update --tax_input.
		wp_update_post(
			array(
				'ID'        => $catch_id,
				'tax_input' => array( Catches::SPECIES => 'Rock Bass' ),
			)
		);

		$this->assertNotNull( $this->last_used()['Rock Bass'] );
	}

	public function test_a_species_is_never_changed_by_a_later_species_list(): void {
		$this->sign_in_as( 'editor' );
		$this->use_species_list( array( 'itis:900001', 'Fictus primus', 12, array( 'en' => array( 'Sample Bass' ) ) ) );
		$sample = $this->rest( 'POST', '/creel/v1/species', array( 'list_fish' => 'itis:900001' ) )->get_data()['id'];

		// A new release's list renames and reclassifies the fish.
		$this->use_species_list( array( 'itis:900001', 'Fictus secundus', 14, array( 'en' => array( 'Renamed Sample Bass', 'Sample Bass' ) ) ) );

		$this->assertSame(
			array(
				'name'            => 'Sample Bass',
				'scientific_name' => 'Fictus primus',
				'other_names'     => array(),
				'list_fish'       => 'itis:900001',
			),
			array_intersect_key( $this->rest( 'GET', '/creel/v1/species/mine' )->get_data()[0], array_flip( array( 'name', 'scientific_name', 'other_names', 'list_fish' ) ) )
		);
	}

	public function test_only_creels_editors_get_the_species(): void {
		Species::create( array( 'name' => 'Walleye' ) );

		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->rest( 'GET', '/creel/v1/species/mine' )->get_status() );
		$this->assertSame( 401, $this->rest( 'POST', '/creel/v1/species', array( 'name' => 'Bowfin' ) )->get_status() );

		$this->sign_in_as( 'author' );
		$this->assertSame( 403, $this->rest( 'GET', '/creel/v1/species/mine' )->get_status() );
		$this->assertSame( 403, $this->rest( 'POST', '/creel/v1/species', array( 'name' => 'Bowfin' ) )->get_status() );
	}

	/**
	 * When the signed-in angler last used each species, as the route gives it.
	 *
	 * @return array<string, string|null> By species name.
	 */
	private function last_used(): array {
		$mine = $this->rest( 'GET', '/creel/v1/species/mine' )->get_data();

		return array_combine( wp_list_pluck( $mine, 'name' ), wp_list_pluck( $mine, 'last_used' ) );
	}
}
