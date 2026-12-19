<?php
/**
 * Tests for asking the USGS Water Data API for gauges and their readings, and reading its answers.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Gauge_Source;
use Creel\Position;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * creel finds the gauges near a location's catches by sending the USGS's OGC API only a box around
 * them, and reads a gauge's flow (00060), level (00065) and water temperature (00010) nearest a
 * catch's moment, within an hour. The answers are in the shape of the live ones, for made-up gauges
 * out at sea off Oregon.
 */
final class Gauge_Source_Test extends TestCase {

	public function test_the_box_around_some_catches_reaches_a_fifth_of_a_degree_past_them_out_to_a_tenth_of_a_degree(): void {
		$this->assertSame(
			array( '-125.3', '44.8', '-124.8', '45.3' ),
			Gauge_Source::box( array( new Position( 45.0012345, -125.0012345 ) ) ),
			'West, south, east, north: the catch\'s position can\'t be told from it closer than a tenth of a degree.'
		);
		$this->assertSame(
			array( '-125.8', '44.2', '-124.8', '45.3' ),
			Gauge_Source::box( array( new Position( 45.0012345, -125.0012345 ), new Position( 44.4951234, -125.5048765 ) ) )
		);
		$this->assertSame( array( '-0.5', '0.0', '0.0', '0.5' ), Gauge_Source::box( array( new Position( 0.25, -0.25 ) ) ), 'No minus sign on nothing.' );
		$this->assertSame( array( '-180.0', '89.7', '-179.7', '90.0' ), Gauge_Source::box( array( new Position( 89.95, -179.95 ) ) ), 'Never past the poles or the date line.' );
	}

	public function test_it_asks_for_the_gauges_measuring_flow_or_level_continuously_in_the_box_and_nothing_else(): void {
		$this->assertSame(
			array(
				'f'                      => 'json',
				'bbox'                   => '-125.3,44.8,-124.8,45.3',
				'parameter_code'         => '00060,00065',
				'computation_identifier' => 'Instantaneous',
				'properties'             => 'monitoring_location_id,begin,end',
				'limit'                  => '1000',
			),
			$this->query_of( Gauge_Source::series_address( array( '-125.3', '44.8', '-124.8', '45.3' ) ), 'time-series-metadata' )
		);
	}

	public function test_each_gauge_in_the_box_has_its_position_and_when_its_readings_begin_and_end(): void {
		$series = Gauge_Source::read_series(
			$this->collection(
				$this->series( 'USGS-99990001', array( -125.03, 45.02 ), '2008-10-07T06:00:00+00:00', '2026-12-19T16:30:00+00:00' ),
				$this->series( 'USGS-99990001', array( -125.03, 45.02 ), '2007-10-01T05:00:00+00:00', '2026-12-18T10:00:00+00:00' ),
				$this->series( 'USGS-99990002', array( -124.9, 44.95 ), null, null ),
			)
		);

		$this->assertEquals(
			array(
				'USGS-99990001' => array(
					'position' => new Position( 45.02, -125.03 ),
					'begin'    => $this->utc( '2007-10-01 05:00' ),
					'end'      => $this->utc( '2026-12-19 16:30' ),
				),
				'USGS-99990002' => array(
					'position' => new Position( 44.95, -124.9 ),
					'begin'    => null,
					'end'      => null,
				),
			),
			$series,
			'A gauge\'s series together: the first begins, the last ends.'
		);
	}

	public function test_it_asks_for_the_gauges_names_by_their_ids(): void {
		$this->assertSame(
			array(
				'f'          => 'json',
				'id'         => 'USGS-99990001,USGS-99990002',
				'properties' => 'monitoring_location_name',
				'limit'      => '2',
			),
			$this->query_of( Gauge_Source::names_address( array( 'USGS-99990001', 'USGS-99990002' ) ), 'monitoring-locations' )
		);
	}

	public function test_each_gauge_named_has_its_name(): void {
		$this->assertSame(
			array(
				'USGS-99990001' => 'EXAMPLE RIVER NEAR MILLBROOK',
				'USGS-99990002' => 'EXAMPLE CREEK AT STONY FORD',
			),
			Gauge_Source::read_names(
				$this->collection(
					$this->location( 'USGS-99990001', 'EXAMPLE RIVER NEAR MILLBROOK' ),
					$this->location( 'USGS-99990002', 'EXAMPLE CREEK AT STONY FORD' ),
				)
			)
		);
	}

	public function test_the_gauges_near_some_catches_are_those_that_read_while_they_were_caught_nearest_first(): void {
		$catches = array( new Position( 45.0012345, -125.0012345 ), new Position( 44.4951234, -125.5048765 ) );
		$series  = array(
			'USGS-99990001' => array(
				'position' => new Position( 45.05, -125.1 ),
				'begin'    => $this->utc( '2007-10-01 05:00' ),
				'end'      => $this->utc( '2026-12-19 16:30' ),
			),
			// Nearest the second catch.
			'USGS-99990002' => array(
				'position' => new Position( 44.5, -125.5 ),
				'begin'    => null,
				'end'      => $this->utc( '2026-12-19 16:30' ),
			),
			'USGS-99990003' => array(
				'position' => new Position( 45.3, -125.3 ),
				'begin'    => $this->utc( '1961-08-26 04:00' ),
				'end'      => $this->utc( '1968-09-10 04:00' ),
			),
			'USGS-99990004' => array(
				'position' => new Position( 45.0, -125.0 ),
				'begin'    => null,
				'end'      => null,
			),
			'USGS-99990005' => array(
				'position' => new Position( 45.1, -125.0 ),
				'begin'    => $this->utc( '2026-07-01 00:00' ),
				'end'      => $this->utc( '2026-12-19 16:30' ),
			),
		);

		$this->assertSame(
			array( 'USGS-99990002', 'USGS-99990001' ),
			Gauge_Source::by_distance( $series, $catches, $this->utc( '2026-06-20 12:00' ), $this->utc( '2026-06-21 12:00' ) ),
			'Not one that stopped before them, never read, or began after them.'
		);
		$this->assertSame(
			array( 'USGS-99990002', 'USGS-99990001', 'USGS-99990005', 'USGS-99990003' ),
			Gauge_Source::by_distance( $series, $catches, null, null ),
			'With no dated catch, any gauge that ever read.'
		);
	}

	public function test_it_asks_for_a_gauges_flow_level_and_water_temperature_from_an_hour_before_the_first_catch_to_an_hour_after_the_last(): void {
		$this->assertSame(
			array(
				'f'                      => 'json',
				'monitoring_location_id' => 'USGS-99990001',
				'parameter_code'         => '00060,00065,00010',
				'datetime'               => '2026-06-21T11:10:00Z/2026-06-22T00:30:00Z',
				'skipGeometry'           => 'true',
				'properties'             => 'parameter_code,time,value,unit_of_measure',
				'limit'                  => '10000',
			),
			$this->query_of( Gauge_Source::readings_address( 'USGS-99990001', array( $this->utc( '2026-06-21 23:30' ), $this->utc( '2026-06-21 12:10' ) ) ), 'continuous' )
		);
	}

	public function test_the_readings_are_in_metric_by_condition_and_moment(): void {
		$readings = Gauge_Source::read_readings(
			$this->collection(
				$this->reading( '00060', '2026-06-21T12:00:00+00:00', '1048', 'ft^3/s' ),
				$this->reading( '00060', '2026-06-21T12:15:00+00:00', '1049', 'ft^3/s' ),
				$this->reading( '00065', '2026-06-21T12:00:00+00:00', '2.48', 'ft' ),
				$this->reading( '00010', '2026-06-21T12:00:00+00:00', '19.8', 'degC' ),
				// No value, or one in a unit creel doesn't know: none.
				$this->reading( '00010', '2026-06-21T12:15:00+00:00', null, 'degC' ),
				$this->reading( '00065', '2026-06-21T12:15:00+00:00', '0.76', 'furlongs' ),
			)
		);

		$this->assertEqualsWithDelta(
			array(
				'flow'              => array(
					$this->utc( '2026-06-21 12:00' ) => 29.676,
					$this->utc( '2026-06-21 12:15' ) => 29.704,
				),
				'level'             => array( $this->utc( '2026-06-21 12:00' ) => 0.756 ),
				'water_temperature' => array( $this->utc( '2026-06-21 12:00' ) => 19.8 ),
			),
			$readings,
			0.001,
			'Flow in m³/s, level in m, water temperature in °C.'
		);
	}

	public function test_an_answer_that_isnt_a_collection_of_readings_reads_as_none(): void {
		$this->assertNull( Gauge_Source::read_readings( 'Service Unavailable' ) );
		$this->assertNull( Gauge_Source::read_readings( '{"error":{"code":"API_KEY_INVALID"}}' ) );
		$this->assertNull( Gauge_Source::read_readings( '{"type":"FeatureCollection","features":[{"type":"Feature","properties":{"time":"2026-06-21T12:00:00+00:00"}}]}' ), 'A reading needs its parameter and value.' );
		$this->assertNull( Gauge_Source::read_series( '{"type":"FeatureCollection","features":[{"type":"Feature","properties":{"monitoring_location_id":"USGS-99990001"},"geometry":null}]}' ), 'A gauge needs its position.' );
		$this->assertNull( Gauge_Source::read_names( '[]' ) );
		$this->assertSame( array(), Gauge_Source::read_readings( $this->collection() ), 'A gauge with no readings then has none.' );
	}

	public function test_each_condition_is_the_reading_nearest_the_catchs_moment_within_an_hour(): void {
		$readings = array(
			'flow'              => array(
				$this->utc( '2026-06-21 12:00' ) => 29.6,
				$this->utc( '2026-06-21 12:15' ) => 29.7,
			),
			'level'             => array(
				$this->utc( '2026-06-21 10:00' ) => 0.8,
				$this->utc( '2026-06-21 13:15' ) => 0.7,
			),
			'water_temperature' => array( $this->utc( '2026-06-21 11:10' ) => 19.8 ),
		);

		$this->assertSame(
			array(
				'flow'              => 29.7,
				'water_temperature' => 19.8,
			),
			Gauge_Source::at_moment( $readings, $this->utc( '2026-06-21 12:10' ) ),
			'The level\'s readings are each over an hour away.'
		);
		$this->assertSame(
			array(
				'flow'              => 29.6,
				'water_temperature' => 19.8,
			),
			Gauge_Source::at_moment( $readings, $this->utc( '2026-06-21 12:07:30' ) ),
			'Halfway between two, the earlier.'
		);
		$this->assertSame( array( 'level' => 0.7 ), Gauge_Source::at_moment( $readings, $this->utc( '2026-06-21 14:15' ) ), 'An hour exactly is within it.' );
	}

	/**
	 * A moment in UTC.
	 *
	 * @param string $moment Such as 2026-06-21 12:00.
	 * @return int It, as a Unix time.
	 */
	private function utc( string $moment ): int {
		return ( new DateTimeImmutable( $moment, new DateTimeZone( 'UTC' ) ) )->getTimestamp();
	}

	/**
	 * The query of an address of the API's, which must ask the collection.
	 *
	 * @param string $address    The address.
	 * @param string $collection The collection it must ask, such as continuous.
	 * @return array<string, string>
	 */
	private function query_of( string $address, string $collection ): array {
		$this->assertStringStartsWith( "https://api.waterdata.usgs.gov/ogcapi/v1/collections/{$collection}/items?", $address );
		parse_str( (string) parse_url( $address, PHP_URL_QUERY ), $query ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- No WordPress here.

		return $query;
	}

	/**
	 * An answer of the API's: a collection of features, as it sends them.
	 *
	 * @param array<string, mixed> ...$features The features.
	 */
	private function collection( array ...$features ): string {
		return (string) json_encode( // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- No WordPress here.
			array(
				'type'           => 'FeatureCollection',
				'features'       => $features,
				'numberReturned' => count( $features ),
				'links'          => array(),
				'timeStamp'      => '2026-12-19T21:48:07.789656Z',
			)
		);
	}

	/**
	 * A gauge's time series, as the time-series-metadata collection sends it.
	 *
	 * @param string             $id    The gauge's ID.
	 * @param array{float,float} $at    Its longitude and latitude.
	 * @param string|null        $begin When its readings begin, or null.
	 * @param string|null        $end   When they end, or null.
	 * @return array<string, mixed>
	 */
	private function series( string $id, array $at, ?string $begin, ?string $end ): array {
		return array(
			'type'       => 'Feature',
			'properties' => array(
				'monitoring_location_id' => $id,
				'begin'                  => $begin,
				'end'                    => $end,
			),
			'id'         => md5( $id . $begin ),
			'geometry'   => array(
				'type'        => 'Point',
				'coordinates' => $at,
			),
		);
	}

	/**
	 * A gauge, as the monitoring-locations collection sends it.
	 *
	 * @param string $id   Its ID.
	 * @param string $name Its name.
	 * @return array<string, mixed>
	 */
	private function location( string $id, string $name ): array {
		return array(
			'type'       => 'Feature',
			'properties' => array( 'monitoring_location_name' => $name ),
			'id'         => $id,
			'geometry'   => array(
				'type'        => 'Point',
				'coordinates' => array( -125.0, 45.0 ),
			),
		);
	}

	/**
	 * A reading, as the continuous collection sends it.
	 *
	 * @param string      $parameter Its parameter code, such as 00060.
	 * @param string      $time      When, as the API writes it.
	 * @param string|null $value     Its value, as the API writes it, or null for none.
	 * @param string      $unit      Its unit, such as ft^3/s.
	 * @return array<string, mixed>
	 */
	private function reading( string $parameter, string $time, ?string $value, string $unit ): array {
		return array(
			'type'       => 'Feature',
			'properties' => array(
				'parameter_code'  => $parameter,
				'time'            => $time,
				'value'           => $value,
				'unit_of_measure' => $unit,
			),
			'id'         => md5( $parameter . $time ),
			'geometry'   => null,
		);
	}
}
