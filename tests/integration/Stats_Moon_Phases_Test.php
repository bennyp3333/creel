<?php
/**
 * Tests for the Stats page's graph of catches by moon phase: its card between Catches by month and
 * the species table, its eight columns, what each counts, its tooltips, the moons and names under
 * it, and its columns opening their catches on the Catches page.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catch_Filters;
use Creel\Catches;
use Creel\Settings;
use Creel\Starting_Content;

/**
 * The graph counts each published catch in the moon phase the Moon filter matches it on, for all
 * time or the year in view (decided in #225). The made-up catches have no time, so each takes the
 * moon at its date's noon: on June 21, 2026 it's in its first quarter, on June 29, 2026 and May
 * 12, 2025 full, and on July 14, 2026 new.
 */
final class Stats_Moon_Phases_Test extends Journal_Test_Case {

	/**
	 * The phases' short names under their columns, in the moon's order, as the tests name them.
	 */
	private const UNDER_COLUMNS = array(
		'new-moon'        => 'New / moon',
		'waxing-crescent' => 'Waxing / crescent',
		'first-quarter'   => 'First / quarter',
		'waxing-gibbous'  => 'Waxing / gibbous',
		'full-moon'       => 'Full / moon',
		'waning-gibbous'  => 'Waning / gibbous',
		'last-quarter'    => 'Last / quarter',
		'waning-crescent' => 'Waning / crescent',
	);

	public function set_up(): void {
		parent::set_up();
		$this->activate_fresh_journal();
	}

	public function test_a_card_of_its_own_between_catches_by_month_and_the_species_table_graphs_a_years_catches_by_moon_phase(): void {
		$this->journal();

		$card = $this->moon_card( $this->request_page( get_permalink( Starting_Content::stats_page() ) . '?year=2026' )['html'] );

		$this->assertSame( array( 'creel-card', 'is-style-tint', 'creel-stats-moon-phases' ), $this->classes( $card ), 'It\'s a card in the block\'s card style.' );
		$this->assertSame( array( 'first-quarter', 'Catches by moon phase' ), $this->heading( $card ) );
		$this->assertSame(
			array(
				'1' => '50%',
				'2' => '100%',
			),
			$this->scale_lines( $card ),
			'With two the most caught, a line at each catch, the top one at the graph\'s top.'
		);
		$no_catches = static fn( string $phase ): string => "No catches / {$phase}, 2026, a stub";
		$this->assertSame(
			array(
				'new-moon'        => '1 catch / New moon, 2026, 50% high',
				'waxing-crescent' => $no_catches( 'Waxing crescent' ),
				'first-quarter'   => '1 catch / First quarter, 2026, 50% high',
				'waxing-gibbous'  => $no_catches( 'Waxing gibbous' ),
				'full-moon'       => '2 catches / Full moon, 2026, 100% high',
				'waning-gibbous'  => $no_catches( 'Waning gibbous' ),
				'last-quarter'    => $no_catches( 'Last quarter' ),
				'waning-crescent' => $no_catches( 'Waning crescent' ),
			),
			$this->columns( $card ),
			'Eight phases in the moon\'s order, each with its count and phase for the pointer, the keyboard and screen readers.'
		);
		$this->assertSame( self::UNDER_COLUMNS, $this->under_columns( $card ), 'Under each column, its moon, then its name in two short lines.' );
		$this->assertCount( 2, $this->find( $card, './*' ), 'There\'s no line about the best phase, nor about catches with no date.' );
	}

	public function test_in_all_time_each_phase_sums_every_years_catches(): void {
		$this->journal();

		$card = $this->moon_card( $this->page_holding( '<!-- wp:creel/stats /-->' ) );

		$this->assertSame( array( 'first-quarter', 'Catches by moon phase' ), $this->heading( $card ) );
		$this->assertSame(
			array(
				'1' => '33.33%',
				'2' => '66.67%',
				'3' => '100%',
			),
			$this->scale_lines( $card )
		);
		$columns = $this->columns( $card );
		$this->assertSame( '3 catches / Full moon, 2025–2026, 100% high', $columns['full-moon'], 'May 2025\'s and June 2026\'s full moons, together.' );
		$this->assertSame( '1 catch / New moon, 2025–2026, 33.33% high', $columns['new-moon'] );
		$this->assertSame( 'No catches / Last quarter, 2025–2026, a stub', $columns['last-quarter'] );

		// Fixed to a year, as in a season recap: the year's own catches.
		$card = $this->moon_card( $this->page_holding( '<!-- wp:creel/stats {"year":"2025"} /-->' ) );
		$this->assertSame( '1 catch / Full moon, 2025, 100% high', $this->columns( $card )['full-moon'] );
		$this->assertSame( 'No catches / New moon, 2025, a stub', $this->columns( $card )['new-moon'] );
	}

	public function test_a_draft_counts_in_no_phase(): void {
		$this->journal();
		$this->assertIsInt(
			Catches::create(
				array(
					'species'    => 'Walleye',
					'local_date' => '2026-06-29',
				)
			)
		);
		$this->assertIsInt( Catches::create( array( 'species' => 'Walleye' ) ), 'A catch with no date stays a draft, so it has no phase to count in.' );

		$columns = $this->columns( $this->moon_card( $this->page_holding( '<!-- wp:creel/stats /-->' ) ) );

		$this->assertSame( '3 catches / Full moon, 2025–2026, 100% high', $columns['full-moon'], 'A draft on a full moon\'s day counts in none.' );
		$this->assertSame( 5, array_sum( array_map( 'intval', $columns ) ), 'The five published catches, each in one phase.' );
	}

	public function test_each_phase_with_catches_opens_them_on_the_catches_page_and_counts_what_it_lists(): void {
		$this->journal();
		$stats   = get_permalink( Starting_Content::stats_page() );
		$catches = home_url( '/catches/' );

		$links = $this->links( $this->moon_card( $this->request_page( $stats )['html'] ) );
		$this->assertSame(
			array(
				'new-moon'      => "1 catch New moon, 2025–2026 → {$catches}?moon=new-moon",
				'first-quarter' => "1 catch First quarter, 2025–2026 → {$catches}?moon=first-quarter",
				'full-moon'     => "3 catches Full moon, 2025–2026 → {$catches}?moon=full-moon",
			),
			$links,
			'In All time, a column opens its phase of every year, named by its tooltip; a phase with no catches stays plain.'
		);
		$this->assertSame( array( 1, 1, 3 ), array_map( array( $this, 'catches_listed_at' ), array_values( $links ) ), 'Each column counts the catches its link lists.' );

		$links = $this->links( $this->moon_card( $this->request_page( $stats . '?year=2026' )['html'] ) );
		$this->assertSame(
			array(
				'new-moon'      => "1 catch New moon, 2026 → {$catches}?year=2026&moon=new-moon",
				'first-quarter' => "1 catch First quarter, 2026 → {$catches}?year=2026&moon=first-quarter",
				'full-moon'     => "2 catches Full moon, 2026 → {$catches}?year=2026&moon=full-moon",
			),
			$links,
			'In a year\'s view, its phase in that year.'
		);
		$this->assertSame( array( 1, 1, 2 ), array_map( array( $this, 'catches_listed_at' ), array_values( $links ) ) );

		$this->assertSame(
			array( 'full-moon' => "1 catch Full moon, 2025 → {$catches}?year=2025&moon=full-moon" ),
			$this->links( $this->moon_card( $this->page_as_visitor( self::factory()->post->create( array( 'post_content' => '<!-- wp:creel/stats {"year":"2025"} /-->' ) ) ) ) ),
			'A season recap\'s fixed year links the same way.'
		);

		// With every filter switched off in Settings › creel, as the Catches page still applies a
		// moon phase from the address.
		update_option( Settings::OPTION, array( 'filters_offered' => array_fill_keys( Catch_Filters::FILTERS, false ) ) + get_option( Settings::OPTION, array() ) );
		$links = $this->links( $this->moon_card( $this->request_page( $stats )['html'] ) );
		$this->assertCount( 3, $links, 'No switch turns the links off.' );
		$this->assertSame( 3, $this->catches_listed_at( $links['full-moon'] ) );
	}

	public function test_with_no_catches_page_no_phase_links(): void {
		$this->journal();
		wp_trash_post( Starting_Content::catches_page() );

		$card = $this->moon_card( $this->page_holding( '<!-- wp:creel/stats /-->' ) );

		$this->assertSame( array(), $this->links( $card ) );
		$this->assertSame( '3 catches / Full moon, 2025–2026, 100% high', $this->columns( $card )['full-moon'], 'Its column is still for the keyboard, with its tooltip.' );
	}

	public function test_with_none_caught_each_phase_is_a_stub(): void {
		$card = $this->moon_card( $this->page_holding( '<!-- wp:creel/stats /-->' ) );

		$this->assertSame( array(), $this->scale_lines( $card ) );
		$this->assertSame( 'No catches / Full moon, a stub', $this->columns( $card )['full-moon'], 'With no years to name, the phase alone.' );
		$this->assertSame( array( 'a stub' ), array_values( array_unique( array_map( static fn( string $column ): string => (string) preg_replace( '/^.*, /', '', $column ), $this->columns( $card ) ) ) ) );
	}

	public function test_the_graphs_card_takes_the_blocks_card_style_accent_filling_its_header(): void {
		$this->journal();

		$card = $this->moon_card( $this->page_holding( '<!-- wp:creel/stats {"className":"is-style-accent"} /-->' ) );

		$this->assertContains( 'is-style-accent', $this->classes( $card ) );
		$this->assertCount( 1, $this->find( $card, './h2[' . $this->has_class( 'creel-card-head' ) . ']' ), 'Its header is the card\'s, which Accent fills.' );
	}

	/**
	 * Publishes a made-up journal: a walleye on a full moon in 2025, then in 2026 a walleye on the
	 * first quarter, a walleye and a perch on a full moon and a pike on a new moon.
	 */
	private function journal(): void {
		foreach ( array(
			array( 'Walleye', '2025-05-12' ),
			array( 'Walleye', '2026-06-21' ),
			array( 'Walleye', '2026-06-29' ),
			array( 'Yellow Perch', '2026-06-29' ),
			array( 'Northern Pike', '2026-07-14' ),
		) as list( $species, $date ) ) {
			$this->publish_catch(
				array(
					'species'    => $species,
					'local_date' => $date,
				)
			);
		}
	}

	/**
	 * How many catches the Catches page lists at an address, as a visitor gets it.
	 *
	 * @param string $link A column's link, as links() gives it: "<its name> → <its address>".
	 */
	private function catches_listed_at( string $link ): int {
		$address = explode( ' → ', $link )[1];
		wp_set_current_user( 0 );
		$page = $this->request_page( $address );
		$this->assertSame( 200, $page['status'], "{$address} should be found." );

		return substr_count( $page['html'], 'class="creel-catch-card-link"' );
	}

	/**
	 * The catches-by-moon-phase graph's card on a page, checking it follows the totals card and
	 * the month graph's, and comes before the species table's.
	 *
	 * @param string $html The page.
	 */
	private function moon_card( string $html ): DOMElement {
		$document = new DOMDocument();
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $this->section( 'stats', $html ), LIBXML_NOERROR | LIBXML_NOWARNING );
		$cards = iterator_to_array( ( new DOMXPath( $document ) )->query( '//body/div/div/div[' . $this->has_class( 'creel-stats-side' ) . ']/div[' . $this->has_class( 'creel-card' ) . ']' ) );
		$names = array_map( static fn( DOMElement $card ): string => (string) preg_replace( '/^.*\bcreel-stats-(totals|months|moon-phases|species-table)\b.*$/', '$1', $card->getAttribute( 'class' ) ), $cards );
		$this->assertContains( $names, array( array( 'totals', 'months', 'moon-phases' ), array( 'totals', 'months', 'moon-phases', 'species-table' ) ), 'The graph\'s card should follow the month graph\'s, before the species table\'s.' );

		return $cards[2];
	}

	/**
	 * A card's header: its icon and its words.
	 *
	 * @param DOMElement $card The card.
	 * @return array{0: string, 1: string}
	 */
	private function heading( DOMElement $card ): array {
		$heading = $this->find( $card, './*[' . $this->has_class( 'creel-card-head' ) . ']' );
		$this->assertCount( 1, $heading, 'The card should have a header.' );
		$icon = $this->find( $heading[0], './/*[local-name()="svg"]' );

		return array( $icon ? (string) preg_replace( '/^.*\bcreel-icon-(\S+).*$/', '$1', $icon[0]->getAttribute( 'class' ) ) : '', $this->text_of( $heading[0] ) );
	}

	/**
	 * The graph's faint lines, which screen readers skip, as the columns give their counts.
	 *
	 * @param DOMElement $card The graph's card.
	 * @return array<string, string> Each one's height up the graph, by its number.
	 */
	private function scale_lines( DOMElement $card ): array {
		$lines = array();
		foreach ( $this->find( $card, './/*[' . $this->has_class( 'creel-stats-line' ) . ']' ) as $line ) {
			$this->assertSame( 'true', $line->getAttribute( 'aria-hidden' ) );
			$lines[ $this->text_of( $line ) ] = (string) preg_replace( '/^--creel-stats-at:\s*/', '', $line->getAttribute( 'style' ) );
		}

		return $lines;
	}

	/**
	 * The graph's eight columns, each over its phase's moon.
	 *
	 * @param DOMElement $card The graph's card.
	 * @return array<string, string> Each one as "<count> / <phase>, <its height> high", or ", a
	 *         stub" for none caught, by the phase of the moon drawn under it.
	 */
	private function columns( DOMElement $card ): array {
		$columns = $this->find( $card, './/ol/li[' . $this->has_class( 'creel-stats-column' ) . ']' );
		$phases  = array_keys( $this->under_columns( $card ) );
		$this->assertCount( 8, $columns );

		$drawn = array();
		foreach ( $columns as $at => $column ) {
			$link = $this->find( $column, './a' );
			$this->assertSame( $link ? '' : '0', $column->getAttribute( 'tabindex' ), "{$phases[ $at ]} should be one step for the keyboard: its link, or else itself." );
			$tip = $this->find( $link ? $link[0] : $column, './*[' . $this->has_class( 'creel-stats-tip' ) . ']/*' );
			$this->assertCount( 2, $tip, 'The tooltip should hold a count, then a phase.' );
			$height = (string) preg_replace( '/^--creel-stats-height:\s*/', '', $column->getAttribute( 'style' ) );

			$drawn[ $phases[ $at ] ] = $this->text_of( $tip[0] ) . ' / ' . $this->text_of( $tip[1] ) . ', '
				. ( in_array( 'is-empty', $this->classes( $column ), true ) ? 'a stub' : "{$height} high" );
		}

		return $drawn;
	}

	/**
	 * The graph's columns that link, each holding its bar and its tooltip.
	 *
	 * @param DOMElement $card The graph's card.
	 * @return array<string, string> Each one as "<its name for screen readers> → <its address>", by
	 *         the phase of the moon drawn under it.
	 */
	private function links( DOMElement $card ): array {
		$columns = $this->find( $card, './/ol/li[' . $this->has_class( 'creel-stats-column' ) . ']' );
		$phases  = array_keys( $this->under_columns( $card ) );

		$links = array();
		foreach ( $columns as $at => $column ) {
			$link = $this->find( $column, './/a' );
			if ( ! $link ) {
				continue;
			}
			$this->assertCount( 1, $link );
			$this->assertSame( array( '', '' ), array( $link[0]->getAttribute( 'aria-label' ), $link[0]->getAttribute( 'title' ) ), 'Its tooltip, inside it, names it.' );
			$this->assertCount( 1, $this->find( $link[0], './*[' . $this->has_class( 'creel-stats-column-bar' ) . ']' ), 'It holds its bar.' );

			$links[ $phases[ $at ] ] = $this->text_of( $link[0] ) . ' → ' . $link[0]->getAttribute( 'href' );
		}

		return $links;
	}

	/**
	 * What's under the graph's columns, which screen readers skip, as the columns give each phase:
	 * each phase's moon, then its name in two lines, which a phone leaves out.
	 *
	 * @param DOMElement $card The graph's card.
	 * @return array<string, string> Each name's lines, as "<first> / <second>", by the moon's phase.
	 */
	private function under_columns( DOMElement $card ): array {
		$rows = $this->find( $card, './/*[' . $this->has_class( 'creel-stats-moon-names' ) . ']' );
		$this->assertCount( 1, $rows );
		$this->assertSame( 'true', $rows[0]->getAttribute( 'aria-hidden' ), 'Screen readers get each phase from its column.' );

		$under = array();
		foreach ( $this->find( $rows[0], './span' ) as $label ) {
			$moon = $this->find( $label, './*[local-name()="svg"]' );
			$this->assertCount( 1, $moon, 'Each phase should have its moon.' );
			$lines = array_map( array( $this, 'text_of' ), $this->find( $label, './*[' . $this->has_class( 'creel-stats-moon-name' ) . ']/span' ) );

			$under[ (string) preg_replace( '/^.*\bcreel-icon-(\S+).*$/', '$1', $moon[0]->getAttribute( 'class' ) ) ] = implode( ' / ', $lines );
		}
		$this->assertCount( 8, $under );

		return $under;
	}
}
