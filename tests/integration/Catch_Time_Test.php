<?php
/**
 * Tests for when a catch was made.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;

/**
 * A catch keeps the date and time by the clock where the fish was caught, plus that clock's offset from UTC.
 * WordPress's own date for the catch is that moment in the site's time zone, so catches sort by
 * when the fish was caught, not by when they were published.
 */
final class Catch_Time_Test extends Journal_Test_Case {

	public function test_the_wordpress_date_is_the_catch_moment_in_the_sites_time_zone(): void {
		update_option( 'timezone_string', 'America/Chicago' );

		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Northern Pike',
				'local_date' => '2025-06-14',
				'local_time' => '07:10',
				'utc_offset' => '+02:00',
			)
		);

		$this->assertSame( '2025-06-14 05:10:00', get_post( $catch_id )->post_date_gmt );
		$this->assertSame( '2025-06-14 00:10:00', get_post( $catch_id )->post_date );
	}

	public function test_a_catch_given_no_utc_offset_gets_the_site_time_zones_offset_on_its_own_date(): void {
		update_option( 'timezone_string', 'America/Chicago' );

		$in_winter = Catches::create(
			array(
				'species'    => 'Yellow Perch',
				'local_date' => '2026-01-10',
				'local_time' => '09:00',
			)
		);
		$in_summer = Catches::create(
			array(
				'species'    => 'Yellow Perch',
				'local_date' => '2026-07-10',
				'local_time' => '09:00',
			)
		);

		$this->assertSame( '-06:00', Catches::get( $in_winter )->utc_offset );
		$this->assertSame( '-05:00', Catches::get( $in_summer )->utc_offset );
	}

	public function test_on_the_edit_screen_correcting_the_date_across_a_clock_change_follows_the_sites_time_zone(): void {
		update_option( 'timezone_string', 'America/Chicago' );
		$this->sign_in_as( 'editor' );
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Yellow Perch',
				'local_date' => '2026-07-04',
				'local_time' => '09:00',
			)
		);

		$this->submit_catch_form( $catch_id, array( 'creel_local_date' => '2026-01-10' ), 'save' );

		$this->assertSame( '-06:00', Catches::get( $catch_id )->utc_offset );
		$this->assertSame( '2026-01-10 15:00:00', get_post( $catch_id )->post_date_gmt );
	}

	public function test_a_utc_offset_given_for_a_catch_stays_when_its_date_is_corrected(): void {
		update_option( 'timezone_string', 'America/Chicago' );
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Peacock Bass',
				'local_date' => '2026-07-04',
				'local_time' => '09:00',
				'utc_offset' => '-05:00',
			)
		);

		$this->assertTrue( Catches::update( $catch_id, array( 'local_date' => '2026-01-10' ) ) );

		$this->assertSame( '-05:00', Catches::get( $catch_id )->utc_offset );
		$this->assertSame( '2026-01-10 14:00:00', get_post( $catch_id )->post_date_gmt );
	}

	public function test_changing_the_sites_time_zone_later_doesnt_move_a_catch(): void {
		update_option( 'timezone_string', 'America/Chicago' );
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Yellow Perch',
				'local_date' => '2026-07-04',
				'local_time' => '09:00',
			)
		);

		update_option( 'timezone_string', 'America/Denver' );
		$this->assertTrue( Catches::update( $catch_id, array( 'local_time' => '09:30' ) ) );

		$this->assertSame( '-05:00', Catches::get( $catch_id )->utc_offset );
		$this->assertSame( '2026-07-04 14:30:00', get_post( $catch_id )->post_date_gmt );
	}

	public function test_correcting_the_utc_offset_moves_the_catch_moment(): void {
		update_option( 'timezone_string', 'UTC' );
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Brown Trout',
				'local_date' => '2026-06-14',
				'local_time' => '07:10',
			)
		);

		$this->assertTrue( Catches::update( $catch_id, array( 'utc_offset' => '-05:00' ) ) );

		$this->assertSame( '-05:00', Catches::get( $catch_id )->utc_offset );
		$this->assertSame( '07:10', Catches::get( $catch_id )->local_time );
		$this->assertSame( '2026-06-14 12:10:00', get_post( $catch_id )->post_date_gmt );
	}

	public function test_a_catch_with_no_time_of_day_counts_as_caught_at_local_noon(): void {
		update_option( 'timezone_string', 'UTC' );

		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Bluegill',
				'local_date' => '2026-06-14',
				'utc_offset' => '-05:00',
			)
		);

		$this->assertSame( '', Catches::get( $catch_id )->local_time );
		$this->assertSame( '2026-06-14 17:00:00', get_post( $catch_id )->post_date_gmt );
	}

	public function test_a_back_dated_catch_sorts_into_the_past(): void {
		$recent    = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
				'local_time' => '07:10',
			)
		);
		$from_2024 = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2024-05-01',
				'local_time' => '18:30',
			)
		);

		$newest_first = get_posts(
			array(
				'post_type' => Catches::POST_TYPE,
				'fields'    => 'ids',
			)
		);

		$this->assertSame( array( $recent, $from_2024 ), $newest_first );
	}
}
