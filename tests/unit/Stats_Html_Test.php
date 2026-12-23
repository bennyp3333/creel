<?php
/**
 * Tests for the Stats page's catches-by-month graph's scale: the faint lines at round numbers.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Stats_Html;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * The lines step at a round number, 1, 2 or 5 times a power of ten, the smallest giving five
 * lines or fewer, from one step up to the first line at or over the most caught, which tops the
 * graph.
 */
final class Stats_Html_Test extends TestCase {

	public function test_the_lines_step_at_a_round_number_giving_three_to_five_of_them(): void {
		$this->assertSame( array( 5, 10, 15 ), Stats_Html::scale_lines( 13 ) );
		$this->assertSame( array( 2, 4, 6 ), Stats_Html::scale_lines( 6 ), 'Six lines of 1 would be too many.' );
		$this->assertSame( array( 2, 4, 6, 8, 10 ), Stats_Html::scale_lines( 10 ) );
		$this->assertSame( array( 5, 10, 15, 20, 25 ), Stats_Html::scale_lines( 21 ) );
		$this->assertSame( array( 10, 20, 30 ), Stats_Html::scale_lines( 26 ) );
		$this->assertSame( array( 50, 100, 150 ), Stats_Html::scale_lines( 120 ) );
		$this->assertSame( array( 200, 400, 600, 800, 1000 ), Stats_Html::scale_lines( 1000 ) );
	}

	public function test_a_few_catches_get_a_line_each(): void {
		$this->assertSame( array( 1, 2, 3, 4 ), Stats_Html::scale_lines( 4 ) );
		$this->assertSame( array( 1 ), Stats_Html::scale_lines( 1 ) );
		$this->assertSame( array(), Stats_Html::scale_lines( 0 ), 'With none caught, there\'s nothing to scale.' );
	}

	public function test_catches_a_day_fished_step_in_tenths_where_they_need_them(): void {
		$this->assertSame( array( 0.5, 1.0, 1.5, 2.0, 2.5 ), Stats_Html::scale_lines( 2.4, in_tenths: true ) );
		$this->assertSame( array( 0.5, 1.0, 1.5, 2.0 ), Stats_Html::scale_lines( 1.8, in_tenths: true ) );
		$this->assertSame( array( 0.2, 0.4, 0.6, 0.8, 1.0 ), Stats_Html::scale_lines( 1.0, in_tenths: true ), 'A catch every day fished.' );
		$this->assertSame( array( 0.5, 1.0, 1.5 ), Stats_Html::scale_lines( 1.1, in_tenths: true ), 'Six lines of 0.2 would be too many.' );
		$this->assertSame( array( 0.1, 0.2, 0.3 ), Stats_Html::scale_lines( 0.3, in_tenths: true ) );
		$this->assertSame( array( 0.1 ), Stats_Html::scale_lines( 1 / 14, in_tenths: true ), 'A catch in 14 days.' );
		$this->assertSame( array( 1, 2, 3 ), Stats_Html::scale_lines( 2.6, in_tenths: true ), 'Whole steps where they do.' );
		$this->assertSame( array( 2, 4, 6, 8, 10 ), Stats_Html::scale_lines( 9.5, in_tenths: true ) );
		$this->assertSame( array(), Stats_Html::scale_lines( 0.0, in_tenths: true ) );
	}

	public function test_plain_counts_never_step_in_tenths(): void {
		$this->assertSame( array( 1 ), Stats_Html::scale_lines( 1 ) );
		$this->assertSame( array( 1, 2 ), Stats_Html::scale_lines( 2 ) );
	}

	public function test_in_all_time_a_month_column_opens_that_month_of_every_year_on_the_catches_page(): void {
		$this->assertSame( 'https://example.org/catches/?month=7', Stats_Html::column_address( 'https://example.org/catches/', 0, months: array( 7 ) ) );
	}

	public function test_in_a_years_view_or_a_fixed_year_a_month_column_opens_that_month_of_that_year(): void {
		$this->assertSame( 'https://example.org/catches/?year=2026&month=7', Stats_Html::column_address( 'https://example.org/catches/', 2026, months: array( 7 ) ) );
		$this->assertSame( 'https://example.org/catches/?year=2025&month=7', Stats_Html::column_address( 'https://example.org/catches/', 2025, months: array( 7 ) ), 'A 2025 recap\'s July.' );
		$this->assertSame( 'https://example.org/?page_id=12&year=2025&month=12', Stats_Html::column_address( 'https://example.org/?page_id=12', 2025, months: array( 12 ) ), 'A plain address keeps its own query.' );
	}

	public function test_a_moon_phase_column_opens_that_phase_with_the_year_in_view(): void {
		$this->assertSame( 'https://example.org/catches/?moon=full-moon', Stats_Html::column_address( 'https://example.org/catches/', 0, moon_phases: array( 'full-moon' ) ) );
		$this->assertSame( 'https://example.org/catches/?year=2025&moon=full-moon', Stats_Html::column_address( 'https://example.org/catches/', 2025, moon_phases: array( 'full-moon' ) ) );
	}

	public function test_with_no_catches_page_a_column_links_nowhere(): void {
		$this->assertSame( '', Stats_Html::column_address( '', 2026, months: array( 7 ) ) );
	}
}
