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
 * The session editor gives the location by its name, and reads what its fields show: whether the
 * title and offset were given, and the time zone an offset left empty comes from.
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

	public function test_the_location_is_given_by_its_name_found_or_added(): void {
		$this->sign_in_as( 'editor' );
		$river      = Locations::create( 'Milwaukee River' );
		$session_id = $this->publish_session( array( 'local_date' => '2026-12-11' ) );

		$saved = $this->save_session( $session_id, array( 'location_name' => 'Milwaukee River' ) );
		$this->assertSame( $river, Sessions::get( $session_id )->location->term_id, 'A location\'s name picks it.' );
		$this->assertSame( 'Milwaukee River', $saved['location_name'] );

		$this->save_session( $session_id, array( 'location_name' => 'Made-up Mill Pond' ) );
		$this->assertSame( 'Made-up Mill Pond', Sessions::get( $session_id )->location->name, 'A new name adds a location.' );
		$this->assertSame( 'Made-up Mill Pond · 11 Dec 2026', get_the_title( $session_id ) );

		$this->save_session( $session_id, array( 'location_name' => '' ) );
		$this->assertNull( Sessions::get( $session_id )->location );
	}

	public function test_a_title_typed_is_kept_and_an_emptied_one_is_made_again(): void {
		$this->sign_in_as( 'editor' );
		$session_id = $this->publish_session(
			array(
				'local_date' => '2026-12-11',
				'location'   => 'Milwaukee River',
			)
		);
		$this->assertFalse( $this->read_session( $session_id )['title_given'] );

		$saved = $this->save_session( $session_id, array( 'title' => 'Steelhead at the dam' ) );
		$this->assertSame( 'Steelhead at the dam', get_the_title( $session_id ) );
		$this->assertTrue( $saved['title_given'] );

		$this->save_session( $session_id, array( 'local_date' => '2026-12-12' ) );
		$this->assertSame( 'Steelhead at the dam', get_the_title( $session_id ), 'A typed title stays as the fields change.' );

		$saved = $this->save_session( $session_id, array( 'title' => '' ) );
		$this->assertSame( 'Milwaukee River · 12 Dec 2026', get_the_title( $session_id ) );
		$this->assertFalse( $saved['title_given'] );
	}

	public function test_the_editor_reads_whether_the_offset_was_given_and_the_time_zone_it_comes_from(): void {
		$this->sign_in_as( 'editor' );
		update_option( 'timezone_string', 'America/Chicago' );
		$session_id = $this->publish_session( array( 'local_date' => '2026-12-11' ) );

		$read = $this->read_session( $session_id );
		$this->assertSame( 'America/Chicago', $read['time_zone'] );
		$this->assertSame( '-06:00', $read['utc_offset'] );
		$this->assertFalse( $read['utc_offset_given'] );

		$saved = $this->save_session( $session_id, array( 'utc_offset' => '-05:00' ) );
		$this->assertSame( '-05:00', $saved['utc_offset'] );
		$this->assertTrue( $saved['utc_offset_given'] );

		$saved = $this->save_session( $session_id, array( 'utc_offset' => '' ) );
		$this->assertSame( '-06:00', $saved['utc_offset'], 'An offset left empty is the time zone\'s again.' );
		$this->assertFalse( $saved['utc_offset_given'] );
	}

	public function test_the_story_is_kept_as_the_classic_editor_writes_it(): void {
		$this->sign_in_as( 'editor' );
		$session_id = $this->publish_session( array( 'local_date' => '2026-12-11' ) );
		$story      = "Fog on the water until nine.\n\n[gallery ids=\"12,13\"]\n\nThen the bite came on.";

		$saved = $this->save_session( $session_id, array( 'content' => $story ) );

		$this->assertSame( $story, Sessions::get( $session_id )->story );
		$this->assertSame( $story, $saved['content']['raw'] );
	}

	public function test_only_creels_editors_read_sessions(): void {
		$session_id = $this->publish_session( array( 'local_date' => '2026-12-11' ) );

		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->rest( 'GET', "/wp/v2/sessions/{$session_id}" )->get_status() );

		$this->sign_in_as( 'author' );
		$this->assertSame( 403, $this->rest( 'GET', '/wp/v2/sessions' )->get_status() );
	}

	/**
	 * A session, as the session editor reads it through the route.
	 *
	 * @param int $session_id The session's ID.
	 * @return array<string, mixed> The route's answer, in the edit context.
	 */
	private function read_session( int $session_id ): array {
		$response = $this->rest( 'GET', "/wp/v2/sessions/{$session_id}", array( 'context' => 'edit' ) );
		$this->assertSame( 200, $response->get_status(), $this->refusal( $response ) );

		return $response->get_data();
	}

	/**
	 * Saves a session's changed fields through the route, as the session editor does.
	 *
	 * @param int                  $session_id The session's ID.
	 * @param array<string, mixed> $changes    The fields changed, as the route takes them.
	 * @return array<string, mixed> The route's answer, in the edit context.
	 */
	private function save_session( int $session_id, array $changes ): array {
		$response = $this->rest( 'POST', "/wp/v2/sessions/{$session_id}", $changes + array( 'context' => 'edit' ) );
		$this->assertSame( 200, $response->get_status(), $this->refusal( $response ) );

		return $response->get_data();
	}
}
