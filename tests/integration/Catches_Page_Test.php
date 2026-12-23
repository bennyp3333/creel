<?php
/**
 * Tests for the Catches page.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Locations;
use Creel\Position;
use Creel\Privacy_Rules;
use Creel\Square;
use Creel\Starting_Content;

/**
 * The Catches page, /catches/, lists every published catch as photo cards, which visitors filter
 * by species, location, year, month, sun stage and moon phase, sort newest first, oldest first or
 * biggest, and page through with Load more, all kept in its address.
 *
 * The positions are made up, out at sea: the Pacific off Oregon, where on June 21, 2026 by its
 * summer clock (UTC-7) dawn runs from 04:56 to 06:33, in the moon's first quarter; the moon is full
 * on June 29 and new on July 14.
 */
final class Catches_Page_Test extends Journal_Test_Case {

	/**
	 * Off Oregon.
	 */
	private const AT_SEA = array( 45.0012345, -125.0012345 );

	/**
	 * The journal's catches, by name (see seed_journal()).
	 *
	 * @var array<string, int>
	 */
	private array $catches = array();

	public function set_up(): void {
		parent::set_up();
		update_option( 'date_format', 'F j, Y' );
		$this->activate_fresh_journal();
		$this->sign_in_as( 'administrator' );
	}

	public function test_the_catches_page_lists_every_published_catch_as_photo_cards_newest_first(): void {
		$older = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2025-06-03',
			)
		);
		$newer = $this->publish_catch(
			array(
				'species'    => 'Yellow Perch',
				'local_date' => '2026-06-04',
			)
		);
		Catches::create(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-05',
			)
		);

		$page = $this->catches_page();

		$this->assertSame( array( $newer, $older ), $this->listed( $page ) );
		$this->assertStringContainsString( 'creel-catch-cards is-shape-3-4', $page );
	}

	public function test_each_filter_offers_what_the_public_sees_with_its_published_catches(): void {
		$this->seed_journal();

		$page = $this->catches_page();

		$this->assertSame(
			array(
				'rock-bass'       => array( 'Rock Bass', 1 ),
				'smallmouth-bass' => array( 'Smallmouth Bass', 1 ),
				'walleye'         => array( 'Walleye', 3 ),
				'yellow-perch'    => array( 'Yellow Perch', 1 ),
			),
			$this->offered( 'species', $page ),
			'A species with no published catch isn\'t offered.'
		);
		$this->assertSame(
			array(
				'breakwater-light' => array( 'Breakwater Light', 2 ),
				'mill-pond'        => array( 'Mill Pond', 2 ),
			),
			$this->offered( 'location', $page ),
			'A Hidden location isn\'t offered, and a catch that hides where it was made counts at none.'
		);
		$this->assertSame(
			array(
				'2026' => array( '2026', 2 ),
				'2025' => array( '2025', 3 ),
				'2024' => array( '2024', 1 ),
			),
			$this->offered( 'year', $page ),
			'Each year counts the catches caught that year where they were caught.'
		);
		$this->assertStringNotContainsString( 'Hushwater', $page );
		$this->assertSame(
			array( 'Newest first', 'Oldest first', 'Biggest' ),
			$this->sorts( $page )
		);
	}

	public function test_a_filter_lists_the_catches_with_any_value_picked_and_filters_together_narrow_them(): void {
		$this->seed_journal();
		$c = $this->catches;

		$this->assertSame( array( $c['walleye 2026'], $c['hidden walleye'], $c['walleye 2025'] ), $this->listed( $this->catches_page( 'species=walleye' ) ), 'A catch that hides where it was made is listed like any other.' );
		$this->assertSame( array( $c['walleye 2026'], $c['smallmouth'], $c['hidden walleye'], $c['walleye 2025'] ), $this->listed( $this->catches_page( 'species=walleye&species=smallmouth-bass' ) ) );
		$this->assertSame( array( $c['hidden walleye'], $c['walleye 2025'] ), $this->listed( $this->catches_page( 'species=walleye&year=2025' ) ) );
		$this->assertSame( array( $c['walleye 2026'], $c['perch'] ), $this->listed( $this->catches_page( 'location=breakwater-light' ) ), 'A catch that hides where it was made is at no location.' );
		$this->assertSame( array( $c['smallmouth'], $c['walleye 2025'] ), $this->listed( $this->catches_page( 'location=mill-pond' ) ), 'A Location name only catch shows its location.' );
		$this->assertSame( array( $c['perch'], $c['walleye 2025'] ), $this->listed( $this->catches_page( 'location=mill-pond&location=breakwater-light&year=2025' ) ) );
	}

	public function test_a_filter_the_public_cant_see_picks_nothing(): void {
		$this->seed_journal();

		$page = $this->catches_page( 'location=hushwater-pond&species=muskellunge' );

		$this->assertCount( 6, $this->listed( $page ), 'Every published catch is listed, as with no filter.' );
		$this->assertStringNotContainsString( 'Hushwater', $page );
		$this->assertStringNotContainsString( 'hushwater', $page );
		$this->assertStringNotContainsString( 'Muskellunge', $page );
		$this->assertStringNotContainsString( 'creel-catch-chip', $page );
	}

	public function test_the_sun_and_moon_filters_offer_their_stages_and_phases_in_order_after_year_and_before_sort(): void {
		$this->seed_sun_and_moon();

		$page = $this->catches_page();

		$this->assertSame(
			array(
				'dawn' => array( 'Dawn', 1 ),
				'day'  => array( 'Day', 1 ),
				'dusk' => array( 'Dusk', 2 ),
			),
			$this->offered( 'sun', $page ),
			'A Hidden catch counts like any other, a draft never, and a stage no catch has isn\'t offered.'
		);
		$this->assertSame(
			array(
				'new-moon'      => array( 'New moon', 1 ),
				'first-quarter' => array( 'First quarter', 1 ),
				'full-moon'     => array( 'Full moon', 3 ),
			),
			$this->offered( 'moon', $page ),
			'A catch with no time has the moon at noon.'
		);
		preg_match_all( '#class="creel-catch-(?:filter creel-catch-filter-([a-z]+)|(sort))"#', $page, $filters );
		$this->assertSame( array( 'species', 'year', 'month', 'sun', 'moon', 'sort' ), array_values( array_filter( array_map( static fn( string $filter, string $sort ): string => $filter . $sort, $filters[1], $filters[2] ) ) ) );
		$this->assertMatchesRegularExpression( '#<summary>Sun</summary>#', $page );
		$this->assertMatchesRegularExpression( '#<summary>Moon</summary>#', $page );
	}

	public function test_the_sun_filter_hides_when_no_catch_has_a_sun_stage(): void {
		$this->seed_journal();

		$page = $this->catches_page();

		$this->assertStringNotContainsString( 'creel-catch-filter-sun', $page, 'A catch with no time or position has no sun stage.' );
		$this->assertStringContainsString( 'creel-catch-filter-moon', $page, 'Every catch with a date has a moon phase.' );
	}

	public function test_sun_and_moon_list_the_catches_with_any_value_picked_and_never_one_without(): void {
		$c = $this->seed_sun_and_moon();

		$this->assertSame( array( $c['dusk full moon'], $c['hidden dusk full moon'], $c['dawn first quarter'] ), $this->listed( $this->catches_page( 'sun=dawn&sun=dusk' ) ), 'A Hidden catch matches like any other.' );
		$this->assertSame( array( $c['no time new moon'], $c['dusk full moon'], $c['hidden dusk full moon'], $c['day full moon'] ), $this->listed( $this->catches_page( 'moon=full-moon&moon=new-moon' ) ) );
		$this->assertSame( array( $c['dusk full moon'], $c['hidden dusk full moon'] ), $this->listed( $this->catches_page( 'sun=dusk&moon=full-moon' ) ) );
		$this->assertSame( array(), $this->listed( $this->catches_page( 'sun=dawn&sun=day&sun=dusk&moon=new-moon' ) ), 'A catch with no sun stage never matches one.' );
		$this->assertSame( array( $c['dawn first quarter'] ), $this->listed( $this->catches_page( 'species=walleye&sun=dawn&sun=day' ) ) );
	}

	public function test_sun_and_moon_picks_are_ticked_and_shown_as_chips_that_take_them_away(): void {
		$this->seed_sun_and_moon();
		$catches_page = get_permalink( Starting_Content::catches_page() );

		$page = $this->catches_page( 'sun=dusk&moon=full-moon&moon=first-quarter&sort=oldest' );

		$this->assertSame(
			array(
				'sun'  => array( 'dusk' ),
				'moon' => array( 'first-quarter', 'full-moon' ),
			),
			$this->ticked( $page )
		);
		$this->assertSame(
			array(
				'Dusk'          => $catches_page . '?moon=full-moon&moon=first-quarter&sort=oldest',
				'Full moon'     => $catches_page . '?sun=dusk&moon=first-quarter&sort=oldest',
				'First quarter' => $catches_page . '?sun=dusk&moon=full-moon&sort=oldest',
				'Clear all'     => $catches_page . '?sort=oldest',
			),
			$this->chips( $page )
		);
		$this->assertStringContainsString( 'aria-label="Remove filter: Full moon"', $page );
		$this->assertStringContainsString( '<span class="creel-catch-total-count">2 catches</span>', $page );
	}

	public function test_sun_and_moon_picks_carry_to_and_from_the_map_page(): void {
		$this->seed_sun_and_moon();
		$catches_page = get_permalink( Starting_Content::catches_page() );
		$map_page     = get_permalink( Starting_Content::map_page() );

		$this->assertStringContainsString(
			'<a class="creel-chip creel-catch-map-link" href="' . esc_url( $map_page . '?year=2026&sun=dusk&moon=full-moon' ) . '">',
			$this->catches_page( 'year=2026&sun=dusk&moon=full-moon&sort=biggest' )
		);

		$map = $this->page_at( $map_page . '?year=2026&sun=dusk&moon=full-moon' );
		$this->assertSame(
			array(
				'year' => array( '2026' ),
				'sun'  => array( 'dusk' ),
				'moon' => array( 'full-moon' ),
			),
			$this->ticked( $map )
		);
		$this->assertSame( array( 'dawn', 'day', 'dusk' ), array_keys( $this->offered( 'sun', $map ) ), 'The map offers what the Catches page does.' );
		$this->assertStringContainsString( '<a class="creel-chip creel-map-list-link" href="' . esc_url( $catches_page . '?year=2026&sun=dusk&moon=full-moon' ) . '">', $map );
		$this->assertStringContainsString( '<span class="creel-catch-total-count">' . esc_html( '1 catch on the map · 1 isn\'t' ) . '</span>', $map, 'The Hidden catch at dusk under a full moon isn\'t on the map.' );
	}

	public function test_a_month_alone_lists_that_month_of_every_year_and_with_a_year_that_month_of_that_year(): void {
		$c = $this->seed_months();

		$this->assertSame( array( $c['june 2026'], $c['hidden june 2025'], $c['june 2025'], $c['june 2024'] ), $this->listed( $this->catches_page( 'month=6' ) ), 'A Hidden catch is in its month like any other.' );
		$this->assertSame( array( $c['june 2026'] ), $this->listed( $this->catches_page( 'year=2026&month=6' ) ) );
		$this->assertSame( array( $c['july 2026'], $c['june 2026'], $c['july 2025'], $c['hidden june 2025'], $c['june 2025'] ), $this->listed( $this->catches_page( 'year=2025&year=2026&month=6&month=7' ) ), 'June and July of both years.' );
		$this->assertSame( array( $c['june 2026'], $c['june 2024'] ), $this->listed( $this->catches_page( 'month=6&species=walleye&location=breakwater-light' ) ), 'Every filter must match.' );
		$this->assertStringContainsString( '<span class="creel-catch-total-count">4 catches</span>', $this->catches_page( 'month=6' ) );
	}

	public function test_a_month_with_no_catches_or_that_isnt_1_to_12_is_dropped_as_if_it_werent_picked(): void {
		$c   = $this->seed_months();
		$all = $this->listed( $this->catches_page() );

		$this->assertSame( $all, $this->listed( $this->catches_page( 'month=2' ) ), 'No published catch is from February: the draft isn\'t counted.' );
		$this->assertSame( $all, $this->listed( $this->catches_page( 'month=13&month=0&month=june' ) ) );
		$this->assertSame( array(), $this->chips( $this->catches_page( 'month=2&month=13' ) ) );
		$this->assertSame( array( $c['july 2026'], $c['july 2025'] ), $this->listed( $this->catches_page( 'month=2&month=7' ) ) );
	}

	public function test_the_month_filter_comes_right_after_year_listing_its_months_january_first_with_their_counts(): void {
		$this->seed_months();

		$page = $this->catches_page();

		$this->assertSame(
			array(
				'1' => array( 'January', 1 ),
				'6' => array( 'June', 4 ),
				'7' => array( 'July', 2 ),
			),
			$this->offered( 'month', $page ),
			'A Hidden catch counts like any other, a draft never, and a month no catch is from isn\'t offered.'
		);
		$this->assertMatchesRegularExpression( '#<summary>Month</summary>#', $page );
		preg_match_all( '#class="creel-catch-(?:filter creel-catch-filter-([a-z]+)|(sort))"#', $page, $filters );
		$this->assertSame( array( 'species', 'location', 'year', 'month', 'moon', 'sort' ), array_values( array_filter( array_map( static fn( string $filter, string $sort ): string => $filter . $sort, $filters[1], $filters[2] ) ) ) );
	}

	public function test_month_names_come_from_the_sites_language(): void {
		$this->seed_months();
		global $wp_locale;
		$june = $wp_locale->month['06'];
		// June in German, as a translation of WordPress names it.
		$wp_locale->month['06']          = 'Juni';
		$wp_locale->month_abbrev['Juni'] = 'Juni';

		try {
			$page = $this->catches_page( 'month=6' );
		} finally {
			$wp_locale->month['06'] = $june;
			unset( $wp_locale->month_abbrev['Juni'] );
		}

		$this->assertSame( array( 'Juni', 4 ), $this->offered( 'month', $page )['6'] );
		$this->assertArrayHasKey( 'Juni', $this->chips( $page ) );
	}

	public function test_a_picked_month_is_ticked_and_has_its_own_chip_beside_the_years(): void {
		$this->seed_months();
		$catches_page = get_permalink( Starting_Content::catches_page() );

		$page = $this->catches_page( 'year=2026&month=6&month=7&sort=oldest&pages=2' );

		$this->assertSame(
			array(
				'year'  => array( '2026' ),
				'month' => array( '6', '7' ),
			),
			$this->ticked( $page )
		);
		$this->assertSame(
			array(
				'2026'      => $catches_page . '?month=6&month=7&sort=oldest',
				'June'      => $catches_page . '?year=2026&month=7&sort=oldest',
				'July'      => $catches_page . '?year=2026&month=6&sort=oldest',
				'Clear all' => $catches_page . '?sort=oldest',
			),
			$this->chips( $page )
		);
		$this->assertStringContainsString( 'aria-label="Remove filter: June"', $page );
		$this->assertMatchesRegularExpression( '#<summary>Month <span class="creel-catch-filter-picked"><span class="screen-reader-text">picked: </span>2</span></summary>#', $page );
	}

	public function test_sort_and_load_more_keep_the_month(): void {
		$c       = $this->seed_months();
		$page_id = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => '<!-- wp:creel/catch-list {"source":"all","count":2,"showFilters":true} /-->',
			)
		);
		$address = get_permalink( $page_id );

		$first = $this->page_at( $address . '?month=6&sort=oldest' );
		$this->assertSame( array( $c['june 2024'], $c['june 2025'] ), $this->listed( $first ) );
		$this->assertSame( $address . '?month=6&sort=oldest&pages=2#creel-catch-' . $c['hidden june 2025'], $this->load_more( $first ) );

		$second = $this->page_at( $address . '?month=6&sort=oldest&pages=2' );
		$this->assertSame( array( $c['june 2024'], $c['june 2025'], $c['hidden june 2025'], $c['june 2026'] ), $this->listed( $second ) );
		$this->assertSame( '', $this->load_more( $second ) );
	}

	public function test_a_picked_month_carries_to_and_from_the_map_page(): void {
		$this->seed_months();
		$catches_page = get_permalink( Starting_Content::catches_page() );
		$map_page     = get_permalink( Starting_Content::map_page() );

		$this->assertStringContainsString(
			'<a class="creel-chip creel-catch-map-link" href="' . esc_url( $map_page . '?year=2026&month=6' ) . '">',
			$this->catches_page( 'month=6&year=2026&sort=biggest' )
		);

		$map = $this->page_at( $map_page . '?year=2026&month=6' );
		$this->assertSame(
			array(
				'year'  => array( '2026' ),
				'month' => array( '6' ),
			),
			$this->ticked( $map )
		);
		$this->assertSame( array( 1, 6, 7 ), array_keys( $this->offered( 'month', $map ) ), 'The map offers what the Catches page does.' );
		preg_match_all( '#class="creel-catch-filter creel-catch-filter-([a-z]+)"#', $map, $filters );
		$this->assertSame( array( 'species', 'location', 'year', 'month', 'moon' ), $filters[1], 'Right after Year.' );
		$this->assertStringContainsString( '<a class="creel-chip creel-map-list-link" href="' . esc_url( $catches_page . '?year=2026&month=6' ) . '">', $map );
		$this->assertStringContainsString( '<span class="creel-catch-total-count">1 catch on the map</span>', $map );
	}

	public function test_the_filters_picked_are_ticked(): void {
		$this->seed_journal();

		$page = $this->catches_page( 'species=walleye&year=2025&year=2024&sort=biggest' );

		$this->assertSame(
			array(
				'species' => array( 'walleye' ),
				'year'    => array( '2025', '2024' ),
			),
			$this->ticked( $page )
		);
		$this->assertMatchesRegularExpression( '#<option value="biggest" selected=\'selected\'>#', $page );
	}

	public function test_each_filter_picked_shows_as_a_chip_that_takes_it_away_with_clear_all(): void {
		$this->seed_journal();
		$catches_page = get_permalink( Starting_Content::catches_page() );

		$page = $this->catches_page( 'species=walleye&location=breakwater-light&year=2026&sort=oldest&pages=2' );

		$this->assertSame(
			array(
				'Walleye'          => $catches_page . '?location=breakwater-light&year=2026&sort=oldest',
				'Breakwater Light' => $catches_page . '?species=walleye&year=2026&sort=oldest',
				'2026'             => $catches_page . '?species=walleye&location=breakwater-light&sort=oldest',
				'Clear all'        => $catches_page . '?sort=oldest',
			),
			$this->chips( $page )
		);
		$this->assertStringContainsString( 'aria-label="Remove filter: Walleye"', $page );
		$this->assertSame( array(), $this->chips( $this->catches_page( 'sort=biggest' ) ), 'With nothing picked, there are no chips.' );
	}

	public function test_the_page_says_how_many_catches_match(): void {
		$this->seed_journal();

		$this->assertStringContainsString( '<span class="creel-catch-total-count">3 catches</span>', $this->catches_page( 'species=walleye' ) );
		$this->assertStringContainsString( 'Show 3 catches', $this->catches_page( 'species=walleye' ) );
		$this->assertStringContainsString( '<span class="creel-catch-total-count">1 catch</span>', $this->catches_page( 'species=walleye&year=2026' ) );

		$none = $this->catches_page( 'species=rock-bass&year=2026' );
		$this->assertStringContainsString( 'No catches match these filters.', $none );
		$this->assertStringContainsString( 'Clear all', $none );
	}

	public function test_biggest_and_oldest_first_sort_the_catches_the_filters_list(): void {
		$this->seed_journal();
		$c = $this->catches;

		$this->assertSame( array( $c['hidden walleye'], $c['walleye 2026'], $c['smallmouth'], $c['perch'], $c['rock bass'], $c['walleye 2025'] ), $this->listed( $this->catches_page( 'sort=biggest' ) ), 'The smallmouth and rock bass go by their estimated weights.' );
		$this->assertSame( array( $c['rock bass'], $c['walleye 2025'], $c['perch'], $c['hidden walleye'], $c['smallmouth'], $c['walleye 2026'] ), $this->listed( $this->catches_page( 'sort=oldest' ) ) );
		$this->assertSame( array( $c['hidden walleye'], $c['walleye 2026'], $c['walleye 2025'] ), $this->listed( $this->catches_page( 'species=walleye&sort=biggest' ) ) );
	}

	public function test_biggest_lists_fish_by_weight_weighed_or_estimated_then_by_length_then_the_rest_newest_first(): void {
		// A 20 in (50.8 cm) largemouth bass weighs 2.127 kg by its formula, which starts at 15 cm.
		// Coho salmon have no formula.
		$caught = array(
			'weighed'          => array( 'Walleye', '2026-06-10', array( 'weight_kg' => 2.0 ) ),
			'measured bass'    => array( 'Largemouth Bass', '2026-06-09', array( 'length_cm' => 50.8 ) ),
			'coho'             => array( 'Coho Salmon', '2026-06-08', array( 'length_cm' => 60.0 ) ),
			'small bass'       => array( 'Largemouth Bass', '2026-06-07', array( 'length_cm' => 12.7 ) ),
			'no size'          => array( 'Walleye', '2026-06-06', array() ),
			'both'             => array(
				'Yellow Perch',
				'2026-06-05',
				array(
					'length_cm' => 35.0,
					'weight_kg' => 0.3,
				),
			),
			'older no size'    => array( 'Rock Bass', '2026-06-04', array() ),
			'as heavy, before' => array( 'Walleye', '2026-06-01', array( 'weight_kg' => 2.0 ) ),
		);

		$c = array();
		foreach ( $caught as $name => list( $species, $local_date, $size ) ) {
			$c[ $name ] = $this->publish_catch( compact( 'species', 'local_date' ) + $size );
		}

		$this->assertSame(
			array( $c['measured bass'], $c['as heavy, before'], $c['weighed'], $c['both'], $c['coho'], $c['small bass'], $c['no size'], $c['older no size'] ),
			$this->listed( $this->catches_page( 'sort=biggest' ) ),
			'Of two as heavy, the earlier catch comes first; a fish with both figures goes by its weight.'
		);
	}

	public function test_an_old_heaviest_or_longest_address_lists_the_catches_newest_first(): void {
		$this->seed_journal();
		$newest_first = $this->listed( $this->catches_page() );

		foreach ( array( 'heaviest', 'longest' ) as $old ) {
			$page = $this->catches_page( 'sort=' . $old );

			$this->assertSame( $newest_first, $this->listed( $page ) );
			$this->assertMatchesRegularExpression( '#<option value="newest" selected=\'selected\'>#', $page );
		}
	}

	public function test_load_more_is_a_link_to_the_same_catches_with_one_more_page(): void {
		$this->seed_journal();
		$c       = $this->catches;
		$page_id = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => '<!-- wp:creel/catch-list {"source":"all","count":2,"showFilters":true} /-->',
			)
		);
		$address = get_permalink( $page_id );

		$first = $this->page_at( $address . '?species=walleye&species=yellow-perch' );
		$this->assertSame( array( $c['walleye 2026'], $c['hidden walleye'] ), $this->listed( $first ) );
		$this->assertSame( $address . '?species=walleye&species=yellow-perch&pages=2#creel-catch-' . $c['perch'], $this->load_more( $first ), 'It goes to the first catch it adds.' );

		$second = $this->page_at( $address . '?species=walleye&species=yellow-perch&pages=2' );
		$this->assertSame( array( $c['walleye 2026'], $c['hidden walleye'], $c['perch'], $c['walleye 2025'] ), $this->listed( $second ), 'It shows the catches before too.' );
		$this->assertStringContainsString( 'id="creel-catch-' . $c['perch'] . '"', $second );
		$this->assertSame( '', $this->load_more( $second ), 'With every catch shown, there\'s no Load more.' );
	}

	public function test_a_year_filter_is_never_taken_for_a_date_archive(): void {
		$this->seed_journal();
		$page_id = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => '<!-- wp:creel/catch-list {"source":"all","showFilters":true} /-->',
			)
		);

		$catches_page = $this->catches_page( 'year=2024' );
		$this->assertSame( array( $this->catches['rock bass'] ), $this->listed( $catches_page ) );
		$this->assertSame( array( $this->catches['rock bass'] ), $this->listed( $this->page_at( get_permalink( $page_id ) . '?year=2024' ) ), 'Nor on a page.' );

		$post_id = self::factory()->post->create( array( 'post_content' => '<!-- wp:creel/catch-list {"source":"all","showFilters":true} /-->' ) );
		$this->assertSame( array( $this->catches['rock bass'] ), $this->listed( $this->page_at( get_permalink( $post_id ) . '?year=2024' ) ), 'Nor on a post.' );

		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $page_id );
		$this->assertSame( array( $this->catches['rock bass'] ), $this->listed( $this->page_at( home_url( '/?year=2024' ) ) ), 'Nor on the front page.' );
	}

	public function test_see_these_on_the_map_opens_the_map_page_with_the_same_filters(): void {
		$this->seed_journal();
		wp_trash_post( Starting_Content::map_page() );
		$this->assertStringNotContainsString( 'creel-catch-map-link', $this->catches_page(), 'With no Map page, there\'s no link.' );

		self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'A map of one catch',
				'post_content' => '<!-- wp:creel/map {"source":"catch"} /-->',
			)
		);
		$map_id = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'Map',
				'post_content' => '<!-- wp:group --><div class="wp-block-group"><!-- wp:creel/map /--></div><!-- /wp:group -->',
			)
		);

		$this->assertStringContainsString(
			'<a class="creel-chip creel-catch-map-link" href="' . esc_url( get_permalink( $map_id ) . '?species=walleye&year=2025' ) . '">',
			$this->catches_page( 'species=walleye&year=2025&sort=heaviest&pages=2' )
		);
	}

	public function test_a_map_square_lists_the_catches_that_show_their_cell_in_it_with_a_chip_that_takes_it_away(): void {
		$this->set_privacy( array( 'default_level' => Privacy_Rules::EXACT ) );
		// Made-up positions out at sea: three in one cell, one in the next cell east, one far away.
		$walleye = $this->catch_at( 12.3456789, -45.6789123, 'Walleye', '2026-06-03', array( 'privacy_level' => Privacy_Rules::APPROXIMATE ) );
		$perch   = $this->catch_at( 12.3458789, -45.6787123, 'Yellow Perch', '2026-06-02' );
		$private = $this->catch_at( 12.3457789, -45.6788123, 'Walleye', '2026-06-01', array( 'privacy_level' => Privacy_Rules::LOCATION_NAME ) );
		$beside  = $this->catch_at( 12.3456789, -45.6600123, 'Walleye', '2026-05-30' );
		$far     = $this->catch_at( 14.3456789, -47.6789123, 'Walleye', '2026-05-29' );
		$cell    = Catches::cell( $walleye );
		$square  = $cell->id();
		$merged  = Square::from_id( sprintf( '1km-%d-%d-2', $cell->x - $cell->x % 2, $cell->y - $cell->y % 2 ) );
		$catches = get_permalink( Starting_Content::catches_page() );
		$this->assertEquals( $cell, Catches::cell( $private ), 'The Location name only catch was made in the same cell.' );

		$page = $this->catches_page( 'square=' . $square );

		$this->assertSame( array( $walleye, $perch ), $this->listed( $page ), 'A catch that shows no cell is in no square, wherever it was made.' );
		$this->assertSame(
			array(
				'In one map square' => $catches,
				'Clear all'         => $catches,
			),
			$this->chips( $page )
		);
		$this->assertStringContainsString( 'aria-label="Remove filter: In one map square"', $page );
		$this->assertStringContainsString( '<input type="hidden" name="square" value="' . $square . '">', $page, 'The form keeps the square as other filters change.' );
		$this->assertSame( array( $walleye ), $this->listed( $this->catches_page( 'species=walleye&square=' . $square ) ) );
		$this->assertSame( $catches . '?square=' . $square, $this->chips( $this->catches_page( 'species=walleye&square=' . $square ) )['Walleye'] );
		$this->assertContains( $beside, $this->listed( $this->catches_page( 'square=' . $merged->id() ) ), 'A square of merged cells holds each of them.' );
		$this->assertNotContains( $far, $this->listed( $this->catches_page( 'square=' . $merged->id() ) ) );
		$this->assertSame( array( $walleye, $perch, $private, $beside, $far ), $this->listed( $this->catches_page( 'square=1km-1-2-3' ) ), 'An address with no square of the grid lists every catch.' );
	}

	/**
	 * Publishes a catch made at a made-up position.
	 *
	 * @param float                $latitude   Where it was caught.
	 * @param float                $longitude  Where it was caught.
	 * @param string               $species    Its species.
	 * @param string               $local_date When.
	 * @param array<string, mixed> $fields     Its other fields.
	 * @return int The catch's ID.
	 */
	private function catch_at( float $latitude, float $longitude, string $species, string $local_date, array $fields = array() ): int {
		return $this->publish_catch(
			$fields + array(
				'species'    => $species,
				'local_date' => $local_date,
				'position'   => new Position( $latitude, $longitude ),
			)
		);
	}

	/**
	 * Seeds a journal of catches made off Oregon at each sun stage but night, under a new moon, in
	 * the first quarter and under a full moon: one Hidden, one with no time, so no sun stage, and a
	 * draft, whose stage and phase count nowhere.
	 *
	 * @return array<string, int> The published catches, by name.
	 */
	private function seed_sun_and_moon(): array {
		$at_sea = static fn( string $local_date, string $local_time, array $fields = array() ): array => $fields + array(
			'species'    => 'Walleye',
			'local_date' => $local_date,
			'local_time' => $local_time,
			'utc_offset' => '-07:00',
			'position'   => new Position( ...self::AT_SEA ),
		);

		$catches = array(
			'no time new moon'      => $this->publish_catch( $at_sea( '2026-07-14', '', array( 'species' => 'Yellow Perch' ) ) ),
			'dusk full moon'        => $this->publish_catch( $at_sea( '2026-06-29', '21:00', array( 'species' => 'Yellow Perch' ) ) ),
			'hidden dusk full moon' => $this->publish_catch( $at_sea( '2026-06-29', '20:50', array( 'privacy_level' => Privacy_Rules::HIDDEN ) ) ),
			'day full moon'         => $this->publish_catch( $at_sea( '2026-06-29', '12:00', array( 'species' => 'Yellow Perch' ) ) ),
			'dawn first quarter'    => $this->publish_catch( $at_sea( '2026-06-21', '05:10' ) ),
		);
		Catches::create( $at_sea( '2026-06-29', '05:10' ) );

		return $catches;
	}

	/**
	 * Seeds a journal of catches in June and July of 2025 and 2026, June 2024 and January 2026, at
	 * a public location and none, one Hidden, and a draft from February, whose month counts nowhere.
	 * Only June 2026's catch is on the map.
	 *
	 * @return array<string, int> The published catches, by name.
	 */
	private function seed_months(): array {
		$breakwater = Locations::create( 'Breakwater Light' );
		$caught     = static fn( string $species, string $local_date, array $fields = array() ): array => $fields + array(
			'species'    => $species,
			'local_date' => $local_date,
		);

		$catches = array(
			'june 2024'        => $this->publish_catch( $caught( 'Walleye', '2024-06-30', array( 'location' => $breakwater ) ) ),
			'june 2025'        => $this->publish_catch( $caught( 'Yellow Perch', '2025-06-02' ) ),
			'hidden june 2025' => $this->publish_catch(
				$caught(
					'Walleye',
					'2025-06-21',
					array(
						'location'      => $breakwater,
						'privacy_level' => Privacy_Rules::HIDDEN,
					)
				)
			),
			'july 2025'        => $this->publish_catch( $caught( 'Yellow Perch', '2025-07-20' ) ),
			'january 2026'     => $this->publish_catch( $caught( 'Yellow Perch', '2026-01-10' ) ),
			'june 2026'        => $this->publish_catch(
				$caught(
					'Walleye',
					'2026-06-14',
					array(
						'location' => $breakwater,
						'position' => new Position( ...self::AT_SEA ),
					)
				)
			),
			'july 2026'        => $this->publish_catch( $caught( 'Walleye', '2026-07-04' ) ),
		);
		Catches::create( $caught( 'Walleye', '2026-02-03' ) );

		return $catches;
	}

	/**
	 * Seeds a journal of published catches of four species, in three years, at a public location,
	 * at a Location name only one and at a Hidden one, with a catch that hides where it was made,
	 * and a draft of a fifth species.
	 */
	private function seed_journal(): void {
		$breakwater = Locations::create( 'Breakwater Light' );
		$mill_pond  = Locations::create( 'Mill Pond', array( 'privacy_level' => Privacy_Rules::LOCATION_NAME ) );
		$hushwater  = Locations::create( 'Hushwater Pond', array( 'privacy_level' => Privacy_Rules::HIDDEN ) );

		$this->catches = array(
			'walleye 2026'   => $this->publish_catch(
				array(
					'species'    => 'Walleye',
					'local_date' => '2026-06-03',
					'location'   => $breakwater,
					'length_cm'  => 55.0,
					'weight_kg'  => 2.0,
				)
			),
			'smallmouth'     => $this->publish_catch(
				array(
					'species'    => 'Smallmouth Bass',
					'local_date' => '2026-01-10',
					'location'   => $mill_pond,
					'length_cm'  => 40.0,
				)
			),
			'hidden walleye' => $this->publish_catch(
				array(
					'species'       => 'Walleye',
					'local_date'    => '2025-08-01',
					'location'      => $breakwater,
					'privacy_level' => Privacy_Rules::HIDDEN,
					'weight_kg'     => 3.1,
				)
			),
			'perch'          => $this->publish_catch(
				array(
					'species'    => 'Yellow Perch',
					'local_date' => '2025-07-04',
					'location'   => $breakwater,
					'weight_kg'  => 0.3,
				)
			),
			'walleye 2025'   => $this->publish_catch(
				array(
					'species'    => 'Walleye',
					'local_date' => '2025-05-01',
					'location'   => $mill_pond,
				)
			),
			'rock bass'      => $this->publish_catch(
				array(
					'species'    => 'Rock Bass',
					'local_date' => '2024-06-01',
					'location'   => $hushwater,
					'length_cm'  => 20.0,
				)
			),
		);
		Catches::create(
			array(
				'species'    => 'Muskellunge',
				'local_date' => '2026-06-05',
			)
		);
	}

	/**
	 * What a filter offers, in order.
	 *
	 * @param string $filter The filter's field name.
	 * @param string $html   The page.
	 * @return array<string, array{string, int}> Each value's label and count, by value.
	 */
	private function offered( string $filter, string $html ): array {
		preg_match_all( '#<input type="checkbox" name="' . $filter . '" value="([^"]*)"[^>]*><span class="creel-catch-filter-name">([^<]*)</span> <span class="creel-catch-filter-count">(\d+)</span>#', $html, $choices, PREG_SET_ORDER );

		$offered = array();
		foreach ( $choices as $choice ) {
			$offered[ $choice[1] ] = array( html_entity_decode( $choice[2] ), (int) $choice[3] );
		}

		return $offered;
	}

	/**
	 * The boxes ticked in the filters.
	 *
	 * @param string $html The page.
	 * @return array<string, string[]> The values ticked, by filter.
	 */
	private function ticked( string $html ): array {
		preg_match_all( '#<input type="checkbox" name="([^"]+)" value="([^"]*)" checked#', $html, $boxes, PREG_SET_ORDER );

		$ticked = array();
		foreach ( $boxes as $box ) {
			$ticked[ $box[1] ][] = $box[2];
		}

		return $ticked;
	}

	/**
	 * The sorts offered, in order.
	 *
	 * @param string $html The page.
	 * @return string[] Their labels.
	 */
	private function sorts( string $html ): array {
		preg_match( '#<select name="sort">(.*?)</select>#s', $html, $select );
		preg_match_all( '#<option[^>]*>([^<]*)</option>#', $select[1] ?? '', $options );

		return $options[1];
	}

	/**
	 * The chips of the filters picked, and Clear all.
	 *
	 * @param string $html The page.
	 * @return array<string, string> Where each links to, by its text.
	 */
	private function chips( string $html ): array {
		preg_match_all( '#<a class="creel-catch-(?:chip|chips-clear)" href="([^"]+)"[^>]*>([^<]+)#', $html, $chips, PREG_SET_ORDER );

		$links = array();
		foreach ( $chips as $chip ) {
			$links[ html_entity_decode( $chip[2] ) ] = html_entity_decode( $chip[1] );
		}

		return $links;
	}

	/**
	 * Where a page's Load more links to.
	 *
	 * @param string $html The page.
	 * @return string The address, or '' if there's no Load more.
	 */
	private function load_more( string $html ): string {
		return preg_match( '#<a class="creel-chip creel-catch-more-link" href="([^"]+)"><span>Load more</span></a>#', $html, $link ) ? html_entity_decode( $link[1] ) : '';
	}

	/**
	 * The Catches page as a visitor gets it.
	 *
	 * @param string $query What follows the ? in its address, if anything.
	 * @return string The page's HTML.
	 */
	private function catches_page( string $query = '' ): string {
		return $this->page_at( get_permalink( Starting_Content::catches_page() ) . ( '' !== $query ? '?' . $query : '' ) );
	}

	/**
	 * A page of the site as a visitor gets it.
	 *
	 * @param string $address The page's address.
	 * @return string The page's HTML.
	 */
	private function page_at( string $address ): string {
		wp_set_current_user( 0 );
		$page = $this->request_page( $address );
		$this->assertSame( 200, $page['status'], "{$address} should be found." );

		return $page['html'];
	}

	/**
	 * The catches a page's cards link to, in order.
	 *
	 * @param string $html The page.
	 * @return int[] The catches' IDs.
	 */
	private function listed( string $html ): array {
		preg_match_all( '#class="creel-catch-card-link" href="([^"]+)"#', $html, $links );

		return array_map( static fn( string $link ): int => url_to_postid( html_entity_decode( $link ) ), $links[1] );
	}
}
