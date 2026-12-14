<?php
/**
 * Tests for a catch's fishing session.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Sessions;

/**
 * A catch belongs to one fishing session or none. A catch made outside its session's times gets a
 * warning, never a block, and a new catch made from a session starts on the session's date.
 */
final class Catch_Session_Test extends Journal_Test_Case {

	public function test_a_catch_belongs_to_one_session_or_none(): void {
		$session_id = $this->publish_session( array( 'local_date' => '2026-12-11' ) );
		$catch_id   = Catches::create(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-12-11',
				'session'    => $session_id,
			)
		);

		$this->assertSame( $session_id, Catches::get( $catch_id )->session );
		$this->assertSame( array( $catch_id ), Sessions::get( $session_id )->catches );

		$this->assertTrue( Catches::update( $catch_id, array( 'session' => 0 ) ) );

		$this->assertSame( 0, Catches::get( $catch_id )->session );
		$this->assertSame( array(), Sessions::get( $session_id )->catches );
	}

	public function test_a_sessions_catches_are_in_the_order_they_were_caught(): void {
		$session_id = $this->publish_session( array( 'local_date' => '2026-12-11' ) );
		$later      = Catches::create(
			array(
				'local_date' => '2026-12-11',
				'local_time' => '09:15',
				'session'    => $session_id,
			)
		);
		$earlier    = Catches::create(
			array(
				'local_date' => '2026-12-11',
				'local_time' => '06:40',
				'session'    => $session_id,
			)
		);

		$this->assertSame( array( $earlier, $later ), Sessions::get( $session_id )->catches );
	}

	public function test_a_catch_can_only_join_a_session(): void {
		$post_id = self::factory()->post->create();

		$refused = Catches::create( array( 'session' => $post_id ) );

		$this->assertWPError( $refused );
		$this->assertSame( 'session', $refused->get_error_data()['field'] );
	}

	public function test_a_new_catch_made_in_a_session_starts_on_its_date(): void {
		$session_id = $this->publish_session( array( 'local_date' => '2026-12-11' ) );

		$catch_id = Catches::create( array( 'session' => $session_id ) );

		$this->assertSame( '2026-12-11', Catches::get( $catch_id )->local_date );
	}

	public function test_the_edit_screen_picks_the_catchs_session(): void {
		$this->sign_in_as( 'editor' );
		$session_id = $this->publish_session(
			array(
				'local_date' => '2026-12-11',
				'location'   => 'Milwaukee River',
			)
		);
		$catch_id   = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-12-11',
			)
		);

		$this->assertStringContainsString( 'Milwaukee River · 11 Dec 2026', $this->catch_edit_screen_boxes( $catch_id ) );

		$this->submit_catch_form( $catch_id, array( 'creel_session' => (string) $session_id ), 'save' );
		$this->assertSame( $session_id, Catches::get( $catch_id )->session );

		$this->submit_catch_form( $catch_id, array( 'creel_session' => '' ), 'save' );
		$this->assertSame( 0, Catches::get( $catch_id )->session );
	}

	public function test_a_catch_added_from_its_session_starts_in_it_on_its_date(): void {
		$this->sign_in_as( 'editor' );
		$session_id = $this->publish_session( array( 'local_date' => '2026-12-11' ) );

		// As the session's Add a catch link opens post-new.php.
		$_GET['creel_session'] = (string) $session_id;
		$catch_id              = get_default_post_to_edit( Catches::POST_TYPE, true )->ID;
		$form                  = $this->form_fields( $this->catch_edit_screen_boxes( $catch_id ) );
		unset( $_GET['creel_session'] );

		$this->assertSame( (string) $session_id, $form['creel_session'] );
		$this->assertSame( '2026-12-11', $form['creel_local_date'] );

		// The browser sends the form as it was drawn, with the species typed in.
		$this->submit_catch_form( $catch_id, array( 'creel_species' => 'Walleye' ) + $form );

		$this->assertSame( $session_id, Catches::get( $catch_id )->session );
		$this->assertSame( '2026-12-11', Catches::get( $catch_id )->local_date );
	}

	public function test_a_catch_outside_its_sessions_times_gets_a_warning_and_is_saved_anyway(): void {
		$this->sign_in_as( 'editor' );
		$session_id = $this->publish_session(
			array(
				'local_date' => '2026-12-11',
				'start_time' => '06:00',
				'end_time'   => '11:30',
			)
		);
		$catch_id   = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-12-11',
				'local_time' => '09:00',
				'session'    => $session_id,
			)
		);

		$this->assertStringNotContainsString( 'outside', $this->submit_catch_form( $catch_id, array(), 'save' ) );

		$notices = $this->submit_catch_form( $catch_id, array( 'creel_local_time' => '12:15' ) );

		$this->assertStringContainsString( 'time is outside its fishing session', $notices );
		$this->assertSame( '12:15', Catches::get( $catch_id )->local_time );
		$this->assertSame( 'publish', get_post_status( $catch_id ) );
	}

	public function test_a_sessions_end_before_its_start_is_on_the_next_day(): void {
		$session_id = $this->publish_session(
			array(
				'local_date' => '2026-12-11',
				'start_time' => '22:00',
				'end_time'   => '02:30',
			)
		);

		$this->assertFalse( Sessions::is_outside_times( $this->catch_in( $session_id, '2026-12-11', '23:10' ) ) );
		$this->assertFalse( Sessions::is_outside_times( $this->catch_in( $session_id, '2026-12-12', '01:45' ) ) );
		$this->assertTrue( Sessions::is_outside_times( $this->catch_in( $session_id, '2026-12-11', '21:30' ) ) );
		$this->assertTrue( Sessions::is_outside_times( $this->catch_in( $session_id, '2026-12-12', '03:00' ) ) );
	}

	public function test_a_session_with_no_times_covers_its_date(): void {
		$session_id = $this->publish_session( array( 'local_date' => '2026-12-11' ) );

		$this->assertFalse( Sessions::is_outside_times( $this->catch_in( $session_id, '2026-12-11', '23:59' ) ) );
		$this->assertFalse( Sessions::is_outside_times( $this->catch_in( $session_id, '2026-12-11', '' ) ) );
		$this->assertTrue( Sessions::is_outside_times( $this->catch_in( $session_id, '2026-12-12', '' ) ) );
		$this->assertTrue( Sessions::is_outside_times( $this->catch_in( $session_id, '2026-12-10', '18:00' ) ) );
	}

	public function test_a_catch_with_no_time_is_outside_only_on_another_day(): void {
		$session_id = $this->publish_session(
			array(
				'local_date' => '2026-12-11',
				'start_time' => '06:00',
				'end_time'   => '08:00',
			)
		);

		$this->assertFalse( Sessions::is_outside_times( $this->catch_in( $session_id, '2026-12-11', '' ) ) );
		$this->assertTrue( Sessions::is_outside_times( $this->catch_in( $session_id, '2026-12-13', '' ) ) );
	}

	public function test_editors_set_a_catchs_session_through_rest(): void {
		$this->sign_in_as( 'editor' );
		$session_id = $this->publish_session( array( 'local_date' => '2026-12-11' ) );
		$catch_id   = Catches::create( array() );

		$response = $this->rest( 'POST', "/wp/v2/catches/{$catch_id}", array( 'session' => $session_id ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $session_id, $response->get_data()['session'] );
		$this->assertSame( $session_id, Catches::get( $catch_id )->session );
	}

	public function test_a_catch_made_through_rest_in_a_session_starts_on_its_date(): void {
		$this->sign_in_as( 'editor' );
		$session_id = $this->publish_session( array( 'local_date' => '2026-12-11' ) );

		$response = $this->rest(
			'POST',
			'/wp/v2/catches',
			array(
				'session' => $session_id,
				'species' => array( Creel\Species::create( array( 'name' => 'Walleye' ) ) ),
				'status'  => 'publish',
			)
		);

		$this->assertSame( 201, $response->get_status() );
		$this->assertSame( '2026-12-11', Catches::get( $response->get_data()['id'] )->local_date );
		$this->assertSame( 'publish', get_post_status( $response->get_data()['id'] ), 'Its date from the session lets it publish.' );
	}

	/**
	 * Adds a catch to a session, caught at a date and time.
	 *
	 * @param int    $session_id The session's ID.
	 * @param string $local_date The catch's date.
	 * @param string $local_time Its time of day, or '' if it isn't known.
	 * @return int The catch's ID.
	 */
	private function catch_in( int $session_id, string $local_date, string $local_time ): int {
		return Catches::create(
			array(
				'species'    => 'Walleye',
				'local_date' => $local_date,
				'local_time' => $local_time,
				'session'    => $session_id,
			)
		);
	}
}
