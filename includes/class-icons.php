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
 * - dots: "d", always solid;
 * - shade: "sh", the moon's dark side, the lines' colour at half strength.
 *
 * So one drawing gives Line, Two-tone and Colour. Colour's fills are each icon's own, the same on
 * every site, with dark lines.
 *
 * Each drawing belongs to a group, in which the angler finds it to pick a menu icon (see groups()
 * and Site_Menu_Icons), so a new one is offered by itself.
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
	 * Colour's ribbons (see ribbon()): a first prize's blue.
	 */
	public const COLOUR_RIBBON = '#1e63c4';

	/**
	 * A crescent moon, with two stars: the night's, and a clear sky's at night.
	 */
	private const MOON = array(
		'shapes'  => '<path class="f" d="M14.5 3.2a8.6 8.6 0 1 0 6.3 13.1A7 7 0 0 1 14.5 3.2z"/><circle class="d" cx="19" cy="5" r=".9"/><circle class="d" cx="21.4" cy="9.6" r=".7"/>',
		'colours' => array( '#fff3c4' ),
	);

	/**
	 * The drawings, by name: the group they're listed in (see groups()), their shapes, and Colour's
	 * fills for "f" and "f2". Each is listed in its group in this order.
	 */
	private const DRAWINGS = array(
		// A fish facing left, its tail and dorsal fin the second fill.
		'fish'              => array(
			'group'   => 'pages',
			'shapes'  => '<path class="f" d="M2.5 12c2.2-3.5 5.5-5.4 9-5.4 3.2 0 5.6 1.9 6.9 5.4-1.3 3.5-3.7 5.4-6.9 5.4-3.5 0-6.8-1.9-9-5.4z"/><path class="f2" d="M18.4 12 22 8.4l-1.2 3.6 1.2 3.6z"/><path class="f2" d="M9.4 6.9 11.4 4c1.5.4 2.6 1.4 3.3 2.9"/><path d="M8.8 9.3c.8 1.8.8 3.6 0 5.4"/><circle class="d" cx="5.9" cy="11.2" r="1.1"/>',
			'colours' => array( '#4fb3bf', '#2f8f9b' ),
		),
		// Species: two fish facing left, one above the other, the lower one the second fill.
		'species'           => array(
			'group'   => 'catches',
			'shapes'  => '<path class="f" d="M2 8c1.6-2.5 3.9-3.8 6.4-3.8 2.1 0 3.9 1.2 4.8 2.8L15.5 5.5v5l-2.3-1.5c-.9 1.6-2.7 2.8-4.8 2.8C5.9 11.8 3.6 10.5 2 8z"/><path class="f2" d="M8.5 16.5c1.6-2.5 3.9-3.8 6.4-3.8 2.1 0 3.9 1.2 4.8 2.8L22 14v5l-2.3-1.5c-.9 1.6-2.7 2.8-4.8 2.8-2.5 0-4.8-1.3-6.4-3.8z"/><circle class="d" cx="4.9" cy="7.5" r=".85"/><circle class="d" cx="11.4" cy="16" r=".85"/>',
			'colours' => array( '#4fb3bf', '#ffa726' ),
		),
		'ruler'             => array(
			'group'   => 'catches',
			'shapes'  => '<rect class="f" x="2" y="8" width="20" height="8" rx="1.6"/><path d="M6 8v3.2M10 8v4.6M14 8v3.2M18 8v4.6"/>',
			'colours' => array( '#f6c344' ),
		),
		// A hanging scale: a ring, the dial with its needle, and the hook below.
		'weight'            => array(
			'group'   => 'catches',
			'shapes'  => '<circle cx="12" cy="3.2" r="1.4"/><path d="M12 4.6v2"/><circle class="f" cx="12" cy="12" r="5.4"/><path d="M12 7.6v1.1M7.6 12h1.1M16.4 12h-1.1M12 12l2.3-2.3"/><circle class="d" cx="12" cy="12" r=".9"/><path d="M12 17.4v1.8a1.7 1.7 0 1 1-1.7 1.7"/>',
			'colours' => array( '#cfd8dc' ),
		),
		// A fish diving back into the water, the second fill, with a splash either side.
		'released'          => array(
			'group'   => 'catches',
			'shapes'  => '<path class="f2" d="M9.2 16.5c0-3.4 1.1-6.3 2.8-8.3 1.7 2 2.8 4.9 2.8 8.3z"/><path class="f2" d="M12 8.2 8.5 3.8c1.5-.4 2.8.2 3.5 1.2.7-1 2-1.6 3.5-1.2z"/><path class="f" d="M2 16.5c1.7-1.2 3.3-1.2 5 0s3.3 1.2 5 0 3.3-1.2 5 0 3.3 1.2 5 0v3a1.5 1.5 0 0 1-1.5 1.5h-17A1.5 1.5 0 0 1 2 19.5z"/><path d="M6.6 12.8 5 11.6M17.4 12.8l1.6-1.2"/>',
			'colours' => array( '#90caf9', '#4fb3bf' ),
		),
		// A creel: a wicker basket with its lid, the second fill, and its handle.
		'kept'              => array(
			'group'   => 'catches',
			'shapes'  => '<path class="f" d="M4.6 10.5h14.8l-1.5 8.7a2 2 0 0 1-2 1.8H8.1a2 2 0 0 1-2-1.8z"/><rect class="f2" x="3.5" y="7.5" width="17" height="3" rx="1.2"/><path d="M8.5 7.5V6a3.5 3.5 0 0 1 7 0v1.5M6.1 14.6h11.8M10 10.5V21M14 10.5V21"/>',
			'colours' => array( '#d4a373', '#8d6e63' ),
		),
		// The personal best's trophy: a cup with two handles, on a base, the second fill.
		'trophy'            => array(
			'group'   => 'catches',
			'shapes'  => '<path class="f" d="M6.5 3.5h11V8a5.5 5.5 0 0 1-11 0z"/><path d="M6.5 5.5H4v1.2a3.3 3.3 0 0 0 3.1 3.3M17.5 5.5H20v1.2a3.3 3.3 0 0 1-3.1 3.3M12 13.5V17"/><path class="f2" d="M7.5 21v-2.2A1.8 1.8 0 0 1 9.3 17h5.4a1.8 1.8 0 0 1 1.8 1.8V21z"/>',
			'colours' => array( '#ffca28', '#8d6e63' ),
		),
		// A calendar page, its top band the second fill.
		'calendar'          => array(
			'group'   => 'pages',
			'shapes'  => '<rect class="f" x="3" y="5" width="18" height="16" rx="2.5"/><path class="f2" d="M3 10V7.5A2.5 2.5 0 0 1 5.5 5h13A2.5 2.5 0 0 1 21 7.5V10z"/><path d="M8 3v4M16 3v4M3 10h18"/><circle class="d" cx="8" cy="14.5" r="1"/><circle class="d" cx="12" cy="14.5" r="1"/><circle class="d" cx="16" cy="14.5" r="1"/>',
			'colours' => array( '#ffffff', '#ef5350' ),
		),
		'pin'               => array(
			'group'   => 'pages',
			'shapes'  => '<path class="f" d="M12 21.5s-7-6.1-7-11.7a7 7 0 0 1 14 0c0 5.6-7 11.7-7 11.7z"/><circle cx="12" cy="9.8" r="2.6"/>',
			'colours' => array( '#ef5350' ),
		),
		// Gear, one icon a kind (Gear::KINDS), named for it. A combo: a rod, its grip the second
		// fill, with a reel under it.
		'combo'             => array(
			'group'   => 'gear',
			'shapes'  => '<path class="f2" d="M2.55 19.75 6.55 15.75l1.7 1.7-4 4a1.2 1.2 0 0 1-1.7-1.7z"/><path d="M8.2 15.8 20.6 3.4M10.6 13.4l1.4 1.4"/><circle class="f" cx="14" cy="16.8" r="2.9"/><circle class="d" cx="14" cy="16.8" r=".9"/>',
			'colours' => array( '#b0bec5', '#8d6e63' ),
		),
		// A rod: its grip, the blank, and the line from its tip down to a hook.
		'rod'               => array(
			'group'   => 'gear',
			'shapes'  => '<path class="f" d="M2.55 19.75 6.55 15.75l1.7 1.7-4 4a1.2 1.2 0 0 1-1.7-1.7z"/><path d="M8.2 15.8 20.6 3.4c.9 4.6.7 8.7-.4 12.4v1.4a1.5 1.5 0 0 1-3 0"/>',
			'colours' => array( '#8d6e63' ),
		),
		// A reel: its foot on top, the spool with its hub the second fill, and the handle.
		'reel'              => array(
			'group'   => 'gear',
			'shapes'  => '<path d="M6.5 3.5h8M10.5 3.5v3.3"/><circle class="f" cx="10.5" cy="13" r="6.2"/><circle class="f2" cx="10.5" cy="13" r="2.2"/><path d="M12.7 13H20v3"/><circle class="d" cx="20" cy="17.3" r="1.3"/>',
			'colours' => array( '#b0bec5', '#78909c' ),
		),
		// A spool of line: its two ends, the line wound on it the second fill, and the loose end.
		'line'              => array(
			'group'   => 'gear',
			'shapes'  => '<path class="f2" d="M5.8 6.5h8.4v11H5.8z"/><rect class="f" x="4" y="3.5" width="12" height="3" rx="1.2"/><rect class="f" x="4" y="17.5" width="12" height="3" rx="1.2"/><path d="M14.2 9c3.3 0 5.8 1.7 5.8 5v6.5"/>',
			'colours' => array( '#66bb6a', '#c5e1a5' ),
		),
		// Bait: a crankbait, its lip the second fill, with a hook under its belly.
		'bait'              => array(
			'group'   => 'gear',
			'shapes'  => '<path class="f" d="M3 11.5c3.2-3.6 8.6-4.6 13.5-2.6-1 3.2-4.3 5.9-8.6 5.9-2 0-3.7-1.2-4.9-3.3z"/><path class="f2" d="m16.5 8.9 3.6-1.5-1.1 3.3z"/><path d="M8.5 14.7v3.5a1.6 1.6 0 0 0 3.2 0"/><circle class="d" cx="12.9" cy="10.2" r=".9"/>',
			'colours' => array( '#ffa726', '#ef6c00' ),
		),
		// Terminal tackle: a hook, with a sinker beside it.
		'tackle'            => array(
			'group'   => 'gear',
			'shapes'  => '<circle cx="10" cy="3.9" r="1.6"/><path d="M10 5.5v10a3.8 3.8 0 0 1-7.6 0v-2l2.4 2.4"/><path class="f" d="M17.8 9.2c1.9 2.2 2.9 4 2.9 5.6a2.9 2.9 0 0 1-5.8 0c0-1.6 1-3.4 2.9-5.6z"/><path d="M17.8 9.2V7.4"/>',
			'colours' => array( '#78909c' ),
		),
		// Other gear: a tackle box, its lid the second fill, with its handle and latch.
		'other'             => array(
			'group'   => 'pages',
			'shapes'  => '<rect class="f" x="3" y="9" width="18" height="11" rx="2"/><path class="f2" d="M3 13h18v-2a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2z"/><path d="M9 9V6.5A1.5 1.5 0 0 1 10.5 5h3A1.5 1.5 0 0 1 15 6.5V9M10.5 13v2h3v-2"/>',
			'colours' => array( '#8d6e63', '#bcaaa4' ),
		),
		// The sun stages, one icon a stage (Sun_Moon::SUN_STAGES), named for it. Dawn: the sun half
		// over the horizon, an arrow rising from it.
		'dawn'              => array(
			'group'   => 'sun-and-weather',
			'shapes'  => '<path class="f" d="M6 17a6 6 0 0 1 12 0z"/><path d="M2 17h20M5 21h14M12 8V3M9.5 5.5 12 3l2.5 2.5M4.2 11.2l1.4 1.4M19.8 11.2l-1.4 1.4"/>',
			'colours' => array( '#ffb74d' ),
		),
		// Day: the sun, with its rays.
		'day'               => array(
			'group'   => 'sun-and-weather',
			'shapes'  => '<circle class="f" cx="12" cy="12" r="4.3"/><path d="M12 2.6v2.1M12 19.3v2.1M2.6 12h2.1M19.3 12h2.1M5.4 5.4l1.5 1.5M17.1 17.1l1.5 1.5M5.4 18.6l1.5-1.5M17.1 6.9l1.5-1.5"/>',
			'colours' => array( '#ffca28' ),
		),
		// Dusk: the sun half under the horizon, an arrow sinking to it.
		'dusk'              => array(
			'group'   => 'sun-and-weather',
			'shapes'  => '<path class="f" d="M6 17a6 6 0 0 1 12 0z"/><path d="M2 17h20M5 21h14M12 3v5M9.5 5.5 12 8l2.5-2.5M4.2 11.2l1.4 1.4M19.8 11.2l-1.4 1.4"/>',
			'colours' => array( '#ff8a65' ),
		),
		// Night: a crescent moon, with two stars.
		'night'             => self::MOON + array( 'group' => 'sun-and-weather' ),
		// The skies (Weather::SKIES), named for them, and a sunny sky at night, clear: a moon.
		'sunny'             => array(
			'group'   => 'sun-and-weather',
			'shapes'  => '<circle class="f" cx="12" cy="12" r="4.3"/><path d="M12 2.6v2.1M12 19.3v2.1M2.6 12h2.1M19.3 12h2.1M5.4 5.4l1.5 1.5M17.1 17.1l1.5 1.5M5.4 18.6l1.5-1.5M17.1 6.9l1.5-1.5"/>',
			'colours' => array( '#ffca28' ),
		),
		'clear'             => self::MOON + array( 'group' => 'sun-and-weather' ),
		// A cloud before the sun, the second fill.
		'partly-cloudy'     => array(
			'group'   => 'sun-and-weather',
			'shapes'  => '<circle class="f2" cx="15.5" cy="8" r="3.6"/><path d="M15.5 2.2v1.1M21.3 8h-1.1M19.6 3.9l-.8.8M11.4 3.9l.8.8"/><path class="f" d="M6.5 19.5h9a3.6 3.6 0 0 0 .4-7.2 5 5 0 0 0-9.6 1.4 2.9 2.9 0 0 0 .2 5.8z"/>',
			'colours' => array( '#eceff1', '#ffca28' ),
		),
		// A cloud before another, the second fill.
		'overcast'          => array(
			'group'   => 'sun-and-weather',
			'shapes'  => '<path class="f2" d="M9 8.5a4.4 4.4 0 0 1 8.3-1 3.2 3.2 0 0 1 2.9 5.2"/><path class="f" d="M5.5 19.5h9.5a3.6 3.6 0 0 0 .4-7.2 5 5 0 0 0-9.6 1.4 2.9 2.9 0 0 0-.3 5.8z"/>',
			'colours' => array( '#cfd8dc', '#b0bec5' ),
		),
		'fog'               => array(
			'group'   => 'sun-and-weather',
			'shapes'  => '<path class="f" d="M6 12.5h10.5a3.3 3.3 0 0 0 .3-6.6 4.7 4.7 0 0 0-9 1.3A2.7 2.7 0 0 0 6 12.5z"/><path d="M3 15.5h15M6 18.5h15M4 21.5h10"/>',
			'colours' => array( '#eceff1' ),
		),
		'rain'              => array(
			'group'   => 'sun-and-weather',
			'shapes'  => '<path class="f" d="M6 14h10.5a3.3 3.3 0 0 0 .3-6.6 4.7 4.7 0 0 0-9 1.3A2.7 2.7 0 0 0 6 14z"/><path d="M8 17l-1.2 3M12 17l-1.2 3M16 17l-1.2 3"/>',
			'colours' => array( '#b0bec5' ),
		),
		'snow'              => array(
			'group'   => 'sun-and-weather',
			'shapes'  => '<path class="f" d="M6 14h10.5a3.3 3.3 0 0 0 .3-6.6 4.7 4.7 0 0 0-9 1.3A2.7 2.7 0 0 0 6 14z"/><circle class="d" cx="8" cy="18" r="1"/><circle class="d" cx="12" cy="20" r="1"/><circle class="d" cx="16" cy="18" r="1"/><circle class="d" cx="10" cy="22.3" r=".9"/><circle class="d" cx="14" cy="22.3" r=".9"/>',
			'colours' => array( '#eceff1' ),
		),
		// A cloud with a bolt of lightning, the second fill.
		'thunderstorm'      => array(
			'group'   => 'sun-and-weather',
			'shapes'  => '<path class="f" d="M6 14h10.5a3.3 3.3 0 0 0 .3-6.6 4.7 4.7 0 0 0-9 1.3A2.7 2.7 0 0 0 6 14z"/><path class="f2" d="M12.5 14.5 9.5 18.5h3l-1.8 4 5-5.6h-3l1.6-2.4z"/>',
			'colours' => array( '#b0bec5', '#ffca28' ),
		),
		// Gusts curling at their ends.
		'wind'              => array(
			'group'   => 'sun-and-weather',
			'shapes'  => '<path d="M3 8.5h10a2.5 2.5 0 1 0-2.5-2.5M3 12.5h14.5a3 3 0 1 1-3 3M3 16.5h7"/>',
			'colours' => array( '#ffffff' ),
		),
		// A barometer's dial with its needle.
		'pressure'          => array(
			'group'   => 'water-and-air',
			'shapes'  => '<circle class="f" cx="12" cy="13" r="8.5"/><path d="M12 13l3.8-4.2M6.8 9.3l1.1.8M12 6.5v1.3M17.2 9.3l-1.1.8"/><circle class="d" cx="12" cy="13" r="1.3"/>',
			'colours' => array( '#e3f2fd' ),
		),
		// The water at a river's gauge. Flow: water with an arrow along it.
		'flow'              => array(
			'group'   => 'water-and-air',
			'shapes'  => '<path class="f" d="M3 13.5c1.5 1.3 3 1.3 4.5 0s3-1.3 4.5 0 3 1.3 4.5 0 3-1.3 4.5 0v5a1.5 1.5 0 0 1-1.5 1.5h-15A1.5 1.5 0 0 1 3 18.5z"/><path d="M4 7.5h14.5M15.5 4.5l3 3-3 3"/>',
			'colours' => array( '#4fc3f7' ),
		),
		// Level: a gauge's staff standing in water, the second fill.
		'level'             => array(
			'group'   => 'water-and-air',
			'shapes'  => '<path class="f2" d="M2.5 15c1.6 1.2 3.2 1.2 4.8 0s3.2-1.2 4.8 0 3.2 1.2 4.8 0 3.2-1.2 4.8 0V20a1.5 1.5 0 0 1-1.5 1.5H4A1.5 1.5 0 0 1 2.5 20z"/><rect class="f" x="9.5" y="2.5" width="5" height="16" rx="1"/><path d="M9.5 6h2.5M9.5 9h1.5M9.5 12h2.5"/>',
			'colours' => array( '#ffffff', '#4fc3f7' ),
		),
		// Water temperature: a thermometer between waves.
		'water-temperature' => array(
			'group'   => 'water-and-air',
			'shapes'  => '<path class="f" d="M10 13.2V5a2 2 0 0 1 4 0v8.2a3.6 3.6 0 1 1-4 0z"/><path d="M12 15.5V8M2.5 16c1.1.8 2.3.8 3.4 0M18.1 16c1.1.8 2.3.8 3.4 0M2.5 20c1.1.8 2.3.8 3.4 0M18.1 20c1.1.8 2.3.8 3.4 0"/><circle class="d" cx="12" cy="16.3" r="1.7"/>',
			'colours' => array( '#ef9a9a' ),
		),
		'clock'             => array(
			'group'   => 'water-and-air',
			'shapes'  => '<circle class="f" cx="12" cy="12" r="9"/><path d="M12 7v5l3.2 2"/>',
			'colours' => array( '#bfe3fb' ),
		),
		// The moon at each of its phases (Sun_Moon::MOON_PHASES), named for it, as the northern
		// hemisphere sees it: its lit side the fill, its dark side the shade, inside its outline.
		'new-moon'          => array(
			'group'   => 'moon',
			'shapes'  => '<circle class="sh" cx="12" cy="12" r="8.5"/><circle cx="12" cy="12" r="8.5"/>',
			'colours' => array( '#fff3c4' ),
		),
		'waxing-crescent'   => array(
			'group'   => 'moon',
			'shapes'  => '<path class="sh" d="M12 3.5a8.5 8.5 0 0 0 0 17 4.25 8.5 0 0 0 0-17z"/><path class="f" d="M12 3.5a8.5 8.5 0 0 1 0 17 4.25 8.5 0 0 0 0-17z"/><circle cx="12" cy="12" r="8.5"/>',
			'colours' => array( '#fff3c4' ),
		),
		'first-quarter'     => array(
			'group'   => 'moon',
			'shapes'  => '<path class="sh" d="M12 3.5a8.5 8.5 0 0 0 0 17z"/><path class="f" d="M12 3.5a8.5 8.5 0 0 1 0 17z"/><circle cx="12" cy="12" r="8.5"/>',
			'colours' => array( '#fff3c4' ),
		),
		'waxing-gibbous'    => array(
			'group'   => 'moon',
			'shapes'  => '<path class="sh" d="M12 3.5a8.5 8.5 0 0 0 0 17 4.25 8.5 0 0 1 0-17z"/><path class="f" d="M12 3.5a8.5 8.5 0 0 1 0 17 4.25 8.5 0 0 1 0-17z"/><circle cx="12" cy="12" r="8.5"/>',
			'colours' => array( '#fff3c4' ),
		),
		'full-moon'         => array(
			'group'   => 'moon',
			'shapes'  => '<circle class="f" cx="12" cy="12" r="8.5"/>',
			'colours' => array( '#fff3c4' ),
		),
		'waning-gibbous'    => array(
			'group'   => 'moon',
			'shapes'  => '<path class="sh" d="M12 3.5a8.5 8.5 0 0 1 0 17 4.25 8.5 0 0 0 0-17z"/><path class="f" d="M12 3.5a8.5 8.5 0 0 0 0 17 4.25 8.5 0 0 0 0-17z"/><circle cx="12" cy="12" r="8.5"/>',
			'colours' => array( '#fff3c4' ),
		),
		'last-quarter'      => array(
			'group'   => 'moon',
			'shapes'  => '<path class="sh" d="M12 3.5a8.5 8.5 0 0 1 0 17z"/><path class="f" d="M12 3.5a8.5 8.5 0 0 0 0 17z"/><circle cx="12" cy="12" r="8.5"/>',
			'colours' => array( '#fff3c4' ),
		),
		'waning-crescent'   => array(
			'group'   => 'moon',
			'shapes'  => '<path class="sh" d="M12 3.5a8.5 8.5 0 0 1 0 17 4.25 8.5 0 0 1 0-17z"/><path class="f" d="M12 3.5a8.5 8.5 0 0 0 0 17 4.25 8.5 0 0 1 0-17z"/><circle cx="12" cy="12" r="8.5"/>',
			'colours' => array( '#fff3c4' ),
		),
		// New, as a new species: a big sparkle and a small one, the second fill.
		'new'               => array(
			'group'   => 'catches',
			'shapes'  => '<path class="f" d="M11 2.5c.6 4.6 2.9 6.9 7.5 7.5-4.6.6-6.9 2.9-7.5 7.5-.6-4.6-2.9-6.9-7.5-7.5 4.6-.6 6.9-2.9 7.5-7.5z"/><path class="f2" d="M18.5 14.5c.3 2 1.2 3 3 3.2-1.8.3-2.7 1.2-3 3.2-.3-2-1.2-3-3-3.2 1.8-.3 2.7-1.2 3-3.2z"/>',
			'colours' => array( '#ffca28', '#ffe082' ),
		),
		// The Stats page's graphs: three columns on a baseline, the tallest the second fill.
		'bar-graph'         => array(
			'group'   => 'pages',
			'shapes'  => '<rect class="f" x="4.5" y="12.5" width="4" height="7.5" rx="1"/><rect class="f2" x="10" y="5" width="4" height="15" rx="1"/><rect class="f" x="15.5" y="9" width="4" height="11" rx="1"/><path d="M2.5 20.5h19"/>',
			'colours' => array( '#64b5f6', '#1e88e5' ),
		),
		// A shop link's price tag, on a slant, with its hole.
		'price-tag'         => array(
			'group'   => 'gear',
			'shapes'  => '<path class="f" d="M3.5 11.6V4.9a1.4 1.4 0 0 1 1.4-1.4h6.7l8.6 8.6a1.5 1.5 0 0 1 0 2.1l-6.5 6.5a1.5 1.5 0 0 1-2.1 0z"/><circle cx="8.2" cy="8.2" r="1.5"/>',
			'colours' => array( '#ffca28' ),
		),
		// The Like button's heart. Drawn as it is before a like: pale pink with Colour, so it shows
		// on a dark theme. Once liked, the button fills it solid: the icon colour, or with Colour
		// its second colour, red (see blocks/like/style.css).
		'heart'             => array(
			'group'   => 'catches',
			'shapes'  => '<path class="f" d="M12 20.3 10.9 19.3C6 14.9 3 12.2 3 8.8 3 6.1 5.1 4 7.8 4c1.6 0 3.2.8 4.2 2 1-1.2 2.6-2 4.2-2C18.9 4 21 6.1 21 8.8c0 3.4-3 6.1-7.9 10.5z"/>',
			'colours' => array( '#ffe1e1', '#ef5350' ),
		),
		// For the site's other pages, as menu icons. Home: a house under its roof, its door the
		// second fill.
		'house'             => array(
			'group'   => 'other-pages',
			'shapes'  => '<path class="f" d="M5 10.3 12 4.2l7 6.1v9.2a1.5 1.5 0 0 1-1.5 1.5h-11A1.5 1.5 0 0 1 5 19.5z"/><path d="M2.8 12.2 12 4.2l9.2 8"/><path class="f2" d="M10 21v-5a1 1 0 0 1 1-1h2a1 1 0 0 1 1 1v5z"/>',
			'colours' => array( '#ffe0b2', '#8d6e63' ),
		),
		// A page of writing, its folded corner the second fill.
		'page'              => array(
			'group'   => 'other-pages',
			'shapes'  => '<path class="f" d="M6.5 2.5H14l5 5v12.5a1.5 1.5 0 0 1-1.5 1.5h-11A1.5 1.5 0 0 1 5 20V4a1.5 1.5 0 0 1 1.5-1.5z"/><path class="f2" d="M14 2.5V7a.5.5 0 0 0 .5.5H19z"/><path d="M8.5 12h7M8.5 15.5h7M8.5 19h4"/>',
			'colours' => array( '#ffffff', '#cfd8dc' ),
		),
		// Posts: a folded newspaper, its inner page curling round at the left, its headline the
		// second fill over two lines of text. The fold sets it apart from the page.
		'newspaper'         => array(
			'group'   => 'other-pages',
			'shapes'  => '<path class="f" d="M6.5 4.5h13A1.5 1.5 0 0 1 21 6v12a2.5 2.5 0 0 1-2.5 2.5H5a2 2 0 0 1-2-2v-9a1 1 0 0 1 1-1h2.5z"/><path d="M6.5 8.5v10a2 2 0 0 1-2 2"/><rect class="f2" x="9.5" y="7.5" width="8.5" height="4" rx=".75"/><path d="M9.5 14.5H18M9.5 17.5H15"/>',
			'colours' => array( '#eceff1', '#546e7a' ),
		),
		// Contact: an envelope, its flap the second fill.
		'envelope'          => array(
			'group'   => 'other-pages',
			'shapes'  => '<rect class="f" x="2.5" y="5.5" width="19" height="13.5" rx="2"/><path class="f2" d="M3.3 6.6 12 13.2l8.7-6.6"/>',
			'colours' => array( '#ffffff', '#90caf9' ),
		),
		// About: a person's head, the second fill, over their shoulders.
		'person'            => array(
			'group'   => 'other-pages',
			'shapes'  => '<circle class="f2" cx="12" cy="8" r="4"/><path class="f" d="M4.5 20.5a7.5 7.5 0 0 1 15 0z"/>',
			'colours' => array( '#4fb3bf', '#b0bec5' ),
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
	 * Every icon creel draws, in its groups, for the angler to pick a menu icon from: those for
	 * creel's pages, for the site's other pages, then by what they show, each group named, with
	 * its icons in the drawings' order, each named and drawn (see svg()). A new drawing joins its
	 * group by itself.
	 *
	 * @return array<int, array{label: string, icons: array<int, array{name: string, label: string, svg: string}>}>
	 */
	public static function groups(): array {
		// The groups, in order.
		$labels = array(
			'pages'           => __( 'creel\'s pages', 'creel' ),
			'other-pages'     => __( 'Other pages', 'creel' ),
			'catches'         => _x( 'Catches', 'icon group', 'creel' ),
			'gear'            => _x( 'Gear', 'icon group', 'creel' ),
			'sun-and-weather' => __( 'Sun and weather', 'creel' ),
			'water-and-air'   => __( 'Water and air', 'creel' ),
			'moon'            => _x( 'Moon', 'icon group', 'creel' ),
		);

		$groups = array_map(
			static fn( string $label ): array => array(
				'label' => $label,
				'icons' => array(),
			),
			$labels
		);
		foreach ( self::DRAWINGS as $name => $drawing ) {
			$groups[ $drawing['group'] ]['icons'][] = array(
				'name'  => $name,
				'label' => self::label( $name ),
				'svg'   => self::svg( $name ),
			);
		}

		return array_values( $groups );
	}

	/**
	 * An icon's name, as the angler picks it, such as Tackle box for other.
	 *
	 * @param string $name The name of an icon creel draws, such as other.
	 */
	private static function label( string $name ): string {
		return match ( $name ) {
			'fish'              => _x( 'Fish', 'icon', 'creel' ),
			'species'           => _x( 'Species', 'icon', 'creel' ),
			'ruler'             => _x( 'Ruler', 'icon', 'creel' ),
			'weight'            => _x( 'Scale', 'icon', 'creel' ),
			'released'          => _x( 'Released', 'icon', 'creel' ),
			'kept'              => _x( 'Kept', 'icon', 'creel' ),
			'trophy'            => _x( 'Trophy', 'icon', 'creel' ),
			'calendar'          => _x( 'Calendar', 'icon', 'creel' ),
			'pin'               => _x( 'Pin', 'icon', 'creel' ),
			'combo'             => _x( 'Rod and reel', 'icon', 'creel' ),
			'rod'               => _x( 'Rod', 'icon', 'creel' ),
			'reel'              => _x( 'Reel', 'icon', 'creel' ),
			'line'              => _x( 'Line', 'icon', 'creel' ),
			'bait'              => _x( 'Bait', 'icon', 'creel' ),
			'tackle'            => _x( 'Hook and sinker', 'icon', 'creel' ),
			'other'             => _x( 'Tackle box', 'icon', 'creel' ),
			'dawn'              => _x( 'Dawn', 'icon', 'creel' ),
			'day'               => _x( 'Day', 'icon', 'creel' ),
			'dusk'              => _x( 'Dusk', 'icon', 'creel' ),
			'night'             => _x( 'Night', 'icon', 'creel' ),
			'sunny'             => _x( 'Sunny', 'icon', 'creel' ),
			'clear'             => _x( 'Clear night', 'icon', 'creel' ),
			'partly-cloudy'     => _x( 'Partly cloudy', 'icon', 'creel' ),
			'overcast'          => _x( 'Overcast', 'icon', 'creel' ),
			'fog'               => _x( 'Fog', 'icon', 'creel' ),
			'rain'              => _x( 'Rain', 'icon', 'creel' ),
			'snow'              => _x( 'Snow', 'icon', 'creel' ),
			'thunderstorm'      => _x( 'Thunderstorm', 'icon', 'creel' ),
			'wind'              => _x( 'Wind', 'icon', 'creel' ),
			'pressure'          => _x( 'Air pressure', 'icon', 'creel' ),
			'flow'              => _x( 'Flow', 'icon', 'creel' ),
			'level'             => _x( 'Water level', 'icon', 'creel' ),
			'water-temperature' => _x( 'Water temperature', 'icon', 'creel' ),
			'clock'             => _x( 'Clock', 'icon', 'creel' ),
			'new-moon'          => _x( 'New moon', 'icon', 'creel' ),
			'waxing-crescent'   => _x( 'Waxing crescent', 'icon', 'creel' ),
			'first-quarter'     => _x( 'First quarter', 'icon', 'creel' ),
			'waxing-gibbous'    => _x( 'Waxing gibbous', 'icon', 'creel' ),
			'full-moon'         => _x( 'Full moon', 'icon', 'creel' ),
			'waning-gibbous'    => _x( 'Waning gibbous', 'icon', 'creel' ),
			'last-quarter'      => _x( 'Last quarter', 'icon', 'creel' ),
			'waning-crescent'   => _x( 'Waning crescent', 'icon', 'creel' ),
			'new'               => _x( 'New', 'icon', 'creel' ),
			'bar-graph'         => _x( 'Bar graph', 'icon', 'creel' ),
			'price-tag'         => _x( 'Price tag', 'icon', 'creel' ),
			'heart'             => _x( 'Heart', 'icon', 'creel' ),
			'house'             => _x( 'House', 'icon', 'creel' ),
			'page'              => _x( 'Page', 'icon', 'creel' ),
			'newspaper'         => _x( 'Newspaper', 'icon', 'creel' ),
			'envelope'          => _x( 'Envelope', 'icon', 'creel' ),
			'person'            => _x( 'Person', 'icon', 'creel' ),
			// A drawing not named here yet, still listed.
			default             => ucfirst( str_replace( '-', ' ', $name ) ),
		};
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

	/**
	 * An icon on a ribbon: a solid shape behind it, hanging from the top edge of the box it's in,
	 * such as the personal best's trophy on a card. The ribbon is drawn by creel's styles in the
	 * icon style's colour (see blocks/look.css), not by the icon. Named, it's an image screen
	 * readers read out by its name; otherwise they skip it.
	 *
	 * @param string $name  The icon's name, such as trophy.
	 * @param string $label Its name for screen readers, such as Personal best, or '' to hide it.
	 * @return string The ribbon's HTML, or '' for an icon creel doesn't draw.
	 */
	public static function ribbon( string $name, string $label = '' ): string {
		if ( ! self::has( $name ) ) {
			return '';
		}

		$aria = '' === $label ? 'aria-hidden="true"' : 'role="img" aria-label="' . esc_attr( $label ) . '"';

		// The shadow goes on the outer span, as the ribbon's shape would clip it.
		return '<span class="creel-ribbon" ' . $aria . '><span class="creel-ribbon-shape">' . self::svg( $name ) . '</span></span>';
	}
}
