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
 * Fishing sessions join the site's main feed with its posts, at the dates they were fished, so
 * back-dated ones don't flood it. Each carries its story, a short list of its catches and a link to
 * it, and a video in its story shows as its poster, linking to the session. Catches stay out of the
 * main feed.
 *
 * The catches here are made up, with no positions, and the video is made up too.
 */
final class Session_Feed_Test extends Journal_Test_Case {

	public function test_sessions_join_the_main_feed_with_posts_and_catches_stay_out(): void {
		self::factory()->post->create( array( 'post_title' => 'Ice-out plans' ) );
		$catch_id   = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => wp_date( 'Y-m-d' ),
			)
		);
		$session_id = $this->publish_session(
			array(
				'local_date' => wp_date( 'Y-m-d' ),
				'location'   => 'Breakwater Light',
			)
		);

		foreach ( array( '/feed/', '/feed/atom/', '/feed/rss/', '/feed/rdf/' ) as $address ) {
			$feed = html_entity_decode( $this->request_feed( home_url( $address ) ), ENT_QUOTES | ENT_HTML5 );
			$this->assertStringContainsString( 'Ice-out plans', $feed, "{$address} keeps the site's posts." );
			$this->assertStringContainsString( get_the_title( $session_id ), $feed, "{$address} holds the session." );
			$this->assertStringContainsString( get_permalink( $session_id ), $feed );
			$this->assertStringNotContainsString( get_permalink( $catch_id ), $feed, "{$address} leaves catches out." );
			$this->assertStringNotContainsString( 'Walleye', $feed );
		}
	}

	public function test_a_back_dated_session_keeps_the_date_it_was_fished_behind_newer_posts(): void {
		self::factory()->post->create(
			array(
				'post_title' => 'Ice-out plans',
				'post_date'  => wp_date( 'Y-m-d H:i:s', strtotime( '-1 day' ) ),
			)
		);
		$this->publish_session(
			array(
				'local_date' => '2019-05-04',
				'start_time' => '06:00',
				'location'   => 'Breakwater Light',
			)
		);

		$items = $this->main_feed_items();
		$this->assertSame( array( 'Ice-out plans', 'Breakwater Light · 4 May 2019' ), array_column( $items, 'title' ), 'Published today, the session still comes after yesterday\'s post.' );
		$this->assertSame( 'Sat, 04 May 2019 06:00:00 +0000', $items[1]['date'] );
	}

	public function test_a_sessions_item_carries_its_story_its_catches_and_a_link_to_it(): void {
		$session_id = $this->publish_session(
			array(
				'local_date' => '2026-12-11',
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
				'local_date' => '2026-12-11',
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
		$session_id = $this->publish_session( array( 'local_date' => '2026-12-11' ) );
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
				'local_date' => '2026-12-11',
				'story'      => 'Blanked. The wind never let up.',
			)
		);

		$content = html_entity_decode( $this->main_feed_items()[0]['content'], ENT_QUOTES | ENT_HTML5 );
		$this->assertStringContainsString( 'Blanked. The wind never let up.', $content );
		$this->assertStringContainsString( 'No catches', $content );
		$this->assertStringContainsString( 'href="' . get_permalink( $session_id ) . '">See the session →</a>', $content );
	}

	public function test_a_video_in_the_story_shows_as_its_poster_linking_to_the_session(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'editor' );
		$session_id = $this->publish_session( array( 'local_date' => '2026-12-11' ) );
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

		self::factory()->post->create(
			array(
				'post_title'   => 'The release, again',
				'post_content' => '[video mp4="' . wp_get_attachment_url( $video_id ) . '"][/video]',
			)
		);
		$this->assertStringContainsString( '<video', $this->main_feed_items()[0]['content'], 'A post\'s video is left as WordPress gives it.' );
	}

	/**
	 * Publishes a catch made on 11 December 2026, for a session to hold.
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
				'local_date' => '2026-12-11',
				'local_time' => $local_time,
			)
		);
	}

	/**
	 * The items of the main feed, in RSS 2.0, as a feed reader reads them.
	 *
	 * @return array<int, array{title: string, link: string, date: string, content: string}> The
	 *         items, in order: each one's title, address, date and content as HTML.
	 */
	private function main_feed_items(): array {
		$feed  = simplexml_load_string( $this->request_feed( home_url( '/feed/' ) ) );
		$items = array();
		foreach ( $feed->channel->item as $item ) {
			$items[] = array(
				'title'   => html_entity_decode( (string) $item->title, ENT_QUOTES | ENT_HTML5 ),
				'link'    => (string) $item->link,
				'date'    => (string) $item->pubDate, // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- RSS 2.0's element.
				'content' => (string) $item->children( 'http://purl.org/rss/1.0/modules/content/' )->encoded,
			);
		}

		return $items;
	}
}
