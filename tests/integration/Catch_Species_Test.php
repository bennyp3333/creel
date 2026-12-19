<?php
/**
 * Tests for a catch's species on its edit screen.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Species;

/**
 * The catch editor sends the species picked (or added) by its ID. The data layer also takes a
 * species by name, which finds the species using it or adds a new one. Two species never share a
 * name.
 */
final class Catch_Species_Test extends Journal_Test_Case {

	public function test_the_species_picked_is_saved_by_its_id(): void {
		$this->sign_in_as( 'editor' );
		$smallmouth = Species::create( array( 'name' => 'Smallmouth Bass' ) );
		$catch_id   = Catches::create( array( 'species' => 'Walleye' ) );

		$this->save_catch( $catch_id, array( 'species' => array( $smallmouth ) ) );

		$this->assertSame( $smallmouth, Catches::get( $catch_id )->species->term_id );
		$this->assertSame( array( $smallmouth ), $this->read_catch( $catch_id )['species'] );
	}

	/**
	 * Names that find Smallmouth Bass: its own, its scientific name and its other names, in any case.
	 *
	 * @return array<string, array{string}>
	 */
	public static function names_of_smallmouth_bass(): array {
		return array(
			'its name'               => array( 'smallmouth bass' ),
			'its scientific name'    => array( 'Micropterus dolomieu' ),
			'one of its other names' => array( 'Bronzeback' ),
		);
	}

	/**
	 * Given by name.
	 *
	 * @dataProvider names_of_smallmouth_bass
	 *
	 * @param string $name A name of Smallmouth Bass.
	 */
	public function test_a_name_finds_the_species_using_it( string $name ): void {
		$smallmouth = Species::create(
			array(
				'name'            => 'Smallmouth Bass',
				'scientific_name' => 'Micropterus dolomieu',
			)
		);
		Species::update( $smallmouth, array( 'other_names' => array( 'Smallie', 'Bronzeback' ) ) );
		$catch_id = Catches::create( array() );

		$this->assertTrue( Catches::update( $catch_id, array( 'species' => $name ) ) );

		$this->assertSame( $smallmouth, Catches::get( $catch_id )->species->term_id );
		$this->assertCount( 1, Species::all(), 'No second species is added.' );
	}

	public function test_a_list_name_finds_the_renamed_species_from_that_fish(): void {
		$this->use_species_list( array( 'itis:900030', 'Fictus dolomieu', 30, array( 'en' => array( 'Sample Smallmouth Bass' ) ) ) );
		$smallie = Species::create_from_list( 'itis:900030' );
		Species::update( $smallie, array( 'name' => 'Smallie' ) );
		$catch_id = Catches::create( array() );

		$this->assertTrue( Catches::update( $catch_id, array( 'species' => 'Sample Smallmouth Bass' ) ) );

		$this->assertSame( $smallie, Catches::get( $catch_id )->species->term_id );
		$this->assertCount( 1, Species::all(), 'No second species is added.' );
	}

	public function test_a_new_name_adds_a_species(): void {
		$catch_id = Catches::create( array( 'species' => 'Walleye' ) );

		$this->assertTrue( Catches::update( $catch_id, array( 'species' => 'Tiger Muskie' ) ) );

		$this->assertSame( 'Tiger Muskie', Catches::get( $catch_id )->species->name );
	}

	public function test_a_save_leaving_the_species_out_keeps_it_and_none_takes_it_off(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create( array( 'species' => 'Walleye' ) );

		$this->save_catch( $catch_id, array( 'notes' => 'Slow morning.' ) );
		$this->assertSame( 'Walleye', Catches::get( $catch_id )->species->name );

		$this->save_catch( $catch_id, array( 'species' => array() ) );
		$this->assertNull( Catches::get( $catch_id )->species );
	}
}
