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
 * that differ from those they were worked out from; weather and water join as sources later.
 * A condition a source can't find is never stored.
 *
 * Each is stored in the catch's meta, in metric:
 * - a condition's found value, in _creel_found_<condition>, such as _creel_found_sun_stage;
 * - its correction, typed by the angler over the found value or where none was found, will go
 *   in _creel_correction_<condition> beside it;
 * - each source's record, in _creel_source_<source> as JSON: the inputs its conditions were
 *   found from, so a change to them finds them again, and when (found_at, a Unix time). A source
 *   that's looked up will add its last failure.
 *
 * The inputs hold the catch's exact position, so only the data layer reads them. Public code reads
 * conditions only through Public_View.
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
	 * The source that works out the sun and moon, on the server.
	 */
	private const SUN_AND_MOON_SOURCE = 'sun_moon';

	/**
	 * Each source, by name, and the conditions it finds.
	 */
	private const SOURCES = array(
		self::SUN_AND_MOON_SOURCE => array( self::SUN_STAGE, self::MOON_PHASE ),
	);

	/**
	 * The values a condition can take, for those with a set of them.
	 */
	private const VALUES = array(
		self::SUN_STAGE  => Sun_Moon::SUN_STAGES,
		self::MOON_PHASE => Sun_Moon::MOON_PHASES,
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
	 * The conditions creel found for a catch.
	 *
	 * @param int $catch_id The catch's ID.
	 * @return array<string, string> Each found value, by condition, such as sun_stage => dawn, in
	 *                               the sources' order; none for a condition not found.
	 */
	public static function found( int $catch_id ): array {
		$found = array();
		foreach ( self::SOURCES as $conditions ) {
			foreach ( $conditions as $condition ) {
				$value = (string) get_post_meta( $catch_id, self::FOUND_KEY . $condition, true );
				if ( in_array( $value, self::VALUES[ $condition ], true ) ) {
					$found[ $condition ] = $value;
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
		if ( ( self::source( $catch_id, self::SUN_AND_MOON_SOURCE )['inputs'] ?? null ) === $inputs ) {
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

		foreach ( self::SOURCES[ self::SUN_AND_MOON_SOURCE ] as $condition ) {
			if ( isset( $found[ $condition ] ) ) {
				update_post_meta( $catch_id, self::FOUND_KEY . $condition, $found[ $condition ] );
			} else {
				delete_post_meta( $catch_id, self::FOUND_KEY . $condition );
			}
		}
		update_post_meta(
			$catch_id,
			self::SOURCE_KEY . self::SUN_AND_MOON_SOURCE,
			wp_slash(
				(string) wp_json_encode(
					array(
						'inputs'   => $inputs,
						'found_at' => time(),
					)
				)
			)
		);
	}

	/**
	 * A source's record for a catch: the inputs its conditions were found from, and when.
	 *
	 * @param int    $catch_id The catch's ID.
	 * @param string $source   The source, such as Conditions::SUN_AND_MOON_SOURCE.
	 * @return array{inputs: array<string, string>, found_at: int}|null The record, or null if the
	 *                                                                  source hasn't found any yet.
	 */
	private static function source( int $catch_id, string $source ): ?array {
		$record = json_decode( (string) get_post_meta( $catch_id, self::SOURCE_KEY . $source, true ), true );

		return is_array( $record ) && is_array( $record['inputs'] ?? null ) && is_int( $record['found_at'] ?? null ) ? $record : null;
	}
}
