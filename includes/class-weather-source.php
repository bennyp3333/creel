<?php
/**
 * Weather_Source class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * Where creel finds a catch's weather: Open-Meteo's Historical Weather API, in its default "best
 * match" of weather models (decided in #100). It's asked, through WordPress's HTTP API, for each
 * hour of the days holding the catch's hour and the 3 hours before, at the catch's position rounded
 * to 2 decimals (about 1 km), and nothing else of the site or the catch. One call asks for several
 * places at once, which Open-Meteo answers in the order they were asked.
 *
 * Its answers are in metric, by the hour in UTC: the sky as a WMO weather code, the air temperature
 * at 2 m in °C, the wind at 10 m in km/h and the direction it comes from, and the pressure at sea
 * level in hPa. An hour Open-Meteo has no values for yet, such as one of the last few days, has
 * none. Only Conditions_Queue asks it, never a page view or a save.
 */
final class Weather_Source {

	/**
	 * The API's host.
	 */
	public const HOST = 'archive-api.open-meteo.com';

	/**
	 * The address its weather is credited to wherever it's shown, as its licence asks.
	 */
	public const CREDIT = 'https://open-meteo.com/';

	/**
	 * Its terms: its free API is for non-commercial use.
	 */
	public const TERMS = 'https://open-meteo.com/en/terms';

	/**
	 * The API's address.
	 */
	private const ENDPOINT = 'https://' . self::HOST . '/v1/archive';

	/**
	 * The hourly values asked for, by what creel reads from each.
	 */
	private const HOURLY = array(
		'code'        => 'weather_code',
		'temperature' => 'temperature_2m',
		'wind_speed'  => 'wind_speed_10m',
		'direction'   => 'wind_direction_10m',
		'pressure'    => 'pressure_msl',
	);

	/**
	 * How many hours before the catch's the pressure's trend is read over.
	 */
	private const TREND_HOURS = 3;

	/**
	 * An hour, in seconds (WordPress's HOUR_IN_SECONDS, which the unit tests and live check lack).
	 */
	private const HOUR = 3600;

	/**
	 * How long creel waits for an answer, in seconds.
	 */
	private const TIMEOUT = 15;

	/**
	 * A position as it's sent: rounded to 2 decimals.
	 *
	 * @param Position $position The position.
	 * @return array{string, string} Its latitude and longitude, such as 45.00 and -125.00.
	 */
	public static function place( Position $position ): array {
		// Adding 0 turns -0 into 0, so nothing is never sent with a minus sign.
		$rounded = static fn( float $degrees ): string => number_format( round( $degrees, 2 ) + 0.0, 2, '.', '' );

		return array( $rounded( $position->latitude ), $rounded( $position->longitude ) );
	}

	/**
	 * The hour a moment falls in.
	 *
	 * @param int $time The moment, as a Unix time.
	 * @return int The hour's start, as a Unix time.
	 */
	public static function hour_of( int $time ): int {
		return $time - ( ( $time % self::HOUR ) + self::HOUR ) % self::HOUR;
	}

	/**
	 * The address asking for the weather at some places over the days holding some catches' hours
	 * and the 3 hours before each, in UTC.
	 *
	 * @param array<int, array{string, string}> $places The places, as place() gives them.
	 * @param int[]                             $hours  The catches' hours, as Unix times.
	 */
	public static function address( array $places, array $hours ): string {
		return self::ENDPOINT . '?' . http_build_query(
			array(
				'latitude'   => implode( ',', array_column( $places, 0 ) ),
				'longitude'  => implode( ',', array_column( $places, 1 ) ),
				'start_date' => gmdate( 'Y-m-d', min( $hours ) - self::TREND_HOURS * self::HOUR ),
				'end_date'   => gmdate( 'Y-m-d', max( $hours ) ),
				'hourly'     => implode( ',', self::HOURLY ),
				'timeformat' => 'unixtime',
			),
			'',
			'&',
			PHP_QUERY_RFC3986
		);
	}

	/**
	 * Asks Open-Meteo for the weather at some places over the days holding some catches' hours.
	 *
	 * @param array<int, array{string, string}> $places The places, as place() gives them.
	 * @param int[]                             $hours  The catches' hours, as Unix times.
	 * @return array<int, array<int, array<string, float|null>>>|null Each place's hours, as read()
	 *                                                                gives them, or null if it
	 *                                                                didn't answer with them.
	 */
	public static function ask( array $places, array $hours ): ?array {
		$response = wp_remote_get(
			self::address( $places, $hours ),
			array(
				'timeout'    => self::TIMEOUT,
				// WordPress's own user agent names the site.
				'user-agent' => 'creel',
			)
		);
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}

		return self::read( wp_remote_retrieve_body( $response ), count( $places ) );
	}

	/**
	 * Reads Open-Meteo's answer for some places: one place's weather, or a list of each's.
	 *
	 * @param string $body   The answer.
	 * @param int    $places How many places were asked for.
	 * @return array<int, array<int, array<string, float|null>>>|null Each place's hours, in the
	 *                                                                order asked: each hour's
	 *                                                                values, by the hour as a Unix
	 *                                                                time, null where it has none;
	 *                                                                or null if the answer isn't
	 *                                                                that.
	 */
	public static function read( string $body, int $places ): ?array {
		$answer = json_decode( $body, true );
		if ( is_array( $answer ) && isset( $answer['hourly'] ) ) {
			$answer = array( $answer );
		}
		if ( ! is_array( $answer ) || ! array_is_list( $answer ) || count( $answer ) !== $places ) {
			return null;
		}

		$read = array();
		foreach ( $answer as $place ) {
			$hourly = is_array( $place ) && is_array( $place['hourly'] ?? null ) ? $place['hourly'] : array();
			$times  = is_array( $hourly['time'] ?? null ) ? $hourly['time'] : null;
			if ( null === $times || ! array_is_list( $times ) || array_filter( $times, static fn( mixed $time ): bool => ! is_int( $time ) ) ) {
				return null;
			}
			$series = array_fill_keys( $times, array() );
			foreach ( self::HOURLY as $name => $variable ) {
				$values = $hourly[ $variable ] ?? null;
				if ( ! is_array( $values ) || ! array_is_list( $values ) || count( $values ) !== count( $times ) ) {
					return null;
				}
				foreach ( $values as $index => $value ) {
					if ( null !== $value && ! is_int( $value ) && ! is_float( $value ) ) {
						return null;
					}
					$series[ $times[ $index ] ][ $name ] = null === $value ? null : (float) $value;
				}
			}
			$read[] = $series;
		}

		return $read;
	}

	/**
	 * The weather at a catch's hour, from a place's hours: the sky, the air temperature, the wind's
	 * speed and the direction it comes from, and the air pressure with its trend over the 3 hours
	 * before. A value Open-Meteo has none for is left out.
	 *
	 * @param array<int, array<string, float|null>> $series The place's hours, as read() gives them.
	 * @param int                                   $hour   The catch's hour, as a Unix time.
	 * @return array<string, string|float>|null The weather, by condition (see Conditions), or null
	 *                                          if Open-Meteo has no values for the hour yet.
	 */
	public static function at_hour( array $series, int $hour ): ?array {
		$values = $series[ $hour ] ?? array();
		if ( ! array_filter( $values, static fn( ?float $value ): bool => null !== $value ) ) {
			return null;
		}

		$found  = array(
			Conditions::SKY             => null === $values['code'] ? null : Weather::sky( (int) $values['code'] ),
			Conditions::AIR_TEMPERATURE => $values['temperature'],
			Conditions::WIND_SPEED      => $values['wind_speed'],
			Conditions::WIND_DIRECTION  => $values['direction'],
			Conditions::PRESSURE        => $values['pressure'],
		);
		$before = $series[ $hour - self::TREND_HOURS * self::HOUR ]['pressure'] ?? null;
		if ( null !== $values['pressure'] && null !== $before ) {
			$found[ Conditions::PRESSURE_TREND ] = Weather::pressure_trend( $before, $values['pressure'] );
		}

		return array_filter( $found, static fn( string|float|null $value ): bool => null !== $value );
	}
}
