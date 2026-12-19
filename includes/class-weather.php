<?php
/**
 * Weather class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * Reading the weather a service gives (decided in #100): the sky from a WMO weather code, the air
 * pressure's trend from its change over the 3 hours before, and the wind's compass point. Pure:
 * nothing here needs WordPress.
 */
final class Weather {

	/**
	 * The seven skies, from clear to stormy.
	 */
	public const SKIES = array( 'sunny', 'partly-cloudy', 'overcast', 'fog', 'rain', 'snow', 'thunderstorm' );

	/**
	 * A sunny sky at night, as it's shown: a moon for its icon.
	 */
	public const CLEAR = 'clear';

	/**
	 * The air pressure's trends.
	 */
	public const TRENDS = array( 'rising', 'falling', 'steady' );

	/**
	 * The compass points the wind comes from, clockwise from north.
	 */
	public const POINTS = array( 'n', 'ne', 'e', 'se', 's', 'sw', 'w', 'nw' );

	/**
	 * Each WMO weather code Open-Meteo documents, by the sky creel reads it as. "Mainly clear" is
	 * sunny; drizzle, freezing rain and showers are rain; snow grains and snow showers are snow;
	 * thunderstorms with hail are thunderstorms.
	 */
	private const CODES = array(
		'sunny'         => array( 0, 1 ),
		'partly-cloudy' => array( 2 ),
		'overcast'      => array( 3 ),
		'fog'           => array( 45, 48 ),
		'rain'          => array( 51, 53, 55, 56, 57, 61, 63, 65, 66, 67, 80, 81, 82 ),
		'snow'          => array( 71, 73, 75, 77, 85, 86 ),
		'thunderstorm'  => array( 95, 96, 99 ),
	);

	/**
	 * How much the pressure must change over the 3 hours before to be rising or falling, in hPa.
	 */
	private const TREND_CHANGE = 1.0;

	/**
	 * The sky a WMO weather code reads as.
	 *
	 * @param int $code The code.
	 * @return string|null One of SKIES, or null for a code Open-Meteo doesn't document.
	 */
	public static function sky( int $code ): ?string {
		foreach ( self::CODES as $sky => $codes ) {
			if ( in_array( $code, $codes, true ) ) {
				return $sky;
			}
		}

		return null;
	}

	/**
	 * A sky as it's shown: a sunny sky at night is clear.
	 *
	 * @param string $sky       One of SKIES.
	 * @param string $sun_stage The sun stage then, one of Sun_Moon::SUN_STAGES, or '' if unknown.
	 * @return string The sky, or CLEAR.
	 */
	public static function sky_shown( string $sky, string $sun_stage ): string {
		return 'sunny' === $sky && Sun_Moon::NIGHT === $sun_stage ? self::CLEAR : $sky;
	}

	/**
	 * The air pressure's trend: steady when it changed by under 1 hPa over the 3 hours before,
	 * as the US National Weather Service reads a pressure tendency, else rising or falling.
	 *
	 * @param float $then The pressure 3 hours before, in hPa.
	 * @param float $now  The pressure at the hour, in hPa.
	 * @return string One of TRENDS.
	 */
	public static function pressure_trend( float $then, float $now ): string {
		$change = $now - $then;
		// Pressures come to a tenth of a hPa, so a change of 1 hPa may be a hair under it.
		if ( abs( $change ) + 1e-6 < self::TREND_CHANGE ) {
			return 'steady';
		}

		return $change > 0 ? 'rising' : 'falling';
	}

	/**
	 * The compass point nearest a direction.
	 *
	 * @param float $degrees The direction the wind comes from, clockwise from north.
	 * @return string One of POINTS.
	 */
	public static function compass_point( float $degrees ): string {
		$turned = fmod( fmod( $degrees, 360 ) + 360, 360 );

		return self::POINTS[ (int) round( $turned / 45 ) % 8 ];
	}

	/**
	 * The direction a compass point faces, clockwise from north.
	 *
	 * @param string $point One of POINTS.
	 * @return int The degrees.
	 */
	public static function degrees_of( string $point ): int {
		return 45 * (int) array_search( $point, self::POINTS, true );
	}
}
