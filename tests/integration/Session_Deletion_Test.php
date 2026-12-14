<?php
/**
 * Tests for what deleting a fishing session, or merging its location, does to it and its catches.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Locations;
use Creel\Sessions;

/**
 * Deleting a session, to the Trash or for good, leaves its catches as stand-alone catches. Merging
 * a location moves its sessions too, and a location that only sessions use is still in use.
 */
final class Session_Deletion_Test extends Journal_Test_Case {

	public function set_up(): void {
		parent::set_up();
		$this->sign_in_as( 'administrator' );
	}

	public function test_trashing_a_session_leaves_its_catches_on_their_own(): void {
		$session_id = $this->publish_session( array( 'local_date' => '2026-12-11' ) );
		$catch_id   = $this->catch_in( $session_id );
		$other_id   = $this->catch_in( $this->publish_session( array( 'local_date' => '2026-12-12' ) ) );

		wp_trash_post( $session_id );

		$this->assertSame( 0, Catches::get( $catch_id )->session );
		$this->assertSame( 'publish', get_post_status( $catch_id ) );
		$this->assertNotSame( 0, Catches::get( $other_id )->session, 'Another session keeps its catches.' );

		wp_untrash_post( $session_id );

		$this->assertSame( 0, Catches::get( $catch_id )->session, 'A restored session starts with no catches.' );
		$this->assertSame( array(), Sessions::get( $session_id )->catches );
	}

	public function test_deleting_a_session_for_good_leaves_its_catches_on_their_own(): void {
		$session_id = $this->publish_session( array( 'local_date' => '2026-12-11' ) );
		$catch_id   = $this->catch_in( $session_id );
		$draft_id   = Catches::create(
			array(
				'species' => 'Walleye',
				'session' => $session_id,
			)
		);

		wp_delete_post( $session_id, true );

		$this->assertNull( get_post( $session_id ) );
		$this->assertSame( 0, Catches::get( $catch_id )->session );
		$this->assertSame( 0, Catches::get( $draft_id )->session );
		$this->assertSame( '', get_post_meta( $draft_id, '_creel_session', true ), 'No catch points at the deleted session.' );
	}

	public function test_merging_a_location_moves_its_sessions(): void {
		$creek      = Locations::create( 'Mill Creek' );
		$river      = Locations::create( 'Milwaukee River' );
		$session_id = $this->publish_session(
			array(
				'local_date' => '2026-12-11',
				'location'   => $creek,
			)
		);
		$trashed_id = $this->publish_session(
			array(
				'local_date' => '2026-12-12',
				'location'   => $creek,
			)
		);
		$catch_id   = $this->catch_in( $session_id, array( 'location' => $creek ) );
		wp_trash_post( $trashed_id );

		$this->assertTrue( Locations::merge( $creek, $river ) );

		$this->assertSame( $river, Sessions::get( $session_id )->location->term_id );
		$this->assertSame( 'Milwaukee River · 11 Dec 2026', get_the_title( $session_id ) );
		$this->assertSame( $river, Sessions::get( $trashed_id )->location->term_id, 'A trashed session moves too.' );
		$this->assertSame( $river, Catches::get( $catch_id )->location->term_id );
	}

	public function test_a_location_only_a_session_uses_is_in_use(): void {
		$creek = Locations::create( 'Mill Creek' );
		$this->publish_session(
			array(
				'local_date' => '2026-12-11',
				'location'   => $creek,
			)
		);

		$this->assertTrue( Locations::in_use( $creek ) );
		$this->assertFalse( current_user_can( 'delete_term', $creek ) );
	}

	/**
	 * Adds a published catch to a session.
	 *
	 * @param int                  $session_id The session's ID.
	 * @param array<string, mixed> $fields     The catch's other fields.
	 * @return int The catch's ID.
	 */
	private function catch_in( int $session_id, array $fields = array() ): int {
		return $this->publish_catch(
			$fields + array(
				'species' => 'Walleye',
				'session' => $session_id,
			)
		);
	}
}
