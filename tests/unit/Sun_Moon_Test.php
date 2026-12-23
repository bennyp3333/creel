<?php
/**
 * Tests for the sun stage and the moon's phase.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Position;
use Creel\Sun_Moon;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Where the sun and moon were when a fish was caught, worked out with no outside service: the
 * sun stage from the place and the moment by the clock there, and the moon's phase from the
 * moment. Each case is checked against the US Naval Observatory's tables (aa.usno.navy.mil), a
 * few minutes either side of each time they give, as two ways of working them out may differ by
 * a minute, and further far north, where the sun climbs slowly: PHP 8.2's date_sun_info() takes
 * sunrise and sunset with the sun a little lower than the Observatory and PHP 8.3 on do, which
 * at 63°N puts them up to 5 minutes out.
 *
 * The places are made up, at round degrees out at sea.
 */
final class Sun_Moon_Test extends TestCase {

	/**
	 * A day, in minutes.
	 */
	private const DAY = 1440;

	/**
	 * Moments either side of first light, sunrise and an hour after, an hour before sunset and
	 * sunset, and last light, on days the Naval Observatory gives them, in clocks across the world.
	 *
	 * @return array<string, array{string, float, float, string, string}> The date, latitude,
	 *                                                                    longitude, the clock's
	 *                                                                    offset, then the time on
	 *                                                                    that clock and the stage.
	 */
	public static function stages(): array {
		// How many minutes either side of each time.
		$near      = 3;
		$far_north = 7;
		$cases     = array();
		foreach ( array(
			// Civil twilight 04:56, sunrise 05:33, sunset 21:10, civil twilight's end 21:48.
			'the Pacific off Oregon at midsummer'   => array( '2026-06-21', 45.0, -125.0, '-07:00', '04:56', '05:33', '21:10', '21:48', $near ),
			'the Pacific off Oregon at midwinter'   => array( '2026-12-21', 45.0, -125.0, '-08:00', '07:21', '07:55', '16:41', '17:15', $near ),
			// A clock ahead of UTC: first light here is the evening before in UTC.
			'the Tasman Sea in January'             => array( '2026-01-10', -40.0, 150.0, '+11:00', '05:11', '05:43', '20:31', '21:03', $near ),
			'the Gulf of Guinea at the equinox'     => array( '2026-09-23', 0.0, 0.0, '+00:00', '05:28', '05:49', '17:56', '18:16', $near ),
			'the Arabian Sea, on a half-hour clock' => array( '2026-04-02', 10.0, 75.0, '+05:30', '06:06', '06:27', '18:40', '19:02', $near ),
			// Under five hours of sun, so under three of Day.
			'the North Atlantic at midwinter'       => array( '2026-12-21', 63.0, -20.0, '+00:00', '09:46', '10:57', '15:39', '16:51', $far_north ),
		) as $place => list( $date, $latitude, $longitude, $offset, $first_light, $sunrise, $sunset, $last_light, $margin ) ) {
			foreach ( array(
				'before first light'                => array( $first_light, -$margin, Sun_Moon::NIGHT ),
				'after first light'                 => array( $first_light, $margin, Sun_Moon::DAWN ),
				'after sunrise'                     => array( $sunrise, $margin, Sun_Moon::DAWN ),
				'just before an hour after sunrise' => array( $sunrise, 60 - $margin, Sun_Moon::DAWN ),
				'just after an hour after sunrise'  => array( $sunrise, 60 + $margin, Sun_Moon::DAY ),
				'just before an hour before sunset' => array( $sunset, -60 - $margin, Sun_Moon::DAY ),
				'just after an hour before sunset'  => array( $sunset, -60 + $margin, Sun_Moon::DUSK ),
				'after sunset'                      => array( $sunset, $margin, Sun_Moon::DUSK ),
				'before last light'                 => array( $last_light, -$margin, Sun_Moon::DUSK ),
				'after last light'                  => array( $last_light, $margin, Sun_Moon::NIGHT ),
			) as $when => list( $time, $minutes, $stage ) ) {
				$cases[ "{$place}, {$when}" ] = array( $date, $latitude, $longitude, $offset, self::minutes_after( $time, $minutes ), $stage );
			}
		}

		return $cases;
	}

	/**
	 * The sun stage, at moments either side of each time the Naval Observatory gives.
	 *
	 * @dataProvider stages
	 *
	 * @param string $date      The date by the clock there.
	 * @param float  $latitude  The place's latitude.
	 * @param float  $longitude The place's longitude.
	 * @param string $offset    The clock's offset from UTC.
	 * @param string $time      The time on that clock.
	 * @param string $stage     The sun stage then.
	 */
	public function test_the_sun_stage_turns_at_first_light_an_hour_after_sunrise_an_hour_before_sunset_and_last_light( string $date, float $latitude, float $longitude, string $offset, string $time, string $stage ): void {
		$this->assertSame( $stage, Sun_Moon::sun_stage( $this->moment( $date, $time, $offset ), new Position( $latitude, $longitude ) ) );
	}

	/**
	 * A moment's sun stage doesn't hang on the clock it's written by, even one whose date isn't
	 * the place's, such as a camera left on another time zone's.
	 *
	 * @dataProvider stages
	 *
	 * @param string $date      The date by the clock there.
	 * @param float  $latitude  The place's latitude.
	 * @param float  $longitude The place's longitude.
	 * @param string $offset    The clock's offset from UTC.
	 * @param string $time      The time on that clock.
	 * @param string $stage     The sun stage then.
	 */
	public function test_the_same_moment_by_any_clock_has_the_same_sun_stage( string $date, float $latitude, float $longitude, string $offset, string $time, string $stage ): void {
		foreach ( array( '-12:00', '-05:00', '+00:00', '+09:30', '+14:00' ) as $other_clock ) {
			$moment = $this->moment( $date, $time, $offset )->setTimezone( new DateTimeZone( $other_clock ) );

			$this->assertSame( $stage, Sun_Moon::sun_stage( $moment, new Position( $latitude, $longitude ) ), "By a clock at {$other_clock}, " . $moment->format( 'Y-m-d H:i' ) . ' should be ' . $stage . '.' );
		}
	}

	/**
	 * Days far north, where the sky never darkens, the sun never sets or rises, or rises for
	 * under two hours, as the Naval Observatory gives them.
	 *
	 * @return array<string, array{string, float, float, string, string}> The date, latitude,
	 *                                                                    longitude, the clock's
	 *                                                                    offset, then the time on
	 *                                                                    that clock and the stage.
	 */
	public static function far_north(): array {
		// Midsummer at 63°N: never more than 6° below the horizon, so light all night. Sunrise
		// 03:12, noon 13:22, sunset 23:31: solar midnight is at 01:22.
		$white_night = array( '2026-06-21', 63.0, -20.0, '+00:00' );
		// Midwinter at 70°N: civil twilight 10:54 to 15:02, with no sunrise. Noon is at 12:58.
		$polar_night = array( '2026-12-21', 70.0, 0.0, '+01:00' );
		// Midwinter at 66.8°N: sunrise 12:03, noon 12:58, sunset 13:53.
		$short_day = array( '2026-12-21', 66.8, 0.0, '+01:00' );

		return array(
			'a white night, after midnight but before solar midnight' => array( ...$white_night, '00:30', Sun_Moon::DUSK ),
			'a white night, after solar midnight'     => array( ...$white_night, '02:00', Sun_Moon::DAWN ),
			// Seven minutes either side, as in stages().
			'a white night, just before an hour after sunrise' => array( ...$white_night, '04:05', Sun_Moon::DAWN ),
			'a white night, just after an hour after sunrise' => array( ...$white_night, '04:19', Sun_Moon::DAY ),
			'a white night, just before an hour before sunset' => array( ...$white_night, '22:24', Sun_Moon::DAY ),
			'a white night, just after an hour before sunset' => array( ...$white_night, '22:38', Sun_Moon::DUSK ),
			'a white night, before midnight'          => array( ...$white_night, '23:59', Sun_Moon::DUSK ),
			'a polar night, before first light'       => array( ...$polar_night, '10:51', Sun_Moon::NIGHT ),
			'a polar night, after first light'        => array( ...$polar_night, '10:57', Sun_Moon::DAWN ),
			'a polar night, before noon'              => array( ...$polar_night, '12:30', Sun_Moon::DAWN ),
			'a polar night, after noon'               => array( ...$polar_night, '13:30', Sun_Moon::DUSK ),
			'a polar night, before last light'        => array( ...$polar_night, '14:59', Sun_Moon::DUSK ),
			'a polar night, after last light'         => array( ...$polar_night, '15:05', Sun_Moon::NIGHT ),
			'a short day, after sunrise'              => array( ...$short_day, '12:10', Sun_Moon::DAWN ),
			'a short day, before noon'                => array( ...$short_day, '12:50', Sun_Moon::DAWN ),
			'a short day, after noon'                 => array( ...$short_day, '13:06', Sun_Moon::DUSK ),
			'a short day, before sunset'              => array( ...$short_day, '13:45', Sun_Moon::DUSK ),
			'the midnight sun, at night'              => array( '2026-06-21', 75.0, 0.0, '+02:00', '02:00', Sun_Moon::DAY ),
			'the midnight sun, at noon'               => array( '2026-06-21', 75.0, 0.0, '+02:00', '14:00', Sun_Moon::DAY ),
			'the polar night\'s darkest, at noon'     => array( '2026-12-21', 75.0, 0.0, '+01:00', '12:00', Sun_Moon::NIGHT ),
			'the polar night\'s darkest, at midnight' => array( '2026-12-21', 75.0, 0.0, '+01:00', '00:00', Sun_Moon::NIGHT ),
		);
	}

	/**
	 * The sun stage far north.
	 *
	 * @dataProvider far_north
	 *
	 * @param string $date      The date by the clock there.
	 * @param float  $latitude  The place's latitude.
	 * @param float  $longitude The place's longitude.
	 * @param string $offset    The clock's offset from UTC.
	 * @param string $time      The time on that clock.
	 * @param string $stage     The sun stage then.
	 */
	public function test_far_north_dawn_and_dusk_meet_at_solar_midnight_or_noon( string $date, float $latitude, float $longitude, string $offset, string $time, string $stage ): void {
		$this->assertSame( $stage, Sun_Moon::sun_stage( $this->moment( $date, $time, $offset ), new Position( $latitude, $longitude ) ) );
	}

	/**
	 * The moon's quarters as the Naval Observatory times them, in UTC, across years.
	 *
	 * @return array<string, array{string, int}> When, and which quarter: 0 new moon, 1 first
	 *                                            quarter, 2 full moon, 3 last quarter.
	 */
	public static function quarters(): array {
		return array(
			'the last quarter of January 4, 2024'   => array( '2024-01-04 03:30', 3 ),
			'the new moon of January 11, 2024'      => array( '2024-01-11 11:57', 0 ),
			'the first quarter of January 18, 2024' => array( '2024-01-18 03:52', 1 ),
			'the full moon of January 25, 2024'     => array( '2024-01-25 17:54', 2 ),
			'the full moon of January 3, 2026'      => array( '2026-01-03 10:03', 2 ),
			'the last quarter of January 10, 2026'  => array( '2026-01-10 15:48', 3 ),
			'the new moon of January 18, 2026'      => array( '2026-01-18 19:52', 0 ),
			'the first quarter of January 26, 2026' => array( '2026-01-26 04:47', 1 ),
			'the first quarter of June 21, 2026'    => array( '2026-06-21 21:55', 1 ),
			'the full moon of December 24, 2026'    => array( '2026-12-24 01:28', 2 ),
			'the new moon of January 4, 2030'       => array( '2030-01-04 02:49', 0 ),
			'the first quarter of January 11, 2030' => array( '2030-01-11 14:06', 1 ),
			'the full moon of January 19, 2030'     => array( '2030-01-19 15:54', 2 ),
			'the last quarter of January 26, 2030'  => array( '2030-01-26 18:14', 3 ),
		);
	}

	/**
	 * Within two minutes of each time the Naval Observatory gives, which it rounds to the minute,
	 * the moon is at that quarter.
	 *
	 * @dataProvider quarters
	 *
	 * @param string $utc     When, in UTC.
	 * @param int    $quarter Which quarter.
	 */
	public function test_the_moon_reaches_each_quarter_when_the_naval_observatory_says( string $utc, int $quarter ): void {
		// By a clock behind UTC, which the moment is the same by.
		$cycle = Sun_Moon::moon_cycle( ( new DateTimeImmutable( $utc, new DateTimeZone( 'UTC' ) ) )->setTimezone( new DateTimeZone( '-07:00' ) ) );

		// The moon goes round in 29.53 days, so two minutes is 1/21262 of its cycle.
		$this->assertEqualsWithDelta( 0.0, self::from_the_quarter( $cycle, $quarter ), 1 / 21262 );
	}

	/**
	 * Each phase is the eighth of the moon's cycle centred on its moment, so a quarter's name holds
	 * until the moon is a sixteenth of its cycle from it, about 1.8 days either side, and the
	 * waxing and waning crescents and gibbous moons fill the eighths between. The edges are at
	 * 1/16, 3/16 … 15/16 of the cycle: within a minute inside one the moon has the quarter's name,
	 * and within a minute outside it the next phase's.
	 *
	 * @dataProvider quarters
	 *
	 * @param string $utc     When, in UTC.
	 * @param int    $quarter Which quarter.
	 */
	public function test_each_phase_is_the_eighth_of_the_cycle_centred_on_its_moment( string $utc, int $quarter ): void {
		$phases = array(
			array( 'waning-crescent', 'new-moon', 'waxing-crescent' ),
			array( 'waxing-crescent', 'first-quarter', 'waxing-gibbous' ),
			array( 'waxing-gibbous', 'full-moon', 'waning-gibbous' ),
			array( 'waning-gibbous', 'last-quarter', 'waning-crescent' ),
		)[ $quarter ];
		$at     = new DateTimeImmutable( $utc, new DateTimeZone( 'UTC' ) );
		$before = self::minutes_to_the_edge( $at, $quarter, -1 );
		$after  = self::minutes_to_the_edge( $at, $quarter, 1 );

		$this->assertSame(
			array(
				'just outside the edge before' => $phases[0],
				'just inside the edge before'  => $phases[1],
				'a day and a half before'      => $phases[1],
				'then'                         => $phases[1],
				'a day and a half after'       => $phases[1],
				'just inside the edge after'   => $phases[1],
				'just outside the edge after'  => $phases[2],
			),
			array(
				'just outside the edge before' => Sun_Moon::moon_phase( $at->modify( ( $before - 1 ) . ' minutes' ) ),
				'just inside the edge before'  => Sun_Moon::moon_phase( $at->modify( "{$before} minutes" ) ),
				'a day and a half before'      => Sun_Moon::moon_phase( $at->modify( '-36 hours' ) ),
				'then'                         => Sun_Moon::moon_phase( $at ),
				'a day and a half after'       => Sun_Moon::moon_phase( $at->modify( '+36 hours' ) ),
				'just inside the edge after'   => Sun_Moon::moon_phase( $at->modify( "{$after} minutes" ) ),
				'just outside the edge after'  => Sun_Moon::moon_phase( $at->modify( ( $after + 1 ) . ' minutes' ) ),
			)
		);

		// An eighth of the cycle is 3.7 days on average, but the moon's speed changes through its
		// orbit, so each edge is 1.5 to 2.1 days from the quarter.
		$this->assertEqualsWithDelta( 1.8, -$before / self::DAY, 0.3 );
		$this->assertEqualsWithDelta( 1.8, $after / self::DAY, 0.3 );
	}

	/**
	 * The eight phases, in the moon's order from new.
	 */
	public function test_the_eight_phases_go_round_from_the_new_moon(): void {
		$this->assertSame( array( 'new-moon', 'waxing-crescent', 'first-quarter', 'waxing-gibbous', 'full-moon', 'waning-gibbous', 'last-quarter', 'waning-crescent' ), Sun_Moon::MOON_PHASES );
		$this->assertSame( array( 'dawn', 'day', 'dusk', 'night' ), Sun_Moon::SUN_STAGES );
	}

	/**
	 * How far the moon is from a quarter, as a share of its cycle: less than nought before it.
	 *
	 * @param float $cycle   How far the moon is through its cycle, from moon_cycle().
	 * @param int   $quarter Which quarter.
	 * @return float From -0.5 up to 0.5.
	 */
	private static function from_the_quarter( float $cycle, int $quarter ): float {
		return fmod( $cycle - $quarter / 4 + 1.5, 1 ) - 0.5;
	}

	/**
	 * The edge of a quarter's phase before or after it, where the moon is a sixteenth of its cycle
	 * from the quarter, by moon_cycle(), which the Naval Observatory's quarters check: found by
	 * halving the three days that side, which hold the edge however fast the moon moves.
	 *
	 * @param DateTimeImmutable $at      The quarter's moment.
	 * @param int               $quarter Which quarter.
	 * @param int               $side    -1 for the edge before it, 1 for the edge after.
	 * @return int The minutes from the quarter's moment to the last whole minute inside the edge,
	 *             less than nought before it.
	 */
	private static function minutes_to_the_edge( DateTimeImmutable $at, int $quarter, int $side ): int {
		$inside  = 0;
		$outside = $side * 3 * self::DAY;

		while ( abs( $outside - $inside ) > 1 ) {
			$middle = intdiv( $inside + $outside, 2 );

			if ( abs( self::from_the_quarter( Sun_Moon::moon_cycle( $at->modify( "{$middle} minutes" ) ), $quarter ) ) < 1 / 16 ) {
				$inside = $middle;
			} else {
				$outside = $middle;
			}
		}

		return $inside;
	}

	/**
	 * A moment by a clock.
	 *
	 * @param string $date   The date, as YYYY-MM-DD.
	 * @param string $time   The time, as HH:MM.
	 * @param string $offset The clock's offset from UTC, such as -07:00.
	 */
	private function moment( string $date, string $time, string $offset ): DateTimeImmutable {
		return new DateTimeImmutable( "{$date} {$time}", new DateTimeZone( $offset ) );
	}

	/**
	 * A time some minutes after another, on a 24-hour clock.
	 *
	 * @param string $time    The time, as HH:MM.
	 * @param int    $minutes How many minutes after, or before if negative.
	 * @return string The time, as HH:MM.
	 */
	private static function minutes_after( string $time, int $minutes ): string {
		return ( new DateTimeImmutable( "2000-01-01 {$time}", new DateTimeZone( 'UTC' ) ) )->modify( "{$minutes} minutes" )->format( 'H:i' );
	}
}
