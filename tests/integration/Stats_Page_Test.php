<?php
/**
 * Tests for the Stats page's totals card: what it counts, the year drop-down, a fixed year in a
 * post, and the Stats page itself.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Assets;
use Creel\Catches;
use Creel\Mentions;
use Creel\Public_View;
use Creel\Sessions;
use Creel\Starting_Content;

/**
 * The Stats page counts the angler's published catches, their species, published fishing
 * sessions (blank ones too) and days fished, for all time or one year. A catch counts in the year
 * of its local date and a session on its start date, back-filled ones included; a Hidden catch
 * counts like any other, as the page shows no location.
 */
final class Stats_Page_Test extends Journal_Test_Case {

	public function test_only_published_catches_and_sessions_count_back_filled_and_hidden_ones_included(): void {
		$this->publish_catch(
			array(
				'species'       => 'Walleye',
				'local_date'    => '2026-06-14',
				'privacy_level' => 'hidden',
			)
		);
		// Fished years before it was published.
		$this->publish_catch(
			array(
				'species'    => 'Yellow Perch',
				'local_date' => '2019-07-20',
			)
		);
		$this->publish_session( array( 'local_date' => '2026-08-30' ) );
		// None of these counts.
		$this->assertIsInt(
			Catches::create(
				array(
					'species'    => 'Muskellunge',
					'local_date' => '2026-09-01',
				)
			)
		);
		$trashed = $this->publish_catch(
			array(
				'species'    => 'Northern Pike',
				'local_date' => '2026-09-02',
			)
		);
		wp_trash_post( $trashed );
		$this->assertIsInt( Sessions::create( array( 'local_date' => '2026-09-03' ) ) );
		$trashed_session = $this->publish_session( array( 'local_date' => '2026-09-04' ) );
		wp_trash_post( $trashed_session );

		$this->assertSame(
			array(
				'catches'     => 2,
				'species'     => 2,
				'sessions'    => 1,
				'days_fished' => 3,
				'new_species' => 0,
			),
			Public_View::stats()->totals( 0 )
		);
		$this->assertSame( array( 2026, 2019 ), Public_View::stats()->years() );
	}

	public function test_a_catch_counts_in_its_local_dates_year_and_a_session_on_its_start_date(): void {
		// Published in 2026, caught on New Year's Eve 2025, in a session that ran past midnight.
		$this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2025-12-31',
				'local_time' => '23:40',
			)
		);
		$this->publish_session(
			array(
				'local_date' => '2025-12-31',
				'start_time' => '22:00',
				'end_time'   => '02:00',
			)
		);

		$this->assertSame( 1, Public_View::stats()->totals( 2025 )['catches'] );
		$this->assertSame( 1, Public_View::stats()->totals( 2025 )['sessions'] );
		$this->assertSame( 1, Public_View::stats()->totals( 2025 )['days_fished'], 'The session\'s night is one day fished, its start date.' );
		$this->assertSame( array( 0, 0 ), array( Public_View::stats()->totals( 2026 )['catches'], Public_View::stats()->totals( 2026 )['sessions'] ) );
	}

	public function test_each_part_is_counted_in_as_many_queries_for_a_big_journal_as_for_a_small_one(): void {
		global $wpdb;
		$this->journal();
		$queries_for = function () use ( $wpdb ): int {
			wp_cache_flush();
			$before = $wpdb->num_queries;
			Public_View::stats()->totals( 2026 );

			return $wpdb->num_queries - $before;
		};
		$for_a_few   = $queries_for();

		foreach ( array( 'Smallmouth Bass', 'Sauger', 'Bluegill' ) as $number => $species ) {
			$this->publish_catch(
				array(
					'species'    => $species,
					'local_date' => '2024-05-0' . ( 1 + $number ),
				)
			);
			$this->publish_session( array( 'local_date' => '2024-06-0' . ( 1 + $number ) ) );
		}

		$this->assertSame( 6, Public_View::stats()->totals( 0 )['species'] );
		$this->assertSame( $for_a_few, $queries_for() );
	}

	public function test_the_card_shows_four_totals_each_with_its_icon_and_label_and_the_catches_total_opens_the_catches_page(): void {
		$this->activate_fresh_journal();
		$this->journal();

		$card = $this->card( $this->page_holding( '<!-- wp:creel/stats /-->' ) );

		$this->assertSame(
			array(
				'catches'          => array( 'fish', '4', home_url( '/catches/' ) ),
				'species'          => array( 'species', '3', '' ),
				'fishing sessions' => array( 'dawn', '2', '' ),
				'days fished'      => array( 'calendar', '4', '' ),
			),
			$this->figures( $card )
		);
		$this->assertSame( array(), $this->find( $card, './/*[' . $this->has_class( 'creel-stats-new' ) . ']' ), 'All time has no new species.' );
		$this->assertSame( array( 'creel-card', 'is-style-tint', 'creel-stats-totals' ), $this->classes( $card ), 'It\'s a card in the default style.' );
	}

	public function test_the_year_drop_down_heads_the_card_and_every_number_follows_the_year_in_the_address(): void {
		$this->activate_fresh_journal();
		$this->journal();
		$page_id = $this->stats_page( '<!-- wp:creel/stats /-->' );

		$card = $this->card( $this->request_page( get_permalink( $page_id ) . '?year=2026' )['html'] );

		$form = $this->find( $card, './*[' . $this->has_class( 'creel-card-head' ) . ']//form' );
		$this->assertCount( 1, $form, 'The card\'s header holds the drop-down\'s form.' );
		$this->assertSame( array( 'get', get_permalink( $page_id ) ), array( $form[0]->getAttribute( 'method' ), $form[0]->getAttribute( 'action' ) ), 'It\'s sent to the page, as the Catches page\'s filters are.' );
		$this->assertSame(
			array(
				''     => 'All time',
				'2026' => '2026 (picked)',
				'2025' => '2025',
			),
			$this->year_choices( $card ),
			'All time, then each year with catches, newest first.'
		);
		$this->assertSame( array( 'Year' ), array_map( array( $this, 'text_of' ), $this->find( $form[0], './/label[.//select[@name="year"]]/*[' . $this->has_class( 'screen-reader-text' ) . ']' ) ), 'Screen readers hear the drop-down\'s name.' );
		$this->assertSame( array( 'Show' ), array_map( array( $this, 'text_of' ), $this->find( $form[0], './/noscript/button[@type="submit"]' ) ), 'Without JavaScript, a button sends the form.' );
		$this->assertSame(
			array(
				'catches'          => array( 'fish', '3', home_url( '/catches/?year=2026' ) ),
				'species'          => array( 'species', '3', '' ),
				'fishing sessions' => array( 'dawn', '2', '' ),
				'days fished'      => array( 'calendar', '3', '' ),
			),
			$this->figures( $card ),
			'A blank session counts, and its day is a day fished.'
		);
		$this->assertSame( array( 'new', '2 new species' ), $this->new_species( $card ), 'Perch and pike were first caught in 2026.' );

		$card = $this->card( $this->request_page( get_permalink( $page_id ) . '?year=2025' )['html'] );
		$this->assertSame( array( 'fish', '1', home_url( '/catches/?year=2025' ) ), $this->figures( $card )['catch'] );
		$this->assertSame( array( 'new', '1 new species' ), $this->new_species( $card ), 'In the journal\'s first year, every species is new.' );

		$card = $this->card( $this->request_page( get_permalink( $page_id ) . '?year=1999' )['html'] );
		$this->assertSame( 'All time (picked)', $this->year_choices( $card )[''], 'A year with no catches shows all time.' );
		$this->assertSame( '4', $this->figures( $card )['catches'][1] );
	}

	public function test_off_a_page_of_its_own_the_drop_down_opens_the_stats_page(): void {
		$this->activate_fresh_journal();
		$this->journal();
		// Shown on the home page's list of posts, where year= would be a date archive's year.
		wp_set_current_user( 0 );
		$this->go_to( home_url( '/' ) );

		$card = $this->card( do_blocks( '<!-- wp:creel/stats /-->' ) );

		$this->assertSame( home_url( '/stats/' ), $this->find( $card, './/form' )[0]->getAttribute( 'action' ) );

		// With no Stats page, there's nowhere for the year to go.
		wp_trash_post( Starting_Content::stats_page() );
		$this->go_to( home_url( '/' ) );
		$card = $this->card( do_blocks( '<!-- wp:creel/stats /-->' ) );

		$this->assertSame( array(), $this->find( $card, './/form' ) );
		$this->assertSame( 'All time', $this->text_of( $this->find( $card, './h2' )[0] ) );
	}

	public function test_an_editors_preview_shows_the_drop_down_as_the_page_will(): void {
		$this->activate_fresh_journal();
		$this->journal();
		$this->sign_in_as( 'editor' );

		$card = $this->card( $this->preview_block( 'creel/stats' ) );

		$this->assertSame( 'All time (picked)', $this->year_choices( $card )[''] ?? '', 'The drop-down shows, with All time picked.' );
		$this->assertSame( '4', $this->figures( $card )['catches'][1] );
	}

	public function test_a_feed_which_cant_send_a_form_gets_the_year_in_view_as_the_heading(): void {
		$this->activate_fresh_journal();
		$this->journal();
		self::factory()->post->create(
			array(
				'post_title'   => 'The season so far',
				'post_content' => '<!-- wp:creel/stats /-->',
			)
		);

		$feed = $this->request_feed( get_feed_link() );

		$this->assertStringContainsString( 'wp-block-creel-stats', $feed, 'The feed should hold the post\'s stats.' );
		$this->assertStringNotContainsString( '<form', $feed );
		$this->assertMatchesRegularExpression( '#<h2 class="creel-card-head creel-stats-year">\s*<svg [^>]*creel-icon-calendar.*?</svg>\s*<span>All time</span>#s', $feed );
	}

	public function test_the_page_loads_the_script_that_sends_the_drop_down_when_its_changed(): void {
		$this->activate_fresh_journal();
		$this->journal();
		// The test suite keeps what earlier tests' pages loaded.
		wp_dequeue_script( Assets::STATS );

		$this->page_holding( '<!-- wp:creel/stats {"year":"2026"} /-->' );
		$this->assertFalse( wp_script_is( Assets::STATS, 'enqueued' ), 'A fixed year has no drop-down to send.' );
		$this->page_holding( '<!-- wp:creel/stats /-->' );
		$this->assertTrue( wp_script_is( Assets::STATS, 'enqueued' ) );
	}

	public function test_a_fixed_year_in_a_post_heads_the_card_with_no_drop_down_and_its_numbers_stay_live(): void {
		$this->activate_fresh_journal();
		$this->journal();
		$post_id = self::factory()->post->create( array( 'post_content' => '<!-- wp:creel/stats {"year":"2026"} /-->' ) );

		$card = $this->card( $this->request_page( get_permalink( $post_id ) . '?year=2025' )['html'] );

		$this->assertSame( array(), $this->find( $card, './/form | .//select' ), 'No drop-down.' );
		$heading = $this->find( $card, './h2[' . $this->has_class( 'creel-card-head' ) . ']' );
		$this->assertCount( 1, $heading );
		$this->assertSame( '2026', $this->text_of( $heading[0] ), 'The year heads the card, whatever the address says.' );
		$this->assertSame( array( 'fish', '3', home_url( '/catches/?year=2026' ) ), $this->figures( $card )['catches'] );

		// A fish from that summer, back-filled after the post went out.
		$this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-07-04',
			)
		);
		$this->assertSame( '4', $this->figures( $this->card( $this->page_as_visitor( $post_id ) ) )['catches'][1] );
		$this->assertSame( array(), Mentions::of_post( $post_id ), 'A Stats block mentions no catch: what it shows changes without the post.' );
	}

	public function test_the_card_offers_tint_outline_and_accent_and_accent_fills_its_header(): void {
		$styles = WP_Block_Styles_Registry::get_instance()->get_registered_styles_for_block( 'creel/stats' );
		$this->assertSame(
			array(
				'tint'    => 'Tint',
				'outline' => 'Outline',
				'accent'  => 'Accent',
			),
			array_column( $styles, 'label', 'name' )
		);
		$this->activate_fresh_journal();
		$this->journal();

		$card = $this->card( $this->page_holding( '<!-- wp:creel/stats {"year":"2026","className":"is-style-accent"} /-->' ) );

		$this->assertContains( 'is-style-accent', $this->classes( $card ) );
		$this->assertCount( 1, $this->find( $card, './*[' . $this->has_class( 'creel-card-head' ) . ']' ), 'Its header is the card\'s, which Accent fills.' );
	}

	/**
	 * Publishes a made-up journal: walleye in 2025, then walleye, perch and pike in 2026, two of
	 * them on a day with a fishing session, and a blank session later that summer.
	 */
	private function journal(): void {
		foreach ( array(
			array( 'Walleye', '2025-05-01' ),
			array( 'Walleye', '2026-06-14' ),
			array( 'Yellow Perch', '2026-06-14' ),
			array( 'Northern Pike', '2026-07-01' ),
		) as list( $species, $date ) ) {
			$this->publish_catch(
				array(
					'species'    => $species,
					'local_date' => $date,
				)
			);
		}
		$this->publish_session( array( 'local_date' => '2026-06-14' ) );
		$this->publish_session( array( 'local_date' => '2026-08-30' ) );
	}

	/**
	 * Adds a published Page, as the angler does.
	 *
	 * @param string $blocks Its blocks.
	 * @return int Its ID.
	 */
	private function stats_page( string $blocks ): int {
		return self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'Our numbers',
				'post_content' => $blocks,
			)
		);
	}

	/**
	 * The totals card on a page.
	 *
	 * @param string $html The page.
	 */
	private function card( string $html ): DOMElement {
		$document = new DOMDocument();
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $this->section( 'stats', $html ), LIBXML_NOERROR | LIBXML_NOWARNING );
		$card = ( new DOMXPath( $document ) )->query( '//body/div/div[' . $this->has_class( 'creel-stats-totals' ) . ']' )->item( 0 );
		$this->assertInstanceOf( DOMElement::class, $card, 'The block should hold the totals card.' );

		return $card;
	}

	/**
	 * The card's four totals, checking they're a valid description list.
	 *
	 * @param DOMElement $card The card.
	 * @return array<string, array{0: string, 1: string, 2: string}> Each one's icon, number and
	 *         link ('' for none), by its label.
	 */
	private function figures( DOMElement $card ): array {
		$lists = $this->find( $card, './dl' );
		$this->assertCount( 1, $lists );
		$figures = array();
		foreach ( $lists[0]->childNodes as $group ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
			if ( ! $group instanceof DOMElement ) {
				continue;
			}
			$this->assertSame( 'div', $group->tagName, 'A description list holds only groups.' ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
			$parts = $this->find( $group, './*' );
			$this->assertSame( array( 'dt', 'dd' ), array_map( static fn( DOMElement $part ): string => $part->tagName, $parts ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
			$icon = $this->find( $parts[0], './/*[local-name()="svg"]' );
			$link = $this->find( $parts[1], './/a' );

			$figures[ $this->text_of( $parts[0] ) ] = array(
				$icon ? (string) preg_replace( '/^.*\bcreel-icon-(\S+).*$/', '$1', $icon[0]->getAttribute( 'class' ) ) : '',
				$this->text_of( $parts[1] ),
				$link ? $link[0]->getAttribute( 'href' ) : '',
			);
		}

		return $figures;
	}

	/**
	 * The year drop-down's choices.
	 *
	 * @param DOMElement $card The card.
	 * @return array<string, string> Each one's words, with " (picked)" after the picked one, by its value.
	 */
	private function year_choices( DOMElement $card ): array {
		$choices = array();
		foreach ( $this->find( $card, './/select[@name="year"]/option' ) as $option ) {
			$choices[ $option->getAttribute( 'value' ) ] = $this->text_of( $option ) . ( $option->hasAttribute( 'selected' ) ? ' (picked)' : '' );
		}

		return $choices;
	}

	/**
	 * The line at the card's foot naming how many species are new.
	 *
	 * @param DOMElement $card The card.
	 * @return array{0: string, 1: string} Its icon and its words.
	 */
	private function new_species( DOMElement $card ): array {
		$line = $this->find( $card, './p[' . $this->has_class( 'creel-stats-new' ) . ']' );
		$this->assertCount( 1, $line, 'A year\'s view should have the new species\' line.' );
		$icon = $this->find( $line[0], './/*[local-name()="svg"]' );

		return array( $icon ? (string) preg_replace( '/^.*\bcreel-icon-(\S+).*$/', '$1', $icon[0]->getAttribute( 'class' ) ) : '', $this->text_of( $line[0] ) );
	}
}
