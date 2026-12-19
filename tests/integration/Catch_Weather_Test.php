<?php
/**
 * Tests for looking up a catch's weather in the background, from Open-Meteo.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Conditions;
use Creel\Conditions_Queue;
use Creel\Lock;
use Creel\Position;

/**
 * Once Settings › creel's "Look up the weather" is ticked, every catch with a date, time and
 * position gets its weather from Open-Meteo, in the background, soon after it's saved, drafts
 * included: never while it saves or a page shows. It's looked up again only when its date, time or
 * position changes what's asked: the hour, or the place rounded to 2 decimals. Ticking the setting
 * looks up every catch already in the journal. Catches of one fishing session on one day share one
 * call, and a call that fails, or that Open-Meteo has no values for yet, is tried again later, each
 * time waiting longer.
 *
 * Open-Meteo is faked (Fake_Open_Meteo) with its recorded answer for June 21, 2026 out at sea, for
 * every day and place asked. The positions are made up, out at sea off Oregon, where the clock is
 * 7 hours behind UTC in June.
 */
final class Catch_Weather_Test extends Journal_Test_Case {

	/**
	 * Off Oregon.
	 */
	private const AT_SEA = array( 45.0012345, -125.0012345 );

	/**
	 * Further out.
	 */
	private const FURTHER_OUT = array( 44.4951234, -125.5048765 );

	/**
	 * The recording's weather at noon UTC (5 am there), with 1019.1 hPa at 9 am UTC.
	 */
	private const AT_NOON_UTC = array(
		'sky'             => 'partly-cloudy',
		'air_temperature' => 14.2,
		'wind_speed'      => 19.7,
		'wind_direction'  => 345.0,
		'pressure'        => 1018.8,
		'pressure_trend'  => 'steady',
	);

	/**
	 * Its weather at 11 pm UTC (4 pm there), with 1019.0 hPa at 8 pm UTC.
	 */
	private const AT_11_PM_UTC = array(
		'sky'             => 'sunny',
		'air_temperature' => 15.0,
		'wind_speed'      => 31.5,
		'wind_direction'  => 353.0,
		'pressure'        => 1017.9,
		'pressure_trend'  => 'falling',
	);

	public function test_a_saved_catch_gets_its_weather_soon_after_in_the_background_drafts_included(): void {
		$open_meteo = $this->look_up_weather();

		$catch_id = Catches::create( $this->caught_at( '05:10', self::AT_SEA ) );

		$this->assertSame( 'draft', get_post_status( $catch_id ) );
		$this->assertSame( array(), $open_meteo->calls, 'Saving the catch asks nothing.' );
		$this->assertSame( array(), $this->weather_of( $catch_id ) );

		$this->run_background_jobs();

		$this->assertSame(
			array(
				array(
					'latitude'   => '45.00',
					'longitude'  => '-125.00',
					'start_date' => '2026-06-21',
					'end_date'   => '2026-06-21',
					'hourly'     => 'weather_code,temperature_2m,wind_speed_10m,wind_direction_10m,pressure_msl',
					'timeformat' => 'unixtime',
				),
			),
			$open_meteo->calls,
			'One call, with the position rounded to 2 decimals.'
		);
		$this->assertSame( self::AT_NOON_UTC, $this->weather_of( $catch_id ) );
	}

	public function test_an_early_catchs_call_starts_on_the_day_before(): void {
		$open_meteo = $this->look_up_weather();

		// 1:30 am UTC.
		$catch_id = Catches::create( array( 'utc_offset' => '+00:00' ) + $this->caught_at( '01:30', self::AT_SEA ) );
		$this->run_background_jobs();

		$this->assertSame( array( '2026-06-20', '2026-06-21' ), array( $open_meteo->calls[0]['start_date'], $open_meteo->calls[0]['end_date'] ) );
		$this->assertSame(
			array(
				'sky'             => 'sunny',
				'air_temperature' => 15.0,
				'wind_speed'      => 22.5,
				'wind_direction'  => 322.0,
				'pressure'        => 1019.0,
				// From 1018.2 hPa at 10 pm the day before.
				'pressure_trend'  => 'steady',
			),
			$this->weather_of( $catch_id )
		);
	}

	public function test_a_catch_is_looked_up_again_only_when_its_date_time_or_position_change_what_is_asked(): void {
		$open_meteo = $this->look_up_weather();
		$catch_id   = Catches::create( $this->caught_at( '05:10', self::AT_SEA ) );
		$this->run_background_jobs();
		$this->assertCount( 1, $open_meteo->calls );

		$this->assertTrue( Catches::update( $catch_id, array( 'notes' => 'Took a jig on the drop.' ) ) );
		$this->assertTrue( Catches::update( $catch_id, array( 'local_time' => '05:55' ) ) );
		$this->assertTrue( Catches::update( $catch_id, array( 'position' => new Position( 45.0031234, -125.0028765 ) ) ) );
		$this->run_background_jobs();

		$this->assertCount( 1, $open_meteo->calls, 'Nothing it asks for changed: the same hour, and the same place to 2 decimals.' );
		$this->assertSame( self::AT_NOON_UTC, $this->weather_of( $catch_id ) );

		$this->assertTrue( Catches::update( $catch_id, array( 'local_time' => '16:30' ) ) );
		$this->run_background_jobs();

		$this->assertCount( 2, $open_meteo->calls, 'Another hour.' );
		$this->assertSame( self::AT_11_PM_UTC, $this->weather_of( $catch_id ) );

		$this->assertTrue( Catches::update( $catch_id, array( 'position' => new Position( ...self::FURTHER_OUT ) ) ) );
		$this->run_background_jobs();

		$this->assertCount( 3, $open_meteo->calls, 'Another place.' );
		$this->assertSame( array( '44.50', '-125.50' ), array( $open_meteo->calls[2]['latitude'], $open_meteo->calls[2]['longitude'] ) );

		$this->assertTrue( Catches::update( $catch_id, array( 'local_date' => '2026-06-22' ) ) );
		$this->run_background_jobs();

		$this->assertCount( 4, $open_meteo->calls, 'Another day.' );
		$this->assertSame( '2026-06-22', $open_meteo->calls[3]['start_date'] );
		$this->assertSame( self::AT_11_PM_UTC, $this->weather_of( $catch_id ) );
	}

	public function test_a_catch_with_no_time_or_no_position_has_no_weather_and_loses_it_when_it_loses_them(): void {
		$open_meteo  = $this->look_up_weather();
		$no_time     = Catches::create( array_diff_key( $this->caught_at( '05:10', self::AT_SEA ), array( 'local_time' => true ) ) );
		$no_position = Catches::create( array_diff_key( $this->caught_at( '05:10', self::AT_SEA ), array( 'position' => true ) ) );
		$catch_id    = Catches::create( $this->caught_at( '05:10', self::AT_SEA ) );
		$this->run_background_jobs();

		$this->assertCount( 1, $open_meteo->calls, 'Only the catch with a date, time and position is looked up.' );
		$this->assertSame( array(), $this->weather_of( $no_time ) );
		$this->assertSame( array(), $this->weather_of( $no_position ) );

		$this->assertTrue( Catches::update( $catch_id, array( 'position' => null ) ) );

		$this->assertSame( array(), $this->weather_of( $catch_id ), 'Its weather goes with its position.' );
		$this->run_background_jobs();
		$this->assertCount( 1, $open_meteo->calls );
	}

	public function test_catches_of_one_fishing_session_on_one_day_share_one_call(): void {
		$open_meteo = $this->look_up_weather();
		$session_id = $this->publish_session( array( 'local_date' => '2026-06-21' ) );
		$first      = Catches::create( array( 'session' => $session_id ) + $this->caught_at( '05:10', self::AT_SEA ) );
		$second     = Catches::create( array( 'session' => $session_id ) + $this->caught_at( '16:30', self::FURTHER_OUT ) );
		$lone       = Catches::create( $this->caught_at( '16:30', self::AT_SEA ) );

		$this->run_background_jobs();

		$this->assertCount( 2, $open_meteo->calls, 'One for the session, one for the lone catch.' );
		$this->assertSame(
			array( '45.00,44.50', '-125.00,-125.50' ),
			array( $open_meteo->calls[0]['latitude'], $open_meteo->calls[0]['longitude'] ),
			'The session\'s call asks for both its places.'
		);
		$this->assertSame( self::AT_NOON_UTC, $this->weather_of( $first ) );
		$this->assertSame( self::AT_11_PM_UTC, $this->weather_of( $second ) );
		$this->assertSame( self::AT_11_PM_UTC, $this->weather_of( $lone ) );
	}

	public function test_nothing_is_looked_up_while_the_setting_is_off_and_ticking_it_looks_up_every_catch_in_the_journal(): void {
		$open_meteo = $this->fake_open_meteo();
		$this->sign_in_as( 'administrator' );
		$this->settings_screen();
		$this->assertFalse( Creel\Settings::looks_up_weather(), 'It\'s off by default.' );

		$session_id = $this->publish_session( array( 'local_date' => '2026-06-21' ) );
		$in_session = $this->publish_catch( array( 'session' => $session_id ) + $this->caught_at( '05:10', self::AT_SEA ) );
		$draft      = Catches::create( array( 'local_date' => '2026-06-14' ) + $this->caught_at( '16:30', self::FURTHER_OUT ) );
		$this->run_background_jobs();

		$this->assertSame( array(), $open_meteo->calls );
		$this->assertSame( array(), $this->weather_of( $in_session ) );

		update_option( 'creel_settings', array( 'look_up_weather' => '1' ) );
		$this->assertTrue( Creel\Settings::looks_up_weather() );
		$this->assertSame( array(), $open_meteo->calls, 'Ticking it asks nothing while the settings save.' );
		$this->run_background_jobs();

		$this->assertCount( 2, $open_meteo->calls );
		$this->assertSame( self::AT_NOON_UTC, $this->weather_of( $in_session ) );
		$this->assertSame( self::AT_11_PM_UTC, $this->weather_of( $draft ) );

		// Unticked, a changed catch waits; ticked again, only what's missing is looked up.
		update_option( 'creel_settings', array( 'look_up_weather' => '0' ) );
		$this->assertFalse( Creel\Settings::looks_up_weather() );
		$this->assertTrue( Catches::update( $draft, array( 'local_time' => '05:10' ) ) );
		$this->run_background_jobs();
		$this->assertCount( 2, $open_meteo->calls );

		update_option( 'creel_settings', array( 'look_up_weather' => '1' ) );
		$this->run_background_jobs();

		$this->assertCount( 3, $open_meteo->calls );
		$this->assertSame( '44.50', $open_meteo->calls[2]['latitude'] );
		$this->assertSame( self::AT_NOON_UTC, $this->weather_of( $draft ) );
	}

	public function test_a_call_that_fails_is_tried_again_later_each_time_waiting_longer(): void {
		$open_meteo = $this->look_up_weather();
		$open_meteo->is_down();
		$catch_id = Catches::create( $this->caught_at( '05:10', self::AT_SEA ) );
		$saved_at = time();

		$this->run_background_jobs();

		$this->assertCount( 1, $open_meteo->calls );
		$this->assertSame( array(), $this->weather_of( $catch_id ) );
		$this->assertGreaterThanOrEqual( $saved_at + 15 * MINUTE_IN_SECONDS, wp_next_scheduled( Conditions_Queue::JOB ), 'The job comes back later.' );

		Conditions_Queue::look_up_due( $saved_at + 14 * MINUTE_IN_SECONDS );
		$this->assertCount( 1, $open_meteo->calls, 'Not tried again before 15 minutes.' );

		Conditions_Queue::look_up_due( $saved_at + 16 * MINUTE_IN_SECONDS );
		$this->assertCount( 2, $open_meteo->calls, 'Tried again after 15 minutes.' );

		Conditions_Queue::look_up_due( $saved_at + 40 * MINUTE_IN_SECONDS );
		$this->assertCount( 2, $open_meteo->calls, 'Then not before 30 minutes more.' );

		$open_meteo->answers();
		Conditions_Queue::look_up_due( $saved_at + 47 * MINUTE_IN_SECONDS );

		$this->assertCount( 3, $open_meteo->calls );
		$this->assertSame( self::AT_NOON_UTC, $this->weather_of( $catch_id ) );
	}

	public function test_a_call_with_no_values_yet_for_the_catchs_hour_is_tried_again_later(): void {
		$open_meteo = $this->look_up_weather();
		$open_meteo->has_nothing_yet();
		$catch_id = Catches::create( $this->caught_at( '05:10', self::AT_SEA ) );
		$saved_at = time();

		$this->run_background_jobs();

		$this->assertCount( 1, $open_meteo->calls );
		$this->assertSame( array(), $this->weather_of( $catch_id ) );

		$open_meteo->answers();
		Conditions_Queue::look_up_due( $saved_at + 16 * MINUTE_IN_SECONDS );

		$this->assertCount( 2, $open_meteo->calls );
		$this->assertSame( self::AT_NOON_UTC, $this->weather_of( $catch_id ) );
	}

	public function test_a_value_open_meteo_has_none_for_is_never_stored(): void {
		$open_meteo = $this->look_up_weather();
		$open_meteo->answers( 'wind_speed_10m', 'wind_direction_10m' );
		$catch_id = Catches::create( $this->caught_at( '05:10', self::AT_SEA ) );

		$this->run_background_jobs();

		$this->assertSame( array_diff_key( self::AT_NOON_UTC, array_flip( array( 'wind_speed', 'wind_direction' ) ) ), $this->weather_of( $catch_id ) );
	}

	public function test_a_catch_trashed_while_it_waits_gets_its_weather_once_restored(): void {
		$open_meteo = $this->look_up_weather();
		$catch_id   = Catches::create( $this->caught_at( '05:10', self::AT_SEA ) );
		wp_trash_post( $catch_id );

		$this->run_background_jobs();

		$this->assertSame( array(), $open_meteo->calls, 'Nothing is looked up for a catch in the trash.' );

		wp_untrash_post( $catch_id );
		$this->run_background_jobs();

		$this->assertSame( self::AT_NOON_UTC, $this->weather_of( $catch_id ) );
	}

	public function test_while_another_request_looks_up_conditions_the_job_comes_back_later(): void {
		$open_meteo = $this->look_up_weather();
		$catch_id   = Catches::create( $this->caught_at( '05:10', self::AT_SEA ) );
		$this->assertTrue( Lock::take( Conditions_Queue::LOCK, HOUR_IN_SECONDS ) );

		try {
			$this->run_background_jobs();
		} finally {
			Lock::release( Conditions_Queue::LOCK );
		}

		$this->assertSame( array(), $open_meteo->calls );
		$this->assertGreaterThan( time(), wp_next_scheduled( Conditions_Queue::JOB ), 'It comes back later.' );

		Conditions_Queue::look_up_due( time() + MINUTE_IN_SECONDS );

		$this->assertSame( self::AT_NOON_UTC, $this->weather_of( $catch_id ) );
	}

	/**
	 * A catch's fields, caught on June 21, 2026 by the clock off Oregon (UTC-7).
	 *
	 * @param string              $time     When, such as 05:10.
	 * @param array{float, float} $position Where.
	 * @return array<string, mixed>
	 */
	private function caught_at( string $time, array $position ): array {
		return array(
			'species'    => 'Walleye',
			'local_date' => '2026-06-21',
			'local_time' => $time,
			'utc_offset' => '-07:00',
			'position'   => new Position( ...$position ),
		);
	}

	/**
	 * The weather creel found for a catch.
	 *
	 * @param int $catch_id The catch's ID.
	 * @return array<string, string|float>
	 */
	private function weather_of( int $catch_id ): array {
		return array_diff_key( Conditions::found( $catch_id ), array_flip( array( Conditions::SUN_STAGE, Conditions::MOON_PHASE ) ) );
	}
}
