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
	 * The Earth's mean radius, in metres.
	 */
	private const EARTH_RADIUS = 6371008.8;

	/**
	 * How far it is to another position, in metres along the Earth's surface (taken as a sphere,
	 * which is within half a percent).
	 *
	 * @param Position $other The other position.
	 */
	public function distance_to( Position $other ): float {
		$half_chord = sin( deg2rad( $other->latitude - $this->latitude ) / 2 ) ** 2
			+ cos( deg2rad( $this->latitude ) ) * cos( deg2rad( $other->latitude ) ) * sin( deg2rad( $other->longitude - $this->longitude ) / 2 ) ** 2;

		return 2 * self::EARTH_RADIUS * asin( min( 1.0, sqrt( $half_chord ) ) );
	}

	/**
	 * Degrees as creel writes them: up to 7 decimals (about a centimetre), with no trailing zeros.
	 *
	 * @param float $degrees The degrees.
	 */
	public static function degrees( float $degrees ): string {
		return rtrim( rtrim( sprintf( '%.7F', $degrees ), '0' ), '.' );
	}
}
