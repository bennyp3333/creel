<?php
/**
 * Tests for reading the weather: the sky from a weather code, the pressure's trend and the wind's
 * compass point.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Weather;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * A weather service gives the sky as a WMO weather code, as Open-Meteo documents them
 * (open-meteo.com/en/docs, "WMO Weather interpretation codes"), which creel reads as one of its
 * seven skies. The pressure's trend is its change over the 3 hours before, as the US National
 * Weather Service reads a pressure tendency: steady when it changed by under 1 hPa.
 */
final class Weather_Test extends TestCase {

	/**
	 * Each code Open-Meteo documents, and the sky creel reads it as.
	 *
	 * @return array<string, array{int, string}> The code, then the sky.
	 */
	public static function codes(): array {
		$skies = array(
			'sunny'         => array( 0, 1 ),
			'partly-cloudy' => array( 2 ),
			'overcast'      => array( 3 ),
			'fog'           => array( 45, 48 ),
			'rain'          => array( 51, 53, 55, 56, 57, 61, 63, 65, 66, 67, 80, 81, 82 ),
			'snow'          => array( 71, 73, 75, 77, 85, 86 ),
			'thunderstorm'  => array( 95, 96, 99 ),
		);
		$cases = array();
		foreach ( $skies as $sky => $codes ) {
			foreach ( $codes as $code ) {
				$cases[ "code {$code}" ] = array( $code, $sky );
			}
		}

		return $cases;
	}

	/**
	 * A weather code reads as its sky.
	 *
	 * @dataProvider codes
	 *
	 * @param int    $code The WMO weather code.
	 * @param string $sky  The sky.
	 */
	public function test_a_weather_code_reads_as_its_sky( int $code, string $sky ): void {
		$this->assertSame( $sky, Weather::sky( $code ) );
	}

	public function test_a_code_open_meteo_doesnt_document_is_no_sky(): void {
		foreach ( array( -1, 4, 50, 100 ) as $code ) {
			$this->assertNull( Weather::sky( $code ), "Code {$code}." );
		}
	}

	public function test_the_skies_are_seven_in_their_order_from_clear_to_stormy(): void {
		$this->assertSame( array( 'sunny', 'partly-cloudy', 'overcast', 'fog', 'rain', 'snow', 'thunderstorm' ), Weather::SKIES );
	}

	public function test_a_sunny_sky_at_night_reads_clear_and_no_other_sky_changes(): void {
		$this->assertSame( 'clear', Weather::sky_shown( 'sunny', 'night' ) );
		foreach ( array( 'dawn', 'day', 'dusk', '' ) as $stage ) {
			$this->assertSame( 'sunny', Weather::sky_shown( 'sunny', $stage ), "At {$stage}." );
		}
		$this->assertSame( 'rain', Weather::sky_shown( 'rain', 'night' ) );
	}

	/**
	 * The pressure 3 hours before and at the catch's hour, in hPa, and its trend.
	 *
	 * @return array<string, array{float, float, string}>
	 */
	public static function pressures(): array {
		return array(
			'no change'               => array( 1018.8, 1018.8, 'steady' ),
			'up a little'             => array( 1018.8, 1019.7, 'steady' ),
			'down a little'           => array( 1019.1, 1018.2, 'steady' ),
			'up by 1 hPa'             => array( 1012.4, 1013.4, 'rising' ),
			'down by 1 hPa'           => array( 1019.2, 1018.2, 'falling' ),
			'down by more'            => array( 1021.3, 1016.4, 'falling' ),
			'up by more'              => array( 1008.2, 1011.9, 'rising' ),
			'up by just under 1 hPa'  => array( 1000.05, 1001.0, 'steady' ),
			'down by just under 1hPa' => array( 1001.0, 1000.05, 'steady' ),
		);
	}

	/**
	 * The pressure's trend is steady under a change of 1 hPa, else rising or falling.
	 *
	 * @dataProvider pressures
	 *
	 * @param float  $then  The pressure 3 hours before.
	 * @param float  $now   The pressure at the catch's hour.
	 * @param string $trend Its trend.
	 */
	public function test_the_pressures_trend_is_steady_under_1_hpa_of_change_else_rising_or_falling( float $then, float $now, string $trend ): void {
		$this->assertSame( $trend, Weather::pressure_trend( $then, $now ) );
	}

	/**
	 * Where the wind comes from, in degrees, and its compass point.
	 *
	 * @return array<string, array{float, string}>
	 */
	public static function directions(): array {
		return array(
			'north'                => array( 0, 'n' ),
			'just west of north'   => array( 353, 'n' ),
			'north-north-east'     => array( 22.4, 'n' ),
			'just past it'         => array( 22.5, 'ne' ),
			'east'                 => array( 90, 'e' ),
			'south-east'           => array( 140, 'se' ),
			'south'                => array( 181, 's' ),
			'south-west'           => array( 215, 'sw' ),
			'west'                 => array( 275, 'w' ),
			'north-west'           => array( 315, 'nw' ),
			'north-north-west'     => array( 337.4, 'nw' ),
			'round to north again' => array( 337.5, 'n' ),
			'a full turn'          => array( 360, 'n' ),
		);
	}

	/**
	 * The wind's direction reads as the nearest of 8 compass points.
	 *
	 * @dataProvider directions
	 *
	 * @param float  $degrees Where the wind comes from, clockwise from north.
	 * @param string $point   The compass point.
	 */
	public function test_the_winds_direction_reads_as_the_nearest_of_8_compass_points( float $degrees, string $point ): void {
		$this->assertSame( $point, Weather::compass_point( $degrees ) );
	}
}
