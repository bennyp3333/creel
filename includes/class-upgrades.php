<?php
/**
 * Upgrades class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * Upgrades a journal's stored data after creel is updated, so a release can change how data is
 * stored without stranding what's already there.
 *
 * The journal's data version (Settings::data_version()) says what shape its data is in. This
 * creel's code expects the highest version in steps(). On the first page load after any kind of
 * update (creel's updater, a zip upload or WP-CLI), and on activation, a journal at a lower version
 * runs the missing steps in order, by themselves: as much as one batch of records in that request,
 * then the rest in background batches (WP-Cron), while the site keeps working.
 *
 * A step that fails stays unfinished, with the record it stopped at, and later steps wait. creel
 * keeps running meanwhile. Try again carries on from that record.
 */
final class Upgrades {

	/**
	 * The WP-Cron job that carries an upgrade on in the background.
	 */
	public const JOB = 'creel_upgrade_journal';

	/**
	 * The option that holds the upgrade underway: the step, the last record it upgraded, how many
	 * it has done out of how many, and what failed if it stopped. Not loaded on every page.
	 */
	private const STATE = 'creel_upgrade';

	/**
	 * The option that, while it exists, says one request is upgrading the journal, and since when.
	 */
	private const LOCK = 'creel_upgrade_lock';

	/**
	 * How long a lock is kept before it's taken as left by a request that died, in seconds.
	 */
	private const LOCK_EXPIRES = 300;

	/**
	 * How many records make one batch: the most a page load upgrades.
	 */
	private const BATCH = 50;

	/**
	 * How long one background run goes on before it leaves the rest to the next, in seconds.
	 */
	private const BACKGROUND_SECONDS = 20;

	/**
	 * The record a step is upgrading, with the upgrade as it stood before it, while the step
	 * upgrades it: what after_crash() saves if PHP stops there.
	 *
	 * @var array{state: array<string, mixed>, step: Upgrade_Step, record: int}|null
	 */
	private static ?array $upgrading = null;

	/**
	 * Whether after_crash() is registered for this request.
	 *
	 * @var bool
	 */
	private static bool $watching = false;

	/**
	 * The data version this creel's code expects: the highest step's, or 1 before there are steps.
	 */
	public static function code_version(): int {
		return max( array( 1, ...array_keys( self::steps() ) ) );
	}

	/**
	 * Starts the upgrade a journal at a lower data version needs, or keeps it going. A failed
	 * upgrade waits for Try again. Hooked to wp_loaded, so it runs on every request, and called on
	 * activation.
	 */
	public static function check(): void {
		if ( Settings::data_version() >= self::code_version() ) {
			return;
		}

		$state = self::state();
		if ( null === $state ) {
			self::carry_on( self::BATCH, INF );
		} elseif ( ! isset( $state['failed'] ) ) {
			self::keep_going();
		}
	}

	/**
	 * Carries the upgrade on in the background for a while, then leaves the rest to the next run.
	 * Hooked to the creel_upgrade_journal job.
	 */
	public static function run_in_background(): void {
		self::carry_on( PHP_INT_MAX, self::BACKGROUND_SECONDS );
	}

	/**
	 * Carries a failed upgrade on from the record it stopped at, as a page load starts one.
	 */
	public static function try_again(): void {
		if ( Settings::data_version() >= self::code_version() ) {
			return;
		}

		// No background run goes on while the upgrade has failed, so the failure can be let go of here.
		$state = self::state();
		if ( isset( $state['failed'] ) && '' === $state['failed']['record'] ) {
			// It stopped before reaching a record, such as while counting them: the step starts over.
			delete_option( self::STATE );
		} elseif ( isset( $state['failed'] ) ) {
			unset( $state['failed'] );
			self::save( $state );
		}
		self::carry_on( self::BATCH, INF );
	}

	/**
	 * Where the journal's data stands.
	 */
	public static function status(): Upgrade_Status {
		$stored = Settings::data_version();
		if ( $stored > self::code_version() ) {
			return new Upgrade_Status( Upgrade_Status::NEWER, newer_release: Settings::data_version_release() );
		}
		if ( self::code_version() === $stored ) {
			return new Upgrade_Status( Upgrade_Status::CURRENT );
		}

		$state = self::state();
		if ( isset( $state['failed'] ) ) {
			return new Upgrade_Status( Upgrade_Status::FAILED, failed_at: $state['failed']['record'], error: $state['failed']['error'] );
		}

		$step = null !== $state ? self::step( $state['step'] ) : null;

		return new Upgrade_Status(
			Upgrade_Status::UNDERWAY,
			progress: $step ? $step->progress( $state['done'], max( $state['total'], $state['done'] ) ) : ''
		);
	}

	/**
	 * The steps, each under the data version it brings the journal to, from 2 up with none missing.
	 * A step, once released, is never changed or removed: a journal may still be waiting for it.
	 *
	 * Tests add made-up steps through the creel_upgrade_steps filter. Nothing else should.
	 *
	 * @return array<int, Upgrade_Step>
	 */
	private static function steps(): array {
		// None yet: the first release's journal is data version 1. The first step goes in as
		// 2 => new A_Step(), where A_Step implements Upgrade_Step.
		$steps = array();

		return (array) apply_filters( 'creel_upgrade_steps', $steps );
	}

	/**
	 * Carries the upgrade on, starting it if it hasn't started: upgrades records until there's no
	 * more to do, a step fails, or a limit is reached, then leaves the rest to the background. Does
	 * nothing while another request is upgrading.
	 *
	 * @param int   $most_records How many records to upgrade at most.
	 * @param float $most_seconds How long to go on starting batches, in seconds.
	 */
	private static function carry_on( int $most_records, float $most_seconds ): void {
		if ( ! self::lock() ) {
			return;
		}
		if ( ! self::$watching ) {
			register_shutdown_function( static fn() => self::after_crash() );
			self::$watching = true;
		}

		try {
			// A run left over from an upgrade that has finished meanwhile finds nothing to do.
			if ( Settings::data_version() >= self::code_version() ) {
				return;
			}
			$state = self::state() ?? self::start_step( Settings::data_version() + 1 );

			$started = microtime( true );
			$done    = 0;
			while ( null !== $state && ! isset( $state['failed'] ) ) {
				$limit = min( self::BATCH, $most_records - $done );
				if ( $limit < 1 || microtime( true ) - $started > $most_seconds ) {
					break;
				}

				list( $state, $upgraded ) = self::run_batch( $state, $limit );
				$done                    += $upgraded;
			}

			if ( null !== $state && ! isset( $state['failed'] ) ) {
				self::keep_going();
			}
		} finally {
			self::unlock();
		}
	}

	/**
	 * Upgrades one batch of the step underway, stopping at a record that fails. Once the step has
	 * no records left, it records the new data version and starts the next step.
	 *
	 * @param array<string, mixed> $state The upgrade underway.
	 * @param int                  $limit How many records to upgrade at most.
	 * @return array{0: array<string, mixed>|null, 1: int} The upgrade underway after the batch, or
	 *                                                     null once there's none, and how many
	 *                                                     records the batch upgraded.
	 */
	private static function run_batch( array $state, int $limit ): array {
		$step     = self::step( $state['step'] );
		$upgraded = 0;
		try {
			$records = $step ? $step->records_after( $state['after'], $limit ) : self::no_step( $state['step'] );
		} catch ( \Throwable $problem ) {
			return array( self::fail( $state, '', $problem ), $upgraded );
		}

		foreach ( $records as $record ) {
			self::$upgrading = array(
				'state'  => $state,
				'step'   => $step,
				'record' => $record,
			);
			try {
				$step->upgrade( $record );
			} catch ( \Throwable $problem ) {
				self::$upgrading = null;

				return array( self::fail( $state, self::name_of( $step, $record ), $problem ), $upgraded );
			}
			self::$upgrading = null;
			unset( $state['crashed_at'] );
			$state['after'] = $record;
			++$state['done'];
			++$upgraded;
		}

		if ( count( $records ) < $limit ) {
			Settings::set_data_version( $state['step'] );
			if ( $state['step'] >= self::code_version() ) {
				delete_option( self::STATE );

				return array( null, $upgraded );
			}

			return array( self::start_step( $state['step'] + 1 ), $upgraded );
		}

		self::save( $state );

		return array( $state, $upgraded );
	}

	/**
	 * Starts a step: counts what it goes through and saves where it is.
	 *
	 * @param int $version The data version the step brings the journal to.
	 * @return array<string, mixed> The upgrade underway.
	 */
	private static function start_step( int $version ): array {
		$state = array(
			'step'  => $version,
			'after' => 0,
			'done'  => 0,
			'total' => 0,
		);

		$step = self::step( $version );
		try {
			$state['total'] = $step ? $step->count() : self::no_step( $version );
		} catch ( \Throwable $problem ) {
			return self::fail( $state, '', $problem );
		}
		self::save( $state );

		return $state;
	}

	/**
	 * The step that brings the journal to a data version.
	 *
	 * @param int $version The data version.
	 * @return Upgrade_Step|null The step, or null if this creel has none.
	 */
	private static function step( int $version ): ?Upgrade_Step {
		$step = self::steps()[ $version ] ?? null;

		return $step instanceof Upgrade_Step ? $step : null;
	}

	/**
	 * Stops at a step this creel doesn't have, which a step list with a gap would leave out.
	 *
	 * @param int $version The data version the step would bring the journal to.
	 * @throws \UnexpectedValueException Always.
	 */
	private static function no_step( int $version ): never {
		/* translators: %d: a data version, such as 3. */
		throw new \UnexpectedValueException( sprintf( esc_html__( 'This copy of creel has no step to data version %d.', 'creel' ), (int) $version ) );
	}

	/**
	 * Keeps how far the upgrade got if PHP stopped while a step upgraded a record, as it does when
	 * a request runs out of memory or time, which no step can catch. The next run carries on from
	 * that record; if it stops PHP again, the step fails there, naming it. Runs as PHP shuts down.
	 */
	private static function after_crash(): void {
		$error = error_get_last();
		if ( null === self::$upgrading || null === $error || ! in_array( $error['type'], array( E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR ), true ) ) {
			return;
		}

		$state           = self::$upgrading['state'];
		$record          = self::$upgrading['record'];
		$step            = self::$upgrading['step'];
		self::$upgrading = null;
		if ( ( $state['crashed_at'] ?? null ) === $record ) {
			self::fail( $state, self::name_of( $step, $record ), new \ErrorException( $error['message'] ) );
		} else {
			$state['crashed_at'] = $record;
			self::save( $state );
			self::keep_going();
		}
		self::unlock();
	}

	/**
	 * A record as the failure notice names it.
	 *
	 * @param Upgrade_Step $step   The step that stopped at it.
	 * @param int          $record The record's ID.
	 */
	private static function name_of( Upgrade_Step $step, int $record ): string {
		try {
			return $step->record_name( $record );
		} catch ( \Throwable $unnamed ) {
			/* translators: %d: the ID of what the upgrade stopped at. */
			return sprintf( __( 'ID %d', 'creel' ), $record );
		}
	}

	/**
	 * Stops the step underway at a problem, keeping what it has done.
	 *
	 * @param array<string, mixed> $state   The upgrade underway.
	 * @param string               $record  The record it stopped at, as the failure notice names it, or ''.
	 * @param \Throwable           $problem What went wrong.
	 * @return array<string, mixed> The upgrade, failed.
	 */
	private static function fail( array $state, string $record, \Throwable $problem ): array {
		$state['failed'] = array(
			'record' => $record,
			'error'  => $problem->getMessage(),
		);
		self::save( $state );

		return $state;
	}

	/**
	 * Makes sure the background job will carry the upgrade on.
	 */
	private static function keep_going(): void {
		if ( ! wp_next_scheduled( self::JOB ) ) {
			wp_schedule_single_event( time(), self::JOB );
		}
	}

	/**
	 * The upgrade underway, or null if none has started. An upgrade saved for any step but the
	 * journal's next was left by another copy of creel, such as a newer one put back to this one,
	 * so it's taken as none: the next step starts over.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function state(): ?array {
		$state = get_option( self::STATE );

		return is_array( $state ) && Settings::data_version() + 1 === ( $state['step'] ?? null ) ? $state : null;
	}

	/**
	 * Saves the upgrade underway.
	 *
	 * @param array<string, mixed> $state The upgrade underway.
	 */
	private static function save( array $state ): void {
		update_option( self::STATE, $state, false );
	}

	/**
	 * Takes the lock that lets one request at a time upgrade the journal, as WordPress's own
	 * upgrader does: adding the lock's row fails while another request holds it. A lock older than
	 * LOCK_EXPIRES was left by a request that died, and is taken over.
	 *
	 * @return bool Whether this request holds the lock.
	 */
	private static function lock(): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Adding the row is the lock, so it can't go through the options cache.
		if ( $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} ( option_name, option_value, autoload ) VALUES ( %s, %s, 'off' )", self::LOCK, (string) time() ) ) ) {
			return true;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The lock is read where it was written.
		$since = (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::LOCK ) );
		if ( $since > time() - self::LOCK_EXPIRES ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Taken over only if it's still the old lock.
		return (bool) $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", (string) time(), self::LOCK, (string) $since ) );
	}

	/**
	 * Lets go of the lock.
	 */
	private static function unlock(): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The lock never goes through the options cache.
		$wpdb->delete( $wpdb->options, array( 'option_name' => self::LOCK ) );
	}
}
