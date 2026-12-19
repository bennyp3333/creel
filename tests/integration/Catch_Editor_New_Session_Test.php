<?php
/**
 * Tests for the catch editor's New… fishing session.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Locations;
use Creel\Privacy_Rules;
use Creel\Sessions;
use Creel\Species;

/**
 * New…, beside the catch editor's Fishing session list, makes a draft session at once through
 * WordPress's sessions route (/wp/v2/sessions), with its title, date and times, and picks it for
 * the catch, which joins it once saved. A session whose catch is never saved stays an empty draft.
 * The editor is told which locations a suggested title leaves out, as titles creel makes do.
 */
final class Catch_Editor_New_Session_Test extends Journal_Test_Case {

	public function test_new_makes_a_draft_session_that_the_catch_joins_and_publishes_with(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = get_default_post_to_edit( Catches::POST_TYPE, true )->ID;
		$this->save_catch(
			$catch_id,
			array(
				'species'       => array( Species::create( array( 'name' => 'Bluegill' ) ) ),
				'local_date'    => '2026-12-11',
				'local_time'    => '07:42',
				'location_name' => 'Mill Pond',
				'status'        => 'draft',
			)
		);

		$made = $this->make_session(
			array(
				'title'      => 'Dec 11 · Mill Pond',
				'local_date' => '2026-12-11',
				'start_time' => '07:42',
				'end_time'   => '',
			)
		);

		$this->assertSame( 'draft', get_post_status( $made ) );
		$session = Sessions::get( $made );
		$this->assertSame( 'Dec 11 · Mill Pond', $session->title );
		$this->assertTrue( $session->title_given, 'The title typed should be the session\'s own.' );
		$this->assertSame( array( '2026-12-11', '07:42', '' ), array( $session->local_date, $session->start_time, $session->end_time ) );
		$this->assertSame( array(), $session->catches, 'The catch joins it only once saved.' );

		$answer = $this->save_catch(
			$catch_id,
			array(
				'session' => $made,
				'status'  => 'publish',
			)
		);

		$this->assertSame( 'publish', $answer['status'] );
		$this->assertSame( $made, $answer['session'] );
		$this->assertTrue( $answer['session_draft'], 'Its session is a draft, which Publish offers to publish too.' );
		$this->assertSame( array( $catch_id ), Sessions::get( $made )->catches );
		$this->assertSame( 'Mill Pond', Sessions::get( $made )->location?->name, 'The session takes its catch\'s location.' );

		$published = $this->rest( 'POST', "/wp/v2/sessions/{$made}", array( 'status' => 'publish' ) );

		$this->assertSame( 200, $published->get_status(), $this->refusal( $published ) );
		$this->assertSame( 'publish', get_post_status( $made ) );
		$this->assertStringEndsWith( '/sessions/2026-12-11/', get_permalink( $made ) );
		$this->assertSame( 'Dec 11 · Mill Pond', get_the_title( $made ) );
	}

	public function test_a_session_whose_catch_is_never_saved_stays_an_empty_draft(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = get_default_post_to_edit( Catches::POST_TYPE, true )->ID;

		$made = $this->make_session(
			array(
				'title'      => 'Dec 11',
				'local_date' => '2026-12-11',
				'start_time' => '',
				'end_time'   => '',
			)
		);
		// Add New left: the catch is an auto-draft, deleted after a week.
		wp_delete_post( $catch_id, true );

		$this->assertSame( 'draft', get_post_status( $made ) );
		$this->assertSame( array(), Sessions::get( $made )->catches );
		$listed = get_posts(
			array(
				'post_type'   => Sessions::POST_TYPE,
				'post_status' => 'any',
				'fields'      => 'ids',
			)
		);
		$this->assertContains( $made, $listed, 'It should be among All Sessions\' drafts.' );
	}

	public function test_the_editor_knows_which_locations_a_suggested_title_leaves_out(): void {
		$this->sign_in_as( 'editor' );
		$open   = Locations::create( 'Mill Pond' );
		$hidden = Locations::create( 'Hushwater Pond', array( 'privacy_level' => Privacy_Rules::HIDDEN ) );
		$catch  = get_default_post_to_edit( Catches::POST_TYPE, true )->ID;

		$settings = $this->catch_editor_settings( $catch );

		$this->assertSame(
			array(
				'Hushwater Pond' => true,
				'Mill Pond'      => false,
			),
			array_column( $settings['locations'], 'hidden', 'name' )
		);
		$this->assertFalse( $settings['newLocationsHidden'] );

		$this->set_privacy( array( 'default_level' => Privacy_Rules::HIDDEN ) );
		$settings = $this->catch_editor_settings( $catch );

		$this->assertTrue( $settings['newLocationsHidden'], 'A new location goes by the site\'s default.' );
		$this->assertTrue( array_column( $settings['locations'], 'hidden', 'id' )[ $open ], 'A location with no level of its own goes by it too.' );
		$this->assertTrue( array_column( $settings['locations'], 'hidden', 'id' )[ $hidden ] );
	}

	/**
	 * Makes a fishing session as New… does, through the sessions route as the signed-in user.
	 *
	 * @param array<string, string> $fields The title, local_date, start_time and end_time typed.
	 * @return int The session's ID.
	 */
	private function make_session( array $fields ): int {
		$response = $this->rest( 'POST', '/wp/v2/sessions', $fields + array( 'status' => 'draft' ) );
		$this->assertSame( 201, $response->get_status(), $this->refusal( $response ) );

		return (int) $response->get_data()['id'];
	}
}
