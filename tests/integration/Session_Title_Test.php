<?php
/**
 * Tests for fishing sessions' titles.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Locations;
use Creel\Sessions;

/**
 * A session's title is made from its location and date ("Milwaukee River · 11 Dec 2026") and
 * never names a Hidden location. The angler can give it a title of their own instead.
 */
final class Session_Title_Test extends Journal_Test_Case {

	public function test_a_sessions_title_is_made_from_its_location_and_date(): void {
		$session_id = $this->publish_session(
			array(
				'local_date' => '2026-12-11',
				'location'   => 'Milwaukee River',
			)
		);

		$this->assertSame( 'Milwaukee River · 11 Dec 2026', get_the_title( $session_id ) );
	}

	public function test_a_session_with_no_location_is_titled_by_its_date(): void {
		$session_id = $this->publish_session( array( 'local_date' => '2026-07-04' ) );

		$this->assertSame( '4 Jul 2026', get_the_title( $session_id ) );
	}

	public function test_a_given_title_stays_until_it_is_emptied(): void {
		$session_id = $this->publish_session(
			array(
				'local_date' => '2026-12-11',
				'location'   => 'Milwaukee River',
				'title'      => 'Steelhead at the dam',
			)
		);
		$this->assertTrue( Sessions::update( $session_id, array( 'local_date' => '2026-12-12' ) ) );

		$this->assertSame( 'Steelhead at the dam', get_the_title( $session_id ) );

		$this->assertTrue( Sessions::update( $session_id, array( 'title' => '' ) ) );

		$this->assertSame( 'Milwaukee River · 12 Dec 2026', get_the_title( $session_id ) );
	}

	public function test_the_made_title_follows_a_changed_location_or_date(): void {
		$session_id = $this->publish_session(
			array(
				'local_date' => '2026-12-11',
				'location'   => 'Milwaukee River',
			)
		);

		$this->assertTrue(
			Sessions::update(
				$session_id,
				array(
					'local_date' => '2026-12-13',
					'location'   => 'McKinley Marina',
				)
			)
		);

		$this->assertSame( 'McKinley Marina · 13 Dec 2026', get_the_title( $session_id ) );
	}

	public function test_the_made_title_never_names_a_hidden_location(): void {
		$pond       = Locations::create( 'Secret Pond', array( 'privacy_level' => 'hidden' ) );
		$session_id = $this->publish_session(
			array(
				'local_date' => '2026-12-11',
				'location'   => $pond,
			)
		);

		$this->assertSame( '11 Dec 2026', get_the_title( $session_id ) );
	}

	public function test_a_new_location_is_not_named_when_the_sites_default_is_hidden(): void {
		$this->set_privacy( array( 'default_level' => 'hidden' ) );

		$session_id = $this->publish_session(
			array(
				'local_date' => '2026-12-11',
				'location'   => 'Secret Pond',
			)
		);

		$this->assertSame( '11 Dec 2026', get_the_title( $session_id ) );
	}

	public function test_made_titles_follow_their_location_becoming_hidden_and_shown_again(): void {
		$river      = Locations::create( 'Milwaukee River' );
		$session_id = $this->publish_session(
			array(
				'local_date' => '2026-12-11',
				'location'   => $river,
			)
		);

		$this->assertTrue( Locations::update( $river, array( 'privacy_level' => 'hidden' ) ) );
		$this->assertSame( '11 Dec 2026', get_the_title( $session_id ) );

		$this->assertTrue( Locations::update( $river, array( 'privacy_level' => '' ) ) );
		$this->assertSame( 'Milwaukee River · 11 Dec 2026', get_the_title( $session_id ) );
	}

	public function test_made_titles_follow_the_sites_default_level(): void {
		$session_id = $this->publish_session(
			array(
				'local_date' => '2026-12-11',
				'location'   => 'Milwaukee River',
			)
		);
		$given      = $this->publish_session(
			array(
				'local_date' => '2026-12-11',
				'location'   => 'Milwaukee River',
				'title'      => 'Steelhead at the dam',
			)
		);

		$this->set_privacy( array( 'default_level' => 'hidden' ) );

		$this->assertSame( '11 Dec 2026', get_the_title( $session_id ) );
		$this->assertSame( 'Steelhead at the dam', get_the_title( $given ), 'A given title stays.' );
	}

	public function test_made_titles_follow_a_renamed_location(): void {
		$river      = Locations::create( 'Milwaukee Rvr' );
		$session_id = $this->publish_session(
			array(
				'local_date' => '2026-12-11',
				'location'   => $river,
			)
		);

		// As the Locations screen renames one: WordPress's own.
		wp_update_term( $river, Locations::TAXONOMY, array( 'name' => 'Milwaukee River' ) );

		$this->assertSame( 'Milwaukee River · 11 Dec 2026', get_the_title( $session_id ) );
	}
}
