<?php
/**
 * Gauge_Source class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * Where creel finds the water conditions at a gauge: the USGS Water Data APIs' OGC API, never the
 * old WaterServices, which ends on 2027-02-22 (decided in #100). It's asked, through WordPress's
 * HTTP API, with the api.data.gov key from Settings › creel if there is one, for two things:
 * - the gauges near a location's catches, for the location's screen to pick one from: it's sent
 *   only a box around the catches, out to a tenth of a degree, never a position;
 * - a gauge's discharge (00060), gage height (00065) and water temperature (00010), the catches'
 *   flow, level and water temperature, from an hour before the first catch asked for to an hour
 *   after the last. Each catch's are the readings nearest its moment, within an hour.
 *
 * Its answers are GeoJSON, with readings in ft³/s, ft and °C, which creel keeps in metric. Recent
 * readings may be provisional. Only Conditions_Queue asks for readings and only Location_Routes
 * for gauges, never a page view or a save.
 */
final class Gauge_Source {

	/**
	 * The API's host.
	 */
	public const HOST = 'api.waterdata.usgs.gov';

	/**
	 * The address its water conditions are credited to wherever they're shown.
	 */
	public const CREDIT = 'https://www.usgs.gov/';

	/**
	 * Where a free api.data.gov key for the API is got.
	 */
	public const KEY_SIGNUP = 'https://api.waterdata.usgs.gov/signup/';

	/**
	 * The USGS's policies and notices, its data's terms.
	 */
	public const TERMS = 'https://www.usgs.gov/policies-and-notices';

	/**
	 * The API's collections.
	 */
	private const COLLECTIONS = 'https://' . self::HOST . '/ogcapi/v1/collections/';

	/**
	 * The parameters asked for, by their codes, and the conditions they are.
	 */
	private const PARAMETERS = array(
		'00060' => Conditions::FLOW,
		'00065' => Conditions::LEVEL,
		'00010' => Conditions::WATER_TEMPERATURE,
	);

	/**
	 * The units readings come in, and what turns each into metric: m³/s, m and °C.
	 */
	private const TO_METRIC = array(
		'ft^3/s' => 0.028316846592,
		'ft'     => 0.3048,
		'degC'   => 1.0,
	);

	/**
	 * How far from a catch's moment a reading may be, in seconds: an hour.
	 */
	private const WITHIN = 3600;

	/**
	 * How far past the catches the box around them reaches, in degrees, and the grid its edges are
	 * moved out to.
	 */
	private const BOX_REACH = 0.2;
	private const BOX_GRID  = 10;

	/**
	 * How many gauges, nearest first, the location's screen lists at most.
	 */
	private const MOST_GAUGES = 50;

	/**
	 * How long creel waits for an answer, in seconds.
	 */
	private const TIMEOUT = 15;

	/**
	 * The box around some positions that the gauges are looked for in: a fifth of a degree past
	 * them each way, out to the next tenth of a degree, so none of them can be told from it closer
	 * than that.
	 *
	 * @param Position[] $positions The positions, at least one.
	 * @return array{string, string, string, string} Its west, south, east and north edges, in
	 *                                               degrees to 1 decimal, such as -125.3.
	 */
	public static function box( array $positions ): array {
		$latitudes  = array_map( static fn( Position $position ): float => $position->latitude, $positions );
		$longitudes = array_map( static fn( Position $position ): float => $position->longitude, $positions );
		// Adding 0 turns -0 into 0, so 0 is never sent with a minus sign.
		$edge = static fn( float $degrees, float $limit ): string => number_format( max( -$limit, min( $limit, $degrees ) ) + 0.0, 1, '.', '' );

		return array(
			$edge( floor( ( min( $longitudes ) - self::BOX_REACH ) * self::BOX_GRID ) / self::BOX_GRID, 180 ),
			$edge( floor( ( min( $latitudes ) - self::BOX_REACH ) * self::BOX_GRID ) / self::BOX_GRID, 90 ),
			$edge( ceil( ( max( $longitudes ) + self::BOX_REACH ) * self::BOX_GRID ) / self::BOX_GRID, 180 ),
			$edge( ceil( ( max( $latitudes ) + self::BOX_REACH ) * self::BOX_GRID ) / self::BOX_GRID, 90 ),
		);
	}

	/**
	 * The address asking for the gauges in a box that read flow or level continuously: their time
	 * series, each with its gauge's position.
	 *
	 * @param array{string, string, string, string} $box The box, as box() gives it.
	 */
	public static function series_address( array $box ): string {
		return self::address(
			'time-series-metadata',
			array(
				'bbox'                   => implode( ',', $box ),
				'parameter_code'         => '00060,00065',
				'computation_identifier' => 'Instantaneous',
				'properties'             => 'monitoring_location_id,begin,end',
				'limit'                  => 1000,
			)
		);
	}

	/**
	 * Reads the API's answer with some gauges' time series.
	 *
	 * @param string $body The answer.
	 * @return array<string, array{position: Position, begin: int|null, end: int|null}>|null Each
	 *         gauge, by its ID: its position, and when its first series began and its last ended,
	 *         as Unix times, or null where none says; or null if the answer isn't that.
	 */
	public static function read_series( string $body ): ?array {
		$features = self::features( $body );
		if ( null === $features ) {
			return null;
		}

		$gauges = array();
		foreach ( $features as $feature ) {
			$id          = $feature['properties']['monitoring_location_id'] ?? null;
			$coordinates = $feature['geometry']['coordinates'] ?? null;
			if ( ! is_string( $id ) || ! is_array( $coordinates ) || ! is_numeric( $coordinates[0] ?? null ) || ! is_numeric( $coordinates[1] ?? null ) ) {
				return null;
			}
			$begin = self::moment( $feature['properties']['begin'] ?? null );
			$end   = self::moment( $feature['properties']['end'] ?? null );
			$was   = $gauges[ $id ] ?? null;

			$gauges[ $id ] = array(
				'position' => $was['position'] ?? new Position( (float) $coordinates[1], (float) $coordinates[0] ),
				'begin'    => null === $was ? $begin : self::earlier( $was['begin'], $begin ),
				'end'      => null === $was ? $end : self::later( $was['end'], $end ),
			);
		}

		return $gauges;
	}

	/**
	 * The gauges that read while some catches were caught, nearest them first: by the distance from
	 * each gauge to the nearest catch. A gauge whose readings ended before the first catch, began
	 * after the last, or that never read, is left out.
	 *
	 * @param array<string, array{position: Position, begin: int|null, end: int|null}> $gauges  As read_series() gives them.
	 * @param Position[]                                                               $catches The catches' positions.
	 * @param int|null                                                                 $first   When the first catch was caught, as a Unix time, or null if none is dated.
	 * @param int|null                                                                 $last    When the last was.
	 * @return string[] The gauges' IDs, at most MOST_GAUGES.
	 */
	public static function by_distance( array $gauges, array $catches, ?int $first, ?int $last ): array {
		$distances = array();
		foreach ( $gauges as $id => $gauge ) {
			if ( null === $gauge['end'] || ( null !== $first && $gauge['end'] < $first ) || ( null !== $last && null !== $gauge['begin'] && $gauge['begin'] > $last ) ) {
				continue;
			}
			$distances[ $id ] = min( array_map( static fn( Position $caught_at ): float => $gauge['position']->distance_to( $caught_at ), $catches ) );
		}
		asort( $distances );

		return array_slice( array_map( 'strval', array_keys( $distances ) ), 0, self::MOST_GAUGES );
	}

	/**
	 * The address asking for some gauges' names.
	 *
	 * @param string[] $ids The gauges' IDs.
	 */
	public static function names_address( array $ids ): string {
		return self::address(
			'monitoring-locations',
			array(
				'id'         => implode( ',', $ids ),
				'properties' => 'monitoring_location_name',
				'limit'      => count( $ids ),
			)
		);
	}

	/**
	 * Reads the API's answer with some gauges' names.
	 *
	 * @param string $body The answer.
	 * @return array<string, string>|null Each gauge's name, by its ID, or null if the answer isn't
	 *                                    that.
	 */
	public static function read_names( string $body ): ?array {
		$features = self::features( $body );
		if ( null === $features ) {
			return null;
		}

		$names = array();
		foreach ( $features as $feature ) {
			$id   = $feature['id'] ?? null;
			$name = $feature['properties']['monitoring_location_name'] ?? null;
			if ( ! is_string( $id ) || ! is_string( $name ) ) {
				return null;
			}
			$names[ $id ] = $name;
		}

		return $names;
	}

	/**
	 * Asks the API for the gauges near some catches that read while they were caught (see
	 * by_distance()), with their names.
	 *
	 * @param Position[] $catches The catches' positions, at least one.
	 * @param int|null   $first   When the first catch was caught, as a Unix time, or null if none is dated.
	 * @param int|null   $last    When the last was.
	 * @return array<int, array{id: string, name: string}>|\WP_Error The gauges, nearest first, or
	 *                                                               why the API didn't answer with
	 *                                                               them.
	 */
	public static function gauges_near( array $catches, ?int $first, ?int $last ): array|\WP_Error {
		$answer = self::get( self::series_address( self::box( $catches ) ) );
		$series = is_string( $answer ) ? self::read_series( $answer ) : null;
		if ( null === $series ) {
			return self::refusal( $answer );
		}
		$ids = self::by_distance( $series, $catches, $first, $last );
		if ( ! $ids ) {
			return array();
		}

		$answer = self::get( self::names_address( $ids ) );
		$names  = is_string( $answer ) ? self::read_names( $answer ) : null;
		if ( null === $names ) {
			return self::refusal( $answer );
		}

		return array_map(
			static fn( string $id ): array => array(
				'id'   => $id,
				'name' => $names[ $id ] ?? $id,
			),
			$ids
		);
	}

	/**
	 * The address asking for a gauge's flow, level and water temperature from an hour before the
	 * first of some moments to an hour after the last.
	 *
	 * @param string $gauge   The gauge's ID, such as USGS-01646500.
	 * @param int[]  $moments The catches' moments, as Unix times.
	 */
	public static function readings_address( string $gauge, array $moments ): string {
		return self::address(
			'continuous',
			array(
				'monitoring_location_id' => $gauge,
				'parameter_code'         => implode( ',', array_keys( self::PARAMETERS ) ),
				'datetime'               => gmdate( 'Y-m-d\TH:i:s\Z', min( $moments ) - self::WITHIN ) . '/' . gmdate( 'Y-m-d\TH:i:s\Z', max( $moments ) + self::WITHIN ),
				'skipGeometry'           => 'true',
				'properties'             => 'parameter_code,time,value,unit_of_measure',
				// A day's readings every minute, of each parameter, fit in one answer.
				'limit'                  => 10000,
			)
		);
	}

	/**
	 * Reads the API's answer with a gauge's readings.
	 *
	 * @param string $body The answer.
	 * @return array<string, array<int, float>>|null Each condition's readings in metric, by their
	 *                                               moments as Unix times: none for a condition
	 *                                               with none, a reading with no value or in a unit
	 *                                               creel doesn't know. Null if the answer isn't
	 *                                               that.
	 */
	public static function read_readings( string $body ): ?array {
		$features = self::features( $body );
		if ( null === $features ) {
			return null;
		}

		$readings = array();
		foreach ( $features as $feature ) {
			$properties = $feature['properties'] ?? null;
			if ( ! is_array( $properties ) || ! array_key_exists( 'value', $properties ) || ! is_string( $properties['parameter_code'] ?? null ) ) {
				return null;
			}
			$condition = self::PARAMETERS[ $properties['parameter_code'] ] ?? null;
			$moment    = self::moment( $properties['time'] ?? null );
			$to_metric = self::TO_METRIC[ $properties['unit_of_measure'] ?? '' ] ?? null;
			if ( null !== $condition && null !== $moment && null !== $to_metric && is_numeric( $properties['value'] ) ) {
				$readings[ $condition ][ $moment ] = (float) $properties['value'] * $to_metric;
			}
		}

		return $readings;
	}

	/**
	 * Asks the API for a gauge's readings around some catches' moments.
	 *
	 * @param string $gauge   The gauge's ID.
	 * @param int[]  $moments The catches' moments, as Unix times.
	 * @return array<string, array<int, float>>|null The readings, as read_readings() gives them, or
	 *                                               null if it didn't answer with them.
	 */
	public static function readings( string $gauge, array $moments ): ?array {
		$answer = self::get( self::readings_address( $gauge, $moments ) );

		return is_string( $answer ) ? self::read_readings( $answer ) : null;
	}

	/**
	 * The water conditions at a catch's moment: each condition's reading nearest it, within an hour,
	 * the earlier of two as near. A condition with none that near is left out.
	 *
	 * @param array<string, array<int, float>> $readings As read_readings() gives them.
	 * @param int                              $moment   The catch's moment, as a Unix time.
	 * @return array<string, float> The conditions found, by condition (see Conditions), in metric.
	 */
	public static function at_moment( array $readings, int $moment ): array {
		$found = array();
		foreach ( $readings as $condition => $series ) {
			ksort( $series );
			$nearest = null;
			foreach ( $series as $at => $value ) {
				$away = abs( $at - $moment );
				if ( $away <= self::WITHIN && ( null === $nearest || $away < $nearest ) ) {
					$nearest             = $away;
					$found[ $condition ] = $value;
				}
			}
		}

		return $found;
	}

	/**
	 * An address of the API's: a collection's items, as JSON.
	 *
	 * @param string               $collection The collection, such as continuous.
	 * @param array<string, mixed> $query      What's asked.
	 */
	private static function address( string $collection, array $query ): string {
		return self::COLLECTIONS . $collection . '/items?' . http_build_query( array( 'f' => 'json' ) + $query, '', '&', PHP_QUERY_RFC3986 );
	}

	/**
	 * The features of an answer of the API's.
	 *
	 * @param string $body The answer.
	 * @return array<int, array<string, mixed>>|null The features, or null if it isn't a collection
	 *                                               of them.
	 */
	private static function features( string $body ): ?array {
		$answer   = json_decode( $body, true );
		$features = is_array( $answer ) && 'FeatureCollection' === ( $answer['type'] ?? null ) ? ( $answer['features'] ?? null ) : null;
		if ( ! is_array( $features ) || ! array_is_list( $features ) || array_filter( $features, static fn( mixed $feature ): bool => ! is_array( $feature ) ) ) {
			return null;
		}

		return $features;
	}

	/**
	 * A moment as the API writes it, such as 2026-06-21T12:00:00+00:00.
	 *
	 * @param mixed $written It, or null for none.
	 * @return int|null It, as a Unix time, or null if it isn't one.
	 */
	private static function moment( mixed $written ): ?int {
		$moment = is_string( $written ) ? \DateTimeImmutable::createFromFormat( \DATE_ATOM, $written ) : false;

		return false === $moment ? null : $moment->getTimestamp();
	}

	/**
	 * The earlier of two moments, where null is unknown.
	 *
	 * @param int|null $one   One moment.
	 * @param int|null $other The other.
	 */
	private static function earlier( ?int $one, ?int $other ): ?int {
		return null === $one || null === $other ? $one ?? $other : min( $one, $other );
	}

	/**
	 * The later of two moments, where null is unknown.
	 *
	 * @param int|null $one   One moment.
	 * @param int|null $other The other.
	 */
	private static function later( ?int $one, ?int $other ): ?int {
		return null === $one || null === $other ? $one ?? $other : max( $one, $other );
	}

	/**
	 * Asks the API, with the api.data.gov key from Settings › creel if there is one, in a header so
	 * it's kept out of addresses.
	 *
	 * @param string $url The address.
	 * @return string|int The answer, or the HTTP status it came with if not 200: 0 for none.
	 */
	private static function get( string $url ): string|int {
		$key      = Settings::api_data_gov_key();
		$response = wp_remote_get(
			$url,
			array(
				'timeout'    => self::TIMEOUT,
				// WordPress's own user agent names the site.
				'user-agent' => 'creel',
				'headers'    => '' === $key ? array() : array( 'X-Api-Key' => $key ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return 0;
		}
		$status = (int) wp_remote_retrieve_response_code( $response );

		return 200 === $status ? wp_remote_retrieve_body( $response ) : $status;
	}

	/**
	 * Why the API didn't answer with gauges.
	 *
	 * @param string|int $answer Its answer, or the HTTP status it came with.
	 */
	private static function refusal( string|int $answer ): \WP_Error {
		return match ( $answer ) {
			403     => new \WP_Error( 'creel_gauges_key_refused', __( 'USGS refused the api.data.gov key in Settings › creel. Check it, or empty the field to ask without one.', 'creel' ), array( 'status' => 502 ) ),
			429     => new \WP_Error( 'creel_gauges_too_many', __( 'USGS answers only so many requests an hour, and this site has asked them all. Try again in an hour, or add a free api.data.gov key in Settings › creel.', 'creel' ), array( 'status' => 502 ) ),
			default => new \WP_Error( 'creel_gauges_no_answer', __( 'USGS didn\'t answer with the gauges. Try again later.', 'creel' ), array( 'status' => 502 ) ),
		};
	}
}
