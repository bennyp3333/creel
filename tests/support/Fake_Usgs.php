<?php
/**
 * Fake_Usgs class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

/**
 * The USGS Water Data API, faked at WordPress's HTTP API (pre_http_request), so tests and sample
 * journals never reach it. It answers in the shape of the live API's answers (tests/live/), for
 * made-up gauges out at sea off Oregon (GAUGES):
 * - time-series-metadata, for a box: the series of the gauges in it;
 * - monitoring-locations, for some IDs: those gauges' names;
 * - continuous, for a gauge and a time: a reading every 15 minutes of its flow, level and, where
 *   it measures it, water temperature. Each day's readings count up from midnight UTC, one step a
 *   reading: flow from 1000 ft³/s by 1, level from 2.00 ft by 0.01, and water temperature from
 *   15.0 °C by 0.1. So at noon UTC, the 48th reading, a gauge reads 1048 ft³/s, 2.48 ft and 19.8 °C.
 *
 * It keeps each request it answers.
 */
final class Fake_Usgs {

	/**
	 * The made-up gauges, by ID: name, latitude and longitude, whether they measure water
	 * temperature, and when their readings began and ended (null for still reading).
	 */
	public const GAUGES = array(
		'USGS-99990001' => array( 'EXAMPLE RIVER NEAR MILLBROOK', 45.02, -125.03, true, '2007-10-01T05:00:00+00:00', null ),
		'USGS-99990002' => array( 'EXAMPLE CREEK AT STONY FORD', 44.9, -124.95, false, '2012-10-01T05:00:00+00:00', null ),
		'USGS-99990003' => array( 'EXAMPLE RIVER BELOW THE OLD DAM', 45.01, -125.0, false, '1961-08-26T04:00:00+00:00', '1968-09-10T04:00:00+00:00' ),
	);

	/**
	 * Each request it was sent: its collection, query and the api.data.gov key it carried (null
	 * for none).
	 *
	 * @var array<int, array{collection: string, query: array<string, string>, key: string|null}>
	 */
	public array $calls = array();

	/**
	 * How it answers: with readings, with none (as for a moment too recent), with 403 (as for a
	 * key it doesn't know), or not at all (as when it's down).
	 *
	 * @var string
	 */
	private string $answers = 'readings';

	/**
	 * Starts answering the USGS's requests.
	 */
	public function __construct() {
		add_filter( 'pre_http_request', array( $this, 'answer' ), 10, 3 );
	}

	/**
	 * Stops answering them.
	 */
	public function stop(): void {
		remove_filter( 'pre_http_request', array( $this, 'answer' ) );
	}

	/**
	 * Answers with readings from now on.
	 */
	public function answers(): void {
		$this->answers = 'readings';
	}

	/**
	 * Answers with no readings from now on, as for a moment the gauge hasn't sent its readings for
	 * yet.
	 */
	public function has_no_readings(): void {
		$this->answers = 'no readings';
	}

	/**
	 * Refuses the key from now on, as api.data.gov does a key it doesn't know.
	 */
	public function refuses_the_key(): void {
		$this->answers = 'refused';
	}

	/**
	 * Doesn't answer from now on: each request times out.
	 */
	public function is_down(): void {
		$this->answers = 'down';
	}

	/**
	 * A gauge's water at a moment, as Gauge_Source keeps them: in metric.
	 *
	 * @param string $gauge  The gauge's ID.
	 * @param string $moment A moment on the quarter hour, in UTC, such as 2026-06-21 12:00.
	 * @return array<string, float>
	 */
	public static function water_at( string $gauge, string $moment ): array {
		$step  = (int) ( ( strtotime( $moment . ' UTC' ) % DAY_IN_SECONDS ) / ( 15 * MINUTE_IN_SECONDS ) );
		$water = array(
			'flow'  => ( 1000 + $step ) * 0.028316846592,
			'level' => ( 2 + $step / 100 ) * 0.3048,
		);
		if ( self::GAUGES[ $gauge ][3] ) {
			$water['water_temperature'] = 15 + $step / 10;
		}

		return $water;
	}

	/**
	 * Answers a request to the USGS Water Data API. Hooked to pre_http_request.
	 *
	 * @param mixed                $pre  What answers the request so far: false to send it.
	 * @param array<string, mixed> $args The request's arguments.
	 * @param string               $url  Its address.
	 * @return mixed The answer, or what answered it so far for a request elsewhere.
	 */
	public function answer( mixed $pre, array $args, string $url ): mixed {
		if ( 'api.waterdata.usgs.gov' !== wp_parse_url( $url, PHP_URL_HOST ) ) {
			return $pre;
		}
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		$collection    = (string) preg_replace( '@^/ogcapi/v1/collections/([^/]+)/items$@', '$1', (string) wp_parse_url( $url, PHP_URL_PATH ) );
		$this->calls[] = array(
			'collection' => $collection,
			'query'      => $query,
			'key'        => $args['headers']['X-Api-Key'] ?? null,
		);
		if ( 'down' === $this->answers ) {
			return new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out after 15001 milliseconds with 0 bytes received' );
		}
		if ( 'refused' === $this->answers ) {
			return $this->response( 403, '{"error":{"code":"API_KEY_INVALID","message":"An invalid api_key was supplied. Get one at https://api.waterdata.usgs.gov/signup/"}}' );
		}

		$features = match ( $collection ) {
			'time-series-metadata' => $this->series( $query ),
			'monitoring-locations' => $this->names( $query ),
			'continuous'           => 'no readings' === $this->answers ? array() : $this->readings( $query ),
			default                => null,
		};
		if ( null === $features ) {
			return $this->response( 404, '{"code":"NotFound","description":"Collection not found"}' );
		}

		return $this->response(
			200,
			(string) wp_json_encode(
				array(
					'type'           => 'FeatureCollection',
					'features'       => $features,
					'numberReturned' => count( $features ),
					'links'          => array(),
					'timeStamp'      => gmdate( 'Y-m-d\TH:i:s.000000\Z' ),
				)
			)
		);
	}

	/**
	 * The flow and level series of the gauges in a box.
	 *
	 * @param array<string, string> $query The request's query.
	 * @return array<int, array<string, mixed>>
	 */
	private function series( array $query ): array {
		list( $west, $south, $east, $north ) = array_map( 'floatval', explode( ',', $query['bbox'] ) );

		$features = array();
		foreach ( self::GAUGES as $id => list( , $latitude, $longitude, , $begin, $end ) ) {
			if ( $latitude < $south || $latitude > $north || $longitude < $west || $longitude > $east ) {
				continue;
			}
			foreach ( array( '00060', '00065' ) as $parameter ) {
				$features[] = array(
					'type'       => 'Feature',
					'properties' => array(
						'monitoring_location_id' => $id,
						'begin'                  => $begin,
						'end'                    => $end ?? gmdate( 'Y-m-d\TH:i:00+00:00' ),
					),
					'id'         => md5( $id . $parameter ),
					'geometry'   => array(
						'type'        => 'Point',
						'coordinates' => array( $longitude, $latitude ),
					),
				);
			}
		}

		return $features;
	}

	/**
	 * Some gauges' names.
	 *
	 * @param array<string, string> $query The request's query.
	 * @return array<int, array<string, mixed>>
	 */
	private function names( array $query ): array {
		$features = array();
		foreach ( array_intersect_key( self::GAUGES, array_flip( explode( ',', $query['id'] ) ) ) as $id => list( $name, $latitude, $longitude ) ) {
			$features[] = array(
				'type'       => 'Feature',
				'properties' => array( 'monitoring_location_name' => $name ),
				'id'         => $id,
				'geometry'   => array(
					'type'        => 'Point',
					'coordinates' => array( $longitude, $latitude ),
				),
			);
		}

		return $features;
	}

	/**
	 * A gauge's readings over a time, every 15 minutes.
	 *
	 * @param array<string, string> $query The request's query.
	 * @return array<int, array<string, mixed>>
	 */
	private function readings( array $query ): array {
		$gauge = self::GAUGES[ $query['monitoring_location_id'] ] ?? null;
		if ( ! $gauge ) {
			return array();
		}
		list( $from, $to ) = array_map( 'strtotime', explode( '/', $query['datetime'] ) );
		$quarter           = 15 * MINUTE_IN_SECONDS;

		$features = array();
		foreach ( array( '00060', '00065', '00010' ) as $parameter ) {
			if ( '00010' === $parameter && ! $gauge[3] ) {
				continue;
			}
			for ( $at = (int) ceil( $from / $quarter ) * $quarter; $at <= $to; $at += $quarter ) {
				$step       = intdiv( $at % DAY_IN_SECONDS, $quarter );
				$features[] = array(
					'type'       => 'Feature',
					'properties' => array(
						'parameter_code'  => $parameter,
						'time'            => gmdate( 'Y-m-d\TH:i:s+00:00', $at ),
						'value'           => match ( $parameter ) {
							'00060' => (string) ( 1000 + $step ),
							'00065' => number_format( 2 + $step / 100, 2, '.', '' ),
							'00010' => number_format( 15 + $step / 10, 1, '.', '' ),
						},
						'unit_of_measure' => array(
							'00060' => 'ft^3/s',
							'00065' => 'ft',
							'00010' => 'degC',
						)[ $parameter ],
					),
					'id'         => md5( $query['monitoring_location_id'] . $parameter . $at ),
					'geometry'   => null,
				);
			}
		}

		return $features;
	}

	/**
	 * An answer, as WordPress's HTTP API gives it.
	 *
	 * @param int    $code Its HTTP status.
	 * @param string $body Its body.
	 * @return array<string, mixed>
	 */
	private function response( int $code, string $body ): array {
		return array(
			'headers'  => array( 'content-type' => 'application/json; charset=utf-8' ),
			'body'     => $body,
			'response' => array(
				'code'    => $code,
				'message' => get_status_header_desc( $code ),
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}
}
