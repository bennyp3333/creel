<?php
/**
 * Tests for videos' web versions.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Ffmpeg;
use Creel\Video_File;
use Creel\Video_Format;
use Creel\Web_Versions;

/**
 * Each video creel stores gets a web version that plays in every browser over a home connection:
 * an H.264 and AAC MP4, at most 1080p at about 6 Mbit/s (or 720p at about 3 Mbit/s, as a setting),
 * at 30 frames a second at most and in normal range. A background job makes it, never the page
 * load, and it replaces the upload. A clip already within those limits is kept as it is.
 *
 * The clips are made up (see Sample_Video): test patterns. The tests need ffmpeg with libx264 on
 * the path; CI's Debian runs set CREEL_TESTS_NEED_FFMPEG.
 */
final class Video_Web_Version_Test extends Journal_Test_Case {

	public function test_an_h264_clip_within_the_limits_waits_for_the_job_then_is_kept_as_it_is(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$video_id = $this->add_clip( Sample_Video::encoded() );
		$uploaded = $this->stored_bytes( $video_id );

		$this->assertSame( Web_Versions::WAITING, Web_Versions::status( $video_id ), 'The upload waits for its web version.' );
		$this->run_background_jobs();

		$this->assertSame( Web_Versions::READY, Web_Versions::status( $video_id ) );
		$this->assertSame( $uploaded, $this->stored_bytes( $video_id ), 'A clip within the limits is its own web version.' );
	}

	public function test_a_60_fps_clip_is_halved_to_30_and_stays_upright_with_its_sound_as_aac(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$video_id = $this->add_clip( Sample_Video::encoded( rate: 60 )->turned( 90 ) );
		$address  = wp_get_attachment_url( $video_id );

		$this->run_background_jobs();

		$this->assertSame( Web_Versions::READY, Web_Versions::status( $video_id ) );
		$format = $this->format_of( $video_id );
		$this->assertSame( 'h264', $format->video_codec );
		$this->assertSame( 'yuv420p', $format->pixel_format );
		$this->assertEqualsWithDelta( 30.0, $format->frame_rate, 0.01 );
		$this->assertSame( array( 90, 160 ), array( $format->width, $format->height ), 'Recorded on its side and held upright, it stands up.' );
		$this->assertSame( 'aac', $format->audio_codec );
		$this->assertSame( $address, wp_get_attachment_url( $video_id ), 'The web version takes the upload\'s place, at its address.' );
		$this->assertSame( 'video/mp4', get_post_mime_type( $video_id ) );
		$this->assert_says_nothing_of_when_or_where( get_attached_file( $video_id ) );
	}

	public function test_a_clip_bigger_than_1080p_is_made_1080p(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$video_id = $this->add_clip( Sample_Video::encoded( size: '2560x1440' ) );

		$this->run_background_jobs();

		$format = $this->format_of( $video_id );
		$this->assertSame( array( 1920, 1080 ), array( $format->width, $format->height ) );
		$this->assertSame( 'h264', $format->video_codec );
	}

	public function test_the_720p_setting_makes_a_1080p_clip_720p(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		update_option( 'creel_settings', array( 'video_quality' => '720p' ) );
		$video_id = $this->add_clip( Sample_Video::encoded( size: '1920x1080' ) );

		$this->run_background_jobs();

		$format = $this->format_of( $video_id );
		$this->assertSame( array( 1280, 720 ), array( $format->width, $format->height ) );
	}

	public function test_an_h264_clip_over_the_bitrate_is_made_at_about_the_qualitys(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		update_option( 'creel_settings', array( 'video_quality' => '720p' ) );
		$video_id = $this->add_clip( Sample_Video::encoded( size: '480x270', seconds: 6, noisy: true ) );
		$this->assertGreaterThan( 5000000, $this->format_of( $video_id )->bitrate, 'The upload is well over 720p\'s 3 Mbit/s, and within its other limits.' );

		$this->run_background_jobs();

		$format = $this->format_of( $video_id );
		$this->assertSame( array( 480, 270 ), array( $format->width, $format->height ) );
		// The encoder's buffer starts full, so a short clip goes a little over.
		$this->assertLessThan( 4000000, $format->bitrate, 'About 3 Mbit/s, with its sound.' );
	}

	public function test_an_hdr_clip_is_mapped_to_normal_range(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$video_id = $this->add_clip( Sample_Video::encoded( hdr: true ) );
		$this->assertTrue( $this->format_of( $video_id )->is_hdr(), 'The upload is HDR.' );
		$upload = wp_tempnam( 'creel-hdr-upload.mp4' );
		copy( get_attached_file( $video_id ), $upload );

		$this->run_background_jobs();

		$format = $this->format_of( $video_id );
		$this->assertFalse( $format->is_hdr() );
		$this->assertSame( 'bt709', $format->transfer );
		$this->assertSame( 'yuv420p', $format->pixel_format );
		// Only labelled normal range, the picture would be the upload's, and washed out.
		$likeness = $this->likeness( $upload, get_attached_file( $video_id ) );
		wp_delete_file( $upload );
		$this->assertLessThan( 28, $likeness, "Its picture is mapped, not only labelled: {$likeness} dB alike." );
	}

	public function test_a_clip_browsers_cant_play_is_remade_as_h264_with_aac_sound_at_128_kbits(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$video_id = $this->add_clip( Sample_Video::encoded( video: 'mpeg4', audio: 'ac3' ) );

		$this->run_background_jobs();

		$format = $this->format_of( $video_id );
		$this->assertSame( 'h264', $format->video_codec );
		$this->assertSame( 'aac', $format->audio_codec );
		$this->assertMatchesRegularExpression( '/Audio: aac.*\b1[12]\d kb\/s/', Ffmpeg::report( get_attached_file( $video_id ) ), 'Its sound is about 128 kbit/s.' );
	}

	public function test_the_web_version_replaces_the_upload_unless_originals_are_kept(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$video_id = $this->add_clip( Sample_Video::encoded( rate: 60 ) );
		$before   = $this->files_in_uploads();

		$this->run_background_jobs();

		$this->assertSame( '', Web_Versions::kept_original( $video_id ) );
		$this->assertSame( $before, $this->files_in_uploads(), 'Only the web version is stored, in the upload\'s place.' );
	}

	public function test_with_originals_kept_the_stripped_upload_is_kept_privately_besides_its_web_version(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$this->keep_originals( true );
		$video_id = $this->add_clip( Sample_Video::encoded( rate: 60 ) );
		$uploaded = $this->stored_bytes( $video_id );

		$this->run_background_jobs();

		$kept = Web_Versions::kept_original( $video_id );
		$this->assertFileExists( $kept );
		$this->assertSame( $uploaded, file_get_contents( $kept ), 'The original is the upload as stored, without its metadata.' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A stored file.
		$this->assertNotSame( $uploaded, $this->stored_bytes( $video_id ), 'The video is its web version.' );
		$this->assertSame( 0, attachment_url_to_postid( $this->address_of( $kept ) ), 'The original isn\'t in the Media Library.' );
		$this->assertFileExists( dirname( $kept ) . '/index.php', 'Its folder lists nothing.' );
		$this->assertFileExists( dirname( $kept ) . '/.htaccess', 'Web servers that read .htaccess serve nothing from its folder.' );
		$this->assertDoesNotMatchRegularExpression( '/^clip/', basename( $kept ), 'Its name can\'t be guessed from the video\'s.' );
	}

	public function test_keeping_originals_applies_to_clips_uploaded_after_it_is_turned_on(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$before_id = $this->add_clip( Sample_Video::encoded( rate: 60 ) );
		$this->keep_originals( true );

		$this->run_background_jobs();

		$this->assertSame( '', Web_Versions::kept_original( $before_id ) );
	}

	public function test_turning_originals_off_keeps_those_already_kept(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$this->keep_originals( true );
		$video_id = $this->add_clip( Sample_Video::encoded( rate: 60 ) );
		$this->run_background_jobs();

		$this->keep_originals( false );

		$this->assertFileExists( Web_Versions::kept_original( $video_id ) );
	}

	public function test_the_videos_edit_screen_offers_its_kept_original_to_download(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$this->keep_originals( true );
		$video_id = $this->add_clip( Sample_Video::encoded( rate: 60 ) );
		$this->run_background_jobs();

		$link = $this->download_link( $video_id );

		$this->assertNotNull( $link, 'The video\'s edit screen should offer Download original.' );
		$this->assertSame( file_get_contents( Web_Versions::kept_original( $video_id ) ), $this->follow_download_link( $link ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A stored file.
	}

	public function test_a_video_without_a_kept_original_offers_none(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$video_id = $this->add_clip( Sample_Video::encoded( rate: 60 ) );
		$this->run_background_jobs();

		$this->assertNull( $this->download_link( $video_id ) );
	}

	public function test_only_editors_of_the_video_may_download_its_original(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$this->keep_originals( true );
		$video_id = $this->add_clip( Sample_Video::encoded( rate: 60 ) );
		$this->run_background_jobs();
		$link = $this->download_link( $video_id );

		$this->sign_in_as( 'author' );

		$this->expectException( WPDieException::class );
		$this->follow_download_link( $link );
	}

	public function test_a_kept_original_is_deleted_with_its_video(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$this->keep_originals( true );
		$video_id = $this->add_clip( Sample_Video::encoded( rate: 60 ) );
		$this->run_background_jobs();
		$kept = Web_Versions::kept_original( $video_id );

		wp_delete_attachment( $video_id, true );

		$this->assertFileDoesNotExist( $kept );
	}

	public function test_remake_web_versions_makes_every_clip_with_a_kept_original_again(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$not_kept = $this->add_clip( Sample_Video::encoded( size: '1920x1080' ) );
		$this->keep_originals( true );
		$kept_id = $this->add_clip( Sample_Video::encoded( size: '1920x1080' ) );
		$this->run_background_jobs();
		$this->assertSame( array( 1920, 1080 ), array( $this->format_of( $kept_id )->width, $this->format_of( $kept_id )->height ), 'Within 1080p, it\'s kept as it is.' );
		$this->assertFileExists( Web_Versions::kept_original( $kept_id ), 'Its original is kept even so, to be made again from.' );
		update_option( 'creel_settings', array( 'video_quality' => '720p' ) + (array) get_option( 'creel_settings' ) );

		$back = $this->follow_admin_link( $this->videos_setting_link( 'creel-remake-web-versions' ) );

		$this->assertStringContainsString( 'page=creel', $back, 'It goes back to Settings › creel.' );
		$this->assertSame( Web_Versions::READY, Web_Versions::status( $kept_id ), 'It plays on as it is until its new web version is made.' );
		$this->assertSame( array( 1920, 1080 ), array( $this->format_of( $kept_id )->width, $this->format_of( $kept_id )->height ) );
		$this->run_background_jobs();
		$this->assertSame( Web_Versions::READY, Web_Versions::status( $kept_id ) );
		$this->assertSame( array( 1280, 720 ), array( $this->format_of( $kept_id )->width, $this->format_of( $kept_id )->height ) );
		$this->assertSame( array( 1920, 1080 ), array( $this->format_of( $not_kept )->width, $this->format_of( $not_kept )->height ), 'A clip with no original kept isn\'t made again.' );
		$this->assertStringContainsString( '1 web version', $this->settings_notice( $back ) );
	}

	public function test_a_remake_that_fails_leaves_the_web_version_playing(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$this->keep_originals( true );
		$video_id = $this->add_clip( Sample_Video::encoded( rate: 60 ) );
		$this->run_background_jobs();
		$playing = $this->stored_bytes( $video_id );
		file_put_contents( Web_Versions::kept_original( $video_id ), 'Not a video.' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A broken original.

		$this->follow_admin_link( $this->videos_setting_link( 'creel-remake-web-versions' ) );
		$this->run_background_jobs();

		$this->assertSame( Web_Versions::READY, Web_Versions::status( $video_id ) );
		$this->assertSame( $playing, $this->stored_bytes( $video_id ), 'Its web version is the one it had.' );
	}

	public function test_delete_kept_originals_frees_their_space_and_leaves_the_videos(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$this->keep_originals( true );
		$video_id = $this->add_clip( Sample_Video::encoded( rate: 60 ) );
		$this->run_background_jobs();
		$kept    = Web_Versions::kept_original( $video_id );
		$playing = $this->stored_bytes( $video_id );
		$this->assertMatchesRegularExpression( '/1 original kept, taking \d+(\.\d+)? (KB|MB)/', $this->settings_screen() );

		$back = $this->follow_admin_link( $this->videos_setting_link( 'creel-delete-kept-originals' ) );

		$this->assertFileDoesNotExist( $kept );
		$this->assertSame( '', Web_Versions::kept_original( $video_id ) );
		$this->assertSame( $playing, $this->stored_bytes( $video_id ), 'The video keeps its web version.' );
		$this->assertStringContainsString( '1 original', $this->settings_notice( $back ) );
		$this->assertNull( $this->videos_setting_link( 'creel-delete-kept-originals', false ), 'With none kept, there\'s nothing to delete or remake.' );
	}

	public function test_only_administrators_may_remake_web_versions_or_delete_originals(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$this->keep_originals( true );
		$video_id = $this->add_clip( Sample_Video::encoded( rate: 60 ) );
		$this->run_background_jobs();
		$link = $this->videos_setting_link( 'creel-delete-kept-originals' );

		$this->sign_in_as( 'editor' );
		try {
			$this->follow_admin_link( $link );
			$this->fail( 'An editor shouldn\'t delete the originals.' );
		} catch ( WPDieException $refused ) {
			$this->assertFileExists( Web_Versions::kept_original( $video_id ) );
		}
	}

	public function test_without_ffmpeg_originals_kept_with_it_keep_their_download_and_delete(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$this->keep_originals( true );
		$video_id = $this->add_clip( Sample_Video::encoded( rate: 60 ) );
		$this->run_background_jobs();
		$kept = Web_Versions::kept_original( $video_id );

		// As on a site without ffmpeg that the journal was copied to.
		$this->without_ffmpeg();
		$link = $this->download_link( $video_id );

		$this->assertNotNull( $link, 'The video\'s edit screen still offers Download original.' );
		$this->assertSame( file_get_contents( $kept ), $this->follow_download_link( $link ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A stored file.
		$this->assertMatchesRegularExpression( '#<th\b[^>]*>Kept originals</th>.*1 original kept, taking \d+(\.\d+)? (KB|MB)#s', $this->settings_screen() );
		$this->assertNull( $this->videos_setting_link( 'creel-remake-web-versions', false ), 'Remaking needs ffmpeg.' );
		$this->follow_admin_link( $this->videos_setting_link( 'creel-delete-kept-originals' ) );
		$this->assertFileDoesNotExist( $kept );
		$this->assertStringNotContainsString( 'Kept originals', $this->settings_screen(), 'With none kept, the row goes.' );
	}

	public function test_without_ffmpeg_no_original_is_kept_even_with_originals_on(): void {
		$this->without_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$this->keep_originals( true );

		$video_id = $this->add_clip( Sample_Video::skeleton( 'avc1', 'mp4a' )->at() );

		$this->assertSame( Web_Versions::PLAYED_AS_UPLOADED, Web_Versions::status( $video_id ) );
		$this->assertSame( '', Web_Versions::kept_original( $video_id ) );
		$this->assertSame( 0, Web_Versions::originals()['count'] );
	}

	public function test_with_ffmpeg_added_remake_makes_a_web_version_of_a_clip_played_as_uploaded_in_its_place(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$video_id = $this->add_clip_without_ffmpeg( Sample_Video::encoded( rate: 60 ) );
		$uploaded = $this->stored_bytes( $video_id );
		$address  = wp_get_attachment_url( $video_id );
		$this->with_ffmpeg_again();

		$back = $this->follow_admin_link( $this->videos_setting_link( 'creel-remake-web-versions' ) );

		$this->assertStringContainsString( '1 web version', $this->settings_notice( $back ) );
		$this->assertSame( Web_Versions::PLAYED_AS_UPLOADED, Web_Versions::status( $video_id ), 'It plays as uploaded until its web version is ready.' );
		$this->assertFalse( Web_Versions::holds_back( $video_id ), 'Visitors keep seeing it meanwhile.' );
		$this->assertSame( $uploaded, $this->stored_bytes( $video_id ) );
		$this->run_background_jobs();
		$this->assertSame( Web_Versions::READY, Web_Versions::status( $video_id ) );
		$this->assertEqualsWithDelta( 30.0, $this->format_of( $video_id )->frame_rate, 0.01, 'It\'s its web version now.' );
		$this->assertSame( $address, wp_get_attachment_url( $video_id ), 'The web version takes the clip\'s place, at its address.' );
		$this->assertSame( '', Web_Versions::kept_original( $video_id ), 'With Originals off, no original is kept.' );
	}

	public function test_with_ffmpeg_added_and_originals_on_remake_keeps_each_clip_as_uploaded_as_its_original(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$video_id = $this->add_clip_without_ffmpeg( Sample_Video::encoded( rate: 60 ) );
		$uploaded = $this->stored_bytes( $video_id );
		$this->with_ffmpeg_again();
		$this->keep_originals( true );

		$this->follow_admin_link( $this->videos_setting_link( 'creel-remake-web-versions' ) );
		$this->run_background_jobs();

		$this->assertSame( Web_Versions::READY, Web_Versions::status( $video_id ) );
		$this->assertEqualsWithDelta( 30.0, $this->format_of( $video_id )->frame_rate, 0.01 );
		$kept = Web_Versions::kept_original( $video_id );
		$this->assertFileExists( $kept, 'The clip as uploaded is kept as its original.' );
		$this->assertSame( $uploaded, file_get_contents( $kept ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A stored file.
		$this->assertNotNull( $this->download_link( $video_id ), 'Its edit screen offers it to download.' );
	}

	public function test_deleting_kept_originals_after_a_remake_still_makes_web_versions_of_clips_played_as_uploaded(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$video_id = $this->add_clip_without_ffmpeg( Sample_Video::encoded( rate: 60 ) );
		$this->with_ffmpeg_again();
		$this->keep_originals( true );
		$this->add_clip( Sample_Video::encoded( rate: 60 ) );
		$this->run_background_jobs();
		$this->follow_admin_link( $this->videos_setting_link( 'creel-remake-web-versions' ) );

		$this->follow_admin_link( $this->videos_setting_link( 'creel-delete-kept-originals' ) );
		$this->run_background_jobs();

		$this->assertSame( Web_Versions::READY, Web_Versions::status( $video_id ) );
		$this->assertEqualsWithDelta( 30.0, $this->format_of( $video_id )->frame_rate, 0.01, 'It needs no original to be made from.' );
		$this->assertSame( 0, Web_Versions::originals()['count'], 'None is kept after all.' );
	}

	public function test_clips_played_as_uploaded_stay_as_they_are_when_ffmpeg_is_added(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$this->keep_originals( true );
		$video_id = $this->add_clip_without_ffmpeg( Sample_Video::encoded( rate: 60 ) );
		$uploaded = $this->stored_bytes( $video_id );
		$this->with_ffmpeg_again();

		$this->settings_screen();
		$this->run_background_jobs();

		$this->assertSame( Web_Versions::PLAYED_AS_UPLOADED, Web_Versions::status( $video_id ), 'It gets a web version only when the angler asks.' );
		$this->assertSame( $uploaded, $this->stored_bytes( $video_id ) );
		$this->assertSame( 0, Web_Versions::originals()['count'] );
	}

	public function test_a_clip_creel_cant_make_a_web_version_of_fails_and_try_again_makes_it(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$video_id = $this->add_clip( Sample_Video::encoded( rate: 60 ) );
		$uploaded = $this->stored_bytes( $video_id );
		$this->store_bytes( $video_id, 'Not a video any more.' );

		$this->run_background_jobs();

		$this->assertSame( Web_Versions::FAILED, Web_Versions::status( $video_id ) );
		$this->assertSame( 'failed', $this->heartbeat( array( 'ask' => array( $video_id ) ) )[ $video_id ]['state'] ?? null );

		$this->store_bytes( $video_id, $uploaded );
		$answer = $this->heartbeat(
			array(
				'ask'       => array( $video_id ),
				'try_again' => array( $video_id ),
			)
		);

		$this->assertSame( 'waiting', $answer[ $video_id ]['state'] ?? null );
		$this->run_background_jobs();
		$this->assertSame( Web_Versions::READY, Web_Versions::status( $video_id ) );
	}

	public function test_heartbeat_tells_an_editor_where_each_of_their_videos_stands(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$waiting = $this->add_clip( Sample_Video::encoded( rate: 60 ) );
		$this->assertSame( array( 'state' => 'waiting' ), $this->heartbeat( array( 'ask' => array( $waiting ) ) )[ $waiting ] ?? null );

		$this->run_background_jobs();
		$ready = $this->heartbeat( array( 'ask' => array( $waiting ) ) )[ $waiting ] ?? array();

		$this->assertSame( 'ready', $ready['state'] ?? null );
		$this->assertStringStartsWith( wp_get_attachment_url( $waiting ) . '?', $ready['url'] ?? '', 'The screen plays the web version from its address, not a copy it kept of the upload.' );
	}

	public function test_heartbeat_tells_nothing_of_videos_the_user_cant_edit(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$video_id = $this->add_clip( Sample_Video::encoded( rate: 60 ) );
		$this->run_background_jobs();
		$this->store_bytes( $video_id, 'Not a video any more.' );

		$this->sign_in_as( 'author' );
		$answer = $this->heartbeat(
			array(
				'ask'       => array( $video_id ),
				'try_again' => array( $video_id ),
			)
		);

		$this->assertSame( array(), $answer );
		$this->assertSame( Web_Versions::READY, Web_Versions::status( $video_id ), 'Nor can they ask for it again.' );
	}

	/**
	 * Sends what the catch editor's Heartbeat sends about its videos, as WordPress's Heartbeat
	 * request hands it to plugins.
	 *
	 * @param array<string, int[]> $asked The videos asked about (ask), and those to try again (try_again).
	 * @return array<int, array<string, string>> What creel answers, by video.
	 */
	private function heartbeat( array $asked ): array {
		$response = apply_filters( 'heartbeat_received', array(), array( 'creel_web_versions' => $asked ), 'creel_catch' );

		return $response['creel_web_versions'] ?? array();
	}

	/**
	 * Writes over a video's stored file.
	 *
	 * @param int    $video_id The video's attachment ID.
	 * @param string $bytes    What it should hold.
	 */
	private function store_bytes( int $video_id, string $bytes ): void {
		file_put_contents( get_attached_file( $video_id ), $bytes ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A stored file, spoilt on purpose.
	}

	/**
	 * A link in Settings › creel › Videos, by its class.
	 *
	 * @param string $link_class The link's class.
	 * @param bool   $must_have  Whether the screen must have it.
	 * @return string|null Its address.
	 */
	private function videos_setting_link( string $link_class, bool $must_have = true ): ?string {
		$screen = new WP_HTML_Tag_Processor( $this->settings_screen() );
		while ( $screen->next_tag( 'a' ) ) {
			if ( $screen->has_class( $link_class ) ) {
				return html_entity_decode( (string) $screen->get_attribute( 'href' ) );
			}
		}
		if ( $must_have ) {
			$this->fail( "Settings › creel should have the {$link_class} link." );
		}

		return null;
	}

	/**
	 * The notice Settings › creel shows on coming back to it from an action.
	 *
	 * @param string $back Where the action sent the browser.
	 * @return string The notices' HTML.
	 */
	private function settings_notice( string $back ): string {
		wp_parse_str( (string) wp_parse_url( $back, PHP_URL_QUERY ), $_GET );
		try {
			return $this->settings_screen();
		} finally {
			$_GET = array();
		}
	}

	/**
	 * Turns Settings › creel › Videos › Keep uploaded video originals on or off.
	 *
	 * @param bool $keep Whether to keep them.
	 */
	private function keep_originals( bool $keep ): void {
		update_option( 'creel_settings', array( 'keep_video_originals' => $keep ) + (array) get_option( 'creel_settings', array() ) );
	}

	/**
	 * The address a file in the uploads folder would have.
	 *
	 * @param string $file The file.
	 */
	private function address_of( string $file ): string {
		$uploads = wp_upload_dir();

		return $uploads['baseurl'] . substr( wp_normalize_path( $file ), strlen( wp_normalize_path( $uploads['basedir'] ) ) );
	}

	/**
	 * The Download original link on a video's edit screen, if it has one.
	 *
	 * @param int $video_id The video's attachment ID.
	 * @return string|null Its address.
	 */
	private function download_link( int $video_id ): ?string {
		$screen = new WP_HTML_Tag_Processor( $this->edit_screen_boxes( $video_id ) );
		while ( $screen->next_tag( 'a' ) ) {
			if ( $screen->has_class( 'creel-download-original' ) ) {
				return html_entity_decode( (string) $screen->get_attribute( 'href' ) );
			}
		}

		return null;
	}

	/**
	 * Follows a Download original link, as admin-post.php does.
	 *
	 * @param string $link The link.
	 * @return string What it sends.
	 */
	private function follow_download_link( string $link ): string {
		wp_parse_str( (string) wp_parse_url( $link, PHP_URL_QUERY ), $_GET );
		$_REQUEST = $_GET;
		$this->in_wp_admin();
		ob_start();
		try {
			do_action( 'admin_post_' . $_GET['action'] );
		} finally {
			$sent     = (string) ob_get_clean();
			$_GET     = array();
			$_REQUEST = array();
		}

		return $sent;
	}

	/**
	 * Adds a clip to a new catch through creel's uploader.
	 *
	 * @param Sample_Video $clip The clip.
	 * @param string       $name Its file's name.
	 * @return int The video's attachment ID.
	 */
	private function add_clip( Sample_Video $clip, string $name = 'clip.mp4' ): int {
		return $this->add_file_to( $clip->bytes(), $name, Catches::create( array() ) );
	}

	/**
	 * Adds a clip to a new catch through creel's uploader on a server without ffmpeg, so it plays
	 * as uploaded. ffmpeg stays hidden until with_ffmpeg_again(), as on a server that gains it later.
	 *
	 * @param Sample_Video $clip The clip, made while ffmpeg was there.
	 * @return int The video's attachment ID.
	 */
	private function add_clip_without_ffmpeg( Sample_Video $clip ): int {
		$this->without_ffmpeg();
		$video_id = $this->add_clip( $clip );
		$this->assertSame( Web_Versions::PLAYED_AS_UPLOADED, Web_Versions::status( $video_id ), 'Without ffmpeg, the clip plays as uploaded.' );

		return $video_id;
	}

	/**
	 * The bytes of a video's stored file.
	 *
	 * @param int $video_id The video's attachment ID.
	 */
	private function stored_bytes( int $video_id ): string {
		return (string) file_get_contents( get_attached_file( $video_id ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A stored file.
	}

	/**
	 * Asserts that a stored video says nothing of when or where it was made.
	 *
	 * @param string $file The video's path.
	 */
	private function assert_says_nothing_of_when_or_where( string $file ): void {
		$video = Video_File::from_file( $file );
		$this->assertNotNull( $video, basename( $file ) . ' should be an MP4.' );
		$this->assertFalse( $video->holds_position(), basename( $file ) . ' should say nothing of where it was made.' );
		$this->assertNull( $video->recorded_until, basename( $file ) . ' should say nothing of when it was made.' );
	}

	/**
	 * What ffmpeg says a video's stored file is.
	 *
	 * @param int $video_id The video's attachment ID.
	 */
	private function format_of( int $video_id ): Video_Format {
		$format = Video_Format::from_report( Ffmpeg::report( get_attached_file( $video_id ) ) );
		$this->assertNotNull( $format, 'ffmpeg should read the stored video.' );

		return $format;
	}

	/**
	 * How alike two videos' pictures are, as ffmpeg measures them: the peak signal-to-noise ratio
	 * of their brightness. A copy encoded again comes out over 30 dB.
	 *
	 * @param string $video The one video.
	 * @param string $other The other.
	 * @return float In decibels.
	 */
	private function likeness( string $video, string $other ): float {
		$command = sprintf(
			'%s -hide_banner -nostats -i %s -i %s -lavfi %s -f null - 2>&1',
			escapeshellarg( (string) Ffmpeg::path() ),
			escapeshellarg( $video ),
			escapeshellarg( $other ),
			escapeshellarg( '[0:v][1:v]psnr' )
		);
		exec( $command, $said ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- ffmpeg, as creel runs it.
		$this->assertSame( 1, preg_match( '/\bPSNR y:(inf|\d+(?:\.\d+)?)/', implode( "\n", $said ), $likeness ), 'ffmpeg should compare the pictures.' );

		return 'inf' === $likeness[1] ? INF : (float) $likeness[1];
	}
}
