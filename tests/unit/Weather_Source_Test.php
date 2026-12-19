<?php
/**
 * Tests for asking Open-Meteo for a catch's weather, and reading its answer.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Position;
use Creel\Weather_Source;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * creel asks Open-Meteo's Historical Weather API for the days holding each catch's hour and the
 * 3 hours before, at its position rounded to 2 decimals, and reads the weather at its hour from the
 * answer. The answers are recorded ones (tests/support/open-meteo/), for made-up places out at
 * sea off Oregon: 45.00, -125.00 on June 21, 2026, and that place and 44.50, -125.50 together over
 * June 20 and 21.
 */
final class Weather_Source_Test extends TestCase {

	public function test_a_place_is_sent_rounded_to_2_decimals(): void {
		$this->assertSame( array( '45.00', '-125.00' ), Weather_Source::place( new Position( 45.0012345, -125.0012345 ) ) );
		$this->assertSame( array( '44.50', '-125.50' ), Weather_Source::place( new Position( 44.4951, -125.5049 ) ) );
		$this->assertSame( array( '0.00', '0.00' ), Weather_Source::place( new Position( -0.001, -0.004 ) ), 'No minus sign on nothing.' );
	}

	public function test_the_hour_of_a_moment_is_the_hour_it_falls_in(): void {
		$this->assertSame( $this->utc( '2026-06-21 12:00' ), Weather_Source::hour_of( $this->utc( '2026-06-21 12:10:59' ) ) );
		$this->assertSame( $this->utc( '2026-06-21 12:00' ), Weather_Source::hour_of( $this->utc( '2026-06-21 12:00' ) ) );
		$this->assertSame( $this->utc( '1950-03-02 05:00' ), Weather_Source::hour_of( $this->utc( '1950-03-02 05:45' ) ), 'Before 1970 too.' );
	}

	public function test_it_asks_for_the_day_of_the_catchs_hour_and_the_3_hours_before_at_its_rounded_place_and_nothing_else(): void {
		$query = $this->query_of( Weather_Source::address( array( array( '45.00', '-125.00' ) ), array( $this->utc( '2026-06-21 12:00' ) ) ) );

		$this->assertSame(
			array(
				'latitude'   => '45.00',
				'longitude'  => '-125.00',
				'start_date' => '2026-06-21',
				'end_date'   => '2026-06-21',
				'hourly'     => 'weather_code,temperature_2m,wind_speed_10m,wind_direction_10m,pressure_msl',
				'timeformat' => 'unixtime',
			),
			$query
		);
	}

	public function test_for_an_early_catch_it_starts_on_the_day_before(): void {
		$query = $this->query_of( Weather_Source::address( array( array( '45.00', '-125.00' ) ), array( $this->utc( '2026-06-21 01:00' ) ) ) );

		$this->assertSame( array( '2026-06-20', '2026-06-21' ), array( $query['start_date'], $query['end_date'] ) );

		$query = $this->query_of( Weather_Source::address( array( array( '45.00', '-125.00' ) ), array( $this->utc( '2026-06-21 03:00' ) ) ) );

		$this->assertSame( array( '2026-06-21', '2026-06-21' ), array( $query['start_date'], $query['end_date'] ) );
	}

	public function test_one_call_asks_for_several_places_over_every_catchs_hours(): void {
		$query = $this->query_of(
			Weather_Source::address(
				array( array( '45.00', '-125.00' ), array( '44.50', '-125.50' ) ),
				array( $this->utc( '2026-06-21 12:00' ), $this->utc( '2026-06-21 01:00' ), $this->utc( '2026-06-21 23:00' ) )
			)
		);

		$this->assertSame( array( '45.00,44.50', '-125.00,-125.50' ), array( $query['latitude'], $query['longitude'] ) );
		$this->assertSame( array( '2026-06-20', '2026-06-21' ), array( $query['start_date'], $query['end_date'] ) );
	}

	public function test_the_weather_at_the_catchs_hour_is_its_sky_air_temperature_wind_and_pressure_with_its_trend_over_the_3_hours_before(): void {
		$answer = Weather_Source::read( $this->recorded( 'at-sea-2026-06-21' ), 1 );
		$this->assertIsArray( $answer );

		// 1019.1 hPa at 09:00, 1018.8 at noon.
		$this->assertSame(
			array(
				'sky'             => 'partly-cloudy',
				'air_temperature' => 14.2,
				'wind_speed'      => 19.7,
				'wind_direction'  => 345.0,
				'pressure'        => 1018.8,
				'pressure_trend'  => 'steady',
			),
			Weather_Source::at_hour( $answer[0], $this->utc( '2026-06-21 12:00' ) )
		);
		// 1019.0 hPa at 20:00, 1017.9 at 23:00.
		$this->assertSame(
			array(
				'sky'             => 'sunny',
				'air_temperature' => 15.0,
				'wind_speed'      => 31.5,
				'wind_direction'  => 353.0,
				'pressure'        => 1017.9,
				'pressure_trend'  => 'falling',
			),
			Weather_Source::at_hour( $answer[0], $this->utc( '2026-06-21 23:00' ) )
		);
	}

	public function test_each_place_in_one_answer_gives_its_own_weather_across_the_day_before(): void {
		$answer = Weather_Source::read( $this->recorded( 'two-at-sea-2026-06-20-to-21' ), 2 );
		$this->assertIsArray( $answer );
		$this->assertCount( 2, $answer );

		$this->assertSame(
			array(
				'sky'             => 'sunny',
				'air_temperature' => 15.0,
				'wind_speed'      => 22.5,
				'wind_direction'  => 322.0,
				'pressure'        => 1019.0,
				'pressure_trend'  => 'steady',
			),
			Weather_Source::at_hour( $answer[0], $this->utc( '2026-06-21 01:00' ) )
		);
		$this->assertSame(
			array(
				'sky'             => 'overcast',
				'air_temperature' => 14.5,
				'wind_speed'      => 23.9,
				'wind_direction'  => 336.0,
				'pressure'        => 1019.4,
				'pressure_trend'  => 'steady',
			),
			Weather_Source::at_hour( $answer[1], $this->utc( '2026-06-21 01:00' ) )
		);
	}

	public function test_an_hour_with_no_values_yet_has_no_weather_and_one_with_some_has_what_it_has(): void {
		$answer = json_decode( $this->recorded( 'at-sea-2026-06-21' ), true );
		foreach ( array_keys( $answer['hourly'] ) as $variable ) {
			if ( 'time' !== $variable ) {
				$answer['hourly'][ $variable ][12] = null;
			}
		}
		$answer['hourly']['pressure_msl'][20] = null;
		$answer['hourly']['weather_code'][23] = null;
		$series                               = Weather_Source::read( (string) json_encode( $answer ), 1 )[0]; // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- No WordPress here.

		$this->assertNull( Weather_Source::at_hour( $series, $this->utc( '2026-06-21 12:00' ) ), 'Not answered yet.' );
		$this->assertNull( Weather_Source::at_hour( $series, $this->utc( '2026-06-22 12:00' ) ), 'Not in the answer.' );
		$this->assertSame(
			array(
				'air_temperature' => 15.0,
				'wind_speed'      => 31.5,
				'wind_direction'  => 353.0,
				'pressure'        => 1017.9,
			),
			Weather_Source::at_hour( $series, $this->utc( '2026-06-21 23:00' ) ),
			'No sky with no code, and no trend with no pressure 3 hours before.'
		);
	}

	public function test_an_answer_that_isnt_open_meteos_weather_for_the_places_asked_reads_as_none(): void {
		$recorded = $this->recorded( 'at-sea-2026-06-21' );

		$this->assertNull( Weather_Source::read( '{"error":true,"reason":"End-date must be larger or equals than start-date"}', 1 ) );
		$this->assertNull( Weather_Source::read( '<html>Bad gateway</html>', 1 ) );
		$this->assertNull( Weather_Source::read( $recorded, 2 ), 'One place for two.' );
		$this->assertNull( Weather_Source::read( $this->recorded( 'two-at-sea-2026-06-20-to-21' ), 1 ), 'Two places for one.' );
		$this->assertNull( Weather_Source::read( str_replace( '"temperature_2m":[', '"temperature_2m":[1,', $recorded ), 1 ), 'Values out of step with the hours.' );
	}

	/**
	 * A moment in UTC, as a Unix time.
	 *
	 * @param string $moment Such as 2026-06-21 12:00.
	 */
	private function utc( string $moment ): int {
		return ( new DateTimeImmutable( $moment, new DateTimeZone( 'UTC' ) ) )->getTimestamp();
	}

	/**
	 * An address's query.
	 *
	 * @param string $address The address.
	 * @return array<string, string>
	 */
	private function query_of( string $address ): array {
		$this->assertStringStartsWith( 'https://archive-api.open-meteo.com/v1/archive?', $address );
		parse_str( (string) parse_url( $address, PHP_URL_QUERY ), $query ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- No WordPress here.

		return $query;
	}

	/**
	 * A recorded answer.
	 *
	 * @param string $name Its name in tests/support/open-meteo/.
	 */
	private function recorded( string $name ): string {
		return (string) file_get_contents( dirname( __DIR__ ) . "/support/open-meteo/{$name}.json" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- No WordPress here.
	}
}
