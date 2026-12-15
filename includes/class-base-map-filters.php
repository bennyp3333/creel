<?php
/**
 * Base_Map_Filters class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * The filters over a base map: its colours, and Bolder blue water.
 *
 * Muted and Grey are CSS filters. Bolder blue is an SVG filter keyed to the one colour the base map
 * draws water in (Base_Map::$water): each pixel near that colour turns Bolder blue, and the rest
 * takes the map's colours, which the filter applies itself so the blue isn't faded with them.
 */
final class Base_Map_Filters {

	/**
	 * The base map as its provider draws it: the default.
	 */
	public const FULL_COLOUR = 'full';

	/**
	 * Faded colours.
	 */
	public const MUTED = 'muted';

	/**
	 * No colours.
	 */
	public const GREY = 'grey';

	/**
	 * The colours the angler picks from, the default first.
	 */
	public const COLOURS = array( self::FULL_COLOUR, self::MUTED, self::GREY );

	/**
	 * The blue water turns.
	 */
	public const BOLDER_BLUE = '#6ea8e8';

	/**
	 * How far each of red, green and blue (0 to 255) may be from the water's and still be water:
	 * a JPEG's wobble.
	 */
	private const NEAR = 8;

	/**
	 * How far each may be before it's surely not water. Between the two, as along a shore where
	 * the provider blended water into land, it's partly water.
	 */
	private const FAR = 16;

	/**
	 * Muted and Grey: how saturated, bright and contrasty they make a map, as CSS's filters
	 * take them.
	 */
	private const FADES = array(
		self::MUTED => array( 0.3, 1.06, 0.9 ),
		self::GREY  => array( 0.0, 1.1, 0.85 ),
	);

	/**
	 * A base map's colours as a CSS filter.
	 *
	 * @param string $colours One of COLOURS.
	 * @return string The filter, or '' for full colour.
	 */
	public static function colours_css( string $colours ): string {
		if ( ! isset( self::FADES[ $colours ] ) ) {
			return '';
		}
		list( $saturation, $brightness, $contrast ) = self::FADES[ $colours ];

		return "saturate({$saturation}) brightness({$brightness}) contrast({$contrast})";
	}

	/**
	 * How much of a pixel Bolder blue turns blue: all of the water's colour and what's near
	 * enough, part of what's a little farther, and none of the rest.
	 *
	 * @param string          $water The colour the base map draws water in, such as #aad3df.
	 * @param array<int, int> $pixel The pixel's red, green and blue, each 0 to 255.
	 * @return float From 0 to 1.
	 */
	public static function water_share( string $water, array $pixel ): float {
		$share = -2.0;
		foreach ( self::channels( $water ) as $channel => $level ) {
			$share += self::nearness( $level, $pixel[ $channel ] );
		}

		return max( 0.0, $share );
	}

	/**
	 * The ID of the Bolder blue filter for a water colour on a map of some colours.
	 *
	 * @param string $water   The colour the base map draws water in.
	 * @param string $colours One of COLOURS.
	 */
	public static function water_id( string $water, string $colours ): string {
		return 'creel-water-' . strtolower( ltrim( $water, '#' ) ) . '-' . ( isset( self::FADES[ $colours ] ) ? $colours : self::FULL_COLOUR );
	}

	/**
	 * The Bolder blue filter for a water colour on a map of some colours, as SVG. Its
	 * component transfer marks how near each channel is to the water's (as water_share()), its
	 * colour matrix keeps what's near in all three, and Bolder blue is laid over that, on top of
	 * the map in its colours.
	 *
	 * @param string $water   The colour the base map draws water in.
	 * @param string $colours One of COLOURS.
	 * @return string The filter element, to go in an SVG's defs.
	 */
	public static function water_svg( string $water, string $colours ): string {
		$functions = '';
		foreach ( array_combine( array( 'R', 'G', 'B' ), self::channels( $water ) ) as $name => $level ) {
			$table      = array_map( static fn( int $other ): string => (string) self::nearness( $level, $other ), range( 0, 255 ) );
			$functions .= '<feFunc' . $name . ' type="table" tableValues="' . implode( ' ', $table ) . '"/>';
		}

		$map  = 'SourceGraphic';
		$fade = '';
		if ( isset( self::FADES[ $colours ] ) ) {
			list( $saturation, $brightness, $contrast ) = self::FADES[ $colours ];
			// CSS's brightness, then contrast, as one straight line.
			$line = 'type="linear" slope="' . round( $brightness * $contrast, 4 ) . '" intercept="' . round( 0.5 * ( 1 - $contrast ), 4 ) . '"';
			$fade = '<feColorMatrix in="SourceGraphic" type="saturate" values="' . $saturation . '" result="saturated"/>'
				. '<feComponentTransfer in="saturated" result="faded"><feFuncR ' . $line . '/><feFuncG ' . $line . '/><feFuncB ' . $line . '/></feComponentTransfer>';
			$map  = 'faded';
		}

		return '<filter id="' . self::water_id( $water, $colours ) . '" color-interpolation-filters="sRGB">'
			. '<feComponentTransfer in="SourceGraphic" result="near">' . $functions . '</feComponentTransfer>'
			. '<feColorMatrix in="near" type="matrix" values="0 0 0 0 0 0 0 0 0 0 0 0 0 0 0 1 1 1 0 -2" result="water"/>'
			. '<feFlood flood-color="' . self::BOLDER_BLUE . '" result="blue"/>'
			. '<feComposite in="blue" in2="water" operator="in" result="bolder"/>'
			. $fade
			. '<feMerge><feMergeNode in="' . $map . '"/><feMergeNode in="bolder"/></feMerge>'
			. '</filter>';
	}

	/**
	 * How near one level of a channel is to another: 1 within NEAR, 0 from FAR, and in between
	 * along a straight line.
	 *
	 * @param int $level The water's level.
	 * @param int $other The other level.
	 * @return float From 0 to 1.
	 */
	private static function nearness( int $level, int $other ): float {
		$distance = abs( $level - $other );

		return (float) max( 0, min( 1, ( self::FAR - $distance ) / ( self::FAR - self::NEAR ) ) );
	}

	/**
	 * A colour's red, green and blue.
	 *
	 * @param string $colour A colour such as #aad3df.
	 * @return array<int, int> Each 0 to 255.
	 */
	private static function channels( string $colour ): array {
		return array_map( 'hexdec', str_split( substr( ltrim( $colour, '#' ) . '000000', 0, 6 ), 2 ) );
	}
}
