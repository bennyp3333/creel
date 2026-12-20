<?php
/**
 * Tests for the Stats page's totals: catches, species, fishing sessions and days fished, for all
 * time or one year, and the years a visitor picks from.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Public_Stats;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * A catch counts in the year of its local date, and a fishing session on its start date, blank
 * ones too. A day fished is a local date with a session or a catch, counted once. In one year's
 * view, a new species is one whose earliest catch falls in that year.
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

	/**
	 * A made-up journal: a walleye and a perch in 2024, a perch in 2025, and two walleye and a pike
	 * in 2026, the pike on a walleye's day. Fishing sessions on two of those days, and blank ones in
	 * 2026 and 2023.
	 */
	private function journal(): Public_Stats {
		return new Public_Stats(
			personal_bests: array(),
			catches: array(
				array(
					'species'    => self::WALLEYE,
					'local_date' => '2026-06-14',
				),
				array(
					'species'    => self::PIKE,
					'local_date' => '2026-06-14',
				),
				array(
					'species'    => self::WALLEYE,
					'local_date' => '2026-01-03',
				),
				array(
					'species'    => self::PERCH,
					'local_date' => '2025-07-20',
				),
				array(
					'species'    => self::WALLEYE,
					'local_date' => '2024-12-31',
				),
				array(
					'species'    => self::PERCH,
					'local_date' => '2024-05-01',
				),
			),
			session_dates: array( '2026-06-14', '2026-08-30', '2025-07-20', '2023-09-09' ),
		);
	}
}
