<?php
/**
 * Tests for the Stats block's Count setting on its graph of catches by moon phase: Catches, or
 * Catches a day fished, each phase's published catches divided by its days fished.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Sessions;
use Creel\Starting_Content;

/**
 * With Catches a day fished, the graph says how good the fishing was in each phase (decided in
 * #225): each phase's value is its catches over its days fished, to one decimal place, and its
 * tooltip gives both numbers. A day fished counts toward each phase its published catches were
 * caught in, or with none, as a blank session's day has, toward the phase at its midday, 12:00 by
 * its session's clock. Drafts never count.
 *
 * The site's clock is UTC. On June 16, 2026 the new moon gives way to the waxing crescent at
 * 16:50; June 14 is at New moon all day, June 28 and 29 at Full moon, and July 3 at Waning
 * gibbous. In 2025, May 12 is at Full moon.
 */
final class Stats_Moon_Phases_A_Day_Fished_Test extends Journal_Test_Case {

	/**
	 * The phases, in the moon's order, as the tests name their columns.
	 */
	private const PHASES = array( 'new-moon', 'waxing-crescent', 'first-quarter', 'waxing-gibbous', 'full-moon', 'waning-gibbous', 'last-quarter', 'waning-crescent' );

	public function set_up(): void {
		parent::set_up();
		$this->activate_fresh_journal();
	}

	public function test_the_count_is_catches_at_first_on_every_stats_block(): void {
		$this->sign_in_as( 'administrator' );
		$count = $this->rest( 'GET', '/wp/v2/block-types/creel/stats' )->get_data()['attributes']['catchesByMoonPhaseCount'] ?? array();

		$this->assertSame( array( 'string', array( 'catches', 'catches-a-day-fished' ), 'catches' ), array( $count['type'] ?? null, $count['enum'] ?? null, $count['default'] ?? null ) );

		$this->journal();
		$card = $this->moon_card( $this->request_page( get_permalink( Starting_Content::stats_page() ) . '?year=2026' )['html'] );
		$this->assertSame( array( 'first-quarter', 'Catches by moon phase' ), $this->heading( $card ), 'The Stats page creel makes counts catches.' );
		$this->assertSame( '3 catches / New moon, 2026, 100% high', $this->columns( $card )['new-moon'] );
	}

	public function test_each_phase_is_its_catches_over_its_days_fished_to_one_decimal_place(): void {
		$this->journal();

		$card = $this->moon_card( $this->page_holding( '<!-- wp:creel/stats {"year":"2026","catchesByMoonPhaseCount":"catches-a-day-fished"} /-->' ) );

		$this->assertSame( array( 'first-quarter', 'Catches by moon phase · a day fished' ), $this->heading( $card ) );
		$this->assertSame(
			array(
				'0.5' => '33.33%',
				'1'   => '66.67%',
				'1.5' => '100%',
			),
			$this->scale_lines( $card ),
			'The lines step in tenths, as the values need them.'
		);
		$this->assertSame(
			array(
				'new-moon'        => '1.5 catches a day fished / New moon, 2026 · 3 catches in 2 days, 100% high',
				'waxing-crescent' => '1.0 catches a day fished / Waxing crescent, 2026 · 1 catch in 1 day, 66.67% high',
				'first-quarter'   => 'No catches / First quarter, 2026, a stub',
				'waxing-gibbous'  => 'No catches / Waxing gibbous, 2026, a stub',
				'full-moon'       => '0.5 catches a day fished / Full moon, 2026 · 1 catch in 2 days, 33.33% high',
				'waning-gibbous'  => 'No catches / Waning gibbous, 2026 · 1 day fished, a stub',
				'last-quarter'    => 'No catches / Last quarter, 2026, a stub',
				'waning-crescent' => 'No catches / Waning crescent, 2026, a stub',
			),
			$this->columns( $card ),
			'June 16, whose catches fall either side of the new moon\'s edge, counts in New moon and Waxing crescent; the blank June 28 lowers Full moon; the blank July 3 leaves Waning gibbous a stub.'
		);
	}

	public function test_in_all_time_each_phase_is_every_years_catches_over_every_years_days_fished(): void {
		$this->journal();

		$card = $this->moon_card( $this->page_holding( '<!-- wp:creel/stats {"catchesByMoonPhaseCount":"catches-a-day-fished"} /-->' ) );

		$this->assertSame( array( 'first-quarter', 'Catches by moon phase · a day fished' ), $this->heading( $card ) );
		$columns = $this->columns( $card );
		$this->assertSame( '0.7 catches a day fished / Full moon, 2025–2026 · 2 catches in 3 days, 44.44% high', $columns['full-moon'], 'May 12, 2025\'s catch, and 2026\'s in two days.' );
		$this->assertSame( '1.5 catches a day fished / New moon, 2025–2026 · 3 catches in 2 days, 100% high', $columns['new-moon'] );
		$this->assertSame( 'No catches / Waning gibbous, 2025–2026 · 1 day fished, a stub', $columns['waning-gibbous'] );
	}

	public function test_each_graphs_count_is_set_on_its_own(): void {
		$this->journal();

		$html = $this->page_holding( '<!-- wp:creel/stats {"year":"2026","catchesByMonthCount":"catches-a-day-fished"} /-->' );
		$this->assertSame( '3 catches / New moon, 2026, 100% high', $this->columns( $this->moon_card( $html ) )['new-moon'], 'The month graph\'s Count leaves the moon phases as plain counts.' );

		$html = $this->page_holding( '<!-- wp:creel/stats {"year":"2026","catchesByMoonPhaseCount":"catches-a-day-fished"} /-->' );
		$this->assertStringContainsString( '<strong>5 catches</strong> <span>June 2026</span>', $html, 'And this Count leaves the months as plain counts.' );
	}

	public function test_a_column_links_to_its_catches_named_by_its_tooltip(): void {
		$this->journal();
		$catches = home_url( '/catches/' );
		$page_id = Starting_Content::stats_page();
		wp_update_post(
			array(
				'ID'           => $page_id,
				'post_content' => '<!-- wp:creel/stats {"catchesByMoonPhaseCount":"catches-a-day-fished"} /-->',
			)
		);

		$this->assertSame(
			array(
				'new-moon'        => "1.5 catches a day fished New moon, 2026 · 3 catches in 2 days → {$catches}?year=2026&moon=new-moon",
				'waxing-crescent' => "1.0 catches a day fished Waxing crescent, 2026 · 1 catch in 1 day → {$catches}?year=2026&moon=waxing-crescent",
				'full-moon'       => "0.5 catches a day fished Full moon, 2026 · 1 catch in 2 days → {$catches}?year=2026&moon=full-moon",
			),
			$this->links( $this->moon_card( $this->request_page( get_permalink( $page_id ) . '?year=2026' )['html'] ) ),
			'The stub with a day fished stays plain.'
		);
	}

	public function test_a_blank_days_midday_is_taken_by_its_sessions_clock(): void {
		// On June 20, 2026 the first quarter begins at 01:40 UTC: 12:00 in Auckland (UTC+12) is
		// before it, and 12:00 in Chicago after. On June 23 the waxing gibbous begins at 20:50 UTC:
		// 12:00 at UTC-10:00 is after it, and 12:00 in Chicago before.
		update_option( 'timezone_string', 'Pacific/Auckland' );
		$this->publish_session( array( 'local_date' => '2026-06-20' ) );
		update_option( 'timezone_string', 'America/Chicago' );
		$this->publish_session(
			array(
				'local_date' => '2026-06-23',
				'utc_offset' => '-10:00',
			)
		);

		$columns = $this->columns( $this->moon_card( $this->page_holding( '<!-- wp:creel/stats {"year":"2026","catchesByMoonPhaseCount":"catches-a-day-fished"} /-->' ) ) );

		$this->assertSame( 'No catches / Waxing crescent, 2026 · 1 day fished, a stub', $columns['waxing-crescent'], 'A session keeps the time zone it was dated in, so June 20 is at Auckland\'s midday, not Chicago\'s.' );
		$this->assertSame( 'No catches / Waxing gibbous, 2026 · 1 day fished, a stub', $columns['waxing-gibbous'], 'A session\'s own UTC offset sets its midday.' );
		$this->assertSame( 'No catches / First quarter, 2026, a stub', $columns['first-quarter'] );
	}

	public function test_drafts_add_no_catch_and_no_day_fished(): void {
		$this->journal();
		$this->assertIsInt(
			Catches::create(
				array(
					'species'    => 'Walleye',
					'local_date' => '2026-06-29',
				)
			),
			'A draft catch at Full moon, on a day fished.'
		);
		$this->assertIsInt(
			Catches::create(
				array(
					'species'    => 'Walleye',
					'local_date' => '2026-07-08',
				)
			),
			'A draft catch at Last quarter, on a day with nothing published.'
		);
		$this->assertIsInt( Sessions::create( array( 'local_date' => '2026-07-10' ) ), 'A draft session at Waning crescent, on a day with nothing published.' );

		$columns = $this->columns( $this->moon_card( $this->page_holding( '<!-- wp:creel/stats {"year":"2026","catchesByMoonPhaseCount":"catches-a-day-fished"} /-->' ) ) );

		$this->assertSame( '0.5 catches a day fished / Full moon, 2026 · 1 catch in 2 days, 33.33% high', $columns['full-moon'] );
		$this->assertSame( 'No catches / Last quarter, 2026, a stub', $columns['last-quarter'] );
		$this->assertSame( 'No catches / Waning crescent, 2026, a stub', $columns['waning-crescent'], 'A draft session\'s day isn\'t a day fished.' );
	}

	/**
	 * Publishes a made-up journal: a walleye on May 12, 2025; in 2026, two walleye on June 14, with
	 * a fishing session, a walleye at 08:00 and a perch at 20:00 on June 16, with a session, a blank
	 * session on June 28, a pike on June 29, and a blank session on July 3.
	 */
	private function journal(): void {
		foreach ( array(
			array( 'Walleye', '2025-05-12', '' ),
			array( 'Walleye', '2026-06-14', '' ),
			array( 'Walleye', '2026-06-14', '' ),
			array( 'Walleye', '2026-06-16', '08:00' ),
			array( 'Yellow Perch', '2026-06-16', '20:00' ),
			array( 'Northern Pike', '2026-06-29', '' ),
		) as list( $species, $date, $time ) ) {
			$this->publish_catch(
				array(
					'species'    => $species,
					'local_date' => $date,
					'local_time' => $time,
				)
			);
		}
		foreach ( array( '2026-06-14', '2026-06-16', '2026-06-28', '2026-07-03' ) as $date ) {
			$this->publish_session( array( 'local_date' => $date ) );
		}
	}

	/**
	 * The catches-by-moon-phase graph's card on a page, the one after the month graph's.
	 *
	 * @param string $html The page.
	 */
	private function moon_card( string $html ): DOMElement {
		$document = new DOMDocument();
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $this->section( 'stats', $html ), LIBXML_NOERROR | LIBXML_NOWARNING );
		$card = ( new DOMXPath( $document ) )->query( '//body/div/div/div[' . $this->has_class( 'creel-stats-side' ) . ']/div[' . $this->has_class( 'creel-stats-moon-phases' ) . ']' )->item( 0 );
		$this->assertInstanceOf( DOMElement::class, $card, 'The block should hold the moon phase graph\'s card.' );

		return $card;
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
	 * The graph's faint lines, which screen readers skip, as the columns give their values.
	 *
	 * @param DOMElement $card The graph's card.
	 * @return array<string, string> Each one's height up the graph, by its number.
	 */
	private function scale_lines( DOMElement $card ): array {
		$lines = array();
		foreach ( $this->find( $card, './/*[' . $this->has_class( 'creel-stats-line' ) . ']' ) as $line ) {
			$lines[ $this->text_of( $line ) ] = (string) preg_replace( '/^--creel-stats-at:\s*/', '', $line->getAttribute( 'style' ) );
		}

		return $lines;
	}

	/**
	 * The graph's eight columns, in the moon's order.
	 *
	 * @param DOMElement $card The graph's card.
	 * @return array<string, string> Each one as "<its tooltip's first line> / <its second>, <its
	 *         height> high", or ", a stub" for none caught, by its phase.
	 */
	private function columns( DOMElement $card ): array {
		$columns = $this->find( $card, './/ol/li[' . $this->has_class( 'creel-stats-column' ) . ']' );
		$this->assertCount( 8, $columns );

		$drawn = array();
		foreach ( $columns as $at => $column ) {
			$link = $this->find( $column, './a' );
			$tip  = $this->find( $link ? $link[0] : $column, './*[' . $this->has_class( 'creel-stats-tip' ) . ']/*' );
			$this->assertCount( 2, $tip, 'The tooltip should hold a value, then a phase.' );
			$height = (string) preg_replace( '/^--creel-stats-height:\s*/', '', $column->getAttribute( 'style' ) );

			$drawn[ self::PHASES[ $at ] ] = $this->text_of( $tip[0] ) . ' / ' . $this->text_of( $tip[1] ) . ', '
				. ( in_array( 'is-empty', $this->classes( $column ), true ) ? 'a stub' : "{$height} high" );
		}

		return $drawn;
	}

	/**
	 * The graph's columns that link, each holding its bar and its tooltip.
	 *
	 * @param DOMElement $card The graph's card.
	 * @return array<string, string> Each one as "<its name for screen readers> → <its address>", by
	 *         its phase.
	 */
	private function links( DOMElement $card ): array {
		$links = array();
		foreach ( $this->find( $card, './/ol/li[' . $this->has_class( 'creel-stats-column' ) . ']' ) as $at => $column ) {
			$link = $this->find( $column, './/a' );
			if ( $link ) {
				$links[ self::PHASES[ $at ] ] = $this->text_of( $link[0] ) . ' → ' . $link[0]->getAttribute( 'href' );
			}
		}

		return $links;
	}
}
