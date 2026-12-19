<?php
/**
 * Sun_Moon class.
 *
 * Its moon is a PHP port of part of SunCalc 2.1.4 (https://github.com/mourner/suncalc):
 * getMoonIllumination()'s phase, with the sun's and moon's longitudes it's worked out from.
 * SunCalc's notice, kept as its licence asks:
 *
 * Copyright (c) 2026, Volodymyr Agafonkin
 * All rights reserved.
 *
 * Redistribution and use in source and binary forms, with or without modification, are
 * permitted provided that the following conditions are met:
 *
 *    1. Redistributions of source code must retain the above copyright notice, this list of
 *       conditions and the following disclaimer.
 *
 *    2. Redistributions in binary form must reproduce the above copyright notice, this list
 *       of conditions and the following disclaimer in the documentation and/or other materials
 *       provided with the distribution.
 *
 * THIS SOFTWARE IS PROVIDED BY THE COPYRIGHT HOLDERS AND CONTRIBUTORS "AS IS" AND ANY
 * EXPRESS OR IMPLIED WARRANTIES, INCLUDING, BUT NOT LIMITED TO, THE IMPLIED WARRANTIES OF
 * MERCHANTABILITY AND FITNESS FOR A PARTICULAR PURPOSE ARE DISCLAIMED. IN NO EVENT SHALL THE
 * COPYRIGHT HOLDER OR CONTRIBUTORS BE LIABLE FOR ANY DIRECT, INDIRECT, INCIDENTAL, SPECIAL,
 * EXEMPLARY, OR CONSEQUENTIAL DAMAGES (INCLUDING, BUT NOT LIMITED TO, PROCUREMENT OF
 * SUBSTITUTE GOODS OR SERVICES; LOSS OF USE, DATA, OR PROFITS; OR BUSINESS INTERRUPTION)
 * HOWEVER CAUSED AND ON ANY THEORY OF LIABILITY, WHETHER IN CONTRACT, STRICT LIABILITY, OR
 * TORT (INCLUDING NEGLIGENCE OR OTHERWISE) ARISING IN ANY WAY OUT OF THE USE OF THIS
 * SOFTWARE, EVEN IF ADVISED OF THE POSSIBILITY OF SUCH DAMAGE.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * Where the sun and moon were at a moment, worked out on the server with no outside service.
 *
 * The sun stage, at a place, comes from PHP's date_sun_info(): Dawn from first light (the start of
 * civil twilight) until an hour after sunrise, Dusk from an hour before sunset until last light (the
 * end of civil twilight), Day between them and Night the rest.
 *
 * The moon's phase is one of eight names, from how far the moon is through its cycle: how far
 * ahead of the sun it is along the ecliptic, as SunCalc works it out from Meeus's Astronomical
 * Algorithms (chapters 22, 25 and 47). A quarter's name holds within a day's mean motion of it,
 * about a day either side, and the crescents and gibbous moons fill the days between.
 */
final class Sun_Moon {

	/**
	 * Dawn: from first light until an hour after sunrise.
	 */
	public const DAWN = 'dawn';

	/**
	 * Day: from an hour after sunrise until an hour before sunset.
	 */
	public const DAY = 'day';

	/**
	 * Dusk: from an hour before sunset until last light.
	 */
	public const DUSK = 'dusk';

	/**
	 * Night: from last light until first light.
	 */
	public const NIGHT = 'night';

	/**
	 * The sun stages, in the day's order from first light.
	 */
	public const SUN_STAGES = array( self::DAWN, self::DAY, self::DUSK, self::NIGHT );

	/**
	 * The moon's phases, in its order from new: each quarter, then the shape it has until the next.
	 */
	public const MOON_PHASES = array( 'new-moon', 'waxing-crescent', 'first-quarter', 'waxing-gibbous', 'full-moon', 'waning-gibbous', 'last-quarter', 'waning-crescent' );

	/**
	 * An hour, in seconds.
	 */
	private const HOUR = 3600;

	/**
	 * The moon's mean cycle from new to new, in days.
	 */
	private const SYNODIC_MONTH = 29.530588853;

	/**
	 * The periodic terms for the moon's longitude, from Meeus's table 47.A as SunCalc has it: the
	 * multiples of D, M, M' and F, then Σl in millionths of a degree. The table's one row with no
	 * longitude term is left out.
	 */
	private const MOON_LONGITUDE_TERMS = array(
		array( 0, 0, 1, 0, 6288774 ),
		array( 2, 0, -1, 0, 1274027 ),
		array( 2, 0, 0, 0, 658314 ),
		array( 0, 0, 2, 0, 213618 ),
		array( 0, 1, 0, 0, -185116 ),
		array( 0, 0, 0, 2, -114332 ),
		array( 2, 0, -2, 0, 58793 ),
		array( 2, -1, -1, 0, 57066 ),
		array( 2, 0, 1, 0, 53322 ),
		array( 2, -1, 0, 0, 45758 ),
		array( 0, 1, -1, 0, -40923 ),
		array( 1, 0, 0, 0, -34720 ),
		array( 0, 1, 1, 0, -30383 ),
		array( 2, 0, 0, -2, 15327 ),
		array( 0, 0, 1, 2, -12528 ),
		array( 0, 0, 1, -2, 10980 ),
		array( 4, 0, -1, 0, 10675 ),
		array( 0, 0, 3, 0, 10034 ),
		array( 4, 0, -2, 0, 8548 ),
		array( 2, 1, -1, 0, -7888 ),
		array( 2, 1, 0, 0, -6766 ),
		array( 1, 0, -1, 0, -5163 ),
		array( 1, 1, 0, 0, 4987 ),
		array( 2, -1, 1, 0, 4036 ),
		array( 2, 0, 2, 0, 3994 ),
		array( 4, 0, 0, 0, 3861 ),
		array( 2, 0, -3, 0, 3665 ),
		array( 0, 1, -2, 0, -2689 ),
		array( 2, 0, -1, 2, -2602 ),
		array( 2, -1, -2, 0, 2390 ),
		array( 1, 0, 1, 0, -2348 ),
		array( 2, -2, 0, 0, 2236 ),
		array( 0, 1, 2, 0, -2120 ),
		array( 0, 2, 0, 0, -2069 ),
		array( 2, -2, -1, 0, 2048 ),
		array( 2, 0, 1, -2, -1773 ),
		array( 2, 0, 0, 2, -1595 ),
		array( 4, -1, -1, 0, 1215 ),
		array( 0, 0, 2, 2, -1110 ),
		array( 3, 0, -1, 0, -892 ),
		array( 2, 1, 1, 0, -810 ),
		array( 4, -1, -2, 0, 759 ),
		array( 0, 2, -1, 0, -713 ),
		array( 2, 2, -1, 0, -700 ),
		array( 2, 1, -2, 0, 691 ),
		array( 2, -1, 0, -2, 596 ),
		array( 4, 0, 1, 0, 549 ),
		array( 0, 0, 4, 0, 537 ),
		array( 4, -1, 0, 0, 520 ),
		array( 1, 0, -2, 0, -487 ),
		array( 2, 1, 0, -2, -399 ),
		array( 0, 0, 2, -2, -381 ),
		array( 1, 1, 1, 0, 351 ),
		array( 3, 0, -2, 0, -340 ),
		array( 4, 0, -3, 0, 330 ),
		array( 2, -1, 2, 0, 327 ),
		array( 0, 2, 1, 0, -323 ),
		array( 1, 1, -1, 0, 299 ),
		array( 2, 0, 3, 0, 294 ),
	);

	/**
	 * The sun stage at a place and moment.
	 *
	 * Each stage belongs to a solar day, from the solar midnight before its noon to the one after,
	 * so the light of a summer night far north, where the sky never darkens, is Dusk until solar
	 * midnight and Dawn after it. Where the sun doesn't set, it's Day all day; where it doesn't
	 * rise, Dawn runs from first light until noon and Dusk from noon until last light, as they do
	 * on a day too short for an hour of each.
	 *
	 * @param \DateTimeImmutable $moment   The moment, by the clock where it was: its date is the
	 *                                     day the place's sunrise and sunset are taken from.
	 * @param Position           $position The place.
	 * @return string Sun_Moon::DAWN, DAY, DUSK or NIGHT.
	 */
	public static function sun_stage( \DateTimeImmutable $moment, Position $position ): string {
		$at  = $moment->getTimestamp();
		$day = self::sun_day( $moment, $position );
		if ( $at < $day['transit'] - 12 * self::HOUR ) {
			$day = self::sun_day( $moment->modify( '-1 day' ), $position );
		} elseif ( $at >= $day['transit'] + 12 * self::HOUR ) {
			$day = self::sun_day( $moment->modify( '+1 day' ), $position );
		}

		// The sun up all day.
		if ( true === $day['sunrise'] ) {
			return self::DAY;
		}
		// Never more than 6° below the horizon, the sky is light from solar midnight to solar
		// midnight; always more, it's dark.
		$first_light = self::time_or( $day['civil_twilight_begin'], $day['transit'] - 12 * self::HOUR );
		$last_light  = self::time_or( $day['civil_twilight_end'], $day['transit'] + 12 * self::HOUR );
		if ( null === $first_light || null === $last_light || $at < $first_light || $at >= $last_light ) {
			return self::NIGHT;
		}

		$dawn_ends   = is_int( $day['sunrise'] ) ? min( $day['sunrise'] + self::HOUR, $day['transit'] ) : $day['transit'];
		$dusk_starts = is_int( $day['sunset'] ) ? max( $day['sunset'] - self::HOUR, $day['transit'] ) : $day['transit'];
		if ( $at < $dawn_ends ) {
			return self::DAWN;
		}

		return $at < $dusk_starts ? self::DAY : self::DUSK;
	}

	/**
	 * The moon's phase at a moment.
	 *
	 * @param \DateTimeImmutable $moment The moment.
	 * @return string One of Sun_Moon::MOON_PHASES.
	 */
	public static function moon_phase( \DateTimeImmutable $moment ): string {
		$quarters = self::moon_cycle( $moment ) * 4;
		$nearest  = round( $quarters );

		// Within a day's mean motion of a quarter, the moon takes its name; otherwise its shape's.
		if ( abs( $quarters - $nearest ) / 4 < 1 / self::SYNODIC_MONTH ) {
			return self::MOON_PHASES[ ( (int) $nearest % 4 ) * 2 ];
		}

		return self::MOON_PHASES[ (int) floor( $quarters ) * 2 + 1 ];
	}

	/**
	 * How far the moon is through its cycle at a moment: 0 at the new moon, 0.25 at the first
	 * quarter, 0.5 at the full moon and 0.75 at the last quarter, by how far it's ahead of the sun
	 * in ecliptic longitude (SunCalc's getMoonIllumination()'s phase).
	 *
	 * @param \DateTimeImmutable $moment The moment.
	 * @return float From 0 up to 1.
	 */
	public static function moon_cycle( \DateTimeImmutable $moment ): float {
		// Days since J2000, in Terrestrial Time, which the positions are worked out in.
		$days = $moment->getTimestamp() / 86400 - 10957.5;
		$days = $days + self::delta_t( $days ) / 86400;

		$cycle = fmod( ( self::moon_longitude( $days ) - self::sun_longitude( $days ) ) / ( 2 * M_PI ), 1 );

		return fmod( $cycle + 1, 1 );
	}

	/**
	 * ΔT, Terrestrial Time less Universal Time, in seconds: Espenak and Meeus's fits, good from
	 * about 1900 to 2150 (SunCalc's deltaT()).
	 *
	 * @param float $days Days since J2000.
	 */
	private static function delta_t( float $days ): float {
		$year = 2000 + $days / 365.2425;
		if ( $year < 1920 ) {
			$t = $year - 1900;
			return -2.79 + $t * ( 1.494119 + $t * ( -0.0598939 + $t * ( 0.0061966 - $t * 0.000197 ) ) );
		}
		if ( $year < 1941 ) {
			$t = $year - 1920;
			return 21.20 + $t * ( 0.84493 + $t * ( -0.076100 + $t * 0.0020936 ) );
		}
		if ( $year < 1961 ) {
			$t = $year - 1950;
			return 29.07 + $t * ( 0.407 + $t * ( -1 / 233 + $t / 2547 ) );
		}
		if ( $year < 1986 ) {
			$t = $year - 1975;
			return 45.45 + $t * ( 1.067 + $t * ( -1 / 260 - $t / 718 ) );
		}
		if ( $year < 2005 ) {
			$t = $year - 2000;
			return 63.86 + $t * ( 0.3345 + $t * ( -0.060374 + $t * ( 0.0017275 + $t * ( 0.000651814 + $t * 0.00002373599 ) ) ) );
		}
		if ( $year < 2050 ) {
			$t = $year - 2000;
			return 62.92 + $t * ( 0.32217 + $t * 0.005589 );
		}
		$t = ( $year - 1820 ) / 100;

		return -20 + 32 * $t * $t - 0.5628 * ( 2150 - $year );
	}

	/**
	 * The sun's apparent ecliptic longitude, in radians (Meeus chapter 25; SunCalc's sunCoords()).
	 *
	 * @param float $days Days since J2000, in Terrestrial Time.
	 */
	private static function sun_longitude( float $days ): float {
		$t      = $days / 36525;
		$mean   = deg2rad( 280.46646 + $t * ( 36000.76983 + $t * 0.0003032 ) );
		$m      = deg2rad( 357.52911 + $t * ( 35999.05029 - $t * 0.0001537 ) );
		$sin_m  = sin( $m );
		$centre = deg2rad(
			( 1.914602 - $t * ( 0.004817 + $t * 0.000014 ) ) * $sin_m
			+ ( 0.019993 - 0.000101 * $t ) * 2 * $sin_m * cos( $m )
			+ 0.000289 * $sin_m * ( 3 - 4 * $sin_m * $sin_m )
		);
		$node   = deg2rad( 125.04 - 1934.136 * $t );

		// Less nutation and aberration.
		return $mean + $centre - deg2rad( 0.00569 + 0.00478 * sin( $node ) );
	}

	/**
	 * The moon's apparent ecliptic longitude, in radians (Meeus chapter 47, with chapter 22's
	 * nutation; SunCalc's moonCoords()).
	 *
	 * @param float $days Days since J2000, in Terrestrial Time.
	 */
	private static function moon_longitude( float $days ): float {
		$t = $days / 36525;

		// The fundamental arguments, in degrees (47.1 to 47.5).
		$mean_longitude = 218.3164477 + $t * ( 481267.88123421 + $t * ( -0.0015786 + $t * ( 1 / 538841 - $t / 65194000 ) ) );
		$elongation     = 297.8501921 + $t * ( 445267.1114034 + $t * ( -0.0018819 + $t * ( 1 / 545868 - $t / 113065000 ) ) );
		$sun_anomaly    = 357.5291092 + $t * ( 35999.0502909 + $t * ( -0.0001536 + $t / 24490000 ) );
		$moon_anomaly   = 134.9633964 + $t * ( 477198.8675055 + $t * ( 0.0087414 + $t * ( 1 / 69699 - $t / 14712000 ) ) );
		$latitude_arg   = 93.2720950 + $t * ( 483202.0175233 + $t * ( -0.0036539 + $t * ( -1 / 3526000 + $t / 863310000 ) ) );
		// The Earth's orbit's eccentricity, which terms in the sun's anomaly are scaled by, once
		// for each multiple of it.
		$eccentricity = 1 - $t * ( 0.002516 + $t * 0.0000074 );
		$scales       = array( 1, $eccentricity, $eccentricity ** 2 );

		$sum = 0.0;
		foreach ( self::MOON_LONGITUDE_TERMS as list( $d, $m, $m_prime, $f, $coefficient ) ) {
			$argument = deg2rad( $d * $elongation + $m * $sun_anomaly + $m_prime * $moon_anomaly + $f * $latitude_arg );
			$sum     += $coefficient * $scales[ abs( $m ) ] * sin( $argument );
		}
		// Venus's and Jupiter's pulls (47, page 342).
		$sum += 3958 * sin( deg2rad( 119.75 + 131.849 * $t ) )
			+ 1962 * sin( deg2rad( $mean_longitude - $latitude_arg ) )
			+ 318 * sin( deg2rad( 53.09 + 479264.290 * $t ) );

		return deg2rad( $mean_longitude + $sum / 1e6 + self::nutation_in_longitude( $t ) );
	}

	/**
	 * Nutation in longitude, Δψ, in degrees (Meeus chapter 22's shorter series).
	 *
	 * @param float $t Julian centuries since J2000, in Terrestrial Time.
	 */
	private static function nutation_in_longitude( float $t ): float {
		$node      = deg2rad( 125.04452 - 1934.136261 * $t );
		$sun_mean  = deg2rad( 280.4665 + 36000.7698 * $t );
		$moon_mean = deg2rad( 218.3165 + 481267.8813 * $t );

		return ( -17.20 * sin( $node ) - 1.32 * sin( 2 * $sun_mean ) - 0.23 * sin( 2 * $moon_mean ) + 0.21 * sin( 2 * $node ) ) / 3600;
	}

	/**
	 * When the sun rises and sets on a day at a place, as date_sun_info() gives them: each a Unix
	 * time, or true or false for a sun that stays above or below that height all day.
	 *
	 * @param \DateTimeImmutable $day      A moment on the day, by the clock where it was.
	 * @param Position           $position The place.
	 * @return array<string, int|bool> By date_sun_info()'s names, such as sunrise and transit (noon).
	 */
	private static function sun_day( \DateTimeImmutable $day, Position $position ): array {
		// date_sun_info() takes the date a time falls on in PHP's time zone.
		$noon = new \DateTimeImmutable( $day->format( 'Y-m-d' ) . ' 12:00', new \DateTimeZone( date_default_timezone_get() ) );

		return date_sun_info( $noon->getTimestamp(), $position->latitude, $position->longitude );
	}

	/**
	 * A time date_sun_info() gives, or another when it gives true for a sun that never goes that
	 * far below the horizon.
	 *
	 * @param int|bool $time      The time, or true or false.
	 * @param int      $otherwise The time to take for true.
	 * @return int|null The time, or null for false: the sun always further below.
	 */
	private static function time_or( int|bool $time, int $otherwise ): ?int {
		if ( is_int( $time ) ) {
			return $time;
		}

		return $time ? $otherwise : null;
	}
}
