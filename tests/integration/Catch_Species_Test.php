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
 * The edit screen's Details box holds the species picker instead of WordPress's plain term box.
 * The picker sends the species picked (or added) by its ID; without JavaScript, the field takes a
 * name, which finds the species using it or adds a new one. Two species never share a name.
 */
final class Catch_Species_Test extends Journal_Test_Case {

	public function test_the_details_box_holds_the_species_picker_instead_of_wordpresss_box(): void {
		$this->sign_in_as( 'editor' );
		$walleye  = Species::create( array( 'name' => 'Walleye' ) );
		$catch_id = Catches::create( array( 'species' => $walleye ) );

		$boxes  = $this->catch_edit_screen_boxes( $catch_id );
		$fields = $this->form_fields( $boxes );

		$this->assertStringNotContainsString( 'tagsdiv-creel_species', $boxes );
		$this->assertStringContainsString( 'id="creel-catch-details"', $boxes );
		$this->assertSame( 'Walleye', $fields['creel_species'] );
		$this->assertSame( (string) $walleye, $fields['creel_species_id'] );
	}

	public function test_the_species_picked_is_saved_by_its_id(): void {
		$this->sign_in_as( 'editor' );
		$smallmouth = Species::create( array( 'name' => 'Smallmouth Bass' ) );
		$catch_id   = Catches::create( array( 'species' => 'Walleye' ) );

		$this->submit_catch_form(
			$catch_id,
			array(
				'creel_species'    => 'Smallmouth Bass',
				'creel_species_id' => (string) $smallmouth,
			),
			'save'
		);

		$this->assertSame( $smallmouth, Catches::get( $catch_id )->species->term_id );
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
	 * Typed without picking, as without JavaScript.
	 *
	 * @dataProvider names_of_smallmouth_bass
	 *
	 * @param string $typed A name of Smallmouth Bass.
	 */
	public function test_a_name_typed_without_picking_finds_the_species_using_it( string $typed ): void {
		$this->sign_in_as( 'editor' );
		$smallmouth = Species::create(
			array(
				'name'            => 'Smallmouth Bass',
				'scientific_name' => 'Micropterus dolomieu',
			)
		);
		Species::update( $smallmouth, array( 'other_names' => array( 'Smallie', 'Bronzeback' ) ) );
		$catch_id = Catches::create( array() );

		$this->submit_catch_form(
			$catch_id,
			array(
				'creel_species'    => $typed,
				'creel_species_id' => '',
			),
			'save'
		);

		$this->assertSame( $smallmouth, Catches::get( $catch_id )->species->term_id );
		$this->assertCount( 1, Species::all(), 'No second species is added.' );
	}

	public function test_a_list_name_typed_without_picking_finds_the_renamed_species_from_that_fish(): void {
		$this->sign_in_as( 'editor' );
		$this->use_species_list( array( 'itis:900030', 'Fictus dolomieu', 30, array( 'en' => array( 'Sample Smallmouth Bass' ) ) ) );
		$smallie = Species::create_from_list( 'itis:900030' );
		Species::update( $smallie, array( 'name' => 'Smallie' ) );
		$catch_id = Catches::create( array() );

		$this->submit_catch_form(
			$catch_id,
			array(
				'creel_species'    => 'Sample Smallmouth Bass',
				'creel_species_id' => '',
			),
			'save'
		);

		$this->assertSame( $smallie, Catches::get( $catch_id )->species->term_id );
		$this->assertCount( 1, Species::all(), 'No second species is added.' );
	}

	public function test_a_new_name_typed_without_picking_adds_a_species(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create( array( 'species' => 'Walleye' ) );

		$this->submit_catch_form(
			$catch_id,
			array(
				'creel_species'    => 'Tiger Muskie',
				'creel_species_id' => '',
			),
			'save'
		);

		$this->assertSame( 'Tiger Muskie', Catches::get( $catch_id )->species->name );
	}

	public function test_saving_the_form_untouched_keeps_the_species_and_emptying_it_removes_it(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create( array( 'species' => 'Walleye' ) );

		$this->submit_catch_form( $catch_id, array(), 'save' );
		$this->assertSame( 'Walleye', Catches::get( $catch_id )->species->name );

		$this->submit_catch_form(
			$catch_id,
			array(
				'creel_species'    => '',
				'creel_species_id' => '',
			),
			'save'
		);
		$this->assertNull( Catches::get( $catch_id )->species );
	}
}
