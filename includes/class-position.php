<?php
/**
 * Position class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * An exact GPS point: where a catch was made, or where a photo says it was taken.
 */
final class Position {

	/**
	 * Holds a position.
	 *
	 * @param float $latitude  Degrees north, -90 to 90 (negative for south).
	 * @param float $longitude Degrees east, -180 to 180 (negative for west).
	 */
	public function __construct(
		public readonly float $latitude,
		public readonly float $longitude,
	) {}

	/**
	 * Degrees as creel writes them: up to 7 decimals (about a centimetre), with no trailing zeros.
	 *
	 * @param float $degrees The degrees.
	 */
	public static function degrees( float $degrees ): string {
		return rtrim( rtrim( sprintf( '%.7F', $degrees ), '0' ), '.' );
	}
}
