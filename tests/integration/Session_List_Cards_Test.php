<?php
/**
 * Tests for the Session list's cards.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Locations;
use Creel\Sessions;
use Creel\Starting_Content;

/**
 * A session card shows its text over the photo, all inside one link: the date in a top corner, and
 * at its foot the location, or the title the angler gave with the location under it, then how many
 * catches and of which species. The story is left off: it's on the session's page.
 */
final class Session_List_Cards_Test extends Journal_Test_Case {

	public function set_up(): void {
		parent::set_up();
		update_option( 'date_format', 'F j, Y' );
		// Photos are added as the angler adds them.
		$this->sign_in_as( 'administrator' );
	}

	public function test_a_card_shows_the_date_in_a_top_corner_and_the_location_and_catches_at_its_foot(): void {
		$session_id = $this->publish_session(
			array(
				'local_date' => '2025-11-15',
				'location'   => 'Breakwater Light',
				'story'      => '<p>Fog until nine, then the walleye turned on.</p>',
			)
		);
		$this->catch_in( $session_id, '06:30', array(), 'dawn-walleye.jpg' );
		$this->catch_in( $session_id, '07:00', array( 'species' => 'Yellow Perch' ) );

		$card = $this->cards( $this->page_holding( '<!-- wp:creel/session-list /-->' ) )[0];

		$links = $this->find( $card, './/a' );
		$this->assertCount( 1, $links, 'The whole card is one link.' );
		$this->assertSame( get_permalink( $session_id ), $links[0]->getAttribute( 'href' ) );
		$this->assertStringContainsString( 'dawn-walleye', $this->find( $card, './/*[' . $this->has_class( 'creel-session-card-cover' ) . ']//img' )[0]->getAttribute( 'src' ), 'Its cover is its first catch\'s.' );
		$this->assertSame( 'Nov 15, 2025', $this->text_of( $this->part( $card, 'top' ) ), 'Another year\'s date is short, with its year.' );
		$this->assertSame( '2025-11-15', $this->find( $card, './/time' )[0]->getAttribute( 'datetime' ) );
		$this->assertSame( array( 'Breakwater Light', '2 catches · Walleye, Yellow Perch' ), $this->lines( $this->part( $card, 'foot' ) ), 'The made title is the location and date, which the card doesn\'t repeat.' );
		$this->assertStringNotContainsString( 'Fog until nine', $this->text_of( $card ), 'The story is left off.' );
	}

	public function test_a_title_the_angler_gave_shows_with_the_location_under_it(): void {
		$at_the_light = $this->publish_session(
			array(
				'local_date' => current_time( 'Y' ) . '-01-05',
				'title'      => 'Opening morning',
				'location'   => 'Breakwater Light',
			)
		);
		$hidden       = $this->publish_session(
			array(
				'local_date' => current_time( 'Y' ) . '-01-04',
				'title'      => 'Secret spot',
				'location'   => Locations::create( 'Hushwater Pond', array( 'privacy_level' => 'hidden' ) ),
			)
		);
		$this->catch_in( $at_the_light, '06:30' );

		$cards = $this->cards( $this->page_holding( '<!-- wp:creel/session-list /-->' ) );

		$this->assertSame( 'Jan 5', $this->text_of( $this->part( $cards[0], 'top' ) ), 'This year\'s date leaves the year off.' );
		$this->assertSame( array( 'Opening morning', 'Breakwater Light', '1 catch · Walleye' ), $this->lines( $this->part( $cards[0], 'foot' ) ) );
		$this->assertSame( array( 'Secret spot', 'No catches' ), $this->lines( $this->part( $cards[1], 'foot' ) ), 'A Hidden location isn\'t named under it.' );
	}

	public function test_at_a_hidden_location_the_card_shows_the_date_in_its_corner_and_the_catches_first(): void {
		$location_id = Locations::create( 'Hushwater Pond', array( 'privacy_level' => 'hidden' ) );
		$session_id  = $this->publish_session(
			array(
				'local_date' => '2025-06-14',
				'location'   => $location_id,
			)
		);
		$this->catch_in( $session_id, '06:30', array( 'location' => 'Breakwater Light' ) );

		$page = $this->page_holding( '<!-- wp:creel/session-list /-->' );
		$card = $this->cards( $page )[0];

		$this->assertSame( '14 Jun 2025', get_the_title( $session_id ), 'The made title is only the date.' );
		$this->assertSame( 'Jun 14, 2025', $this->text_of( $this->part( $card, 'top' ) ) );
		$this->assertSame( array( '1 catch · Walleye' ), $this->lines( $this->part( $card, 'foot' ) ) );
		$this->assertStringNotContainsString( 'Hushwater', $page );
	}

	public function test_each_session_list_sets_its_columns_and_card_shape(): void {
		$session_id = $this->publish_session( array( 'local_date' => '2026-06-03' ) );
		$chosen     = array(
			'source'     => 'chosen',
			'sessionIds' => array( $session_id ),
		);
		$list       = static fn( array $settings ): string => '<!-- wp:creel/session-list ' . wp_json_encode( $settings + $chosen ) . ' /-->';

		$page = $this->page_holding(
			$list( array() )
			. $list( array( 'columns' => 6 ) )
			. $list( array( 'columns' => 2 ) )
			. $list( array( 'columns' => 9 ) )
			. $list( array( 'columns' => 1 ) )
			. $list( array( 'cardShape' => '4:3' ) )
			. $list( array( 'cardShape' => '1:1' ) )
			. $list( array( 'cardShape' => '9:16' ) )
			. $list( array( 'cardShape' => '3:2' ) )
		);

		preg_match_all( '#<ul class="creel-session-cards ([^"]*)"#', $page, $lists );
		$this->assertSame(
			array(
				'is-shape-3-4 is-columns-4',
				'is-shape-3-4 is-columns-6',
				'is-shape-3-4 is-columns-2',
				'is-shape-3-4 is-columns-4',
				'is-shape-3-4 is-columns-4',
				'is-shape-4-3 is-columns-4',
				'is-shape-1-1 is-columns-4',
				'is-shape-9-16 is-columns-4',
				'is-shape-3-4 is-columns-4',
			),
			$lists[1],
			'A setting out of range takes the default.'
		);
	}

	public function test_the_block_takes_columns_from_2_to_6_and_a_card_shape_both_as_the_catch_lists(): void {
		$registered = WP_Block_Type_Registry::get_instance()->get_registered( 'creel/session-list' )->attributes;
		$catch_list = WP_Block_Type_Registry::get_instance()->get_registered( 'creel/catch-list' )->attributes;

		$this->assertSame(
			array(
				'type'    => 'integer',
				'minimum' => 2,
				'maximum' => 6,
				'default' => 4,
			),
			$registered['columns']
		);
		$this->assertSame( '3:4', $registered['cardShape']['default'] );
		$this->assertSame( $catch_list['cardShape'], $registered['cardShape'], 'The same shapes as the Catch list\'s.' );
	}

	public function test_in_the_editor_an_unpublished_sessions_card_carries_a_chip_in_its_top_corner(): void {
		$published = $this->publish_session( array( 'local_date' => current_time( 'Y' ) . '-06-10' ) );
		$draft     = Sessions::create( array( 'local_date' => current_time( 'Y' ) . '-06-08' ) );

		$cards = $this->cards(
			$this->preview_block(
				'creel/session-list',
				array(
					'source'     => 'chosen',
					'sessionIds' => array( $published, $draft ),
				)
			)
		);

		$chip = './/a//*[' . $this->has_class( 'creel-session-card-top' ) . ']/*[' . $this->has_class( 'creel-session-card-chip' ) . ']';
		$this->assertSame( array(), $this->find( $cards[0], $chip ) );
		$this->assertCount( 1, $this->find( $cards[1], $chip ) );
		$this->assertSame( 'Not published', $this->text_of( $this->find( $cards[1], $chip )[0] ) );
	}

	public function test_the_sessions_page_shows_12_cards_a_load_at_4_columns(): void {
		$this->activate_fresh_journal();
		foreach ( range( 1, 13 ) as $day ) {
			$this->publish_session( array( 'local_date' => sprintf( '2026-06-%02d', $day ) ) );
		}

		$page = $this->request_page( get_permalink( Starting_Content::sessions_page() ) )['html'];

		$this->assertStringContainsString( '<ul class="creel-session-cards is-shape-3-4 is-columns-4">', $page );
		$this->assertCount( 12, $this->cards( $page ) );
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
	 * The session cards on a page, as DOM elements.
	 *
	 * @param string $html The page.
	 * @return array<int, DOMElement> Its cards, in order.
	 */
	private function cards( string $html ): array {
		$document = new DOMDocument();
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $this->section( 'session-list', $html ), LIBXML_NOERROR | LIBXML_NOWARNING );

		return iterator_to_array( ( new DOMXPath( $document ) )->query( '//li[' . $this->has_class( 'creel-session-card' ) . ']' ) );
	}

	/**
	 * A part of a card's text over the photo: the top corners or the foot.
	 *
	 * @param DOMElement $card The card.
	 * @param string     $part top or foot.
	 */
	private function part( DOMElement $card, string $part ): DOMElement {
		$found = $this->find( $card, './/*[' . $this->has_class( 'creel-session-card-' . $part ) . ']' );
		$this->assertCount( 1, $found, "The card should have one {$part}." );

		return $found[0];
	}

	/**
	 * The lines of a card's foot, in order.
	 *
	 * @param DOMElement $foot The foot.
	 * @return string[] Each line's text.
	 */
	private function lines( DOMElement $foot ): array {
		$lines = array();
		foreach ( $this->find( $foot, './*' ) as $line ) {
			$lines[] = $this->text_of( $line );
		}

		return $lines;
	}
}
