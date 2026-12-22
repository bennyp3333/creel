<?php
/**
 * Tests for videos on a catch's edit screen.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Videos;

/**
 * The catch editor's photos take MP4 and MOV clips, with ffmpeg or without. A video shows as a
 * player with its poster, and "Use this frame" makes the frame the video is paused at its poster.
 */
final class Catch_Videos_Test extends Journal_Test_Case {

	public function test_the_editor_takes_mp4_and_mov_clips_where_creel_has_ffmpeg(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'editor' );

		$settings = $this->catch_editor_settings( Catches::create( array() ) );

		$this->assertContains( 'video/mp4', $settings['types'] );
		$this->assertContains( 'video/quicktime', $settings['types'] );
		$this->assertSame( 500000000, $settings['videoLimit'] );
		$this->assertStringContainsString( 'MP4 and MOV videos', $settings['refusals']['refused'] );
		$this->assertFalse( $settings['postersInBrowser'], 'ffmpeg takes "Use this frame"\'s frame.' );
	}

	public function test_without_ffmpeg_the_editor_takes_mp4_and_mov_clips_too(): void {
		$this->without_ffmpeg();
		$this->sign_in_as( 'editor' );

		$settings = $this->catch_editor_settings( Catches::create( array() ) );

		$this->assertContains( 'video/mp4', $settings['types'] );
		$this->assertContains( 'video/quicktime', $settings['types'] );
		$this->assertStringContainsString( 'MP4 and MOV videos', $settings['refusals']['refused'] );
		$this->assertArrayNotHasKey( 'noVideos', $settings['refusals'] );
		$this->assertTrue( $settings['postersInBrowser'], '"Use this frame" sends the frame drawn in the browser.' );
	}

	public function test_a_catchs_video_comes_to_the_editor_with_its_poster_as_the_cover(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$catch_id = Catches::create( array() );
		$video_id = $this->add_clip( $catch_id );

		$file = $this->read_catch( $catch_id )['files'][0];

		$this->assertSame( $video_id, $file['id'] );
		$this->assertSame( 'video', $file['kind'] );
		$this->assertSame( wp_get_attachment_url( $video_id ), $file['url'] );
		$this->assertSame( wp_get_attachment_image_url( get_post_thumbnail_id( $video_id ), 'medium' ), $file['poster'] );
		$this->assertSame( get_post_thumbnail_id( $video_id ), get_post_thumbnail_id( $catch_id ), 'Its poster is the cover of a catch with no photo.' );
	}

	public function test_the_upload_answer_gives_a_clips_poster_and_that_it_waits_for_its_web_version(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$catch_id = Catches::create( array() );

		$added = $this->upload_file( Sample_Video::clip()->turned( 90 )->bytes(), 'clip.mp4', array( 'record' => $catch_id ) )->get_data()['added'] ?? array();

		$this->assertSame( wp_get_attachment_image_url( get_post_thumbnail_id( $added['attachment'] ?? 0 ), 'medium' ), $added['poster'] ?? null );
		$this->assertSame( 'waiting', $added['web_version'] ?? null );
		$this->assertArrayHasKey( 'poster_at', $added );
		$this->assertNull( $added['poster_at'], 'ffmpeg took the poster: the browser needn\'t.' );
	}

	public function test_a_video_waiting_for_its_web_version_plays_the_upload_meanwhile(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$catch_id = Catches::create( array() );
		$video_id = $this->add_clip( $catch_id );

		$file = $this->read_catch( $catch_id )['files'][0];

		$this->assertSame( 'waiting', $file['web_version'] );
		$this->assertSame( wp_get_attachment_url( $video_id ), $file['url'], 'It plays the upload meanwhile, where the browser can.' );
	}

	public function test_a_video_whose_web_version_failed_says_so(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$catch_id = Catches::create( array() );
		$video_id = $this->add_clip( $catch_id );
		file_put_contents( get_attached_file( $video_id ), 'Not a video any more.' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Spoilt on purpose.
		$this->run_background_jobs();

		$this->assertSame( 'failed', $this->read_catch( $catch_id )['files'][0]['web_version'] );
	}

	public function test_a_ready_video_says_so(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$catch_id = Catches::create( array() );
		$this->add_clip( $catch_id );
		$this->run_background_jobs();

		$this->assertSame( 'ready', $this->read_catch( $catch_id )['files'][0]['web_version'] );
	}

	public function test_use_this_frame_makes_the_paused_frame_the_videos_poster_and_the_catchs_cover(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$catch_id = Catches::create( array() );
		$video_id = $this->add_clip( $catch_id );
		$old      = (int) get_post_thumbnail_id( $video_id );
		$old_file = (string) file_get_contents( get_attached_file( $old ) );

		$response = $this->rest( 'POST', "/creel/v1/videos/{$video_id}/poster", array( 'time' => 0.3 ) );

		$this->assertSame( 200, $response->get_status(), $this->refusal( $response ) );
		$poster_id = (int) get_post_thumbnail_id( $video_id );
		$this->assertNotSame( $old, $poster_id );
		$this->assertSame( $poster_id, $response->get_data()['poster'] );
		$this->assertSame( wp_get_attachment_image_url( $poster_id, 'medium' ), $response->get_data()['url'] );
		$this->assertNull( get_post( $old ), 'The old poster goes.' );
		$this->assertNotSame( $old_file, (string) file_get_contents( get_attached_file( $poster_id ) ), 'The frame at 0.3 seconds isn\'t the one at 1 second.' );
		$this->assertSame( $poster_id, get_post_thumbnail_id( $catch_id ), 'The catch\'s cover follows.' );
	}

	public function test_only_editors_of_the_videos_catch_may_set_its_poster(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$video_id = $this->add_clip( Catches::create( array() ) );

		$this->sign_in_as( 'author' );
		$response = $this->rest( 'POST', "/creel/v1/videos/{$video_id}/poster", array( 'time' => 0.3 ) );

		$this->assertSame( 403, $response->get_status() );
	}

	public function test_a_poster_can_be_set_only_on_a_journals_video(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$photo_id = $this->upload_file( $this->catch_photo(), 'photo.jpg', array( 'record' => Catches::create( array() ) ) )->get_data()['added']['attachment'] ?? 0;

		$response = $this->rest( 'POST', "/creel/v1/videos/{$photo_id}/poster", array( 'time' => 0.3 ) );

		$this->assertSame( 404, $response->get_status() );
	}

	public function test_without_ffmpeg_use_this_frame_takes_the_frame_drawn_in_the_browser_as_the_poster_and_the_catchs_cover(): void {
		$this->without_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$catch_id = Catches::create( array() );
		$video_id = $this->add_file_to( Sample_Video::skeleton( 'avc1', 'mp4a' )->bytes(), 'clip.mp4', $catch_id );
		$old      = Videos::poster_of( $video_id );

		// A JPEG holding a camera's EXIF and a position, which the poster mustn't keep.
		$response = $this->send_frame( $video_id, $this->catch_photo() );

		$this->assertSame( 200, $response->get_status(), $this->refusal( $response ) );
		$poster_id = Videos::poster_of( $video_id );
		$this->assertNotSame( $old, $poster_id );
		$this->assertSame( $poster_id, $response->get_data()['poster'] );
		$this->assertSame( wp_get_attachment_image_url( $poster_id, 'medium' ), $response->get_data()['url'] );
		$this->assertNull( get_post( $old ), 'The placeholder\'s copy goes.' );
		$this->assertSame( 'image/jpeg', get_post_mime_type( $poster_id ) );
		$this->assertFileNotEquals( CREEL_DIR . Videos::PLACEHOLDER_POSTER, get_attached_file( $poster_id ) );
		$this->assert_no_metadata( get_attached_file( $poster_id ) );
		$this->assertSame( $poster_id, get_post_thumbnail_id( $catch_id ), 'The catch\'s cover follows.' );
	}

	public function test_with_ffmpeg_use_this_frame_takes_the_frame_at_the_time_sent_not_a_frame_drawn_in_the_browser(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$video_id = $this->add_clip( Catches::create( array() ) );

		// As a page opened before the server had ffmpeg sends it.
		$response = $this->send_frame( $video_id, $this->catch_photo(), 0.3 );

		$this->assertSame( 200, $response->get_status(), $this->refusal( $response ) );
		$size = wp_getimagesize( get_attached_file( Videos::poster_of( $video_id ) ) );
		$this->assertNotSame( array( 400, 200 ), array( $size[0] ?? 0, $size[1] ?? 0 ), 'ffmpeg took the frame, not the 400 × 200 photo sent.' );
	}

	/**
	 * Without ffmpeg, the frame must be a JPEG: anything else leaves the poster as it was.
	 *
	 * @dataProvider not_frames
	 *
	 * @param string $bytes What's sent as the frame.
	 */
	public function test_without_ffmpeg_use_this_frame_refuses_what_isnt_a_jpeg( string $bytes ): void {
		$this->without_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$video_id = $this->add_file_to( Sample_Video::skeleton( 'avc1', 'mp4a' )->bytes(), 'clip.mp4', Catches::create( array() ) );
		$poster   = Videos::poster_of( $video_id );

		$response = $this->send_frame( $video_id, $bytes );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'This frame isn’t a JPEG image, so it can’t be the video’s poster.', $this->refusal( $response ) );
		$this->assertSame( $poster, Videos::poster_of( $video_id ), 'The poster stays as it was.' );
	}

	/**
	 * What a browser might send that isn't a frame: text, a PNG, a JPEG's first bytes, or only the
	 * frame's time.
	 *
	 * @return array<string, array{string}>
	 */
	public static function not_frames(): array {
		return array(
			'text'            => array( 'Not a picture.' ),
			'a PNG'           => array( (string) base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==' ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- A made-up one-pixel PNG.
			'a JPEG\'s start' => array( substr( Sample_Image::jpeg()->bytes(), 0, 20 ) ),
			'only its time'   => array( '' ),
		);
	}

	public function test_visitors_see_a_catchs_photos_but_not_its_videos_until_their_web_versions_exist(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
			)
		);
		$video_id = $this->add_clip( $catch_id );
		$photo_id = $this->upload_file( $this->catch_photo(), 'photo.jpg', array( 'record' => $catch_id ) )->get_data()['added']['attachment'] ?? 0;
		wp_set_current_user( 0 );

		$photos = $this->section( 'photos-and-videos', $this->request_page( get_permalink( $catch_id ) )['html'] );

		$this->assertStringContainsString( pathinfo( get_attached_file( $photo_id ), PATHINFO_FILENAME ), $photos );
		$this->assertStringNotContainsString( 'clip', $photos, 'Neither the video nor its poster shows.' );
	}

	public function test_visitors_find_no_page_for_a_published_catchs_video_or_its_poster_until_its_web_version_exists(): void {
		$this->needs_ffmpeg();
		// Sites made before WordPress 6.4 still give each file a page of its own.
		update_option( 'wp_attachment_pages_enabled', 1 );
		$this->sign_in_as( 'administrator' );
		$catch_id  = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
			)
		);
		$video_id  = $this->add_clip( $catch_id );
		$poster_id = Videos::poster_of( $video_id );
		$this->assertSame( 200, $this->request_page( get_attachment_link( $video_id ) )['status'], 'The owner should find the video\'s page.' );
		wp_set_current_user( 0 );

		$this->assertSame( 404, $this->request_page( get_attachment_link( $video_id ) )['status'] );
		$this->assertSame( 404, $this->request_page( get_attachment_link( $poster_id ) )['status'] );
	}

	public function test_a_catch_with_only_videos_shows_no_photos_section_yet(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
			)
		);
		$this->add_clip( $catch_id );
		wp_set_current_user( 0 );

		$this->assertStringNotContainsString( 'wp-block-creel-photos-and-videos', $this->request_page( get_permalink( $catch_id ) )['html'] );
	}

	/**
	 * Sends "Use this frame" a frame drawn in the browser and its time, as Fill in does without
	 * ffmpeg.
	 *
	 * @param int    $video_id The video's attachment ID.
	 * @param string $bytes    The frame.
	 * @param float  $time     Where the frame is.
	 */
	private function send_frame( int $video_id, string $bytes, float $time = 1.0 ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', "/creel/v1/videos/{$video_id}/poster" );
		$request->set_query_params( array( 'time' => $time ) );
		$request->set_header( 'Content-Type', 'image/jpeg' );
		$request->set_body( $bytes );

		return rest_do_request( $request );
	}

	/**
	 * Adds a clip to a catch through creel's uploader.
	 *
	 * @param int $catch_id The catch.
	 * @return int The video's attachment ID.
	 */
	private function add_clip( int $catch_id ): int {
		return $this->add_file_to( Sample_Video::clip()->turned( 90 )->bytes(), 'clip.mp4', $catch_id );
	}
}
