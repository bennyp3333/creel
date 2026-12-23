<?php
/**
 * Public_Stats class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * What the public may see of the journal's stats, as Public_View gives them, of its published
 * catches and fishing sessions only: each species' personal best, the Stats page's totals, catches
 * by month, catches by moon phase and species table for all time or one year, and a species' page's
 * figures. Pure: Public_View reads what it counts.
 *
 * A catch counts in the year and month of its local date, and in its moon phase, and a session on
 * its start date, blank ones too. A day fished is a local date with a session or a catch, counted
 * once: in its date's month, and in each moon phase its catches were caught in, or with none, as
 * a blank session's day has, in the phase at its midday (decided in #225). In one year's view, a
 * new species is one whose earliest catch falls in that year, and a species' best is the first of
 * that year's catches in the Biggest sort, never the angler's pick (see Catch_Filters).
 */
final class Public_Stats {

	/**
	 * Holds the stats.
	 *
	 * @param array<int, int>    $personal_bests Each species' personal best: the catch's ID, by the species' term ID. A
	 *                                           species with no published catch that has a size, and no hand pick, has none.
	 * @param array[]            $catches        Each published catch, newest first, as an array{id: int, species: int,
	 *                                           local_date: string, length_cm: ?float, weight_kg: ?float,
	 *                                           estimated_length_cm: ?float, estimated_weight_kg: ?float, moon_phase:
	 *                                           string}: its ID, its species' term ID (0 for none), its local date as
	 *                                           YYYY-MM-DD, its sizes taken and estimated, each null for none, and its
	 *                                           moon phase, one of Sun_Moon::MOON_PHASES, as the Moon filter matches it
	 *                                           ('' for none, as a catch with no date has).
	 * @param array[]            $sessions       Each published fishing session's day, as an array{local_date: string,
	 *                                           midday_phase: string}: its start date, as YYYY-MM-DD, and the moon
	 *                                           phase at that day's midday by the session's clock, one of
	 *                                           Sun_Moon::MOON_PHASES ('' for none, as a session with no date has).
	 * @param array<int, string> $species_names  Each species' name, as plain text, by its term ID.
	 */
	public function __construct(
		public readonly array $personal_bests,
		private readonly array $catches,
		private readonly array $sessions,
		private readonly array $species_names,
	) {}

	/**
	 * Whether a catch is its species' personal best, which only a published catch can be.
	 *
	 * @param int $catch_id The catch's ID.
	 */
	public function is_personal_best( int $catch_id ): bool {
		return in_array( $catch_id, $this->personal_bests, true );
	}

	/**
	 * Each year with catches, the newest first.
	 *
	 * @return int[]
	 */
	public function years(): array {
		$years = array_unique( array_filter( array_map( array( self::class, 'year_of' ), array_column( $this->catches, 'local_date' ) ) ) );
		rsort( $years );

		return array_values( $years );
	}

	/**
	 * The totals for all time or one year: how many catches, species, fishing sessions and days
	 * fished, and in one year's view how many new species.
	 *
	 * @param int $year The year, or 0 for all time.
	 * @return array{catches: int, species: int, sessions: int, days_fished: int, new_species: int}
	 *         The counts; new_species is 0 for all time.
	 */
	public function totals( int $year ): array {
		$catches = $this->catches_in( $year );
		$species = array_unique( array_filter( array_column( $catches, 'species' ) ) );

		return array(
			'catches'     => count( $catches ),
			'species'     => count( $species ),
			'sessions'    => count( $this->sessions_in( $year ) ),
			'days_fished' => count( $this->days_fished_in( $year ) ),
			'new_species' => 0 === $year ? 0 : count( array_intersect( $species, array_keys( $this->first_years(), $year, true ) ) ),
		);
	}

	/**
	 * The Stats page's catches by month for all time or one year, January first: a year's twelve
	 * months, or in all time each calendar month summed over every year, so there are always
	 * twelve. A catch and a day fished count in the month of their date. In one year's view, a
	 * month after today's with no catches is still to come; all time has none.
	 *
	 * @param int    $year  The year, or 0 for all time.
	 * @param string $today The site's local date, as YYYY-MM-DD.
	 * @return array[] Twelve rows, each an array{month: int, caught: int, days_fished: int, to_come:
	 *                 bool}: the month, 1 for January; how many were caught then; its days fished;
	 *                 and whether it's still to come.
	 */
	public function months( int $year, string $today ): array {
		$caught = array_count_values( array_map( array( self::class, 'month_of' ), array_column( $this->catches_in( $year ), 'local_date' ) ) );
		$days   = array_count_values( array_map( array( self::class, 'month_of' ), $this->days_fished_in( $year ) ) );

		$months = array();
		foreach ( range( 1, 12 ) as $month ) {
			$months[] = array(
				'month'       => $month,
				'caught'      => $caught[ $month ] ?? 0,
				'days_fished' => $days[ $month ] ?? 0,
				'to_come'     => 0 !== $year && ! isset( $caught[ $month ] ) && sprintf( '%04d-%02d', $year, $month ) > substr( $today, 0, 7 ),
			);
		}

		return $months;
	}

	/**
	 * The Stats page's catches by moon phase for all time or one year, in the moon's order from new
	 * (Sun_Moon::MOON_PHASES), so there are always eight. A catch counts in the phase the Moon
	 * filter matches it on, so a phase's count is what its link lists; one with no phase, as a catch
	 * with no date has, counts in none.
	 *
	 * A day fished counts once in each phase its catches were caught in, so a day whose catches
	 * fall either side of a phase's edge counts in both. A day with none, such as a blank session's,
	 * counts in the phase at its midday, so a phase with catches always has days behind it.
	 *
	 * @param int $year The year, or 0 for all time.
	 * @return array[] Eight rows, each an array{phase: string, caught: int, days_fished: int}: the
	 *                 phase, how many were caught in it, and its days fished.
	 */
	public function moon_phases( int $year ): array {
		$catches = $this->catches_in( $year );
		$caught  = array_count_values( array_column( $catches, 'moon_phase' ) );

		// Each day fished's phases, by its date: its catches', or else its first session's midday's.
		$phases_of = array();
		foreach ( $catches as $one ) {
			if ( '' !== $one['local_date'] && '' !== $one['moon_phase'] ) {
				$phases_of[ $one['local_date'] ][ $one['moon_phase'] ] = true;
			}
		}
		foreach ( $this->sessions_in( $year ) as $session ) {
			if ( '' !== $session['local_date'] && '' !== $session['midday_phase'] && ! isset( $phases_of[ $session['local_date'] ] ) ) {
				$phases_of[ $session['local_date'] ] = array( $session['midday_phase'] => true );
			}
		}
		$days = array_count_values( array_merge( ...array_map( 'array_keys', array_values( $phases_of ) ) ) );

		return array_map(
			static fn( string $phase ): array => array(
				'phase'       => $phase,
				'caught'      => $caught[ $phase ] ?? 0,
				'days_fished' => $days[ $phase ] ?? 0,
			),
			Sun_Moon::MOON_PHASES
		);
	}

	/**
	 * The Stats page's species table for all time or one year: each species caught then, the most
	 * caught first, then A to Z.
	 *
	 * Each row is an array{species: int, caught: int, best: ?array, new: bool, personal_best:
	 * bool}: the species' term ID; how many were caught; its best fish, as the constructor takes
	 * catches, or null for none; whether it was first caught in the year shown (never in all
	 * time); and whether its best is its all-time personal best. All time's best is the personal
	 * best, the angler's pick or creel's; a year's is the first of the year's catches in the
	 * Biggest sort, so a fish with no size is never one.
	 *
	 * @param int $year The year, or 0 for all time.
	 * @return array[] The rows, in order.
	 */
	public function species_table( int $year ): array {
		$catches = array_values( array_filter( $this->catches_in( $year ), static fn( array $caught ): bool => (bool) $caught['species'] ) );
		$by_id   = array_column( $this->catches, null, 'id' );
		$bests   = 0 === $year ? $this->personal_bests : Catch_Filters::creels_picks( $catches );
		$first   = $this->first_years();

		$rows = array();
		foreach ( array_count_values( array_column( $catches, 'species' ) ) as $species => $caught ) {
			$best   = $by_id[ $bests[ $species ] ?? 0 ] ?? null;
			$rows[] = array(
				'species'       => $species,
				'caught'        => $caught,
				'best'          => $best,
				'new'           => 0 !== $year && ( $first[ $species ] ?? 0 ) === $year,
				'personal_best' => null !== $best && ( $this->personal_bests[ $species ] ?? 0 ) === $best['id'],
			);
		}
		usort(
			$rows,
			function ( array $one, array $other ): int {
				if ( $one['caught'] !== $other['caught'] ) {
					return $other['caught'] <=> $one['caught'];
				}
				$by_name = strnatcasecmp( $this->species_names[ $one['species'] ] ?? '', $this->species_names[ $other['species'] ] ?? '' );

				return 0 !== $by_name ? $by_name : $one['species'] <=> $other['species'];
			}
		);

		return $rows;
	}

	/**
	 * The figures on a species' page, of all time: how many were caught, and its personal best.
	 *
	 * @param int $species_id The species' term ID.
	 * @return array{caught: int, personal_best: ?array} The count, and the personal best, as the
	 *         constructor takes catches, or null for none.
	 */
	public function species_figures( int $species_id ): array {
		$best_id = $this->personal_bests[ $species_id ] ?? 0;
		$caught  = array_values( array_filter( $this->catches, static fn( array $one ): bool => $species_id === $one['species'] ) );

		return array(
			'caught'        => count( $caught ),
			'personal_best' => array_column( $caught, null, 'id' )[ $best_id ] ?? null,
		);
	}

	/**
	 * The catches of all time or one year.
	 *
	 * @param int $year The year, or 0 for all time.
	 * @return array[] The catches, as the constructor takes them, in its order.
	 */
	private function catches_in( int $year ): array {
		return array_values( array_filter( $this->catches, static fn( array $caught ): bool => self::is_in( $caught['local_date'], $year ) ) );
	}

	/**
	 * The published fishing sessions' days in all time or one year.
	 *
	 * @param int $year The year, or 0 for all time.
	 * @return array[] Each session's day, as the constructor takes them.
	 */
	private function sessions_in( int $year ): array {
		return array_values( array_filter( $this->sessions, static fn( array $session ): bool => self::is_in( $session['local_date'], $year ) ) );
	}

	/**
	 * The days fished in all time or one year: each local date with a session or a catch, once.
	 *
	 * @param int $year The year, or 0 for all time.
	 * @return string[] The dates, as YYYY-MM-DD.
	 */
	private function days_fished_in( int $year ): array {
		return array_values( array_unique( array_filter( array( ...array_column( $this->catches_in( $year ), 'local_date' ), ...array_column( $this->sessions_in( $year ), 'local_date' ) ) ) ) );
	}

	/**
	 * Whether a date falls in all time or one year.
	 *
	 * @param string $date The date, as YYYY-MM-DD, or ''.
	 * @param int    $year The year, or 0 for all time.
	 */
	private static function is_in( string $date, int $year ): bool {
		return 0 === $year || self::year_of( $date ) === $year;
	}

	/**
	 * The year each species was first caught.
	 *
	 * @return array<int, int> The year, by the species' term ID.
	 */
	private function first_years(): array {
		$first = array();
		foreach ( $this->catches as $caught ) {
			$year = self::year_of( $caught['local_date'] );
			if ( $caught['species'] && $year && ( ! isset( $first[ $caught['species'] ] ) || $year < $first[ $caught['species'] ] ) ) {
				$first[ $caught['species'] ] = $year;
			}
		}

		return $first;
	}

	/**
	 * A date's year.
	 *
	 * @param string $date The date, as YYYY-MM-DD, or ''.
	 * @return int The year, or 0 for no date.
	 */
	private static function year_of( string $date ): int {
		return (int) substr( $date, 0, 4 );
	}

	/**
	 * A date's month.
	 *
	 * @param string $date The date, as YYYY-MM-DD, or ''.
	 * @return int The month, 1 for January, or 0 for no date.
	 */
	private static function month_of( string $date ): int {
		return (int) substr( $date, 5, 2 );
	}
}
