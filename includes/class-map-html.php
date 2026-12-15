<?php
/**
 * Map_Html class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * The Map block's HTML around the map its script draws: its size, and an overview map's legend.
 */
final class Map_Html {

	/**
	 * The classes and style that size a map as its block's settings say: the height of the screen,
	 * or so many pixels.
	 *
	 * @param array<string, mixed> $attributes The block's settings.
	 * @return string The attributes, escaped, starting with a space.
	 */
	public static function size( array $attributes ): string {
		$height = self::height( $attributes );

		return null === $height ? ' class="creel-map is-full-screen"' : ' class="creel-map" style="height: ' . $height . 'px"';
	}

	/**
	 * A map's height as its block's settings say (block.json's minimum and default kept for content
	 * saved without them), or null when it fills the screen.
	 *
	 * @param array<string, mixed> $attributes The block's settings.
	 * @return int|null The height, in pixels.
	 */
	public static function height( array $attributes ): ?int {
		return empty( $attributes['fillScreen'] ) ? max( 120, (int) ( $attributes['height'] ?? 360 ) ) : null;
	}

	/**
	 * An overview map's legend: the shading from fewer catches to more, and what a square is.
	 *
	 * @param string $size The map's cell size: one of Privacy_Rules::CELL_SIZES.
	 * @return string The legend's HTML.
	 */
	public static function legend( string $size ): string {
		return '<p class="creel-map-legend">'
			. '<span class="creel-map-legend-scale">' . esc_html__( 'Fewer', 'creel' ) . ' <span class="creel-map-legend-ramp" aria-hidden="true"></span> ' . esc_html__( 'More', 'creel' ) . '</span>'
			. ' <span aria-hidden="true">·</span> '
			. esc_html(
				sprintf(
					/* translators: %s: a cell size, such as about 1 km. */
					__( 'Each square is %s. Catches are never shown at their exact spot.', 'creel' ),
					Settings::cell_size_label( $size )
				)
			)
			. '</p>';
	}
}
