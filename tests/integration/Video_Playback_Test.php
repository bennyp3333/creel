<?php
/**
 * Tests for videos as visitors see them.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Assets;
use Creel\Catches;
use Creel\Videos;
use Creel\Web_Versions;

/**
 * Visitors see a video only once its web version is ready: on its catch's page, in posts, and at
 * its own address. On a catch's page, videos sit in the Photos & videos section in the catch's
 * order, each showing its poster with a play button and playing in place with sound and controls.
 * Nothing plays by itself, and nothing downloads until play is pressed. Everywhere else a video
 * never plays: its catch's cover is a plain image.
 *
 * The clips are made up (see Sample_Video): test patterns. The tests need ffmpeg with libx264 on
 * the path; CI's Debian runs set CREEL_TESTS_NEED_FFMPEG.
 */
final class Video_Playback_Test extends Journal_Test_Case {

	public function test_a_catchs_video_plays_on_its_page_once_its_web_version_is_ready(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$catch_id = $this->published_catch();
		$video_id = $this->add_clip( $catch_id, 'release.mp4' );
		wp_set_current_user( 0 );
		$this->assertStringNotContainsString( 'wp-block-creel-photos-and-videos', $this->request_page( get_permalink( $catch_id ) )['html'], 'Visitors don\'t see a video still waiting for its web version.' );

		$this->run_background_jobs();
		$player = new WP_HTML_Tag_Processor( $this->section( 'photos-and-videos', $this->request_page( get_permalink( $catch_id ) )['html'] ) );

		$this->assertTrue( $player->next_tag( 'video' ), 'The video should play on its catch\'s page.' );
		$this->assertSame( wp_get_attachment_url( $video_id ), $player->get_attribute( 'src' ) );
		$this->assertSame( wp_get_attachment_image_url( Videos::poster_of( $video_id ), 'large' ), $player->get_attribute( 'poster' ), 'It shows its poster until it plays.' );
		$this->assertSame( 'none', $player->get_attribute( 'preload' ), 'Nothing downloads until play is pressed.' );
		$this->assertNotNull( $player->get_attribute( 'controls' ) );
		$this->assertNotNull( $player->get_attribute( 'playsinline' ), 'It plays in place on a phone too.' );
		$this->assertNull( $player->get_attribute( 'autoplay' ) );
		$this->assertNull( $player->get_attribute( 'muted' ), 'It plays with its sound.' );
		$this->assertNotEmpty( $player->get_attribute( 'aria-label' ) );
	}

	public function test_without_ffmpeg_a_catchs_clip_plays_on_its_page_at_once_behind_the_placeholder_poster(): void {
		$this->without_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$catch_id = $this->published_catch();
		$video_id = $this->add_file_to( Sample_Video::skeleton( 'avc1', 'mp4a' )->at()->bytes(), 'release.mp4', $catch_id );
		wp_set_current_user( 0 );

		$html   = $this->request_page( get_permalink( $catch_id ) )['html'];
		$player = new WP_HTML_Tag_Processor( $this->section( 'photos-and-videos', $html ) );

		$this->assertTrue( $player->next_tag( 'video' ), 'The clip should play on its catch\'s page with nothing to wait for.' );
		$this->assertSame( wp_get_attachment_url( $video_id ), $player->get_attribute( 'src' ) );
		$poster_id = Videos::poster_of( $video_id );
		$this->assertSame( wp_get_attachment_image_url( $poster_id, 'large' ), $player->get_attribute( 'poster' ), 'It shows the placeholder until it plays.' );
		$this->assertSame( 'none', $player->get_attribute( 'preload' ) );
		$this->assertSame( $poster_id, get_post_thumbnail_id( $catch_id ), 'The placeholder is the catch\'s cover.' );
		$this->assertSame( $poster_id, Creel\Public_View::listed_catch( $catch_id )?->cover, 'Visitors see it as the cover wherever the catch is listed.' );
	}

	public function test_a_clip_brings_what_a_browser_that_cant_play_it_says_on_its_catchs_page_and_in_a_story(): void {
		$this->without_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$catch_id   = $this->published_catch();
		$video_id   = $this->add_file_to( Sample_Video::skeleton( 'hvc1', 'mp4a' )->at()->bytes(), 'release.mp4', $catch_id );
		$session_id = $this->publish_session( array( 'local_date' => '2026-12-11' ) );
		$this->assertTrue( Creel\Sessions::update( $session_id, array( 'story' => "Let her go.\n\n" . $this->placed_in_story( $session_id, $video_id ) ) ) );
		wp_set_current_user( 0 );
		wp_dequeue_script( Assets::PHOTO_VIEWER );
		wp_dequeue_style( Assets::PHOTO_VIEWER );

		$on_catch = new WP_HTML_Tag_Processor( $this->section( 'photos-and-videos', $this->request_page( get_permalink( $catch_id ) )['html'] ) );
		$story    = $this->section( 'notes', $this->request_page( get_permalink( $session_id ) )['html'] );
		$in_story = new WP_HTML_Tag_Processor( $story );

		$this->assertTrue( $on_catch->next_tag( 'video' ) );
		$this->assertSame( 'This browser can’t play this video.', $on_catch->get_attribute( 'data-creel-cant-play' ), 'The photo-viewer script shows it over the poster where the browser can\'t play the clip.' );
		$this->assertTrue( $in_story->next_tag( 'video' ) );
		$this->assertSame( 'This browser can’t play this video.', $in_story->get_attribute( 'data-creel-cant-play' ) );
		$this->assertTrue( wp_script_is( Assets::PHOTO_VIEWER, 'enqueued' ), 'A story with a video and no photo loads the script that shows it.' );
		$this->assertTrue( wp_style_is( Assets::PHOTO_VIEWER, 'enqueued' ), 'And its look.' );
		$this->assertStringNotContainsString( 'creel-viewer', $story, 'With no photo to open it, it brings no photo viewer.' );
	}

	public function test_videos_sit_with_the_photos_in_the_catchs_order(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$catch_id = $this->published_catch();
		$first    = $this->add_photo( $catch_id, 'first-photo.jpg' );
		$video_id = $this->add_clip( $catch_id, 'release.mp4' );
		$last     = $this->add_photo( $catch_id, 'last-photo.jpg' );
		$this->run_background_jobs();
		wp_set_current_user( 0 );

		$section = $this->section( 'photos-and-videos', $this->request_page( get_permalink( $catch_id ) )['html'] );

		$this->assertSame( array( $first, $video_id, $last ), Catches::get( $catch_id )->media );
		$places = array_map( static fn( string $name ): int|false => strpos( $section, $name ), array( 'first-photo', 'release.mp4', 'last-photo' ) );
		$this->assertNotContains( false, $places, 'The section should show both photos and the video.' );
		$this->assertSame( $places, array_values( array_unique( $places ) ) );
		$sorted = $places;
		sort( $sorted );
		$this->assertSame( $sorted, $places, 'The video sits between the photos, as the catch orders them.' );
	}

	public function test_a_failed_video_stays_unseen(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$catch_id = $this->published_catch();
		$video_id = $this->add_clip( $catch_id, 'release.mp4' );
		file_put_contents( get_attached_file( $video_id ), 'Not a video any more.' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Spoilt on purpose.
		$this->run_background_jobs();
		$this->assertSame( Web_Versions::FAILED, Web_Versions::status( $video_id ) );
		wp_set_current_user( 0 );

		$this->assertStringNotContainsString( 'release', $this->request_page( get_permalink( $catch_id ) )['html'] );
	}

	public function test_a_catchs_video_plays_on_no_page_of_its_own_even_once_ready(): void {
		$this->needs_ffmpeg();
		// Sites made before WordPress 6.4 still give each file a page of its own.
		update_option( 'wp_attachment_pages_enabled', 1 );
		$this->sign_in_as( 'administrator' );
		$video_id = $this->add_clip( $this->published_catch(), 'release.mp4' );
		$this->run_background_jobs();
		$this->assertSame( Web_Versions::READY, Web_Versions::status( $video_id ) );
		wp_set_current_user( 0 );

		$this->assertSame( 404, $this->request_page( get_attachment_link( $video_id ) )['status'] );
	}

	public function test_in_a_post_a_video_shows_only_once_its_web_version_is_ready(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$post_id  = self::factory()->post->create( array( 'post_title' => 'A day out' ) );
		$response = $this->upload_to_media_library( Sample_Video::encoded( rate: 60 )->bytes(), 'in-a-block.mp4', $post_id );
		$block_id = $response->get_data()['id'];
		$response = $this->upload_to_media_library( Sample_Video::encoded( rate: 60 )->bytes(), 'in-a-shortcode.mp4', $post_id );
		$classic  = $response->get_data()['id'];
		wp_update_post(
			array(
				'ID'           => $post_id,
				'post_content' => '<!-- wp:video {"id":' . $block_id . '} --><figure class="wp-block-video"><video controls src="' . wp_get_attachment_url( $block_id ) . '"></video></figure><!-- /wp:video -->'
					. "\n\n[video mp4=\"" . wp_get_attachment_url( $classic ) . '"][/video]',
			)
		);
		wp_set_current_user( 0 );

		$waiting = $this->request_page( get_permalink( $post_id ) )['html'];
		$this->assertStringNotContainsString( 'in-a-block', $waiting );
		$this->assertStringNotContainsString( 'in-a-shortcode', $waiting );

		$this->run_background_jobs();
		$ready = $this->request_page( get_permalink( $post_id ) )['html'];
		$this->assertStringContainsString( 'in-a-block.mp4', $ready );
		$this->assertStringContainsString( 'in-a-shortcode.mp4', $ready );
	}

	public function test_a_video_creel_didnt_store_shows_in_posts_as_before(): void {
		$this->sign_in_as( 'administrator' );
		// A video on the site before creel: no file creel received.
		$video_id = self::factory()->attachment->create(
			array(
				'post_mime_type' => 'video/mp4',
				'guid'           => 'http://example.org/wp-content/uploads/before-creel.mp4',
				'file'           => 'before-creel.mp4',
			)
		);
		$post_id  = self::factory()->post->create( array( 'post_content' => '<!-- wp:video {"id":' . $video_id . '} --><figure class="wp-block-video"><video controls src="' . wp_get_attachment_url( $video_id ) . '"></video></figure><!-- /wp:video -->' ) );
		wp_set_current_user( 0 );

		$this->assertStringContainsString( 'before-creel.mp4', $this->request_page( get_permalink( $post_id ) )['html'] );
	}

	public function test_away_from_its_catchs_page_a_video_never_plays(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$catch_id = $this->published_catch();
		$this->add_clip( $catch_id, 'release.mp4' );
		$this->run_background_jobs();
		$list = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => '<!-- wp:query {"queryId":1,"query":{"postType":"creel_catch","perPage":20,"inherit":false}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:post-title {"isLink":true} /--><!-- wp:post-featured-image /--><!-- wp:creel/photos-and-videos /--><!-- /wp:post-template --></div><!-- /wp:query -->',
			)
		);
		wp_set_current_user( 0 );

		$html = $this->request_page( get_permalink( $list ) )['html'];

		$this->assertStringContainsString( get_the_title( $catch_id ), $html, 'The list should show the catch.' );
		$this->assertStringNotContainsString( '<video', $html );
		$this->assertStringContainsString( 'release-poster', $html, 'Its cover, the video\'s poster, is a plain image.' );
	}

	/**
	 * A published catch with no photo yet.
	 */
	private function published_catch(): int {
		return $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
			)
		);
	}

	/**
	 * Adds a clip to a catch through creel's uploader: one that needs a web version made.
	 *
	 * @param int    $catch_id The catch.
	 * @param string $name     Its file's name.
	 * @return int The video's attachment ID.
	 */
	private function add_clip( int $catch_id, string $name ): int {
		return $this->add_file_to( Sample_Video::encoded( rate: 60 )->bytes(), $name, $catch_id );
	}

	/**
	 * Adds a photo to a catch through creel's uploader.
	 *
	 * @param int    $catch_id The catch.
	 * @param string $name     Its file's name.
	 * @return int The photo's attachment ID.
	 */
	private function add_photo( int $catch_id, string $name ): int {
		// Each photo is its own, not a copy of one the catch has.
		return $this->add_file_to( Sample_Image::jpeg( 400, 200 + strlen( $name ) )->bytes(), $name, $catch_id );
	}
}
