<?php
/**
 * Conditions class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * A catch's conditions, a data layer of their own beside the catch's: the weather, sun, moon and
 * water when the fish was caught, as creel found them (decided in #100).
 *
 * Each comes from a source, which finds it from the catch's own fields. The sun and moon are
 * worked out on the server (see Sun_Moon) whenever the catch is saved with fields they hang on
 * that differ from those they were worked out from. The weather is looked up from Open-Meteo
 * (see Weather_Source) in the background, by Conditions_Queue; water joins as a source later.
 * A condition a source can't find is never stored.
 *
 * Each is stored in the catch's meta, in metric:
 * - a condition's found value, in _creel_found_<condition>, such as _creel_found_sun_stage;
 * - its correction, typed by the angler over the found value or where none was found, will go
 *   in _creel_correction_<condition> beside it, which a lookup never touches;
 * - each source's record, in _creel_source_<source> as JSON: the inputs its conditions are found
 *   from, so a change to them finds them again, and when they were found (found_at, a Unix time).
 *   A source that's looked up keeps the inputs it waits to look up, and after a failed lookup its
 *   failure (Conditions::NO_ANSWER or NOT_YET), when (failed_at) and how many tries were made.
 *
 * The inputs hold the catch's exact position, or the weather's rounded one, so only the data layer
 * reads them. Public code reads conditions only through Public_View.
 */
final class Conditions {

	/**
	 * The sun stage: one of Sun_Moon::SUN_STAGES. It needs the catch's date, time and position.
	 */
	public const SUN_STAGE = 'sun_stage';

	/**
	 * The moon's phase: one of Sun_Moon::MOON_PHASES. It needs only the catch's date.
	 */
	public const MOON_PHASE = 'moon_phase';

	/**
	 * The sky: one of Weather::SKIES. It, and the rest of the weather, needs the catch's date, time
	 * and position.
	 */
	public const SKY = 'sky';

	/**
	 * The air temperature, in °C.
	 */
	public const AIR_TEMPERATURE = 'air_temperature';

	/**
	 * The wind's speed, in km/h.
	 */
	public const WIND_SPEED = 'wind_speed';

	/**
	 * The direction the wind comes from, in degrees clockwise from north.
	 */
	public const WIND_DIRECTION = 'wind_direction';

	/**
	 * The air pressure at sea level, in hPa.
	 */
	public const PRESSURE = 'pressure';

	/**
	 * The air pressure's trend over the 3 hours before: one of Weather::TRENDS.
	 */
	public const PRESSURE_TREND = 'pressure_trend';

	/**
	 * A lookup's failure: the service didn't answer, or not with the weather asked for.
	 */
	public const NO_ANSWER = 'no_answer';

	/**
	 * A lookup's failure: the service answered with no values yet for the catch's hour, as
	 * Open-Meteo does for the last few days.
	 */
	public const NOT_YET = 'not_yet';

	/**
	 * The source that works out the sun and moon, on the server.
	 */
	private const SUN_AND_MOON_SOURCE = 'sun_moon';

	/**
	 * The source that looks up the weather, from Open-Meteo.
	 */
	private const WEATHER_SOURCE = 'weather';

	/**
	 * Each source, by name, and the conditions it finds.
	 */
	private const SOURCES = array(
		self::SUN_AND_MOON_SOURCE => array( self::SUN_STAGE, self::MOON_PHASE ),
		self::WEATHER_SOURCE      => array( self::SKY, self::AIR_TEMPERATURE, self::WIND_SPEED, self::WIND_DIRECTION, self::PRESSURE, self::PRESSURE_TREND ),
	);

	/**
	 * The values a condition can take, for those with a set of them. The others are numbers.
	 */
	private const VALUES = array(
		self::SUN_STAGE      => Sun_Moon::SUN_STAGES,
		self::MOON_PHASE     => Sun_Moon::MOON_PHASES,
		self::SKY            => Weather::SKIES,
		self::PRESSURE_TREND => Weather::TRENDS,
	);

	/**
	 * The start of the meta key a condition's found value is stored in.
	 */
	private const FOUND_KEY = '_creel_found_';

	/**
	 * The start of the meta key a source's record is stored in.
	 */
	private const SOURCE_KEY = '_creel_source_';

	/**
	 * Registers the conditions' meta on catches, to declare it (ADR 0001), kept out of REST meta:
	 * only this class reads and writes it. Hooked to init.
	 */
	public static function register(): void {
		foreach ( self::SOURCES as $source => $conditions ) {
			foreach ( array( self::SOURCE_KEY . $source, ...array_map( static fn ( string $condition ): string => self::FOUND_KEY . $condition, $conditions ) ) as $meta_key ) {
				register_post_meta(
					Catches::POST_TYPE,
					$meta_key,
					array(
						'type'         => 'string',
						'single'       => true,
						'show_in_rest' => false,
					)
				);
			}
		}
	}

	/**
	 * The sun stages' names, in the day's order from first light.
	 *
	 * @return array<string, string> Each stage's name, by Sun_Moon's.
	 */
	public static function sun_stages(): array {
		return array(
			Sun_Moon::DAWN  => _x( 'Dawn', 'sun stage', 'creel' ),
			Sun_Moon::DAY   => _x( 'Day', 'sun stage', 'creel' ),
			Sun_Moon::DUSK  => _x( 'Dusk', 'sun stage', 'creel' ),
			Sun_Moon::NIGHT => _x( 'Night', 'sun stage', 'creel' ),
		);
	}

	/**
	 * The moon's phases' names, in its order from new.
	 *
	 * @return array<string, string> Each phase's name, by Sun_Moon's.
	 */
	public static function moon_phases(): array {
		return array_combine(
			Sun_Moon::MOON_PHASES,
			array(
				__( 'New moon', 'creel' ),
				__( 'Waxing crescent', 'creel' ),
				__( 'First quarter', 'creel' ),
				__( 'Waxing gibbous', 'creel' ),
				__( 'Full moon', 'creel' ),
				__( 'Waning gibbous', 'creel' ),
				__( 'Last quarter', 'creel' ),
				__( 'Waning crescent', 'creel' ),
			)
		);
	}

	/**
	 * The skies' names, with a sunny sky at night's, in Weather::SKIES's order.
	 *
	 * @return array<string, string> Each sky's name, by Weather's.
	 */
	public static function skies(): array {
		return array(
			'sunny'         => _x( 'Sunny', 'sky', 'creel' ),
			'partly-cloudy' => _x( 'Partly cloudy', 'sky', 'creel' ),
			'overcast'      => _x( 'Overcast', 'sky', 'creel' ),
			'fog'           => _x( 'Fog', 'sky', 'creel' ),
			'rain'          => _x( 'Rain', 'sky', 'creel' ),
			'snow'          => _x( 'Snow', 'sky', 'creel' ),
			'thunderstorm'  => _x( 'Thunderstorm', 'sky', 'creel' ),
			Weather::CLEAR  => _x( 'Clear', 'sky at night', 'creel' ),
		);
	}

	/**
	 * The air pressure's trends' names.
	 *
	 * @return array<string, string> Each trend's name, by Weather's.
	 */
	public static function pressure_trends(): array {
		return array(
			'rising'  => _x( 'rising', 'air pressure', 'creel' ),
			'falling' => _x( 'falling', 'air pressure', 'creel' ),
			'steady'  => _x( 'steady', 'air pressure', 'creel' ),
		);
	}

	/**
	 * The compass points' short names, as the wind's direction is written.
	 *
	 * @return array<string, string> Each point's name, by Weather's.
	 */
	public static function compass_points(): array {
		return array_combine(
			Weather::POINTS,
			array(
				_x( 'N', 'compass point', 'creel' ),
				_x( 'NE', 'compass point', 'creel' ),
				_x( 'E', 'compass point', 'creel' ),
				_x( 'SE', 'compass point', 'creel' ),
				_x( 'S', 'compass point', 'creel' ),
				_x( 'SW', 'compass point', 'creel' ),
				_x( 'W', 'compass point', 'creel' ),
				_x( 'NW', 'compass point', 'creel' ),
			)
		);
	}

	/**
	 * The conditions creel found for a catch.
	 *
	 * @param int $catch_id The catch's ID.
	 * @return array<string, string|float> Each found value, by condition, such as sun_stage => dawn
	 *                                     or air_temperature => 14.2 (°C), in the sources' order;
	 *                                     none for a condition not found.
	 */
	public static function found( int $catch_id ): array {
		$found = array();
		foreach ( self::SOURCES as $conditions ) {
			foreach ( $conditions as $condition ) {
				$value = (string) get_post_meta( $catch_id, self::FOUND_KEY . $condition, true );
				if ( isset( self::VALUES[ $condition ] ) ? in_array( $value, self::VALUES[ $condition ], true ) : is_numeric( $value ) ) {
					$found[ $condition ] = isset( self::VALUES[ $condition ] ) ? $value : (float) $value;
				}
			}
		}

		return $found;
	}

	/**
	 * Works out a catch's sun stage and moon phase, unless they were worked out from the fields
	 * it has now: its date, time, offset (its own, or its time zone's then) and position. A catch
	 * with no date has neither, and one with no time or position no sun stage. A catch with no
	 * time takes the moon at noon. Catches calls it whenever a catch is saved.
	 *
	 * @param int $catch_id The catch's ID.
	 */
	public static function work_out_sun_and_moon( int $catch_id ): void {
		$fields = Catches::get( $catch_id );
		if ( ! $fields ) {
			return;
		}
		$position = Catches::position( $catch_id );
		$inputs   = array(
			'local_date' => $fields->local_date,
			'local_time' => $fields->local_time,
			'utc_offset' => $fields->utc_offset,
			'latitude'   => $position ? Position::degrees( $position->latitude ) : '',
			'longitude'  => $position ? Position::degrees( $position->longitude ) : '',
		);
		$record   = self::record( $catch_id, self::SUN_AND_MOON_SOURCE );
		if ( $record && is_int( $record['found_at'] ?? null ) && $record['inputs'] === $inputs ) {
			return;
		}

		$found = array();
		if ( '' !== $fields->local_date ) {
			$moment                    = Local_Time::moment( $fields->local_date, $fields->local_time, $fields->utc_offset, $fields->time_zone );
			$found[ self::MOON_PHASE ] = Sun_Moon::moon_phase( $moment );
			if ( '' !== $fields->local_time && $position ) {
				$found[ self::SUN_STAGE ] = Sun_Moon::sun_stage( $moment, $position );
			}
		}

		self::write_found( $catch_id, self::SUN_AND_MOON_SOURCE, $found );
		self::write_record(
			$catch_id,
			self::SUN_AND_MOON_SOURCE,
			array(
				'inputs'   => $inputs,
				'found_at' => time(),
			)
		);
	}

	/**
	 * What creel asks Open-Meteo for a catch's weather: its position rounded to 2 decimals, and the
	 * hour it was caught in. A change to either looks the weather up again.
	 *
	 * @param int $catch_id The catch's ID.
	 * @return array{latitude: string, longitude: string, hour: int}|null The place, as
	 *                                                                    Weather_Source::place()
	 *                                                                    gives it, and the hour as a
	 *                                                                    Unix time; or null for a
	 *                                                                    catch with no date, time or
	 *                                                                    position.
	 */
	public static function weather_inputs( int $catch_id ): ?array {
		$fields   = Catches::get( $catch_id );
		$position = Catches::position( $catch_id );
		if ( ! $fields || '' === $fields->local_date || '' === $fields->local_time || ! $position ) {
			return null;
		}

		list( $latitude, $longitude ) = Weather_Source::place( $position );

		return array(
			'latitude'  => $latitude,
			'longitude' => $longitude,
			'hour'      => Weather_Source::hour_of( Local_Time::moment( $fields->local_date, $fields->local_time, $fields->utc_offset, $fields->time_zone )->getTimestamp() ),
		);
	}

	/**
	 * The weather's record for a catch: the inputs it's found from or waits to be, and when it was
	 * found or how its lookups failed.
	 *
	 * @param int $catch_id The catch's ID.
	 * @return array{inputs: array{latitude: string, longitude: string, hour: int}, found_at?: int, failure?: string, failed_at?: int, tries?: int}|null
	 *         The record, or null for a catch whose weather creel never had inputs for.
	 */
	public static function weather_record( int $catch_id ): ?array {
		return self::record( $catch_id, self::WEATHER_SOURCE );
	}

	/**
	 * Sets a catch's weather waiting to be looked up for some inputs, with no tries made yet. What
	 * was found for other inputs goes.
	 *
	 * @param int                                                   $catch_id The catch's ID.
	 * @param array{latitude: string, longitude: string, hour: int} $inputs   As weather_inputs() gives them.
	 */
	public static function wait_for_weather( int $catch_id, array $inputs ): void {
		self::write_found( $catch_id, self::WEATHER_SOURCE, array() );
		self::write_record( $catch_id, self::WEATHER_SOURCE, array( 'inputs' => $inputs ) );
	}

	/**
	 * Forgets a catch's weather, as for a catch with no inputs for it any more.
	 *
	 * @param int $catch_id The catch's ID.
	 */
	public static function forget_weather( int $catch_id ): void {
		self::write_found( $catch_id, self::WEATHER_SOURCE, array() );
		delete_post_meta( $catch_id, self::SOURCE_KEY . self::WEATHER_SOURCE );
	}

	/**
	 * Keeps the weather a lookup found for a catch.
	 *
	 * @param int                                                   $catch_id The catch's ID.
	 * @param array{latitude: string, longitude: string, hour: int} $inputs   What was looked up.
	 * @param array<string, string|float>                           $found    The weather, by condition, as
	 *                                                                        Weather_Source::at_hour() gives it.
	 * @param int                                                   $at       When, as a Unix time.
	 */
	public static function keep_weather( int $catch_id, array $inputs, array $found, int $at ): void {
		self::write_found( $catch_id, self::WEATHER_SOURCE, $found );
		self::write_record(
			$catch_id,
			self::WEATHER_SOURCE,
			array(
				'inputs'   => $inputs,
				'found_at' => $at,
			)
		);
	}

	/**
	 * Notes a failed lookup of a catch's weather.
	 *
	 * @param int                                                   $catch_id The catch's ID.
	 * @param array{latitude: string, longitude: string, hour: int} $inputs   What was looked up.
	 * @param string                                                $failure  NO_ANSWER or NOT_YET.
	 * @param int                                                   $at       When, as a Unix time.
	 * @return int How many tries have failed for these inputs.
	 */
	public static function note_weather_failure( int $catch_id, array $inputs, string $failure, int $at ): int {
		$record = self::weather_record( $catch_id );
		$tries  = ( $record && $record['inputs'] === $inputs ? (int) ( $record['tries'] ?? 0 ) : 0 ) + 1;
		self::write_record(
			$catch_id,
			self::WEATHER_SOURCE,
			array(
				'inputs'    => $inputs,
				'failure'   => $failure,
				'failed_at' => $at,
				'tries'     => $tries,
			)
		);

		return $tries;
	}

	/**
	 * Writes a source's found values, deleting those it didn't find.
	 *
	 * @param int                         $catch_id The catch's ID.
	 * @param string                      $source   The source.
	 * @param array<string, string|float> $found    The values, by condition.
	 */
	private static function write_found( int $catch_id, string $source, array $found ): void {
		foreach ( self::SOURCES[ $source ] as $condition ) {
			if ( isset( $found[ $condition ] ) ) {
				update_post_meta( $catch_id, self::FOUND_KEY . $condition, (string) $found[ $condition ] );
			} else {
				delete_post_meta( $catch_id, self::FOUND_KEY . $condition );
			}
		}
	}

	/**
	 * Writes a source's record.
	 *
	 * @param int                  $catch_id The catch's ID.
	 * @param string               $source   The source.
	 * @param array<string, mixed> $record   The record.
	 */
	private static function write_record( int $catch_id, string $source, array $record ): void {
		update_post_meta( $catch_id, self::SOURCE_KEY . $source, wp_slash( (string) wp_json_encode( $record ) ) );
	}

	/**
	 * A source's record for a catch: the inputs its conditions were found from, or wait to be.
	 *
	 * @param int    $catch_id The catch's ID.
	 * @param string $source   The source, such as Conditions::SUN_AND_MOON_SOURCE.
	 * @return array<string, mixed>|null The record, with its inputs, or null if the source has none.
	 */
	private static function record( int $catch_id, string $source ): ?array {
		$record = json_decode( (string) get_post_meta( $catch_id, self::SOURCE_KEY . $source, true ), true );

		return is_array( $record ) && is_array( $record['inputs'] ?? null ) ? $record : null;
	}
}
