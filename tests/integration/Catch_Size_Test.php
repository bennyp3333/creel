<?php
/**
 * Tests for a catch's length and weight, and the site's unit system.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;

/**
 * Sizes are typed and shown in the site's unit system (Settings › creel), and always stored in
 * metric, so switching the system changes what's shown, never what's stored.
 */
final class Catch_Size_Test extends Journal_Test_Case {

	public function test_sizes_typed_in_imperial_on_the_edit_screen_are_stored_in_metric(): void {
		update_option( 'creel_settings', array( 'units' => 'imperial' ) );
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create( array( 'species' => 'Smallmouth Bass' ) );

		$this->submit_catch_form(
			$catch_id,
			array(
				'creel_length' => '17.25',
				'creel_weight' => '3.3',
			),
			'save'
		);

		$this->assertEqualsWithDelta( 43.815, Catches::get( $catch_id )->length_cm, 0.0001 );
		$this->assertEqualsWithDelta( 1.4969, Catches::get( $catch_id )->weight_kg, 0.0001 );
	}

	public function test_imperial_catch_facts_show_decimal_inches_and_pounds_and_ounces(): void {
		update_option( 'creel_settings', array( 'units' => 'imperial' ) );
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Smallmouth Bass',
				'local_date' => '2026-06-14',
				'length_cm'  => 43.815,
				'weight_kg'  => 1.4969,
			)
		);

		$facts = $this->section( 'catch-facts', $this->request_page( get_permalink( $catch_id ) )['html'] );

		$this->assertStringContainsString( '17.25 in', $facts );
		$this->assertStringContainsString( '3 lb 5 oz', $facts );
	}

	public function test_a_metric_site_takes_and_shows_centimetres_and_kilograms(): void {
		update_option( 'creel_settings', array( 'units' => 'metric' ) );
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create(
			array(
				'species'    => 'Northern Pike',
				'local_date' => '2026-06-14',
			)
		);

		$this->submit_catch_form(
			$catch_id,
			array(
				'creel_length' => '81.5',
				'creel_weight' => '4.25',
			)
		);

		$this->assertSame( 81.5, Catches::get( $catch_id )->length_cm );
		$this->assertSame( 4.25, Catches::get( $catch_id )->weight_kg );
		$facts = $this->section( 'catch-facts', $this->request_page( get_permalink( $catch_id ) )['html'] );
		$this->assertStringContainsString( '81.5 cm', $facts );
		$this->assertStringContainsString( '4.25 kg', $facts );
	}

	public function test_switching_units_changes_what_is_shown_never_what_is_stored(): void {
		update_option( 'creel_settings', array( 'units' => 'imperial' ) );
		$this->sign_in_as( 'editor' );
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Smallmouth Bass',
				'local_date' => '2026-06-14',
				'length_cm'  => 43.815,
				'weight_kg'  => 1.4969,
			)
		);

		update_option( 'creel_settings', array( 'units' => 'metric' ) );
		$facts = $this->section( 'catch-facts', $this->request_page( get_permalink( $catch_id ) )['html'] );
		$this->submit_catch_form( $catch_id, array(), 'save' );

		$this->assertStringContainsString( '43.82 cm', $facts );
		$this->assertStringContainsString( '1.5 kg', $facts );
		$this->assertSame( 43.815, Catches::get( $catch_id )->length_cm, 'Saving the form untouched should keep the stored length.' );
		$this->assertSame( 1.4969, Catches::get( $catch_id )->weight_kg, 'Saving the form untouched should keep the stored weight.' );
	}
}
