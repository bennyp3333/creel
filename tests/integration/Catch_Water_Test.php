<?php
/**
 * Tests for looking up a catch's water from its location's USGS gauge, in the background.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Conditions;
use Creel\Conditions_Queue;
use Creel\Locations;

/**
 * Once Settings › creel's "Look up river gauges" is ticked, every catch with a date and time at a
 * location with a gauge gets the gauge's flow, level and water temperature nearest its moment,
 * within an hour, from the USGS Water Data API, in the background, soon after it's saved, drafts
 * included. It's looked up again only when its moment, its location or its location's gauge
 * changes. Ticking the setting looks up every catch already in the journal. Catches of one fishing
 * session on one day at one gauge share one call, and a call that fails, or that the gauge has no
 * readings for yet, is tried again later.
 *
 * The USGS is faked (Fake_Usgs), with made-up gauges whose readings count up through each day from
 * midnight UTC, every 15 minutes. The catches are caught on June 21, 2026 by the clock off Oregon,
 * 7 hours behind UTC.
 */
final class Catch_Water_Test extends Journal_Test_Case {

	/**
	 * The made-up gauge that measures flow, level and water temperature.
	 */
	private const RIVER = 'USGS-99990001';

	/**
	 * The made-up gauge that measures flow and level only.
	 */
	private const CREEK = 'USGS-99990002';

	/**
	 * The river gauge's reading at 12:15 UTC, nearest 5:10 am there: 1049 ft³/s, 2.49 ft and
	 * 19.9 °C.
	 */
	private const AT_12_15_UTC = array(
		'flow'              => 29.704372,
		'level'             => 0.758952,
		'water_temperature' => 19.9,
	);

	/**
	 * Its reading at 23:30 UTC, at 4:30 pm there: 1094 ft³/s, 2.94 ft and 24.4 °C.
	 */
	private const AT_23_30_UTC = array(
		'flow'              => 30.978630,
		'level'             => 0.896112,
		'water_temperature' => 24.4,
	);

	public function test_a_catch_at_a_location_with_a_gauge_gets_its_flow_level_and_water_temperature_soon_after_in_the_background_drafts_included(): void {
		$usgs     = $this->look_up_gauges();
		$location = $this->location_with_gauge( 'Upper river', self::RIVER );

		$catch_id = Catches::create( $this->caught_at( '05:10', $location ) );

		$this->assertSame( 'draft', get_post_status( $catch_id ) );
		$this->assertSame( array(), $usgs->calls, 'Saving the catch asks nothing.' );
		$this->assertSame( array(), $this->water_of( $catch_id ) );

		$this->run_background_jobs();

		$this->assertSame(
			array(
				array(
					'collection' => 'continuous',
					'query'      => array(
						'f'                      => 'json',
						'monitoring_location_id' => self::RIVER,
						'parameter_code'         => '00060,00065,00010',
						'datetime'               => '2026-06-21T11:10:00Z/2026-06-21T13:10:00Z',
						'skipGeometry'           => 'true',
						'properties'             => 'parameter_code,time,value,unit_of_measure',
						'limit'                  => '10000',
					),
					'key'        => null,
				),
			),
			$usgs->calls,
			'One call, for the gauge\'s readings within an hour of the catch: nothing of where it was caught.'
		);
		$this->assertWater( self::AT_12_15_UTC, $catch_id, 'The readings nearest 12:10 UTC, in metric.' );
	}

	public function test_the_api_data_gov_key_goes_with_each_call_in_a_header_never_in_the_address(): void {
		$usgs     = $this->look_up_gauges( 'made-up-key-0123456789' );
		$location = $this->location_with_gauge( 'Upper river', self::RIVER );
		Catches::create( $this->caught_at( '05:10', $location ) );

		$this->run_background_jobs();

		$this->assertCount( 1, $usgs->calls );
		$this->assertSame( 'made-up-key-0123456789', $usgs->calls[0]['key'] );
		$this->assertArrayNotHasKey( 'api_key', $usgs->calls[0]['query'] );
	}

	public function test_a_catch_with_no_time_or_location_or_at_a_location_with_no_gauge_has_no_water(): void {
		$usgs        = $this->look_up_gauges();
		$river       = $this->location_with_gauge( 'Upper river', self::RIVER );
		$lake        = Locations::create( 'Mill pond' );
		$no_time     = Catches::create( array_diff_key( $this->caught_at( '05:10', $river ), array( 'local_time' => true ) ) );
		$no_location = Catches::create( array_diff_key( $this->caught_at( '05:10', $river ), array( 'location' => true ) ) );
		$no_gauge    = Catches::create( $this->caught_at( '05:10', $lake ) );
		$catch_id    = Catches::create( $this->caught_at( '05:10', $river ) );

		$this->run_background_jobs();

		$this->assertCount( 1, $usgs->calls, 'Only the catch with a time at a location with a gauge is looked up.' );
		$this->assertSame( array(), $this->water_of( $no_time ) );
		$this->assertSame( array(), $this->water_of( $no_location ) );
		$this->assertSame( array(), $this->water_of( $no_gauge ) );
		$this->assertWater( self::AT_12_15_UTC, $catch_id );

		$this->assertTrue( Catches::update( $catch_id, array( 'location' => $lake ) ) );

		$this->assertSame( array(), $this->water_of( $catch_id ), 'Its water goes with its gauge.' );
		$this->run_background_jobs();
		$this->assertCount( 1, $usgs->calls );
	}

	public function test_a_gauge_that_doesnt_measure_water_temperature_gives_flow_and_level_only(): void {
		$this->look_up_gauges();
		$catch_id = Catches::create( $this->caught_at( '05:10', $this->location_with_gauge( 'Stony creek', self::CREEK ) ) );

		$this->run_background_jobs();

		$this->assertWater( array_diff_key( self::AT_12_15_UTC, array( 'water_temperature' => true ) ), $catch_id );
	}

	public function test_a_catch_is_looked_up_again_only_when_its_moment_location_or_its_locations_gauge_changes(): void {
		$usgs     = $this->look_up_gauges();
		$location = $this->location_with_gauge( 'Upper river', self::RIVER );
		$catch_id = Catches::create( $this->caught_at( '05:10', $location ) );
		$this->run_background_jobs();
		$this->assertCount( 1, $usgs->calls );

		$this->assertTrue( Catches::update( $catch_id, array( 'notes' => 'Took a jig on the drop.' ) ) );
		$this->assertTrue( Locations::update( $location, array( 'description' => 'Below the falls.' ) ) );
		$this->run_background_jobs();
		$this->assertCount( 1, $usgs->calls, 'Nothing it asks for changed.' );

		$this->assertTrue( Catches::update( $catch_id, array( 'local_time' => '16:30' ) ) );
		$this->run_background_jobs();

		$this->assertCount( 2, $usgs->calls, 'Another moment.' );
		$this->assertWater( self::AT_23_30_UTC, $catch_id );

		$this->assertTrue( Locations::update( $location, array( 'gauge' => $this->gauge( self::CREEK ) ) ) );
		$this->assertSame( array(), $this->water_of( $catch_id ), 'The old gauge\'s water goes at once.' );
		$this->run_background_jobs();

		$this->assertCount( 3, $usgs->calls, 'Another gauge.' );
		$this->assertSame( self::CREEK, $usgs->calls[2]['query']['monitoring_location_id'] );
		$this->assertWater( array_diff_key( self::AT_23_30_UTC, array( 'water_temperature' => true ) ), $catch_id );

		$other = $this->location_with_gauge( 'Lower river', self::RIVER );
		$this->assertTrue( Catches::update( $catch_id, array( 'location' => $other ) ) );
		$this->run_background_jobs();

		$this->assertCount( 4, $usgs->calls, 'Another location, with another gauge.' );
		$this->assertWater( self::AT_23_30_UTC, $catch_id );

		$this->assertTrue( Locations::merge( $other, $location ) );
		$this->run_background_jobs();

		$this->assertCount( 5, $usgs->calls, 'Merged into the location with the creek\'s gauge.' );
		$this->assertWater( array_diff_key( self::AT_23_30_UTC, array( 'water_temperature' => true ) ), $catch_id );

		$this->assertTrue( Locations::update( $location, array( 'gauge' => null ) ) );
		$this->run_background_jobs();

		$this->assertCount( 5, $usgs->calls );
		$this->assertSame( array(), $this->water_of( $catch_id ), 'No gauge, no water.' );
	}

	public function test_catches_of_one_fishing_session_on_one_day_at_one_gauge_share_one_call(): void {
		$usgs       = $this->look_up_gauges();
		$river      = $this->location_with_gauge( 'Upper river', self::RIVER );
		$creek      = $this->location_with_gauge( 'Stony creek', self::CREEK );
		$session_id = $this->publish_session( array( 'local_date' => '2026-06-21' ) );
		$first      = Catches::create( array( 'session' => $session_id ) + $this->caught_at( '05:10', $river ) );
		$second     = Catches::create( array( 'session' => $session_id ) + $this->caught_at( '16:30', $river ) );
		$at_creek   = Catches::create( array( 'session' => $session_id ) + $this->caught_at( '16:30', $creek ) );
		$lone       = Catches::create( $this->caught_at( '16:30', $river ) );

		$this->run_background_jobs();

		$this->assertCount( 3, $usgs->calls, 'One for the session at each gauge, one for the lone catch.' );
		$this->assertSame( '2026-06-21T11:10:00Z/2026-06-22T00:30:00Z', $usgs->calls[0]['query']['datetime'], 'The session\'s call at the river spans both its catches.' );
		$this->assertWater( self::AT_12_15_UTC, $first );
		$this->assertWater( self::AT_23_30_UTC, $second );
		$this->assertWater( array_diff_key( self::AT_23_30_UTC, array( 'water_temperature' => true ) ), $at_creek );
		$this->assertWater( self::AT_23_30_UTC, $lone );
	}

	public function test_nothing_is_looked_up_while_the_setting_is_off_and_ticking_it_looks_up_every_catch_in_the_journal(): void {
		$usgs = $this->fake_usgs();
		$this->sign_in_as( 'administrator' );
		$this->settings_screen();
		$location = $this->location_with_gauge( 'Upper river', self::RIVER );

		$published = $this->publish_catch( $this->caught_at( '05:10', $location ) );
		$draft     = Catches::create( array( 'local_date' => '2026-06-14' ) + $this->caught_at( '16:30', $location ) );
		$this->run_background_jobs();

		$this->assertSame( array(), $usgs->calls );
		$this->assertSame( array(), $this->water_of( $published ) );

		update_option( 'creel_settings', array( 'look_up_gauges' => '1' ) );
		$this->assertSame( array(), $usgs->calls, 'Ticking it asks nothing while the settings save.' );
		$this->run_background_jobs();

		$this->assertCount( 2, $usgs->calls );
		$this->assertWater( self::AT_12_15_UTC, $published );
		$this->assertWater( self::AT_23_30_UTC, $draft );

		// Unticked, a changed catch waits; ticked again, only what's missing is looked up.
		update_option( 'creel_settings', array( 'look_up_gauges' => '0' ) );
		$this->assertTrue( Catches::update( $draft, array( 'local_time' => '05:10' ) ) );
		$this->run_background_jobs();
		$this->assertCount( 2, $usgs->calls );

		update_option( 'creel_settings', array( 'look_up_gauges' => '1' ) );
		$this->run_background_jobs();

		$this->assertCount( 3, $usgs->calls );
		$this->assertSame( '2026-06-14T11:10:00Z/2026-06-14T13:10:00Z', $usgs->calls[2]['query']['datetime'] );
		$this->assertWater( self::AT_12_15_UTC, $draft );
	}

	public function test_a_call_that_fails_is_tried_again_later_and_a_new_key_tries_again_at_once(): void {
		$usgs = $this->look_up_gauges( 'a-key-the-usgs-refuses' );
		$usgs->refuses_the_key();
		$catch_id = Catches::create( $this->caught_at( '05:10', $this->location_with_gauge( 'Upper river', self::RIVER ) ) );
		$saved_at = time();

		$this->run_background_jobs();

		$this->assertCount( 1, $usgs->calls );
		$this->assertSame( array(), $this->water_of( $catch_id ) );
		$this->assertSame( Conditions::NO_ANSWER, Conditions::record( $catch_id, Conditions::WATER )['failure'] );
		$this->assertGreaterThanOrEqual( $saved_at + 15 * MINUTE_IN_SECONDS, wp_next_scheduled( Conditions_Queue::JOB ), 'The job comes back later.' );

		$usgs->is_down();
		Conditions_Queue::look_up_due( $saved_at + 16 * MINUTE_IN_SECONDS );
		$this->assertCount( 2, $usgs->calls, 'Tried again after 15 minutes.' );

		$usgs->answers();
		update_option( 'creel_settings', array( 'api_data_gov_key' => 'a-key-it-knows' ) + get_option( 'creel_settings' ) );
		$this->run_background_jobs();

		$this->assertCount( 3, $usgs->calls, 'A new key tries again without waiting.' );
		$this->assertSame( 'a-key-it-knows', $usgs->calls[2]['key'] );
		$this->assertWater( self::AT_12_15_UTC, $catch_id );
	}

	public function test_a_recent_catch_with_no_readings_near_it_yet_is_tried_again_later_and_an_old_one_has_no_water(): void {
		$usgs = $this->look_up_gauges();
		$usgs->has_no_readings();
		$location = $this->location_with_gauge( 'Upper river', self::RIVER );
		$recent   = Catches::create(
			array(
				'local_date' => gmdate( 'Y-m-d', time() - DAY_IN_SECONDS ),
				'utc_offset' => '+00:00',
			) + $this->caught_at( '12:00', $location )
		);
		$old      = Catches::create( $this->caught_at( '05:10', $location ) );
		$saved_at = time();

		$this->run_background_jobs();

		$this->assertCount( 2, $usgs->calls );
		$this->assertSame( Conditions::NOT_YET, Conditions::record( $recent, Conditions::WATER )['failure'], 'Its gauge hasn\'t sent its readings yet.' );
		$this->assertArrayHasKey( 'found_at', Conditions::record( $old, Conditions::WATER ), 'The gauge had none then.' );
		$this->assertSame( array(), $this->water_of( $old ) );

		$usgs->answers();
		Conditions_Queue::look_up_due( $saved_at + 16 * MINUTE_IN_SECONDS );

		$this->assertCount( 3, $usgs->calls, 'Only the recent catch is tried again.' );
		$this->assertNotSame( array(), $this->water_of( $recent ) );
	}

	/**
	 * A catch's fields, caught on June 21, 2026 by the clock off Oregon (UTC-7), at a location.
	 *
	 * @param string $time        When, such as 05:10.
	 * @param int    $location_id Where.
	 * @return array<string, mixed>
	 */
	private function caught_at( string $time, int $location_id ): array {
		return array(
			'species'    => 'Rainbow Trout',
			'local_date' => '2026-06-21',
			'local_time' => $time,
			'utc_offset' => '-07:00',
			'location'   => $location_id,
		);
	}

	/**
	 * One of Fake_Usgs's gauges, as a location keeps it.
	 *
	 * @param string $id Its ID.
	 * @return array{id: string, name: string}
	 */
	private function gauge( string $id ): array {
		return array(
			'id'   => $id,
			'name' => Fake_Usgs::GAUGES[ $id ][0],
		);
	}

	/**
	 * The water creel found for a catch.
	 *
	 * @param int $catch_id The catch's ID.
	 * @return array<string, float>
	 */
	private function water_of( int $catch_id ): array {
		return array_intersect_key( Conditions::found( $catch_id ), array_flip( array( Conditions::FLOW, Conditions::LEVEL, Conditions::WATER_TEMPERATURE ) ) );
	}

	/**
	 * Asserts a catch's water, in metric, to the micro.
	 *
	 * @param array<string, float> $expected The water.
	 * @param int                  $catch_id The catch's ID.
	 * @param string               $message  What it says if it isn't.
	 */
	private function assertWater( array $expected, int $catch_id, string $message = '' ): void {
		$this->assertEqualsWithDelta( $expected, $this->water_of( $catch_id ), 0.000001, $message );
		$this->assertSame( array_keys( $expected ), array_keys( $this->water_of( $catch_id ) ), $message );
	}
}
