<?php
/**
 * Icons class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * creel's own icons, drawn inline as SVG on a 24-unit grid.
 *
 * Each icon is drawn once, in parts the icon style (see Look) colours:
 * - line parts: plain shapes, stroked in the icon colour;
 * - fill regions: "f", and "f2" for a second one, filled with a faint tint in Two-tone, the
 *   icon's own colours in Colour, and nothing in Line;
 * - dots: "d", always solid.
 *
 * So one drawing gives Line, Two-tone and Colour. Colour's fills are each icon's own, the same on
 * every site, with dark lines.
 */
final class Icons {

	/**
	 * Line: the icon colour's lines, with nothing filled.
	 */
	public const LINE = 'line';

	/**
	 * Two-tone, the default: the icon colour's lines over a faint tint of it.
	 */
	public const TWO_TONE = 'two-tone';

	/**
	 * Colour: each icon's own colours, the same on every site, with dark lines.
	 */
	public const COLOUR = 'colour';

	/**
	 * The icon styles, in Settings › creel's order.
	 */
	public const STYLES = array( self::LINE, self::TWO_TONE, self::COLOUR );

	/**
	 * Colour's lines and dots.
	 */
	public const COLOUR_INK = '#263238';

	/**
	 * The drawings, by name: their shapes, and Colour's fills for "f" and "f2".
	 */
	private const DRAWINGS = array(
		// A fish facing left, its tail and dorsal fin the second fill.
		'fish'     => array(
			'shapes'  => '<path class="f" d="M2.5 12c2.2-3.5 5.5-5.4 9-5.4 3.2 0 5.6 1.9 6.9 5.4-1.3 3.5-3.7 5.4-6.9 5.4-3.5 0-6.8-1.9-9-5.4z"/><path class="f2" d="M18.4 12 22 8.4l-1.2 3.6 1.2 3.6z"/><path class="f2" d="M9.4 6.9 11.4 4c1.5.4 2.6 1.4 3.3 2.9"/><path d="M8.8 9.3c.8 1.8.8 3.6 0 5.4"/><circle class="d" cx="5.9" cy="11.2" r="1.1"/>',
			'colours' => array( '#4fb3bf', '#2f8f9b' ),
		),
		'ruler'    => array(
			'shapes'  => '<rect class="f" x="2" y="8" width="20" height="8" rx="1.6"/><path d="M6 8v3.2M10 8v4.6M14 8v3.2M18 8v4.6"/>',
			'colours' => array( '#f6c344' ),
		),
		// A hanging scale: a ring, the dial with its needle, and the hook below.
		'weight'   => array(
			'shapes'  => '<circle cx="12" cy="3.2" r="1.4"/><path d="M12 4.6v2"/><circle class="f" cx="12" cy="12" r="5.4"/><path d="M12 7.6v1.1M7.6 12h1.1M16.4 12h-1.1M12 12l2.3-2.3"/><circle class="d" cx="12" cy="12" r=".9"/><path d="M12 17.4v1.8a1.7 1.7 0 1 1-1.7 1.7"/>',
			'colours' => array( '#cfd8dc' ),
		),
		// A fish diving back into the water, the second fill, with a splash either side.
		'released' => array(
			'shapes'  => '<path class="f2" d="M9.2 16.5c0-3.4 1.1-6.3 2.8-8.3 1.7 2 2.8 4.9 2.8 8.3z"/><path class="f2" d="M12 8.2 8.5 3.8c1.5-.4 2.8.2 3.5 1.2.7-1 2-1.6 3.5-1.2z"/><path class="f" d="M2 16.5c1.7-1.2 3.3-1.2 5 0s3.3 1.2 5 0 3.3-1.2 5 0 3.3 1.2 5 0v3a1.5 1.5 0 0 1-1.5 1.5h-17A1.5 1.5 0 0 1 2 19.5z"/><path d="M6.6 12.8 5 11.6M17.4 12.8l1.6-1.2"/>',
			'colours' => array( '#90caf9', '#4fb3bf' ),
		),
		// A creel: a wicker basket with its lid, the second fill, and its handle.
		'kept'     => array(
			'shapes'  => '<path class="f" d="M4.6 10.5h14.8l-1.5 8.7a2 2 0 0 1-2 1.8H8.1a2 2 0 0 1-2-1.8z"/><rect class="f2" x="3.5" y="7.5" width="17" height="3" rx="1.2"/><path d="M8.5 7.5V6a3.5 3.5 0 0 1 7 0v1.5M6.1 14.6h11.8M10 10.5V21M14 10.5V21"/>',
			'colours' => array( '#d4a373', '#8d6e63' ),
		),
		// A calendar page, its top band the second fill.
		'calendar' => array(
			'shapes'  => '<rect class="f" x="3" y="5" width="18" height="16" rx="2.5"/><path class="f2" d="M3 10V7.5A2.5 2.5 0 0 1 5.5 5h13A2.5 2.5 0 0 1 21 7.5V10z"/><path d="M8 3v4M16 3v4M3 10h18"/><circle class="d" cx="8" cy="14.5" r="1"/><circle class="d" cx="12" cy="14.5" r="1"/><circle class="d" cx="16" cy="14.5" r="1"/>',
			'colours' => array( '#ffffff', '#ef5350' ),
		),
		'clock'    => array(
			'shapes'  => '<circle class="f" cx="12" cy="12" r="9"/><path d="M12 7v5l3.2 2"/>',
			'colours' => array( '#bfe3fb' ),
		),
		'pin'      => array(
			'shapes'  => '<path class="f" d="M12 21.5s-7-6.1-7-11.7a7 7 0 0 1 14 0c0 5.6-7 11.7-7 11.7z"/><circle cx="12" cy="9.8" r="2.6"/>',
			'colours' => array( '#ef5350' ),
		),
	);

	/**
	 * Whether creel draws an icon of a name.
	 *
	 * @param string $name The icon's name, such as fish.
	 */
	public static function has( string $name ): bool {
		return isset( self::DRAWINGS[ $name ] );
	}

	/**
	 * An icon, as inline SVG, 1em square. Named, it's an image screen readers read out by its
	 * name; otherwise they skip it, as it sits beside words that say what it shows.
	 *
	 * The SVG's own attributes draw it as a line icon in the text colour, where creel's styles
	 * don't reach, such as a feed reader.
	 *
	 * @param string $name  The icon's name, such as fish.
	 * @param string $label Its name for screen readers, such as Species, or '' to hide it from them.
	 * @return string The SVG, or '' for an icon creel doesn't draw.
	 */
	public static function svg( string $name, string $label = '' ): string {
		if ( ! self::has( $name ) ) {
			return '';
		}

		$drawing = self::DRAWINGS[ $name ];
		$colours = '--creel-icon-c1:' . $drawing['colours'][0] . ';--creel-icon-c2:' . ( $drawing['colours'][1] ?? $drawing['colours'][0] );
		$aria    = '' === $label ? 'aria-hidden="true"' : 'role="img" aria-label="' . esc_attr( $label ) . '"';

		return '<svg class="creel-icon creel-icon-' . $name . '" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" style="' . $colours . '" ' . $aria . '>' . $drawing['shapes'] . '</svg>';
	}
}
