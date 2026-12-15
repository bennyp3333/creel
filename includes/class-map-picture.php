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
 * map as a visitor first sees it, drawn by the server from the data the page would print and the
 * map's look (Map_Look): its base map's tiles around the map's squares, at the closest zoom that
 * fits them all or at the view its angler chose, in its colours and water, with the squares shaded
 * in its shading and softened, its credit and its legend.
 *
 * It holds what the editor's "Choose starting view" pop-up draws a live map from: the map's data,
 * its look and the view the picture shows (see src/map-block.js).
 *
 * It merges cells into squares as the live map does at that zoom (src/map/squares.js).
 */
final class Map_Picture {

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
	 * The picture, sized and drawn as the block's settings say, with the legend over it.
	 *
	 * @param array<string, mixed>|null $data       The map's data, as Map_Data gives it, or null for
	 *                                              none: a picture of no place, or of only the view
	 *                                              its angler chose, with its credit.
	 * @param array<string, mixed>      $attributes The block's settings.
	 * @return string The picture's HTML.
	 */
	public static function html( ?array $data, array $attributes ): string {
		$look   = Map_Look::of( Settings::maps(), $attributes );
		$height = Map_Html::height( $attributes );
		$full   = null === $height;
		$height = $height ?? self::FULL_SCREEN_HEIGHT;

		list( $drawing, $view ) = $data || $look->view ? self::drawing( $data, $look, $height, $full ? self::FULL_SCREEN_HALF_HEIGHT : (int) ceil( $height / 2 ) ) : array( '', null );

		$popup   = array(
			'data' => $data ?? Map_Data::none( '' ),
			'look' => $look->to_script(),
			'view' => $view,
		);
		$credits = array( $look->base->attribution );
		if ( Map_Look::OUTLINED === $look->water && ! $look->base->us_only ) {
			$credits[] = Base_Maps::outline()->attribution;
		}

		$html  = '<div class="creel-map-frame">';
		$html .= '<div class="creel-map-picture' . ( $full ? ' is-full-screen' : '' ) . '"' . ( $full ? '' : ' style="height: ' . $height . 'px"' ) . ' role="img" aria-label="' . esc_attr__( 'A still picture of the map. Visitors can move and zoom it.', 'creel' ) . '" data-creel-picture="' . esc_attr( (string) wp_json_encode( $popup ) ) . '">';
		$html .= $drawing;
		$html .= '<span class="creel-map-picture-credit">' . esc_html( html_entity_decode( wp_strip_all_tags( implode( ' | ', $credits ) ), ENT_QUOTES | ENT_HTML5 ) ) . '</span>';
		$html .= '</div>';
		if ( $data ) {
			$html .= Map_Html::legend( $data['size'], $look->shading );
		}

		return $html . '</div>';
	}

	/**
	 * The base map's tiles, any outline of water and the shaded squares, around the middle of the
	 * squares or the view chosen.
	 *
	 * @param array<string, mixed>|null $data        The map's data, or null for none.
	 * @param Map_Look                  $look        The map's look.
	 * @param int                       $height      The picture's height, in pixels.
	 * @param int                       $half_height How far above and below its middle it reaches, in pixels.
	 * @return array{0: string, 1: array{latitude: float, longitude: float, zoom: int}} Their HTML,
	 *         and the view the picture shows.
	 */
	private static function drawing( ?array $data, Map_Look $look, int $height, int $half_height ): array {
		$share   = $data ? Cell::world_share( $data['size'] ) : 1.0;
		$squares = array();
		$size    = $share;

		if ( $look->view ) {
			$zoom     = $look->view['zoom'];
			$world    = self::TILE * 2 ** $zoom;
			$middle_x = ( $look->view['longitude'] + 180 ) / 360 * $world;
			$latitude = deg2rad( $look->view['latitude'] );
			$middle_y = ( 1 - log( tan( $latitude ) + 1 / cos( $latitude ) ) / M_PI ) / 2 * $world;
			if ( $data ) {
				$size    = self::cells_across( $share * $world ) * $share;
				$squares = self::squares( $data['cells'], (int) round( $size / $share ) );
			}
		} else {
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
		}

		$filter = $look->filter_of( $look->base );
		$html   = $filter['svg'] ? '<svg class="creel-map-picture-filters" width="0" height="0" aria-hidden="true" focusable="false"><defs>' . $filter['svg'] . '</defs></svg>' : '';
		$html  .= self::tiles( $look->base, $filter['css'], $zoom, $middle_x, $middle_y, $half_height );
		if ( Map_Look::OUTLINED === $look->water ) {
			$html .= self::tiles( Base_Maps::outline(), '', $zoom, $middle_x, $middle_y, $half_height );
		}

		if ( $squares ) {
			$pixels = $size * $world;
			$most   = max( array_column( $squares, 'count' ) );
			$html  .= sprintf(
				'<svg class="creel-map-picture-shading" width="%1$d" height="%2$d" viewBox="%3$s %4$s %1$d %2$d" style="left: calc(50%% - %5$dpx); top: calc(50%% - %6$dpx); filter: blur(%7$spx); opacity: %8$s" aria-hidden="true" focusable="false">',
				2 * self::HALF_WIDTH,
				2 * $half_height,
				self::number( $middle_x - self::HALF_WIDTH ),
				self::number( $middle_y - $half_height ),
				self::HALF_WIDTH,
				$half_height,
				self::number( max( 4, $pixels * 0.3 ) ),
				$look->strength
			);
			foreach ( $squares as $square ) {
				$html .= sprintf(
					'<rect x="%1$s" y="%2$s" width="%3$s" height="%3$s" fill="%4$s"/>',
					self::number( $square['x'] * $pixels ),
					self::number( $square['y'] * $pixels ),
					self::number( $pixels ),
					self::colour( $look->shading, 0.3 + 0.7 * log( 1 + $square['count'] ) / log( 1 + $most ) )
				);
			}
			$html .= '</svg>';
		}

		// A view fitting the squares is near enough to start from to about a kilometre.
		return array(
			$html,
			$look->view ?? array(
				'latitude'  => round( rad2deg( atan( sinh( M_PI * ( 1 - 2 * $middle_y / $world ) ) ) ), 2 ),
				'longitude' => round( $middle_x / $world * 360 - 180, 2 ),
				'zoom'      => $zoom,
			),
		);
	}

	/**
	 * A base map's tiles around the picture's middle.
	 *
	 * @param Base_Map $map         The base map.
	 * @param string   $filter      The CSS filter over its tiles, or '' for none.
	 * @param int      $zoom        Their zoom.
	 * @param float    $middle_x    The picture's middle, in pixels of the world at that zoom, from the west.
	 * @param float    $middle_y    The same, from the north.
	 * @param int      $half_height How far above and below its middle the picture reaches, in pixels.
	 * @return string Their HTML.
	 */
	private static function tiles( Base_Map $map, string $filter, int $zoom, float $middle_x, float $middle_y, int $half_height ): string {
		$html        = '';
		$tiles       = 2 ** $zoom;
		$top_row     = max( 0, (int) floor( ( $middle_y - $half_height ) / self::TILE ) );
		$bottom_row  = min( $tiles - 1, (int) floor( ( $middle_y + $half_height ) / self::TILE ) );
		$left_column = (int) floor( ( $middle_x - self::HALF_WIDTH ) / self::TILE );
		$last_column = (int) floor( ( $middle_x + self::HALF_WIDTH ) / self::TILE );
		$style       = '' === $filter ? '' : '; filter: ' . $filter;
		for ( $row = $top_row; $row <= $bottom_row; ++$row ) {
			for ( $column = $left_column; $column <= $last_column; ++$column ) {
				$html .= sprintf(
					'<img src="%1$s" alt="" width="%2$d" height="%2$d" style="%3$s" loading="lazy" decoding="async">',
					esc_url( $map->tile( $zoom, ( $column % $tiles + $tiles ) % $tiles, $row ) ),
					self::TILE,
					esc_attr( sprintf( 'left: calc(50%% + %1$dpx); top: calc(50%% + %2$dpx)', (int) round( $column * self::TILE - $middle_x ), (int) round( $row * self::TILE - $middle_y ) ) . $style )
				);
			}
		}

		return $html;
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
	 * A shading's colour at a point along it.
	 *
	 * @param array<int, array{0: float, 1: string}> $shading The shading's stops, as Map_Look holds them.
	 * @param float                                  $at      From 0, the fewest catches, to 1, the most.
	 * @return string The colour, as #rrggbb.
	 */
	private static function colour( array $shading, float $at ): string {
		$at   = max( 0.0, min( 1.0, $at ) );
		$stop = 1;
		// The first stop at or past the point.
		$last = count( $shading ) - 1;
		while ( $stop < $last && $at > $shading[ $stop ][0] ) {
			++$stop;
		}
		list( $from_at, $from ) = $shading[ $stop - 1 ];
		list( $to_at, $to )     = $shading[ $stop ];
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
