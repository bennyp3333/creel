<?php
/**
 * Tests for photo import's Upload step.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Assets;
use Creel\Catches;
use Creel\Photo_Import_Screen;

/**
 * Catches › Import photos opens photo import, whose files go through creel's uploader straight
 * into draft catches. The server reads each file again and tells the uploader what it read, and a
 * file creel has on any catch is never stored again.
 */
final class Photo_Import_Test extends Journal_Test_Case {

	public function test_import_photos_is_in_the_catches_menu_for_creels_editors(): void {
		$this->sign_in_as( 'editor' );

		$this->assertContains( 'Import photos', $this->catches_menu() );
	}

	public function test_others_are_not_offered_photo_import(): void {
		$this->sign_in_as( 'author' );

		$this->assertNotContains( 'Import photos', $this->catches_menu() );
	}

	public function test_the_screen_holds_photo_import_with_what_the_site_takes(): void {
		$this->sign_in_as( 'administrator' );
		update_option( 'timezone_string', 'America/Chicago' );

		$screen = new WP_HTML_Tag_Processor( $this->catches_screen( Photo_Import_Screen::PAGE ) );

		$this->assertTrue( $screen->next_tag( array( 'class_name' => 'creel-photo-import' ) ), 'The screen should hold photo import.' );
		$settings = json_decode( (string) $screen->get_attribute( 'data-settings' ), true );
		$this->assertSame( rest_url( 'creel/v1/uploads' ), $settings['uploadsUrl'] );
		$this->assertContains( 'image/jpeg', $settings['types'] );
		$this->assertSame( 'America/Chicago', $settings['timeZone'] );
		$this->assertSame( 500 * 1000 * 1000, $settings['videoLimit'] );
		$this->assertContains( 'video/mp4', $settings['types'], 'It takes clips on any site.' );
		$this->assertIsBool( $settings['heic'] );
		$this->assertSame( admin_url( 'post.php' ), $settings['editUrl'] );
		$this->assertTrue( wp_script_is( Assets::PHOTO_IMPORT, 'enqueued' ), 'Photo import\'s script should load.' );
		$this->assertTrue( wp_style_is( Assets::PHOTO_IMPORT, 'enqueued' ), 'Its style should load.' );
		$this->assertTrue( wp_style_is( 'wp-components', 'enqueued' ), 'WordPress\'s components\' style should load.' );
	}

	public function test_an_imported_file_creel_has_on_any_catch_is_not_stored_again(): void {
		$this->sign_in_as( 'editor' );
		$from_phone = Catches::create( array() );
		$photo      = $this->catch_photo( '2026:06:14 06:32:10', 0.0, 0.0 );
		$on_phone   = $this->add_file_to( $photo, 'catch.jpg', $from_phone );
		$imported   = Catches::create( array() );

		$added = $this->upload_file(
			$this->catch_photo( '2026:06:14 06:32:10', 12.3456, -45.6789 ),
			'catch.jpg',
			array(
				'record' => $imported,
				'import' => true,
			)
		)->get_data()['added'];

		$this->assertTrue( $added['duplicate'] );
		$this->assertSame( $on_phone, $added['attachment'] );
		$this->assertSame( $from_phone, $added['record'], 'The uploader should be told the catch that has it.' );
		$this->assertTrue( $added['draft'], 'The uploader should be told that catch is a draft.' );
		$this->assertSame( array(), Catches::get( $imported )->media, 'The copy should not join the other catch.' );
		$this->assertEqualsWithDelta( 12.3456, Catches::position( $from_phone )?->latitude, 0.0000001, 'Its position should fill the catch that has it.' );
	}

	public function test_two_stills_of_one_clip_imported_together_are_both_kept(): void {
		$this->sign_in_as( 'administrator' );
		$first  = $this->upload_file( $this->still( 400 ), 'still-1.jpg', array( 'new_catch' => true ) )->get_data()['added'];
		$import = array(
			'record' => $first['record'],
			'import' => true,
		);

		$second = $this->upload_file( $this->still( 300 ), 'still-2.jpg', $import )->get_data()['added'];

		$this->assertFalse( $second['duplicate'], 'A phone gives every still of a clip the same whole second.' );
		$this->assertSame( array( $first['attachment'], $second['attachment'] ), Catches::get( $first['record'] )->media );

		$again = $this->upload_file( $this->still( 300 ), 'still-2.jpg', $import )->get_data()['added'];

		$this->assertTrue( $again['duplicate'], 'The very same still is known by its contents once they arrive.' );
		$this->assertSame( $second['attachment'], $again['attachment'] );
		$this->assertCount( 2, Catches::get( $first['record'] )->media );
	}

	public function test_the_check_asks_for_another_still_of_a_clip_but_not_for_a_clip_creel_has(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create( array() );
		$this->upload_file( $this->still( 400 ), 'still-1.jpg', array( 'record' => $catch_id ) );
		$clip = Sample_Video::clip()->recorded_until( '2026-06-14T11:32:15Z' )->as_samsung( '-0400' )->bytes();
		$clip = $this->upload_file( $clip, 'clip.mp4', array( 'record' => $catch_id ) )->get_data()['added']['attachment'];

		$existing = array_column(
			$this->rest(
				'POST',
				'/creel/v1/uploads/check',
				array(
					'files' => array(
						array(
							'name'           => 'still-2.jpg',
							'size'           => 1000,
							'capture_moment' => '2026-06-14 07:32:10.00',
						),
						array(
							'name'           => 'clip.mp4',
							'size'           => 1000,
							'capture_moment' => '2026-06-14 07:32:13.00',
						),
					),
				)
			)->get_data()['files'],
			'existing'
		);

		$this->assertNull( $existing[0], 'A whole second alone doesn\'t say a photo is one creel has.' );
		$this->assertSame( $clip, $existing[1]['attachment'] ?? null, 'A clip is known by its start, so it isn\'t sent again whole.' );
	}

	public function test_the_uploader_is_told_what_the_server_read_from_a_photo(): void {
		$this->sign_in_as( 'administrator' );

		$added = $this->upload_file( $this->catch_photo(), 'catch.jpg', array( 'new_catch' => true ) )->get_data()['added'];

		$this->assertSame( '2026-06-14 06:32:10.47', $added['facts']['capture_moment'] );
		$this->assertSame( '-05:00', $added['facts']['utc_offset'] );
		$this->assertSame( 'C0FFEE00C0FFEE00C0FFEE00C0FFEE00', $added['facts']['image_id'] );
		$this->assertTrue( $added['facts']['has_position'] );
		$this->assertEqualsWithDelta( 12.3456, $added['facts']['latitude'], 0.0000001 );
		$this->assertEqualsWithDelta( -45.6789, $added['facts']['longitude'], 0.0000001 );
		$this->assertSame( 0, $added['facts']['length'] );
	}

	public function test_an_editor_who_may_not_see_exact_positions_is_told_only_that_a_file_has_one(): void {
		$this->sign_in_as( 'editor' );
		wp_get_current_user()->add_cap( Creel\Permissions::SEE_EXACT_POSITIONS, false );

		$facts = $this->upload_file( $this->catch_photo(), 'catch.jpg', array( 'new_catch' => true ) )->get_data()['added']['facts'];

		$this->assertTrue( $facts['has_position'] );
		$this->assertArrayNotHasKey( 'latitude', $facts );
		$this->assertArrayNotHasKey( 'longitude', $facts );
		$this->assertStringNotContainsString( '12.345', (string) wp_json_encode( $facts ) );
	}

	public function test_the_uploader_is_told_when_a_clip_started_and_how_long_it_runs(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$clip = Sample_Video::clip()->recorded_until( '2026-06-14T11:32:15Z' )->as_samsung( '-0400' )->bytes();

		$facts = $this->upload_file( $clip, 'clip.mp4', array( 'new_catch' => true ) )->get_data()['added']['facts'];

		// The two-second clip ended at 07:32:15 by the clock at the water.
		$this->assertSame( '2026-06-14 07:32:13.00', $facts['capture_moment'] );
		$this->assertSame( '-04:00', $facts['utc_offset'] );
		$this->assertSame( 2, $facts['length'] );
	}

	public function test_the_check_names_the_catch_each_copy_is_on(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create( array( 'species' => 'Smallmouth Bass' ) );
		$this->add_file_to( $this->catch_photo(), 'catch.jpg', $catch_id );

		$existing = $this->rest(
			'POST',
			'/creel/v1/uploads/check',
			array(
				'files' => array(
					array(
						'name'     => 'catch.jpg',
						'size'     => 1000,
						'image_id' => 'C0FFEE00C0FFEE00C0FFEE00C0FFEE00',
					),
				),
			)
		)->get_data()['files'][0]['existing'];

		$this->assertSame( $catch_id, $existing['record'] );
		$this->assertSame( get_post_field( 'post_title', $catch_id, 'raw' ), $existing['title'] );
		$this->assertNotSame( '', $existing['title'] );
	}

	public function test_the_check_says_whether_a_copys_catch_is_a_draft(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create(
			array(
				'species'    => 'Smallmouth Bass',
				'local_date' => '2026-06-14',
			)
		);
		$this->add_file_to( $this->catch_photo(), 'catch.jpg', $catch_id );
		$draft = fn(): bool => $this->rest(
			'POST',
			'/creel/v1/uploads/check',
			array(
				'files' => array(
					array(
						'name'     => 'catch.jpg',
						'size'     => 1000,
						'image_id' => 'C0FFEE00C0FFEE00C0FFEE00C0FFEE00',
					),
				),
			)
		)->get_data()['files'][0]['existing']['draft'];

		$this->assertTrue( $draft(), 'A new catch is a draft, which the rest of a photo import may join.' );
		$this->assertTrue( Catches::publish( $catch_id ) );
		$this->assertFalse( $draft(), 'A published catch is no draft: late files never join it.' );
	}

	/**
	 * The Catches menu's items, as the signed-in user sees them.
	 *
	 * @return string[] Their names.
	 */
	private function catches_menu(): array {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		global $submenu;
		$submenu = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Built afresh for the user.
		do_action( 'admin_menu' );

		return array_column( $submenu[ 'edit.php?post_type=' . Catches::POST_TYPE ] ?? array(), 0 );
	}
}
