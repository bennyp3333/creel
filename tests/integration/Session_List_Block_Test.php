<?php
/**
 * Tests for the Session list block.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Locations;
use Creel\Sessions;

/**
 * The Session list block shows fishing sessions as cards: the latest few, or sessions the angler
 * chooses, in the order picked. Each card shows the session's cover, title, date, location (unless
 * it's Hidden), how many catches it has and their species, and the start of its story. Visitors
 * only ever see published sessions; an editor's preview shows a chosen draft, saying so.
 *
 * The photos here are made up, with fake positions out at sea.
 */
final class Session_List_Block_Test extends Journal_Test_Case {

	public function set_up(): void {
		parent::set_up();
		update_option( 'date_format', 'F j, Y' );
		$this->sign_in_as( 'administrator' );
	}

	public function test_a_session_list_shows_the_latest_published_sessions_newest_first(): void {
		$oldest = $this->publish_session( array( 'local_date' => '2026-06-01' ) );
		$newest = $this->publish_session( array( 'local_date' => '2026-06-20' ) );
		Sessions::create( array( 'local_date' => '2026-06-25' ) );
		$middle = $this->publish_session( array( 'local_date' => '2026-06-10' ) );

		$this->assertSame( array( $newest, $middle ), $this->listed( $this->page_holding( '<!-- wp:creel/session-list {"count":2} /-->' ) ) );
		$this->assertSame( array( $newest, $middle, $oldest ), $this->listed( $this->page_holding( '<!-- wp:creel/session-list {"count":0} /-->' ) ), 'A count of 0 is every session.' );
	}

	public function test_a_card_shows_the_cover_title_date_location_catches_and_the_start_of_the_story(): void {
		$session_id = $this->publish_session(
			array(
				'local_date' => '2026-06-14',
				'location'   => 'Breakwater Light',
				'story'      => "<p>Fog until <strong>nine</strong>, then the walleye turned on along the breakline.</p>\n\n"
					. "[caption id=\"\" align=\"alignnone\" width=\"300\"]<img src=\"boat.jpg\" alt=\"\"> The boat at dawn[/caption]\n\n"
					. str_repeat( 'Cast after cast. ', 20 ) . 'Packed up at noon.',
			)
		);
		$this->catch_in( $session_id, '06:30', array(), 'first-walleye.jpg' );
		$this->catch_in( $session_id, '07:00', array( 'species' => 'Yellow Perch' ) );
		$this->catch_in(
			$session_id,
			'07:30',
			array(
				'species'       => 'Northern Pike',
				'privacy_level' => 'hidden',
			)
		);
		$this->catch_in( $session_id, '08:00' );

		$card = $this->card( $this->page_holding( '<!-- wp:creel/session-list /-->' ) );

		$this->assertStringContainsString( 'first-walleye', $card, 'Its cover is its first catch\'s.' );
		$this->assertStringContainsString( '>' . esc_html( get_the_title( $session_id ) ) . '</a>', $card );
		$this->assertStringContainsString( '<time datetime="2026-06-14">June 14, 2026</time>', $card );
		$this->assertStringContainsString( 'Breakwater Light', $card );
		$this->assertStringContainsString( '3 catches · Walleye, Yellow Perch', $card, 'The Hidden catch isn\'t counted.' );
		$this->assertStringNotContainsString( 'Northern Pike', $card );
		$this->assertSame( 1, preg_match( '#<p class="creel-session-card-story">([^<]*)</p>#', $card, $story ), 'The story\'s start is plain text.' );
		$this->assertStringStartsWith( 'Fog until nine, then the walleye turned on along the breakline. Cast after cast.', $story[1], 'A caption isn\'t part of it.' );
		$this->assertStringEndsWith( '…', $story[1] );
		$this->assertStringNotContainsString( 'Packed up at noon', $story[1] );
	}

	public function test_a_card_says_how_many_catches_even_none(): void {
		$one  = $this->publish_session( array( 'local_date' => '2026-06-14' ) );
		$none = $this->publish_session( array( 'local_date' => '2026-06-13' ) );
		$this->catch_in( $one, '06:30' );

		$cards = $this->page_holding( '<!-- wp:creel/session-list /-->' );

		$this->assertStringContainsString( '1 catch · Walleye', $this->card( $cards, $one ) );
		$this->assertStringContainsString( 'No catches', $this->card( $cards, $none ) );
		$this->assertStringNotContainsString( 'creel-session-card-story', $this->card( $cards, $none ), 'A session with no story shows none.' );
	}

	public function test_a_session_at_a_hidden_location_shows_no_location(): void {
		$location_id = Locations::create( 'Hushwater Pond', array( 'privacy_level' => 'hidden' ) );
		$session_id  = $this->publish_session(
			array(
				'local_date' => '2026-06-14',
				'location'   => $location_id,
			)
		);
		$this->catch_in( $session_id, '06:30', array( 'location' => $location_id ) );

		$page = $this->page_holding( '<!-- wp:creel/session-list /-->' );

		$this->assertSame( array( $session_id ), $this->listed( $page ) );
		$this->assertStringNotContainsString( 'Hushwater', $page );
		$this->assertStringContainsString( 'No catches', $this->card( $page ), 'Its catch at the Hidden location is Hidden too.' );
	}

	public function test_visitors_see_only_the_published_chosen_sessions_in_the_order_picked_however_many(): void {
		$chosen = $this->chosen_sessions();

		$list = $this->page_holding( '<!-- wp:creel/session-list {"source":"chosen","count":1,"sessionIds":' . wp_json_encode( array_values( $chosen ) ) . '} /-->' );

		$this->assertSame( array( $chosen['later'], $chosen['earlier'] ), $this->listed( $list ) );
		$this->assertStringNotContainsString( 'Not published', $list );
		$this->assertStringNotContainsString( 'Draft session', $list );
	}

	public function test_in_the_editor_an_unpublished_chosen_session_says_visitors_wont_see_it(): void {
		$chosen = $this->chosen_sessions();

		$preview = $this->preview_block(
			'creel/session-list',
			array(
				'source'     => 'chosen',
				'sessionIds' => array_values( $chosen ),
			)
		);

		$this->assertSame( array( $chosen['later'], $chosen['draft'], $chosen['earlier'], $chosen['trashed'] ), $this->listed( $preview ) );
		$this->assertSame( 2, substr_count( html_entity_decode( $preview, ENT_QUOTES ), 'Not published: visitors won\'t see this' ), 'The draft and the trashed session say so, and the published ones don\'t.' );
	}

	public function test_only_creels_editors_preview_unpublished_sessions(): void {
		$chosen = $this->chosen_sessions();
		$this->sign_in_as( 'contributor' );

		$preview = $this->preview_block(
			'creel/session-list',
			array(
				'source'     => 'chosen',
				'sessionIds' => array_values( $chosen ),
			)
		);

		$this->assertSame( array( $chosen['later'], $chosen['earlier'] ), $this->listed( $preview ) );
		$this->assertStringNotContainsString( 'Draft session', $preview );
	}

	public function test_a_session_list_with_nothing_to_show_prints_nothing_and_in_the_editor_says_what_goes_there(): void {
		$draft = Sessions::create( array( 'local_date' => '2026-06-08' ) );

		$this->assertStringNotContainsString( 'wp-block-creel-session-list', $this->page_holding( '<!-- wp:creel/session-list /--><!-- wp:creel/session-list {"source":"chosen","sessionIds":[' . $draft . ']} /-->' ) );
		$this->sign_in_as( 'administrator' );
		foreach ( array(
			'latest' => 'Your latest published fishing sessions show here',
			'chosen' => 'The fishing sessions you choose show here',
		) as $source => $said ) {
			$preview = $this->preview_block( 'creel/session-list', array( 'source' => $source ) );

			$this->assertStringContainsString( 'wp-block-creel-session-list', $preview, $source );
			$this->assertStringContainsString( $said, $preview, $source );
		}
	}

	/**
	 * Sessions to choose, by what they are: published ones, a draft, one in the Trash, and one
	 * deleted for good. The later published one comes first, as the angler picked them.
	 *
	 * @return array<string, int> Their IDs.
	 */
	private function chosen_sessions(): array {
		$sessions = array(
			'later'   => $this->publish_session( array( 'local_date' => '2026-06-10' ) ),
			'draft'   => Sessions::create(
				array(
					'local_date' => '2026-06-08',
					'title'      => 'Draft session',
				)
			),
			'earlier' => $this->publish_session( array( 'local_date' => '2026-06-03' ) ),
			'trashed' => $this->publish_session( array( 'local_date' => '2026-06-05' ) ),
			'deleted' => $this->publish_session( array( 'local_date' => '2026-06-06' ) ),
		);
		wp_trash_post( $sessions['trashed'] );
		wp_delete_post( $sessions['deleted'], true );

		return $sessions;
	}

	/**
	 * Adds a published catch to a fishing session, on its date.
	 *
	 * @param int                  $session_id The session's ID.
	 * @param string               $local_time When it was caught, as HH:MM.
	 * @param array<string, mixed> $fields     Its other fields.
	 * @param string               $photo      The name of a photo to give it, if any.
	 * @return int The catch's ID.
	 */
	private function catch_in( int $session_id, string $local_time, array $fields = array(), string $photo = '' ): int {
		$catch_id = Catches::create(
			$fields + array(
				'species'    => 'Walleye',
				'session'    => $session_id,
				'local_date' => Sessions::get( $session_id )->local_date,
				'local_time' => $local_time,
				// As the photos say, so they keep the catches in the order caught.
				'utc_offset' => '-05:00',
			)
		);
		$this->assertIsInt( $catch_id );
		if ( '' !== $photo ) {
			$this->add_file_to( $this->catch_photo( image_id: md5( $photo ) ), $photo, $catch_id );
		}
		$this->assertTrue( Catches::publish( $catch_id ) );

		return $catch_id;
	}

	/**
	 * A session's card on a page.
	 *
	 * @param string $html       The page.
	 * @param int    $session_id The session, or 0 for the page's only card.
	 * @return string The card's HTML.
	 */
	private function card( string $html, int $session_id = 0 ): string {
		preg_match_all( '#<li class="creel-session-card"[^>]*>.*?</li>#s', $html, $cards );
		if ( ! $session_id ) {
			$this->assertCount( 1, $cards[0], 'The page should have one card.' );

			return $cards[0][0];
		}
		foreach ( $cards[0] as $card ) {
			if ( array( $session_id ) === $this->listed( $card ) ) {
				return $card;
			}
		}
		$this->fail( "The page should have a card for session {$session_id}." );
	}

	/**
	 * The sessions a page's cards link to, in order.
	 *
	 * @param string $html The page.
	 * @return int[] The sessions' IDs.
	 */
	private function listed( string $html ): array {
		$sessions = array();
		foreach ( get_posts(
			array(
				'post_type'      => Sessions::POST_TYPE,
				'post_status'    => array( 'publish', 'draft', 'trash' ),
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		) as $session_id ) {
			$sessions[ (string) get_permalink( $session_id ) ] = $session_id;
		}
		preg_match_all( '#class="creel-session-card-title"><a href="([^"]+)"#', $html, $links );

		return array_map( static fn( string $link ): int => $sessions[ html_entity_decode( $link ) ] ?? 0, $links[1] );
	}
}
