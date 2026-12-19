<?php
/**
 * Tests for lone catches in the site's main feed.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\First_Published;
use Creel\Gear;
use Creel\Locations;
use Creel\Sessions;

/**
 * A lone catch, a published catch in no fishing session, goes out in the main feed on its own, with
 * nothing to tick, so one good fish with no story still reaches followers. A catch in a session goes
 * out only inside its session's item, and one whose session is still a draft waits for it. A lone
 * catch's item leads with its cover, then gives one line of facts, its notes and a link to it.
 *
 * The catches here are made up, with fake positions out at sea.
 */
final class Lone_Catch_Feed_Test extends Journal_Test_Case {

	public function test_a_lone_catch_goes_out_on_its_own_and_one_whose_session_is_a_draft_waits_for_it(): void {
		$lone         = $this->publish_catch( $this->caught( 'Walleye', 1 ) );
		$draft        = Catches::create( $this->caught( 'Northern Pike', 1 ) );
		$published    = $this->publish_session(
			array(
				'local_date' => $this->days_ago( 1 ),
				'location'   => 'Breakwater Light',
			)
		);
		$in_published = $this->publish_catch( $this->caught( 'Yellow Perch', 1 ) + array( 'session' => $published ) );
		$waiting      = Sessions::create(
			array(
				'local_date' => $this->days_ago( 1 ),
				'location'   => 'Mill Pond',
			)
		);
		$this->assertIsInt( $waiting );
		$in_waiting = $this->publish_catch( $this->caught( 'Bluegill', 1 ) + array( 'session' => $waiting ) );

		foreach ( array( '/feed/', '/feed/atom/', '/feed/rss/', '/feed/rdf/' ) as $address ) {
			$feed = html_entity_decode( $this->request_feed( home_url( $address ) ), ENT_QUOTES | ENT_HTML5 );
			$this->assertStringContainsString( get_permalink( $lone ), $feed, "{$address} holds the lone catch." );
			$this->assertStringContainsString( get_permalink( $published ), $feed );
			$this->assertStringNotContainsString( 'Northern Pike', $feed, "{$address} sends no draft." );
			$this->assertStringNotContainsString( 'Bluegill', $feed, "{$address} keeps a catch whose session is a draft for its session." );
		}
		$this->assertSame( array( get_the_title( $published ), get_the_title( $lone ) ), $this->titles(), 'A catch in a session goes out only inside its session\'s item.' );
		$this->assertStringContainsString( get_permalink( $in_published ), $this->item( $published )['content'] );

		$this->assertTrue( Sessions::publish( $waiting ) );
		$this->assertNotContains( get_the_title( $in_waiting ), $this->titles(), 'Its session published, the catch goes out inside it.' );
		$this->assertStringContainsString( get_permalink( $in_waiting ), $this->item( $waiting )['content'] );
		$this->assertIsInt( $draft );
	}

	public function test_a_lone_catchs_item_holds_its_title_cover_facts_notes_and_a_link_to_it(): void {
		$this->sign_in_as( 'editor' );
		$bait     = Gear::create(
			array(
				'name'       => 'Glow Grub',
				'kind'       => 'bait',
				'shop_links' => array(
					array(
						'shop'    => 'Tackle Shack',
						'address' => 'https://www.tackleshack.example/glow-grub',
					),
				),
			)
		);
		$catch_id = Catches::create(
			$this->caught( 'Walleye', 2 ) + array(
				'title'            => 'First light walleye',
				'local_time'       => '07:10',
				'length_cm'        => 60.96,
				'weight_kg'        => 2.0,
				'kept_or_released' => 'released',
				'bait'             => $bait,
				'location'         => 'Breakwater Light',
				'notes'            => "Worked the breakline at first light.\n\nShe took the grub on the drop.",
			)
		);
		$this->assertIsInt( $catch_id );
		$cover = $this->add_file_to( $this->catch_photo(), 'first-light.jpg', $catch_id );
		$other = $this->add_file_to( $this->catch_photo( '2026:06:14 06:40:10', 12.3457, -45.6788, 'C0FFEE01C0FFEE01C0FFEE01C0FFEE01' ), 'release-shot.jpg', $catch_id );
		$this->assertTrue( Catches::publish( $catch_id ) );
		wp_set_current_user( 0 );

		$item = $this->item( $catch_id );
		$this->assertSame( 'First light walleye', $item['title'], 'Its title is the one given.' );
		$this->assertSame( get_permalink( $catch_id ), $item['link'] );
		$this->assertMatchesRegularExpression(
			'#^<p><a href="' . preg_quote( get_permalink( $catch_id ), '#' ) . '"><img [^>]*src="' . preg_quote( wp_get_attachment_image_url( $cover, 'large' ), '#' ) . '"[^>]*></a></p>\s*'
			. '<p>Walleye · 24 in · 4 lb 7 oz · Released · Glow Grub · Breakwater Light · ' . preg_quote( $this->date_written( 2 ), '#' ) . ' at 7:10 am</p>\s*'
			. '<p>Worked the breakline at first light\.</p>\s*<p>She took the grub on the drop\.</p>\s*'
			. '<p><a href="' . preg_quote( get_permalink( $catch_id ), '#' ) . '">See the catch →</a></p>$#',
			html_entity_decode( $item['content'], ENT_QUOTES | ENT_HTML5 ),
			'It leads with its cover, linking to the catch, then gives a line of its facts, its notes and a link to it.'
		);
		$this->assertStringNotContainsString( wp_basename( (string) wp_get_attachment_url( $other ) ), $item['content'], 'Its other photos stay on its page.' );
		$this->assertStringNotContainsString( 'tackleshack', $item['content'], 'Feeds give no shop links.' );
	}

	public function test_a_lone_catch_that_hides_where_it_was_made_shows_no_place(): void {
		$this->assertIsInt( Locations::create( 'Hushwater Pond', array( 'privacy_level' => 'hidden' ) ) );
		$hidden    = $this->publish_catch(
			$this->caught( 'Walleye', 1 ) + array(
				'privacy_level'    => 'hidden',
				'location'         => 'Breakwater Light',
				'kept_or_released' => 'kept',
				'position'         => new Creel\Position( 12.3451357, -45.6781357 ),
			)
		);
		$at_hidden = $this->publish_catch(
			$this->caught( 'Yellow Perch', 1 ) + array(
				'location' => 'Hushwater Pond',
				'position' => new Creel\Position( 13.5791357, -46.8021357 ),
			)
		);
		$named     = $this->publish_catch(
			$this->caught( 'Bluegill', 1 ) + array(
				'privacy_level' => 'location_name',
				'location'      => 'Mill Pond',
			)
		);

		$this->assertSame( 'Walleye', $this->item( $hidden )['title'], 'Its title is the one made.' );
		$this->assertStringContainsString( '<p>Walleye · Kept · ' . $this->date_written( 1 ) . '</p>', html_entity_decode( $this->item( $hidden )['content'], ENT_QUOTES | ENT_HTML5 ), 'A Hidden catch shows when it was caught, but not where.' );
		$this->assertStringContainsString( '<p>Yellow Perch · ' . $this->date_written( 1 ) . '</p>', html_entity_decode( $this->item( $at_hidden )['content'], ENT_QUOTES | ENT_HTML5 ), 'A catch at a Hidden location is Hidden too.' );
		$this->assertStringContainsString( '<p>Bluegill · Mill Pond · ' . $this->date_written( 1 ) . '</p>', html_entity_decode( $this->item( $named )['content'], ENT_QUOTES | ENT_HTML5 ), 'One that shows its location name gives it.' );
		$feed = html_entity_decode( $this->request_feed( home_url( '/feed/' ) ), ENT_QUOTES | ENT_HTML5 );
		foreach ( array( 'Breakwater', 'Hushwater', '12.345', '45.678', '13.579', '46.802' ) as $place ) {
			$this->assertStringNotContainsString( $place, $feed, 'The feed shows nothing of where a Hidden catch was made.' );
		}
	}

	public function test_a_lone_catch_is_dated_when_first_published_and_a_back_filled_one_stays_out(): void {
		self::factory()->post->create(
			array(
				'post_title' => 'Ice-out plans',
				'post_date'  => wp_date( 'Y-m-d H:i:s', strtotime( '-2 days' ) ),
			)
		);
		$catch_id = $this->publish_catch( $this->caught( 'Walleye', 5 ) + array( 'title' => 'Late-published walleye' ) );
		$within   = $this->publish_catch( $this->fished( '-30 days +1 hour' ) + array( 'title' => 'Just in time' ) );
		$past     = $this->publish_catch( $this->fished( '-30 days -1 hour' ) + array( 'title' => 'Last season\'s pike' ) );
		$this->wait_for_the_next_second();
		self::factory()->post->create( array( 'post_title' => 'A new reel' ) );

		$items = $this->main_feed_items();
		$this->assertSame( array( 'A new reel', 'Just in time', 'Late-published walleye', 'Ice-out plans' ), array_column( $items, 'title' ), 'Fished before the older post but published after it, a lone catch comes before it. One first published more than 30 days after it was fished stays out.' );
		$this->assertSame( First_Published::of( $catch_id )->format( 'D, d M Y H:i:s +0000' ), $items[2]['date'], 'It\'s dated when it was first published, not when it was fished.' );
		$this->assertSame( 'publish', get_post_status( $past ), 'The back-filled catch is on the site.' );
		$this->assertIsInt( $within );
	}

	public function test_a_lone_catch_that_joins_a_session_leaves_the_feed_and_nothing_goes_out_again(): void {
		$session_id = $this->publish_session(
			array(
				'local_date' => $this->days_ago( 1 ),
				'location'   => 'Breakwater Light',
			)
		);
		$this->wait_for_the_next_second();
		$catch_id = $this->publish_catch( $this->caught( 'Walleye', 1 ) );
		$went_out = $this->item( $session_id )['date'];
		$this->assertSame( array( get_the_title( $catch_id ), get_the_title( $session_id ) ), $this->titles() );

		$this->wait_for_the_next_second();
		$this->assertTrue( Sessions::add_catches( $session_id, array( $catch_id ) ) );

		$this->assertSame( array( get_the_title( $session_id ) ), $this->titles(), 'The catch leaves the feed.' );
		$item = $this->item( $session_id );
		$this->assertStringContainsString( get_permalink( $catch_id ), $item['content'], 'The session\'s item lists it.' );
		$this->assertSame( $went_out, $item['date'], 'The session went out already, so nothing goes out again.' );
	}

	public function test_a_catch_taken_out_of_its_session_becomes_lone_at_its_first_published_date(): void {
		$session_id = $this->publish_session(
			array(
				'local_date' => $this->days_ago( 1 ),
				'location'   => 'Breakwater Light',
			)
		);
		$this->wait_for_the_next_second();
		$catch_id        = $this->publish_catch( $this->caught( 'Walleye', 1 ) + array( 'session' => $session_id ) );
		$first_published = First_Published::of( $catch_id );
		$this->assertSame( array( get_the_title( $session_id ) ), $this->titles() );

		$this->wait_for_the_next_second();
		self::factory()->post->create( array( 'post_title' => 'A new reel' ) );
		$this->wait_for_the_next_second();
		$this->assertTrue( Catches::update( $catch_id, array( 'session' => 0 ) ) );

		$this->assertSame( array( 'A new reel', get_the_title( $catch_id ), get_the_title( $session_id ) ), $this->titles(), 'It goes out on its own, placed when it was first published, before the post published since.' );
		$this->assertSame( $first_published->format( 'D, d M Y H:i:s +0000' ), $this->item( $catch_id )['date'], 'It keeps its first-published moment.' );
		$this->assertStringContainsString( 'No catches', $this->item( $session_id )['content'] );
	}

	public function test_under_excerpt_a_lone_catchs_item_is_a_short_summary_of_its_facts_and_notes(): void {
		update_option( 'rss_use_excerpt', '1' );
		$noted = $this->publish_catch(
			$this->caught( 'Walleye', 2 ) + array(
				'title'            => 'First light walleye',
				'local_time'       => '07:10',
				'length_cm'        => 60.96,
				'kept_or_released' => 'released',
				'location'         => 'Breakwater Light',
				'notes'            => 'Worked the breakline at first light.',
			)
		);
		$plain = $this->publish_catch( $this->caught( 'Yellow Perch', 3 ) );

		$this->assertSame( 'Walleye · 24 in · Released · Breakwater Light · ' . $this->date_written( 2 ) . ' at 7:10 am. Worked the breakline at first light.', $this->item( $noted )['description'], 'It holds its facts and the start of its notes.' );
		$this->assertSame( 'Yellow Perch · ' . $this->date_written( 3 ) . '.', $this->item( $plain )['description'] );
		$this->assertSame( '', $this->item( $noted )['content'], 'It has no full text.' );

		update_option( 'rss_use_excerpt', '0' );
		$this->assertSame( 'Walleye · 24 in · Released · Breakwater Light · ' . $this->date_written( 2 ) . ' at 7:10 am. Worked the breakline at first light.', $this->item( $noted )['description'], 'Under Full text, the item\'s summary is the same.' );
		$this->assertStringContainsString( 'See the catch →', $this->item( $noted )['content'] );
	}

	/**
	 * A catch's fields: its species, and its date, so many days ago.
	 *
	 * @param string $species Its species.
	 * @param int    $days    How many days ago it was caught.
	 * @return array<string, mixed> Its fields, as Catches::create() takes them.
	 */
	private function caught( string $species, int $days ): array {
		return array(
			'species'    => $species,
			'local_date' => $this->days_ago( $days ),
		);
	}

	/**
	 * A Northern Pike's fields, caught so long ago.
	 *
	 * @param string $ago How long ago it was caught, as strtotime() reads it, such as -30 days.
	 * @return array<string, string> Its species, local_date and local_time.
	 */
	private function fished( string $ago ): array {
		$caught = (int) strtotime( $ago );

		return array(
			'species'    => 'Northern Pike',
			'local_date' => wp_date( 'Y-m-d', $caught ),
			'local_time' => wp_date( 'H:i', $caught ),
		);
	}

	/**
	 * The date so many days ago (see days_ago()) as the site writes dates: its default, such as
	 * December 11, 2026.
	 *
	 * @param int $days How many days ago.
	 */
	private function date_written( int $days ): string {
		return gmdate( 'F j, Y', (int) strtotime( $this->days_ago( $days ) . ' 12:00 UTC' ) );
	}

	/**
	 * The titles of the main feed's items, in order.
	 *
	 * @return string[]
	 */
	private function titles(): array {
		return array_column( $this->main_feed_items(), 'title' );
	}

	/**
	 * A catch's or session's item in the main feed.
	 *
	 * @param int $record_id The record's ID.
	 * @return array{title: string, link: string, date: string, description: string, content: string} The item.
	 */
	private function item( int $record_id ): array {
		$items = array_column( $this->main_feed_items(), null, 'link' );
		$this->assertArrayHasKey( get_permalink( $record_id ), $items, 'The record should go out in the main feed.' );

		return $items[ get_permalink( $record_id ) ];
	}
}
