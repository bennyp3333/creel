<?php
/**
 * Cell class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * A cell: a fixed square of the map, which an Approximate catch is shown as instead of its position.
 *
 * The cells are one grid for every site, drawn on the map's own projection (Web Mercator), so each
 * looks square on any map. The world is cut into 5,668 × 5,668 cells of about 5 km, each of those
 * into 5 × 5 of about 1 km, and each of those into 4 × 4 of about 250 m. Sizes are true at 45°
 * latitude: nearer the equator cells are bigger (about 1.4 times at 0°), nearer the poles smaller
 * (about 0.7 times at 60°). Squares made of 2 × 2, 4 × 4… neighbouring cells, counted from the
 * grid's corner, are made of whole cells, so a map can merge them as it zooms out. See ADR 0003.
 */
final class Cell {

	/**
	 * How many of the smallest cells, about 250 m at 45° latitude, go across the world. It's a
	 * multiple of 20, so the bigger cells go across it a whole number of times too.
	 */
	private const SMALLEST_ACROSS_WORLD = 113360;

	/**
	 * How many of the smallest cells go across a cell of each size.
	 */
	private const SMALLEST_ACROSS_CELL = array(
		'250m' => 1,
		'1km'  => 4,
		'5km'  => 20,
	);

	/**
	 * The furthest north and south the map's projection reaches, in degrees.
	 */
	private const MAX_LATITUDE = 85.0511287798066;

	/**
	 * Holds a cell.
	 *
	 * @param string $size The cell's size: one of Privacy_Rules::CELL_SIZES.
	 * @param int    $x    Its column, counted east from 180° west, from 0.
	 * @param int    $y    Its row, counted south from the projection's northern edge, from 0.
	 */
	public function __construct(
		public readonly string $size,
		public readonly int $x,
		public readonly int $y,
	) {}

	/**
	 * The cell of a size that a position falls in. A position on a line between cells falls in the
	 * cell south or east of it.
	 *
	 * @param Position $position The position.
	 * @param string   $size     One of Privacy_Rules::CELL_SIZES.
	 */
	public static function containing( Position $position, string $size ): self {
		$latitude = deg2rad( max( -self::MAX_LATITUDE, min( self::MAX_LATITUDE, $position->latitude ) ) );
		$across   = ( $position->longitude + 180 ) / 360;
		$down     = ( 1 - log( tan( $latitude ) + 1 / cos( $latitude ) ) / M_PI ) / 2;

		// In the smallest cells: the longitude wraps round, and the latitude stops at the projection's edges.
		$column = ( (int) floor( $across * self::SMALLEST_ACROSS_WORLD ) % self::SMALLEST_ACROSS_WORLD + self::SMALLEST_ACROSS_WORLD ) % self::SMALLEST_ACROSS_WORLD;
		$row    = max( 0, min( self::SMALLEST_ACROSS_WORLD - 1, (int) floor( $down * self::SMALLEST_ACROSS_WORLD ) ) );

		return new self( $size, intdiv( $column, self::SMALLEST_ACROSS_CELL[ $size ] ), intdiv( $row, self::SMALLEST_ACROSS_CELL[ $size ] ) );
	}

	/**
	 * Reads a cell back from its ID.
	 *
	 * @param string $id A cell's ID, as id() gives it.
	 * @return self|null The cell, or null if the ID isn't one.
	 */
	public static function from_id( string $id ): ?self {
		if ( ! preg_match( '/^(\d+(?:m|km))-(\d{1,9})-(\d{1,9})$/', $id, $parts ) || ! isset( self::SMALLEST_ACROSS_CELL[ $parts[1] ] ) ) {
			return null;
		}

		$cells_across = intdiv( self::SMALLEST_ACROSS_WORLD, self::SMALLEST_ACROSS_CELL[ $parts[1] ] );
		if ( (int) $parts[2] >= $cells_across || (int) $parts[3] >= $cells_across ) {
			return null;
		}

		return new self( $parts[1], (int) $parts[2], (int) $parts[3] );
	}

	/**
	 * The cell's ID, as it's saved with a catch: its size, column and row, such as 1km-8321-11873.
	 */
	public function id(): string {
		return "{$this->size}-{$this->x}-{$this->y}";
	}

	/**
	 * The cell's edges, in degrees. A cell holds positions on its north and west edges, not its south and east.
	 *
	 * @return array{south: float, west: float, north: float, east: float}
	 */
	public function bounds(): array {
		$smallest = self::SMALLEST_ACROSS_CELL[ $this->size ];

		return array(
			'south' => self::latitude_of_row( ( $this->y + 1 ) * $smallest ),
			'west'  => self::longitude_of_column( $this->x * $smallest ),
			'north' => self::latitude_of_row( $this->y * $smallest ),
			'east'  => self::longitude_of_column( ( $this->x + 1 ) * $smallest ),
		);
	}

	/**
	 * How much of the map's world a cell of this size spans, across and down: one over how many go
	 * across it. On the map's projection, a cell's north-west corner is its column and row times
	 * this, from the world's north-west corner.
	 *
	 * @param string $size One of Privacy_Rules::CELL_SIZES.
	 */
	public static function world_share( string $size ): float {
		return self::SMALLEST_ACROSS_CELL[ $size ] / self::SMALLEST_ACROSS_WORLD;
	}

	/**
	 * How many of the smallest cells go across a cell of a size: 1 for 250 m, 4 for 1 km, 20 for 5 km.
	 *
	 * @param string $size One of Privacy_Rules::CELL_SIZES.
	 */
	public static function smallest_across( string $size ): int {
		return self::SMALLEST_ACROSS_CELL[ $size ];
	}

	/**
	 * How many cells of a size go across the world.
	 *
	 * @param string $size One of Privacy_Rules::CELL_SIZES.
	 */
	public static function across_world( string $size ): int {
		return intdiv( self::SMALLEST_ACROSS_WORLD, self::SMALLEST_ACROSS_CELL[ $size ] );
	}

	/**
	 * The cell of a bigger size that holds this one, or this cell itself if it's already that size or bigger.
	 *
	 * @param string $size One of Privacy_Rules::CELL_SIZES.
	 */
	public function at_least( string $size ): self {
		$smallest = self::SMALLEST_ACROSS_CELL[ $this->size ];
		if ( self::SMALLEST_ACROSS_CELL[ $size ] <= $smallest ) {
			return $this;
		}

		return new self( $size, intdiv( $this->x * $smallest, self::SMALLEST_ACROSS_CELL[ $size ] ), intdiv( $this->y * $smallest, self::SMALLEST_ACROSS_CELL[ $size ] ) );
	}

	/**
	 * The longitude of a line between columns of the smallest cells.
	 *
	 * @param int $column The line's place, in smallest cells from 180° west.
	 */
	private static function longitude_of_column( int $column ): float {
		return $column / self::SMALLEST_ACROSS_WORLD * 360 - 180;
	}

	/**
	 * The latitude of a line between rows of the smallest cells.
	 *
	 * @param int $row The line's place, in smallest cells from the projection's northern edge.
	 */
	private static function latitude_of_row( int $row ): float {
		return rad2deg( atan( sinh( M_PI * ( 1 - 2 * $row / self::SMALLEST_ACROSS_WORLD ) ) ) );
	}
}
