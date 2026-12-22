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
use Creel\Videos;
use Creel\Web_Versions;

/**
 * Every video uploaded to the site, through creel's uploader or WordPress's own, has its time and
 * position read from the file as uploaded, then is rewrapped by ffmpeg as an MP4 with only its
 * first video track and first AAC audio track (or else its first) and none of its metadata, its
 * rotation aside, and none of the picture's SEI units where an AVCHD camcorder wrote where it was
 * into them. Without ffmpeg, an MP4 or MOV clip is cleaned in place instead (see Video_Cleaner),
 * stored named .mp4 and played as uploaded behind a placeholder poster; a clip it can't clean is
 * refused, saying why.
 *
 * The clips are made up (see Sample_Video): a test pattern recorded on its side, with a made-up
 * position out at sea, or without ffmpeg its boxes alone. The tests with ffmpeg need it with
 * libx264 on the path; CI's Debian runs set CREEL_TESTS_NEED_FFMPEG so they fail rather than skip
 * without it.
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

	public function test_a_clip_keeps_its_first_aac_sound_track_though_another_comes_first(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'editor' );

		$clip = Sample_Video::sound_tracks( 'ac3', 'aac' )->bytes();
		$this->assertSame( array( 'avc1', 'ac-3', 'mp4a' ), array_column( (array) Video_File::from_bytes( $clip )?->tracks, 'codec' ) );

		$response = $this->upload_to_media_library( $clip, 'clip.mp4' );

		$this->assertSame( 201, $response->get_status(), 'The clip should upload. ' . $this->refusal( $response ) );
		$tracks = Video_File::from_file( get_attached_file( $response->get_data()['id'] ) )?->tracks;
		$this->assertSame( array( 'avc1', 'mp4a' ), array_column( (array) $tracks, 'codec' ), 'Browsers play AAC, as an iPhone\'s Spatial Audio clip has beside its APAC.' );
	}

	public function test_a_clip_with_no_aac_sound_keeps_its_first_sound_track(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'editor' );
		$clip = Sample_Video::sound_tracks( 'ac3', 'mp2' )->bytes();
		$this->assertSame( array( 'avc1', 'ac-3', 'mp4a' ), array_column( (array) Video_File::from_bytes( $clip )?->tracks, 'codec' ), 'MP2 sound is described as mp4a too.' );

		$response = $this->upload_to_media_library( $clip, 'clip.mp4' );

		$this->assertSame( 201, $response->get_status(), 'The clip should upload. ' . $this->refusal( $response ) );
		$tracks = Video_File::from_file( get_attached_file( $response->get_data()['id'] ) )?->tracks;
		$this->assertSame( array( 'avc1', 'ac-3' ), array_column( (array) $tracks, 'codec' ), 'Its web version makes AAC of it.' );
	}

	public function test_a_camcorders_clip_is_stored_without_where_it_wrote_into_the_picture(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'editor' );
		$clip = Sample_Video::camcorder_clip()->bytes();
		$this->assertTrue( Video_File::from_bytes( $clip )?->position_in_picture, 'The sample should hold a camcorder\'s pack.' );

		$response = $this->upload_to_media_library( $clip, '00012.mp4' );

		$this->assertSame( 201, $response->get_status(), 'The clip should upload. ' . $this->refusal( $response ) );
		$file = get_attached_file( $response->get_data()['id'] );
		$this->assertStringNotContainsString( Sample_Video::CAMCORDER_PACK, (string) file_get_contents( $file ), 'The camcorder\'s pack should be gone.' );
		$this->assert_stripped_video( $file );
	}

	public function test_without_ffmpeg_a_clip_is_cleaned_in_place_and_stored_as_an_mp4(): void {
		$this->without_ffmpeg();
		$this->sign_in_as( 'editor' );
		$clip = $this->samsung_clip_bytes();

		$response = $this->upload_to_media_library( $clip, '20260614_073213.mp4' );

		$this->assertSame( 201, $response->get_status(), 'The clip should upload. ' . $this->refusal( $response ) );
		$video_id = $response->get_data()['id'];
		$file     = (string) get_attached_file( $video_id );
		$stored   = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A stored file.
		$this->assertSame( '20260614_073213.mp4', basename( $file ) );
		$this->assertSame( 'video/mp4', get_post_mime_type( $video_id ) );
		foreach ( array( '12.3456', '045.6789', 'GPSLatitude', 'samsung' ) as $left_out ) {
			$this->assertStringNotContainsString( $left_out, $stored, 'The stored clip should hold none of its metadata.' );
		}
		$this->assertFalse( Video_File::from_file( $file )?->holds_position() );
		$this->assertSame( Sample_Video::frames( $clip ), Sample_Video::frames( $stored ), 'Its frames are as uploaded.' );
		$this->assertSame( strlen( $clip ), strlen( $stored ), 'It plays as uploaded: nothing moves.' );
		$facts = Media_Pipeline::facts( $video_id );
		$this->assertEqualsWithDelta( 12.3456, $facts?->position?->latitude, 0.0000001, 'creel keeps where it was made, read before cleaning.' );
		$this->assertSame( '-04:00', $facts?->utc_offset );
		$this->assertSame( hash( 'sha256', $clip ), $facts?->content_hash, 'The hash should be of the clip as uploaded.' );
	}

	public function test_without_ffmpeg_a_clip_plays_as_uploaded_at_once_with_no_job(): void {
		$this->without_ffmpeg();
		$this->sign_in_as( 'editor' );

		$video_id = $this->upload_to_media_library( $this->samsung_clip_bytes(), '20260614_073213.mp4' )->get_data()['id'] ?? 0;

		$this->assertSame( Web_Versions::PLAYED_AS_UPLOADED, Web_Versions::status( $video_id ) );
		$this->assertTrue( Web_Versions::is_ready( $video_id ), 'Visitors see it as they see a ready web version.' );
		$this->assertFalse( Web_Versions::holds_back( $video_id ) );
		$this->assertFalse( wp_next_scheduled( Web_Versions::JOB ), 'No web version is made.' );
		$this->assertSame( '', Web_Versions::kept_original( $video_id ), 'No original is kept.' );
	}

	public function test_without_ffmpeg_a_clip_gets_a_copy_of_creels_placeholder_as_its_poster(): void {
		$this->without_ffmpeg();
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create( array() );

		$video_id = $this->upload_file( $this->samsung_clip_bytes(), '20260614_073213.mp4', array( 'record' => $catch_id ) )->get_data()['added']['attachment'] ?? 0;

		$poster_id = Videos::poster_of( $video_id );
		$this->assertGreaterThan( 0, $poster_id, 'The video should have a poster.' );
		$this->assertSame( 'image/jpeg', get_post_mime_type( $poster_id ) );
		$this->assertSame( '20260614_073213-poster.jpg', basename( get_attached_file( $poster_id ) ) );
		$this->assertFileEquals( CREEL_DIR . Videos::PLACEHOLDER_POSTER, get_attached_file( $poster_id ), 'It\'s a copy of creel\'s placeholder.' );
		$this->assertSame( $poster_id, get_post_thumbnail_id( $catch_id ), 'A catch with only that video takes it as its cover.' );

		wp_delete_attachment( $video_id, true );
		$this->assertFileExists( CREEL_DIR . Videos::PLACEHOLDER_POSTER, 'Deleting the copy leaves creel\'s own.' );
		$this->assertSame( array(), $this->files_in_uploads() );
	}

	public function test_without_ffmpeg_creels_uploader_is_told_to_take_a_clips_poster_at_1_second(): void {
		$this->without_ffmpeg();
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create( array() );

		$added = $this->upload_file( $this->samsung_clip_bytes(), '20260614_073213.mp4', array( 'record' => $catch_id ) )->get_data()['added'] ?? array();

		$this->assertSame( 1.0, $added['poster_at'] ?? null, 'The browser takes the frame Videos::POSTER_AT.' );
		$this->assertSame( Videos::poster_url( $added['attachment'] ?? 0 ), $added['poster'] ?? null, 'The placeholder stands in meanwhile.' );
	}

	public function test_without_ffmpeg_an_iphone_mov_is_stored_named_mp4_and_served_as_mp4(): void {
		$this->without_ffmpeg();
		$this->sign_in_as( 'editor' );
		$clip = Sample_Video::skeleton( 'hvc1', 'mp4a', 'qt' )->recorded_until( '2026-06-14T11:32:12Z' )->as_iphone( '2026-06-14T07:32:10-0400' )->bytes();

		$response = $this->upload_to_media_library( $clip, 'IMG_0001.MOV' );

		$this->assertSame( 201, $response->get_status(), 'The clip should upload. ' . $this->refusal( $response ) );
		$video_id = $response->get_data()['id'];
		$this->assertSame( 'IMG_0001.mp4', basename( get_attached_file( $video_id ) ) );
		$this->assertSame( 'video/mp4', get_post_mime_type( $video_id ) );
		$this->assertStringEndsWith( '/IMG_0001.mp4', (string) wp_get_attachment_url( $video_id ) );
		$this->assertSame( '2026-06-14 07:32:10.00', Media_Pipeline::facts( $video_id )?->capture_moment );
		$this->assertFalse( Video_File::from_file( get_attached_file( $video_id ) )?->holds_position() );
	}

	public function test_without_ffmpeg_a_clip_with_extra_tracks_and_hidden_positions_is_taken_with_its_picture_and_sound(): void {
		$this->without_ffmpeg();
		$this->sign_in_as( 'editor' );
		$clip = Sample_Video::skeleton( 'hvc1', 'mp4a', 'qt' )
			->as_iphone( '2026-06-14T07:32:10-0400' )
			->with_track( 'soun', 'apac', Sample_Video::frame( 'apac' ) )
			->with_apple_metadata_track()
			->with_gopro_telemetry()
			->with_dji_track()
			->with_free_space()
			->with_dashcam_gps()
			->bytes();

		$response = $this->upload_to_media_library( $clip, 'IMG_0002.MOV' );

		$this->assertSame( 201, $response->get_status(), 'The clip should upload. ' . $this->refusal( $response ) );
		$file   = (string) get_attached_file( $response->get_data()['id'] );
		$stored = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A stored file.
		foreach ( Sample_Video::position_forms() as $what => $position ) {
			$this->assertStringNotContainsString( $position, $stored, "The stored clip should say nothing of where it was made ({$what})." );
		}
		$this->assertSame( array( 'hvc1', 'mp4a' ), array_column( (array) Video_File::from_file( $file )?->tracks, 'codec' ), 'Only its picture and its AAC sound are kept.' );
		foreach ( array( 'vide', 'soun' ) as $kept ) {
			$this->assertSame( strpos( $clip, Sample_Video::frame( $kept ) ), strpos( $stored, Sample_Video::frame( $kept ) ), "Its {$kept} frame plays as uploaded." );
		}
		$this->assertStringNotContainsString( Sample_Video::frame( 'apac' ), $stored );
	}

	public function test_without_ffmpeg_a_clip_whose_sound_browsers_cant_play_is_taken_silent(): void {
		$this->without_ffmpeg();
		$this->sign_in_as( 'editor' );

		$response = $this->upload_to_media_library( Sample_Video::skeleton( 'avc1', 'lpcm', 'qt' )->at()->bytes(), 'clip.mov' );

		$this->assertSame( 201, $response->get_status(), 'The clip should upload. ' . $this->refusal( $response ) );
		$file = (string) get_attached_file( $response->get_data()['id'] );
		$this->assertSame( array( 'vide' ), array_column( (array) Video_File::from_file( $file )?->tracks, 'kind' ), 'Its sound is left out.' );
		$this->assertStringNotContainsString( Sample_Video::frame( 'soun' ), (string) file_get_contents( $file ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A stored file.
	}

	public function test_without_ffmpeg_creels_uploader_takes_mp4_and_mov_clips(): void {
		$this->without_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$catch_id = Catches::create( array() );

		$response = $this->upload_file( $this->samsung_clip_bytes(), '20260614_073213.mp4', array( 'record' => $catch_id ) );

		$this->assertSame( 200, $response->get_status(), 'The clip should upload. ' . $this->refusal( $response ) );
		$video_id = $response->get_data()['added']['attachment'];
		$this->assertSame( array( $video_id ), Catches::get( $catch_id )->media );
		$this->assertSame( Web_Versions::PLAYED_AS_UPLOADED, $response->get_data()['added']['web_version'] ?? '' );
		$this->assertEqualsWithDelta( 12.3456, Catches::position( $catch_id )?->latitude, 0.0000001, 'It fills its catch\'s position.' );
		$this->assertContains( 'video/quicktime', Creel\Uploads::types() );
	}

	/**
	 * Clips a site without ffmpeg refuses, and what each refusal says.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function refused_without_ffmpeg(): array {
		$not_mp4    = 'This video wasn’t uploaded: without ffmpeg on the server, creel takes only MP4 and MOV clips, as phones, GoPros and drones record.';
		$unchecked  = 'This video wasn’t uploaded: creel couldn’t check every part of it, so it can’t be sure where it was filmed is gone. Saving it again from your phone or camera app may help.';
		$cant_play  = 'This video wasn’t uploaded: browsers can’t play its picture. Export it from your phone or camera app as H.264, then upload it again.';
		$camcorder  = 'This video wasn’t uploaded: its camera writes where it was filmed into the picture itself, which creel can’t remove.';
		$webm       = "\x1A\x45\xDF\xA3" . str_repeat( "\0", 60 );
		$with_trail = Sample_Video::skeleton( 'avc1', 'mp4a' )->at()->bytes() . 'a made-up camera\'s trailer';
		// A telemetry track whose sample tables say its frame is in the file's type box.
		$astray = Sample_Video::skeleton( 'avc1', 'mp4a' )->at()->with_track_said_at( 'meta', 'gpmd', 0, 16 )->bytes();

		return array(
			'a WebM clip'                 => array( $webm, 'clip.webm', $not_mp4 ),
			'an AVI clip named as an MP4' => array( "RIFF\0\0\0\0AVI LIST" . str_repeat( "\0", 60 ), 'clip.mp4', $not_mp4 ),
			'a clip with a trailer'       => array( $with_trail, '20260614_073213.mp4', $unchecked ),
			'a fragmented clip'           => array( Sample_Video::skeleton()->at()->with_box( 'moof', '' )->bytes(), 'clip.mp4', $unchecked ),
			'a clip with tables astray'   => array( $astray, 'clip.mov', $unchecked ),
			'an MPEG-4 Part 2 clip'       => array( Sample_Video::skeleton( 'mp4v', 'mp4a' )->at()->bytes(), 'clip.mp4', $cant_play ),
			'a ProRes clip'               => array( Sample_Video::skeleton( 'apcn', '', 'qt' )->bytes(), 'clip.mov', $cant_play ),
			'an AVCHD camcorder\'s clip'  => array( Sample_Video::skeleton( 'avc1', 'mp4a', 'isom', Sample_Video::camcorder_frame() )->bytes(), '00012.mp4', $camcorder ),
		);
	}

	/**
	 * Each refusal says why, wherever the clip's uploaded, and nothing is stored.
	 *
	 * @dataProvider refused_without_ffmpeg
	 *
	 * @param string $clip The clip's bytes.
	 * @param string $name Its name.
	 * @param string $why  What the refusal says.
	 */
	public function test_without_ffmpeg_a_clip_creel_cant_clean_is_refused_saying_why( string $clip, string $name, string $why ): void {
		$this->without_ffmpeg();
		$this->sign_in_as( 'administrator' );

		$to_media_library = $this->upload_to_media_library( $clip, $name );

		$this->assertSame( $why, $this->refusal( $to_media_library ) );
		$this->assertSame( array(), $this->files_in_uploads(), 'No video should be stored.' );
	}

	public function test_without_ffmpeg_creels_uploader_says_why_it_refuses_a_clip(): void {
		$this->without_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$catch_id = Catches::create( array() );
		$trailer  = Sample_Video::skeleton( 'avc1', 'mp4a' )->at()->bytes() . 'a made-up camera\'s trailer';

		$with_trailer = $this->upload_file( $trailer, '20260614_073213.mp4', array( 'record' => $catch_id ) );
		$webm         = $this->start_upload( "\x1A\x45\xDF\xA3" . str_repeat( "\0", 60 ), 'clip.webm', array( 'record' => $catch_id ) );

		$this->assertStringStartsWith( 'This video wasn’t uploaded: creel couldn’t check every part of it', $this->refusal( $with_trailer ) );
		$this->assertSame( 'This video wasn’t uploaded: without ffmpeg on the server, creel takes only MP4 and MOV clips, as phones, GoPros and drones record.', $this->refusal( $webm ), 'creel\'s uploader refuses it before it starts.' );
		$this->assertSame( 415, $webm->get_status() );
		$this->assertSame( array(), Catches::get( $catch_id )->media );
		$this->assertSame( array(), $this->files_in_uploads() );
	}

	/**
	 * Clips a site without ffmpeg takes, and the notices creel's uploader shows by each.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string[]}>
	 */
	public static function noticed_without_ffmpeg(): array {
		$hevc   = 'Some browsers, such as Edge on Windows without a paid extension, can’t play this clip. To record clips every browser plays, set your iPhone’s Camera › Formats to Most Compatible.';
		$silent = 'This clip’s sound is in a form browsers can’t play, so creel left it out.';

		return array(
			'an H.264 clip with AAC sound' => array( 'avc1', 'mp4a', array() ),
			'an H.264 clip with no sound'  => array( 'avc1', '', array() ),
			'an HEVC clip'                 => array( 'hvc1', 'mp4a', array( $hevc ) ),
			'an HEVC clip, as hev1'        => array( 'hev1', '', array( $hevc ) ),
			'a clip with PCM sound'        => array( 'avc1', 'lpcm', array( $silent ) ),
			'an HEVC clip with PCM sound'  => array( 'hvc1', 'lpcm', array( $hevc, $silent ) ),
		);
	}

	/**
	 * The notices come with the uploads route's answer for the finished clip, which is still taken.
	 *
	 * @dataProvider noticed_without_ffmpeg
	 *
	 * @param string   $picture The clip's picture codec.
	 * @param string   $sound   Its sound's, or '' for none.
	 * @param string[] $notices What creel's uploader is told.
	 */
	public function test_without_ffmpeg_creels_uploader_is_told_of_a_clips_hevc_picture_and_sound_left_out( string $picture, string $sound, array $notices ): void {
		$this->without_ffmpeg();
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create( array() );

		$response = $this->upload_file( Sample_Video::skeleton( $picture, $sound, 'qt' )->as_iphone( '2026-06-14T07:32:10-0400' )->bytes(), 'IMG_0003.MOV', array( 'record' => $catch_id ) );

		$this->assertSame( 200, $response->get_status(), 'The clip should upload. ' . $this->refusal( $response ) );
		$this->assertSame( $notices, $response->get_data()['added']['notices'] ?? null );
		$this->assertSame( array( $response->get_data()['added']['attachment'] ), Catches::get( $catch_id )->media, 'A notice doesn\'t stop the upload.' );
	}

	public function test_without_ffmpeg_the_media_library_shows_no_notices(): void {
		$this->without_ffmpeg();
		$this->sign_in_as( 'editor' );

		$response = $this->upload_to_media_library( Sample_Video::skeleton( 'hvc1', 'lpcm', 'qt' )->as_iphone( '2026-06-14T07:32:10-0400' )->bytes(), 'IMG_0003.MOV' );

		$this->assertSame( 201, $response->get_status(), 'The clip should upload. ' . $this->refusal( $response ) );
		$answer = (string) wp_json_encode( $response->get_data() );
		$this->assertStringNotContainsString( 'Some browsers', $answer, 'The Media Library shows only refusals.' );
		$this->assertStringNotContainsString( 'creel left it out', $answer );
	}

	public function test_with_ffmpeg_creels_uploader_is_told_of_no_notices(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create( array() );
		// HEVC with AC-3 sound: ffmpeg keeps that sound, and the web version plays everywhere.
		$clip = Sample_Video::encoded( video: 'libx265', audio: 'ac3' )->bytes();

		$response = $this->upload_file( $clip, 'clip.mp4', array( 'record' => $catch_id ) );

		$this->assertSame( 200, $response->get_status(), 'The clip should upload. ' . $this->refusal( $response ) );
		$this->assertSame( array(), $response->get_data()['added']['notices'] ?? null );
	}

	public function test_without_ffmpeg_a_clip_over_the_size_limit_is_refused_as_with_it(): void {
		$this->without_ffmpeg();
		$this->sign_in_as( 'administrator' );
		update_option( 'creel_settings', Creel\Settings::to_save( array( 'video_size_limit' => '1' ) ) );
		$big = $this->samsung_clip_bytes() . str_repeat( "\0", 1000000 );

		$with_creel       = $this->start_upload( $big, '20260614_073213.mp4', array( 'record' => Catches::create( array() ) ) );
		$to_media_library = $this->upload_to_media_library( $big, '20260614_073213.mp4' );

		$this->assertSame( 'This clip is 2 MB. creel takes clips up to 1 MB: trim it on your phone, then upload it again.', $this->refusal( $with_creel ) );
		$this->assertSame( 'This clip is 2 MB. creel takes clips up to 1 MB: trim it on your phone, then upload it again.', $this->refusal( $to_media_library ) );
	}

	public function test_without_ffmpeg_a_video_sent_as_bits_is_refused_saying_to_upload_it_in_the_media_library(): void {
		$this->without_ffmpeg();

		$upload = wp_upload_bits( '20260614_073213.mp4', null, $this->samsung_clip_bytes() );

		$this->assertSame( 'This video wasn’t uploaded: creel removes where a video was made before storing it, and can’t for videos sent this way. Upload it in the Media Library instead.', $upload['error'] );
		$this->assertSame( array(), $this->files_in_uploads() );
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

		$response = $this->upload_to_media_library( Sample_Video::skeleton( 'mp4v' )->at()->bytes(), 'clip.pdf' );

		$this->assertStringStartsWith( 'This video wasn’t uploaded: browsers can’t play its picture.', $this->refusal( $response ) );
	}

	public function test_videos_already_stored_keep_working_without_ffmpeg(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$catch_id = Catches::create( array() );
		$video_id = $this->upload_file( $this->samsung_clip()->bytes(), '20260614_073213.mp4', array( 'record' => $catch_id ) )->get_data()['added']['attachment'] ?? 0;

		$this->without_ffmpeg();
		$files = $this->read_catch( $catch_id )['files'];

		$this->assertFileExists( get_attached_file( $video_id ) );
		$this->assertSame( array( $video_id ), Catches::get( $catch_id )->media );
		$this->assertSame( get_post_thumbnail_id( $video_id ), get_post_thumbnail_id( $catch_id ), 'The cover stays the video\'s poster.' );
		$this->assertSame( wp_get_attachment_url( $video_id ), $files[0]['url'], 'The editor still shows it.' );
	}

	public function test_with_ffmpeg_site_health_says_creel_runs_it_on_every_video(): void {
		$this->needs_ffmpeg();

		$ready = $this->site_health( 'creel_videos' );

		$this->assertSame( 'Video: ready (ffmpeg found)', $ready['label'] );
		$this->assertSame( 'good', $ready['status'] );
		$this->assertStringContainsString( Creel\Ffmpeg::path(), $ready['description'], 'It names the ffmpeg creel runs.' );
	}

	public function test_without_ffmpeg_site_health_recommends_it_saying_how_clips_are_played_as_uploaded(): void {
		$this->without_ffmpeg();

		$played = $this->site_health( 'creel_videos' );

		$this->assertSame( 'Videos: played as uploaded (no ffmpeg)', $played['label'] );
		$this->assertSame( 'recommended', $played['status'], 'It\'s a recommended improvement.' );
		$this->assertSame(
			array(
				'creel removes where each video was filmed, then plays it as uploaded. Clips are bigger than the web versions creel makes with ffmpeg, and an iPhone’s HEVC clips don’t play in some browsers on Windows. creel refuses clips it can’t check, in formats browsers can’t play, or over the size limit (Settings › creel › Videos): GoPro and drone clips are often too big.',
				'With ffmpeg with libx264 on the server (on Debian, the ffmpeg package, or named in wp-config.php with CREEL_FFMPEG), creel makes a smaller web version of each clip that plays in every browser.',
			),
			$this->paragraphs( $played['description'] )
		);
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

		update_option( 'creel_settings', Creel\Settings::to_save( array( 'video_size_limit' => '1' ) ) );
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
	 * A Samsung clip's bytes, even where there's no ffmpeg to encode one: its boxes alone, with a
	 * made-up frame for each track, saying where in each place the cleaner covers.
	 */
	private function samsung_clip_bytes(): string {
		return Sample_Video::skeleton( 'avc1', 'mp4a' )->recorded_until( '2026-06-14T11:32:15Z' )->at()->as_samsung( '-0400' )->with_xmp()->with_uuid()->bytes();
	}

	/**
	 * The paragraphs of some HTML, as a person reads them.
	 *
	 * @param string $html The HTML.
	 * @return string[] Each paragraph's text.
	 */
	private function paragraphs( string $html ): array {
		preg_match_all( '#<p\b[^>]*>(.*?)</p>#s', $html, $found );

		return array_map( static fn( string $inside ): string => trim( html_entity_decode( wp_strip_all_tags( $inside ), ENT_QUOTES ) ), $found[1] );
	}
}
