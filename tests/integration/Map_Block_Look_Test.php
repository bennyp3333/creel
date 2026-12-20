<?php
/**
 * Tests for how the Map block's maps look.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Position;
use Creel\Starting_Content;

/**
 * Every creel map follows one rule: Settings › creel › Maps holds the site's base map, colours,
 * water, visitors' switch and legend, and each Map block can pick its own base map, colours and
 * water. Each block also sets its shading, height, starting view, filter panel, buttons and
 * zooming. The Map page fills the screen with filters open, mouse-wheel zoom on and no full-screen
 * button; other maps are 360 px high, with no filters, no mouse-wheel zoom and a full-screen
 * button. The page holds each map's look, and the shared map code draws it.
 *
 * The positions here are made up, out at sea.
 */
final class Map_Block_Look_Test extends Journal_Test_Case {

	public function set_up(): void {
		parent::set_up();
		$this->set_privacy( array( 'default_level' => 'approximate' ) );
	}

	public function test_a_map_takes_the_sites_base_map_colours_and_water(): void {
		$this->set_maps(
			array(
				'base_map'    => 'usgs-topo',
				'map_colours' => 'grey',
				'map_water'   => 'bolder',
			)
		);

		$look = $this->look_of( $this->page_holding( $this->map_of( $this->catch_at_sea() ) ) );

		$this->assertSame( 'https://basemap.nationalmap.gov/arcgis/rest/services/USGSTopo/MapServer/tile/{z}/{y}/{x}', $look['base']['url'] );
		$this->assertStringContainsString( 'U.S. Geological Survey', $look['base']['attribution'], 'Its credit always shows.' );
		$this->assertSame( 'url(#creel-water-cbe7ff-grey)', $look['base']['filter'] );
		$this->assertStringStartsWith( '<filter id="creel-water-cbe7ff-grey"', $look['waterFilters']['creel-water-cbe7ff-grey'] );
		$this->assertNull( $look['second'], 'No visitors\' switch.' );
		$this->assertNull( $look['outline'] );
	}

	public function test_a_map_block_can_pick_its_own_base_map_colours_and_water(): void {
		$this->set_maps( array( 'map_water' => 'bolder' ) );

		$look = $this->look_of(
			$this->page_holding(
				$this->map_of(
					$this->catch_at_sea(),
					array(
						'baseMap' => 'opentopomap',
						'colours' => 'muted',
						'water'   => 'outlined',
					)
				)
			)
		);

		$this->assertSame( 'https://{s}.tile.opentopomap.org/{z}/{x}/{y}.png', $look['base']['url'] );
		$this->assertSame( 'saturate(0.3) brightness(1.06) contrast(0.9)', $look['base']['filter'] );
		$this->assertSame( 'https://basemap.nationalmap.gov/arcgis/rest/services/USGSHydroCached/MapServer/tile/{z}/{y}/{x}', $look['outline']['url'] );
	}

	public function test_the_visitors_switch_offers_a_second_base_map(): void {
		$this->set_maps( array( 'second_base_map' => 'usgs-imagery' ) );

		$look = $this->look_of( $this->page_holding( $this->map_of( $this->catch_at_sea() ) ) );

		$this->assertSame( 'OpenStreetMap', $look['base']['name'] );
		$this->assertSame( 'USGS Imagery', $look['second']['name'] );
	}

	public function test_the_map_page_fills_the_screen_with_filters_open_wheel_zoom_and_no_full_screen_button(): void {
		$this->activate_fresh_journal();
		$this->catch_at_sea();

		$html = $this->request_page( get_permalink( Starting_Content::map_page() ) )['html'];
		$look = $this->look_of( $html );

		$this->assertStringContainsString( 'class="creel-map is-full-screen"', $html );
		$this->assertContains( 'has-filters', $this->map_classes( $html ) );
		$this->assertNotContains( 'is-filters-hidden', $this->map_classes( $html ) );
		$this->assertTrue( $look['zoomButtons'] );
		$this->assertTrue( $look['wheelZoom'] );
		$this->assertFalse( $look['fullScreen'] );
		$this->assertNull( $look['view'], 'It fits all catches.' );
		$this->assertNotNull( $this->map_legend( $html ) );
	}

	public function test_other_maps_are_360_px_with_no_filters_no_wheel_zoom_and_a_full_screen_button(): void {
		$session = $this->publish_session( array( 'local_date' => '2026-06-14' ) );
		$this->catch_at_sea( array( 'session' => $session ) );

		$html = $this->request_page( get_permalink( $session ) )['html'];
		$look = $this->look_of( $html );

		$this->assertStringContainsString( 'class="creel-map" style="height: 360px"', $html );
		$this->assertStringNotContainsString( '<form class="creel-catch-filters"', $html );
		$this->assertTrue( $look['zoomButtons'] );
		$this->assertFalse( $look['wheelZoom'] );
		$this->assertTrue( $look['fullScreen'] );
		$this->assertNull( $look['view'] );
		$this->assertNotNull( $this->map_legend( $html ) );
	}

	public function test_the_map_pages_filters_can_sit_behind_a_filters_button_or_be_left_off(): void {
		$this->activate_fresh_journal();
		$this->catch_at_sea();
		$map_page = Starting_Content::map_page();

		wp_update_post(
			array(
				'ID'           => $map_page,
				'post_content' => '<!-- wp:creel/map {"fillScreen":true,"filters":"button"} /-->',
			)
		);
		$html = $this->request_page( get_permalink( $map_page ) )['html'];
		$this->assertContains( 'is-filters-hidden', $this->map_classes( $html ), 'Hidden behind the Filters button.' );
		$this->assertStringContainsString( 'class="creel-catch-filters-open"', $html );

		wp_update_post(
			array(
				'ID'           => $map_page,
				'post_content' => '<!-- wp:creel/map {"fillScreen":true,"filters":"none"} /-->',
			)
		);
		$html = $this->request_page( get_permalink( $map_page ) )['html'];
		$this->assertStringNotContainsString( '<form class="creel-catch-filters"', $html );
		$this->assertSame( 1, array_sum( array_column( $this->map_data( $html )['cells'], 'count' ) ), 'Every catch, still.' );
	}

	public function test_the_legend_can_be_turned_off_or_reworded(): void {
		$map = $this->map_of( $this->catch_at_sea() );

		$this->set_maps( array( 'map_legend_text' => 'Squares are {size} wide.' ) );
		$this->assertSame( 'Fewer More · Squares are about 1 km wide.', $this->map_legend( $this->page_holding( $map ) ) );

		$this->set_maps( array( 'map_legend' => false ) );
		$this->assertStringNotContainsString( 'creel-map-legend', $this->page_holding( $map ) );
	}

	public function test_each_maps_legend_sits_behind_an_i_button_closed_at_first(): void {
		$map  = $this->map_of( $this->catch_at_sea() );
		$page = new WP_HTML_Tag_Processor( $this->page_holding( $map . $map ) );

		$first  = $this->assertLegendBehindClosedButton( $page, 'The first map\'s legend' );
		$second = $this->assertLegendBehindClosedButton( $page, 'The second map\'s legend' );
		$this->assertNotSame( $first, $second, 'Each button opens its own map\'s legend.' );
	}

	public function test_a_block_shades_in_classic_or_its_own_colour_at_its_own_strength(): void {
		$catch_id = $this->catch_at_sea();

		$classic = $this->page_holding( $this->map_of( $catch_id ) );
		$this->assertSame( array( 0, '#3b4cc0' ), $this->look_of( $classic )['shading'][0] );
		$this->assertSame( 0.85, $this->look_of( $classic )['strength'] );

		$custom = $this->page_holding(
			$this->map_of(
				$catch_id,
				array(
					'shading'         => 'custom',
					'shadingColour'   => '#2a7de1',
					'shadingStrength' => 60,
				)
			)
		);
		$this->assertSame( array( array( 0, '#cadff8' ), array( 0.5, '#2a7de1' ), array( 1, '#153f71' ) ), $this->look_of( $custom )['shading'] );
		$this->assertSame( 0.6, $this->look_of( $custom )['strength'] );
		$this->assertStringContainsString( 'background: linear-gradient(90deg, #cadff8 0%, #2a7de1 50%, #153f71 100%)', $custom, 'The legend shows the same colours.' );
	}

	public function test_a_map_starts_at_the_view_its_angler_chose(): void {
		$view = array(
			'latitude'  => 12.5,
			'longitude' => -45.5,
			'zoom'      => 9,
		);

		$look = $this->look_of(
			$this->page_holding(
				$this->map_of(
					$this->catch_at_sea(),
					array(
						'startingView' => 'chosen',
						'chosenView'   => $view,
					)
				)
			)
		);

		$this->assertEquals( $view, $look['view'] );
	}

	public function test_a_catchs_own_map_follows_the_site_unless_its_block_says_otherwise(): void {
		$this->set_privacy( array( 'default_level' => 'exact' ) );
		$this->set_maps( array( 'base_map' => 'opentopomap' ) );
		$catch_id = $this->catch_at_sea();

		$look = $this->look_of( $this->request_page( get_permalink( $catch_id ) )['html'] );
		$this->assertSame( 'OpenTopoMap', $look['base']['name'] );
		$this->assertFalse( $look['wheelZoom'] );
		$this->assertTrue( $look['fullScreen'] );

		$this->sign_in_as( 'administrator' );
		$picture = $this->preview_block(
			'creel/map',
			array(
				'source'  => 'catch',
				'baseMap' => 'usgs-imagery',
			),
			$catch_id
		);
		$this->assertStringContainsString( 'https://basemap.nationalmap.gov/arcgis/rest/services/USGSImageryOnly/MapServer/tile/', $picture );
	}

	public function test_in_the_editors_the_picture_shows_the_maps_look(): void {
		$catch_id = $this->catch_at_sea();
		$this->sign_in_as( 'administrator' );

		$picture = $this->preview_block(
			'creel/map',
			array(
				'source'        => 'chosen',
				'catchIds'      => array( $catch_id ),
				'baseMap'       => 'usgs-topo',
				'colours'       => 'grey',
				'water'         => 'outlined',
				'shading'       => 'custom',
				'shadingColour' => '#2a7de1',
				'startingView'  => 'chosen',
				'chosenView'    => array(
					'latitude'  => 12.5,
					'longitude' => -45.5,
					'zoom'      => 9,
				),
			)
		);

		$this->assertMatchesRegularExpression( '#USGSTopo/MapServer/tile/9/\d+/\d+#', $picture, 'Its base map, at the chosen zoom.' );
		$this->assertMatchesRegularExpression( '#USGSHydroCached/MapServer/tile/9/\d+/\d+#', $picture, 'Its water, outlined.' );
		$this->assertStringContainsString( 'filter: saturate(0) brightness(1.1) contrast(0.85)', $picture, 'Its colours.' );
		$this->assertStringContainsString( 'U.S. Geological Survey', $picture, 'Its credit.' );
		$this->assertMatchesRegularExpression( '#<rect [^>]*fill="\#[0-9a-f]{6}"#', $picture );
		$this->assertStringNotContainsString( 'fill="#3b4cc0"', $picture, 'Not Classic colours.' );

		$for_popup = $this->picture_data( $picture );
		$this->assertSame( 'USGS Topo', $for_popup['look']['base']['name'], 'The starting-view pop-up draws the same map.' );
		$this->assertEquals(
			array(
				'latitude'  => 12.5,
				'longitude' => -45.5,
				'zoom'      => 9,
			),
			$for_popup['view']
		);
		$this->assertSame( 1, array_sum( array_column( $for_popup['data']['cells'], 'count' ) ) );
	}

	public function test_in_the_editors_a_picture_that_fits_its_catches_says_where_it_shows(): void {
		$catch_id = $this->catch_at_sea();
		$this->sign_in_as( 'administrator' );

		$view = $this->picture_data(
			$this->preview_block(
				'creel/map',
				array(
					'source'   => 'chosen',
					'catchIds' => array( $catch_id ),
				)
			)
		)['view'];

		$this->assertEqualsWithDelta( 12.35, $view['latitude'], 0.05, 'Around the catch\'s cell, for the pop-up to start at.' );
		$this->assertEqualsWithDelta( -45.68, $view['longitude'], 0.05 );
		$this->assertGreaterThanOrEqual( 12, $view['zoom'] );
	}

	/**
	 * Saves some map settings over the site's.
	 *
	 * @param array<string, mixed> $maps The settings, as Settings › creel saves them.
	 */
	private function set_maps( array $maps ): void {
		update_option( 'creel_settings', $maps + (array) get_option( 'creel_settings', array() ) );
	}

	/**
	 * Publishes an Approximate catch, made up, out at sea.
	 *
	 * @param array<string, mixed> $fields Its other fields.
	 * @return int The catch.
	 */
	private function catch_at_sea( array $fields = array() ): int {
		return $this->publish_catch(
			$fields + array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
				'position'   => new Position( 12.3456789, -45.6789123 ),
			)
		);
	}

	/**
	 * A Map block of one chosen catch.
	 *
	 * @param int                  $catch_id   The catch.
	 * @param array<string, mixed> $attributes The block's other settings.
	 */
	private function map_of( int $catch_id, array $attributes = array() ): string {
		return '<!-- wp:creel/map ' . wp_json_encode(
			array(
				'source'   => 'chosen',
				'catchIds' => array( $catch_id ),
			) + $attributes
		) . ' /-->';
	}

	/**
	 * The look a page's first creel map is drawn with.
	 *
	 * @param string $html The page.
	 * @return array<string, mixed>
	 */
	private function look_of( string $html ): array {
		$page = new WP_HTML_Tag_Processor( $html );
		while ( $page->next_tag() ) {
			$look = $page->get_attribute( 'data-creel-look' );
			if ( is_string( $look ) ) {
				return json_decode( $look, true );
			}
		}
		$this->fail( 'The page should hold a map\'s look.' );
	}

	/**
	 * The classes of a page's first Map block.
	 *
	 * @param string $html The page.
	 * @return string[]
	 */
	private function map_classes( string $html ): array {
		$page = new WP_HTML_Tag_Processor( $html );
		$this->assertTrue( $page->next_tag( array( 'class_name' => 'wp-block-creel-map' ) ), 'The page should hold a Map block.' );

		return iterator_to_array( $page->class_list(), false );
	}

	/**
	 * What an editor's still picture holds for the starting-view pop-up: the map's data, its look
	 * and the view the picture shows.
	 *
	 * @param string $html The picture.
	 * @return array<string, mixed>
	 */
	private function picture_data( string $html ): array {
		$picture = new WP_HTML_Tag_Processor( $html );
		$this->assertTrue( $picture->next_tag( array( 'class_name' => 'creel-map-picture' ) ) );

		return json_decode( (string) $picture->get_attribute( 'data-creel-picture' ), true );
	}
}
