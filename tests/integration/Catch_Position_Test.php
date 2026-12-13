<?php
/**
 * Tests for a catch's position and privacy level.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Position;

/**
 * A catch's position is the exact GPS point where it was made: a latitude and longitude, placed as
 * a pin on its edit screen or left out. Only editors ever read it. The catch keeps the cell its
 * position falls in, which is what an Approximate catch shows instead. A catch's own privacy level
 * can only make it more private.
 *
 * The positions here are made up, out at sea.
 */
final class Catch_Position_Test extends Journal_Test_Case {

	public function test_a_catch_keeps_its_position_and_the_cell_it_falls_in(): void {
		$catch_id = Catches::create(
			array(
				'species'  => 'Walleye',
				'position' => new Position( 12.3456789, -45.6789123 ),
			)
		);

		$position = Catches::position( $catch_id );
		$this->assertEqualsWithDelta( 12.3456789, $position->latitude, 1e-9 );
		$this->assertEqualsWithDelta( -45.6789123, $position->longitude, 1e-9 );

		$cell = Catches::cell( $catch_id );
		$this->assertSame( '1km', $cell->size, 'The cell should be the size Settings › creel gives.' );
		$bounds = $cell->bounds();
		$this->assertTrue( $bounds['south'] < 12.3456789 && 12.3456789 <= $bounds['north'] && $bounds['west'] <= -45.6789123 && -45.6789123 < $bounds['east'], 'The position should fall in its cell.' );
	}

	public function test_a_catch_can_have_no_position(): void {
		$catch_id = Catches::create(
			array(
				'species'  => 'Walleye',
				'position' => new Position( 12.3456789, -45.6789123 ),
			)
		);

		$this->assertTrue( Catches::update( $catch_id, array( 'position' => null ) ) );

		$this->assertNull( Catches::position( $catch_id ) );
		$this->assertNull( Catches::cell( $catch_id ) );
	}

	public function test_a_position_must_be_on_the_globe(): void {
		$off = Catches::create( array( 'position' => new Position( 91.0, 10.0 ) ) );

		$this->assertWPError( $off );
		$this->assertSame( 400, $off->get_error_data()['status'] );
	}

	public function test_editors_set_and_read_the_position_through_rest_in_the_edit_context_only(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = $this->rest(
			'POST',
			'/wp/v2/catches',
			array(
				'latitude'  => 12.3456789,
				'longitude' => -45.6789123,
			)
		)->get_data()['id'];

		$viewed = $this->rest( 'GET', "/wp/v2/catches/{$catch_id}" )->get_data();
		$this->assertArrayNotHasKey( 'latitude', $viewed );
		$this->assertArrayNotHasKey( 'longitude', $viewed );

		$edited = $this->rest( 'GET', "/wp/v2/catches/{$catch_id}", array( 'context' => 'edit' ) )->get_data();
		$this->assertSame( 12.3456789, $edited['latitude'] );
		$this->assertSame( -45.6789123, $edited['longitude'] );

		$this->rest(
			'POST',
			"/wp/v2/catches/{$catch_id}",
			array(
				'latitude'  => null,
				'longitude' => null,
			)
		);
		$this->assertNull( Catches::position( $catch_id ) );
	}

	public function test_rest_refuses_a_latitude_without_a_longitude(): void {
		$this->sign_in_as( 'editor' );

		$response = $this->rest( 'POST', '/wp/v2/catches', array( 'latitude' => 12.3456789 ) );

		$this->assertSame( 400, $response->get_status() );
	}

	public function test_rest_moves_a_position_by_its_latitude_alone(): void {
		$catch_id = Catches::create( array( 'position' => new Position( 12.3456789, -45.6789123 ) ) );
		$this->sign_in_as( 'editor' );

		$this->rest( 'POST', "/wp/v2/catches/{$catch_id}", array( 'latitude' => 12.5 ) );

		$this->assertEquals( new Position( 12.5, -45.6789123 ), Catches::position( $catch_id ) );
	}

	public function test_on_the_edit_screen_the_angler_places_the_position(): void {
		$catch_id = Catches::create( array( 'species' => 'Walleye' ) );
		$this->sign_in_as( 'editor' );

		// The pin fills in the latitude and longitude, which can also be typed.
		$this->submit_catch_form(
			$catch_id,
			array(
				'creel_latitude'  => '12.3456789',
				'creel_longitude' => '-45.6789123',
			),
			'save'
		);

		$this->assertEquals( new Position( 12.3456789, -45.6789123 ), Catches::position( $catch_id ) );
		$this->assertNotNull( Catches::cell( $catch_id ) );
	}

	public function test_on_the_edit_screen_saving_untouched_keeps_the_position(): void {
		$catch_id = Catches::create( array( 'position' => new Position( 12.3456789, -45.6789123 ) ) );
		$this->sign_in_as( 'editor' );

		$this->submit_catch_form( $catch_id, array(), 'save' );

		$this->assertEquals( new Position( 12.3456789, -45.6789123 ), Catches::position( $catch_id ) );
	}

	public function test_on_the_edit_screen_removing_the_pin_leaves_no_position(): void {
		$catch_id = Catches::create( array( 'position' => new Position( 12.3456789, -45.6789123 ) ) );
		$this->sign_in_as( 'editor' );

		$this->submit_catch_form(
			$catch_id,
			array(
				'creel_latitude'  => '',
				'creel_longitude' => '',
			),
			'save'
		);

		$this->assertNull( Catches::position( $catch_id ) );
	}

	public function test_on_the_edit_screen_half_a_position_or_a_mistyped_one_keeps_the_one_saved(): void {
		$catch_id = Catches::create( array( 'position' => new Position( 12.3456789, -45.6789123 ) ) );
		$this->sign_in_as( 'editor' );

		$this->submit_catch_form(
			$catch_id,
			array(
				'creel_latitude'  => '13',
				'creel_longitude' => '',
			),
			'save'
		);
		$this->submit_catch_form(
			$catch_id,
			array(
				'creel_latitude'  => '95',
				'creel_longitude' => '10',
			),
			'save'
		);

		$this->assertEquals( new Position( 12.3456789, -45.6789123 ), Catches::position( $catch_id ) );
	}

	public function test_on_the_edit_screen_the_angler_picks_a_more_private_level(): void {
		$catch_id = Catches::create( array( 'species' => 'Walleye' ) );
		$this->sign_in_as( 'editor' );

		$this->submit_catch_form( $catch_id, array( 'creel_privacy_level' => 'location_name' ), 'save' );

		$this->assertSame( 'location_name', Catches::get( $catch_id )->privacy_level );
	}

	public function test_the_edit_screen_says_what_visitors_see(): void {
		update_option( 'creel_settings', array( 'default_level' => 'approximate' ) );
		$catch_id = Catches::create(
			array(
				'species'       => 'Walleye',
				'local_date'    => '2026-06-14',
				'privacy_level' => 'hidden',
			)
		);
		$this->sign_in_as( 'editor' );

		$boxes = $this->catch_edit_screen_boxes( $catch_id );

		$this->assertStringContainsString( 'The site&#039;s default: Approximate', $boxes );
		$this->assertStringContainsString( 'Visitors see: Hidden', $boxes );
	}

	public function test_an_editor_without_see_exact_positions_neither_reads_nor_changes_a_position(): void {
		$catch_id = Catches::create(
			array(
				'species'  => 'Walleye',
				'position' => new Position( 12.3456789, -45.6789123 ),
			)
		);
		$this->sign_in_as( 'editor' );
		wp_get_current_user()->add_cap( 'creel_see_exact_positions', false );

		$edited = $this->rest( 'GET', "/wp/v2/catches/{$catch_id}", array( 'context' => 'edit' ) )->get_data();
		$this->assertNull( $edited['latitude'] );
		$this->assertNull( $edited['longitude'] );
		$this->assertSame( 403, $this->rest( 'POST', "/wp/v2/catches/{$catch_id}", array( 'latitude' => 1.5 ) )->get_status() );

		$boxes = $this->catch_edit_screen_boxes( $catch_id );
		$this->assertStringNotContainsString( '12.3456789', $boxes );
		$this->assertStringNotContainsString( 'creel_latitude', $boxes );
		$this->submit_catch_form( $catch_id, array(), 'save' );
		$this->assertEquals( new Position( 12.3456789, -45.6789123 ), Catches::position( $catch_id ) );
	}

	public function test_a_catchs_own_privacy_level_can_only_make_it_more_private(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = $this->rest( 'POST', '/wp/v2/catches', array( 'privacy_level' => 'hidden' ) )->get_data()['id'];

		$this->assertSame( 'hidden', $this->rest( 'GET', "/wp/v2/catches/{$catch_id}" )->get_data()['privacy_level'] );
		$this->assertSame( 'hidden', Catches::get( $catch_id )->privacy_level );

		// Exact is never more private than anything, so a catch can't take it as its own.
		$this->assertSame( 400, $this->rest( 'POST', "/wp/v2/catches/{$catch_id}", array( 'privacy_level' => 'exact' ) )->get_status() );
		$this->assertSame( 'hidden', Catches::get( $catch_id )->privacy_level );

		// Empty goes back to its location's level or the site's default.
		$this->rest( 'POST', "/wp/v2/catches/{$catch_id}", array( 'privacy_level' => '' ) );
		$this->assertSame( '', Catches::get( $catch_id )->privacy_level );
	}
}
