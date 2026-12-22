<?php
/**
 * Tests for the Fishing session block's link card on a catch's page.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Privacy_Rules;

/**
 * On a catch's page, the Fishing session block links to its session with a link card (decided in
 * #178): one link in the chip look, holding creel's calendar, the session's title, a line under it
 * with its times and catches, and a › at its end. The date leads that line only when the angler
 * gave the session its title, as a made title already holds it. The times are written as
 * elsewhere, one time when the session starts and ends together, and the catches are counted as a
 * Session list card counts them. The card takes the card style picked on the block (Tint by
 * default; blocks/look.css draws each), and the block's "Fishing session" heading and "Other
 * catches in this session" stay as they were.
 */
final class Fishing_Session_Link_Card_Test extends Journal_Test_Case {

	use Chip_Reading;

	public function set_up(): void {
		parent::set_up();
		update_option( 'date_format', 'F j, Y' );
		update_option( 'time_format', 'g:i a' );
	}

	public function test_the_link_card_is_one_link_to_the_session_with_the_calendar_its_title_its_times_and_catches_and_a_chevron(): void {
		$session_id = $this->publish_session(
			array(
				'local_date' => '2026-11-28',
				'start_time' => '06:10',
				'end_time'   => '11:40',
				'location'   => 'Cedar Lake',
			)
		);
		$catch_id   = $this->catch_in( $session_id, array() );
		$this->catch_in( $session_id, array( 'species' => 'Yellow Perch' ) );

		$card = $this->link_card( $this->page_as_visitor( $catch_id ) );

		$this->assertSame(
			array(
				'icon'   => 'calendar',
				'title'  => 'Cedar Lake · 28 Nov 2026',
				'line'   => '6:10 am to 11:40 am · 2 catches',
				'arrow'  => '›',
				'href'   => get_permalink( $session_id ),
				// Tint, the default: no style is picked.
				'within' => '',
			),
			$card
		);
	}

	/**
	 * Sessions' titles and times, and the card's title and line for a session of one catch.
	 *
	 * @return array<string, array{0: array<string, string>, 1: string, 2: string}>
	 */
	public function sessions(): array {
		$times = array(
			'start_time' => '06:10',
			'end_time'   => '11:40',
		);

		return array(
			'a title of its own: the date leads'     => array( array( 'title' => 'Opening morning on the ice' ) + $times, 'Opening morning on the ice', 'Sat 28 Nov 2026 · 6:10 am to 11:40 am · 1 catch' ),
			'starting and ending together: one time' => array(
				array(
					'start_time' => '06:10',
					'end_time'   => '06:10',
				),
				'Cedar Lake · 28 Nov 2026',
				'6:10 am · 1 catch',
			),
			'only a start'                           => array( array( 'start_time' => '06:10' ), 'Cedar Lake · 28 Nov 2026', 'from 6:10 am · 1 catch' ),
			'no times: only the catches'             => array( array(), 'Cedar Lake · 28 Nov 2026', '1 catch' ),
			'a title of its own and no times'        => array( array( 'title' => 'Opening morning on the ice' ), 'Opening morning on the ice', 'Sat 28 Nov 2026 · 1 catch' ),
			'an end after midnight: on the next day' => array(
				array(
					'start_time' => '22:00',
					'end_time'   => '02:00',
				),
				'Cedar Lake · 28 Nov 2026',
				'10:00 pm to 2:00 am the next day · 1 catch',
			),
		);
	}

	/**
	 * The card's title and line for each kind of session.
	 *
	 * @dataProvider sessions
	 *
	 * @param array<string, string> $fields The session's title and times.
	 * @param string                $title  The card's title.
	 * @param string                $line   The card's line.
	 */
	public function test_the_card_gives_the_date_only_with_a_title_of_its_own_and_the_times_as_elsewhere( array $fields, string $title, string $line ): void {
		$session_id = $this->publish_session(
			$fields + array(
				'local_date' => '2026-11-28',
				'location'   => 'Cedar Lake',
			)
		);
		$catch_id   = $this->catch_in( $session_id, array() );

		$card = $this->link_card( $this->page_as_visitor( $catch_id ) );

		$this->assertSame( array( $title, $line ), array( $card['title'], $card['line'] ) );
	}

	public function test_the_card_counts_only_the_catches_the_public_sees(): void {
		$session_id = $this->publish_session(
			array(
				'local_date' => '2026-11-28',
				'location'   => 'Cedar Lake',
			)
		);
		$catch_id   = $this->catch_in( $session_id, array() );
		$this->catch_in( $session_id, array( 'species' => 'Yellow Perch' ) );
		// A draft, a catch in the Trash and a Hidden catch: none of them is seen.
		Catches::create(
			array(
				'species'    => 'Northern Pike',
				'local_date' => '2026-11-28',
				'session'    => $session_id,
			)
		);
		wp_trash_post( $this->catch_in( $session_id, array() ) );
		$this->catch_in( $session_id, array( 'privacy_level' => Privacy_Rules::HIDDEN ) );

		$this->assertSame( '2 catches', $this->link_card( $this->page_as_visitor( $catch_id ) )['line'] );
	}

	public function test_the_fishing_session_block_offers_tint_outline_and_accent_with_tint_the_default(): void {
		$styles = WP_Block_Styles_Registry::get_instance()->get_registered_styles_for_block( 'creel/fishing-session' );

		$this->assertSame(
			array(
				'tint'    => 'Tint',
				'outline' => 'Outline',
				'accent'  => 'Accent',
			),
			array_column( $styles, 'label', 'name' )
		);
		$this->assertSame( array( 'tint' ), array_keys( wp_list_filter( array_column( $styles, null, 'name' ), array( 'is_default' => true ) ) ), 'Tint should be the default.' );
	}

	public function test_the_card_takes_the_card_style_picked_on_the_block(): void {
		$session_id = $this->publish_session( array( 'local_date' => '2026-11-28' ) );
		$catch_id   = $this->catch_in( $session_id, array() );

		foreach ( array( 'tint', 'outline', 'accent' ) as $style ) {
			$this->customise_catch_layout( '<!-- wp:creel/fishing-session {"className":"is-style-' . $style . '"} /-->' );

			$this->assertSame( $style, $this->link_card( $this->page_as_visitor( $catch_id ) )['within'], "In the {$style} style." );
		}
	}

	public function test_the_heading_and_other_catches_in_this_session_stay_as_they_are(): void {
		$session_id = $this->publish_session( array( 'local_date' => '2026-11-28' ) );
		$catch_id   = $this->catch_in( $session_id, array() );
		$other      = $this->catch_in( $session_id, array( 'title' => 'Second walleye' ) );

		$section = $this->section( 'fishing-session', $this->page_as_visitor( $catch_id ) );

		$this->assertMatchesRegularExpression(
			'#^<div[^>]*>\s*<h2>Fishing session</h2>\s*<a class="creel-chip creel-session-link".*</a>\s*<h3>Other catches in this session</h3>\s*<div[^>]*wp-block-creel-catch-list#s',
			$section,
			'The heading, the card, then the other catches under their heading.'
		);
		$this->assertStringContainsString( 'href="' . esc_url( get_permalink( $other ) ) . '"', $section );
	}

	public function test_the_fishing_session_block_alone_loads_the_cards_look(): void {
		$session_id = $this->publish_session( array( 'local_date' => '2026-11-28' ) );
		$catch_id   = $this->catch_in( $session_id, array() );

		$this->customise_catch_layout( '<!-- wp:creel/fishing-session /-->' );

		$this->assertMatchesRegularExpression( '#id=[\'"]creel-look-(?:inline-)?css[\'"]#', $this->page_as_visitor( $catch_id ) );
	}

	public function test_in_the_site_editor_the_block_shows_a_link_card_where_the_session_goes_so_its_card_style_shows(): void {
		$this->sign_in_as( 'administrator' );

		$preview = $this->preview_block( 'creel/fishing-session', array( 'className' => 'is-style-accent' ) );

		$document = new DOMDocument();
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $preview, LIBXML_NOERROR | LIBXML_NOWARNING );
		$block = ( new DOMXPath( $document ) )->query( '//*[' . $this->has_class( 'wp-block-creel-fishing-session' ) . ']' )->item( 0 );
		$this->assertInstanceOf( DOMElement::class, $block );
		$this->assertContains( 'is-style-accent', $this->classes( $block ) );
		$cards = $this->find( $block, './/*[' . $this->has_class( 'creel-session-link' ) . ']' );
		$this->assertCount( 1, $cards, 'It should show a link card.' );
		$this->assertSame( 'The catch\'s fishing session', $this->text_of( $this->find( $cards[0], './/*[' . $this->has_class( 'creel-session-link-title' ) . ']' )[0] ) );
		$this->assertSame( array(), $this->find( $block, './/a[@href]' ), 'It goes nowhere in the editor.' );
		$this->assertStringContainsString( 'Fishing session', $this->text_of( $block ) );
		$this->assertStringContainsString( 'Other catches in this session', $this->text_of( $block ) );
	}

	/**
	 * Adds a published catch to a session.
	 *
	 * @param int                  $session_id The session's ID.
	 * @param array<string, mixed> $fields     The catch's other fields.
	 * @return int The catch's ID.
	 */
	private function catch_in( int $session_id, array $fields ): int {
		return $this->publish_catch(
			$fields + array(
				'species'    => 'Walleye',
				'local_date' => '2026-11-28',
				'session'    => $session_id,
			)
		);
	}

	/**
	 * The Fishing session block's link card on a page: one chip (see Chip_Reading::read_chip()),
	 * the section's only link to the session, holding its icon, then its words, the title over
	 * the line, then a › that screen readers skip.
	 *
	 * @param string $html The page.
	 * @return array{icon: string, title: string, line: string, arrow: string, href: string, within: string}
	 */
	private function link_card( string $html ): array {
		$document = new DOMDocument();
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $this->section( 'fishing-session', $html ), LIBXML_NOERROR | LIBXML_NOWARNING );
		$cards = ( new DOMXPath( $document ) )->query( '//*[' . $this->has_class( 'creel-session-link' ) . ']' );
		$this->assertSame( 1, $cards->length, 'The block should hold one link card.' );
		$card = $cards->item( 0 );
		$this->assertInstanceOf( DOMElement::class, $card );
		$chip = $this->read_chip( $card );

		$links = ( new DOMXPath( $document ) )->query( '//a[@href="' . $chip['href'] . '"]' );
		$this->assertSame( 1, $links->length, 'The card should be the one link to the session.' );

		$parts = $this->find( $card, './*' );
		$this->assertCount( 3, $parts, 'The card should hold its icon, its words and its ›.' );
		list( , $words, $arrow ) = $parts;
		$lines                   = $this->find( $words, './*' );
		$this->assertCount( 2, $lines, 'Its words should be its title over its line.' );
		$this->assertContains( 'creel-session-link-title', $this->classes( $lines[0] ) );
		$this->assertContains( 'creel-session-link-line', $this->classes( $lines[1] ) );
		$this->assertSame( 'true', $arrow->getAttribute( 'aria-hidden' ), 'Screen readers skip the ›.' );

		return array(
			'icon'   => $chip['icon'],
			'title'  => $this->text_of( $lines[0] ),
			'line'   => $this->text_of( $lines[1] ),
			'arrow'  => $this->text_of( $arrow ),
			'href'   => $chip['href'],
			'within' => $chip['within'],
		);
	}
}
