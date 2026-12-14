<?php
/**
 * Tests for a fishing session's edit screen.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Locations;
use Creel\Sessions;

/**
 * A session is edited on WordPress's classic edit screen: the story in its formatting box, and
 * creel's When, Where, Catches and Private note boxes.
 */
final class Session_Edit_Screen_Test extends Journal_Test_Case {

	public function set_up(): void {
		parent::set_up();
		$this->sign_in_as( 'editor' );
	}

	public function test_sessions_are_edited_on_the_classic_edit_screen(): void {
		$this->assertFalse( use_block_editor_for_post_type( Sessions::POST_TYPE ) );
		$this->assertTrue( post_type_supports( Sessions::POST_TYPE, 'editor' ), 'The story is in the classic formatting box.' );
	}

	public function test_the_form_saves_the_sessions_fields(): void {
		$session_id = Sessions::create( array() );

		$this->submit_session_form(
			$session_id,
			array(
				'creel_local_date'   => '2026-12-11',
				'creel_start_time'   => '22:30',
				'creel_end_time'     => '02:15',
				'creel_utc_offset'   => '-06:00',
				'creel_location'     => 'Milwaukee River',
				'content'            => 'Fog on the water until nine.',
				'creel_private_note' => 'Parked by the gate.',
			)
		);

		$fields = Sessions::get( $session_id );
		$this->assertSame( 'publish', get_post_status( $session_id ) );
		$this->assertSame( '2026-12-11', $fields->local_date );
		$this->assertSame( '22:30', $fields->start_time );
		$this->assertSame( '02:15', $fields->end_time );
		$this->assertSame( '-06:00', $fields->utc_offset );
		$this->assertTrue( $fields->utc_offset_given );
		$this->assertSame( 'Milwaukee River', $fields->location->name );
		$this->assertSame( 'Fog on the water until nine.', $fields->story );
		$this->assertSame( 'Parked by the gate.', Sessions::private_note( $session_id ) );
		$this->assertSame( 'Milwaukee River · 11 Dec 2026', get_the_title( $session_id ) );
	}

	public function test_saving_the_form_untouched_changes_nothing(): void {
		$river      = Locations::create( 'Milwaukee River' );
		$session_id = $this->publish_session(
			array(
				'local_date'   => '2026-12-11',
				'start_time'   => '06:00',
				'location'     => $river,
				'title'        => 'Steelhead at the dam',
				'private_note' => 'Parked by the gate.',
			)
		);
		$before     = Sessions::get( $session_id );

		$this->submit_session_form( $session_id, array(), 'save' );

		$this->assertEquals( $before, Sessions::get( $session_id ) );
		$this->assertSame( 'Parked by the gate.', Sessions::private_note( $session_id ) );
	}

	public function test_a_title_typed_is_kept_and_an_emptied_one_is_made_again(): void {
		$session_id = $this->publish_session(
			array(
				'local_date' => '2026-12-11',
				'location'   => 'Milwaukee River',
			)
		);

		$this->submit_session_form( $session_id, array( 'post_title' => 'Steelhead at the dam' ), 'save' );
		$this->assertSame( 'Steelhead at the dam', get_the_title( $session_id ) );

		$this->submit_session_form( $session_id, array( 'post_title' => '' ), 'save' );
		$this->assertSame( 'Milwaukee River · 11 Dec 2026', get_the_title( $session_id ) );
	}

	public function test_the_catches_box_lists_the_sessions_catches_and_adds_one(): void {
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
		$outside    = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-12-11',
				'local_time' => '13:40',
				'title'      => 'Late walleye',
				'session'    => $session_id,
			)
		);

		$box = $this->edit_screen_boxes( $session_id );

		$this->assertStringContainsString( 'First walleye', $box );
		$this->assertStringContainsString( esc_url( get_edit_post_link( $inside, 'url' ) ), $box );
		$this->assertMatchesRegularExpression( '#Late walleye.*?Outside the session&\#039;s times#s', $box );
		$this->assertDoesNotMatchRegularExpression( '#First walleye(?:(?!Late walleye).)*Outside the session#s', $box );
		$this->assertStringContainsString( esc_url( admin_url( 'post-new.php?post_type=creel_catch&creel_session=' . $session_id ) ), $box );
		$this->assertStringContainsString( (string) $outside, $box );
	}

	public function test_publishing_without_a_date_saves_a_draft_and_says_why(): void {
		$session_id = Sessions::create( array() );

		$notices = $this->submit_session_form( $session_id, array( 'content' => 'A blank day.' ) );

		$this->assertSame( 'draft', get_post_status( $session_id ) );
		$this->assertStringContainsString( 'A fishing session needs a date to be published.', $notices );
	}
}
