<?php
/**
 * Tests for the Stats page's totals card: what it counts, the year drop-down, a fixed year in a
 * post, and the Stats page itself; and the graph of catches by month under it, whose columns open
 * their catches on the Catches page.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Assets;
use Creel\Catch_Filters;
use Creel\Catches;
use Creel\Mentions;
use Creel\Public_View;
use Creel\Sessions;
use Creel\Settings;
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
		$this->assertSame( array( 0, 0, 0, 0, 0, 1, 0, 0, 0, 0, 0, 0 ), array_column( Public_View::stats()->months( 2026, '2026-12-31' ), 'caught' ), 'September\'s draft and trashed catch count in no month.' );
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
		$this->assertSame( array( 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1 ), array_column( Public_View::stats()->months( 2025, '2026-12-31' ), 'caught' ), 'It counts in December.' );
	}

	public function test_each_part_is_counted_in_as_many_queries_for_a_big_journal_as_for_a_small_one(): void {
		global $wpdb;
		$this->journal();
		$queries_for = function () use ( $wpdb ): int {
			wp_cache_flush();
			$before = $wpdb->num_queries;
			Public_View::stats()->totals( 2026 );
			Public_View::stats()->months( 0, '2026-12-31' );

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

	public function test_the_page_loads_the_script_that_sends_the_drop_down_when_its_changed_or_holds_the_shorter_column(): void {
		$this->activate_fresh_journal();
		$this->journal();
		// The test suite keeps what earlier tests' pages loaded.
		wp_dequeue_script( Assets::STATS );

		$this->page_holding( '<!-- wp:creel/stats {"year":"2026","showSpecies":false} /-->' );
		$this->assertFalse( wp_script_is( Assets::STATS, 'enqueued' ), 'A fixed year in one column has no drop-down to send and no column to hold.' );
		$this->page_holding( '<!-- wp:creel/stats {"showSpecies":false} /-->' );
		$this->assertTrue( wp_script_is( Assets::STATS, 'enqueued' ), 'The drop-down.' );

		wp_dequeue_script( Assets::STATS );
		$this->page_holding( '<!-- wp:creel/stats {"year":"2026"} /-->' );
		$this->assertTrue( wp_script_is( Assets::STATS, 'enqueued' ), 'Two columns, the shorter held while side by side.' );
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

	public function test_a_card_of_its_own_under_the_totals_graphs_a_years_catches_by_month(): void {
		$this->activate_fresh_journal();
		$this->journal();
		$page_id = $this->stats_page( '<!-- wp:creel/stats /-->' );

		$card = $this->months_card( $this->request_page( get_permalink( $page_id ) . '?year=2026' )['html'] );

		$this->assertSame( array( 'creel-card', 'is-style-tint', 'creel-stats-months' ), $this->classes( $card ), 'It\'s a card in the block\'s card style.' );
		$this->assertSame( array( 'bar-graph', 'Catches by month' ), $this->heading( $card ) );
		$this->assertSame(
			array(
				'1' => '50%',
				'2' => '100%',
			),
			$this->scale_lines( $card ),
			'With two the most caught, a line at each catch, the top one at the graph\'s top.'
		);
		$no_catches = static fn( string $month ): string => "No catches / {$month} 2026, a stub";
		$this->assertSame(
			array(
				'Jan' => $no_catches( 'January' ),
				'Feb' => $no_catches( 'February' ),
				'Mar' => $no_catches( 'March' ),
				'Apr' => $no_catches( 'April' ),
				'May' => $no_catches( 'May' ),
				'Jun' => '2 catches / June 2026, 100% high',
				'Jul' => '1 catch / July 2026, 50% high',
				'Aug' => $no_catches( 'August' ),
				'Sep' => $no_catches( 'September' ),
				'Oct' => $no_catches( 'October' ),
				'Nov' => $no_catches( 'November' ),
				'Dec' => $no_catches( 'December' ),
			),
			$this->columns( $card ),
			'The year\'s twelve months, each with its count and month for the pointer, the keyboard and screen readers.'
		);
		$this->assertSame( 'JFMAMJJASOND', implode( '', $this->initials( $card ) ), 'On a phone, the months are initials.' );
	}

	public function test_each_month_with_catches_opens_them_on_the_catches_page_and_a_stub_stays_plain(): void {
		$this->activate_fresh_journal();
		$this->journal();
		$page_id = $this->stats_page( '<!-- wp:creel/stats /-->' );
		$catches = home_url( '/catches/' );

		$this->assertSame(
			array(
				'May' => "1 catch May, 2025–2026 → {$catches}?month=5",
				'Jun' => "2 catches June, 2025–2026 → {$catches}?month=6",
				'Jul' => "1 catch July, 2025–2026 → {$catches}?month=7",
			),
			$this->links( $this->months_card( $this->request_page( get_permalink( $page_id ) )['html'] ) ),
			'In All time, a column opens that month of every year, named by its tooltip; a month with no catches stays plain.'
		);
		$this->assertSame(
			array(
				'Jun' => "2 catches June 2026 → {$catches}?year=2026&month=6",
				'Jul' => "1 catch July 2026 → {$catches}?year=2026&month=7",
			),
			$this->links( $this->months_card( $this->request_page( get_permalink( $page_id ) . '?year=2026' )['html'] ) ),
			'In a year\'s view, that month of that year.'
		);
		$this->assertSame(
			array( 'May' => "1 catch May 2025 → {$catches}?year=2025&month=5" ),
			$this->links( $this->months_card( $this->page_as_visitor( self::factory()->post->create( array( 'post_content' => '<!-- wp:creel/stats {"year":"2025"} /-->' ) ) ) ) ),
			'A season recap\'s fixed year links the same way.'
		);

		// With every filter switched off in Settings › creel, as the Catches page still applies a
		// month from the address.
		update_option( Settings::OPTION, array( 'filters_offered' => array_fill_keys( Catch_Filters::FILTERS, false ) ) + get_option( Settings::OPTION, array() ) );
		$this->assertCount( 3, $this->links( $this->months_card( $this->request_page( get_permalink( $page_id ) )['html'] ) ), 'No switch turns the links off.' );
	}

	public function test_with_no_catches_page_no_month_links(): void {
		$this->activate_fresh_journal();
		$this->journal();
		wp_trash_post( Starting_Content::catches_page() );

		$card = $this->months_card( $this->page_holding( '<!-- wp:creel/stats /-->' ) );

		$this->assertSame( array(), $this->links( $card ) );
		$this->assertSame( '2 catches / June, 2025–2026, 100% high', $this->columns( $card )['Jun'], 'Its column is still for the keyboard, with its tooltip.' );
	}

	public function test_in_all_time_each_calendar_month_sums_every_years_catches(): void {
		$this->activate_fresh_journal();
		$this->journal();
		$this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2025-06-02',
			)
		);

		$card = $this->months_card( $this->page_holding( '<!-- wp:creel/stats /-->' ) );

		$this->assertSame( array( 'bar-graph', 'Catches by month · all years together' ), $this->heading( $card ) );
		$this->assertSame(
			array(
				'1' => '33.33%',
				'2' => '66.67%',
				'3' => '100%',
			),
			$this->scale_lines( $card )
		);
		$columns = $this->columns( $card );
		$this->assertSame( 'No catches / January, 2025–2026, a stub', $columns['Jan'] );
		$this->assertSame( '1 catch / May, 2025–2026, 33.33% high', $columns['May'] );
		$this->assertSame( '3 catches / June, 2025–2026, 100% high', $columns['Jun'], 'June 2025\'s and June 2026\'s, together.' );
		$this->assertSame( '1 catch / July, 2025–2026, 33.33% high', $columns['Jul'] );
		$this->assertSame( 'No catches / December, 2025–2026, a stub', $columns['Dec'], 'All time has no months still to come.' );

		// Fixed to a year, as in a season recap: the year's own months.
		$card = $this->months_card( $this->page_holding( '<!-- wp:creel/stats {"year":"2025"} /-->' ) );
		$this->assertSame( array( 'bar-graph', 'Catches by month' ), $this->heading( $card ) );
		$this->assertSame( '1 catch / May 2025, 100% high', $this->columns( $card )['May'] );
	}

	public function test_months_still_to_come_show_nothing_their_labels_faded(): void {
		$this->activate_fresh_journal();
		$this_year = (int) wp_date( 'Y' );
		$month     = (int) wp_date( 'n' );
		foreach ( array( $this_year, $this_year + 1 ) as $year ) {
			// Dated ahead, the next year's has its month too.
			$this->publish_catch(
				array(
					'species'    => 'Walleye',
					'local_date' => "{$year}-01-01",
				)
			);
		}

		$columns = array_values( $this->columns( $this->months_card( $this->page_holding( '<!-- wp:creel/stats {"year":"' . $this_year . '"} /-->' ) ) ) );
		$this->assertSame( "1 catch / January {$this_year}, 100% high", $columns[0] );
		foreach ( array( 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December' ) as $at => $name ) {
			$this->assertSame(
				$at + 2 > $month ? 'still to come, faded' : "No catches / {$name} {$this_year}, a stub",
				$columns[ $at + 1 ],
				'Months after this one, in the site\'s own time, are still to come.'
			);
		}

		$card    = $this->months_card( $this->page_holding( '<!-- wp:creel/stats {"year":"' . ( $this_year + 1 ) . '"} /-->' ) );
		$columns = $this->columns( $card );
		$this->assertSame( '1 catch / January ' . ( $this_year + 1 ) . ', 100% high', array_shift( $columns ) );
		$this->assertSame( array_fill( 0, 11, 'still to come, faded' ), array_values( $columns ), 'A month to come shows nothing, and isn\'t for the keyboard or screen readers.' );
		$this->assertSame( array( 'Jan' ), array_keys( $this->links( $card ) ), 'A month to come links nowhere.' );

		$card = $this->months_card( $this->page_holding( '<!-- wp:creel/stats {"year":"' . ( $this_year + 2 ) . '"} /-->' ) );
		$this->assertSame( array_fill( 0, 12, 'still to come, faded' ), array_values( $this->columns( $card ) ), 'A year with none caught yet is all to come.' );
		$this->assertSame( array(), $this->scale_lines( $card ), 'With none caught, there\'s no scale.' );
	}

	public function test_with_none_caught_each_month_is_a_stub(): void {
		$this->activate_fresh_journal();

		$card = $this->months_card( $this->page_holding( '<!-- wp:creel/stats /-->' ) );

		$this->assertSame( array( 'bar-graph', 'Catches by month · all years together' ), $this->heading( $card ) );
		$this->assertSame( array(), $this->scale_lines( $card ) );
		$this->assertSame( 'No catches / January, a stub', $this->columns( $card )['Jan'], 'With no years to name, the month alone.' );
		$this->assertSame( array( 'a stub' ), array_values( array_unique( array_map( static fn( string $column ): string => (string) preg_replace( '/^.*, /', '', $column ), $this->columns( $card ) ) ) ) );
	}

	public function test_the_graphs_card_takes_the_blocks_card_style_accent_filling_its_header(): void {
		$this->activate_fresh_journal();
		$this->journal();

		$card = $this->months_card( $this->page_holding( '<!-- wp:creel/stats {"className":"is-style-accent"} /-->' ) );

		$this->assertContains( 'is-style-accent', $this->classes( $card ) );
		$this->assertCount( 1, $this->find( $card, './h2[' . $this->has_class( 'creel-card-head' ) . ']' ), 'Its header is the card\'s, which Accent fills.' );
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
		$card = ( new DOMXPath( $document ) )->query( '//body/div/div/div[' . $this->has_class( 'creel-stats-side' ) . ']/div[' . $this->has_class( 'creel-stats-totals' ) . ']' )->item( 0 );
		$this->assertInstanceOf( DOMElement::class, $card, 'The block should hold the totals card.' );

		return $card;
	}

	/**
	 * The catches-by-month graph's card on a page, checking it's between the totals card and the
	 * moon phase graph's, then the species table's, when there are.
	 *
	 * @param string $html The page.
	 */
	private function months_card( string $html ): DOMElement {
		$document = new DOMDocument();
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $this->section( 'stats', $html ), LIBXML_NOERROR | LIBXML_NOWARNING );
		$cards = iterator_to_array( ( new DOMXPath( $document ) )->query( '//body/div/div/div[' . $this->has_class( 'creel-stats-side' ) . ']/div[' . $this->has_class( 'creel-card' ) . ']' ) );
		$names = array_map( static fn( DOMElement $card ): string => (string) preg_replace( '/^.*\bcreel-stats-(totals|months|moon-phases|species-table)\b.*$/', '$1', $card->getAttribute( 'class' ) ), $cards );
		$this->assertContains( $names, array( array( 'totals', 'months', 'moon-phases' ), array( 'totals', 'months', 'moon-phases', 'species-table' ) ), 'The graph\'s card should follow the totals card, before the moon phase graph\'s and the species table\'s.' );

		return $cards[1];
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
	 * The graph's twelve columns, each under its month's name, which only shows.
	 *
	 * @param DOMElement $card The graph's card.
	 * @return array<string, string> Each one as "<count> / <month>, <its height> high", or ", a
	 *         stub" for none caught; as "still to come, faded" for a month that's still to come; by
	 *         its month's short name.
	 */
	private function columns( DOMElement $card ): array {
		$columns = $this->find( $card, './/ol/li[' . $this->has_class( 'creel-stats-column' ) . ']' );
		$names   = $this->find( $card, './/*[' . $this->has_class( 'creel-stats-month-names' ) . ']/span' );
		$this->assertCount( 12, $columns );
		$this->assertCount( 12, $names );
		$this->assertSame( 'true', $names[0]->parentNode->getAttribute( 'aria-hidden' ), 'Screen readers get each month from its column.' ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.

		$drawn = array();
		foreach ( $columns as $at => $column ) {
			$name    = $this->text_of( $this->find( $names[ $at ], './*[' . $this->has_class( 'creel-stats-month-name' ) . ']' )[0] );
			$faded   = in_array( 'is-to-come', $this->classes( $names[ $at ] ), true );
			$to_come = in_array( 'is-to-come', $this->classes( $column ), true );
			if ( $to_come ) {
				$this->assertSame( array( 'true', '', '' ), array( $column->getAttribute( 'aria-hidden' ), $column->getAttribute( 'tabindex' ), $this->text_of( $column ) ), 'A month to come should be hidden from screen readers and the keyboard.' );
				$drawn[ $name ] = 'still to come' . ( $faded ? ', faded' : '' );
				continue;
			}
			$this->assertFalse( $faded, "{$name}'s name should be faded only when it's still to come." );
			$link = $this->find( $column, './a' );
			$this->assertSame( $link ? '' : '0', $column->getAttribute( 'tabindex' ), "{$name} should be one step for the keyboard: its link, or else itself." );
			$tip = $this->find( $link ? $link[0] : $column, './*[' . $this->has_class( 'creel-stats-tip' ) . ']/*' );
			$this->assertCount( 2, $tip, 'The tooltip should hold a count, then a month.' );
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
		$this->assertCount( 12, $columns );

		$links = array();
		foreach ( $columns as $at => $column ) {
			$link = $this->find( $column, './/a' );
			if ( ! $link ) {
				continue;
			}
			$this->assertCount( 1, $link );
			$this->assertSame( array( '', '' ), array( $link[0]->getAttribute( 'aria-label' ), $link[0]->getAttribute( 'title' ) ), 'Its tooltip, inside it, names it.' );
			$this->assertCount( 1, $this->find( $link[0], './*[' . $this->has_class( 'creel-stats-column-bar' ) . ']' ), 'It holds its bar.' );

			$links[ $this->text_of( $names[ $at ] ) ] = $this->text_of( $link[0] ) . ' → ' . $link[0]->getAttribute( 'href' );
		}

		return $links;
	}

	/**
	 * The graph's months' initials, which show in place of their names on a phone.
	 *
	 * @param DOMElement $card The graph's card.
	 * @return string[]
	 */
	private function initials( DOMElement $card ): array {
		return array_map( array( $this, 'text_of' ), $this->find( $card, './/*[' . $this->has_class( 'creel-stats-month-names' ) . ']/span/*[' . $this->has_class( 'creel-stats-month-initial' ) . ']' ) );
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
