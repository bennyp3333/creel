<?php
/**
 * Menu_Icons class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * creel's icons in wp-admin's menu: a fish (side on) for Catches, a sunrise on the water for
 * Sessions and a tackle box for Gear. Each is drawn on a 20-unit grid as filled shapes only:
 * wp-admin repaints an SVG menu icon in the colour scheme's colours by rewriting its fill colours
 * (svg-painter.js), so an icon drawn with lines would keep its own colour.
 */
final class Menu_Icons {

	/**
	 * A fish, side on: its body and tail, with an eye and a gill cut out, and its back fin.
	 */
	private const FISH = '<path fill-rule="evenodd" d="M19 10C17.3 7 14.7 5.4 11.7 5.4 9.3 5.4 7.2 6.5 5.7 8.2L1.3 5.2v9.6l4.4-3c1.5 1.7 3.6 2.8 6 2.8 3 0 5.6-1.6 7.3-4.6zM15.3 7.9a1.1 1.1 0 1 0 0 2.2 1.1 1.1 0 1 0 0-2.2zM12.4 6.9c.8 1 1.2 2 1.2 3.1s-.4 2.1-1.2 3.1l-.9-.4c.7-.9 1-1.8 1-2.7s-.3-1.8-1-2.7z"/>'
		. '<path d="M8.4 6.6 10.6 3.2l3 2.4c-1.9-.6-3.6-.3-5.2 1z"/>';

	/**
	 * Half a sun on the horizon, its five rays, and two waves below it.
	 */
	private const SUNRISE = '<path d="M4.6 12a5.4 5.4 0 0 1 10.8 0z"/>'
		. '<rect x="9.3" y="2.2" width="1.4" height="2.6" rx=".7" transform="rotate(-90 10 12)"/>'
		. '<rect x="9.3" y="2.2" width="1.4" height="2.6" rx=".7" transform="rotate(-45 10 12)"/>'
		. '<rect x="9.3" y="2.2" width="1.4" height="2.6" rx=".7"/>'
		. '<rect x="9.3" y="2.2" width="1.4" height="2.6" rx=".7" transform="rotate(45 10 12)"/>'
		. '<rect x="9.3" y="2.2" width="1.4" height="2.6" rx=".7" transform="rotate(90 10 12)"/>'
		. '<path d="M1.4 14.3c1.4-.9 2.9-.9 4.3 0s2.9.9 4.3 0 2.9-.9 4.3 0 2.9.9 4.3 0v1.6c-1.4.9-2.9.9-4.3 0s-2.9-.9-4.3 0-2.9.9-4.3 0-2.9-.9-4.3 0z"/>'
		. '<path d="M4.3 17.6c1.3-.8 2.5-.8 3.8 0s2.5.8 3.8 0 2.5-.8 3.8 0v1.5c-1.3.8-2.5.8-3.8 0s-2.5-.8-3.8 0-2.5.8-3.8 0z"/>';

	/**
	 * A tackle box: its lid and body, the handle on top and the catch between them.
	 */
	private const TACKLE_BOX = '<path d="M2 9.6A1.6 1.6 0 0 1 3.6 8h12.8A1.6 1.6 0 0 1 18 9.6v1.6H2z"/>'
		. '<path d="M2 12.4h16v4.4a1.6 1.6 0 0 1-1.6 1.6H3.6A1.6 1.6 0 0 1 2 16.8z"/>'
		. '<path d="M6.6 8V5.6A1.6 1.6 0 0 1 8.2 4h3.6a1.6 1.6 0 0 1 1.6 1.6V8h-1.6V5.6H8.2V8z"/>'
		. '<rect x="8.5" y="10.2" width="3" height="3.4" rx=".6"/>';

	/**
	 * The Catches menu's icon, as register_post_type() takes a menu_icon.
	 */
	public static function catches(): string {
		return self::as_menu_icon( self::FISH );
	}

	/**
	 * The Sessions menu's icon, as register_post_type() takes a menu_icon.
	 */
	public static function sessions(): string {
		return self::as_menu_icon( self::SUNRISE );
	}

	/**
	 * The Gear menu's icon, as register_post_type() takes a menu_icon.
	 */
	public static function gear(): string {
		return self::as_menu_icon( self::TACKLE_BOX );
	}

	/**
	 * Shapes as a menu icon: an SVG as a base64 data: address, which wp-admin repaints.
	 *
	 * @param string $shapes The icon's shapes, on a 20-unit grid.
	 */
	private static function as_menu_icon( string $shapes ): string {
		// Filled in the default colour scheme's icon colour until svg-painter.js repaints it.
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="#a7aaad">' . $shapes . '</svg>';

		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- wp-admin repaints a menu icon only when it's a base64 SVG.
	}
}
