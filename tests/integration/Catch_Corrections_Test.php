<?php
/**
 * Tests for a catch's conditions as the catch editor reads them, and the angler's corrections.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Conditions_Queue;
use Creel\Position;

/**
 * The catches route's conditions field gives the catch editor's Conditions box what it shows:
 * creel's values, the angler's corrections, where the values came from and why one is missing. It
 * writes corrections only. A correction is typed over the value creel found, or in place of one it
 * couldn't find, and stands until the angler puts creel's value back: a later lookup never
 * replaces it. Visitors see a corrected value like any other.
 *
 * The catches are made up, out at sea off Oregon on June 21, 2026 at 5:10 am by its summer clock
 * (UTC-7), with Open-Meteo's recorded weather for there that day (see Fake_Open_Meteo): partly
 * cloudy, 14.2 °C, wind 19.7 km/h from 345° and 1018.8 hPa, steady. Its made-up gauges (see
 * Fake_Usgs) read, nearest then, 29.704372 m³/s, 0.758952 m and 19.9 °C on the river; the creek
 * measures no water temperature.
 */
final class Catch_Corrections_Test extends Journal_Test_Case {

	/**
	 * Off Oregon.
	 */
	private const AT_SEA = array( 45.0012345, -125.0012345 );

	/**
	 * Fake_Usgs's made-up gauge that measures flow, level and water temperature.
	 */
	private const RIVER = 'USGS-99990001';

	/**
	 * Its made-up gauge that measures flow and level only.
	 */
	private const CREEK = 'USGS-99990002';

	public function test_the_route_reads_creels_values_and_where_they_came_from(): void {
		$this->sign_in_as( 'administrator' );
		$this->look_up_weather();
		$this->look_up_gauges();
		$location = $this->location_with_gauge( 'Upper river', self::RIVER );
		$catch_id = Catches::create( $this->caught_off_oregon( '05:10' ) + array( 'location' => $location ) );
		$before   = time();
		$this->run_background_jobs();
		$after = time();

		$conditions = $this->read_catch( $catch_id )['conditions'];

		$this->assertEqualsWithDelta(
			array(
				'sun_stage'         => 'dawn',
				'moon_phase'        => 'first-quarter',
				'sky'               => 'partly-cloudy',
				'air_temperature'   => 14.2,
				'wind_speed'        => 19.7,
				'wind_direction'    => 345.0,
				'pressure'          => 1018.8,
				'pressure_trend'    => 'steady',
				'flow'              => 29.704372,
				'level'             => 0.758952,
				'water_temperature' => 19.9,
			),
			$conditions['values'],
			0.000001
		);
		$this->assertSame( array(), $conditions['corrections'] );
		$this->assertSame( array(), $conditions['missing'] );
		$this->assertFalse( $conditions['water_hidden'] );

		$weather = $conditions['sources']['weather'];
		$this->assertLookedUpBetween( $before, $after, $weather['looked_up'] );
		$this->assertNull( $weather['last_tried'] );

		$water = $conditions['sources']['water'];
		$this->assertLookedUpBetween( $before, $after, $water['looked_up'] );
		$this->assertSame(
			array(
				'id'   => self::RIVER,
				'name' => 'EXAMPLE RIVER NEAR MILLBROOK',
			),
			$water['gauge']
		);
		$this->assertSame( 'Upper river', $water['location']['name'] );
		$this->assertSame( get_edit_term_link( $location, 'creel_location' ), $water['location']['link'], 'Its location\'s screen, where its gauge is picked.' );
	}

	public function test_a_correction_is_written_through_the_route_and_visitors_see_it_like_any_other_value(): void {
		$this->sign_in_as( 'administrator' );
		$this->set_privacy( array( 'units' => 'imperial' ) );
		$this->look_up_weather();
		$catch_id = $this->publish_catch( $this->caught_off_oregon( '05:10' ) );
		$this->run_background_jobs();

		$answer = $this->save_catch(
			$catch_id,
			array(
				'conditions' => array(
					'corrections' => array(
						'sky'             => 'fog',
						'air_temperature' => 10.0,
					),
				),
			)
		);

		$this->assertSame(
			array(
				'sky'             => 'fog',
				'air_temperature' => 10.0,
			),
			$answer['conditions']['corrections']
		);
		$this->assertSame( 'partly-cloudy', $answer['conditions']['values']['sky'], 'creel keeps its own value beneath the correction.' );

		$page = $this->page_as_visitor( $catch_id );
		$tile = $this->weather_tile( $this->conditions_panel( $page ) );
		$this->assertSame( array( 'fog', '50°F', 'Fog' ), array( $tile['icon'], $tile['temperature'], $tile['sky'] ) );
		$this->assertStringNotContainsStringIgnoringCase( 'typed', $page, 'Nothing marks a correction on the public page.' );
	}

	public function test_a_correction_is_never_replaced_by_a_later_lookup(): void {
		$this->sign_in_as( 'administrator' );
		$this->look_up_weather();
		$catch_id = $this->publish_catch( $this->caught_off_oregon( '05:10' ) );
		$this->run_background_jobs();
		$this->save_catch( $catch_id, array( 'conditions' => array( 'corrections' => array( 'sky' => 'fog' ) ) ) );

		// 4:30 pm there is 11:30 pm UTC: sunny, 15.0 °C.
		$this->save_catch( $catch_id, array( 'local_time' => '16:30' ) );
		$this->run_background_jobs();

		$conditions = $this->read_catch( $catch_id )['conditions'];
		$this->assertSame( array( 'sky' => 'fog' ), $conditions['corrections'] );
		$this->assertSame( 'sunny', $conditions['values']['sky'], 'creel\'s own value is looked up again beneath it.' );
		$this->assertSame( 15.0, $conditions['values']['air_temperature'] );
		$this->assertSame( 'Fog', $this->weather_tile( $this->conditions_panel( $this->page_as_visitor( $catch_id ) ) )['sky'] );
	}

	public function test_putting_creels_value_back_removes_the_correction(): void {
		$this->sign_in_as( 'administrator' );
		$this->set_privacy( array( 'units' => 'metric' ) );
		$this->look_up_weather();
		$catch_id = $this->publish_catch( $this->caught_off_oregon( '05:10' ) );
		$this->run_background_jobs();
		$this->save_catch(
			$catch_id,
			array(
				'conditions' => array(
					'corrections' => array(
						'sky'            => 'fog',
						'wind_speed'     => 5.0,
						'wind_direction' => 90.0,
					),
				),
			)
		);

		$answer = $this->save_catch(
			$catch_id,
			array(
				'conditions' => array(
					'corrections' => array(
						'wind_speed'     => null,
						'wind_direction' => null,
					),
				),
			)
		);

		$this->assertSame( array( 'sky' => 'fog' ), $answer['conditions']['corrections'], 'Only the corrections sent change.' );
		$tile = $this->weather_tile( $this->conditions_panel( $this->page_as_visitor( $catch_id ) ) );
		$this->assertSame( 'Wind 20 km/h N', $tile['line'][0], 'creel\'s wind shows again.' );
	}

	public function test_a_value_typed_where_creel_found_none_shows_until_it_is_removed(): void {
		$this->sign_in_as( 'administrator' );
		$this->set_privacy( array( 'units' => 'metric' ) );
		$this->look_up_gauges();
		$location = $this->location_with_gauge( 'Little creek', self::CREEK );
		$catch_id = $this->publish_catch( $this->caught_off_oregon( '05:10' ) + array( 'location' => $location ) );
		$this->run_background_jobs();
		$this->assertSame( 'not_measured', $this->read_catch( $catch_id )['conditions']['missing']['water_temperature'] );

		$this->save_catch( $catch_id, array( 'conditions' => array( 'corrections' => array( 'water_temperature' => 12.5 ) ) ) );

		$this->assertContains( array( 'water-temperature', 'Water temperature', '13°C' ), $this->panel_lines( $this->conditions_panel( $this->page_as_visitor( $catch_id ) ) )[1] );
		$conditions = $this->read_catch( $catch_id )['conditions'];
		$this->assertSame( array( 'water_temperature' => 12.5 ), $conditions['corrections'] );
		$this->assertSame( 'not_measured', $conditions['missing']['water_temperature'], 'creel still has none of its own.' );

		$this->save_catch( $catch_id, array( 'conditions' => array( 'corrections' => array( 'water_temperature' => null ) ) ) );

		$this->assertCount( 2, $this->panel_lines( $this->conditions_panel( $this->page_as_visitor( $catch_id ) ) )[1], 'Only the flow and level show.' );
	}

	public function test_the_route_writes_corrections_only_and_refuses_what_isnt_one(): void {
		$this->sign_in_as( 'administrator' );
		$catch_id = $this->publish_catch( $this->caught_off_oregon( '05:10' ) );

		foreach ( array(
			'creel\'s values'           => array( 'values' => array( 'sky' => 'fog' ) ),
			'a sun stage'               => array( 'corrections' => array( 'sun_stage' => 'night' ) ),
			'a moon phase'              => array( 'corrections' => array( 'moon_phase' => 'full-moon' ) ),
			'a condition there is none' => array( 'corrections' => array( 'humidity' => 40 ) ),
			'a sky there is none'       => array( 'corrections' => array( 'sky' => 'clear' ) ),
			'a trend there is none'     => array( 'corrections' => array( 'pressure_trend' => 'up' ) ),
			'text for a number'         => array( 'corrections' => array( 'air_temperature' => 'warm' ) ),
			'a wind from nowhere'       => array( 'corrections' => array( 'wind_direction' => 400 ) ),
			'a negative flow'           => array( 'corrections' => array( 'flow' => -3 ) ),
			'a pressure in inHg'        => array( 'corrections' => array( 'pressure' => 30.05 ) ),
		) as $what => $conditions ) {
			$response = $this->rest( 'POST', "/wp/v2/catches/{$catch_id}", array( 'conditions' => $conditions ) );
			$this->assertSame( 400, $response->get_status(), "The route should refuse {$what}." );
		}

		$this->assertSame( array(), $this->read_catch( $catch_id )['conditions']['corrections'] );
	}

	public function test_without_a_time_or_position_the_weather_and_sun_stage_are_missing_for_that(): void {
		$this->sign_in_as( 'administrator' );
		$this->look_up_weather();
		$catch_id = Catches::create( array_diff_key( $this->caught_off_oregon( '05:10' ), array( 'position' => true ) ) );
		$this->run_background_jobs();

		$this->assertSame(
			array(
				'sun_stage'         => 'no_time_or_position',
				'sky'               => 'no_time_or_position',
				'air_temperature'   => 'no_time_or_position',
				'wind_speed'        => 'no_time_or_position',
				'wind_direction'    => 'no_time_or_position',
				'pressure'          => 'no_time_or_position',
				'pressure_trend'    => 'no_time_or_position',
				'flow'              => 'no_location',
				'level'             => 'no_location',
				'water_temperature' => 'no_location',
			),
			$this->read_catch( $catch_id )['conditions']['missing']
		);
	}

	public function test_at_a_location_with_no_gauge_the_water_is_missing_for_that_with_a_link_to_its_screen(): void {
		$this->sign_in_as( 'administrator' );
		$this->look_up_gauges();
		$location = Catches::create( $this->caught_off_oregon( '05:10' ) + array( 'location' => 'Mill pond' ) );
		$this->run_background_jobs();

		$conditions = $this->read_catch( $location )['conditions'];

		$this->assertSame( 'no_gauge', $conditions['missing']['flow'] );
		$this->assertSame( 'Mill pond', $conditions['sources']['water']['location']['name'] );
		$this->assertStringContainsString( 'tag_ID=', $conditions['sources']['water']['location']['link'] );
		$this->assertNull( $conditions['sources']['water']['gauge'] );
	}

	public function test_with_a_service_off_its_values_are_missing_for_that(): void {
		$this->sign_in_as( 'administrator' );
		$location = $this->location_with_gauge( 'Upper river', self::RIVER );
		$catch_id = Catches::create( $this->caught_off_oregon( '05:10' ) + array( 'location' => $location ) );

		$missing = $this->read_catch( $catch_id )['conditions']['missing'];

		$this->assertSame( 'off', $missing['sky'] );
		$this->assertSame( 'off', $missing['flow'] );
		$this->assertArrayNotHasKey( 'sun_stage', $missing, 'The sun and moon are worked out on the server.' );
	}

	public function test_a_value_waiting_to_be_looked_up_is_missing_for_that(): void {
		$this->sign_in_as( 'administrator' );
		$this->look_up_weather();
		$catch_id = Catches::create( $this->caught_off_oregon( '05:10' ) );

		$this->assertSame( 'waiting', $this->read_catch( $catch_id )['conditions']['missing']['sky'] );
	}

	public function test_a_service_that_didnt_answer_is_tried_again_until_creel_stops_trying(): void {
		$this->sign_in_as( 'administrator' );
		$open_meteo = $this->look_up_weather();
		$open_meteo->is_down();
		$catch_id = Catches::create( $this->caught_off_oregon( '05:10' ) );
		$this->run_background_jobs();

		$conditions = $this->read_catch( $catch_id )['conditions'];
		$this->assertSame( 'no_answer', $conditions['missing']['sky'], 'creel will try again.' );
		$this->assertNull( $conditions['sources']['weather']['looked_up'] );
		$this->assertNotNull( $conditions['sources']['weather']['last_tried'] );

		$now = time();
		for ( $day = 1; $day <= 20; $day++ ) {
			Conditions_Queue::look_up_due( $now + $day * DAY_IN_SECONDS );
		}

		$this->assertCount( 14, $open_meteo->calls );
		$this->assertSame( 'gave_up', $this->read_catch( $catch_id )['conditions']['missing']['sky'], 'creel stopped trying.' );
	}

	public function test_a_hidden_catch_says_so_and_keeps_a_typed_water_off_its_page(): void {
		$this->sign_in_as( 'administrator' );
		$this->look_up_gauges();
		$location = $this->location_with_gauge( 'Upper river', self::RIVER );
		$catch_id = $this->publish_catch(
			$this->caught_off_oregon( '05:10' ) + array(
				'location'      => $location,
				'privacy_level' => 'hidden',
			)
		);
		$this->run_background_jobs();

		$answer = $this->save_catch( $catch_id, array( 'conditions' => array( 'corrections' => array( 'water_temperature' => 7.5 ) ) ) );

		$this->assertTrue( $answer['conditions']['water_hidden'] );
		$this->assertCount( 1, $this->panel_lines( $this->conditions_panel( $this->page_as_visitor( $catch_id ) ) ), 'Only the sun stage and moon show.' );
	}

	public function test_visitors_get_no_conditions_from_the_route(): void {
		$catch_id = $this->publish_catch( $this->caught_off_oregon( '05:10' ) );

		$response = $this->rest( 'GET', '/wp/v2/catches/' . $catch_id );

		$this->assertArrayNotHasKey( 'conditions', (array) $response->get_data() );
	}

	/**
	 * Asserts a lookup's moment, as the route gives it, falls in a span.
	 *
	 * @param int         $from      The span's start, as a Unix time.
	 * @param int         $to        Its end.
	 * @param string|null $looked_up The moment, in ISO 8601 with the site's offset.
	 */
	private function assertLookedUpBetween( int $from, int $to, ?string $looked_up ): void {
		$this->assertNotNull( $looked_up );
		$this->assertMatchesRegularExpression( '/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d[+-]\d\d:\d\d$/', $looked_up );
		$at = strtotime( $looked_up );
		$this->assertGreaterThanOrEqual( $from, $at );
		$this->assertLessThanOrEqual( $to, $at );
	}

	/**
	 * A catch's fields, caught off Oregon on June 21, 2026.
	 *
	 * @param string $time When, such as 05:10.
	 * @return array<string, mixed>
	 */
	private function caught_off_oregon( string $time ): array {
		return array(
			'species'    => 'Walleye',
			'local_date' => '2026-06-21',
			'local_time' => $time,
			'utc_offset' => '-07:00',
			'position'   => new Position( ...self::AT_SEA ),
		);
	}
}
