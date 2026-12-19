<?php
/**
 * The live check of Open-Meteo's Historical Weather API: asked as creel asks it, its answer must
 * still have the shape creel reads, and the units the recorded answers the tests fake it with have
 * (tests/support/open-meteo/). The places are made up, out at sea off Oregon, on a day long past.
 * CI runs it every Monday, with `composer test:live`.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Weather;
use Creel\Weather_Source;
use PHPUnit\Framework\TestCase;

/**
 * Tests that Open-Meteo still answers creel's call with the weather creel reads.
 */
final class Open_Meteo_Test extends TestCase {

	/**
	 * The places, as creel sends them.
	 */
	private const PLACES = array( array( '45.00', '-125.00' ), array( '44.50', '-125.50' ) );

	public function test_a_call_for_two_places_still_answers_with_the_weather_creel_reads_in_the_units_it_expects(): void {
		$hour   = ( new DateTimeImmutable( '2026-06-21 12:00', new DateTimeZone( 'UTC' ) ) )->getTimestamp();
		$body   = $this->fetch( Weather_Source::address( self::PLACES, array( $hour ) ) );
		$answer = Weather_Source::read( $body, count( self::PLACES ) );

		$this->assertNotNull( $answer, 'Open-Meteo\'s answer no longer has the shape Weather_Source::read() reads: ' . substr( $body, 0, 500 ) );
		foreach ( $answer as $place => $series ) {
			$found = Weather_Source::at_hour( $series, $hour );
			$this->assertIsArray( $found, "Place {$place} has no weather for the hour." );
			$this->assertSame( array( 'sky', 'air_temperature', 'wind_speed', 'wind_direction', 'pressure', 'pressure_trend' ), array_keys( $found ), "Place {$place} lacks some of the weather." );
			$this->assertContains( $found['sky'], Weather::SKIES );
			$this->assertGreaterThan( -60, $found['air_temperature'] );
			$this->assertLessThan( 60, $found['air_temperature'], 'In °C.' );
			$this->assertGreaterThanOrEqual( 0, $found['wind_speed'] );
			$this->assertLessThan( 400, $found['wind_speed'] );
			$this->assertGreaterThanOrEqual( 0, $found['wind_direction'] );
			$this->assertLessThanOrEqual( 360, $found['wind_direction'] );
			$this->assertGreaterThan( 850, $found['pressure'], 'In hPa.' );
			$this->assertLessThan( 1100, $found['pressure'] );
		}

		$recorded = json_decode( (string) file_get_contents( dirname( __DIR__ ) . '/support/open-meteo/at-sea-2026-06-21.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- No WordPress here.
		foreach ( json_decode( $body, true ) as $place => $live ) {
			$this->assertSame( $recorded['hourly_units'], $live['hourly_units'] ?? null, "Place {$place}'s units differ from the recorded answer's: record a new one." );
		}
	}

	/**
	 * Fetches an answer. Open-Meteo not answering at all skips the test, as the next week's run tries
	 * again; any answer is returned to be read, errors too.
	 *
	 * @param string $url The address.
	 * @return string The answer.
	 */
	private function fetch( string $url ): string {
		$context = stream_context_create(
			array(
				'http' => array(
					'user_agent'    => 'creel',
					'timeout'       => 30,
					'ignore_errors' => true,
				),
			)
		);
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- No WordPress here.
		$body = @file_get_contents( $url, false, $context ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- The answer is checked below.
		// PHP sets $http_response_header to the answer's headers, empty when there was none.
		if ( empty( $http_response_header ) || false === $body ) {
			$this->markTestSkipped( 'Open-Meteo didn\'t answer ' . $url . '.' );
		}

		return $body;
	}
}
