<?php
/**
 * Tests for catch titles.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;

/**
 * A catch's title is made from its species and size, so the angler never has to invent one. A
 * title the angler types instead sticks.
 */
final class Catch_Title_Test extends Journal_Test_Case {

	public function set_up(): void {
		parent::set_up();
		update_option( 'creel_settings', array( 'units' => 'imperial' ) );
	}

	public function test_a_catch_is_titled_from_its_species_and_size(): void {
		$measured = Catches::create(
			array(
				'species'   => 'Smallmouth Bass',
				'length_cm' => 43.815,
				'weight_kg' => 1.4969,
			)
		);
		$weighed  = Catches::create(
			array(
				'species'   => 'Channel Catfish',
				'weight_kg' => 1.4969,
			)
		);
		$neither  = Catches::create( array( 'species' => 'Bluegill' ) );

		$this->assertSame( 'Smallmouth Bass · 17.25 in', get_the_title( $measured ) );
		$this->assertSame( 'Channel Catfish · 3 lb 5 oz', get_the_title( $weighed ) );
		$this->assertSame( 'Bluegill', get_the_title( $neither ) );
	}

	public function test_the_made_title_follows_corrections_to_species_and_size(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create(
			array(
				'species'   => 'Smallmouth Bass',
				'length_cm' => 43.815,
			)
		);

		$this->submit_catch_form(
			$catch_id,
			array(
				'tax_input[creel_species]' => 'Largemouth Bass',
				'creel_length'             => '18',
			),
			'save'
		);

		$this->assertSame( 'Largemouth Bass · 18 in', get_the_title( $catch_id ) );
	}

	public function test_a_title_typed_on_the_edit_screen_sticks(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create(
			array(
				'species'   => 'Smallmouth Bass',
				'length_cm' => 43.815,
			)
		);

		$this->submit_catch_form( $catch_id, array( 'post_title' => 'First smallie of the year' ), 'save' );
		$this->submit_catch_form( $catch_id, array( 'creel_length' => '18' ), 'save' );

		$this->assertSame( 'First smallie of the year', get_the_title( $catch_id ) );
	}

	public function test_emptying_the_title_on_the_edit_screen_brings_back_the_made_one(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create(
			array(
				'species'   => 'Smallmouth Bass',
				'length_cm' => 43.815,
				'title'     => 'First smallie of the year',
			)
		);

		$this->submit_catch_form( $catch_id, array( 'post_title' => '' ), 'save' );

		$this->assertSame( 'Smallmouth Bass · 17.25 in', get_the_title( $catch_id ) );
	}

	public function test_a_title_typed_in_quick_edit_sticks_and_one_left_as_shown_still_follows(): void {
		$this->sign_in_as( 'editor' );
		$typed_over = Catches::create(
			array(
				'species'   => 'Smallmouth Bass',
				'length_cm' => 43.815,
			)
		);
		$left_alone = Catches::create(
			array(
				'species'   => 'Smallmouth Bass',
				'length_cm' => 43.815,
			)
		);

		$this->quick_edit_catch( $typed_over, array( 'post_title' => 'First smallie of the year' ) );
		$this->quick_edit_catch( $left_alone, array() );
		Catches::update( $typed_over, array( 'length_cm' => 45.72 ) );
		Catches::update( $left_alone, array( 'length_cm' => 45.72 ) );

		$this->assertSame( 'First smallie of the year', get_the_title( $typed_over ) );
		$this->assertSame( 'Smallmouth Bass · 18 in', get_the_title( $left_alone ) );
	}

	public function test_through_rest_a_title_given_sticks_and_an_empty_one_brings_back_the_made_one(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = $this->rest(
			'POST',
			'/wp/v2/catches',
			array(
				'title'     => 'Opening day',
				'length_cm' => 43.815,
			)
		)->get_data()['id'];

		$this->rest( 'POST', "/wp/v2/catches/{$catch_id}", array( 'length_cm' => 45.72 ) );
		$kept = get_the_title( $catch_id );
		$this->rest( 'POST', "/wp/v2/catches/{$catch_id}", array( 'title' => '' ) );

		$this->assertSame( 'Opening day', $kept );
		$this->assertSame( '18 in', get_the_title( $catch_id ) );
	}

	public function test_switching_units_retitles_made_titles_and_keeps_given_ones(): void {
		$made  = $this->publish_catch(
			array(
				'species'    => 'Smallmouth Bass',
				'local_date' => '2026-06-14',
				'length_cm'  => 43.815,
			)
		);
		$given = $this->publish_catch(
			array(
				'species'    => 'Smallmouth Bass',
				'local_date' => '2026-06-14',
				'length_cm'  => 43.815,
				'title'      => 'First smallie of the year',
			)
		);

		update_option( 'creel_settings', array( 'units' => 'metric' ) );

		$this->assertSame( 'Smallmouth Bass · 43.82 cm', get_the_title( $made ) );
		$this->assertSame( 'First smallie of the year', get_the_title( $given ) );
	}

	public function test_the_first_saved_switch_of_units_retitles_made_titles_too(): void {
		$catch_id = Catches::create(
			array(
				'species'   => 'Smallmouth Bass',
				'length_cm' => 43.815,
			)
		);
		// A journal whose settings were never saved goes by the site language's units: US English here.
		delete_option( 'creel_settings' );

		update_option( 'creel_settings', array( 'units' => 'metric' ) );

		$this->assertSame( 'Smallmouth Bass · 43.82 cm', get_the_title( $catch_id ) );
	}
}
