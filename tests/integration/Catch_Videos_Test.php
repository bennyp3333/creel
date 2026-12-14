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
 * The Photos & videos box takes MP4 and MOV clips where creel has ffmpeg, and says why it doesn't
 * elsewhere. A video shows as a player with its poster, and "Use this frame" makes the frame the
 * video is paused at its poster.
 */
final class Catch_Videos_Test extends Journal_Test_Case {

	public function test_a_catchs_photos_box_offers_mp4_and_mov_clips_where_creel_has_ffmpeg(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'editor' );

		$picker = $this->photo_picker( Catches::create( array() ) );

		$this->assertStringContainsString( 'video/mp4', $picker['accept'] );
		$this->assertStringContainsString( 'video/quicktime', $picker['accept'] );
		$this->assertStringContainsString( 'MP4 or MOV clips up to 500 MB', $picker['description'] );
	}

	public function test_without_ffmpeg_the_box_offers_no_videos_and_says_why(): void {
		$this->without_ffmpeg();
		$this->sign_in_as( 'editor' );

		$picker = $this->photo_picker( Catches::create( array() ) );

		$this->assertStringNotContainsString( 'video', $picker['accept'] );
		$this->assertStringContainsString( 'Videos need ffmpeg on the server, so creel can remove their location.', $picker['description'] );
	}

	public function test_a_catchs_video_shows_as_a_player_with_its_poster_and_use_this_frame(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$catch_id = Catches::create( array() );
		$video_id = $this->add_clip( $catch_id );

		$tile = new WP_HTML_Tag_Processor( $this->catch_edit_screen_boxes( $catch_id ) );

		$this->assertTrue( $tile->next_tag( array( 'class_name' => 'creel-photo' ) ) );
		$this->assertSame( (string) $video_id, $tile->get_attribute( 'data-attachment' ) );
		$this->assertTrue( $tile->next_tag( 'video' ), 'The video should show as a player.' );
		$this->assertSame( wp_get_attachment_url( $video_id ), $tile->get_attribute( 'src' ) );
		$this->assertSame( wp_get_attachment_image_url( get_post_thumbnail_id( $video_id ), 'medium' ), $tile->get_attribute( 'poster' ) );
		$this->assertSame( 'metadata', $tile->get_attribute( 'preload' ) );
		$this->assertTrue( $tile->next_tag( array( 'class_name' => 'creel-photo-cover' ) ), 'Its poster is the cover of a catch with no photo.' );
		$this->assertTrue( $tile->next_tag( array( 'class_name' => 'creel-video-poster' ) ), 'It should have a Use this frame button.' );
	}

	public function test_the_upload_answer_gives_a_clips_poster_and_that_it_waits_for_its_web_version(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$catch_id = Catches::create( array() );

		$added = $this->upload_file( Sample_Video::clip()->turned( 90 )->bytes(), 'clip.mp4', array( 'record' => $catch_id ) )->get_data()['added'] ?? array();

		$this->assertSame( wp_get_attachment_image_url( get_post_thumbnail_id( $added['attachment'] ?? 0 ), 'medium' ), $added['poster'] ?? null );
		$this->assertSame( 'waiting', $added['web_version'] ?? null );
	}

	public function test_a_video_waiting_for_its_web_version_says_so_and_plays_the_upload(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$catch_id = Catches::create( array() );
		$video_id = $this->add_clip( $catch_id );

		$tile = $this->video_tile( $catch_id );

		$this->assertSame( 'waiting', $tile['state'] );
		$this->assertStringContainsString( 'Making web version…', $tile['text'] );
		$this->assertSame( wp_get_attachment_url( $video_id ), $tile['src'], 'It plays the upload meanwhile, where the browser can.' );
		$this->assertFalse( $tile['try_again'] );
	}

	public function test_a_video_whose_web_version_failed_offers_try_again_and_remove(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$catch_id = Catches::create( array() );
		$video_id = $this->add_clip( $catch_id );
		file_put_contents( get_attached_file( $video_id ), 'Not a video any more.' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Spoilt on purpose.
		$this->run_background_jobs();

		$tile = $this->video_tile( $catch_id );

		$this->assertSame( 'failed', $tile['state'] );
		$this->assertStringContainsString( 'Couldn’t make web version', $tile['text'] );
		$this->assertTrue( $tile['try_again'] );
		$this->assertTrue( $tile['remove'] );
	}

	public function test_a_ready_video_says_nothing_of_its_web_version(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$catch_id = Catches::create( array() );
		$this->add_clip( $catch_id );
		$this->run_background_jobs();

		$tile = $this->video_tile( $catch_id );

		$this->assertSame( 'ready', $tile['state'] );
		$this->assertStringNotContainsString( 'web version', $tile['text'] );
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

	public function test_use_this_frame_without_ffmpeg_says_why(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$video_id = $this->add_clip( Catches::create( array() ) );
		$this->without_ffmpeg();

		$response = $this->rest( 'POST', "/creel/v1/videos/{$video_id}/poster", array( 'time' => 0.3 ) );

		$this->assertSame( 503, $response->get_status() );
		$this->assertSame( 'Videos need ffmpeg on the server, so creel can remove their location.', $this->refusal( $response ) );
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
	 * The first video's tile in a catch's Photos & videos box.
	 *
	 * @param int $catch_id The catch.
	 * @return array{state: string, text: string, src: string, try_again: bool, remove: bool} Where
	 *         its web version stands, as the tile says it and in words, what it plays, and its buttons.
	 */
	private function video_tile( int $catch_id ): array {
		$found = preg_match( '#<li class="creel-photo creel-video".*?</li>#s', $this->catch_edit_screen_boxes( $catch_id ), $html );
		$this->assertSame( 1, $found, 'The box should show the video.' );
		$tile = new WP_HTML_Tag_Processor( $html[0] );
		$tile->next_tag( 'li' );
		$state = (string) $tile->get_attribute( 'data-web-version' );
		$tile->next_tag( 'video' );

		return array(
			'state'     => $state,
			'text'      => wp_strip_all_tags( $html[0] ),
			'src'       => (string) $tile->get_attribute( 'src' ),
			'try_again' => str_contains( $html[0], 'creel-video-try-again' ),
			'remove'    => str_contains( $html[0], 'creel-photo-remove' ),
		);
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
