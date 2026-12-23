<?php
/**
 * Tests for the filters the angler offers visitors.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Locations;
use Creel\Position;
use Creel\Settings;
use Creel\Starting_Content;

/**
 * The angler chooses which of the six filters visitors are offered (decided in #224): a switch for
 * each in Settings › creel's General section, "Filters offered", every one on at first. They apply
 * wherever filters show: the Catches page, the Map page's box over the map and any page with a
 * filtered Catch list. A filter switched off has no dropdown, but still narrows the list when a
 * link picks it, such as a month column on the Stats page: its chip shows, and the form keeps it as
 * hidden fields, as it keeps a map square, till the chip takes it away. Sort always shows.
 *
 * The positions are made up, out at sea: the Pacific off Oregon, where on June 21, 2026 by its
 * summer clock (UTC-7) dawn runs from 04:56 to 06:33, in the moon's first quarter; the moon is full
 * on June 29.
 */
final class Filters_Offered_Test extends Journal_Test_Case {

	/**
	 * The six filters, in the filter bar's order.
	 */
	private const ALL_SIX = array( 'species', 'location', 'year', 'month', 'sun', 'moon' );

	/**
	 * Off Oregon.
	 */
	private const AT_SEA = array( 45.0012345, -125.0012345 );

	/**
	 * The journal's catches, by name (see set_up()).
	 *
	 * @var array<string, int>
	 */
	private array $catches = array();

	public function set_up(): void {
		parent::set_up();
		$this->activate_fresh_journal();
		$this->set_privacy( array( 'default_level' => 'approximate' ) );

		$breakwater    = Locations::create( 'Breakwater Light' );
		$at_sea        = static fn( string $species, string $local_date, string $local_time ): array => array(
			'species'    => $species,
			'local_date' => $local_date,
			'local_time' => $local_time,
			'utc_offset' => '-07:00',
			'location'   => $breakwater,
			'position'   => new Position( ...self::AT_SEA ),
		);
		$this->catches = array(
			'dawn june 2026'  => $this->publish_catch( $at_sea( 'Walleye', '2026-06-21', '05:10' ) ),
			'dusk june 2026'  => $this->publish_catch( $at_sea( 'Yellow Perch', '2026-06-29', '21:00' ) ),
			'dusk july 2025'  => $this->publish_catch( $at_sea( 'Walleye', '2025-07-20', '21:30' ) ),
			'day august 2025' => $this->publish_catch( $at_sea( 'Yellow Perch', '2025-08-02', '12:00' ) ),
		);
	}

	public function test_settings_has_filters_offered_in_general_a_box_per_filter_in_the_bars_order_each_ticked_at_first(): void {
		$this->sign_in_as( 'administrator' );

		$screen = $this->settings_screen();

		$this->assertSame( 1, preg_match( '#<h2[^>]*>General</h2>(.*?)<h2[^>]*>#s', $screen, $general ), 'Settings › creel should have a General section.' );
		$this->assertSame( array( 'Units', 'Filters offered' ), $this->rows( $general[1] ) );
		$this->assertSame(
			array(
				'species'  => array( 'Species', true ),
				'location' => array( 'Location', true ),
				'year'     => array( 'Year', true ),
				'month'    => array( 'Month', true ),
				'sun'      => array( 'Sun', true ),
				'moon'     => array( 'Moon', true ),
			),
			$this->switches( $screen )
		);
		$this->assertStringContainsString(
			'Visitors pick from these filters on the Catches page, the Map page and any filtered Catch list or map. A link from the Stats page still filters by one switched off.',
			html_entity_decode( wp_strip_all_tags( $general[1] ), ENT_QUOTES )
		);
	}

	public function test_settings_saves_the_switches(): void {
		$this->sign_in_as( 'administrator' );
		$this->settings_screen();

		// As the form sends them: a 0 before each box, then a 1 for each one ticked.
		update_option(
			Settings::OPTION,
			array(
				'units'           => 'metric',
				'filters_offered' => array(
					'species'  => '1',
					'location' => '1',
					'year'     => '1',
					'month'    => '0',
					'sun'      => '0',
					'moon'     => '1',
					'weather'  => '1',
				),
			)
		);

		$this->assertSame( array( 'species', 'location', 'year', 'moon', 'sort' ), $this->bar( $this->catches_page() ) );
		$this->sign_in_as( 'administrator' );
		$this->assertSame( array( true, true, true, false, false, true ), array_column( $this->switches( $this->settings_screen() ), 1 ) );
		$this->assertSame( array( 'species', 'location', 'year', 'month', 'sun', 'moon' ), array_keys( get_option( Settings::OPTION )['filters_offered'] ), 'A filter creel doesn\'t know isn\'t saved.' );

		update_option( Settings::OPTION, array( 'filters_offered' => array( 'sun' => '1' ) ) );
		$this->assertSame( array( 'species', 'location', 'year', 'sun', 'moon', 'sort' ), $this->bar( $this->catches_page() ), 'A switch not sent is left as it was.' );

		update_option( Settings::OPTION, array( 'filters_offered' => 'none' ) );
		$this->assertSame( array( 'species', 'location', 'year', 'sun', 'moon', 'sort' ), $this->bar( $this->catches_page() ), 'Switches sent as something else are left as they were.' );
	}

	public function test_each_filter_switched_off_leaves_its_dropdown_out_of_the_catches_page_the_maps_box_and_a_filtered_catch_list(): void {
		$list = get_permalink( $this->page_with_a_filtered_catch_list() );
		$map  = get_permalink( Starting_Content::map_page() );

		$this->assertSame( array( ...self::ALL_SIX, 'sort' ), $this->bar( $this->catches_page() ), 'Every filter is offered at first.' );
		$this->assertSame( self::ALL_SIX, $this->bar( $this->page_at( $map ) ) );
		$this->assertSame( array( ...self::ALL_SIX, 'sort' ), $this->bar( $this->page_at( $list ) ) );

		foreach ( self::ALL_SIX as $filter ) {
			$this->offer_all_but( $filter );
			$others = array_values( array_diff( self::ALL_SIX, array( $filter ) ) );

			$this->assertSame( array( ...$others, 'sort' ), $this->bar( $this->catches_page() ), "The Catches page, with {$filter} switched off." );
			$this->assertSame( $others, $this->bar( $this->page_at( $map ) ), "The Map page's box, with {$filter} switched off." );
			$this->assertSame( array( ...$others, 'sort' ), $this->bar( $this->page_at( $list ) ), "A filtered Catch list, with {$filter} switched off." );
		}
	}

	public function test_a_switch_missing_from_the_settings_counts_as_on(): void {
		update_option(
			Settings::OPTION,
			array(
				'units'           => 'metric',
				'filters_offered' => array( 'sun' => false ),
			)
		);
		$this->assertSame( array( 'species', 'location', 'year', 'month', 'moon', 'sort' ), $this->bar( $this->catches_page() ) );

		update_option( Settings::OPTION, array( 'units' => 'metric' ) );
		$this->assertSame( array( ...self::ALL_SIX, 'sort' ), $this->bar( $this->catches_page() ), 'Settings saved before the switches offer every filter.' );
	}

	public function test_with_all_six_switched_off_the_bar_shows_just_sort_plus_chips_when_a_link_narrows_the_list(): void {
		$catches_page = get_permalink( Starting_Content::catches_page() );
		$this->offer_all_but( ...self::ALL_SIX );

		$page = $this->catches_page();
		$this->assertSame( array( 'sort' ), $this->bar( $page ) );
		$this->assertSame( array( 'Newest first', 'Oldest first', 'Biggest' ), $this->sorts( $page ), 'Sort isn\'t a filter: it always shows.' );
		$this->assertSame( array(), $this->chips( $page ) );
		$this->assertCount( 4, $this->listed( $page ) );

		$page = $this->catches_page( 'species=walleye&month=6' );
		$this->assertSame( array( 'sort' ), $this->bar( $page ) );
		$this->assertSame(
			array(
				'Walleye'   => $catches_page . '?month=6',
				'June'      => $catches_page . '?species=walleye',
				'Clear all' => $catches_page,
			),
			$this->chips( $page )
		);
		$this->assertSame( 'species=walleye&month=6&sort=newest', $this->sent( $page ) );
		$this->assertSame( array( $this->catches['dawn june 2026'] ), $this->listed( $page ) );
	}

	public function test_a_filter_switched_off_still_narrows_the_list_from_the_address_with_its_chip_and_the_form_keeps_it(): void {
		$c            = $this->catches;
		$catches_page = get_permalink( Starting_Content::catches_page() );
		$this->offer_all_but( 'month' );

		$page = $this->catches_page( 'year=2026&month=6&sun=dawn&sun=dusk&sort=oldest' );

		$this->assertSame( array( $c['dawn june 2026'], $c['dusk june 2026'] ), $this->listed( $page ) );
		$this->assertSame(
			array(
				'2026'      => $catches_page . '?month=6&sun=dawn&sun=dusk&sort=oldest',
				'June'      => $catches_page . '?year=2026&sun=dawn&sun=dusk&sort=oldest',
				'Dawn'      => $catches_page . '?year=2026&month=6&sun=dusk&sort=oldest',
				'Dusk'      => $catches_page . '?year=2026&month=6&sun=dawn&sort=oldest',
				'Clear all' => $catches_page . '?sort=oldest',
			),
			$this->chips( $page ),
			'The month has its chip, so a visitor sees why the list is narrowed and can take it off.'
		);
		$this->assertSame( 'year=2026&month=6&sun=dawn&sun=dusk&sort=oldest', $this->sent( $page ), 'The form keeps the month, in its place in the address, as other filters change.' );
		$this->assertSame( array( 'species', 'location', 'year', 'sun', 'moon', 'sort' ), $this->bar( $page ) );
		$this->assertSame( array( $c['dusk june 2026'], $c['dusk july 2025'] ), $this->listed( $this->catches_page( 'month=6&month=7&sun=dusk' ) ) );
	}

	public function test_on_the_map_page_a_filter_switched_off_still_narrows_with_its_chip_in_the_box_and_the_form_keeps_it(): void {
		$catches_page = get_permalink( Starting_Content::catches_page() );
		$map_page     = get_permalink( Starting_Content::map_page() );
		$this->offer_all_but( 'month' );

		$map = $this->page_at( $map_page . '?year=2026&month=6' );

		$this->assertSame( array( 'species', 'location', 'year', 'sun', 'moon' ), $this->bar( $map ) );
		$this->assertSame( array( 'June' => $map_page . '?year=2026' ), $this->chips( $map ), 'Only the month has a chip: the year has its dropdown.' );
		$this->assertStringContainsString( 'aria-label="Remove filter: June"', $map );
		$this->assertSame( 'year=2026&month=6', $this->sent( $map ), 'The form keeps the month as other filters change.' );
		$this->assertStringContainsString( '<span class="creel-catch-total-count">2 catches on the map</span>', $map );
		$this->assertStringContainsString( '<a class="creel-chip creel-map-list-link" href="' . esc_url( $catches_page . '?year=2026&month=6' ) . '">', $map );
		$this->assertSame( array(), $this->chips( $this->page_at( $map_page . '?year=2026' ) ), 'With nothing switched off picked, the box has no chips, as before.' );
	}

	public function test_on_the_map_page_with_all_six_switched_off_the_box_shows_just_its_count_and_list_them_plus_chips(): void {
		$map_page = get_permalink( Starting_Content::map_page() );
		$this->offer_all_but( ...self::ALL_SIX );

		$map = $this->page_at( $map_page );
		$this->assertSame( array(), $this->bar( $map ) );
		$this->assertSame( array(), $this->chips( $map ) );
		$this->assertStringContainsString( '<span class="creel-catch-total-count">4 catches on the map</span>', $map );
		$this->assertStringContainsString( 'creel-map-list-link', $map );

		$map = $this->page_at( $map_page . '?species=walleye&month=6' );
		$this->assertSame( array(), $this->bar( $map ) );
		$this->assertSame(
			array(
				'Walleye' => $map_page . '?month=6',
				'June'    => $map_page . '?species=walleye',
			),
			$this->chips( $map )
		);
		$this->assertSame( 'species=walleye&month=6', $this->sent( $map ) );
		$this->assertStringContainsString( '<span class="creel-catch-total-count">1 catch on the map</span>', $map );
	}

	/**
	 * Switches off some filters in Settings › creel, and every other on.
	 *
	 * @param string ...$filters The filters to switch off, by their names in the address.
	 */
	private function offer_all_but( string ...$filters ): void {
		$settings                    = get_option( Settings::OPTION, array() );
		$settings['filters_offered'] = array_map( static fn( string $filter ): bool => ! in_array( $filter, $filters, true ), array_combine( self::ALL_SIX, self::ALL_SIX ) );
		update_option( Settings::OPTION, $settings );
	}

	/**
	 * Makes a page of the site's own with a Catch list of every catch, its filters shown.
	 *
	 * @return int The page's ID.
	 */
	private function page_with_a_filtered_catch_list(): int {
		return self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'Our catches',
				'post_content' => '<!-- wp:creel/catch-list {"source":"all","showFilters":true} /-->',
			)
		);
	}

	/**
	 * The names of a settings section's rows, in order.
	 *
	 * @param string $html The section's HTML.
	 * @return string[]
	 */
	private function rows( string $html ): array {
		preg_match_all( '#<th scope="row"[^>]*>(?:<label[^>]*>)?([^<]*)#', $html, $rows );

		return array_map( static fn( string $row ): string => html_entity_decode( trim( $row ), ENT_QUOTES ), $rows[1] );
	}

	/**
	 * Settings › creel's switches for the filters offered, in order, each sent with a 0 before it.
	 *
	 * @param string $html The screen.
	 * @return array<string, array{string, bool}> Each box's label and whether it's ticked, by filter.
	 */
	private function switches( string $html ): array {
		preg_match_all( '#<input type="hidden" name="creel_settings\[filters_offered\]\[([a-z]+)\]" value="0">\s*<label>\s*<input type="checkbox" name="creel_settings\[filters_offered\]\[\1\]" value="1"([^>]*)>\s*([^<]*?)\s*</label>#', $html, $boxes, PREG_SET_ORDER );

		$switches = array();
		foreach ( $boxes as $box ) {
			$switches[ $box[1] ] = array( html_entity_decode( $box[3] ), str_contains( $box[2], 'checked' ) );
		}

		return $switches;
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
	 * The filters' dropdowns and the sort a page shows, in order.
	 *
	 * @param string $html The page.
	 * @return string[] Each dropdown's filter, and sort.
	 */
	private function bar( string $html ): array {
		preg_match_all( '#class="creel-catch-(?:filter creel-catch-filter-([a-z]+)|(sort))"#', $html, $found );

		return array_values( array_filter( array_map( static fn( string $filter, string $sort ): string => $filter . $sort, $found[1], $found[2] ) ) );
	}

	/**
	 * What a page's filters form sends, as the browser would: its hidden fields, the boxes ticked
	 * and the sort picked, in order.
	 *
	 * @param string $html The page.
	 * @return string The fields, as a query.
	 */
	private function sent( string $html ): string {
		$this->assertSame( 1, preg_match( '#<form class="creel-catch-filters".*?</form>#s', $html, $form ), 'The page should have a filters form.' );
		$fields = new WP_HTML_Tag_Processor( $form[0] );
		$sent   = array();
		$select = null;
		while ( $fields->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
			$tag = $fields->get_tag();
			if ( 'SELECT' === $tag ) {
				$select = $fields->is_tag_closer() ? null : (string) $fields->get_attribute( 'name' );
			} elseif ( 'OPTION' === $tag && null !== $select && null !== $fields->get_attribute( 'selected' ) ) {
				$sent[] = $select . '=' . $fields->get_attribute( 'value' );
			} elseif ( 'INPUT' === $tag && ( 'hidden' === $fields->get_attribute( 'type' ) || null !== $fields->get_attribute( 'checked' ) ) ) {
				$sent[] = $fields->get_attribute( 'name' ) . '=' . $fields->get_attribute( 'value' );
			}
		}

		return implode( '&', $sent );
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
	 * The catches a page's cards link to, in order.
	 *
	 * @param string $html The page.
	 * @return int[] The catches' IDs.
	 */
	private function listed( string $html ): array {
		preg_match_all( '#class="creel-catch-card-link" href="([^"]+)"#', $html, $links );

		return array_map( static fn( string $link ): int => url_to_postid( html_entity_decode( $link ) ), $links[1] );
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
}
