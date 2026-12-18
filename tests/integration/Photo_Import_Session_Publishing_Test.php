<?php
/**
 * Tests for publishing a catch's fishing session with it, on Fill in and Finish catches.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Sessions;

/**
 * Publishing a catch whose fishing session is a draft offers to publish the session too. The
 * catches route says whether a catch's session is a draft, and the screens publish it through
 * WordPress's sessions route (/wp/v2/sessions), which keeps a session with no date a draft.
 */
final class Photo_Import_Session_Publishing_Test extends Journal_Test_Case {

	public function test_the_route_says_whether_a_catchs_fishing_session_is_a_draft(): void {
		$this->sign_in_as( 'editor' );
		$caught    = array(
			'species'    => 'Smallmouth Bass',
			'local_date' => '2026-06-14',
		);
		$lone      = Catches::create( $caught );
		$in_draft  = Catches::create( $caught );
		$in_review = Catches::create( $caught );
		$in_public = Catches::create( $caught );
		Sessions::group( array( $in_draft ) );
		$pending = Sessions::group( array( $in_review ) );
		wp_update_post(
			array(
				'ID'          => $pending,
				'post_status' => 'pending',
			)
		);
		$this->assertTrue( Sessions::publish( Sessions::group( array( $in_public ) ) ) );
		$session_draft = fn( int $catch_id ): bool => $this->read_catch( $catch_id )['session_draft'];

		$this->assertFalse( $session_draft( $lone ), 'A catch in no session has no draft session.' );
		$this->assertTrue( $session_draft( $in_draft ) );
		$this->assertTrue( $session_draft( $in_review ), 'A session pending review isn\'t published yet.' );
		$this->assertFalse( $session_draft( $in_public ) );
	}

	public function test_a_draft_session_published_through_the_route_is_at_its_date(): void {
		$this->sign_in_as( 'editor' );
		$catch_id   = $this->publish_catch(
			array(
				'species'    => 'Smallmouth Bass',
				'local_date' => '2026-06-14',
			)
		);
		$session_id = Sessions::group( array( $catch_id ) );

		$response = $this->rest( 'POST', '/wp/v2/sessions/' . $session_id, array( 'status' => 'publish' ) );

		$this->assertSame( 200, $response->get_status(), $this->refusal( $response ) );
		$this->assertSame( 'publish', get_post_status( $session_id ) );
		$this->assertStringEndsWith( '/sessions/2026-06-14/', get_permalink( $session_id ) );
		$this->assertFalse( $this->read_catch( $catch_id )['session_draft'] );
	}

	public function test_a_session_with_no_date_stays_a_draft_and_the_route_says_why(): void {
		$this->sign_in_as( 'editor' );
		$catch_id   = $this->publish_catch(
			array(
				'species'    => 'Smallmouth Bass',
				'local_date' => '2026-06-14',
			)
		);
		$session_id = Sessions::create( array( 'location' => 'Milwaukee River' ) );
		Catches::update( $catch_id, array( 'session' => $session_id ) );
		$this->assertTrue( $this->read_catch( $catch_id )['session_draft'] );

		$refused = $this->rest( 'POST', '/wp/v2/sessions/' . $session_id, array( 'status' => 'publish' ) );

		$this->assertSame( 400, $refused->get_status() );
		$this->assertSame( 'A fishing session needs a date to be published.', $refused->get_data()['message'] );
		$this->assertSame( 'draft', get_post_status( $session_id ) );
		$this->assertSame( 'publish', get_post_status( $catch_id ), 'The catch is still published.' );
	}

	public function test_unpublishing_a_catch_never_changes_its_session(): void {
		$this->sign_in_as( 'editor' );
		$catch_id   = $this->publish_catch(
			array(
				'species'    => 'Smallmouth Bass',
				'local_date' => '2026-06-14',
			)
		);
		$session_id = Sessions::group( array( $catch_id ) );
		$this->assertSame( 200, $this->rest( 'POST', '/wp/v2/sessions/' . $session_id, array( 'status' => 'publish' ) )->get_status() );

		$response = $this->rest(
			'POST',
			'/wp/v2/catches/' . $catch_id,
			array( 'status' => 'draft' )
		);

		$this->assertSame( 200, $response->get_status(), $this->refusal( $response ) );
		$this->assertSame( 'draft', get_post_status( $catch_id ) );
		$this->assertSame( 'publish', get_post_status( $session_id ) );
	}
}
