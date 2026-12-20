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
 * catches and fishing sessions only: each species' personal best, and the Stats page's totals for
 * all time or one year. Pure: Public_View reads what it counts.
 *
 * A catch counts in the year of its local date, and a session on its start date, blank ones too.
 * A day fished is a local date with a session or a catch, counted once. In one year's view, a new
 * species is one whose earliest catch falls in that year.
 */
final class Public_Stats {

	/**
	 * Holds the stats.
	 *
	 * @param array<int, int>                                     $personal_bests Each species' personal best: the catch's ID, by the
	 *                                                                            species' term ID. A species with no published catch
	 *                                                                            that has a size has none.
	 * @param array<int, array{species: int, local_date: string}> $catches        Each published catch's species' term ID (0 for
	 *                                                                            none) and local date, as YYYY-MM-DD.
	 * @param string[]                                            $session_dates  Each published fishing session's start date, as
	 *                                                                            YYYY-MM-DD.
	 */
	public function __construct(
		public readonly array $personal_bests,
		private readonly array $catches,
		private readonly array $session_dates,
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
		$in_year  = static fn( string $date ): bool => 0 === $year || self::year_of( $date ) === $year;
		$catches  = array_values( array_filter( $this->catches, static fn( array $caught ): bool => $in_year( $caught['local_date'] ) ) );
		$species  = array_unique( array_filter( array_column( $catches, 'species' ) ) );
		$sessions = array_values( array_filter( $this->session_dates, $in_year ) );

		return array(
			'catches'     => count( $catches ),
			'species'     => count( $species ),
			'sessions'    => count( $sessions ),
			'days_fished' => count( array_unique( array_filter( array( ...array_column( $catches, 'local_date' ), ...$sessions ) ) ) ),
			'new_species' => 0 === $year ? 0 : count( array_intersect( $species, array_keys( $this->first_years(), $year, true ) ) ),
		);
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
}
