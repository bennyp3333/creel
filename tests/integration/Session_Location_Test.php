<?php
/**
 * Tests for a fishing session's location and the location suggested for its catches.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Locations;
use Creel\Position;
use Creel\Privacy_Rules;
use Creel\Sessions;

/**
 * A session with no location is pre-filled from its first catch. A catch's suggested location
 * falls back to its session's when no catch is close enough or the catch has no position.
 *
 * The positions here are made up, out at sea.
 */
final class Session_Location_Test extends Journal_Test_Case {

	public function set_up(): void {
		parent::set_up();
		$this->sign_in_as( 'editor' );
	}

	public function test_a_session_with_no_location_is_pre_filled_from_its_first_catch(): void {
		$marina     = Locations::create( 'McKinley Marina' );
		$session_id = $this->publish_session( array( 'local_date' => '2026-12-11' ) );
		$this->catch_in( $session_id, '06:40', array() );
		$this->catch_in( $session_id, '07:10', array( 'location' => $marina ) );
		$this->catch_in( $session_id, '09:00', array( 'location' => 'Breakwater' ) );

		$this->assertSame( $marina, Sessions::get( $session_id )->location->term_id );
		$this->assertSame( 'McKinley Marina', $this->location_shown( $session_id ), 'The session editor\'s Where box shows it.' );
	}

	public function test_a_catch_hidden_by_its_own_level_doesnt_fill_in_its_sessions_location(): void {
		$session_id = $this->publish_session( array( 'local_date' => '2026-12-11' ) );
		$this->catch_in(
			$session_id,
			'06:40',
			array(
				'location'      => 'Hushwater Pond',
				'privacy_level' => Privacy_Rules::HIDDEN,
			)
		);
		$this->catch_in( $session_id, '07:10', array( 'location' => 'McKinley Marina' ) );

		$this->assertSame( 'McKinley Marina', $this->location_shown( $session_id ) );
	}

	public function test_a_catch_joining_a_session_fills_in_its_empty_location(): void {
		$session_id = $this->publish_session( array( 'local_date' => '2026-12-11' ) );
		$on_screen  = Catches::create(
			array(
				'species'  => 'Walleye',
				'location' => 'McKinley Marina',
			)
		);

		$this->sign_in_as( 'editor' );
		$this->save_catch( $on_screen, array( 'session' => $session_id ) );

		$this->assertSame( 'McKinley Marina', Sessions::get( $session_id )->location?->name );

		$by_rest    = $this->publish_session( array( 'local_date' => '2026-12-12' ) );
		$located_id = Catches::create( array( 'species' => 'Walleye' ) );
		$this->assertTrue( Catches::update( $located_id, array( 'session' => $by_rest ) ) );
		$this->assertNull( Sessions::get( $by_rest )->location, 'A catch with no location fills in nothing.' );

		$this->assertSame( 200, $this->rest( 'POST', "/wp/v2/catches/{$located_id}", array( 'locations' => array( Locations::create( 'Breakwater' ) ) ) )->get_status() );
		$this->assertSame( 'Breakwater', Sessions::get( $by_rest )->location?->name, 'Its location, given later, does.' );
	}

	public function test_a_catch_joining_a_session_leaves_its_own_location(): void {
		$session_id = $this->publish_session(
			array(
				'local_date' => '2026-12-11',
				'location'   => 'Milwaukee River',
			)
		);

		$this->catch_in( $session_id, '07:10', array( 'location' => 'McKinley Marina' ) );
		$this->catch_in(
			$session_id,
			'06:40',
			array(
				'location'      => 'Hushwater Pond',
				'privacy_level' => Privacy_Rules::HIDDEN,
			)
		);

		$this->assertSame( 'Milwaukee River', Sessions::get( $session_id )->location?->name );
		$hidden_only = $this->publish_session( array( 'local_date' => '2026-12-12' ) );
		$this->catch_in(
			$hidden_only,
			'06:40',
			array(
				'location'      => 'Hushwater Pond',
				'privacy_level' => Privacy_Rules::HIDDEN,
			)
		);
		$this->assertNull( Sessions::get( $hidden_only )->location, 'A catch Hidden by its own level fills in nothing.' );
	}

	public function test_a_sessions_own_location_is_left_as_it_is(): void {
		$session_id = $this->publish_session(
			array(
				'local_date' => '2026-12-11',
				'location'   => 'Milwaukee River',
			)
		);
		$this->catch_in( $session_id, '07:10', array( 'location' => 'McKinley Marina' ) );

		$this->assertSame( 'Milwaukee River', $this->location_shown( $session_id ) );
	}

	public function test_the_suggestion_falls_back_to_the_sessions_location_when_no_catch_is_close(): void {
		$river      = Locations::create( 'Milwaukee River' );
		$session_id = $this->publish_session(
			array(
				'local_date' => '2026-12-11',
				'location'   => $river,
			)
		);
		$this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-12-01',
				'position'   => new Position( 12.5456, -45.6789 ),
				'location'   => 'Far Shoal',
			)
		);

		$suggestion = Locations::suggestion( new Position( 12.3456, -45.6789 ), $session_id );

		$this->assertSame( $river, $suggestion['location']->term_id );
		$this->assertNull( $suggestion['distance'] );
	}

	public function test_a_close_catch_wins_over_the_sessions_location(): void {
		$session_id = $this->publish_session(
			array(
				'local_date' => '2026-12-11',
				'location'   => 'Milwaukee River',
			)
		);
		$this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-12-01',
				'position'   => new Position( 12.3501, -45.6789 ),
				'location'   => 'The Reef',
			)
		);

		$this->assertSame( 'The Reef', Locations::suggestion( new Position( 12.3456, -45.6789 ), $session_id )['location']->name );
	}

	public function test_a_catch_with_no_position_is_suggested_its_sessions_location(): void {
		$river      = Locations::create( 'Milwaukee River' );
		$session_id = $this->publish_session(
			array(
				'local_date' => '2026-12-11',
				'location'   => $river,
			)
		);
		$catch_id   = $this->catch_in( $session_id, '07:10', array() );

		$this->assertSame( $river, Locations::suggestion( null, $session_id )['location']->term_id );
		$this->assertNull( Locations::suggestion( null, 0 ) );

		$this->sign_in_as( 'editor' );
		$suggested = $this->rest( 'GET', '/creel/v1/import/prefill', array( 'catch' => $catch_id ) )->get_data()['location'];
		$this->assertSame( $river, $suggested['id'] ?? null, 'The editor fills it in.' );
		$this->assertNull( $suggested['distance'], 'Its note says it\'s the session\'s location.' );
	}

	public function test_the_route_suggests_the_sessions_location(): void {
		$river      = Locations::create( 'Milwaukee River' );
		$session_id = $this->publish_session(
			array(
				'local_date' => '2026-12-11',
				'location'   => $river,
			)
		);

		$without_position = $this->rest( 'GET', '/creel/v1/locations/suggest', array( 'session' => $session_id ) );
		$far_away         = $this->rest(
			'GET',
			'/creel/v1/locations/suggest',
			array(
				'latitude'  => 12.3456,
				'longitude' => -45.6789,
				'session'   => $session_id,
			)
		);

		$this->assertSame( 200, $without_position->get_status() );
		$this->assertSame( $river, $without_position->get_data()['suggestion']['id'] );
		$this->assertNull( $without_position->get_data()['suggestion']['distance'] );
		$this->assertSame( $river, $far_away->get_data()['suggestion']['id'] );
	}

	public function test_the_route_refuses_a_session_the_user_cant_edit(): void {
		$session_id = $this->publish_session(
			array(
				'local_date' => '2026-12-11',
				'location'   => 'Milwaukee River',
			)
		);
		wp_get_current_user()->add_cap( 'creel_edit_sessions', false );

		$this->assertSame( 403, $this->rest( 'GET', '/creel/v1/locations/suggest', array( 'session' => $session_id ) )->get_status() );
		$this->assertSame( 400, $this->rest( 'GET', '/creel/v1/locations/suggest', array( 'latitude' => 12.3456 ) )->get_status(), 'A position needs both halves.' );
	}

	/**
	 * Adds a draft catch to a session.
	 *
	 * @param int                  $session_id The session's ID.
	 * @param string               $local_time When it was caught on the session's date.
	 * @param array<string, mixed> $fields     More of its fields.
	 * @return int The catch's ID.
	 */
	private function catch_in( int $session_id, string $local_time, array $fields ): int {
		$catch_id = Catches::create(
			$fields + array(
				'species'    => 'Walleye',
				'local_time' => $local_time,
				'session'    => $session_id,
			)
		);
		$this->assertIsInt( $catch_id );

		return $catch_id;
	}

	/**
	 * The location the session editor's Where box shows, as it reads it through the sessions route.
	 *
	 * @param int $session_id The session's ID.
	 * @return string The location's name, or '' for none.
	 */
	private function location_shown( int $session_id ): string {
		return $this->rest( 'GET', "/wp/v2/sessions/{$session_id}", array( 'context' => 'edit' ) )->get_data()['location_name'];
	}
}
