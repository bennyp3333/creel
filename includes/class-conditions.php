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
 * (see Weather_Source), and the water from the USGS gauge of the catch's location (see
 * Gauge_Source), in the background, by Conditions_Queue. A condition a source can't find is never
 * stored.
 *
 * Each is stored in the catch's meta, in metric:
 * - a condition's found value, in _creel_found_<condition>, such as _creel_found_sun_stage;
 * - its correction, typed by the angler over the found value or where none was found, in
 *   _creel_correction_<condition> beside it, which a lookup never touches (decided in #100). The
 *   sun stage and moon phase have none: they follow the catch's date, time and position;
 * - each source's record, in _creel_source_<source> as JSON: the inputs its conditions are found
 *   from, so a change to them finds them again, and when they were found (found_at, a Unix time).
 *   A source that's looked up keeps the inputs it waits to look up, and after a failed lookup its
 *   failure (Conditions::NO_ANSWER or NOT_YET), when (failed_at) and how many tries were made.
 *
 * The inputs hold the catch's exact position, the weather's rounded one or the water's gauge, so
 * only the data layer reads them. Public code reads conditions only through Public_View.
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
	 * The river's flow at the gauge of the catch's location, in m³/s. It, and the rest of the water,
	 * needs the catch's date and time and a location with a gauge.
	 */
	public const FLOW = 'flow';

	/**
	 * The river's level there (its gage height), in m.
	 */
	public const LEVEL = 'level';

	/**
	 * The water's temperature there, in °C, where the gauge measures it.
	 */
	public const WATER_TEMPERATURE = 'water_temperature';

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
	public const WEATHER = 'weather';

	/**
	 * The source that looks up the water, from the USGS gauge of the catch's location.
	 */
	public const WATER = 'water';

	/**
	 * The sources looked up in the background (see Conditions_Queue).
	 */
	public const LOOKED_UP = array( self::WEATHER, self::WATER );

	/**
	 * Each source, by name, and the conditions it finds.
	 */
	private const SOURCES = array(
		self::SUN_AND_MOON_SOURCE => array( self::SUN_STAGE, self::MOON_PHASE ),
		self::WEATHER             => array( self::SKY, self::AIR_TEMPERATURE, self::WIND_SPEED, self::WIND_DIRECTION, self::PRESSURE, self::PRESSURE_TREND ),
		self::WATER               => array( self::FLOW, self::LEVEL, self::WATER_TEMPERATURE ),
	);

	/**
	 * The conditions the angler can correct: all but the sun stage and moon phase.
	 */
	public const CORRECTABLE = array( self::SKY, self::AIR_TEMPERATURE, self::WIND_SPEED, self::WIND_DIRECTION, self::PRESSURE, self::PRESSURE_TREND, self::FLOW, self::LEVEL, self::WATER_TEMPERATURE );

	/**
	 * The range a correction to each numeric condition must fall in, in metric: wide enough for
	 * any real value, narrow enough to catch one typed in the other unit system's units.
	 */
	private const CORRECTION_RANGES = array(
		self::AIR_TEMPERATURE   => array( -90, 60 ),
		self::WIND_SPEED        => array( 0, 500 ),
		self::WIND_DIRECTION    => array( 0, 360 ),
		self::PRESSURE          => array( 850, 1100 ),
		self::FLOW              => array( 0, 1000000 ),
		self::LEVEL             => array( -100, 1000 ),
		self::WATER_TEMPERATURE => array( -5, 50 ),
	);

	/**
	 * Why a condition creel has no value for is missing (see why_missing()): the catch has no date;
	 * no time or position, which the weather and sun stage need; no location, or one with no gauge,
	 * or no time, which the water needs.
	 */
	public const NO_DATE             = 'no_date';
	public const NO_TIME_OR_POSITION = 'no_time_or_position';
	public const NO_LOCATION         = 'no_location';
	public const NO_GAUGE            = 'no_gauge';
	public const NO_TIME             = 'no_time';

	/**
	 * Why a looked-up condition is missing: its service is off in Settings › creel; the catch waits
	 * to be looked up; the lookup failed (NO_ANSWER or NOT_YET) and will be tried again; or it
	 * failed so often that creel stopped trying.
	 */
	public const OFF     = 'off';
	public const WAITING = 'waiting';
	public const GAVE_UP = 'gave_up';

	/**
	 * Why a condition is missing once its source was looked up: the gauge doesn't measure water
	 * temperature, or the service had no value for it.
	 */
	public const NOT_MEASURED = 'not_measured';
	public const NONE_FOUND   = 'none_found';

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
	 * The start of the meta key a condition's correction is stored in.
	 */
	private const CORRECTION_KEY = '_creel_correction_';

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
			$keys = array(
				self::SOURCE_KEY . $source,
				...array_map( static fn ( string $condition ): string => self::FOUND_KEY . $condition, $conditions ),
				...array_map( static fn ( string $condition ): string => self::CORRECTION_KEY . $condition, array_intersect( $conditions, self::CORRECTABLE ) ),
			);
			foreach ( $keys as $meta_key ) {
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
		return self::stored( $catch_id, self::FOUND_KEY, array_merge( ...array_values( self::SOURCES ) ) );
	}

	/**
	 * The angler's corrections to a catch's conditions.
	 *
	 * @param int $catch_id The catch's ID.
	 * @return array<string, string|float> Each correction, by condition, as found() gives values;
	 *                                     none for a condition not corrected.
	 */
	public static function corrections( int $catch_id ): array {
		return self::stored( $catch_id, self::CORRECTION_KEY, self::CORRECTABLE );
	}

	/**
	 * A catch's conditions as they're shown: each one's correction, else the value creel found.
	 *
	 * @param int $catch_id The catch's ID.
	 * @return array<string, string|float> Each value, by condition, as found() gives them.
	 */
	public static function shown( int $catch_id ): array {
		$found       = self::found( $catch_id );
		$corrections = self::corrections( $catch_id );
		$shown       = array();
		foreach ( self::SOURCES as $conditions ) {
			foreach ( $conditions as $condition ) {
				if ( isset( $corrections[ $condition ] ) || isset( $found[ $condition ] ) ) {
					$shown[ $condition ] = $corrections[ $condition ] ?? $found[ $condition ];
				}
			}
		}

		return $shown;
	}

	/**
	 * What's wrong with some corrections, as correct() takes them.
	 *
	 * @param mixed $corrections The corrections.
	 * @return string Why they can't be made, or '' if they can.
	 */
	public static function correction_problem( mixed $corrections ): string {
		if ( ! is_array( $corrections ) ) {
			return __( 'A catch\'s corrections must be its conditions, each with its value, or null to put creel\'s value back.', 'creel' );
		}

		foreach ( $corrections as $condition => $value ) {
			if ( self::SUN_STAGE === $condition || self::MOON_PHASE === $condition ) {
				return __( 'A catch\'s sun stage and moon phase follow its date, time and position, so they can\'t be corrected.', 'creel' );
			}
			if ( ! in_array( $condition, self::CORRECTABLE, true ) ) {
				/* translators: %s: the name of a condition that doesn't exist. */
				return sprintf( __( 'Catches have no condition called %s.', 'creel' ), $condition );
			}
			if ( null === $value ) {
				continue;
			}
			if ( isset( self::VALUES[ $condition ] ) ) {
				if ( ! in_array( $value, self::VALUES[ $condition ], true ) ) {
					/* translators: 1: a condition, such as sky. 2: the values it can take, such as sunny, fog. */
					return sprintf( __( 'A catch\'s %1$s must be one of %2$s, or null to put creel\'s value back.', 'creel' ), $condition, implode( ', ', self::VALUES[ $condition ] ) );
				}
				continue;
			}
			list( $lowest, $highest ) = self::CORRECTION_RANGES[ $condition ];
			if ( ( ! is_int( $value ) && ! is_float( $value ) ) || $value < $lowest || $value > $highest ) {
				/* translators: 1: a condition, such as air_temperature. 2: the lowest it can be. 3: the highest. */
				return sprintf( __( 'A catch\'s %1$s must be a number from %2$s to %3$s, in metric, or null to put creel\'s value back.', 'creel' ), $condition, $lowest, $highest );
			}
		}

		return '';
	}

	/**
	 * Corrects some of a catch's conditions. A lookup never replaces a correction.
	 *
	 * @param int                              $catch_id    The catch's ID.
	 * @param array<string, string|float|null> $corrections Each correction, by condition, checked by
	 *                                                      correction_problem(); null puts creel's
	 *                                                      value back. Conditions not named keep
	 *                                                      theirs.
	 */
	public static function correct( int $catch_id, array $corrections ): void {
		foreach ( $corrections as $condition => $value ) {
			if ( null === $value ) {
				delete_post_meta( $catch_id, self::CORRECTION_KEY . $condition );
			} else {
				update_post_meta( $catch_id, self::CORRECTION_KEY . $condition, (string) $value );
			}
		}
	}

	/**
	 * Why each condition creel has no value of its own for a catch is missing, for the catch
	 * editor to say. A correction typed in its place doesn't change why.
	 *
	 * @param int $catch_id The catch's ID.
	 * @return array<string, string> The reason, by condition, in the sources' order: NO_DATE,
	 *                               NO_TIME_OR_POSITION, NO_LOCATION, NO_GAUGE, NO_TIME, OFF,
	 *                               WAITING, NO_ANSWER, NOT_YET, GAVE_UP, NOT_MEASURED or NONE_FOUND.
	 */
	public static function why_missing( int $catch_id ): array {
		$fields = Catches::get( $catch_id );
		if ( ! $fields ) {
			return array();
		}

		$found   = self::found( $catch_id );
		$timed   = '' !== $fields->local_date && '' !== $fields->local_time;
		$placed  = $timed && null !== Catches::position( $catch_id );
		$gauge   = $fields->location ? Locations::gauge( $fields->location->term_id ) : null;
		$reasons = array(
			self::SUN_AND_MOON_SOURCE => $placed ? '' : self::NO_TIME_OR_POSITION,
			self::WEATHER             => $placed ? self::lookup_state( $catch_id, self::WEATHER ) : self::NO_TIME_OR_POSITION,
			self::WATER               => match ( true ) {
				! $fields->location => self::NO_LOCATION,
				! $gauge => self::NO_GAUGE,
				! $timed => self::NO_TIME,
				default => self::lookup_state( $catch_id, self::WATER ),
			},
		);

		$missing = array();
		foreach ( self::SOURCES as $source => $conditions ) {
			foreach ( array_diff( $conditions, array_keys( $found ) ) as $condition ) {
				$missing[ $condition ] = match ( true ) {
					'' === $fields->local_date => self::NO_DATE,
					'' !== $reasons[ $source ] && self::MOON_PHASE !== $condition => $reasons[ $source ],
					self::WATER_TEMPERATURE === $condition => self::NOT_MEASURED,
					default => self::NONE_FOUND,
				};
			}
		}

		return $missing;
	}

	/**
	 * When a source looked up a catch's conditions for what it has now, or last tried to.
	 *
	 * @param int    $catch_id The catch's ID.
	 * @param string $source   WEATHER or WATER.
	 * @return array{looked_up: int|null, last_tried: int|null} Each as a Unix time, or null.
	 */
	public static function looked_up( int $catch_id, string $source ): array {
		$record  = self::record( $catch_id, $source );
		$current = $record && self::inputs( $catch_id, $source ) === $record['inputs'];

		return array(
			'looked_up'  => $current && is_int( $record['found_at'] ?? null ) ? $record['found_at'] : null,
			'last_tried' => $current && is_int( $record['failed_at'] ?? null ) ? $record['failed_at'] : null,
		);
	}

	/**
	 * How a source's lookup of a catch's conditions stands, for a catch it has inputs for.
	 *
	 * @param int    $catch_id The catch's ID.
	 * @param string $source   WEATHER or WATER.
	 * @return string '' once they were looked up; else OFF, WAITING, NO_ANSWER, NOT_YET or GAVE_UP.
	 */
	private static function lookup_state( int $catch_id, string $source ): string {
		$record = self::record( $catch_id, $source );
		$on     = Conditions_Queue::is_on( $source );
		if ( ! $record || self::inputs( $catch_id, $source ) !== $record['inputs'] ) {
			return $on ? self::WAITING : self::OFF;
		}

		return match ( true ) {
			is_int( $record['found_at'] ?? null ) => '',
			! $on => self::OFF,
			! isset( $record['failure'] ) => self::WAITING,
			Conditions_Queue::stopped_trying( (int) ( $record['tries'] ?? 0 ) ) => self::GAVE_UP,
			default => (string) $record['failure'],
		};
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
	 * What creel asks the USGS for a catch's water: its location's gauge, and the moment it was
	 * caught. A change to either looks the water up again.
	 *
	 * @param int $catch_id The catch's ID.
	 * @return array{gauge: string, moment: int}|null The gauge's ID and the moment as a Unix time;
	 *                                                or null for a catch with no date or time, or
	 *                                                at no location with a gauge.
	 */
	public static function water_inputs( int $catch_id ): ?array {
		$fields = Catches::get( $catch_id );
		$gauge  = $fields?->location ? Locations::gauge( $fields->location->term_id ) : null;
		if ( ! $fields || '' === $fields->local_date || '' === $fields->local_time || ! $gauge ) {
			return null;
		}

		return array(
			'gauge'  => $gauge['id'],
			'moment' => Local_Time::moment( $fields->local_date, $fields->local_time, $fields->utc_offset, $fields->time_zone )->getTimestamp(),
		);
	}

	/**
	 * What a source looked up in the background asks for a catch (see weather_inputs() and
	 * water_inputs()).
	 *
	 * @param int    $catch_id The catch's ID.
	 * @param string $source   WEATHER or WATER.
	 * @return array<string, string|int>|null The inputs, or null if the catch has none for it.
	 */
	public static function inputs( int $catch_id, string $source ): ?array {
		return self::WATER === $source ? self::water_inputs( $catch_id ) : self::weather_inputs( $catch_id );
	}

	/**
	 * A source's record for a catch: the inputs its conditions are found from or wait to be, and
	 * when they were found or how its lookups failed.
	 *
	 * @param int    $catch_id The catch's ID.
	 * @param string $source   The source, such as WEATHER.
	 * @return array{inputs: array<string, string|int>, found_at?: int, failure?: string, failed_at?: int, tries?: int}|null
	 *         The record, or null for a catch the source never had inputs for.
	 */
	public static function record( int $catch_id, string $source ): ?array {
		$record = json_decode( (string) get_post_meta( $catch_id, self::SOURCE_KEY . $source, true ), true );

		return is_array( $record ) && is_array( $record['inputs'] ?? null ) ? $record : null;
	}

	/**
	 * Sets a catch's conditions from a source waiting to be looked up for some inputs, with no tries
	 * made yet. What was found for other inputs goes.
	 *
	 * @param int                       $catch_id The catch's ID.
	 * @param string                    $source   WEATHER or WATER.
	 * @param array<string, string|int> $inputs   As inputs() gives them.
	 */
	public static function wait_for( int $catch_id, string $source, array $inputs ): void {
		self::write_found( $catch_id, $source, array() );
		self::write_record( $catch_id, $source, array( 'inputs' => $inputs ) );
	}

	/**
	 * Forgets a catch's conditions from a source, as for a catch with no inputs for it any more.
	 *
	 * @param int    $catch_id The catch's ID.
	 * @param string $source   WEATHER or WATER.
	 */
	public static function forget( int $catch_id, string $source ): void {
		self::write_found( $catch_id, $source, array() );
		delete_post_meta( $catch_id, self::SOURCE_KEY . $source );
	}

	/**
	 * Keeps the conditions a lookup found for a catch.
	 *
	 * @param int                         $catch_id The catch's ID.
	 * @param string                      $source   WEATHER or WATER.
	 * @param array<string, string|int>   $inputs   What was looked up.
	 * @param array<string, string|float> $found    The conditions, by condition, as
	 *                                              Weather_Source::at_hour() or
	 *                                              Gauge_Source::at_moment() gives them.
	 * @param int                         $at       When, as a Unix time.
	 */
	public static function keep( int $catch_id, string $source, array $inputs, array $found, int $at ): void {
		self::write_found( $catch_id, $source, $found );
		self::write_record(
			$catch_id,
			$source,
			array(
				'inputs'   => $inputs,
				'found_at' => $at,
			)
		);
	}

	/**
	 * Notes a failed lookup of a catch's conditions from a source.
	 *
	 * @param int                       $catch_id The catch's ID.
	 * @param string                    $source   WEATHER or WATER.
	 * @param array<string, string|int> $inputs   What was looked up.
	 * @param string                    $failure  NO_ANSWER or NOT_YET.
	 * @param int                       $at       When, as a Unix time.
	 * @return int How many tries have failed for these inputs.
	 */
	public static function note_failure( int $catch_id, string $source, array $inputs, string $failure, int $at ): int {
		$record = self::record( $catch_id, $source );
		$tries  = ( $record && $record['inputs'] === $inputs ? (int) ( $record['tries'] ?? 0 ) : 0 ) + 1;
		self::write_record(
			$catch_id,
			$source,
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
	 * Some of a catch's stored conditions.
	 *
	 * @param int      $catch_id   The catch's ID.
	 * @param string   $key        The start of their meta keys: FOUND_KEY or CORRECTION_KEY.
	 * @param string[] $conditions The conditions, in order.
	 * @return array<string, string|float> Each value stored, by condition.
	 */
	private static function stored( int $catch_id, string $key, array $conditions ): array {
		$stored = array();
		foreach ( $conditions as $condition ) {
			$value = (string) get_post_meta( $catch_id, $key . $condition, true );
			if ( isset( self::VALUES[ $condition ] ) ? in_array( $value, self::VALUES[ $condition ], true ) : is_numeric( $value ) ) {
				$stored[ $condition ] = isset( self::VALUES[ $condition ] ) ? $value : (float) $value;
			}
		}

		return $stored;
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
}
