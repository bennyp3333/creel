<?php
/**
 * Tests for a catch's sun stage and moon phase, worked out when it's saved.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Conditions;
use Creel\Position;

/**
 * Every catch with a date stores its moon phase, and one with a time and position its sun stage
 * too, worked out on the server when it's saved, and again whenever its date, time, offset or
 * position changes. A condition creel can't find is never stored.
 *
 * The positions are made up, out at sea: the Pacific off Oregon, where on June 21, 2026 first
 * light is at 04:56 by its summer clock (UTC-7), sunrise at 05:33 and sunset at 21:10. The moon's
 * first quarter is at 21:55 UTC that day, and its full moon on January 3, 2026 at 10:03 UTC.
 */
final class Catch_Conditions_Test extends Journal_Test_Case {

	/**
	 * Off Oregon.
	 */
	private const AT_SEA = array( 45.0012345, -125.0012345 );

	public function test_a_catch_saved_with_its_date_time_offset_and_position_keeps_its_sun_stage_and_moon_phase(): void {
		$catch_id = Catches::create(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-21',
				'local_time' => '05:10',
				'utc_offset' => '-07:00',
				'position'   => new Position( ...self::AT_SEA ),
			)
		);

		$this->assertSame(
			array(
				'sun_stage'  => 'dawn',
				'moon_phase' => 'first-quarter',
			),
			Conditions::found( $catch_id )
		);
	}

	public function test_a_catch_with_no_time_or_no_position_has_only_its_moon_phase_and_one_with_no_date_neither(): void {
		$no_time     = Catches::create(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-01-03',
				'utc_offset' => '-07:00',
				'position'   => new Position( ...self::AT_SEA ),
			)
		);
		$no_position = Catches::create(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-01-03',
				'local_time' => '05:10',
				'utc_offset' => '-07:00',
			)
		);
		$no_date     = Catches::create(
			array(
				'species'  => 'Walleye',
				'position' => new Position( ...self::AT_SEA ),
			)
		);

		$this->assertSame( array( 'moon_phase' => 'full-moon' ), Conditions::found( $no_time ), 'With no time, the moon is taken at noon.' );
		$this->assertSame( array( 'moon_phase' => 'full-moon' ), Conditions::found( $no_position ) );
		$this->assertSame( array(), Conditions::found( $no_date ) );
	}

	public function test_a_catch_with_no_offset_of_its_own_takes_its_time_zones(): void {
		update_option( 'timezone_string', 'America/Los_Angeles' );

		$catch_id = Catches::create(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-21',
				'local_time' => '05:10',
				'position'   => new Position( ...self::AT_SEA ),
			)
		);

		$this->assertSame( 'dawn', Conditions::found( $catch_id )['sun_stage'] ?? null, 'At 05:10 by the summer clock, UTC-7, it was dawn: at 05:10 UTC it was night.' );
	}

	public function test_the_sun_and_moon_are_worked_out_again_whenever_the_date_time_offset_or_position_changes_in_the_editor(): void {
		$this->sign_in_as( 'administrator' );
		$catch_id = Catches::create(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-21',
				'local_time' => '05:10',
				'utc_offset' => '-07:00',
				'position'   => new Position( ...self::AT_SEA ),
			)
		);

		$found = array();
		foreach ( array(
			'before first light'                      => array( 'local_time' => '04:30' ),
			// 04:30 at UTC-8 is 05:30 at UTC-7.
			'by a clock an hour behind'               => array( 'utc_offset' => '-08:00' ),
			// 15° west, where the sun rises an hour later.
			'moved west'                              => array(
				'latitude'  => 45.0012345,
				'longitude' => -140.0012345,
			),
			'on the day of a full moon'               => array( 'local_date' => '2026-01-03' ),
			'with no time'                            => array( 'local_time' => '' ),
			'with a time again, but with no position' => array(
				'local_time' => '05:10',
				'latitude'   => null,
				'longitude'  => null,
			),
		) as $change => $fields ) {
			$this->save_catch( $catch_id, $fields );
			$found[ $change ] = Conditions::found( $catch_id );
		}

		$this->assertSame(
			array(
				'before first light'                      => array(
					'sun_stage'  => 'night',
					'moon_phase' => 'first-quarter',
				),
				'by a clock an hour behind'               => array(
					'sun_stage'  => 'dawn',
					'moon_phase' => 'first-quarter',
				),
				'moved west'                              => array(
					'sun_stage'  => 'night',
					'moon_phase' => 'first-quarter',
				),
				'on the day of a full moon'               => array(
					'sun_stage'  => 'night',
					'moon_phase' => 'full-moon',
				),
				'with no time'                            => array( 'moon_phase' => 'full-moon' ),
				'with a time again, but with no position' => array( 'moon_phase' => 'full-moon' ),
			),
			$found
		);
	}
}
