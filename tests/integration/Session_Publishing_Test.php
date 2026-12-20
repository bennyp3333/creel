<?php
/**
 * Tests for publishing fishing sessions, their addresses and their place in WordPress's dates.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Sessions;

/**
 * A session needs only a date to be published. It's at /sessions/<date>/, with -2 for a second
 * session that day, and WordPress's date is its start.
 */
final class Session_Publishing_Test extends Journal_Test_Case {

	public function test_a_session_needs_a_date_to_be_published(): void {
		$session_id = Sessions::create( array( 'location' => 'Milwaukee River' ) );

		$refused = Sessions::publish( $session_id );

		$this->assertWPError( $refused );
		$this->assertSame( array( 'local_date' ), $refused->get_error_data()['missing'] );
		$this->assertSame( 'draft', get_post_status( $session_id ) );

		$this->assertTrue( Sessions::update( $session_id, array( 'local_date' => '2026-12-11' ) ) );
		$this->assertTrue( Sessions::publish( $session_id ) );
		$this->assertSame( 'publish', get_post_status( $session_id ) );
	}

	public function test_a_published_session_keeps_its_date(): void {
		$session_id = $this->publish_session( array( 'local_date' => '2026-12-11' ) );

		$this->assertWPError( Sessions::update( $session_id, array( 'local_date' => '' ) ) );
		$this->assertSame( '2026-12-11', Sessions::get( $session_id )->local_date );
	}

	public function test_a_session_is_at_its_date_with_a_number_for_a_second_that_day(): void {
		$morning = $this->publish_session(
			array(
				'local_date' => '2026-12-11',
				'start_time' => '06:00',
			)
		);
		$evening = $this->publish_session(
			array(
				'local_date' => '2026-12-11',
				'start_time' => '17:30',
			)
		);

		$this->assertSame( home_url( '/sessions/2026-12-11/' ), get_permalink( $morning ) );
		$this->assertSame( home_url( '/sessions/2026-12-11-2/' ), get_permalink( $evening ) );

		$this->assertTrue( Sessions::update( $evening, array( 'end_time' => '20:00' ) ) );
		$this->assertSame( home_url( '/sessions/2026-12-11-2/' ), get_permalink( $evening ), 'A session keeps its number.' );

		$page = $this->request_page( home_url( '/sessions/2026-12-11-2/' ) );
		$this->assertSame( 200, $page['status'] );
		$this->assertSame( $evening, get_queried_object_id() );
	}

	public function test_a_draft_never_shares_a_published_sessions_address(): void {
		$published = $this->publish_session( array( 'local_date' => '2026-12-11' ) );
		$draft     = Sessions::create(
			array(
				'local_date' => '2026-12-11',
				'title'      => 'Unshared session',
			)
		);
		wp_set_current_user( 0 );

		$page = $this->request_page( home_url( '/sessions/2026-12-11/' ) );

		$this->assertSame( 200, $page['status'] );
		$this->assertSame( $published, get_queried_object_id() );
		$this->assertStringNotContainsString( 'Unshared session', $page['html'] );
		$this->assertStringNotContainsString( 'Unshared session', $this->request_page( get_post_embed_url( $published ) )['html'] );

		$this->sign_in_as( 'administrator' );
		$this->assertTrue( Sessions::publish( $draft ) );
		$this->assertSame( home_url( '/sessions/2026-12-11-2/' ), get_permalink( $draft ) );
		$this->assertSame( home_url( '/sessions/2026-12-11/' ), get_permalink( $published ) );
	}

	public function test_a_session_restored_from_the_trash_never_takes_the_address_another_session_took_meanwhile(): void {
		$restored = $this->publish_session(
			array(
				'local_date' => '2026-12-11',
				'start_time' => '17:00',
			)
		);
		wp_trash_post( $restored );
		$published = $this->publish_session(
			array(
				'local_date' => '2026-12-11',
				'start_time' => '06:00',
			)
		);

		wp_untrash_post( $restored );
		wp_set_current_user( 0 );

		$this->assertSame( 'draft', get_post_status( $restored ) );
		$this->assertSame( 200, $this->request_page( home_url( '/sessions/2026-12-11/' ) )['status'] );
		$this->assertSame( $published, get_queried_object_id() );

		$this->sign_in_as( 'administrator' );
		$this->assertTrue( Sessions::publish( $restored ) );
		$this->assertSame( home_url( '/sessions/2026-12-11-2/' ), get_permalink( $restored ) );
		$this->assertSame( home_url( '/sessions/2026-12-11/' ), get_permalink( $published ) );
	}

	public function test_wordpress_date_is_the_sessions_start_where_it_was_fished(): void {
		update_option( 'timezone_string', 'Europe/Berlin' );

		$session_id = $this->publish_session(
			array(
				'local_date' => '2026-06-14',
				'start_time' => '05:45',
				'end_time'   => '09:30',
				'utc_offset' => '-05:00',
			)
		);

		$this->assertSame( '2026-06-14 10:45:00', get_post_field( 'post_date_gmt', $session_id ) );
		$this->assertSame( '2026-06-14 12:45:00', get_post_field( 'post_date', $session_id ) );
	}

	public function test_a_session_with_no_offset_takes_the_sites_time_zone_on_its_date(): void {
		update_option( 'timezone_string', 'America/Chicago' );

		$session_id = $this->publish_session(
			array(
				'local_date' => '2026-01-10',
				'start_time' => '07:00',
			)
		);
		update_option( 'timezone_string', 'Europe/Berlin' );

		$fields = Sessions::get( $session_id );
		$this->assertSame( '-06:00', $fields->utc_offset );
		$this->assertFalse( $fields->utc_offset_given );
		$this->assertSame( '2026-01-10 13:00:00', get_post_field( 'post_date_gmt', $session_id ) );
	}

	public function test_times_and_offsets_must_be_well_formed(): void {
		foreach ( array(
			'local_date' => '2026-02-30',
			'start_time' => '25:00',
			'end_time'   => '7pm',
			'utc_offset' => '+15:00',
			'location'   => 999999,
			'weather'    => 'Sunny',
		) as $field => $value ) {
			$refused = Sessions::create( array( $field => $value ) );
			$this->assertWPError( $refused, "{$field} {$value} should be refused." );
			$this->assertSame( $field, $refused->get_error_data()['field'] );
		}
	}

	public function test_the_story_and_private_note_are_kept(): void {
		$session_id = $this->publish_session(
			array(
				'local_date'   => '2026-12-11',
				'story'        => '<p>Fog on the water until nine.</p>',
				'private_note' => "Parked by the gate.\r\nCode 1234.",
			)
		);

		$this->assertSame( '<p>Fog on the water until nine.</p>', Sessions::get( $session_id )->story );
		$this->assertSame( "Parked by the gate.\nCode 1234.", Sessions::private_note( $session_id ) );
	}
}
