<?php
/**
 * Tests for fishing sessions in the site's main feed.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Sessions;
use Creel\Videos;

/**
 * Fishing sessions join the site's main feed with its posts (when, see Feed_Dates_Test). Each leads
 * with its cover, unless its story shows it, then carries its story, a short list of its catches and
 * a link to it, and a video in its story shows as its poster, linking to the session. Under Settings
 * › Reading's Excerpt, each is a short summary. A session's catches go out only inside its item
 * (lone catches go out on their own: see Lone_Catch_Feed_Test).
 *
 * The catches here are made up, with no positions, and the video is made up too. They're fished in
 * the last few days, so none is back-filled whenever the tests run.
 */
final class Session_Feed_Test extends Journal_Test_Case {

	public function test_sessions_join_the_main_feed_with_posts_and_their_catches_go_out_only_inside_them(): void {
		self::factory()->post->create( array( 'post_title' => 'Ice-out plans' ) );
		$session_id = $this->publish_session(
			array(
				'local_date' => wp_date( 'Y-m-d' ),
				'location'   => 'Breakwater Light',
			)
		);
		$catch_id   = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => wp_date( 'Y-m-d' ),
				'session'    => $session_id,
			)
		);

		// How each format starts an item.
		foreach ( array(
			'/feed/'      => '<item>',
			'/feed/atom/' => '<entry>',
			'/feed/rss/'  => '<item>',
			'/feed/rdf/'  => '<item rdf:about=',
		) as $address => $item ) {
			$feed = html_entity_decode( $this->request_feed( home_url( $address ) ), ENT_QUOTES | ENT_HTML5 );
			$this->assertStringContainsString( 'Ice-out plans', $feed, "{$address} keeps the site's posts." );
			$this->assertStringContainsString( get_the_title( $session_id ), $feed, "{$address} holds the session." );
			$this->assertStringContainsString( get_permalink( $session_id ), $feed );
			$this->assertSame( 2, substr_count( $feed, $item ), "{$address} gives the session's catch no item of its own." );
		}
		$this->assertStringNotContainsString( '<link>' . get_permalink( $catch_id ) . '</link>', $this->request_feed( home_url( '/feed/' ) ) );
	}

	public function test_a_sessions_item_carries_its_story_its_catches_and_a_link_to_it(): void {
		$session_id = $this->publish_session(
			array(
				'local_date' => $this->days_ago( 1 ),
				'location'   => 'Breakwater Light',
				'story'      => 'Fog until nine, then the bite turned on.',
			)
		);
		$caught     = array(
			'walleye' => $this->session_catch( 'Walleye', '07:10', array( 'length_cm' => 60.96 ) ),
			'perch'   => $this->session_catch( 'Yellow Perch', '08:30' ),
			'hidden'  => $this->session_catch( 'Muskellunge', '09:00', array( 'privacy_level' => 'hidden' ) ),
		);
		$draft      = Catches::create(
			array(
				'species'    => 'Northern Pike',
				'local_date' => $this->days_ago( 1 ),
			)
		);
		$this->assertTrue( Sessions::add_catches( $session_id, array( ...array_values( $caught ), $draft ) ) );

		$item = $this->main_feed_items()[0];
		$this->assertSame( get_permalink( $session_id ), $item['link'] );
		$content = html_entity_decode( $item['content'], ENT_QUOTES | ENT_HTML5 );
		$this->assertStringContainsString( 'Fog until nine, then the bite turned on.', $content, 'It carries the story.' );
		$this->assertStringContainsString( '2 catches', $content, 'It counts the catches the public sees.' );
		$this->assertMatchesRegularExpression( '#<a [^>]*href="' . preg_quote( get_permalink( $caught['walleye'] ), '#' ) . '"[^>]*>Walleye · 24 in</a>.*<a [^>]*href="' . preg_quote( get_permalink( $caught['perch'] ), '#' ) . '"[^>]*>Yellow Perch</a>#s', $content, 'It lists the catches, in the order they were caught, each linking to its page.' );
		$this->assertStringNotContainsString( 'Muskellunge', $content, 'A Hidden catch keeps its session to itself.' );
		$this->assertStringNotContainsString( 'Northern Pike', $content, 'A catch that isn\'t published isn\'t listed.' );
		$this->assertMatchesRegularExpression( '#<a [^>]*href="' . preg_quote( get_permalink( $session_id ), '#' ) . '"[^>]*>See the session →</a>#', $content );
	}

	public function test_a_long_session_lists_its_first_five_catches_and_says_how_many_more(): void {
		$session_id = $this->publish_session( array( 'local_date' => $this->days_ago( 1 ) ) );
		$catches    = array();
		foreach ( array( '06:00', '06:30', '07:00', '07:30', '08:00', '08:30', '09:00' ) as $local_time ) {
			$catches[] = $this->session_catch( 'Walleye', $local_time );
		}
		$this->assertTrue( Sessions::add_catches( $session_id, $catches ) );

		$content = html_entity_decode( $this->main_feed_items()[0]['content'], ENT_QUOTES | ENT_HTML5 );
		$this->assertStringContainsString( '7 catches', $content );
		$this->assertSame( 5, substr_count( $content, '>Walleye</a>' ), 'The list is short.' );
		$this->assertStringContainsString( get_permalink( $catches[4] ), $content );
		$this->assertStringNotContainsString( get_permalink( $catches[5] ), $content );
		$this->assertStringContainsString( 'and 2 more', $content );
	}

	public function test_a_session_with_no_catches_says_so(): void {
		$session_id = $this->publish_session(
			array(
				'local_date' => $this->days_ago( 1 ),
				'story'      => 'Blanked. The wind never let up.',
			)
		);

		$content = html_entity_decode( $this->main_feed_items()[0]['content'], ENT_QUOTES | ENT_HTML5 );
		$this->assertStringContainsString( 'Blanked. The wind never let up.', $content );
		$this->assertStringContainsString( 'No catches', $content );
		$this->assertStringContainsString( 'href="' . get_permalink( $session_id ) . '">See the session →</a>', $content );
	}

	public function test_a_sessions_item_leads_with_its_cover_unless_its_story_already_shows_that_photo(): void {
		$this->sign_in_as( 'editor' );
		$session_id = $this->publish_session(
			array(
				'local_date' => $this->days_ago( 1 ),
				'story'      => 'Fog until nine.',
			)
		);
		$cover      = $this->add_file_to( $this->catch_photo(), 'misty-dawn.jpg', $session_id );
		$this->assertTrue( Sessions::update( $session_id, array( 'cover' => $cover ) ) );
		wp_set_current_user( 0 );

		$content = $this->main_feed_items()[0]['content'];
		$this->assertMatchesRegularExpression( '#^<p><a href="' . preg_quote( get_permalink( $session_id ), '#' ) . '"><img [^>]*src="' . preg_quote( wp_get_attachment_image_url( $cover, 'large' ), '#' ) . '"[^>]*></a></p>\s*<p>Fog until nine\.#', $content, 'It leads with its cover, linking to the session, then tells its story.' );

		// Placed in the story too, the photo shows once, where the story places it.
		$this->sign_in_as( 'editor' );
		$this->assertTrue( Sessions::update( $session_id, array( 'story' => "Fog until nine.\n\n" . $this->placed_in_story( $session_id, $cover ) ) ) );
		wp_set_current_user( 0 );
		$content = $this->main_feed_items()[0]['content'];
		$this->assertStringStartsWith( '<p>Fog until nine.', $content );
		$this->assertSame( 1, substr_count( $content, '<img' ) );
		$this->assertStringContainsString( 'wp-image-' . $cover, $content );
	}

	public function test_under_excerpt_a_sessions_item_is_a_short_summary_of_its_story_and_catches(): void {
		update_option( 'rss_use_excerpt', '1' );
		$told    = $this->publish_session(
			array(
				'local_date' => $this->days_ago( 1 ),
				'location'   => 'Breakwater Light',
				'story'      => 'Fog until nine, then the bite turned on.',
			)
		);
		$caught  = array(
			$this->session_catch( 'Walleye', '07:10', array( 'length_cm' => 60.96 ) ),
			$this->session_catch( 'Yellow Perch', '08:30' ),
			$this->session_catch( 'Muskellunge', '09:00', array( 'privacy_level' => 'hidden' ) ),
		);
		$long    = $this->publish_session(
			array(
				'local_date' => $this->days_ago( 2 ),
				'location'   => 'Mill Pond',
			)
		);
		$many    = array();
		$started = strtotime( $this->days_ago( 2 ) . ' 06:00' );
		foreach ( range( 0, 6 ) as $half_hour ) {
			$many[] = $this->publish_catch(
				array(
					'species'    => 'Bluegill',
					'local_date' => $this->days_ago( 2 ),
					'local_time' => gmdate( 'H:i', $started + $half_hour * 30 * MINUTE_IN_SECONDS ),
				)
			);
		}
		$blank = $this->publish_session(
			array(
				'local_date' => $this->days_ago( 3 ),
				'location'   => 'Stony Point',
			)
		);
		$this->assertTrue( Sessions::add_catches( $told, $caught ) );
		$this->assertTrue( Sessions::add_catches( $long, $many ) );

		$items = array_column( $this->main_feed_items(), null, 'title' );
		$this->assertSame( 'Fog until nine, then the bite turned on. 2 catches: Walleye · 24 in and Yellow Perch.', $items[ get_the_title( $told ) ]['description'], 'It holds the start of the story and the catches the public sees.' );
		$this->assertSame( '7 catches: Bluegill, Bluegill, Bluegill, Bluegill, Bluegill, and 2 more.', $items[ get_the_title( $long ) ]['description'] );
		$this->assertSame( 'No catches.', $items[ get_the_title( $blank ) ]['description'] );
		foreach ( $items as $title => $item ) {
			$this->assertSame( '', $item['content'], "{$title} has no full text." );
		}

		update_option( 'rss_use_excerpt', '0' );
		$told_item = array_column( $this->main_feed_items(), null, 'title' )[ get_the_title( $told ) ];
		$this->assertSame( 'Fog until nine, then the bite turned on. 2 catches: Walleye · 24 in and Yellow Perch.', $told_item['description'], 'Under Full text, the item\'s summary is the same.' );
		$this->assertStringContainsString( 'See the session →', $told_item['content'] );
	}

	public function test_a_video_in_the_story_shows_as_its_poster_linking_to_the_session(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'editor' );
		$session_id = $this->publish_session( array( 'local_date' => $this->days_ago( 1 ) ) );
		$video_id   = $this->upload_to_media_library( Sample_Video::encoded( rate: 60 )->bytes(), 'release.mp4', $session_id )->get_data()['id'];
		$this->assertTrue( Sessions::update( $session_id, array( 'story' => "Let her go.\n\n" . $this->placed_in_story( $session_id, $video_id ) ) ) );
		wp_set_current_user( 0 );

		$this->assertStringNotContainsString( 'release', $this->main_feed_items()[0]['content'], 'A video waiting for its web version shows nowhere.' );

		$this->run_background_jobs();
		$content = $this->main_feed_items()[0]['content'];
		$this->assertStringNotContainsString( '<video', $content, 'A feed reader plays no video.' );
		$this->assertStringNotContainsString( 'release.mp4', $content );
		$poster = new WP_HTML_Tag_Processor( $content );
		$this->assertTrue( $poster->next_tag( 'a' ) );
		$this->assertSame( get_permalink( $session_id ), $poster->get_attribute( 'href' ), 'The poster links to the session, where the video plays.' );
		$this->assertTrue( $poster->next_tag() );
		$this->assertSame( 'IMG', $poster->get_tag() );
		$this->assertSame( wp_get_attachment_image_url( Videos::poster_of( $video_id ), 'large' ), $poster->get_attribute( 'src' ) );
		$this->assertSame( 'Watch the video', $poster->get_attribute( 'alt' ) );
		$this->assertSame( Videos::poster_of( $video_id ), get_post_thumbnail_id( $session_id ), 'The poster is the session\'s cover.' );
		$this->assertSame( 1, substr_count( $content, '<img' ), 'Its story shows its cover already, so the item doesn\'t lead with it.' );

		self::factory()->post->create(
			array(
				'post_title'   => 'The release, again',
				'post_content' => '[video mp4="' . wp_get_attachment_url( $video_id ) . '"][/video]',
			)
		);
		$this->assertStringContainsString( '<video', $this->main_feed_items()[0]['content'], 'A post\'s video is left as WordPress gives it.' );
	}

	/**
	 * Publishes a catch made yesterday, for a session to hold.
	 *
	 * @param string               $species    Its species.
	 * @param string               $local_time When it was caught, as HH:MM.
	 * @param array<string, mixed> $fields     Its other fields.
	 * @return int The catch's ID.
	 */
	private function session_catch( string $species, string $local_time, array $fields = array() ): int {
		return $this->publish_catch(
			$fields + array(
				'species'    => $species,
				'local_date' => $this->days_ago( 1 ),
				'local_time' => $local_time,
			)
		);
	}
}
