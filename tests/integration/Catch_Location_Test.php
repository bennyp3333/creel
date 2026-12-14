<?php
/**
 * Tests for a catch's location.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Locations;

/**
 * A catch has one location or none: a named place picked from the angler's locations or typed
 * as a new name, which makes a new location.
 */
final class Catch_Location_Test extends Journal_Test_Case {

	public function test_a_typed_name_makes_a_new_location_and_the_same_name_finds_it_again(): void {
		$first  = Catches::create( array( 'location' => 'McKinley Marina' ) );
		$second = Catches::create( array( 'location' => 'mckinley marina' ) );

		$location = Catches::get( $first )->location;
		$this->assertSame( 'McKinley Marina', $location->name );
		$this->assertSame( $location->term_id, Catches::get( $second )->location->term_id, 'The same name, whatever its case, should be the same location.' );
	}

	public function test_a_catch_has_one_location_or_none(): void {
		$marina   = Catches::get( Catches::create( array( 'location' => 'McKinley Marina' ) ) )->location;
		$catch_id = Catches::create( array( 'location' => 'Milwaukee River' ) );

		$this->assertTrue( Catches::update( $catch_id, array( 'location' => $marina->term_id ) ) );
		$this->assertSame( array( 'McKinley Marina' ), wp_get_object_terms( $catch_id, 'creel_location', array( 'fields' => 'names' ) ) );

		$this->assertTrue( Catches::update( $catch_id, array( 'location' => null ) ) );
		$this->assertNull( Catches::get( $catch_id )->location );
	}

	public function test_on_the_edit_screen_the_angler_picks_a_location_or_types_a_new_one(): void {
		$marina   = Catches::get( Catches::create( array( 'location' => 'McKinley Marina' ) ) )->location;
		$catch_id = Catches::create( array( 'species' => 'Walleye' ) );
		$this->sign_in_as( 'editor' );

		$this->submit_catch_form( $catch_id, array( 'creel_location' => 'McKinley Marina' ), 'save' );
		$this->assertSame( $marina->term_id, Catches::get( $catch_id )->location->term_id );

		$this->submit_catch_form( $catch_id, array( 'creel_location' => 'Bob & Sons\' Pond' ), 'save' );
		$this->assertSame( 'Bob & Sons\' Pond', html_entity_decode( Catches::get( $catch_id )->location->name, ENT_QUOTES ) );

		$this->submit_catch_form( $catch_id, array(), 'save' );
		$this->assertSame( 'Bob & Sons\' Pond', html_entity_decode( Catches::get( $catch_id )->location->name, ENT_QUOTES ), 'Saving untouched should keep the location.' );

		$this->submit_catch_form( $catch_id, array( 'creel_location' => '' ), 'save' );
		$this->assertNull( Catches::get( $catch_id )->location );
	}

	public function test_the_edit_screen_offers_every_location(): void {
		Catches::create( array( 'location' => 'McKinley Marina' ) );
		Catches::create( array( 'location' => 'Milwaukee River' ) );
		$catch_id = Catches::create( array( 'species' => 'Walleye' ) );
		$this->sign_in_as( 'editor' );

		$boxes = $this->catch_edit_screen_boxes( $catch_id );

		$this->assertMatchesRegularExpression( '#<option value="McKinley Marina"[ >].*<option value="Milwaukee River"[ >]#s', $boxes );
	}

	public function test_over_rest_a_catch_takes_the_last_location_given(): void {
		$marina   = Locations::create( 'McKinley Marina' );
		$river    = Locations::create( 'Milwaukee River' );
		$catch_id = Catches::create( array( 'species' => 'Walleye' ) );
		$this->sign_in_as( 'editor' );

		$answer = $this->rest( 'POST', "/wp/v2/catches/{$catch_id}", array( 'locations' => array( $marina, $river ) ) );

		$this->assertSame( 200, $answer->get_status() );
		$this->assertSame( $river, Catches::get( $catch_id )->location->term_id );
		$this->assertSame( array( $river ), $answer->get_data()['locations'] );

		$this->rest( 'POST', "/wp/v2/catches/{$catch_id}", array( 'locations' => array() ) );
		$this->assertNull( Catches::get( $catch_id )->location );
	}

	public function test_a_location_must_be_one_of_the_locations_or_a_name(): void {
		$refused = Catches::create( array( 'location' => 999999 ) );

		$this->assertWPError( $refused );
		$this->assertSame( 400, $refused->get_error_data()['status'] );
	}
}
