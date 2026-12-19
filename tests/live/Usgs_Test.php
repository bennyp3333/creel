<?php
/**
 * The live check of the USGS Water Data API: asked as creel asks it, its answers must still have
 * the shape creel reads, in the units it turns into metric (Gauge_Source). It asks without an
 * api.data.gov key, as a site without one does, around a made-up catch a week ago at 39° N, 77° W,
 * by Washington, DC, where gauges are thick. CI runs it every Monday, with `composer test:live`.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Gauge_Source;
use Creel\Position;
use PHPUnit\Framework\TestCase;

/**
 * Tests that the USGS still answers creel's calls with the gauges and readings creel reads.
 */
final class Usgs_Test extends TestCase {

	/**
	 * The made-up catch's position.
	 */
	private const CATCH_AT = array( 39.0, -77.0 );

	/**
	 * The units creel knows, of flow, level and water temperature.
	 */
	private const UNITS = array( 'ft^3/s', 'ft', 'degC' );

	public function test_the_gauges_near_a_catch_and_a_gauges_readings_still_answer_as_creel_reads_them(): void {
		$moment  = intdiv( time() - 7 * 86400, 3600 ) * 3600;
		$catches = array( new Position( ...self::CATCH_AT ) );

		$body   = $this->fetch( Gauge_Source::series_address( Gauge_Source::box( $catches ) ) );
		$series = Gauge_Source::read_series( $body );
		$this->assertNotNull( $series, 'The gauges\' answer no longer has the shape Gauge_Source::read_series() reads: ' . substr( $body, 0, 500 ) );
		$gauges = Gauge_Source::by_distance( $series, $catches, $moment, $moment );
		$this->assertNotEmpty( $gauges, 'No gauge by Washington, DC reads flow or level any more.' );

		$body  = $this->fetch( Gauge_Source::names_address( $gauges ) );
		$names = Gauge_Source::read_names( $body );
		$this->assertNotNull( $names, 'The names\' answer no longer has the shape Gauge_Source::read_names() reads: ' . substr( $body, 0, 500 ) );
		$this->assertEqualsCanonicalizing( $gauges, array_keys( $names ), 'Each gauge has its name.' );

		// A gauge can be down for a while: one of the nearest few has readings a week ago.
		$found = array();
		foreach ( array_slice( $gauges, 0, 5 ) as $gauge ) {
			$body     = $this->fetch( Gauge_Source::readings_address( $gauge, array( $moment ) ) );
			$readings = Gauge_Source::read_readings( $body );
			$this->assertNotNull( $readings, 'The readings\' answer no longer has the shape Gauge_Source::read_readings() reads: ' . substr( $body, 0, 500 ) );
			$units = array_unique( array_map( static fn( array $feature ): string => (string) ( $feature['properties']['unit_of_measure'] ?? '' ), json_decode( $body, true )['features'] ) );
			$this->assertSame( array(), array_values( array_diff( $units, self::UNITS ) ), "{$gauge}'s readings are in units creel doesn't know." );
			$found = Gauge_Source::at_moment( $readings, $moment );
			if ( $found ) {
				break;
			}
		}

		$this->assertNotSame( array(), $found, 'None of the first few gauges has a reading within an hour of a week ago.' );
		if ( isset( $found['flow'] ) ) {
			$this->assertGreaterThanOrEqual( 0, $found['flow'] );
			$this->assertLessThan( 50000, $found['flow'], 'In m³/s.' );
		}
		if ( isset( $found['level'] ) ) {
			$this->assertGreaterThan( -30, $found['level'] );
			$this->assertLessThan( 100, $found['level'], 'In m.' );
		}
		if ( isset( $found['water_temperature'] ) ) {
			$this->assertGreaterThan( -5, $found['water_temperature'] );
			$this->assertLessThan( 45, $found['water_temperature'], 'In °C.' );
		}
	}

	/**
	 * Fetches an answer, as creel asks with no key. The USGS not answering at all, or turning the
	 * call away for asking too often, skips the test, as the next week's run tries again; any other
	 * answer is returned to be read, errors too.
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
			$this->markTestSkipped( 'The USGS didn\'t answer ' . $url . '.' );
		}
		if ( str_contains( $http_response_header[0], ' 429' ) ) {
			$this->markTestSkipped( 'The USGS turned the call away for asking too often: ' . $url . '.' );
		}

		return $body;
	}
}
