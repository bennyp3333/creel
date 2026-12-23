<?php
/**
 * Tests for the Stats block's Show switches: Totals, Catches by month, Catches by moon phase and
 * Species, the year row heading the first card shown, the empty block, and feeds and REST answers,
 * which get only the totals.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Starting_Content;

/**
 * Every Stats block, on the Stats page or in a post with a fixed year, has a switch for each of
 * its four parts, each on at first, so that a season recap shows only what the angler wants
 * (decided in #180 and #225).
 */
final class Stats_Show_Switches_Test extends Journal_Test_Case {

	public function set_up(): void {
		parent::set_up();
		$this->activate_fresh_journal();
	}

	public function test_the_block_has_a_switch_for_each_part_each_on_at_first(): void {
		$this->sign_in_as( 'administrator' );
		$block_type = $this->rest( 'GET', '/wp/v2/block-types/creel/stats' );
		$this->assertSame( 200, $block_type->get_status() );

		$switches = array();
		foreach ( array( 'showTotals', 'showCatchesByMonth', 'showCatchesByMoonPhase', 'showSpecies' ) as $name ) {
			$switch            = $block_type->get_data()['attributes'][ $name ] ?? array();
			$switches[ $name ] = array( $switch['type'] ?? null, $switch['default'] ?? null, $switch['label'] ?? null, $switch['autoGenerateControl'] ?? null );
		}

		$this->assertSame(
			array(
				'showTotals'             => array( 'boolean', true, 'Show totals', true ),
				'showCatchesByMonth'     => array( 'boolean', true, 'Show catches by month', true ),
				'showCatchesByMoonPhase' => array( 'boolean', true, 'Show catches by moon phase', true ),
				'showSpecies'            => array( 'boolean', true, 'Show species', true ),
			),
			$switches,
			'Each is on at first, and the editor\'s sidebar shows it.'
		);
		$this->assertSame(
			array( 'showTotals', 'showCatchesByMonth', 'showCatchesByMoonPhase', 'showSpecies' ),
			array_values( array_filter( array_keys( $block_type->get_data()['attributes'] ), static fn( string $name ): bool => str_starts_with( $name, 'show' ) ) ),
			'The sidebar lists them in the parts\' order.'
		);
		$this->assertStringContainsString( 'a graph of catches by month, then a graph of catches by moon phase, then a table of each species', $block_type->get_data()['description'], 'The block\'s description names all four parts.' );
	}

	public function test_with_a_graph_or_species_off_its_card_is_left_out(): void {
		$this->journal();

		$this->assertSame(
			array(
				'totals'        => array( 'the year drop-down, the card\'s header' ),
				'months'        => array( 'its own header, the card\'s header' ),
				'moon-phases'   => array( 'its own header, the card\'s header' ),
				'species-table' => array( 'its own header, the card\'s header' ),
			),
			$this->cards( $this->page_holding( '<!-- wp:creel/stats /-->' ) ),
			'At first, all four show, in order.'
		);
		$this->assertSame( array( 'totals', 'moon-phases', 'species-table' ), array_keys( $this->cards( $this->page_holding( '<!-- wp:creel/stats {"showCatchesByMonth":false} /-->' ) ) ) );
		$this->assertSame( array( 'totals', 'months', 'species-table' ), array_keys( $this->cards( $this->page_holding( '<!-- wp:creel/stats {"showCatchesByMoonPhase":false} /-->' ) ) ) );
		$this->assertSame( array( 'totals', 'months', 'moon-phases' ), array_keys( $this->cards( $this->page_holding( '<!-- wp:creel/stats {"showSpecies":false} /-->' ) ) ) );
		$this->assertSame( array( 'totals', 'moon-phases' ), array_keys( $this->cards( $this->page_holding( '<!-- wp:creel/stats {"year":"2026","showCatchesByMonth":false,"showSpecies":false} /-->' ) ) ), 'As in a season recap.' );
	}

	public function test_the_stats_page_creel_makes_shows_the_moon_phase_graph_with_no_change_to_its_pattern(): void {
		$this->journal();

		$this->assertStringNotContainsString( 'showCatchesByMoonPhase', get_post( Starting_Content::stats_page() )->post_content );
		$this->assertSame( array( 'totals', 'months', 'moon-phases', 'species-table' ), array_keys( $this->cards( $this->page_as_visitor( Starting_Content::stats_page() ) ) ) );
	}

	public function test_with_the_totals_off_the_year_row_heads_the_first_card_shown_above_its_own_header(): void {
		$this->journal();

		$this->assertSame(
			array(
				'months'        => array( 'the year drop-down, the card\'s header', 'its own header' ),
				'moon-phases'   => array( 'its own header, the card\'s header' ),
				'species-table' => array( 'its own header, the card\'s header' ),
			),
			$this->cards( $this->page_holding( '<!-- wp:creel/stats {"showTotals":false} /-->' ) )
		);
		$this->assertSame(
			array(
				'moon-phases'   => array( 'the year drop-down, the card\'s header', 'its own header' ),
				'species-table' => array( 'its own header, the card\'s header' ),
			),
			$this->cards( $this->page_holding( '<!-- wp:creel/stats {"showTotals":false,"showCatchesByMonth":false} /-->' ) )
		);
		$this->assertSame(
			array( 'species-table' => array( 'the year drop-down, the card\'s header', 'its own header' ) ),
			$this->cards( $this->page_holding( '<!-- wp:creel/stats {"showTotals":false,"showCatchesByMonth":false,"showCatchesByMoonPhase":false} /-->' ) )
		);

		// As in a season recap, the fixed year in place of the drop-down.
		$post_id = self::factory()->post->create( array( 'post_content' => '<!-- wp:creel/stats {"year":"2026","showTotals":false} /-->' ) );
		$this->assertSame(
			array(
				'months'        => array( 'the year 2026, the card\'s header', 'its own header' ),
				'moon-phases'   => array( 'its own header, the card\'s header' ),
				'species-table' => array( 'its own header, the card\'s header' ),
			),
			$this->cards( $this->page_as_visitor( $post_id ) )
		);
		$post_id = self::factory()->post->create( array( 'post_content' => '<!-- wp:creel/stats {"year":"2026","showTotals":false,"showCatchesByMonth":false,"showSpecies":false} /-->' ) );
		$this->assertSame(
			array( 'moon-phases' => array( 'the year 2026, the card\'s header', 'its own header' ) ),
			$this->cards( $this->page_as_visitor( $post_id ) )
		);
		$post_id = self::factory()->post->create( array( 'post_content' => '<!-- wp:creel/stats {"year":"2026","showTotals":false,"showCatchesByMonth":false,"showCatchesByMoonPhase":false} /-->' ) );
		$this->assertSame(
			array( 'species-table' => array( 'the year 2026, the card\'s header', 'its own header' ) ),
			$this->cards( $this->page_as_visitor( $post_id ) )
		);
	}

	public function test_with_all_four_off_the_editor_says_so_and_the_site_shows_nothing(): void {
		$this->journal();
		$off = array(
			'showTotals'             => false,
			'showCatchesByMonth'     => false,
			'showCatchesByMoonPhase' => false,
			'showSpecies'            => false,
		);

		$this->sign_in_as( 'editor' );
		$preview = new DOMDocument();
		$preview->loadHTML( '<?xml encoding="utf-8"?>' . $this->section( 'stats', $this->preview_block( 'creel/stats', $off ) ), LIBXML_NOERROR | LIBXML_NOWARNING );
		$this->assertSame( 'Nothing to show: turn on Totals, Catches by month, Catches by moon phase or Species in the block\'s settings.', $this->text_of( ( new DOMXPath( $preview ) )->query( '//body/div' )->item( 0 ) ) );

		$this->assertStringNotContainsString( 'wp-block-creel-stats', $this->page_holding( '<!-- wp:creel/stats ' . wp_json_encode( $off ) . ' /-->' ) );
		$this->assertStringNotContainsString( 'wp-block-creel-stats', $this->page_holding( '<!-- wp:creel/stats ' . wp_json_encode( array( 'year' => '2026' ) + $off ) . ' /-->' ) );
	}

	public function test_a_feed_or_a_rest_answer_gets_only_the_totals_with_their_year_and_nothing_with_the_totals_off(): void {
		$this->journal();
		$posts = array();
		foreach ( array(
			'The season so far'     => '<!-- wp:creel/stats /-->',
			'2026 in numbers'       => '<!-- wp:creel/stats {"year":"2026"} /-->',
			'Fish by month in 2026' => '<!-- wp:creel/stats {"year":"2026","showTotals":false} /-->',
			'Fish by moon in 2026'  => '<!-- wp:creel/stats {"year":"2026","showTotals":false,"showCatchesByMonth":false,"showSpecies":false} /-->',
		) as $title => $block ) {
			$posts[ $title ] = self::factory()->post->create(
				array(
					'post_title'   => $title,
					'post_content' => $block,
				)
			);
		}

		$feed = $this->request_feed( get_feed_link() );
		$this->assertSame( 2, substr_count( $feed, 'wp-block-creel-stats' ), 'Only the posts with the totals on should hold stats.' );
		$this->assertSame( 2, substr_count( $feed, 'creel-stats-totals' ) );
		$this->assertStringNotContainsString( 'creel-stats-months', $feed );
		$this->assertStringNotContainsString( 'creel-stats-moon-phases', $feed );
		$this->assertStringNotContainsString( 'creel-stats-table', $feed );
		foreach ( array( 'All time', '2026' ) as $year ) {
			$this->assertMatchesRegularExpression( '#<div class="creel-card[^"]*creel-stats-totals"[^>]*>\s*<h2 class="creel-card-head creel-stats-year">\s*<svg [^>]*creel-icon-calendar.*?</svg>\s*<span>' . $year . '</span>#s', $feed, "Its totals should be headed by their year, {$year}." );
		}

		wp_set_current_user( 0 );
		$answers = array();
		foreach ( $posts as $title => $post_id ) {
			$answer = $this->rest( 'GET', "/wp/v2/posts/{$post_id}" );
			$this->assertSame( 200, $answer->get_status() );
			$content           = $answer->get_data()['content']['rendered'];
			$answers[ $title ] = str_contains( $content, 'wp-block-creel-stats' ) ? $this->cards( $content ) : array();
		}
		$this->assertSame(
			array(
				'The season so far'     => array( 'totals' => array( 'the year All time, the card\'s header' ) ),
				'2026 in numbers'       => array( 'totals' => array( 'the year 2026, the card\'s header' ) ),
				'Fish by month in 2026' => array(),
				'Fish by moon in 2026'  => array(),
			),
			$answers
		);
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
	 * The Stats block's cards on a page, and the headers at the top of each: the year row, which
	 * heads the first card shown, and the card's own.
	 *
	 * @param string $html The page.
	 * @return array<string, string[]> Each card's headers, top first, as "the year drop-down",
	 *         "the year <year>" or "its own header", with ", the card's header" for the one that's
	 *         the card's (which Accent fills); by the card: totals, months, moon-phases or
	 *         species-table.
	 */
	private function cards( string $html ): array {
		$document = new DOMDocument();
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $this->section( 'stats', $html ), LIBXML_NOERROR | LIBXML_NOWARNING );
		$cards = array();
		foreach ( ( new DOMXPath( $document ) )->query( '//body/div/*' ) as $card ) {
			$this->assertContains( 'creel-card', $this->classes( $card ), 'The block should hold only cards.' );
			$name    = (string) preg_replace( '/^.*\bcreel-stats-(totals|months|moon-phases|species-table)\b.*$/', '$1', $card->getAttribute( 'class' ) );
			$headers = array();
			foreach ( $this->find( $card, './*[' . $this->has_class( 'creel-stats-year' ) . '] | ./*[' . $this->has_class( 'creel-stats-months-head' ) . '] | ./*[' . $this->has_class( 'creel-stats-moon-phases-head' ) . '] | ./table/thead/tr' ) as $header ) {
				if ( ! in_array( 'creel-stats-year', $this->classes( $header ), true ) ) {
					$words = 'its own header';
				} elseif ( $this->find( $header, './/select[@name="year"]' ) ) {
					$words = 'the year drop-down';
				} else {
					$words = 'the year ' . $this->text_of( $header );
				}
				$headers[] = $words . ( in_array( 'creel-card-head', $this->classes( $header ), true ) ? ', the card\'s header' : '' );
			}
			$cards[ $name ] = $headers;
		}

		return $cards;
	}
}
