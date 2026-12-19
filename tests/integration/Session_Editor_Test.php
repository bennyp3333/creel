<?php
/**
 * Tests for the session editor's screen.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Locations;
use Creel\Privacy_Rules;
use Creel\Sessions;

/**
 * Add New and Edit for a fishing session open creel's editor in place of WordPress's edit screen,
 * at WordPress's own addresses, and tell it what it needs: the session, the headings, where All
 * Sessions, Add Fishing Session and Add a catch go, and the site's locations and offsets. Its
 * Catches and Cover boxes read the session's catches and the photos it can be covered with through
 * the sessions route.
 *
 * The photos here are made up, with fake positions out at sea.
 */
final class Session_Editor_Test extends Journal_Test_Case {

	public function set_up(): void {
		parent::set_up();
		$this->sign_in_as( 'editor' );
	}

	public function test_a_new_session_opens_the_editor_with_what_it_needs(): void {
		Locations::create( 'Made-up Mill Pond' );
		Locations::create( 'Made-up Secret Cove', array( 'privacy_level' => Privacy_Rules::HIDDEN ) );
		$session_id = get_default_post_to_edit( Sessions::POST_TYPE, true )->ID;

		$settings = $this->session_editor_settings( $session_id );

		$this->assertSame( $session_id, $settings['session'] );
		$this->assertSame( 'Add Fishing Session', $settings['heading'] );
		$this->assertSame( 'Edit Fishing Session', $settings['editHeading'], 'Once saved, it should be under Edit Fishing Session, as at its Edit address.' );
		$this->assertSame( admin_url( 'edit.php?post_type=creel_session' ), $settings['listUrl'] );
		$this->assertSame( admin_url( 'post-new.php?post_type=creel_session' ), $settings['addNewUrl'] );
		$this->assertSame( admin_url( 'post-new.php?post_type=creel_catch&creel_session=' . $session_id ), $settings['addCatchUrl'] );
		$this->assertSame( rest_url( 'creel/v1/uploads' ), $settings['uploadsUrl'], 'A cover should be uploaded through creel\'s uploader.' );
		$this->assertContains( '-05:00', $settings['offsets'] );
		$this->assertSame(
			array(
				array( 'Made-up Mill Pond', false ),
				array( 'Made-up Secret Cove', true ),
			),
			array_map( static fn( array $location ): array => array( $location['name'], $location['hidden'] ), $settings['locations'] ),
			'The made title should leave a Hidden location out.'
		);
	}

	public function test_a_session_saved_before_opens_as_edit_fishing_session(): void {
		$session_id = Sessions::create( array( 'local_date' => '2026-12-11' ) );

		$settings = $this->session_editor_settings( $session_id );

		$this->assertSame( 'Edit Fishing Session', $settings['heading'] );
	}

	public function test_working_out_a_sessions_edit_screen_prints_nothing(): void {
		$session_id = Sessions::create( array( 'local_date' => '2026-12-11' ) );

		// As wp-admin/admin.php does on post.php, before the page starts: WP_Screen asks whether
		// the editor is replaced, to know whether it's the block editor.
		$_GET['post']           = (string) $session_id;
		$GLOBALS['hook_suffix'] = 'post.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- As wp-admin/admin.php sets it.
		ob_start();
		$screen  = WP_Screen::get();
		$printed = ob_get_clean();
		unset( $_GET['post'], $GLOBALS['hook_suffix'] );

		$this->assertSame( '', $printed, 'The editor should be drawn once, where post.php asks for it.' );
		$this->assertSame( 'post', $screen->base );
		$this->assertFalse( $screen->is_block_editor() );
		$this->assertTrue( apply_filters( 'replace_editor', false, get_post( $session_id ) ), 'creel\'s editor should take the place of WordPress\'s.' );
	}

	public function test_the_catches_box_lists_each_catch_with_its_cover_title_and_time_and_what_needs_fixing(): void {
		$session_id = $this->publish_session(
			array(
				'local_date' => '2026-12-11',
				'start_time' => '06:00',
				'end_time'   => '11:30',
			)
		);
		$inside     = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-12-11',
				'local_time' => '07:10',
				'title'      => 'First walleye',
				'session'    => $session_id,
			)
		);
		$photo_id   = $this->add_file_to( $this->catch_photo(), 'first-walleye.jpg', $inside );
		$late       = Catches::create(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-12-11',
				'local_time' => '13:40',
				'title'      => 'Late walleye',
				'session'    => $session_id,
			)
		);

		$listed = $this->read_session( $session_id )['catches'];

		$this->assertSame( array( $inside, $late ), array_column( $listed, 'id' ), 'In the order caught.' );
		$this->assertSame( 'First walleye', $listed[0]['title'] );
		$this->assertSame( get_edit_post_link( $inside, 'raw' ), $listed[0]['edit_link'] );
		$this->assertSame( $photo_id, $listed[0]['cover']['id'] );
		$this->assertStringContainsString( 'first-walleye', $listed[0]['cover']['url'] );
		$this->assertSame( '7:10 am', $listed[0]['time'] );
		$this->assertSame( array( false, true ), array_column( $listed, 'draft' ) );
		$this->assertSame( array( false, true ), array_column( $listed, 'outside' ), 'The late one is outside the session\'s times.' );
		$this->assertNull( $listed[1]['cover'] );
	}

	public function test_the_catches_box_marks_no_scheduled_catch_as_a_draft(): void {
		$session_id = Sessions::create( array( 'local_date' => '2026-12-11' ) );
		$scheduled  = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-12-11',
				'session'    => $session_id,
			)
		);
		// Scheduled under creel, which dates a published catch by when it was caught.
		global $wpdb;
		$wpdb->update( $wpdb->posts, array( 'post_status' => 'future' ), array( 'ID' => $scheduled ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		clean_post_cache( $scheduled );
		$this->assertSame( 'future', get_post_status( $scheduled ) );

		$this->assertFalse( $this->read_session( $session_id )['catches'][0]['draft'], 'Visitors see a scheduled catch once its time comes, so it isn\'t a draft.' );
	}

	public function test_the_cover_box_reads_the_photos_the_session_can_be_covered_with_and_what_it_falls_back_to(): void {
		$session_id = $this->publish_session( array( 'local_date' => '2026-12-11' ) );
		$own        = $this->add_file_to( $this->catch_photo(), 'misty-dawn.jpg', $session_id );
		$draft      = Catches::create(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-12-11',
				'session'    => $session_id,
			)
		);
		$of_draft   = $this->add_file_to( $this->catch_photo(), 'draft-walleye.jpg', $draft );
		$seen       = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-12-11',
				'session'    => $session_id,
			)
		);
		$of_seen    = $this->add_file_to( $this->catch_photo(), 'seen-walleye.jpg', $seen );

		$covers = $this->read_session( $session_id )['cover_choices'];

		$this->assertSame( array( $own, $of_draft, $of_seen ), array_column( $covers['photos'], 'id' ), 'Its own photos, then its catches\'.' );
		$this->assertStringContainsString( 'misty-dawn', $covers['photos'][0]['url'] );
		$this->assertSame( $of_seen, $covers['fallback']['id'], 'With no photo in the story, the cover is its first catch visitors see\'s.' );
		$this->assertSame( 'catch', $covers['fallback']['from'] );

		$elsewhere = $this->add_file_to( $this->catch_photo(), 'elsewhere.jpg', Catches::create( array( 'species' => 'Walleye' ) ) );
		$this->assertSame( 200, $this->rest( 'POST', "/wp/v2/sessions/{$session_id}", array( 'content' => $this->placed_in_story( $session_id, $elsewhere ) ) )->get_status() );
		$this->assertContains( $elsewhere, array_column( $this->read_session( $session_id )['cover_choices']['photos'], 'id' ), 'A photo placed in the story from elsewhere can be its cover too.' );
	}

	public function test_automatic_again_the_cover_falls_back(): void {
		$session_id = $this->publish_session( array( 'local_date' => '2026-12-11' ) );
		$photo_id   = $this->add_file_to( $this->catch_photo(), 'misty-dawn.jpg', $session_id );
		$this->assertSame( 200, $this->rest( 'POST', "/wp/v2/sessions/{$session_id}", array( 'featured_media' => $photo_id ) )->get_status() );
		$this->assertSame( $photo_id, $this->read_session( $session_id )['featured_media'], 'The editor reads the cover picked, not the one it falls back to.' );

		$this->assertSame( 200, $this->rest( 'POST', "/wp/v2/sessions/{$session_id}", array( 'featured_media' => 0 ) )->get_status() );

		$this->assertSame( 0, Sessions::get( $session_id )->cover );
		$this->assertSame( 0, $this->read_session( $session_id )['featured_media'] );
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
}
