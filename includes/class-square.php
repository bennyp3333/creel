<?php
/**
 * Square class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * A square of an overview map: one cell, or neighbouring cells merged as the map zooms out, 2 × 2,
 * 4 × 4… cells counted from the grid's corner, so it's made of whole cells (ADR 0003, and
 * src/map/squares.js). Its ID is its north-west cell's, followed by how many cells go across it
 * when that's more than one: 1km-8321-11873, or 1km-8320-11872-4. Pure.
 */
final class Square {

	/**
	 * Holds a square.
	 *
	 * @param Cell $corner Its north-west cell.
	 * @param int  $across How many cells go across it: 1, 2, 4 and so on.
	 */
	private function __construct(
		public readonly Cell $corner,
		public readonly int $across,
	) {}

	/**
	 * Reads a square back from its ID.
	 *
	 * @param string $id A square's ID, as id() gives it.
	 * @return self|null The square, or null if the ID isn't one of the grid's squares.
	 */
	public static function from_id( string $id ): ?self {
		if ( ! preg_match( '/^([^-]+-\d+-\d+)(?:-(\d{1,6}))?$/', $id, $parts ) ) {
			return null;
		}
		$corner = Cell::from_id( $parts[1] );
		$across = isset( $parts[2] ) ? (int) $parts[2] : 1;
		// A merged square is 2 × 2 cells or more, a power of two no wider than the world, and starts
		// at a cell its size divides.
		$is_merged_square = static fn( Cell $cell ): bool => $across >= 2 && 0 === ( $across & ( $across - 1 ) ) && $across <= Cell::across_world( $cell->size ) && 0 === $cell->x % $across && 0 === $cell->y % $across;
		if ( ! $corner || ( isset( $parts[2] ) && ! $is_merged_square( $corner ) ) ) {
			return null;
		}

		return new self( $corner, $across );
	}

	/**
	 * The square's ID: its north-west cell's, then how many cells go across it, if more than one.
	 */
	public function id(): string {
		return $this->corner->id() . ( $this->across > 1 ? '-' . $this->across : '' );
	}

	/**
	 * Whether a cell is wholly within the square: one of its cells, or a smaller cell within one.
	 *
	 * @param Cell $cell The cell.
	 */
	public function holds( Cell $cell ): bool {
		$corner_across = Cell::smallest_across( $this->corner->size );
		$square_across = $corner_across * $this->across;
		$cell_across   = Cell::smallest_across( $cell->size );
		// Both edges of the cell, in the smallest cells, lie within the square's.
		$within = static fn( int $cell_place, int $square_place ): bool => $cell_place * $cell_across >= $square_place * $corner_across
			&& ( $cell_place + 1 ) * $cell_across <= $square_place * $corner_across + $square_across;

		return $within( $cell->x, $this->corner->x ) && $within( $cell->y, $this->corner->y );
	}
}
