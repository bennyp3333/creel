<?php
/**
 * Tests for a fishing session's cover.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Public_View;
use Creel\Sessions;
use Creel\Videos;

/**
 * A session's cover is the photo the angler picks in its Cover box. Left empty, it's the first
 * photo in its story, then the first catch's cover (of the catches the public sees), then the
 * poster of the first video in its story, once that video's web version is ready. The cover is
 * what lists, cards and link previews show.
 *
 * The photos and videos here are made up, with fake positions out at sea.
 */
final class Session_Cover_Test extends Journal_Test_Case {

	public function set_up(): void {
		parent::set_up();
		$this->sign_in_as( 'editor' );
	}

	public function test_the_session_screen_has_a_cover_box_saying_what_an_empty_one_falls_back_to(): void {
		$session_id = Sessions::create( array( 'local_date' => '2026-12-11' ) );

		$boxes = $this->edit_screen_boxes( $session_id );

		$this->assertMatchesRegularExpression( '#<div id="postimagediv"[^>]*>.*?<h2[^>]*>Cover</h2>#s', $boxes );
		$this->assertStringContainsString( 'Set cover', $boxes );
		$this->assertStringContainsString( 'Left empty, the cover is the first photo in the story, then the cover of the first catch visitors see, then the poster of the first video in the story.', $boxes );
	}

	public function test_the_photo_picked_in_the_cover_box_is_the_cover(): void {
		$session_id = $this->publish_session( array( 'local_date' => '2026-12-11' ) );
		$photo_id   = $this->add_file_to( $this->catch_photo(), 'misty-dawn.jpg', $session_id );

		$this->submit_session_form( $session_id, array( '_thumbnail_id' => (string) $photo_id ) );

		$this->assertSame( $photo_id, Sessions::get( $session_id )->cover );
		$this->assertSame( $photo_id, Public_View::session( $session_id )->cover );
		wp_set_current_user( 0 );
		$this->assertStringContainsString( 'misty-dawn', $this->request_page( get_post_embed_url( $session_id ) )['html'], 'A link preview shows the cover.' );
	}

	public function test_left_empty_the_cover_is_the_first_photo_in_the_story(): void {
		$session_id = $this->publish_session( array( 'local_date' => '2026-12-11' ) );
		$this->catch_in( $session_id, '06:30', 'first-walleye.jpg' );
		$first  = $this->add_file_to( $this->catch_photo( image_id: 'S1' ), 'misty-dawn.jpg', $session_id );
		$second = $this->add_file_to( $this->catch_photo( image_id: 'S2' ), 'the-boat.jpg', $session_id );
		$story  = "Fog until nine.\n\n" . $this->placed_in_story( $session_id, $first ) . "\n\n" . $this->placed_in_story( $session_id, $second );

		$this->assertTrue( Sessions::update( $session_id, array( 'story' => $story ) ) );

		$this->assertSame( 0, Sessions::get( $session_id )->cover, 'None is picked.' );
		$this->assertSame( $first, Public_View::session( $session_id )->cover );
		$this->assertSame( $first, get_post_thumbnail_id( $session_id ), 'WordPress\'s own outputs show it.' );
	}

	public function test_then_the_cover_of_the_first_catch_the_public_sees_that_has_one(): void {
		$session_id = $this->publish_session( array( 'local_date' => '2026-12-11' ) );
		$this->catch_in( $session_id, '06:00', 'hidden-walleye.jpg', array( 'privacy_level' => 'hidden' ) );
		$this->catch_in( $session_id, '06:30', 'draft-walleye.jpg', array(), false );
		$this->catch_in( $session_id, '07:00' );
		$first = $this->catch_in( $session_id, '07:30', 'first-walleye.jpg' );
		$this->catch_in( $session_id, '08:00', 'second-walleye.jpg' );

		$this->assertSame( Catches::cover( $first ), Public_View::session( $session_id )->cover );
		$this->assertSame( Catches::cover( $first ), get_post_thumbnail_id( $session_id ) );
	}

	public function test_then_the_poster_of_the_first_video_in_the_story_once_its_ready(): void {
		$this->needs_ffmpeg();
		$session_id = $this->publish_session( array( 'local_date' => '2026-12-11' ) );
		$video_id   = $this->upload_to_media_library( Sample_Video::encoded( rate: 60 )->bytes(), 'release.mp4', $session_id )->get_data()['id'];
		$this->assertTrue( Sessions::update( $session_id, array( 'story' => "Let her go.\n\n" . $this->placed_in_story( $session_id, $video_id ) ) ) );

		$this->assertSame( 0, Public_View::session( $session_id )->cover, 'A video waiting for its web version is unseen.' );

		$this->run_background_jobs();
		$this->assertSame( Videos::poster_of( $video_id ), Public_View::session( $session_id )->cover );
	}

	public function test_a_password_protected_sessions_story_gives_no_cover(): void {
		$session_id = $this->publish_session( array( 'local_date' => '2026-12-11' ) );
		$photo_id   = $this->add_file_to( $this->catch_photo(), 'secret-weed-bed.jpg', $session_id );
		$this->assertTrue( Sessions::update( $session_id, array( 'story' => $this->placed_in_story( $session_id, $photo_id ) ) ) );

		wp_update_post(
			array(
				'ID'            => $session_id,
				'post_password' => 'walleye',
			)
		);

		$this->assertSame( 0, Public_View::session_cover( $session_id ) );
	}

	public function test_a_picked_cover_deleted_for_good_falls_back(): void {
		$session_id = $this->publish_session( array( 'local_date' => '2026-12-11' ) );
		$picked     = $this->add_file_to( $this->catch_photo( image_id: 'S1' ), 'misty-dawn.jpg', $session_id );
		$first      = $this->catch_in( $session_id, '06:30', 'first-walleye.jpg' );
		$this->assertTrue( Sessions::update( $session_id, array( 'cover' => $picked ) ) );
		$this->assertSame( $picked, Public_View::session_cover( $session_id ) );

		wp_delete_attachment( $picked, true );

		$this->assertSame( 0, Sessions::get( $session_id )->cover );
		$this->assertSame( Catches::cover( $first ), Public_View::session_cover( $session_id ) );
	}

	public function test_lists_show_the_cover(): void {
		$session_id = $this->publish_session( array( 'local_date' => '2026-12-11' ) );
		$this->catch_in( $session_id, '06:00', 'hidden-walleye.jpg', array( 'privacy_level' => 'hidden' ) );
		$this->catch_in( $session_id, '06:30', 'first-walleye.jpg' );
		$list = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => '<!-- wp:query {"queryId":1,"query":{"postType":"creel_session","perPage":20,"inherit":false}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:post-title {"isLink":true} /--><!-- wp:post-featured-image /--><!-- /wp:post-template --></div><!-- /wp:query -->',
			)
		);
		wp_set_current_user( 0 );

		$html = $this->request_page( get_permalink( $list ) )['html'];

		$this->assertStringContainsString( get_the_title( $session_id ), $html, 'The list should show the session.' );
		$this->assertStringContainsString( 'first-walleye', $html );
		$this->assertStringNotContainsString( 'hidden-walleye', $html, 'A Hidden catch never gives its cover.' );
	}

	/**
	 * A walleye caught in a session, at a time on its date, published with a photo.
	 *
	 * @param int                  $session_id The session's ID.
	 * @param string               $time       When it was caught, as HH:MM.
	 * @param string               $photo      Its photo's file name, or '' for none.
	 * @param array<string, mixed> $fields     More of its fields, as Catches::create() takes them.
	 * @param bool                 $publish    Whether it's published.
	 * @return int The catch's ID.
	 */
	private function catch_in( int $session_id, string $time, string $photo = '', array $fields = array(), bool $publish = true ): int {
		$catch_id = Catches::create(
			$fields + array(
				'species'    => 'Walleye',
				'local_date' => '2026-12-11',
				'local_time' => $time,
			)
		);
		$this->assertIsInt( $catch_id );
		if ( '' !== $photo ) {
			$this->add_file_to( $this->catch_photo( taken: '2026:12:11 ' . $time . ':00', image_id: md5( $photo ) ), $photo, $catch_id );
		}
		if ( $publish ) {
			$this->assertTrue( Catches::publish( $catch_id ) );
		}
		$this->assertTrue( Sessions::add_catches( $session_id, array( $catch_id ) ) );

		return $catch_id;
	}
}
