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
}
