<?php
/**
 * Tests for the Stats block's Count setting on its graph of catches by month: Catches, or Catches
 * a day fished, each month's published catches divided by its days fished.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Sessions;
use Creel\Starting_Content;

/**
 * With Catches a day fished, the graph says how good the fishing was, not how often the angler
 * went (decided in #225): each month's value is its catches over its days fished, to one decimal
 * place in the site's locale, and its tooltip gives both numbers. A day fished is a date with a
 * published session or catch, counted once, in its date's month; drafts never count.
 */
final class Stats_Catches_A_Day_Fished_Test extends Journal_Test_Case {

	public function set_up(): void {
		parent::set_up();
		$this->activate_fresh_journal();
	}

	public function test_the_count_is_catches_at_first_on_every_stats_block(): void {
		$this->sign_in_as( 'administrator' );
		$count = $this->rest( 'GET', '/wp/v2/block-types/creel/stats' )->get_data()['attributes']['catchesByMonthCount'] ?? array();

		$this->assertSame( array( 'string', array( 'catches', 'catches-a-day-fished' ), 'catches' ), array( $count['type'] ?? null, $count['enum'] ?? null, $count['default'] ?? null ) );

		$this->journal();
		$card = $this->months_card( $this->request_page( get_permalink( Starting_Content::stats_page() ) . '?year=2026' )['html'] );
		$this->assertSame( array( 'bar-graph', 'Catches by month' ), $this->heading( $card ), 'The Stats page creel makes counts catches.' );
		$this->assertSame( '5 catches / June 2026, 100% high', $this->columns( $card )['Jun'] );
	}

	public function test_each_month_is_its_catches_over_its_days_fished_to_one_decimal_place(): void {
		$this->journal();

		$card = $this->months_card( $this->page_holding( '<!-- wp:creel/stats {"year":"2026","catchesByMonthCount":"catches-a-day-fished"} /-->' ) );

		$this->assertSame( array( 'bar-graph', 'Catches by month · a day fished' ), $this->heading( $card ) );
		$this->assertSame(
			array(
				'0.5' => '25%',
				'1'   => '50%',
				'1.5' => '75%',
				'2'   => '100%',
			),
			$this->scale_lines( $card ),
			'The lines step in tenths, as the values need them.'
		);
		$columns = $this->columns( $card );
		$this->assertSame( '1.7 catches a day fished / June 2026 · 5 catches in 3 days, 83.33% high', $columns['Jun'], 'Three catches on June 14, two on June 20, none in the blank session of June 28.' );
		$this->assertSame( '1.0 catches a day fished / July 2026 · 1 catch in 1 day, 50% high', $columns['Jul'], 'Nothing special for a column with one day behind it.' );
		$this->assertSame( 'No catches / August 2026 · 1 day fished, a stub', $columns['Aug'], 'A month with days fished but no catches is a stub.' );
		$this->assertSame( 'No catches / May 2026, a stub', $columns['May'] );

		$this->assertSame( '1.0 catches a day fished / May 2025 · 1 catch in 1 day, 50% high', $this->columns( $this->months_card( $this->page_holding( '<!-- wp:creel/stats {"year":"2025","catchesByMonthCount":"catches-a-day-fished"} /-->' ) ) )['May'] );
	}

	public function test_in_all_time_each_calendar_month_is_every_years_catches_over_every_years_days_fished(): void {
		$this->journal();

		$card = $this->months_card( $this->page_holding( '<!-- wp:creel/stats {"catchesByMonthCount":"catches-a-day-fished"} /-->' ) );

		$this->assertSame( array( 'bar-graph', 'Catches by month · all years together, a day fished' ), $this->heading( $card ) );
		$columns = $this->columns( $card );
		$this->assertSame( '1.8 catches a day fished / June, 2025–2026 · 7 catches in 4 days, 87.5% high', $columns['Jun'], 'June 2026\'s five catches in three days, and June 2025\'s two in one.' );
		$this->assertSame( '1.0 catches a day fished / May, 2025–2026 · 1 catch in 1 day, 50% high', $columns['May'] );
		$this->assertSame( 'No catches / August, 2025–2026 · 1 day fished, a stub', $columns['Aug'] );
	}

	public function test_a_column_links_to_its_catches_named_by_its_tooltip(): void {
		$this->journal();
		$catches = home_url( '/catches/' );

		$this->assertSame(
			array(
				'Jun' => "1.7 catches a day fished June 2026 · 5 catches in 3 days → {$catches}?year=2026&month=6",
				'Jul' => "1.0 catches a day fished July 2026 · 1 catch in 1 day → {$catches}?year=2026&month=7",
			),
			$this->links( $this->months_card( $this->request_page( get_permalink( $this->stats_page_counting_a_day_fished() ) . '?year=2026' )['html'] ) ),
			'The stub with a day fished stays plain.'
		);
	}

	public function test_the_value_and_scale_follow_the_sites_locale(): void {
		global $wp_locale;
		$this->journal();
		$decimal_point                             = $wp_locale->number_format['decimal_point'];
		$wp_locale->number_format['decimal_point'] = ',';

		try {
			$card = $this->months_card( $this->page_holding( '<!-- wp:creel/stats {"year":"2026","catchesByMonthCount":"catches-a-day-fished"} /-->' ) );
		} finally {
			$wp_locale->number_format['decimal_point'] = $decimal_point;
		}

		$this->assertSame( array( '0,5', '1', '1,5', '2' ), array_map( 'strval', array_keys( $this->scale_lines( $card ) ) ) );
		$this->assertSame( '1,7 catches a day fished / June 2026 · 5 catches in 3 days, 83.33% high', $this->columns( $card )['Jun'] );
	}

	public function test_drafts_add_no_catch_and_no_day_fished(): void {
		$this->journal();
		$this->assertIsInt(
			Catches::create(
				array(
					'species'    => 'Walleye',
					'local_date' => '2026-06-20',
				)
			),
			'A draft catch on a day fished.'
		);
		$this->assertIsInt(
			Catches::create(
				array(
					'species'    => 'Walleye',
					'local_date' => '2026-07-10',
				)
			),
			'A draft catch on a day with nothing published.'
		);
		$this->assertIsInt( Sessions::create( array( 'local_date' => '2026-07-20' ) ), 'A draft session on a day with nothing published.' );
		$this->assertIsInt( Sessions::create( array( 'local_date' => '2026-09-05' ) ), 'A draft session in a month with nothing published.' );

		$columns = $this->columns( $this->months_card( $this->page_holding( '<!-- wp:creel/stats {"year":"2026","catchesByMonthCount":"catches-a-day-fished"} /-->' ) ) );

		$this->assertSame( '1.7 catches a day fished / June 2026 · 5 catches in 3 days, 83.33% high', $columns['Jun'] );
		$this->assertSame( '1.0 catches a day fished / July 2026 · 1 catch in 1 day, 50% high', $columns['Jul'] );
		$this->assertSame( 'No catches / September 2026, a stub', $columns['Sep'], 'A draft session\'s day isn\'t a day fished.' );
	}

	public function test_months_still_to_come_stay_as_they_are(): void {
		$this->journal();

		$columns = $this->columns( $this->months_card( $this->page_holding( '<!-- wp:creel/stats {"year":"2031","catchesByMonthCount":"catches-a-day-fished"} /-->' ) ) );

		$this->assertSame( array( 'still to come, faded' ), array_values( array_unique( $columns ) ), 'A recap of a year still to come.' );
	}

	/**
	 * Publishes a made-up journal: in 2025, a walleye in May and two perch on one day in June; in
	 * 2026, three catches on June 14 and two on June 20, with a fishing session on June 14 and a
	 * blank one on June 28, a pike on July 1 with its session, and a blank session on August 30.
	 */
	private function journal(): void {
		foreach ( array(
			array( 'Walleye', '2025-05-01' ),
			array( 'Yellow Perch', '2025-06-02' ),
			array( 'Yellow Perch', '2025-06-02' ),
			array( 'Walleye', '2026-06-14' ),
			array( 'Walleye', '2026-06-14' ),
			array( 'Yellow Perch', '2026-06-14' ),
			array( 'Walleye', '2026-06-20' ),
			array( 'Northern Pike', '2026-06-20' ),
			array( 'Northern Pike', '2026-07-01' ),
		) as list( $species, $date ) ) {
			$this->publish_catch(
				array(
					'species'    => $species,
					'local_date' => $date,
				)
			);
		}
		foreach ( array( '2026-06-14', '2026-06-28', '2026-07-01', '2026-08-30' ) as $date ) {
			$this->publish_session( array( 'local_date' => $date ) );
		}
	}

	/**
	 * Sets the Stats page creel made to count catches a day fished by month.
	 *
	 * @return int The page's ID.
	 */
	private function stats_page_counting_a_day_fished(): int {
		$page_id = Starting_Content::stats_page();
		wp_update_post(
			array(
				'ID'           => $page_id,
				'post_content' => '<!-- wp:creel/stats {"catchesByMonthCount":"catches-a-day-fished"} /-->',
			)
		);

		return $page_id;
	}

	/**
	 * The catches-by-month graph's card on a page, the one after the totals card.
	 *
	 * @param string $html The page.
	 */
	private function months_card( string $html ): DOMElement {
		$document = new DOMDocument();
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $this->section( 'stats', $html ), LIBXML_NOERROR | LIBXML_NOWARNING );
		$card = ( new DOMXPath( $document ) )->query( '//body/div/div/div[' . $this->has_class( 'creel-stats-side' ) . ']/div[' . $this->has_class( 'creel-stats-months' ) . ']' )->item( 0 );
		$this->assertInstanceOf( DOMElement::class, $card, 'The block should hold the month graph\'s card.' );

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
			$this->assertSame( 'true', $line->getAttribute( 'aria-hidden' ) );
			$lines[ $this->text_of( $line ) ] = (string) preg_replace( '/^--creel-stats-at:\s*/', '', $line->getAttribute( 'style' ) );
		}

		return $lines;
	}

	/**
	 * The graph's twelve columns, each under its month's name, which only shows.
	 *
	 * @param DOMElement $card The graph's card.
	 * @return array<string, string> Each one as "<its tooltip's first line> / <its second>, <its
	 *         height> high", or ", a stub" for none caught; as "still to come, faded" for a month
	 *         that's still to come; by its month's short name.
	 */
	private function columns( DOMElement $card ): array {
		$columns = $this->find( $card, './/ol/li[' . $this->has_class( 'creel-stats-column' ) . ']' );
		$names   = $this->find( $card, './/*[' . $this->has_class( 'creel-stats-month-names' ) . ']/span' );
		$this->assertCount( 12, $columns );

		$drawn = array();
		foreach ( $columns as $at => $column ) {
			$name = $this->text_of( $this->find( $names[ $at ], './*[' . $this->has_class( 'creel-stats-month-name' ) . ']' )[0] );
			if ( in_array( 'is-to-come', $this->classes( $column ), true ) ) {
				$drawn[ $name ] = 'still to come' . ( in_array( 'is-to-come', $this->classes( $names[ $at ] ), true ) ? ', faded' : '' );
				continue;
			}
			$link = $this->find( $column, './a' );
			$tip  = $this->find( $link ? $link[0] : $column, './*[' . $this->has_class( 'creel-stats-tip' ) . ']/*' );
			$this->assertCount( 2, $tip, 'The tooltip should hold a value, then a month.' );
			$height = (string) preg_replace( '/^--creel-stats-height:\s*/', '', $column->getAttribute( 'style' ) );

			$drawn[ $name ] = $this->text_of( $tip[0] ) . ' / ' . $this->text_of( $tip[1] ) . ', '
				. ( in_array( 'is-empty', $this->classes( $column ), true ) ? 'a stub' : "{$height} high" );
		}

		return $drawn;
	}

	/**
	 * The graph's columns that link, each holding its bar and its tooltip.
	 *
	 * @param DOMElement $card The graph's card.
	 * @return array<string, string> Each one as "<its name for screen readers> → <its address>", by
	 *         its month's short name.
	 */
	private function links( DOMElement $card ): array {
		$columns = $this->find( $card, './/ol/li[' . $this->has_class( 'creel-stats-column' ) . ']' );
		$names   = $this->find( $card, './/*[' . $this->has_class( 'creel-stats-month-names' ) . ']/span/*[' . $this->has_class( 'creel-stats-month-name' ) . ']' );

		$links = array();
		foreach ( $columns as $at => $column ) {
			$link = $this->find( $column, './/a' );
			if ( $link ) {
				$this->assertSame( array( '', '' ), array( $link[0]->getAttribute( 'aria-label' ), $link[0]->getAttribute( 'title' ) ), 'Its tooltip, inside it, names it.' );
				$links[ $this->text_of( $names[ $at ] ) ] = $this->text_of( $link[0] ) . ' → ' . $link[0]->getAttribute( 'href' );
			}
		}

		return $links;
	}
}
