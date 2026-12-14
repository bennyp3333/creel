<?php
/**
 * Tests for uploading files onto a fishing session.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Sessions;

/**
 * A fishing session is an upload target, as a catch is: a file sent to it joins its media. Only
 * the session's own copies count as files creel already has for it. Its files follow it to the
 * Trash and are deleted with it.
 *
 * The photos here are made up, with fake positions out at sea.
 */
final class Session_Upload_Test extends Journal_Test_Case {

	public function set_up(): void {
		parent::set_up();
		$this->sign_in_as( 'editor' );
	}

	public function test_a_photo_sent_to_a_session_joins_its_media(): void {
		$session_id = Sessions::create( array( 'local_date' => '2026-12-11' ) );

		$response = $this->upload_file( $this->catch_photo(), 'dawn.jpg', array( 'record' => $session_id ) );

		$this->assertSame( 200, $response->get_status() );
		$added = $response->get_data()['added'];
		$this->assertSame( $session_id, $added['record'] );
		$this->assertFalse( $added['duplicate'] );
		$this->assertSame( $session_id, wp_get_post_parent_id( $added['attachment'] ) );
		$this->assertSame( array( $added['attachment'] ), Sessions::get( $session_id )->media );
		$this->assertSame( array(), $added['filled'], 'A file fills in nothing on a session.' );
	}

	public function test_a_photo_sent_to_a_session_again_is_not_stored_twice(): void {
		$session_id = Sessions::create( array( 'local_date' => '2026-12-11' ) );
		$photo      = $this->catch_photo();
		$first      = $this->upload_file( $photo, 'dawn.jpg', array( 'record' => $session_id ) )->get_data()['added']['attachment'];

		$again = $this->upload_file( $photo, 'dawn.jpg', array( 'record' => $session_id ) )->get_data()['added'];

		$this->assertTrue( $again['duplicate'] );
		$this->assertSame( $first, $again['attachment'] );
		$this->assertSame( array( $first ), Sessions::get( $session_id )->media );
	}

	public function test_a_photo_a_catch_has_is_stored_on_a_session_too(): void {
		$catch_id   = Catches::create( array() );
		$session_id = Sessions::create( array( 'local_date' => '2026-12-11' ) );
		$photo      = $this->catch_photo();
		$this->upload_file( $photo, 'dawn.jpg', array( 'record' => $catch_id ) );

		$added = $this->upload_file( $photo, 'dawn.jpg', array( 'record' => $session_id ) )->get_data()['added'];

		$this->assertFalse( $added['duplicate'] );
		$this->assertSame( $session_id, $added['record'] );
		$this->assertCount( 1, Sessions::get( $session_id )->media );
		$this->assertCount( 1, Catches::get( $catch_id )->media, 'The catch keeps its own copy.' );
	}

	public function test_the_check_finds_copies_on_the_session(): void {
		$catch_id   = Catches::create( array() );
		$session_id = Sessions::create( array( 'local_date' => '2026-12-11' ) );
		$on_session = $this->upload_file( $this->catch_photo( '2026:06:14 06:32:10' ), 'a.jpg', array( 'record' => $session_id ) )->get_data()['added']['attachment'];
		$this->upload_file( $this->catch_photo( '2026:06:14 07:00:00' ), 'b.jpg', array( 'record' => $catch_id ) );

		$answers = $this->rest(
			'POST',
			'/creel/v1/uploads/check',
			array(
				'record' => $session_id,
				'files'  => array(
					array(
						'name'           => 'IMG_1.jpg',
						'size'           => 1000,
						'capture_moment' => '2026-06-14 06:32:10.47',
						'has_position'   => true,
					),
					array(
						'name'           => 'IMG_2.jpg',
						'size'           => 1000,
						'capture_moment' => '2026-06-14 07:00:00.47',
					),
				),
			)
		);

		$this->assertSame( 200, $answers->get_status() );
		$files = $answers->get_data()['files'];
		$this->assertSame(
			array(
				'attachment' => $on_session,
				'record'     => $session_id,
				'title'      => get_post_field( 'post_title', $session_id, 'raw' ),
				'draft'      => false,
			),
			$files[0]['existing']
		);
		$this->assertFalse( $files[0]['fills_position'], 'A session has no position to fill.' );
		$this->assertNull( $files[1]['existing'], 'A catch\'s copy isn\'t the session\'s.' );
	}

	public function test_only_those_who_may_edit_the_session_upload_to_it(): void {
		$session_id = Sessions::create( array( 'local_date' => '2026-12-11' ) );
		wp_get_current_user()->add_cap( 'creel_edit_sessions', false );

		$this->assertSame( 403, $this->start_upload( $this->catch_photo(), 'dawn.jpg', array( 'record' => $session_id ) )->get_status() );
		$checked = $this->rest(
			'POST',
			'/creel/v1/uploads/check',
			array(
				'record' => $session_id,
				'files'  => array(),
			)
		);
		$this->assertSame( 403, $checked->get_status() );
	}

	public function test_a_sessions_files_go_to_the_trash_and_are_deleted_with_it(): void {
		$session_id = $this->publish_session( array( 'local_date' => '2026-12-11' ) );
		$photo_id   = $this->upload_file( $this->catch_photo(), 'dawn.jpg', array( 'record' => $session_id ) )->get_data()['added']['attachment'];

		wp_trash_post( $session_id );

		$this->assertSame( 'trash', get_post_status( $photo_id ) );

		wp_delete_post( $session_id, true );

		$this->assertNull( get_post( $photo_id ) );
	}
}
