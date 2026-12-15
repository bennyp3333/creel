<?php
/**
 * Tests for a map square: one cell, or neighbouring cells merged.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Cell;
use Creel\Square;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Zoomed out, an overview map merges neighbouring cells into bigger squares, 2 × 2, 4 × 4… cells
 * counted from the grid's corner. A popup's "See all N in the list" takes its square to the
 * Catches page by ID: its north-west cell's ID, and how many cells go across it when that's more
 * than one.
 */
final class Square_Test extends TestCase {

	public function test_a_square_is_read_from_its_id_one_cell_or_merged_cells(): void {
		$one = Square::from_id( '1km-8321-11873' );
		$this->assertSame( '1km-8321-11873', $one->corner->id() );
		$this->assertSame( 1, $one->across );
		$this->assertSame( '1km-8321-11873', $one->id(), 'One cell\'s square has the cell\'s ID.' );

		$merged = Square::from_id( '1km-8320-11872-4' );
		$this->assertSame( '1km-8320-11872', $merged->corner->id() );
		$this->assertSame( 4, $merged->across );
		$this->assertSame( '1km-8320-11872-4', $merged->id() );
	}

	public function test_an_id_that_isnt_a_square_of_the_grid_is_refused(): void {
		foreach ( array(
			'',
			'nonsense',
			'2km-8320-11872',
			'1km-8320-11872-3',
			'1km-8320-11872-1',
			'1km-8321-11872-4',
			'1km-8320-11870-8',
			'1km-99999-11872',
			'1km-0-0-32768',
			'1km-8320-11872-4-2',
		) as $id ) {
			$this->assertNull( Square::from_id( $id ), "{$id} isn't a square." );
		}
	}

	public function test_a_square_holds_the_cells_wholly_within_it(): void {
		$square = Square::from_id( '1km-8320-11872-4' );

		$this->assertTrue( $square->holds( new Cell( '1km', 8320, 11872 ) ), 'Its north-west cell.' );
		$this->assertTrue( $square->holds( new Cell( '1km', 8323, 11875 ) ), 'Its south-east cell.' );
		$this->assertFalse( $square->holds( new Cell( '1km', 8324, 11872 ) ), 'The cell east of it.' );
		$this->assertFalse( $square->holds( new Cell( '1km', 8320, 11871 ) ), 'The cell north of it.' );
		$this->assertTrue( $square->holds( new Cell( '250m', 33295, 47503 ) ), 'A smaller cell within it.' );
		$this->assertFalse( $square->holds( new Cell( '250m', 33296, 47488 ) ), 'A smaller cell beside it.' );
		$this->assertFalse( $square->holds( new Cell( '5km', 1664, 2374 ) ), 'A bigger cell, though it holds the square\'s corner.' );

		$five = Square::from_id( '5km-1664-2374' );
		$this->assertTrue( $five->holds( new Cell( '1km', 8324, 11874 ) ), 'A 1 km cell within a 5 km one.' );
		$this->assertFalse( $five->holds( new Cell( '1km', 8325, 11874 ) ), 'A 1 km cell beside it.' );
	}
}
