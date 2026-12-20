<?php
/**
 * Conditions_Queue class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * The background queue that looks up catches' conditions from outside services (decided in #100):
 * their weather from Open-Meteo (see Weather_Source), while Settings › creel's "Look up the weather"
 * is ticked, and their water from the USGS gauge of their location (see Gauge_Source), while "Look
 * up river gauges" is. It never asks while a catch saves or a page shows, only in a WP-Cron job
 * (creel_look_up_conditions) of small batches that takes the Lock, as web versions do.
 *
 * A catch waits in the queue for each source from when it's due, as a Unix time in its meta
 * (_creel_weather_due, _creel_water_due):
 * - soon after it's saved, drafts included, when what's asked for it changed (see
 *   Conditions::inputs()): for the weather its hour, or its position rounded to 2 decimals; for the
 *   water its moment, or its location's gauge, which also changes when the location's does;
 * - when the setting is ticked, for every catch whose conditions from it aren't found yet;
 * - after a failed lookup, or one the service had no values for yet, later each time: 15 minutes,
 *   then twice as long, up to a day, until it stops after MOST_TRIES.
 *
 * Each call asks for the catches waiting from one fishing session on one day (or lone ones on one
 * day): the weather at each of their places, or the water at one gauge, so one call serves several.
 */
final class Conditions_Queue {

	/**
	 * The job's hook.
	 */
	public const JOB = 'creel_look_up_conditions';

	/**
	 * When a catch is due to be looked up, as a Unix time, by source.
	 */
	private const DUE_KEYS = array(
		Conditions::WEATHER => '_creel_weather_due',
		Conditions::WATER   => '_creel_water_due',
	);

	/**
	 * The lock the job takes, and how long until a lock left by a request that died is taken over.
	 */
	public const LOCK          = 'creel_conditions_lock';
	private const LOCK_EXPIRES = 15 * MINUTE_IN_SECONDS;

	/**
	 * How many calls a run of the job makes at most to each service, so each stays short and they're
	 * paced.
	 */
	private const CALLS_A_RUN = 5;

	/**
	 * How many places one call for the weather asks for at most.
	 */
	private const PLACES_A_CALL = 10;

	/**
	 * How long the first retry waits; each later one waits twice as long, up to LONGEST_WAIT.
	 */
	private const FIRST_WAIT   = 15 * MINUTE_IN_SECONDS;
	private const LONGEST_WAIT = DAY_IN_SECONDS;

	/**
	 * How many tries are made for the same inputs before the queue stops trying: about a week.
	 */
	private const MOST_TRIES = 14;

	/**
	 * How long after a catch a gauge may not have sent its readings yet: with none near the catch's
	 * moment, the lookup is tried again later. Past it, a gauge with none simply had none.
	 */
	private const READINGS_LATE = 2 * DAY_IN_SECONDS;

	/**
	 * Registers the queue's notes on catches, to declare them (ADR 0001), kept out of REST. Hooked
	 * to init.
	 */
	public static function register(): void {
		foreach ( self::DUE_KEYS as $due_key ) {
			register_post_meta(
				Catches::POST_TYPE,
				$due_key,
				array(
					'type'         => 'string',
					'single'       => true,
					'show_in_rest' => false,
				)
			);
		}
	}

	/**
	 * Queues a catch for each source whose inputs changed, and forgets what it found for the old
	 * ones. Catches calls it whenever a catch is saved or moved to another location, and Locations
	 * whenever a location's gauge changes. While a source's setting is off, the catch waits for it
	 * to be ticked (see queue_all()).
	 *
	 * @param int $catch_id The catch's ID.
	 */
	public static function queue_if_changed( int $catch_id ): void {
		foreach ( Conditions::LOOKED_UP as $source ) {
			$inputs = Conditions::inputs( $catch_id, $source );
			if ( ( Conditions::record( $catch_id, $source )['inputs'] ?? null ) === $inputs ) {
				continue;
			}

			if ( null === $inputs ) {
				Conditions::forget( $catch_id, $source );
				delete_post_meta( $catch_id, self::DUE_KEYS[ $source ] );
				continue;
			}
			Conditions::wait_for( $catch_id, $source, $inputs );
			if ( self::is_on( $source ) ) {
				self::make_due( $catch_id, $source, time() );
				self::schedule( time() );
			} else {
				delete_post_meta( $catch_id, self::DUE_KEYS[ $source ] );
			}
		}
	}

	/**
	 * Queues every catch in the journal whose conditions from a source aren't found for what it has
	 * now, trashed ones aside, with no tries made yet. Settings calls it when the source's setting is
	 * ticked.
	 *
	 * @param string $source Conditions::WEATHER or Conditions::WATER.
	 */
	public static function queue_all( string $source ): void {
		$catch_ids = get_posts(
			array(
				'post_type'      => Catches::POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		foreach ( $catch_ids as $catch_id ) {
			$inputs = Conditions::inputs( $catch_id, $source );
			$record = Conditions::record( $catch_id, $source );
			if ( null === $inputs || ( $record && $record['inputs'] === $inputs && isset( $record['found_at'] ) ) ) {
				continue;
			}
			Conditions::wait_for( $catch_id, $source, $inputs );
			self::make_due( $catch_id, $source, time() );
		}
		self::resume();
	}

	/**
	 * Makes sure the job will run while a catch waits, should it have been lost (a cron run that
	 * died before scheduling the next, say). Hooked to untrashed_post too: a catch waits in the
	 * trash, never looked up, until it's restored.
	 */
	public static function resume(): void {
		$next = self::next_due();
		if ( null !== $next ) {
			self::schedule( max( $next, time() ) );
		}
	}

	/**
	 * Looks up the catches due now, then has the job come back when the next is due. Hooked to the
	 * creel_look_up_conditions job.
	 */
	public static function run(): void {
		self::look_up_due( time() );
	}

	/**
	 * Looks up the catches due by a moment, a few calls' worth for each source that's on, then has
	 * the job come back when the next is due. Comes back later while another request holds the
	 * lock.
	 *
	 * @param int $now The moment, as a Unix time: now, but for a test of what happens later.
	 */
	public static function look_up_due( int $now ): void {
		$sources = array_filter( Conditions::LOOKED_UP, array( self::class, 'is_on' ) );
		if ( ! $sources ) {
			return;
		}
		if ( ! Lock::take( self::LOCK, self::LOCK_EXPIRES ) ) {
			self::schedule( $now + MINUTE_IN_SECONDS );
			return;
		}
		try {
			foreach ( $sources as $source ) {
				for ( $call = 0; $call < self::CALLS_A_RUN; $call++ ) {
					$catch_ids = self::next_batch( $source, $now );
					if ( ! $catch_ids ) {
						break;
					}
					self::look_up( $source, $catch_ids, $now );
				}
			}
		} finally {
			Lock::release( self::LOCK );
		}

		$next = self::next_due();
		if ( null !== $next ) {
			self::schedule( max( $next, $now ) );
		}
	}

	/**
	 * Looks up some catches' conditions from a source in one call, and keeps what it finds or notes
	 * the failure.
	 *
	 * @param string $source    Conditions::WEATHER or Conditions::WATER.
	 * @param int[]  $catch_ids The catches.
	 * @param int    $now       The moment, as a Unix time.
	 */
	private static function look_up( string $source, array $catch_ids, int $now ): void {
		$asks = array();
		foreach ( $catch_ids as $catch_id ) {
			$inputs = Conditions::inputs( $catch_id, $source );
			// A catch saved since it was queued was queued again, or left, by its save.
			if ( null === $inputs || ( Conditions::record( $catch_id, $source )['inputs'] ?? null ) !== $inputs ) {
				delete_post_meta( $catch_id, self::DUE_KEYS[ $source ] );
				continue;
			}
			$asks[ $catch_id ] = $inputs;
		}
		if ( ! $asks ) {
			return;
		}

		$found = Conditions::WATER === $source ? self::look_up_water( $asks, $now ) : self::look_up_weather( $asks );
		foreach ( $asks as $catch_id => $inputs ) {
			if ( is_array( $found[ $catch_id ] ) ) {
				Conditions::keep( $catch_id, $source, $inputs, $found[ $catch_id ], $now );
				delete_post_meta( $catch_id, self::DUE_KEYS[ $source ] );
				continue;
			}

			$tries = Conditions::note_failure( $catch_id, $source, $inputs, $found[ $catch_id ], $now );
			if ( self::stopped_trying( $tries ) ) {
				delete_post_meta( $catch_id, self::DUE_KEYS[ $source ] );
			} else {
				self::make_due( $catch_id, $source, $now + min( self::FIRST_WAIT * 2 ** ( $tries - 1 ), self::LONGEST_WAIT ) );
			}
		}
	}

	/**
	 * Asks Open-Meteo for some catches' weather, at each of their places, in one call.
	 *
	 * @param array<int, array{latitude: string, longitude: string, hour: int}> $asks Each catch's
	 *                                                                              inputs, by its ID.
	 * @return array<int, array<string, string|float>|string> Each catch's weather, or why there's
	 *                                                        none: Conditions::NO_ANSWER or NOT_YET.
	 */
	private static function look_up_weather( array $asks ): array {
		$places = array_values( array_unique( array_map( static fn( array $inputs ): string => $inputs['latitude'] . ',' . $inputs['longitude'], $asks ) ) );
		$answer = Weather_Source::ask( array_map( static fn( string $place ): array => explode( ',', $place ), $places ), array_column( $asks, 'hour' ) );

		return array_map(
			static fn( array $inputs ): array|string => null === $answer
				? Conditions::NO_ANSWER
				: Weather_Source::at_hour( $answer[ array_search( $inputs['latitude'] . ',' . $inputs['longitude'], $places, true ) ], $inputs['hour'] ) ?? Conditions::NOT_YET,
			$asks
		);
	}

	/**
	 * Asks the USGS for some catches' water, at one gauge, in one call. A catch the gauge has no
	 * readings near, from the last few days, waits for them (READINGS_LATE).
	 *
	 * @param array<int, array{gauge: string, moment: int}> $asks Each catch's inputs, by its ID.
	 * @param int                                           $now  The moment, as a Unix time.
	 * @return array<int, array<string, float>|string> Each catch's water, or why there's none:
	 *                                                 Conditions::NO_ANSWER or NOT_YET.
	 */
	private static function look_up_water( array $asks, int $now ): array {
		$answer = Gauge_Source::readings( reset( $asks )['gauge'], array_column( $asks, 'moment' ) );

		return array_map(
			static function ( array $inputs ) use ( $answer, $now ): array|string {
				if ( null === $answer ) {
					return Conditions::NO_ANSWER;
				}
				$found = Gauge_Source::at_moment( $answer, $inputs['moment'] );

				return ! $found && $now - $inputs['moment'] < self::READINGS_LATE ? Conditions::NOT_YET : $found;
			},
			$asks
		);
	}

	/**
	 * The catches the next call to a source looks up: those due by a moment from the same fishing
	 * session (or none) on the same day as the one waiting longest, at up to PLACES_A_CALL places
	 * for the weather, or at the same gauge for the water.
	 *
	 * @param string $source Conditions::WEATHER or Conditions::WATER.
	 * @param int    $now    The moment, as a Unix time.
	 * @return int[] Their IDs, or none if none is due.
	 */
	private static function next_batch( string $source, int $now ): array {
		$due = get_posts(
			array(
				'post_type'      => Catches::POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => 100,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Run a few times a run of the job.
					'due' => array(
						'key'     => self::DUE_KEYS[ $source ],
						'value'   => $now,
						'compare' => '<=',
						'type'    => 'NUMERIC',
					),
				),
				'orderby'        => array(
					'due' => 'ASC',
					'ID'  => 'ASC',
				),
			)
		);

		$batch  = array();
		$places = array();
		$first  = null;
		foreach ( $due as $catch_id ) {
			$fields = Catches::get( $catch_id );
			$inputs = Conditions::inputs( $catch_id, $source );
			if ( ! $fields || null === $inputs ) {
				// Nothing to look up: its save left the queue's note behind.
				delete_post_meta( $catch_id, self::DUE_KEYS[ $source ] );
				continue;
			}
			$its_day = array( $fields->session, $fields->local_date, $inputs['gauge'] ?? null );
			$place   = ( $inputs['latitude'] ?? '' ) . ',' . ( $inputs['longitude'] ?? '' );
			$first ??= $its_day;
			if ( $its_day !== $first || ( ! isset( $places[ $place ] ) && count( $places ) >= self::PLACES_A_CALL ) ) {
				continue;
			}
			$places[ $place ] = true;
			$batch[]          = $catch_id;
		}

		return $batch;
	}

	/**
	 * When the next catch is due, by the soonest, for a source that's on.
	 *
	 * @return int|null The moment, as a Unix time, or null if none waits.
	 */
	private static function next_due(): ?int {
		$soonest = null;
		foreach ( array_filter( Conditions::LOOKED_UP, array( self::class, 'is_on' ) ) as $source ) {
			$next = get_posts(
				array(
					'post_type'      => Catches::POST_TYPE,
					'post_status'    => 'any',
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
					'meta_key'       => self::DUE_KEYS[ $source ], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Once a run of the job.
					'orderby'        => 'meta_value_num',
					'order'          => 'ASC',
				)
			);
			if ( $next ) {
				$due     = (int) get_post_meta( (int) $next[0], self::DUE_KEYS[ $source ], true );
				$soonest = null === $soonest ? $due : min( $soonest, $due );
			}
		}

		return $soonest;
	}

	/**
	 * Whether a source is looked up: whether its setting is ticked.
	 *
	 * @param string $source Conditions::WEATHER or Conditions::WATER.
	 */
	public static function is_on( string $source ): bool {
		return Conditions::WATER === $source ? Settings::looks_up_gauges() : Settings::looks_up_weather();
	}

	/**
	 * Whether the queue has stopped trying to look up a catch's conditions from a source, after
	 * failing so many times for the same inputs.
	 *
	 * @param int $tries How many tries have failed (see Conditions::note_failure()).
	 */
	public static function stopped_trying( int $tries ): bool {
		return $tries >= self::MOST_TRIES;
	}

	/**
	 * Sets when a catch is due to be looked up from a source.
	 *
	 * @param int    $catch_id The catch's ID.
	 * @param string $source   Conditions::WEATHER or Conditions::WATER.
	 * @param int    $at       When, as a Unix time.
	 */
	private static function make_due( int $catch_id, string $source, int $at ): void {
		update_post_meta( $catch_id, self::DUE_KEYS[ $source ], (string) $at );
	}

	/**
	 * Makes sure the job runs by a moment: it's scheduled then, unless it already runs sooner.
	 *
	 * @param int $at The moment, as a Unix time.
	 */
	private static function schedule( int $at ): void {
		$next = wp_next_scheduled( self::JOB );
		if ( false !== $next && $next <= $at ) {
			return;
		}
		if ( false !== $next ) {
			wp_unschedule_event( $next, self::JOB );
		}
		wp_schedule_single_event( $at, self::JOB );
	}
}
