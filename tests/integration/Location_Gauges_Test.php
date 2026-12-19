<?php
/**
 * Tests for the route that finds the USGS gauges near a location's catches.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Locations;
use Creel\Position;

/**
 * A location's screen picks its gauge from those the editors-only route
 * creel/v1/locations/<id>/gauges finds: the USGS gauges near the location's catches that read
 * flow or level while they were caught, nearest first. The USGS is sent only a box around the
 * catches, never a position, and only while Settings › creel's "Look up river gauges" is ticked.
 *
 * The USGS is faked (Fake_Usgs), with made-up gauges out at sea off Oregon, and so are the catches'
 * positions.
 */
final class Location_Gauges_Test extends Journal_Test_Case {

	/**
	 * Off Oregon, near the made-up river gauge.
	 */
	private const AT_SEA = array( 45.0012345, -125.0012345 );

	/**
	 * Further out.
	 */
	private const FURTHER_OUT = array( 44.4951234, -125.5048765 );

	public function test_the_route_lists_the_gauges_near_a_locations_catches_nearest_first_sending_only_a_box_around_them(): void {
		$usgs = $this->look_up_gauges();
		$this->sign_in_as( 'editor' );
		$location_id = Locations::create( 'Upper river' );
		$this->publish_catch( $this->caught_at( self::AT_SEA, $location_id ) );
		Catches::create( $this->caught_at( self::FURTHER_OUT, $location_id ) );

		$answer = $this->rest( 'GET', "/creel/v1/locations/{$location_id}/gauges" );

		$this->assertSame( 200, $answer->get_status() );
		$this->assertSame(
			array(
				'searched' => true,
				'gauges'   => array(
					array(
						'id'   => 'USGS-99990001',
						'name' => 'EXAMPLE RIVER NEAR MILLBROOK',
					),
					array(
						'id'   => 'USGS-99990002',
						'name' => 'EXAMPLE CREEK AT STONY FORD',
					),
				),
			),
			$answer->get_data(),
			'Not the gauge that stopped reading in 1968.'
		);
		$this->assertSame( array( 'time-series-metadata', 'monitoring-locations' ), array_column( $usgs->calls, 'collection' ) );
		$this->assertSame( '-125.8,44.2,-124.8,45.3', $usgs->calls[0]['query']['bbox'], 'A box around both catches, a draft\'s too, out to a tenth of a degree.' );
		foreach ( array( '45.00', '125.00', '44.49', '44.50', '125.50' ) as $digits ) {
			$this->assertStringNotContainsString( $digits, (string) wp_json_encode( $usgs->calls ), 'No catch\'s position goes to the USGS.' );
		}
	}

	public function test_a_location_whose_catches_have_no_position_has_nowhere_to_look(): void {
		$usgs = $this->look_up_gauges();
		$this->sign_in_as( 'editor' );
		$location_id = Locations::create( 'Upper river' );
		$this->publish_catch( array_diff_key( $this->caught_at( self::AT_SEA, $location_id ), array( 'position' => true ) ) );
		$trashed = $this->publish_catch( $this->caught_at( self::AT_SEA, $location_id ) );
		wp_trash_post( $trashed );

		$answer = $this->rest( 'GET', "/creel/v1/locations/{$location_id}/gauges" );

		$this->assertSame(
			array(
				'searched' => false,
				'gauges'   => array(),
			),
			$answer->get_data(),
			'A trashed catch counts for nothing.'
		);
		$this->assertSame( array(), $usgs->calls );
	}

	public function test_only_the_journals_editors_may_ask_and_only_while_the_setting_is_ticked(): void {
		$usgs        = $this->fake_usgs();
		$location_id = Locations::create( 'Upper river' );
		Catches::create( $this->caught_at( self::AT_SEA, $location_id ) );

		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->rest( 'GET', "/creel/v1/locations/{$location_id}/gauges" )->get_status() );
		$this->sign_in_as( 'author' );
		$this->assertSame( 403, $this->rest( 'GET', "/creel/v1/locations/{$location_id}/gauges" )->get_status() );

		$this->sign_in_as( 'editor' );
		$answer = $this->rest( 'GET', "/creel/v1/locations/{$location_id}/gauges" );
		$this->assertSame( 409, $answer->get_status(), 'Off, as it is until ticked.' );
		$this->assertSame( 'Tick "Look up river gauges" in Settings › creel to pick a gauge.', $answer->get_data()['message'] );
		$this->assertSame( 404, $this->rest( 'GET', '/creel/v1/locations/' . ( $location_id + 100 ) . '/gauges' )->get_status() );

		$this->assertSame( array(), $usgs->calls );
	}

	public function test_it_says_why_when_the_usgs_doesnt_answer_with_gauges(): void {
		$usgs = $this->look_up_gauges( 'a-key-the-usgs-refuses' );
		$this->sign_in_as( 'editor' );
		$location_id = Locations::create( 'Upper river' );
		Catches::create( $this->caught_at( self::AT_SEA, $location_id ) );

		$usgs->refuses_the_key();
		$answer = $this->rest( 'GET', "/creel/v1/locations/{$location_id}/gauges" );
		$this->assertSame( 502, $answer->get_status() );
		$this->assertStringContainsString( 'USGS refused the api.data.gov key in Settings › creel.', $answer->get_data()['message'] );

		$usgs->is_down();
		$answer = $this->rest( 'GET', "/creel/v1/locations/{$location_id}/gauges" );
		$this->assertSame( 502, $answer->get_status() );
		$this->assertSame( 'USGS didn\'t answer with the gauges. Try again later.', $answer->get_data()['message'] );
	}

	/**
	 * A catch's fields, caught on June 21, 2026 off Oregon, at a location.
	 *
	 * @param array{float, float} $position    Where.
	 * @param int                 $location_id Its location.
	 * @return array<string, mixed>
	 */
	private function caught_at( array $position, int $location_id ): array {
		return array(
			'species'    => 'Rainbow Trout',
			'local_date' => '2026-06-21',
			'local_time' => '05:10',
			'utc_offset' => '-07:00',
			'position'   => new Position( ...$position ),
			'location'   => $location_id,
		);
	}
}
