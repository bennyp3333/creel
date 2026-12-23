<?php
/**
 * Tests for the Stats block's two columns: the totals and both graphs on the left, Species on the
 * right, one column when a side has nothing to show, and the Stats page creel makes set to Wide.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Starting_Content;

/**
 * The Stats block lays out its own two columns (decided in #226): its style puts them side by side
 * when the block itself is wide enough, and the shorter stays in view, as browser tests check.
 * When the Show switches leave a side empty, it's one column at the content width, even set to
 * Wide or Full.
 */
final class Stats_Two_Columns_Test extends Journal_Test_Case {

	public function set_up(): void {
		parent::set_up();
		$this->activate_fresh_journal();
	}

	public function test_the_left_column_holds_the_totals_and_both_graphs_and_the_right_the_species(): void {
		$this->journal();

		$this->assertSame(
			array(
				'sides'      => array( array( 'totals', 'months', 'moon-phases' ), array( 'species-table' ) ),
				'one column' => false,
			),
			$this->columns( $this->page_as_visitor( Starting_Content::stats_page() ) )
		);
		$this->assertSame(
			array(
				'sides'      => array( array( 'months', 'moon-phases' ), array( 'species-table' ) ),
				'one column' => false,
			),
			$this->columns( $this->page_holding( '<!-- wp:creel/stats {"showTotals":false} /-->' ) ),
			'With the totals off, the graphs are the left column, the year row heading the first.'
		);
		$this->assertSame(
			array(
				'sides'      => array( array( 'totals' ), array( 'species-table' ) ),
				'one column' => false,
			),
			$this->columns( $this->page_holding( '<!-- wp:creel/stats {"year":"2026","showCatchesByMonth":false,"showCatchesByMoonPhase":false} /-->' ) ),
			'As in a season recap. At the content width, its style keeps it one column by its width.'
		);
	}

	public function test_with_a_side_left_empty_it_is_one_column_even_set_to_wide_or_full(): void {
		$this->journal();

		$this->assertSame(
			array(
				'sides'      => array( array( 'totals', 'months', 'moon-phases' ) ),
				'one column' => true,
			),
			$this->columns( $this->page_holding( '<!-- wp:creel/stats {"showSpecies":false,"align":"wide"} /-->' ) ),
			'With Species off.'
		);
		$this->assertSame(
			array(
				'sides'      => array( array( 'species-table' ) ),
				'one column' => true,
			),
			$this->columns( $this->page_holding( '<!-- wp:creel/stats {"showTotals":false,"showCatchesByMonth":false,"showCatchesByMoonPhase":false,"align":"full"} /-->' ) ),
			'With the totals and both graphs off.'
		);
		$this->assertSame(
			array(
				'sides'      => array( array( 'months' ) ),
				'one column' => true,
			),
			$this->columns( $this->page_holding( '<!-- wp:creel/stats {"year":"2026","showTotals":false,"showCatchesByMoonPhase":false,"showSpecies":false,"align":"wide"} /-->' ) )
		);
	}

	public function test_with_no_species_to_list_it_is_one_column(): void {
		$this->assertSame(
			array(
				'sides'      => array( array( 'totals', 'months', 'moon-phases' ) ),
				'one column' => true,
			),
			$this->columns( $this->page_as_visitor( Starting_Content::stats_page() ) ),
			'A journal with no catches yet has no species table.'
		);
	}

	public function test_the_block_offers_wide_and_full(): void {
		$this->sign_in_as( 'administrator' );
		$block_type = $this->rest( 'GET', '/wp/v2/block-types/creel/stats' );
		$this->assertSame( 200, $block_type->get_status() );

		$this->assertSame( array( 'wide', 'full' ), $block_type->get_data()['supports']['align'] ?? null );
	}

	public function test_the_stats_page_creel_makes_has_its_stats_block_set_to_wide(): void {
		$this->journal();
		$stats_page = Starting_Content::stats_page();

		$this->assertSame( '<!-- wp:creel/stats {"align":"wide"} /-->', get_post( $stats_page )->post_content, 'Journal_Pages_Test checks it\'s still found as the Stats page, as one at any width is.' );
		$this->assertContains( 'alignwide', $this->classes( $this->block( $this->page_as_visitor( $stats_page ) ) ) );
	}

	/**
	 * Publishes a made-up journal: walleye in 2025, then walleye and perch in 2026.
	 */
	private function journal(): void {
		foreach ( array(
			array( 'Walleye', '2025-05-01' ),
			array( 'Walleye', '2026-06-14' ),
			array( 'Yellow Perch', '2026-07-01' ),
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
	 * The Stats block on a page.
	 *
	 * @param string $html The page.
	 * @return DOMElement The block's element.
	 */
	private function block( string $html ): DOMElement {
		$document = new DOMDocument();
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $this->section( 'stats', $html ), LIBXML_NOERROR | LIBXML_NOWARNING );

		return ( new DOMXPath( $document ) )->query( '//body/div' )->item( 0 );
	}

	/**
	 * The Stats block's columns on a page: each side's cards, and whether it's marked to stay one
	 * column.
	 *
	 * @param string $html The page.
	 * @return array{sides: string[][], 'one column': bool} Each side's cards, first side first, by
	 *         the card: totals, months, moon-phases or species-table.
	 */
	private function columns( string $html ): array {
		$block = $this->block( $html );
		$sides = array();
		foreach ( $this->find( $block, './div[' . $this->has_class( 'creel-stats-sides' ) . ']/*' ) as $side ) {
			$this->assertContains( 'creel-stats-side', $this->classes( $side ), 'The columns should hold only sides.' );
			$cards = array();
			foreach ( $this->find( $side, './*' ) as $card ) {
				$this->assertContains( 'creel-card', $this->classes( $card ), 'A side should hold only cards.' );
				$cards[] = (string) preg_replace( '/^.*\bcreel-stats-(totals|months|moon-phases|species-table)\b.*$/', '$1', $card->getAttribute( 'class' ) );
			}
			$sides[] = $cards;
		}
		$this->assertSame( 1, count( $this->find( $block, './*' ) ), 'The block should hold only its columns.' );

		return array(
			'sides'      => $sides,
			'one column' => in_array( 'creel-one-column', $this->classes( $block ), true ),
		);
	}
}
