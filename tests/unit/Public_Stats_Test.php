<?php
/**
 * Tests for the Stats page's totals: catches, species, fishing sessions and days fished, for all
 * time or one year, and the years a visitor picks from; its catches by month and by moon phase, and
 * its species table.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Public_Stats;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * A catch counts in the year and month of its local date, and in its moon phase, and a fishing
 * session on its start date, blank ones too. A day fished is a local date with a session or a
 * catch, counted once. In one year's view, a new species is one whose earliest catch falls in that
 * year.
 */
final class Public_Stats_Test extends TestCase {

	/**
	 * Species' term IDs, made up.
	 */
	private const WALLEYE = 11;
	private const PERCH   = 12;
	private const PIKE    = 13;

	public function test_the_years_are_each_year_with_catches_newest_first(): void {
		$stats = $this->journal();

		$this->assertSame( array( 2026, 2025, 2024 ), $stats->years(), 'A year with only a blank session has no catches to pick.' );
	}

	public function test_all_time_counts_every_catch_species_session_and_day_fished(): void {
		$this->assertSame(
			array(
				'catches'     => 6,
				'species'     => 3,
				'sessions'    => 4,
				'days_fished' => 7,
				'new_species' => 0,
			),
			$this->journal()->totals( 0 )
		);
	}

	public function test_a_years_counts_are_of_its_catches_and_sessions_with_its_new_species(): void {
		$this->assertSame(
			array(
				'catches'     => 3,
				'species'     => 2,
				'sessions'    => 2,
				'days_fished' => 3,
				'new_species' => 1,
			),
			$this->journal()->totals( 2026 ),
			'2026 has walleye, first caught in 2024, and pike, first caught then.'
		);
		$this->assertSame(
			array(
				'catches'     => 1,
				'species'     => 1,
				'sessions'    => 1,
				'days_fished' => 1,
				'new_species' => 0,
			),
			$this->journal()->totals( 2025 ),
			'A perch first caught in 2024 is no new species in 2025.'
		);
	}

	public function test_in_a_journals_first_year_every_species_is_new(): void {
		$this->assertSame( 2, $this->journal()->totals( 2024 )['new_species'] );
	}

	public function test_a_year_with_no_catches_counts_its_blank_sessions_alone(): void {
		$this->assertSame(
			array(
				'catches'     => 0,
				'species'     => 0,
				'sessions'    => 1,
				'days_fished' => 1,
				'new_species' => 0,
			),
			$this->journal()->totals( 2023 )
		);
		$this->assertSame(
			array(
				'catches'     => 0,
				'species'     => 0,
				'sessions'    => 0,
				'days_fished' => 0,
				'new_species' => 0,
			),
			$this->journal()->totals( 2031 ),
			'A post\'s year still to come counts nothing yet.'
		);
	}

	public function test_a_years_months_count_its_catches_each_in_the_month_of_its_local_date(): void {
		$months = $this->journal()->months( 2026, '2026-12-22' );

		$this->assertSame( range( 1, 12 ), array_column( $months, 'month' ), 'Twelve months, January first.' );
		$this->assertSame( array( 1, 0, 0, 0, 0, 2, 0, 0, 0, 0, 0, 0 ), $this->caught_by_month( $months ) );
		$this->assertSame( array( 0, 0, 0, 0, 0, 0, 1, 0, 0, 0, 0, 0 ), $this->caught_by_month( $this->journal()->months( 2025, '2026-12-22' ) ) );
	}

	public function test_all_time_sums_each_calendar_month_over_every_year(): void {
		$this->assertSame(
			array( 1, 0, 0, 0, 1, 2, 1, 0, 0, 0, 0, 1 ),
			$this->caught_by_month( $this->journal()->months( 0, '2026-12-22' ) ),
			'2026\'s January and June, 2025\'s July, and 2024\'s May and December.'
		);
	}

	public function test_the_months_after_todays_in_its_year_are_still_to_come(): void {
		$this->assertSame(
			array( 1, 0, 0, 0, 0, 2, null, null, null, null, null, null ),
			$this->caught_by_month( $this->journal()->months( 2026, '2026-06-14' ) ),
			'Today\'s month has come.'
		);
		$this->assertSame( array( 0, 0, 0, 0, 0, 0, 1, 0, 0, 0, 0, 0 ), $this->caught_by_month( $this->journal()->months( 2025, '2026-06-14' ) ), 'A year gone has none to come.' );
		$this->assertSame( array( 1, 0, 0, 0, 1, 2, 1, 0, 0, 0, 0, 1 ), $this->caught_by_month( $this->journal()->months( 0, '2026-06-14' ) ), 'All time has none to come.' );
		$this->assertSame( array_fill( 0, 12, null ), $this->caught_by_month( $this->journal()->months( 2031, '2026-06-14' ) ), 'A post\'s year still to come is all to come.' );

		$ahead = new Public_Stats(
			personal_bests: array(),
			catches: array( $this->caught( 1, self::WALLEYE, '2026-09-01' ) ),
			sessions: array(),
			species_names: array( self::WALLEYE => 'Walleye' ),
		);
		$this->assertSame(
			array( 0, 0, 0, 0, 0, 0, null, null, 1, null, null, null ),
			$this->caught_by_month( $ahead->months( 2026, '2026-06-14' ) ),
			'A catch dated ahead of today still shows.'
		);
	}

	public function test_each_month_counts_its_days_fished_once_however_many_sessions_and_catches_they_held(): void {
		$june = new Public_Stats(
			personal_bests: array(),
			catches: array(
				$this->caught( 1, self::WALLEYE, '2026-06-14' ),
				$this->caught( 2, self::PIKE, '2026-06-14' ),
				$this->caught( 3, self::WALLEYE, '2026-06-20' ),
				$this->caught( 4, self::PERCH, '2025-06-02' ),
				$this->caught( 5, self::PERCH, '' ),
			),
			sessions: array( $this->fished( '2026-06-14' ), $this->fished( '2026-06-14' ), $this->fished( '2026-06-28' ), $this->fished( '2025-06-02' ), $this->fished( '2024-07-04' ) ),
			species_names: array(),
		);

		$this->assertSame(
			array( 0, 0, 0, 0, 0, 3, 0, 0, 0, 0, 0, 0 ),
			$this->days_by_month( $june->months( 2026, '2026-12-22' ) ),
			'June 14 (two catches and two sessions), June 20 (a catch) and June 28 (a blank session).'
		);
		$this->assertSame( array( 0, 0, 0, 0, 0, 1, 0, 0, 0, 0, 0, 0 ), $this->days_by_month( $june->months( 2025, '2026-12-22' ) ) );
		$this->assertSame(
			array( 0, 0, 0, 0, 0, 4, 1, 0, 0, 0, 0, 0 ),
			$this->days_by_month( $june->months( 0, '2026-12-22' ) ),
			'In all time, each calendar month\'s days of every year; 2024\'s blank July 4 too. A catch with no date has no day.'
		);
		$this->assertSame( array( 0, 0, 0, 0, 0, 4, 0, 0, 0, 0, 0, 0 ), $this->caught_by_month( $june->months( 0, '2026-12-22' ) ), 'A blank day adds no catch.' );
	}

	public function test_a_years_days_fished_by_month_are_those_its_totals_count(): void {
		$this->assertSame( array( 1, 0, 0, 0, 0, 1, 0, 1, 0, 0, 0, 0 ), $this->days_by_month( $this->journal()->months( 2026, '2026-12-22' ) ), 'January 3, June 14 and the blank August 30.' );
		$this->assertSame( $this->journal()->totals( 2026 )['days_fished'], array_sum( $this->days_by_month( $this->journal()->months( 2026, '2026-12-22' ) ) ) );
		$this->assertSame( $this->journal()->totals( 0 )['days_fished'], array_sum( $this->days_by_month( $this->journal()->months( 0, '2026-12-22' ) ) ) );
	}

	public function test_the_moon_phases_are_eight_in_the_moons_order_each_counting_its_catches(): void {
		$phases = $this->journal()->moon_phases( 0 );

		$this->assertSame(
			array( 'new-moon', 'waxing-crescent', 'first-quarter', 'waxing-gibbous', 'full-moon', 'waning-gibbous', 'last-quarter', 'waning-crescent' ),
			array_column( $phases, 'phase' ),
			'New moon round to Waning crescent.'
		);
		$this->assertSame(
			array( 3, 0, 0, 0, 1, 0, 1, 1 ),
			array_column( $phases, 'caught' ),
			'All time sums each phase over every year: 2026\'s and 2024\'s new moons, and the pike\'s too.'
		);
	}

	public function test_a_years_moon_phases_count_its_catches_alone(): void {
		$this->assertSame( array( 2, 0, 0, 0, 1, 0, 0, 0 ), array_column( $this->journal()->moon_phases( 2026 ), 'caught' ) );
		$this->assertSame( array( 0, 0, 0, 0, 0, 0, 0, 1 ), array_column( $this->journal()->moon_phases( 2025 ), 'caught' ) );
		$this->assertSame( array_fill( 0, 8, 0 ), array_column( $this->journal()->moon_phases( 2023 ), 'caught' ), 'A year of blank sessions has none.' );
	}

	public function test_a_catch_with_no_moon_phase_counts_in_none(): void {
		$stats = new Public_Stats(
			personal_bests: array(),
			catches: array(
				$this->caught( 1, self::WALLEYE, '2026-06-29', moon_phase: 'full-moon' ),
				$this->caught( 2, self::WALLEYE, '', moon_phase: '' ),
			),
			sessions: array(),
			species_names: array( self::WALLEYE => 'Walleye' ),
		);

		$this->assertSame( array( 0, 0, 0, 0, 1, 0, 0, 0 ), array_column( $stats->moon_phases( 0 ), 'caught' ), 'A catch with no date has no moon phase.' );
		$this->assertSame( array( 0, 0, 0, 0, 1, 0, 0, 0 ), array_column( $stats->moon_phases( 0 ), 'days_fished' ), 'Nor a day.' );
	}

	public function test_a_day_fished_counts_toward_each_moon_phase_its_catches_were_caught_in(): void {
		$stats = new Public_Stats(
			personal_bests: array(),
			catches: array(
				$this->caught( 1, self::WALLEYE, '2026-06-16', moon_phase: 'new-moon' ),
				$this->caught( 2, self::PERCH, '2026-06-16', moon_phase: 'waxing-crescent' ),
				$this->caught( 3, self::WALLEYE, '2026-06-16', moon_phase: 'waxing-crescent' ),
				$this->caught( 4, self::PIKE, '2026-06-14', moon_phase: 'new-moon' ),
			),
			sessions: array( $this->fished( '2026-06-16', 'new-moon' ), $this->fished( '2026-06-16', 'new-moon' ) ),
			species_names: array(),
		);

		$this->assertSame( array( 2, 2, 0, 0, 0, 0, 0, 0 ), array_column( $stats->moon_phases( 0 ), 'caught' ) );
		$this->assertSame(
			array( 2, 1, 0, 0, 0, 0, 0, 0 ),
			array_column( $stats->moon_phases( 0 ), 'days_fished' ),
			'June 16\'s catches fall either side of the new moon\'s edge, so it counts in both phases, once in each however many catches and sessions it held; June 14 in New moon alone.'
		);
	}

	public function test_a_day_fished_with_no_published_catch_counts_toward_its_midday_phase(): void {
		$stats = new Public_Stats(
			personal_bests: array(),
			catches: array( $this->caught( 1, self::WALLEYE, '2026-06-29', moon_phase: 'full-moon' ) ),
			sessions: array(
				$this->fished( '2026-06-28', 'full-moon' ),
				$this->fished( '2026-06-29', 'waning-gibbous' ),
				$this->fished( '2026-07-03', 'waning-gibbous' ),
				$this->fished( '2026-07-03', 'waning-gibbous' ),
			),
			species_names: array(),
		);

		$this->assertSame( array( 0, 0, 0, 0, 1, 0, 0, 0 ), array_column( $stats->moon_phases( 0 ), 'caught' ), 'A blank day adds no catch.' );
		$this->assertSame(
			array( 0, 0, 0, 0, 2, 1, 0, 0 ),
			array_column( $stats->moon_phases( 0 ), 'days_fished' ),
			'The blank June 28 at Full moon and July 3 at Waning gibbous, once; June 29 at its catch\'s phase alone, whatever its midday\'s.'
		);
	}

	public function test_a_years_days_fished_by_moon_phase_are_its_own(): void {
		$this->assertSame( array( 2, 0, 1, 0, 1, 1, 1, 1 ), array_column( $this->journal()->moon_phases( 0 ), 'days_fished' ), 'June 14, 2026 and December 31, 2024 at New moon; each other day in one phase, the blank ones at their midday\'s.' );
		$this->assertSame( array( 1, 0, 0, 0, 1, 1, 0, 0 ), array_column( $this->journal()->moon_phases( 2026 ), 'days_fished' ) );
		$this->assertSame( array( 0, 0, 1, 0, 0, 0, 0, 0 ), array_column( $this->journal()->moon_phases( 2023 ), 'days_fished' ), 'A year of blank sessions has days but no catches.' );
	}

	public function test_the_species_go_most_caught_first_then_a_to_z(): void {
		$stats = new Public_Stats(
			personal_bests: array(),
			catches: array(
				$this->caught( 1, self::WALLEYE, '2026-06-14' ),
				$this->caught( 2, self::PERCH, '2026-06-14' ),
				$this->caught( 3, 0, '2026-06-13' ),
				$this->caught( 4, self::PIKE, '2026-06-12' ),
				$this->caught( 5, self::PERCH, '2026-06-11' ),
			),
			sessions: array(),
			species_names: array(
				self::WALLEYE => 'Walleye',
				self::PERCH   => 'Yellow Perch',
				self::PIKE    => 'northern pike',
			),
		);

		$this->assertSame(
			array( self::PERCH, self::PIKE, self::WALLEYE ),
			array_column( $stats->species_table( 0 ), 'species' ),
			'Pike and walleye, one each, go A to Z, whatever the case; a catch with no species has no row.'
		);
		$this->assertSame( array( 2, 1, 1 ), array_column( $stats->species_table( 0 ), 'caught' ) );
	}

	public function test_all_time_each_species_best_is_its_personal_best_however_picked(): void {
		$this->assertSame(
			array(
				array( self::WALLEYE, 3, 5, false, true ),
				array( self::PERCH, 2, 6, false, true ),
				array( self::PIKE, 1, 0, false, false ),
			),
			$this->rows( $this->journal()->species_table( 0 ) ),
			'The perch\'s is the angler\'s pick, never measured; the pike has none. Nothing is new.'
		);
	}

	public function test_a_years_best_is_its_biggest_flagged_only_when_its_the_all_time_personal_best(): void {
		$stats = $this->journal();

		$this->assertSame(
			array(
				array( self::WALLEYE, 2, 3, false, false ),
				array( self::PIKE, 1, 0, true, false ),
			),
			$this->rows( $stats->species_table( 2026 ) ),
			'The walleye estimated heavier beats the one weighed; neither is the all-time best. The pike is new.'
		);
		$this->assertSame(
			array(
				array( self::PERCH, 1, 4, false, false ),
			),
			$this->rows( $stats->species_table( 2025 ) ),
			'The year\'s biggest perch, never the angler\'s pick from another year.'
		);
		$this->assertSame(
			array(
				array( self::WALLEYE, 1, 5, true, true ),
				array( self::PERCH, 1, 0, true, false ),
			),
			$this->rows( $stats->species_table( 2024 ) ),
			'In the first year every species is new; the hand-picked perch, never measured, isn\'t the year\'s biggest.'
		);
		$this->assertSame( array(), $stats->species_table( 2023 ), 'A year of blank sessions has no species.' );
	}

	public function test_the_best_holds_the_fishs_sizes_as_given(): void {
		$best = $this->journal()->species_table( 2026 )[0]['best'];

		$this->assertSame( $this->caught( 3, self::WALLEYE, '2026-01-03', length_cm: 50.0, estimated_weight_kg: 1.4, moon_phase: 'full-moon' ), $best );
	}

	public function test_a_species_page_counts_its_catches_of_all_time_with_its_personal_best(): void {
		$stats = $this->journal();

		$this->assertSame(
			array(
				'caught'        => 3,
				'personal_best' => $this->caught( 5, self::WALLEYE, '2024-12-31', length_cm: 61.0, weight_kg: 2.5, moon_phase: 'new-moon' ),
			),
			$stats->species_figures( self::WALLEYE )
		);
		$this->assertSame( 6, $stats->species_figures( self::PERCH )['personal_best']['id'], 'The angler\'s pick, never measured.' );
		$this->assertSame(
			array(
				'caught'        => 1,
				'personal_best' => null,
			),
			$stats->species_figures( self::PIKE ),
			'A pike never measured is no personal best.'
		);
		$this->assertSame(
			array(
				'caught'        => 0,
				'personal_best' => null,
			),
			$stats->species_figures( 99 ),
			'A species with no published catch.'
		);
	}

	/**
	 * How many were caught in each month, January first.
	 *
	 * @param array[] $months The months, as months() gives them.
	 * @return array<int, ?int> Each one's count, or null for a month still to come.
	 */
	private function caught_by_month( array $months ): array {
		return array_map( static fn( array $month ): ?int => $month['to_come'] ? null : $month['caught'], $months );
	}

	/**
	 * The days fished in each month, January first.
	 *
	 * @param array[] $months The months, as months() gives them.
	 * @return int[]
	 */
	private function days_by_month( array $months ): array {
		return array_column( $months, 'days_fished' );
	}

	/**
	 * The species table's rows, each as its species, count, best catch's ID (0 for none), whether
	 * it's new and whether its best is the all-time personal best.
	 *
	 * @param array[] $rows The rows, as species_table() gives them.
	 * @return array[]
	 */
	private function rows( array $rows ): array {
		return array_map( static fn( array $row ): array => array( $row['species'], $row['caught'], $row['best']['id'] ?? 0, $row['new'], $row['personal_best'] ), $rows );
	}

	/**
	 * A made-up journal: a walleye and a perch in 2024, a perch in 2025, and two walleye and a pike
	 * in 2026, the pike on a walleye's day, each in its date's moon phase. Fishing sessions on two of
	 * those days, and blank ones in 2026 and 2023. The 2024 walleye is the biggest walleye and its
	 * personal best. The angler picked the 2024 perch, never measured, as the perch's; the pike was
	 * never measured. Each session's day has its midday's moon phase: the blank days', a waning
	 * gibbous moon in 2026 and a first quarter in 2023.
	 */
	private function journal(): Public_Stats {
		return new Public_Stats(
			personal_bests: array(
				self::WALLEYE => 5,
				self::PERCH   => 6,
			),
			catches: array(
				$this->caught( 1, self::WALLEYE, '2026-06-14', weight_kg: 1.2, estimated_length_cm: 45.0, moon_phase: 'new-moon' ),
				$this->caught( 2, self::PIKE, '2026-06-14', moon_phase: 'new-moon' ),
				$this->caught( 3, self::WALLEYE, '2026-01-03', length_cm: 50.0, estimated_weight_kg: 1.4, moon_phase: 'full-moon' ),
				$this->caught( 4, self::PERCH, '2025-07-20', length_cm: 25.0, moon_phase: 'waning-crescent' ),
				$this->caught( 5, self::WALLEYE, '2024-12-31', length_cm: 61.0, weight_kg: 2.5, moon_phase: 'new-moon' ),
				$this->caught( 6, self::PERCH, '2024-05-01', moon_phase: 'last-quarter' ),
			),
			sessions: array( $this->fished( '2026-06-14', 'new-moon' ), $this->fished( '2026-08-30', 'waning-gibbous' ), $this->fished( '2025-07-20', 'waning-crescent' ), $this->fished( '2023-09-09', 'first-quarter' ) ),
			species_names: array(
				self::WALLEYE => 'Walleye',
				self::PERCH   => 'Yellow Perch',
				self::PIKE    => 'Northern Pike',
			),
		);
	}

	/**
	 * A catch as Public_Stats takes it.
	 *
	 * @param int        $id                  Its ID.
	 * @param int        $species             Its species' term ID, or 0 for none.
	 * @param string     $local_date          Its local date, as YYYY-MM-DD.
	 * @param float|null $length_cm           Its length, or null if it wasn't measured.
	 * @param float|null $weight_kg           Its weight, or null if it wasn't weighed.
	 * @param float|null $estimated_length_cm Its length estimated from its weight, or null for none.
	 * @param float|null $estimated_weight_kg Its weight estimated from its length, or null for none.
	 * @param string     $moon_phase          Its moon phase, one of Sun_Moon::MOON_PHASES, or '' for none.
	 * @return array<string, mixed>
	 */
	private function caught( int $id, int $species, string $local_date, ?float $length_cm = null, ?float $weight_kg = null, ?float $estimated_length_cm = null, ?float $estimated_weight_kg = null, string $moon_phase = '' ): array {
		return array(
			'id'                  => $id,
			'species'             => $species,
			'local_date'          => $local_date,
			'length_cm'           => $length_cm,
			'weight_kg'           => $weight_kg,
			'estimated_length_cm' => $estimated_length_cm,
			'estimated_weight_kg' => $estimated_weight_kg,
			'moon_phase'          => $moon_phase,
		);
	}

	/**
	 * A published fishing session's day as Public_Stats takes it.
	 *
	 * @param string $local_date   Its start date, as YYYY-MM-DD.
	 * @param string $midday_phase The moon phase at that day's midday, one of Sun_Moon::MOON_PHASES.
	 * @return array<string, string>
	 */
	private function fished( string $local_date, string $midday_phase = 'new-moon' ): array {
		return array(
			'local_date'   => $local_date,
			'midday_phase' => $midday_phase,
		);
	}
}
