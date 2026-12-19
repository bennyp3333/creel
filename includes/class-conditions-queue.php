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
 * The background queue that looks up catches' conditions from outside services: for now, their
 * weather from Open-Meteo (see Weather_Source), while Settings › creel's "Look up the weather" is
 * ticked (decided in #100). It never asks while a catch saves or a page shows, only in a WP-Cron job
 * (creel_look_up_conditions) of small batches that takes the Lock, as web versions do.
 *
 * A catch waits in the queue from when it's due, as a Unix time in its _creel_weather_due meta:
 * - soon after it's saved, drafts included, when what's asked for its weather changed (see
 *   Conditions::weather_inputs()): its hour, or its position rounded to 2 decimals;
 * - when the setting is ticked, for every catch whose weather isn't found yet;
 * - after a failed lookup, or one Open-Meteo had no values for yet, later each time: 15 minutes,
 *   then twice as long, up to a day, until it stops after MOST_TRIES.
 *
 * Each call asks for the catches waiting from one fishing session on one day (or lone ones on one
 * day), at each of their places, so one call serves several.
 */
final class Conditions_Queue {

	/**
	 * The job's hook.
	 */
	public const JOB = 'creel_look_up_conditions';

	/**
	 * When a catch is due to have its weather looked up, as a Unix time.
	 */
	private const DUE_KEY = '_creel_weather_due';

	/**
	 * The lock the job takes, and how long until a lock left by a request that died is taken over.
	 */
	public const LOCK          = 'creel_conditions_lock';
	private const LOCK_EXPIRES = 15 * MINUTE_IN_SECONDS;

	/**
	 * How many calls a run of the job makes at most, so each stays short and they're paced.
	 */
	private const CALLS_A_RUN = 5;

	/**
	 * How many places one call asks for at most.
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
	 * Registers the queue's note on catches, to declare it (ADR 0001), kept out of REST. Hooked to
	 * init.
	 */
	public static function register(): void {
		register_post_meta(
			Catches::POST_TYPE,
			self::DUE_KEY,
			array(
				'type'         => 'string',
				'single'       => true,
				'show_in_rest' => false,
			)
		);
	}

	/**
	 * Queues a catch whose weather inputs changed, and forgets the weather found for the old ones.
	 * Catches calls it whenever a catch is saved. While the setting is off, the catch waits for it
	 * to be ticked (see queue_all()).
	 *
	 * @param int $catch_id The catch's ID.
	 */
	public static function queue_if_changed( int $catch_id ): void {
		$inputs = Conditions::weather_inputs( $catch_id );
		if ( ( Conditions::weather_record( $catch_id )['inputs'] ?? null ) === $inputs ) {
			return;
		}

		if ( null === $inputs ) {
			Conditions::forget_weather( $catch_id );
			delete_post_meta( $catch_id, self::DUE_KEY );
			return;
		}
		Conditions::wait_for_weather( $catch_id, $inputs );
		if ( Settings::looks_up_weather() ) {
			self::make_due( $catch_id, time() );
			self::schedule( time() );
		} else {
			delete_post_meta( $catch_id, self::DUE_KEY );
		}
	}

	/**
	 * Queues every catch in the journal whose weather isn't found for what it has now, trashed
	 * ones aside, with no tries made yet. Settings calls it when "Look up the weather" is ticked.
	 */
	public static function queue_all(): void {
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
			$inputs = Conditions::weather_inputs( $catch_id );
			$record = Conditions::weather_record( $catch_id );
			if ( null === $inputs || ( $record && $record['inputs'] === $inputs && isset( $record['found_at'] ) ) ) {
				continue;
			}
			Conditions::wait_for_weather( $catch_id, $inputs );
			self::make_due( $catch_id, time() );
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
		if ( null !== $next && Settings::looks_up_weather() ) {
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
	 * Looks up the catches due by a moment, a few calls' worth, then has the job come back when the
	 * next is due. Does nothing while the setting is off, and comes back later while another request
	 * holds the lock.
	 *
	 * @param int $now The moment, as a Unix time: now, but for a test of what happens later.
	 */
	public static function look_up_due( int $now ): void {
		if ( ! Settings::looks_up_weather() ) {
			return;
		}
		if ( ! Lock::take( self::LOCK, self::LOCK_EXPIRES ) ) {
			self::schedule( $now + MINUTE_IN_SECONDS );
			return;
		}
		try {
			for ( $call = 0; $call < self::CALLS_A_RUN; $call++ ) {
				$catch_ids = self::next_batch( $now );
				if ( ! $catch_ids ) {
					break;
				}
				self::look_up( $catch_ids, $now );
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
	 * Looks up some catches' weather in one call, and keeps what it finds or notes the failure.
	 *
	 * @param int[] $catch_ids The catches.
	 * @param int   $now       The moment, as a Unix time.
	 */
	private static function look_up( array $catch_ids, int $now ): void {
		$asks   = array();
		$places = array();
		foreach ( $catch_ids as $catch_id ) {
			$inputs = Conditions::weather_inputs( $catch_id );
			// A catch saved since it was queued was queued again, or left, by its save.
			if ( null === $inputs || ( Conditions::weather_record( $catch_id )['inputs'] ?? null ) !== $inputs ) {
				delete_post_meta( $catch_id, self::DUE_KEY );
				continue;
			}
			$place = array( $inputs['latitude'], $inputs['longitude'] );
			$index = array_search( $place, $places, true );
			if ( false === $index ) {
				$index    = count( $places );
				$places[] = $place;
			}
			$asks[ $catch_id ] = array( $inputs, $index );
		}
		if ( ! $asks ) {
			return;
		}

		$answer = Weather_Source::ask( $places, array_map( static fn( array $ask ): int => $ask[0]['hour'], $asks ) );
		foreach ( $asks as $catch_id => list( $inputs, $index ) ) {
			$found = null === $answer ? null : Weather_Source::at_hour( $answer[ $index ], $inputs['hour'] );
			if ( null !== $found ) {
				Conditions::keep_weather( $catch_id, $inputs, $found, $now );
				delete_post_meta( $catch_id, self::DUE_KEY );
				continue;
			}

			$tries = Conditions::note_weather_failure( $catch_id, $inputs, null === $answer ? Conditions::NO_ANSWER : Conditions::NOT_YET, $now );
			if ( $tries >= self::MOST_TRIES ) {
				delete_post_meta( $catch_id, self::DUE_KEY );
			} else {
				self::make_due( $catch_id, $now + min( self::FIRST_WAIT * 2 ** ( $tries - 1 ), self::LONGEST_WAIT ) );
			}
		}
	}

	/**
	 * The catches the next call looks up: those due by a moment from the same fishing session (or
	 * none) on the same day as the one waiting longest, at up to PLACES_A_CALL places.
	 *
	 * @param int $now The moment, as a Unix time.
	 * @return int[] Their IDs, or none if none is due.
	 */
	private static function next_batch( int $now ): array {
		$due = get_posts(
			array(
				'post_type'      => Catches::POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => 100,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Run a few times a run of the job.
					'due' => array(
						'key'     => self::DUE_KEY,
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
		$day    = null;
		foreach ( $due as $catch_id ) {
			$fields = Catches::get( $catch_id );
			$inputs = Conditions::weather_inputs( $catch_id );
			if ( ! $fields || null === $inputs ) {
				// Nothing to look up: its save left the queue's note behind.
				delete_post_meta( $catch_id, self::DUE_KEY );
				continue;
			}
			$its_day = array( $fields->session, $fields->local_date );
			$place   = $inputs['latitude'] . ',' . $inputs['longitude'];
			$day   ??= $its_day;
			if ( $its_day !== $day || ( ! isset( $places[ $place ] ) && count( $places ) >= self::PLACES_A_CALL ) ) {
				continue;
			}
			$places[ $place ] = true;
			$batch[]          = $catch_id;
		}

		return $batch;
	}

	/**
	 * When the next catch is due, by the soonest.
	 *
	 * @return int|null The moment, as a Unix time, or null if none waits.
	 */
	private static function next_due(): ?int {
		$next = get_posts(
			array(
				'post_type'      => Catches::POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_key'       => self::DUE_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Once a run of the job.
				'orderby'        => 'meta_value_num',
				'order'          => 'ASC',
			)
		);

		return $next ? (int) get_post_meta( (int) $next[0], self::DUE_KEY, true ) : null;
	}

	/**
	 * Sets when a catch is due.
	 *
	 * @param int $catch_id The catch's ID.
	 * @param int $at       When, as a Unix time.
	 */
	private static function make_due( int $catch_id, int $at ): void {
		update_post_meta( $catch_id, self::DUE_KEY, (string) $at );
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
