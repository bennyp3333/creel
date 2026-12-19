<?php
/**
 * Tests for a fishing session's story and the photos and videos placed in it.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Assets;
use Creel\Catches;
use Creel\Sessions;
use Creel\Videos;

/**
 * A session's story is written in WordPress's classic formatting box, with Add Media. Its media
 * window lists the session's own files and its catches' photos and videos before the rest of the
 * Media Library, and placing a catch's file there neither uploads it again nor takes it from its
 * catch. A video placed in the story plays once its web version is ready. A file deleted for good
 * drops out of every story; a catch that's only unpublished leaves its files where they were placed.
 *
 * The photos and videos here are made up, with fake positions out at sea.
 */
final class Session_Story_Test extends Journal_Test_Case {

	public function set_up(): void {
		parent::set_up();
		$this->sign_in_as( 'editor' );
	}

	public function test_the_media_window_lists_the_sessions_files_and_its_catches_first(): void {
		$older      = $this->library_file( 'older.jpg', '-1 day' );
		$session_id = Sessions::create( array( 'local_date' => '2026-12-11' ) );
		$second     = $this->catch_in( $session_id, '07:15' );
		$first      = $this->catch_in( $session_id, '06:30' );
		$first_a    = $this->add_file_to( $this->catch_photo( taken: '2026:12:11 06:30:00', image_id: 'A1' ), 'first-a.jpg', $first );
		$first_b    = $this->add_file_to( $this->catch_photo( taken: '2026:12:11 06:31:00', image_id: 'A2' ), 'first-b.jpg', $first );
		$second_a   = $this->add_file_to( $this->catch_photo( taken: '2026:12:11 07:15:00', image_id: 'B1' ), 'second-a.jpg', $second );
		$own_early  = $this->add_file_to( $this->catch_photo( taken: '2026:12:11 05:50:00', image_id: 'S1' ), 'dawn.jpg', $session_id );
		$own_late   = $this->upload_to_media_library( $this->catch_photo( taken: '2026:12:11 09:10:00', image_id: 'S2' ), 'fog.jpg', $session_id )->get_data()['id'];
		$elsewhere  = $this->add_file_to( $this->catch_photo( image_id: 'C1' ), 'elsewhere.jpg', Catches::create( array() ) );
		$newer      = $this->library_file( 'newer.jpg', '+1 hour' );

		$window = $this->media_window( $session_id );

		$this->assertSame(
			array( $own_late, $own_early, $first_a, $first_b, $second_a, $newer, $elsewhere, $older ),
			array_column( $window, 'id' ),
			'The session\'s own files come first, newest first, then its catches\' in the order caught, then the rest, newest first.'
		);
		$this->assertSame( array( 0, 1, 2, 3, 4 ), array_column( array_slice( $window, 0, 5 ), 'creelStoryOrder' ), 'The window keeps them in that order.' );
		$this->assertSame( array(), array_column( array_slice( $window, 5 ), 'creelStoryOrder' ) );
	}

	public function test_the_session_screen_keeps_the_windows_order(): void {
		$session_id = Sessions::create( array( 'local_date' => '2026-12-11' ) );
		set_current_screen( Sessions::POST_TYPE );
		$GLOBALS['post'] = get_post( $session_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The edit screen sets it too.

		do_action( 'admin_enqueue_scripts', 'post.php' );

		$this->assertTrue( wp_script_is( Assets::STORY_MEDIA ), 'The screen should load the window\'s order.' );
		$this->assertContains( 'media-models', wp_scripts()->registered[ Assets::STORY_MEDIA ]->deps, 'It changes WordPress\'s window, so it loads after it.' );
	}

	public function test_the_windows_images_list_the_sessions_first_too(): void {
		$session_id = Sessions::create( array( 'local_date' => '2026-12-11' ) );
		$catch_id   = $this->catch_in( $session_id, '06:30' );
		$caught     = $this->add_file_to( $this->catch_photo( image_id: 'A1' ), 'caught.jpg', $catch_id );
		$newer      = $this->library_file( 'newer.jpg', '+1 hour' );

		$images = $this->media_window( $session_id, array( 'post_mime_type' => 'image' ) );

		$this->assertSame( array( $caught, $newer ), array_column( $images, 'id' ) );
	}

	public function test_other_records_windows_list_files_newest_first(): void {
		$session_id = Sessions::create( array( 'local_date' => '2026-12-11' ) );
		$caught     = $this->add_file_to( $this->catch_photo( image_id: 'A1' ), 'caught.jpg', $this->catch_in( $session_id, '06:30' ) );
		$newer      = $this->library_file( 'newer.jpg', '+1 hour' );
		$post_id    = self::factory()->post->create();

		$window = $this->media_window( $post_id );

		$this->assertSame( array( $newer, $caught ), array_column( $window, 'id' ) );
		$this->assertSame( array(), array_column( $window, 'creelStoryOrder' ) );
	}

	public function test_a_catchs_photo_placed_in_the_story_isnt_uploaded_again_and_stays_its_catchs(): void {
		$session_id = Sessions::create( array( 'local_date' => '2026-12-11' ) );
		$catch_id   = $this->catch_in( $session_id, '06:30' );
		$photo_id   = $this->add_file_to( $this->catch_photo(), 'first-light.jpg', $catch_id );
		$stored     = $this->files_in_uploads();

		$placed = $this->placed_in_story( $session_id, $photo_id );
		$this->assertSame(
			200,
			$this->rest(
				'POST',
				"/wp/v2/sessions/{$session_id}",
				array(
					'status'  => 'publish',
					'content' => "Fog until nine.\n\n{$placed}\n\nThen the bite came on.",
				)
			)->get_status()
		);

		$this->assertSame( $stored, $this->files_in_uploads(), 'Placing the photo stores no new file.' );
		$this->assertSame( $catch_id, wp_get_post_parent_id( $photo_id ) );
		$this->assertSame( array( $photo_id ), Catches::get( $catch_id )->media );
		wp_set_current_user( 0 );
		$page = $this->request_page( get_permalink( $session_id ) )['html'];
		$this->assertMatchesRegularExpression( '/Fog until nine\..*first-light[^"]*\.jpg.*Then the bite came on\./s', $page, 'The photo shows where it was placed.' );
	}

	public function test_a_photo_uploaded_in_the_window_is_the_sessions_stripped_as_every_upload(): void {
		$session_id = Sessions::create( array( 'local_date' => '2026-12-11' ) );

		$response = $this->upload_to_media_library( $this->catch_photo(), 'fog.jpg', $session_id );

		$this->assertSame( 201, $response->get_status() );
		$photo_id = $response->get_data()['id'];
		$this->assertSame( $session_id, wp_get_post_parent_id( $photo_id ) );
		foreach ( $this->stored_files( $photo_id ) as $file ) {
			$this->assert_no_metadata( $file );
		}
	}

	public function test_a_video_in_the_story_plays_once_its_web_version_is_ready(): void {
		$this->needs_ffmpeg();
		$session_id = $this->publish_session( array( 'local_date' => '2026-12-11' ) );
		$video_id   = $this->upload_to_media_library( Sample_Video::encoded( rate: 60 )->bytes(), 'release.mp4', $session_id )->get_data()['id'];
		$placed     = $this->placed_in_story( $session_id, $video_id );
		$this->assertTrue( Sessions::update( $session_id, array( 'story' => "Let her go.\n\n{$placed}" ) ) );
		wp_set_current_user( 0 );

		$waiting = $this->request_page( get_permalink( $session_id ) )['html'];
		$this->assertStringContainsString( 'Let her go.', $waiting );
		$this->assertStringNotContainsString( '<video', $waiting, 'Visitors don\'t see a video still waiting for its web version.' );
		$this->assertStringNotContainsString( 'release.mp4', $waiting );
		$this->assertStringNotContainsString( 'release-poster', $waiting );

		$this->run_background_jobs();
		$this->sign_in_as( 'editor' );
		$this->assertIsInt( Videos::make_poster( $video_id, 0.5 ), 'The angler picks another frame for its poster.' );
		wp_set_current_user( 0 );
		$player = new WP_HTML_Tag_Processor( $this->request_page( get_permalink( $session_id ) )['html'] );

		$this->assertTrue( $player->next_tag( 'video' ), 'The video should play in the story.' );
		$this->assertSame( wp_get_attachment_image_url( Videos::poster_of( $video_id ), 'large' ), $player->get_attribute( 'poster' ), 'It shows its poster as it is now.' );
		$this->assertSame( 'none', $player->get_attribute( 'preload' ), 'Nothing downloads until play is pressed.' );
		$this->assertNull( $player->get_attribute( 'autoplay' ) );
		$this->assertTrue( $player->next_tag( 'source' ) );
		$this->assertStringStartsWith( wp_get_attachment_url( $video_id ), $player->get_attribute( 'src' ) );
	}

	public function test_a_player_with_any_of_its_videos_still_waiting_is_hidden(): void {
		$this->needs_ffmpeg();
		$session_id = $this->publish_session( array( 'local_date' => '2026-12-11' ) );
		$ready      = $this->upload_to_media_library( Sample_Video::encoded( rate: 60 )->bytes(), 'release.mp4', $session_id )->get_data()['id'];
		$this->run_background_jobs();
		$waiting = $this->upload_to_media_library( Sample_Video::encoded( rate: 60 )->bytes(), 'jump.mp4', $session_id )->get_data()['id'];
		$story   = sprintf( "Two ways:\n\n[video src=\"%s\" mp4=\"%s\"][/video]", wp_get_attachment_url( $ready ), wp_get_attachment_url( $waiting ) );
		$this->assertTrue( Sessions::update( $session_id, array( 'story' => $story ) ) );
		wp_set_current_user( 0 );

		$html = $this->request_page( get_permalink( $session_id ) )['html'];

		$this->assertStringContainsString( 'Two ways:', $html );
		$this->assertFalse( str_contains( $html, '<video' ), 'A player is hidden while any video it plays waits for its web version.' );
	}

	public function test_the_story_box_shows_a_placed_video_waiting_for_its_web_version_as_such(): void {
		$this->needs_ffmpeg();
		$session_id = $this->publish_session( array( 'local_date' => '2026-12-11' ) );
		$video_id   = $this->upload_to_media_library( Sample_Video::encoded( rate: 60 )->bytes(), 'release.mp4', $session_id )->get_data()['id'];

		$preview = $this->admin_ajax(
			'wp_ajax_parse_media_shortcode',
			array(
				'action'    => 'parse-media-shortcode',
				'post_ID'   => (string) $session_id,
				'type'      => 'video',
				'shortcode' => $this->placed_in_story( $session_id, $video_id ),
			)
		);

		$this->assertTrue( $preview['success'], 'The story box should show something where the video is placed.' );
		$this->assertStringContainsString( 'Making web version…', $preview['data']['body'] );
		$this->assertStringNotContainsString( '<video', $preview['data']['body'] );
	}

	public function test_a_catch_deleted_for_good_takes_its_photos_out_of_the_story(): void {
		$session_id = $this->publish_session( array( 'local_date' => '2026-12-11' ) );
		$kept       = $this->add_file_to( $this->catch_photo( image_id: 'A1' ), 'first-walleye.jpg', $this->catch_in( $session_id, '06:30' ) );
		$deleted_id = $this->catch_in( $session_id, '07:15' );
		$deleted    = $this->add_file_to( $this->catch_photo( image_id: 'B1' ), 'second-walleye.jpg', $deleted_id );
		$story      = "Fog until nine.\n\n" . $this->placed_in_story( $session_id, $kept ) . "\n\nThen this one:\n\n" . $this->placed_in_story( $session_id, $deleted ) . "\n\nHome by noon.";
		$this->assertTrue( Sessions::update( $session_id, array( 'story' => $story ) ) );

		wp_delete_post( $deleted_id, true );

		$story = Sessions::get( $session_id )->story;
		$this->assertStringNotContainsString( 'second-walleye', $story, 'The deleted catch\'s photo drops out of the story, with its link.' );
		$this->assertStringContainsString( "wp-image-{$kept}", $story );
		$this->assertMatchesRegularExpression( '/Fog until nine\..*first-walleye.*Then this one:\s+Home by noon\.$/s', $story, 'The rest of the story stays as written.' );
		wp_set_current_user( 0 );
		$this->assertStringNotContainsString( 'second-walleye', $this->request_page( get_permalink( $session_id ) )['html'] );
	}

	public function test_a_catch_deleted_for_good_takes_its_videos_out_of_the_story(): void {
		$this->needs_ffmpeg();
		$session_id = $this->publish_session( array( 'local_date' => '2026-12-11' ) );
		$catch_id   = $this->catch_in( $session_id, '06:30' );
		$video_id   = $this->add_file_to( Sample_Video::clip()->bytes(), 'release.mp4', $catch_id );
		$this->assertTrue( Sessions::update( $session_id, array( 'story' => "Let her go.\n\n" . $this->placed_in_story( $session_id, $video_id ) . "\n\nHome by noon." ) ) );

		wp_delete_post( $catch_id, true );

		$this->assertSame( "Let her go.\n\nHome by noon.", Sessions::get( $session_id )->story );
	}

	public function test_a_catch_only_unpublished_or_in_the_trash_leaves_its_photos_where_they_were_placed(): void {
		$session_id  = $this->publish_session( array( 'local_date' => '2026-12-11' ) );
		$unpublished = $this->catch_in( $session_id, '06:30' );
		$trashed     = $this->catch_in( $session_id, '07:15' );
		$story       = $this->placed_in_story( $session_id, $this->add_file_to( $this->catch_photo( image_id: 'A1' ), 'first-walleye.jpg', $unpublished ) )
			. "\n\n" . $this->placed_in_story( $session_id, $this->add_file_to( $this->catch_photo( image_id: 'B1' ), 'second-walleye.jpg', $trashed ) );
		$this->assertTrue( Sessions::update( $session_id, array( 'story' => $story ) ) );
		$this->assertTrue( Catches::publish( $unpublished ) );

		wp_update_post(
			array(
				'ID'          => $unpublished,
				'post_status' => 'draft',
			)
		);
		wp_trash_post( $trashed );

		$this->assertSame( $story, Sessions::get( $session_id )->story );
		wp_set_current_user( 0 );
		$page = $this->request_page( get_permalink( $session_id ) )['html'];
		$this->assertStringContainsString( 'first-walleye', $page );
		$this->assertStringContainsString( 'second-walleye', $page );
	}

	/**
	 * A walleye caught in a session, at a time on its date.
	 *
	 * @param int    $session_id The session's ID.
	 * @param string $time       When it was caught, as HH:MM.
	 * @return int The catch's ID.
	 */
	private function catch_in( int $session_id, string $time ): int {
		$catch_id = Catches::create(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-12-11',
				'local_time' => $time,
			)
		);
		$this->assertTrue( Sessions::add_catches( $session_id, array( $catch_id ) ) );

		return $catch_id;
	}

	/**
	 * A photo in the Media Library that belongs to no record, uploaded some time from now.
	 *
	 * @param string $name Its file's name.
	 * @param string $when When it was uploaded, from now, such as -1 day.
	 * @return int Its attachment ID.
	 */
	private function library_file( string $name, string $when ): int {
		return self::factory()->attachment->create(
			array(
				'post_mime_type' => 'image/jpeg',
				'file'           => $name,
				'post_date'      => wp_date( 'Y-m-d H:i:s', (int) strtotime( $when ) ),
			)
		);
	}
}
