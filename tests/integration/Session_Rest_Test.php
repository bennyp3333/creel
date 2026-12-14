<?php
/**
 * Tests for fishing sessions through WordPress's REST route.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Locations;
use Creel\Sessions;

/**
 * creel's editors read and write sessions through /wp/v2/sessions, with creel's fields added. The
 * private note is there only in the edit context, and a session without a date isn't published.
 */
final class Session_Rest_Test extends Journal_Test_Case {

	public function test_editors_add_a_session_with_creels_fields(): void {
		$this->sign_in_as( 'editor' );
		$river = Locations::create( 'Milwaukee River' );

		$response = $this->rest(
			'POST',
			'/wp/v2/sessions',
			array(
				'status'       => 'publish',
				'local_date'   => '2026-12-11',
				'start_time'   => '22:30',
				'end_time'     => '02:15',
				'utc_offset'   => '-06:00',
				'locations'    => array( $river ),
				'content'      => '<p>Fog on the water until nine.</p>',
				'private_note' => 'Parked by the gate.',
			)
		);

		$this->assertSame( 201, $response->get_status() );
		$session_id = $response->get_data()['id'];
		$fields     = Sessions::get( $session_id );
		$this->assertSame( 'publish', get_post_status( $session_id ) );
		$this->assertSame( '22:30', $fields->start_time );
		$this->assertSame( '02:15', $fields->end_time );
		$this->assertSame( '-06:00', $fields->utc_offset );
		$this->assertSame( $river, $fields->location->term_id );
		$this->assertSame( 'Parked by the gate.', Sessions::private_note( $session_id ) );
		$this->assertSame( 'Milwaukee River · 11 Dec 2026', get_the_title( $session_id ) );
	}

	public function test_the_private_note_is_there_only_in_the_edit_context(): void {
		$this->sign_in_as( 'editor' );
		$session_id = $this->publish_session(
			array(
				'local_date'   => '2026-12-11',
				'start_time'   => '06:00',
				'private_note' => 'Parked by the gate.',
			)
		);

		$viewed = $this->rest( 'GET', "/wp/v2/sessions/{$session_id}" )->get_data();
		$edited = $this->rest( 'GET', "/wp/v2/sessions/{$session_id}", array( 'context' => 'edit' ) )->get_data();

		$this->assertArrayNotHasKey( 'private_note', $viewed );
		$this->assertSame( '06:00', $viewed['start_time'] );
		$this->assertSame( 'Parked by the gate.', $edited['private_note'] );
	}

	public function test_a_session_without_a_date_is_not_published(): void {
		$this->sign_in_as( 'editor' );

		$response = $this->rest( 'POST', '/wp/v2/sessions', array( 'status' => 'publish' ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'creel_cannot_publish', $response->get_data()['code'] );
	}

	public function test_a_malformed_field_is_refused(): void {
		$this->sign_in_as( 'editor' );

		$response = $this->rest( 'POST', '/wp/v2/sessions', array( 'end_time' => '7pm' ) );

		$this->assertSame( 400, $response->get_status() );
	}

	public function test_only_creels_editors_read_sessions(): void {
		$session_id = $this->publish_session( array( 'local_date' => '2026-12-11' ) );

		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->rest( 'GET', "/wp/v2/sessions/{$session_id}" )->get_status() );

		$this->sign_in_as( 'author' );
		$this->assertSame( 403, $this->rest( 'GET', '/wp/v2/sessions' )->get_status() );
	}
}
