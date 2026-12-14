<?php
/**
 * Tests for video uploads.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Media_Pipeline;
use Creel\Video_File;

/**
 * Every video uploaded to the site, through creel's uploader or WordPress's own, has its time and
 * position read from the file as uploaded, then is rewrapped by ffmpeg as an MP4 with only its
 * first video and audio tracks and none of its metadata, its rotation aside. Without ffmpeg,
 * videos are refused.
 *
 * The clips are made up (see Sample_Video): a test pattern recorded on its side, with a made-up
 * position out at sea. The tests need ffmpeg with libx264 on the path; CI's Debian runs set
 * CREEL_TESTS_NEED_FFMPEG so they fail rather than skip without it.
 */
final class Video_Upload_Test extends Journal_Test_Case {

	public function test_a_phone_clip_is_stored_as_an_mp4_holding_none_of_its_metadata(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'editor' );

		$response = $this->upload_to_media_library( $this->samsung_clip()->bytes(), '20260614_073213.mp4' );

		$this->assertSame( 201, $response->get_status(), 'The clip should upload. ' . $this->refusal( $response ) );
		$video_id = $response->get_data()['id'];
		$this->assertSame( 'video/mp4', get_post_mime_type( $video_id ) );
		$this->assert_stripped_video( get_attached_file( $video_id ) );
	}

	public function test_a_clip_uploaded_with_creels_uploader_fills_its_catchs_empty_fields(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$catch_id = Catches::create( array() );

		$response = $this->upload_file( $this->samsung_clip()->bytes(), '20260614_073213.mp4', array( 'record' => $catch_id ), 10000 );

		$this->assertSame( 200, $response->get_status(), 'The clip should upload. ' . $this->refusal( $response ) );
		$added    = $response->get_data()['added'];
		$video_id = $added['attachment'];
		$this->assertSame( $catch_id, wp_get_post_parent_id( $video_id ) );
		$this->assertSame( array( $video_id ), Catches::get( $catch_id )->media, 'The video should join the catch\'s media.' );
		$fields = Catches::get( $catch_id );
		$this->assertSame( '2026-06-14', $fields->local_date );
		$this->assertSame( '07:32', $fields->local_time, 'Recording started two seconds before it ended at 11:32:15 UTC, at -04:00.' );
		$this->assertSame( '-04:00', $fields->utc_offset );
		$this->assertEqualsWithDelta( 12.3456, Catches::position( $catch_id )?->latitude, 0.0000001 );
		$this->assertSame( '07:32', $added['filled']['local_time'] ?? null );
		$this->assert_stripped_video( get_attached_file( $video_id ) );
	}

	public function test_creel_keeps_when_and_where_the_clip_was_made(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'editor' );
		$clip = $this->samsung_clip()->bytes();

		$response = $this->upload_to_media_library( $clip, '20260614_073213.mp4' );

		$facts = Media_Pipeline::facts( $response->get_data()['id'] ?? 0 );
		$this->assertNotNull( $facts, 'The clip should upload. ' . $this->refusal( $response ) );
		$this->assertSame( '2026-06-14 07:32:13.00', $facts->capture_moment );
		$this->assertSame( '-04:00', $facts->utc_offset );
		$this->assertEqualsWithDelta( -45.6789, $facts->position?->longitude, 0.0000001 );
		$this->assertSame( hash( 'sha256', $clip ), $facts->content_hash, 'The hash should be of the clip as uploaded.' );
	}

	public function test_an_iphone_mov_is_stored_as_an_mp4_dated_by_its_local_creation_date(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'editor' );
		$clip = Sample_Video::clip()->recorded_until( '2026-06-14T11:32:12Z' )->as_iphone( '2026-06-14T07:32:10-0400' )->turned( 90 );

		$response = $this->upload_to_media_library( $clip->bytes(), 'IMG_0001.MOV' );

		$this->assertSame( 201, $response->get_status(), 'The clip should upload. ' . $this->refusal( $response ) );
		$video_id = $response->get_data()['id'];
		$this->assertSame( 'IMG_0001.mp4', basename( get_attached_file( $video_id ) ) );
		$this->assertSame( 'video/mp4', get_post_mime_type( $video_id ) );
		$this->assertSame( '2026-06-14 07:32:10.00', Media_Pipeline::facts( $video_id )?->capture_moment );
		$this->assertSame( '-04:00', Media_Pipeline::facts( $video_id )?->utc_offset );
		$this->assert_stripped_video( get_attached_file( $video_id ) );
	}

	public function test_a_clip_gets_an_upright_poster_from_its_frame_at_1_second(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'editor' );

		$response = $this->upload_to_media_library( $this->samsung_clip()->bytes(), '20260614_073213.mp4' );

		$video_id  = $response->get_data()['id'] ?? 0;
		$poster_id = (int) get_post_thumbnail_id( $video_id );
		$this->assertGreaterThan( 0, $poster_id, 'The video should have a poster. ' . $this->refusal( $response ) );
		$this->assertSame( 'image/jpeg', get_post_mime_type( $poster_id ) );
		$this->assertSame( $video_id, wp_get_post_parent_id( $poster_id ), 'The poster belongs to its video.' );
		$this->assertSame( '20260614_073213-poster.jpg', basename( get_attached_file( $poster_id ) ) );
		list( $width, $height ) = (array) getimagesize( get_attached_file( $poster_id ) );
		$this->assertSame( array( 90, 160 ), array( $width, $height ), 'The clip was recorded on its side, held upright, so its poster stands up.' );
		foreach ( $this->stored_files( $poster_id ) as $file ) {
			$this->assert_no_metadata( $file );
		}
	}

	public function test_a_catch_with_only_videos_has_its_first_videos_poster_as_its_cover(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create( array() );

		$first  = $this->upload_file( $this->samsung_clip()->bytes(), '20260614_073213.mp4', array( 'record' => $catch_id ) )->get_data()['added']['attachment'] ?? 0;
		$second = $this->upload_file( Sample_Video::clip()->recorded_until( '2026-06-14T11:40:00Z' )->bytes(), '20260614_074000.mp4', array( 'record' => $catch_id ) )->get_data()['added']['attachment'] ?? 0;

		$this->assertSame( array( $first, $second ), Catches::get( $catch_id )->media );
		$this->assertSame( get_post_thumbnail_id( $first ), get_post_thumbnail_id( $catch_id ) );
	}

	public function test_a_catchs_cover_is_its_first_photo_even_after_a_video(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create( array() );

		$video = $this->upload_file( $this->samsung_clip()->bytes(), '20260614_073213.mp4', array( 'record' => $catch_id ) )->get_data()['added']['attachment'] ?? 0;
		$photo = $this->upload_file( $this->catch_photo(), 'photo.jpg', array( 'record' => $catch_id ) )->get_data()['added']['attachment'] ?? 0;

		$this->assertSame( array( $video, $photo ), Catches::get( $catch_id )->media, 'Videos sit in the catch\'s media order.' );
		$this->assertSame( $photo, get_post_thumbnail_id( $catch_id ), 'The cover skips videos for the first photo.' );

		wp_delete_attachment( $photo, true );

		$this->assertSame( get_post_thumbnail_id( $video ), get_post_thumbnail_id( $catch_id ), 'Without photos, the video\'s poster is the cover.' );
	}

	public function test_a_photo_taken_as_a_clip_started_isnt_taken_for_a_copy_of_it(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create( array() );
		$video    = $this->upload_file( $this->samsung_clip()->bytes(), '20260614_073213.mp4', array( 'record' => $catch_id ) )->get_data()['added']['attachment'] ?? 0;
		$photo    = Sample_Image::jpeg()->taken( '2026:06:14 07:32:13', '00', '-04:00' )->bytes();

		$added = $this->upload_file( $photo, 'photo.jpg', array( 'record' => $catch_id ) )->get_data()['added'] ?? array();

		$this->assertFalse( $added['duplicate'] ?? true, 'A photo and a clip started in the same moment are two files.' );
		$this->assertSame( array( $video, $added['attachment'] ), Catches::get( $catch_id )->media );
	}

	public function test_without_ffmpeg_every_video_upload_is_refused_saying_why(): void {
		$this->without_ffmpeg();
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create( array() );
		$why      = 'Videos need ffmpeg on the server, so creel can remove their location.';

		$to_media_library = $this->upload_to_media_library( $this->samsung_clip_bytes(), '20260614_073213.mp4' );
		$with_creel       = $this->start_upload( $this->samsung_clip_bytes(), '20260614_073213.mp4', array( 'record' => $catch_id ) );
		$as_bits          = wp_upload_bits( '20260614_073213.mp4', null, $this->samsung_clip_bytes() );
		$renamed          = $this->upload_to_media_library( $this->samsung_clip_bytes(), 'clip.avi' );
		$webm_with_creel  = $this->start_upload( $this->samsung_clip_bytes(), 'clip.webm', array( 'record' => $catch_id ) );

		$this->assertSame( $why, $this->refusal( $to_media_library ) );
		$this->assertSame( $why, $this->refusal( $with_creel ), 'creel\'s uploader refuses it before it starts.' );
		$this->assertSame( 415, $with_creel->get_status() );
		$this->assertSame( $why, $as_bits['error'] );
		$this->assertSame( $why, $this->refusal( $renamed ), 'Any kind of video is refused.' );
		$this->assertSame( $why, $this->refusal( $webm_with_creel ), 'Any kind of video is refused by creel\'s uploader too.' );
		$this->assertSame( array(), $this->files_in_uploads(), 'No video should be stored.' );
	}

	public function test_a_video_named_as_something_else_is_still_taken_for_a_video(): void {
		$this->without_ffmpeg();
		$this->sign_in_as( 'editor' );
		// WordPress lets a file through by its name when PHP can't tell what it holds.
		add_filter(
			'wp_check_filetype_and_ext',
			static fn(): array => array(
				'ext'             => 'pdf',
				'type'            => 'application/pdf',
				'proper_filename' => false,
			)
		);

		$response = $this->upload_to_media_library( $this->samsung_clip_bytes(), 'clip.pdf' );

		$this->assertSame( 'Videos need ffmpeg on the server, so creel can remove their location.', $this->refusal( $response ) );
	}

	public function test_videos_already_stored_keep_working_without_ffmpeg(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$catch_id = Catches::create( array() );
		$video_id = $this->upload_file( $this->samsung_clip()->bytes(), '20260614_073213.mp4', array( 'record' => $catch_id ) )->get_data()['added']['attachment'] ?? 0;

		$this->without_ffmpeg();
		$boxes = $this->catch_edit_screen_boxes( $catch_id );

		$this->assertFileExists( get_attached_file( $video_id ) );
		$this->assertSame( array( $video_id ), Catches::get( $catch_id )->media );
		$this->assertSame( get_post_thumbnail_id( $video_id ), get_post_thumbnail_id( $catch_id ), 'The cover stays the video\'s poster.' );
		$this->assertStringContainsString( wp_get_attachment_url( $video_id ), $boxes, 'The Photos & videos box still shows it.' );
	}

	public function test_site_health_says_whether_creel_has_ffmpeg_for_videos(): void {
		$this->needs_ffmpeg();

		$ready = $this->site_health( 'creel_videos' );
		$this->without_ffmpeg();
		$off = $this->site_health( 'creel_videos' );

		$this->assertSame( 'Video: ready (ffmpeg found)', $ready['label'] );
		$this->assertSame( 'good', $ready['status'] );
		$this->assertSame( 'Video: off (no ffmpeg)', $off['label'] );
		$this->assertSame( 'recommended', $off['status'] );
		$this->assertStringContainsString( 'CREEL_FFMPEG', $off['description'], 'It should say how to give creel ffmpeg.' );
	}

	public function test_a_clip_over_the_size_limit_is_refused_before_it_starts(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create( array() );

		$response = $this->rest(
			'POST',
			'/creel/v1/uploads',
			array(
				'name'   => '20260614_073213.mp4',
				'size'   => 611234567,
				'type'   => 'video/mp4',
				'record' => $catch_id,
			)
		);

		$this->assertSame( 413, $response->get_status() );
		$this->assertSame( 'This clip is 612 MB. creel takes clips up to 500 MB: trim it on your phone, then upload it again.', $this->refusal( $response ) );
	}

	public function test_the_size_limit_is_set_in_creels_videos_settings(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$catch_id = Catches::create( array() );

		update_option( 'creel_settings', Creel\Settings::sanitize( array( 'video_size_limit' => '1' ) ) );
		$response = $this->start_upload( $this->samsung_clip()->bytes() . str_repeat( "\0", 1000000 ), '20260614_073213.mp4', array( 'record' => $catch_id ) );

		$this->assertSame( 1, Creel\Settings::video_size_limit() );
		$this->assertSame( 'This clip is 2 MB. creel takes clips up to 1 MB: trim it on your phone, then upload it again.', $this->refusal( $response ) );
	}

	public function test_a_video_sent_as_bits_is_refused_saying_to_upload_it_in_the_media_library(): void {
		$this->needs_ffmpeg();

		$upload = wp_upload_bits( '20260614_073213.mp4', null, $this->samsung_clip()->bytes() );

		$this->assertStringContainsString( 'Upload it in the Media Library instead.', (string) $upload['error'] );
		$this->assertSame( array(), $this->files_in_uploads() );
	}

	public function test_deleting_a_video_deletes_its_poster(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'editor' );
		$catch_id  = Catches::create( array() );
		$video_id  = $this->upload_file( $this->samsung_clip()->bytes(), '20260614_073213.mp4', array( 'record' => $catch_id ) )->get_data()['added']['attachment'] ?? 0;
		$poster_id = (int) get_post_thumbnail_id( $video_id );

		wp_delete_attachment( $video_id, true );

		$this->assertNull( get_post( $poster_id ), 'The poster goes with its video.' );
		$this->assertSame( array(), $this->files_in_uploads() );
		$this->assertSame( 0, (int) get_post_thumbnail_id( $catch_id ), 'The catch has no cover left.' );
	}

	public function test_a_poster_is_as_unseen_as_its_video_when_the_catch_goes_to_the_trash(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'editor' );
		$catch_id  = $this->publish_catch(
			array(
				'species'    => 'Smallmouth Bass',
				'local_date' => '2026-06-14',
			)
		);
		$video_id  = $this->upload_file( $this->samsung_clip()->bytes(), '20260614_073213.mp4', array( 'record' => $catch_id ) )->get_data()['added']['attachment'] ?? 0;
		$poster_id = (int) get_post_thumbnail_id( $video_id );
		$this->assertSame( 'private', get_post_status( $poster_id ), 'Visitors don\'t see a video or its poster until its web version exists.' );

		wp_trash_post( $catch_id );

		$this->assertSame( 'trash', get_post_status( $video_id ) );
		$this->assertSame( 'trash', get_post_status( $poster_id ) );
	}

	public function test_videos_on_the_site_before_creel_are_left_alone(): void {
		$this->needs_ffmpeg();
		$uploads = wp_upload_dir();
		wp_mkdir_p( $uploads['path'] );
		$file = $this->samsung_clip()->save_in( $uploads['path'], 'before-creel.mp4' );
		$held = (string) file_get_contents( $file );

		$video_id = wp_insert_attachment( array( 'post_mime_type' => 'video/mp4' ), $file );

		$this->assertSame( $held, (string) file_get_contents( $file ), 'The file isn\'t touched.' );
		$this->assertSame( 0, (int) get_post_thumbnail_id( $video_id ), 'No poster is made for it.' );
		$this->assertNull( Media_Pipeline::facts( $video_id ) );
	}

	/**
	 * Checks that a stored video holds nothing of where or when it was made, nor the phone's
	 * metadata, and only one video and one audio track.
	 *
	 * @param string $file The video's path.
	 */
	private function assert_stripped_video( string $file ): void {
		$name  = basename( $file );
		$bytes = (string) file_get_contents( $file );
		foreach ( array( '12.3456', '045.6789', 'Made-up', 'samsung', 'com.android', 'com.apple' ) as $left_out ) {
			$this->assertStringNotContainsString( $left_out, $bytes, "{$name} should hold none of the clip's metadata." );
		}
		$video = Video_File::from_file( $file );
		$this->assertNotNull( $video, "{$name} should be an MP4." );
		$this->assertFalse( $video->holds_position(), "{$name} should say nothing of where it was made." );
		$this->assertNull( $video->recorded_until, "{$name} should say nothing of when it was made." );
		$this->assertSame( array( 'Video', 'Audio' ), $this->tracks( $file ), "{$name} should keep only the first video and audio tracks." );
	}

	/**
	 * The kinds of a video's tracks, as ffmpeg reads them.
	 *
	 * @param string $file The video's path.
	 * @return string[] Such as Video, Audio, Subtitle.
	 */
	private function tracks( string $file ): array {
		$process = proc_open( array( 'ffmpeg', '-hide_banner', '-i', $file ), array( array( 'pipe', 'r' ), array( 'pipe', 'w' ), array( 'pipe', 'w' ) ), $pipes ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open -- ffmpeg reads the stored video, as a check apart from creel's own reader.
		fclose( $pipes[0] );
		stream_get_contents( $pipes[1] );
		$said = (string) stream_get_contents( $pipes[2] );
		fclose( $pipes[1] );
		fclose( $pipes[2] );
		proc_close( $process );
		preg_match_all( '/Stream #\d+:\d+\S*: (\w+):/', $said, $tracks );

		return $tracks[1];
	}

	/**
	 * A clip as a Samsung phone records it held upright: when it ended, where, its UTC offset and
	 * its rotation.
	 */
	private function samsung_clip(): Sample_Video {
		return Sample_Video::clip()->recorded_until( '2026-06-14T11:32:15Z' )->at()->as_samsung( '-0400' )->turned( 90 );
	}

	/**
	 * A Samsung clip's bytes, even where there's no ffmpeg to encode one: its boxes alone, which
	 * are all creel looks at before refusing it.
	 */
	private function samsung_clip_bytes(): string {
		return Sample_Video::skeleton()->recorded_until( '2026-06-14T11:32:15Z' )->at()->as_samsung( '-0400' )->bytes();
	}
}
