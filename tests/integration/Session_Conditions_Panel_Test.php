<?php
/**
 * Tests for the weather panel on a fishing session's page.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Conditions;
use Creel\Position;
use Creel\Sessions;

/**
 * Under its catch list, a fishing session's page shows its catches' conditions in the weather panel
 * a catch's page has (see Catch_Conditions_Panel_Test), gathered (decided in #115): the air
 * temperature as the range over its catches, from lowest to highest, and every other condition from
 * its first catch, the earliest that has that condition, under "Conditions from 7:05 am", the time
 * of that first catch.
 *
 * The positions are made up, out at sea: the Pacific off Oregon, where on June 21, 2026 dawn by its
 * summer clock (UTC-7) runs from 04:56 to 06:33, in the moon's first quarter. The weather is
 * Open-Meteo's recorded answer for there that day (see Fake_Open_Meteo): at noon UTC (5 am there)
 * partly cloudy, 14.2 °C, wind 19.7 km/h from 345° and 1018.8 hPa, steady; at 3 pm UTC 14.3 °C; at
 * 11 pm UTC (4 pm there) sunny, 15.0 °C, wind 31.5 km/h from 353° and 1017.9 hPa, falling.
 */
final class Session_Conditions_Panel_Test extends Journal_Test_Case {

	/**
	 * Off Oregon.
	 */
	private const AT_SEA = array( 45.0012345, -125.0012345 );

	public function test_the_panel_joins_both_session_layouts_before_posts_and_like(): void {
		$this->sign_in_as( 'administrator' );

		// In two columns: beside the catch list, or under the map with a long story. In one column,
		// under the catch list (Session_Page_Columns_Test).
		$this->assertSame(
			array( 'session-details', 'notes', 'catch-list', 'conditions', 'map', 'posts', 'like' ),
			$this->layout_blocks( 'single-creel_session' )
		);
		$this->assertSame(
			array( 'session-details', 'notes', 'map', 'conditions', 'catch-list', 'posts', 'like' ),
			$this->layout_blocks( 'creel-session-long-story' )
		);
	}

	public function test_the_air_temperature_is_the_range_over_the_sessions_catches_and_the_rest_is_its_first_catchs(): void {
		$this->set_privacy( array( 'units' => 'imperial' ) );
		$this->look_up_weather();
		$session_id = $this->publish_session( array( 'local_date' => '2026-06-21' ) );
		// Caught last, but added first.
		$this->publish_catch( $this->caught_off_oregon( $session_id, '16:30' ) );
		$this->publish_catch( $this->caught_off_oregon( $session_id, '05:10' ) );
		$this->run_background_jobs();

		$panel = $this->conditions_panel( $this->page_as_visitor( $session_id ) );

		$this->assertSame( 'Conditions from 5:10 am', $this->text_of( $this->find( $panel, './h2' )[0] ) );
		$this->assertSame(
			array(
				'icon'        => 'partly-cloudy',
				'temperature' => '58–59°F',
				'sky'         => 'Partly cloudy',
				'line'        => array( 'Wind 12 mph N', 'Pressure 30.09 inHg, steady' ),
				'arrow'       => 'rotate(180deg)',
			),
			$this->weather_tile( $panel )
		);
		$this->assertSame(
			array(
				array(
					array( 'dawn', 'Sun stage', 'Dawn' ),
					array( 'first-quarter', 'Moon', 'First quarter' ),
				),
			),
			$this->panel_lines( $panel )
		);
		$this->assertSame( array( 'Weather data by Open-Meteo.com' => 'https://open-meteo.com/' ), $this->panel_credits( $panel ) );

		$this->set_privacy( array( 'units' => 'metric' ) );
		$this->assertSame( '14–15°C', $this->weather_tile( $this->conditions_panel( $this->page_as_visitor( $session_id ) ) )['temperature'] );
	}

	public function test_a_range_whose_ends_read_the_same_reads_as_one_temperature(): void {
		$this->set_privacy( array( 'units' => 'imperial' ) );
		$this->look_up_weather();
		$session_id = $this->publish_session( array( 'local_date' => '2026-06-21' ) );
		// 14.2 °C and 14.3 °C: both 58°F.
		$this->publish_catch( $this->caught_off_oregon( $session_id, '05:10' ) );
		$this->publish_catch( $this->caught_off_oregon( $session_id, '08:10' ) );
		$this->run_background_jobs();

		$this->assertSame( '58°F', $this->weather_tile( $this->conditions_panel( $this->page_as_visitor( $session_id ) ) )['temperature'] );
	}

	public function test_each_other_condition_is_from_the_earliest_catch_that_has_it(): void {
		$this->set_privacy( array( 'units' => 'metric' ) );
		$session_id = $this->publish_session( array( 'local_date' => '2026-06-21' ) );
		// At dawn, with no weather or water.
		$dawn = $this->publish_catch( $this->caught_off_oregon( $session_id, '05:10' ) );
		// By day, with weather, and a gauge that reads no water temperature.
		$noon = $this->publish_catch( $this->caught_off_oregon( $session_id, '12:00' ) );
		$this->keep_found(
			$noon,
			Conditions::WEATHER,
			array(
				Conditions::SKY             => 'overcast',
				Conditions::AIR_TEMPERATURE => 10.0,
				Conditions::WIND_SPEED      => 8.0,
				Conditions::WIND_DIRECTION  => 90.0,
				Conditions::PRESSURE        => 1010.0,
				Conditions::PRESSURE_TREND  => 'rising',
			)
		);
		$this->keep_found(
			$noon,
			Conditions::WATER,
			array(
				Conditions::FLOW  => 20.0,
				Conditions::LEVEL => 0.5,
			)
		);
		// In the afternoon, with all of them.
		$afternoon = $this->publish_catch( $this->caught_off_oregon( $session_id, '15:00' ) );
		$this->keep_found(
			$afternoon,
			Conditions::WEATHER,
			array(
				Conditions::SKY             => 'rain',
				Conditions::AIR_TEMPERATURE => 16.0,
				Conditions::WIND_SPEED      => 30.0,
				Conditions::WIND_DIRECTION  => 270.0,
				Conditions::PRESSURE        => 1000.0,
				Conditions::PRESSURE_TREND  => 'falling',
			)
		);
		$this->keep_found(
			$afternoon,
			Conditions::WATER,
			array(
				Conditions::FLOW              => 30.0,
				Conditions::LEVEL             => 0.9,
				Conditions::WATER_TEMPERATURE => 18.0,
			)
		);
		$this->assertSame( array( 'dawn', 'day', 'day' ), array_map( static fn( int $catch_id ): string => Conditions::found( $catch_id )[ Conditions::SUN_STAGE ], array( $dawn, $noon, $afternoon ) ) );

		$panel = $this->conditions_panel( $this->page_as_visitor( $session_id ) );

		$this->assertSame( 'Conditions from 5:10 am', $this->text_of( $this->find( $panel, './h2' )[0] ) );
		$this->assertSame(
			array(
				'icon'        => 'overcast',
				'temperature' => '10–16°C',
				'sky'         => 'Overcast',
				'line'        => array( 'Wind 8 km/h E', 'Pressure 1010 hPa, rising' ),
				'arrow'       => 'rotate(270deg)',
			),
			$this->weather_tile( $panel )
		);
		$this->assertSame(
			array(
				array(
					array( 'dawn', 'Sun stage', 'Dawn' ),
					array( 'first-quarter', 'Moon', 'First quarter' ),
				),
				array(
					array( 'flow', 'Flow', '20.0 m³/s' ),
					array( 'level', 'Level', '0.50 m' ),
					array( 'water-temperature', 'Water temperature', '18°C' ),
				),
			),
			$this->panel_lines( $panel )
		);
		$this->assertSame(
			array(
				'Weather data by Open-Meteo.com'     => 'https://open-meteo.com/',
				'Water data: U.S. Geological Survey' => 'https://www.usgs.gov/',
			),
			$this->panel_credits( $panel )
		);
	}

	public function test_a_catch_with_no_time_adds_only_its_moon(): void {
		$this->set_privacy( array( 'units' => 'metric' ) );
		$session_id = $this->publish_session( array( 'local_date' => '2026-06-21' ) );
		// With weather all the same, as a correction the angler typed could give it.
		$untimed = $this->publish_catch( $this->caught_off_oregon( $session_id, '' ) );
		$this->keep_found(
			$untimed,
			Conditions::WEATHER,
			array(
				Conditions::SKY             => 'snow',
				Conditions::AIR_TEMPERATURE => -5.0,
			)
		);
		$timed = $this->publish_catch( $this->caught_off_oregon( $session_id, '05:10' ) );
		$this->keep_found(
			$timed,
			Conditions::WEATHER,
			array(
				Conditions::SKY             => 'overcast',
				Conditions::AIR_TEMPERATURE => 10.0,
			)
		);

		$panel = $this->conditions_panel( $this->page_as_visitor( $session_id ) );

		$this->assertSame( 'Conditions from 5:10 am', $this->text_of( $this->find( $panel, './h2' )[0] ) );
		$this->assertSame( array( 'overcast', '10°C', 'Overcast' ), array_values( array_slice( $this->weather_tile( $panel ), 0, 3 ) ) );

		// A session of catches with no time shows only their moon, under just "Conditions".
		$untimed_session = $this->publish_session( array( 'local_date' => '2026-06-21' ) );
		$this->assertTrue( Catches::update( $untimed, array( 'session' => $untimed_session ) ) );

		$panel = $this->conditions_panel( $this->page_as_visitor( $untimed_session ) );

		$this->assertSame( 'Conditions', $this->text_of( $this->find( $panel, './h2' )[0] ) );
		$this->assertNull( $this->weather_tile( $panel ) );
		$this->assertSame( array( array( array( 'first-quarter', 'Moon', 'First quarter' ) ) ), $this->panel_lines( $panel ) );
		$this->assertSame( array(), $this->panel_credits( $panel ) );
	}

	public function test_a_hidden_catchs_water_is_left_out_as_the_session_leaves_the_catch_out(): void {
		$this->set_privacy( array( 'units' => 'metric' ) );
		$session_id = $this->publish_session( array( 'local_date' => '2026-06-21' ) );
		$hidden     = $this->publish_catch( $this->caught_off_oregon( $session_id, '05:10' ) + array( 'privacy_level' => 'hidden' ) );
		$this->keep_found(
			$hidden,
			Conditions::WEATHER,
			array(
				Conditions::SKY             => 'fog',
				Conditions::AIR_TEMPERATURE => 4.0,
			)
		);
		$this->keep_found(
			$hidden,
			Conditions::WATER,
			array(
				Conditions::FLOW              => 50.0,
				Conditions::LEVEL             => 1.5,
				Conditions::WATER_TEMPERATURE => 12.0,
			)
		);
		$seen = $this->publish_catch( $this->caught_off_oregon( $session_id, '06:10' ) );
		$this->keep_found(
			$seen,
			Conditions::WEATHER,
			array(
				Conditions::SKY             => 'overcast',
				Conditions::AIR_TEMPERATURE => 10.0,
			)
		);

		$panel = $this->conditions_panel( $this->page_as_visitor( $session_id ) );

		$this->assertSame(
			array(
				array(
					array( 'dawn', 'Sun stage', 'Dawn' ),
					array( 'first-quarter', 'Moon', 'First quarter' ),
				),
			),
			$this->panel_lines( $panel ),
			'Only the Hidden catch has water, so none shows.'
		);
		$this->assertSame( array( 'Weather data by Open-Meteo.com' => 'https://open-meteo.com/' ), $this->panel_credits( $panel ) );
		// Nor does anything else of it: the session's catch list leaves it out.
		$this->assertSame( 'Conditions from 6:10 am', $this->text_of( $this->find( $panel, './h2' )[0] ) );
		$this->assertSame( array( 'overcast', '10°C', 'Overcast' ), array_values( array_slice( $this->weather_tile( $panel ), 0, 3 ) ) );

		$this->keep_found(
			$seen,
			Conditions::WATER,
			array(
				Conditions::FLOW  => 20.0,
				Conditions::LEVEL => 0.5,
			)
		);

		$this->assertSame(
			array(
				array( 'flow', 'Flow', '20.0 m³/s' ),
				array( 'level', 'Level', '0.50 m' ),
			),
			$this->panel_lines( $this->conditions_panel( $this->page_as_visitor( $session_id ) ) )[1],
			'The catch the public sees gives the water, with no water temperature from the Hidden one.'
		);
	}

	public function test_a_session_with_no_catches_the_public_sees_has_no_panel(): void {
		$session_id = $this->publish_session( array( 'local_date' => '2026-06-21' ) );

		$this->assertStringNotContainsString( 'wp-block-creel-conditions', $this->page_as_visitor( $session_id ) );

		// A draft catch isn't one the public sees.
		$this->assertIsInt( Catches::create( $this->caught_off_oregon( $session_id, '05:10' ) ) );
		$this->assertNotEmpty( Conditions::found( Sessions::get( $session_id )->catches[0] ), 'The draft has conditions.' );

		$this->assertStringNotContainsString( 'wp-block-creel-conditions', $this->page_as_visitor( $session_id ) );
	}

	/**
	 * Keeps conditions for a catch as a lookup keeps what it found.
	 *
	 * @param int                         $catch_id The catch.
	 * @param string                      $source   Conditions::WEATHER or WATER.
	 * @param array<string, string|float> $found    The conditions, by condition.
	 */
	private function keep_found( int $catch_id, string $source, array $found ): void {
		Conditions::keep( $catch_id, $source, array( 'made_up' => 1 ), $found, time() );
	}

	/**
	 * A catch's fields, caught in a fishing session on June 21, 2026 off Oregon by its summer clock
	 * (UTC-7).
	 *
	 * @param int    $session_id The session.
	 * @param string $time       When, such as 05:10, or '' for a catch with no time.
	 * @return array<string, mixed>
	 */
	private function caught_off_oregon( int $session_id, string $time ): array {
		return array(
			'session'    => $session_id,
			'species'    => 'Walleye',
			'local_date' => '2026-06-21',
			'local_time' => $time,
			'utc_offset' => '-07:00',
			'position'   => new Position( ...self::AT_SEA ),
		);
	}
}
