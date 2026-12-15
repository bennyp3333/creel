<?php
/**
 * Map_Picture class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * A still picture of an overview map, which the Map block shows in the block editor and the Site
 * Editor instead of a live map (Leaflet's dragging misbehaves in the editors' frame). It's the
 * map as a visitor first sees it, drawn by the server from the data the page would print: the
 * base map's tiles around the map's squares, at the closest zoom that fits them all, with the
 * squares shaded in the Classic colours and softened, its credit and its legend.
 *
 * It merges cells into squares as the live map does at that zoom (src/map/squares.js).
 */
final class Map_Picture {

	/**
	 * The base map's tiles, by zoom, column and row: OpenStreetMap's standard ones, as the live map
	 * draws them (src/map/base-map.js).
	 */
	private const TILES = 'https://tile.openstreetmap.org/%1$d/%2$d/%3$d.png';

	/**
	 * The base map's credit, which it requires.
	 */
	private const CREDIT = '© OpenStreetMap contributors';

	/**
	 * A tile's width and height, in pixels.
	 */
	private const TILE = 256;

	/**
	 * The closest an overview map zooms in (as src/map/overview.js).
	 */
	private const MAX_ZOOM = 15;

	/**
	 * How small a square may get, in pixels, before neighbouring ones merge (as src/map/squares.js).
	 */
	private const SMALLEST_SQUARE = 24;

	/**
	 * How much room the squares may take, in pixels across, leaving the base map around them.
	 */
	private const ROOM_ACROSS = 560;

	/**
	 * How far either side of its middle the picture reaches, in pixels: wider than an editor shows it.
	 */
	private const HALF_WIDTH = 900;

	/**
	 * How tall a full-screen map's picture is taken to be when fitting the squares, in pixels.
	 */
	private const FULL_SCREEN_HEIGHT = 600;

	/**
	 * How far above and below its middle a full-screen map's picture reaches, in pixels: taller
	 * than an editor shows it.
	 */
	private const FULL_SCREEN_HALF_HEIGHT = 700;

	/**
	 * The Classic shading, from the fewest catches to the most, as stops (as src/map/overview.js).
	 */
	private const CLASSIC = array(
		array( 0.0, '#3b4cc0' ),
		array( 0.35, '#22b8cf' ),
		array( 0.55, '#7bd34f' ),
		array( 0.75, '#ffd23f' ),
		array( 1.0, '#e4261b' ),
	);

	/**
	 * The picture, sized as the block's settings say, with the legend over it.
	 *
	 * @param array<string, mixed>|null $data       The map's data, as Map_Data gives it, or null for
	 *                                              none: a picture of no place, with only its credit.
	 * @param array<string, mixed>      $attributes The block's settings.
	 * @return string The picture's HTML.
	 */
	public static function html( ?array $data, array $attributes ): string {
		$height = Map_Html::height( $attributes );
		$full   = null === $height;
		$height = $height ?? self::FULL_SCREEN_HEIGHT;

		$html  = '<div class="creel-map-frame">';
		$html .= '<div class="creel-map-picture' . ( $full ? ' is-full-screen' : '' ) . '"' . ( $full ? '' : ' style="height: ' . $height . 'px"' ) . ' role="img" aria-label="' . esc_attr__( 'A still picture of the map. Visitors can move and zoom it.', 'creel' ) . '">';
		if ( $data ) {
			$html .= self::drawing( $data, $height, $full ? self::FULL_SCREEN_HALF_HEIGHT : (int) ceil( $height / 2 ) );
		}
		$html .= '<span class="creel-map-picture-credit">' . esc_html( self::CREDIT ) . '</span>';
		$html .= '</div>';
		if ( $data ) {
			$html .= Map_Html::legend( $data['size'] );
		}

		return $html . '</div>';
	}

	/**
	 * The base map's tiles and the shaded squares, around the middle of the squares.
	 *
	 * @param array<string, mixed> $data        The map's data.
	 * @param int                  $height      The picture's height, in pixels.
	 * @param int                  $half_height How far above and below its middle it reaches, in pixels.
	 * @return string Their HTML.
	 */
	private static function drawing( array $data, int $height, int $half_height ): string {
		$share = Cell::world_share( $data['size'] );

		// The closest zoom at which every square fits, with room around them.
		for ( $zoom = self::MAX_ZOOM; ; --$zoom ) {
			$world   = self::TILE * 2 ** $zoom;
			$across  = self::cells_across( $share * $world );
			$squares = self::squares( $data['cells'], $across );
			$size    = $across * $share;
			$west    = min( array_column( $squares, 'x' ) ) * $size;
			$north   = min( array_column( $squares, 'y' ) ) * $size;
			$east    = ( max( array_column( $squares, 'x' ) ) + 1 ) * $size;
			$south   = ( max( array_column( $squares, 'y' ) ) + 1 ) * $size;
			if ( 0 === $zoom || ( ( $east - $west ) * $world <= self::ROOM_ACROSS && ( $south - $north ) * $world <= $height * 0.7 ) ) {
				break;
			}
		}

		// The picture's middle, in pixels of the world at that zoom.
		$middle_x = ( $west + $east ) / 2 * $world;
		$middle_y = ( $north + $south ) / 2 * $world;

		$html        = '';
		$tiles       = 2 ** $zoom;
		$top_row     = max( 0, (int) floor( ( $middle_y - $half_height ) / self::TILE ) );
		$bottom_row  = min( $tiles - 1, (int) floor( ( $middle_y + $half_height ) / self::TILE ) );
		$left_column = (int) floor( ( $middle_x - self::HALF_WIDTH ) / self::TILE );
		$last_column = (int) floor( ( $middle_x + self::HALF_WIDTH ) / self::TILE );
		for ( $row = $top_row; $row <= $bottom_row; ++$row ) {
			for ( $column = $left_column; $column <= $last_column; ++$column ) {
				$html .= sprintf(
					'<img src="%1$s" alt="" width="%2$d" height="%2$d" style="left: calc(50%% + %3$dpx); top: calc(50%% + %4$dpx)" loading="lazy" decoding="async">',
					esc_url( sprintf( self::TILES, $zoom, ( $column % $tiles + $tiles ) % $tiles, $row ) ),
					self::TILE,
					(int) round( $column * self::TILE - $middle_x ),
					(int) round( $row * self::TILE - $middle_y )
				);
			}
		}

		$pixels = $size * $world;
		$most   = max( array_column( $squares, 'count' ) );
		$html  .= sprintf(
			'<svg class="creel-map-picture-shading" width="%1$d" height="%2$d" viewBox="%3$s %4$s %1$d %2$d" style="left: calc(50%% - %5$dpx); top: calc(50%% - %6$dpx); filter: blur(%7$spx)" aria-hidden="true" focusable="false">',
			2 * self::HALF_WIDTH,
			2 * $half_height,
			self::number( $middle_x - self::HALF_WIDTH ),
			self::number( $middle_y - $half_height ),
			self::HALF_WIDTH,
			$half_height,
			self::number( max( 4, $pixels * 0.3 ) )
		);
		foreach ( $squares as $square ) {
			$html .= sprintf(
				'<rect x="%1$s" y="%2$s" width="%3$s" height="%3$s" fill="%4$s"/>',
				self::number( $square['x'] * $pixels ),
				self::number( $square['y'] * $pixels ),
				self::number( $pixels ),
				self::colour( 0.3 + 0.7 * log( 1 + $square['count'] ) / log( 1 + $most ) )
			);
		}

		return $html . '</svg>';
	}

	/**
	 * How many cells go across a square while a cell is so many pixels across: 1, or 2, 4… so a
	 * square is at least SMALLEST_SQUARE pixels across.
	 *
	 * @param float $cell_pixels A cell's width, in pixels.
	 */
	private static function cells_across( float $cell_pixels ): int {
		return $cell_pixels >= self::SMALLEST_SQUARE ? 1 : 2 ** (int) ceil( log( self::SMALLEST_SQUARE / $cell_pixels, 2 ) );
	}

	/**
	 * Cells merged into squares of so many cells across, counted from the grid's corner.
	 *
	 * @param array<int, array<string, mixed>> $cells  The map's cells.
	 * @param int                              $across How many cells go across a square.
	 * @return array<string, array{x: int, y: int, count: int}> The squares, with their column and
	 *         row in squares, and how many catches each holds.
	 */
	private static function squares( array $cells, int $across ): array {
		$squares = array();
		foreach ( $cells as $cell ) {
			$x   = intdiv( $cell['x'], $across );
			$y   = intdiv( $cell['y'], $across );
			$key = "{$x}:{$y}";

			$squares[ $key ] = array(
				'x'     => $x,
				'y'     => $y,
				'count' => ( $squares[ $key ]['count'] ?? 0 ) + $cell['count'],
			);
		}

		return $squares;
	}

	/**
	 * The Classic shading's colour at a point along it.
	 *
	 * @param float $at From 0, the fewest catches, to 1, the most.
	 * @return string The colour, as #rrggbb.
	 */
	private static function colour( float $at ): string {
		$at   = max( 0.0, min( 1.0, $at ) );
		$stop = 1;
		// The first stop at or past the point.
		$last = count( self::CLASSIC ) - 1;
		while ( $stop < $last && $at > self::CLASSIC[ $stop ][0] ) {
			++$stop;
		}
		list( $from_at, $from ) = self::CLASSIC[ $stop - 1 ];
		list( $to_at, $to )     = self::CLASSIC[ $stop ];
		$mix                    = ( $at - $from_at ) / ( $to_at - $from_at );

		$colour = '#';
		foreach ( array( 1, 3, 5 ) as $place ) {
			$start   = hexdec( substr( $from, $place, 2 ) );
			$colour .= sprintf( '%02x', (int) round( $start + ( hexdec( substr( $to, $place, 2 ) ) - $start ) * $mix ) );
		}

		return $colour;
	}

	/**
	 * A number of pixels as the picture writes it: to a tenth.
	 *
	 * @param float $pixels The number.
	 */
	private static function number( float $pixels ): string {
		return rtrim( rtrim( sprintf( '%.1f', $pixels ), '0' ), '.' );
	}
}
