<?php
/**
 * Tests for the Map block's overview maps and the Map page.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Locations;
use Creel\Position;
use Creel\Species;
use Creel\Starting_Content;

/**
 * An overview map shades the cells its catches fall in, never their positions: the Map page's map
 * of every catch, and the maps of a fishing session, a species, a location, featured catches or
 * chosen ones. The page holds each cell's count and its four newest catches, which the map's
 * popups list, and it's the same for every reader, so a page cache can store it.
 *
 * The positions here are made up, out at sea.
 */
final class Map_Block_Test extends Journal_Test_Case {

	/**
	 * The made-up positions of the catches made.
	 *
	 * @var Position[]
	 */
	private array $positions = array();

	public function test_activation_makes_the_map_page_once_and_never_again(): void {
		$this->activate_fresh_journal();

		$pages = $this->map_pages();
		$this->assertCount( 1, $pages );
		$this->assertSame( 'publish', $pages[0]->post_status );
		$this->assertSame( 'Map', $pages[0]->post_title );
		$this->assertSame( home_url( '/map/' ), get_permalink( $pages[0] ) );
		$this->assertSame( $pages[0]->ID, Starting_Content::map_page() );
		$block = parse_blocks( $pages[0]->post_content )[0];
		$this->assertSame( 'creel/map', $block['blockName'] );
		$this->assertSame( 'all', $block['attrs']['source'] ?? 'all', 'It maps every catch.' );
		$this->assertTrue( $block['attrs']['fillScreen'], 'It fills the screen.' );

		do_action( 'activate_' . plugin_basename( CREEL_FILE ), false );
		$this->assertCount( 1, $this->map_pages(), 'Activating again makes no second page.' );

		wp_delete_post( $pages[0]->ID, true );
		do_action( 'activate_' . plugin_basename( CREEL_FILE ), false );
		$this->assertCount( 0, $this->map_pages(), 'A Map page the angler deleted stays deleted.' );
	}

	public function test_the_map_page_shows_the_site_header_then_its_map_with_no_title_or_footer(): void {
		$this->activate_fresh_journal();
		$this->catch_at( 12.3456789, -45.6789123, array( 'privacy_level' => 'approximate' ) );

		$html = $this->map_page_at( get_permalink( Starting_Content::map_page() ) );

		$this->assertMatchesRegularExpression(
			'#<header[^>]*>.*wp-block-site-title.*</header>\s*<main[^>]*\bcreel-map-page\b[^>]*>.*wp-block-creel-map.*</main>\s*</div>#s',
			$html,
			'The site\'s header, then the page\'s map, and nothing after it.'
		);
		$this->assertStringNotContainsString( 'creel test theme footer', $html, 'There\'s no footer.' );
		$this->assertStringNotContainsString( 'wp-block-post-title', $html, 'There\'s no "Map" heading.' );
	}

	public function test_any_page_can_pick_the_map_page_layout_in_the_editors_template_panel_but_a_post_cant(): void {
		$this->activate_fresh_journal();
		$this->catch_at( 12.3456789, -45.6789123, array( 'privacy_level' => 'approximate' ) );
		$map     = '<!-- wp:creel/map {"fillScreen":true,"align":"full"} /-->';
		$page_id = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'Where I fish',
				'post_content' => $map,
			)
		);
		$post_id = self::factory()->post->create( array( 'post_content' => $map ) );
		$this->sign_in_as( 'administrator' );

		// What the page editor's Template panel sends.
		$picked = $this->rest( 'POST', "/wp/v2/pages/{$page_id}", array( 'template' => 'creel-map-page' ) );

		$this->assertSame( 200, $picked->get_status() );
		$html = $this->map_page_at( get_permalink( $page_id ) );
		$this->assertMatchesRegularExpression( '#<main[^>]*\bcreel-map-page\b[^>]*>.*wp-block-creel-map#s', $html );
		$this->assertMatchesRegularExpression( '#<title>Where I fish\b#', $html );
		$this->assertStringNotContainsString( 'Where I fish', (string) strstr( $html, '<body' ), 'The page keeps its title only in the browser tab.' );
		$this->assertSame( 400, $this->rest( 'POST', "/wp/v2/posts/{$post_id}", array( 'template' => 'creel-map-page' ) )->get_status(), 'It\'s a layout for pages.' );
	}

	public function test_the_map_of_every_catch_shades_the_cells_of_exact_and_approximate_catches_never_their_positions(): void {
		$this->activate_fresh_journal();
		$this->set_privacy( array( 'default_level' => 'exact' ) );
		$exact  = $this->catch_at( 12.3456789, -45.6789123 );
		$beside = $this->catch_at( 12.3458789, -45.6787123, array( 'privacy_level' => 'approximate' ) );
		$apart  = $this->catch_at( 13.5791357, -46.8021357, array( 'privacy_level' => 'approximate' ) );
		$this->catch_at( 14.2461357, -47.1351357, array( 'privacy_level' => 'location_name' ) );
		$this->catch_at( 15.9751357, -48.6421357, array( 'privacy_level' => 'hidden' ) );
		$this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
			)
		);
		Catches::create(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
				'position'   => new Position( 16.1591357, -44.7531357 ),
			)
		);
		$this->assertEquals( Catches::cell( $exact ), Catches::cell( $beside ), 'Two catches share a cell.' );

		$html = $this->request_page( get_permalink( Starting_Content::map_page() ) )['html'];

		$data = $this->map_data( $html );
		$this->assertSame( '1km', $data['size'] );
		$this->assertEqualsCanonicalizing(
			array(
				$this->cell_of( $exact ) + array( 'count' => 2 ),
				$this->cell_of( $apart ) + array( 'count' => 1 ),
			),
			$this->counts( $data ),
			'Only Exact and Approximate catches are on the map: not Location name only, Hidden, unplaced or unpublished ones.'
		);
		$this->assertNoPositionIn( $html );
	}

	public function test_each_cell_holds_its_four_newest_catches_as_popups_list_them(): void {
		update_option( 'date_format', 'F j, Y' );
		$this->sign_in_as( 'administrator' );
		$this->set_privacy( array( 'default_level' => 'approximate' ) );
		$titles = array();
		foreach ( array( '2026-06-11', '2026-06-14', '2026-06-12', '2026-06-15', '2026-06-13' ) as $day ) {
			$catch_id       = $this->catch_at(
				12.3456789,
				-45.6789123,
				array(
					'local_date' => $day,
					'title'      => "Walleye of {$day}",
				)
			);
			$titles[ $day ] = $catch_id;
		}
		$newest = $titles['2026-06-15'];
		$this->assertTrue( Catches::update( $newest, array( 'location' => 'Breakwater Light' ) ) );
		$photo = $this->add_file_to( $this->catch_photo(), 'dusk-walleye.jpg', $newest );

		$cell = $this->map_data( $this->page_holding( '<!-- wp:creel/map /-->' ) )['cells'][0];

		$this->assertSame( 5, $cell['count'] );
		$this->assertSame( array( 'Walleye of 2026-06-15', 'Walleye of 2026-06-14', 'Walleye of 2026-06-13', 'Walleye of 2026-06-12' ), array_column( $cell['newest'], 'title' ), 'The four newest, newest first.' );
		$this->assertSame(
			array(
				'rank'     => 0,
				'title'    => 'Walleye of 2026-06-15',
				'date'     => 'June 15, 2026',
				'location' => 'Breakwater Light',
				'cover'    => wp_get_attachment_image_url( $photo, 'thumbnail' ),
				'link'     => get_permalink( $newest ),
			),
			$cell['newest'][0]
		);
		$this->assertSame( '', $cell['newest'][1]['location'], 'A catch with no location shows none.' );
		$this->assertSame( '', $cell['newest'][1]['cover'], 'Nor a cover with no photo.' );
	}

	public function test_a_map_shows_a_sessions_a_species_a_locations_featured_or_chosen_catches(): void {
		// The Catches page, which popups list a square's catches on.
		$this->activate_fresh_journal();
		$this->set_privacy( array( 'default_level' => 'approximate' ) );
		$session    = $this->publish_session( array( 'local_date' => '2026-06-14' ) );
		$in_session = $this->catch_at(
			12.3456789,
			-45.6789123,
			array(
				'session'  => $session,
				'featured' => true,
			)
		);
		$pike       = $this->catch_at(
			13.5791357,
			-46.8021357,
			array(
				'species'  => 'Northern Pike',
				'location' => 'Breakwater Light',
			)
		);
		$other_pike = $this->catch_at( 14.2461357, -47.1351357, array( 'species' => 'Northern Pike' ) );
		$location   = get_term_by( 'name', 'Breakwater Light', Locations::TAXONOMY )->term_id;

		// Each map's settings, its catches, and whether its popups say how many more there are.
		$maps = array(
			array( array(), array( $in_session, $pike, $other_pike ), false ),
			array( array( 'source' => 'all' ), array( $in_session, $pike, $other_pike ), false ),
			array(
				array(
					'source'    => 'session',
					'sessionId' => $session,
				),
				array( $in_session ),
				true,
			),
			array(
				array(
					'source'    => 'species',
					'speciesId' => Species::named( 'Northern Pike' ),
				),
				array( $pike, $other_pike ),
				false,
			),
			array(
				array(
					'source'     => 'location',
					'locationId' => $location,
				),
				array( $pike ),
				false,
			),
			array( array( 'source' => 'featured' ), array( $in_session ), true ),
			array(
				array(
					'source'   => 'chosen',
					'catchIds' => array( $other_pike, $in_session ),
				),
				array( $other_pike, $in_session ),
				true,
			),
		);
		foreach ( $maps as list( $settings, $catches, $more ) ) {
			$block = '<!-- wp:creel/map ' . ( $settings ? wp_json_encode( $settings ) . ' ' : '' ) . '/-->';

			$data = $this->map_data( $this->page_holding( $block ) );

			$this->assertEqualsCanonicalizing( array_map( fn( int $catch_id ): array => $this->cell_of( $catch_id ) + array( 'count' => 1 ), $catches ), $this->counts( $data ), $block );
			$this->assertSame( $more, '' === $data['list'], $block . ': popups that don\'t list the square\'s catches say how many more.' );
		}
	}

	public function test_the_map_pages_map_has_filters_that_narrow_its_squares_and_say_how_many_arent_on_it(): void {
		$this->activate_fresh_journal();
		$this->set_privacy( array( 'default_level' => 'approximate' ) );
		$walleye = $this->catch_at( 12.3456789, -45.6789123, array( 'location' => 'Breakwater Light' ) );
		$older   = $this->catch_at( 13.5791357, -46.8021357, array( 'local_date' => '2025-07-01' ) );
		$perch   = $this->catch_at( 12.3458789, -45.6787123, array( 'species' => 'Yellow Perch' ) );
		$this->catch_at( 14.2461357, -47.1351357, array( 'privacy_level' => 'location_name' ) );
		$this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
			)
		);
		$map_page = Starting_Content::map_page();
		$catches  = get_permalink( Starting_Content::catches_page() );

		$every = $this->map_page_at( get_permalink( $map_page ) );
		$this->assertEqualsCanonicalizing( array( $this->cell_of( $walleye ) + array( 'count' => 2 ), $this->cell_of( $older ) + array( 'count' => 1 ) ), $this->counts( $this->map_data( $every ) ) );
		$this->assertSame( '3 catches on the map · 2 aren\'t List them →', $this->map_total( $every ) );
		$this->assertStringContainsString( '<a class="creel-map-list-link" href="' . esc_url( $catches ) . '">', $every );
		$this->assertStringContainsString( '<form class="creel-catch-filters" method="get" action="' . esc_url( get_permalink( $map_page ) ) . '"', $every );
		$this->assertMatchesRegularExpression( '#<input type="checkbox" name="species" value="walleye"><span class="creel-catch-filter-name">Walleye</span> <span class="creel-catch-filter-count">4</span>#', $every, 'Each filter offers what the Catches page does, with its published catches.' );
		$this->assertStringContainsString( 'name="year" value="2025"', $every );
		$this->assertStringNotContainsString( 'name="sort"', $every, 'A map has no sort.' );

		$walleyes = $this->map_page_at( get_permalink( $map_page ) . '?species=walleye&square=' . Catches::cell( $older )->id() . '&sort=heaviest&pages=2' );
		$this->assertEqualsCanonicalizing( array( $this->cell_of( $walleye ) + array( 'count' => 1 ), $this->cell_of( $older ) + array( 'count' => 1 ) ), $this->counts( $this->map_data( $walleyes ) ), 'A map square, the sort and the pages are the list\'s.' );
		$this->assertSame( '2 catches on the map · 2 aren\'t List them →', $this->map_total( $walleyes ) );
		$this->assertStringContainsString( '<a class="creel-map-list-link" href="' . esc_url( $catches . '?species=walleye' ) . '">', $walleyes );
		$this->assertMatchesRegularExpression( '#<input type="checkbox" name="species" value="walleye" checked#', $walleyes );
		$this->assertStringContainsString( 'Show 2 catches', $walleyes, 'On a phone, the sheet\'s button says how many the map shows.' );

		$none = $this->map_page_at( get_permalink( $map_page ) . '?species=yellow-perch&year=2025' );
		$this->assertSame( array(), $this->map_data( $none )['cells'], 'A map with no catch to show still offers its filters.' );
		$this->assertSame( '0 catches on the map List them →', $this->map_total( $none ) );
		$this->assertStringContainsString( '<p class="creel-map-legend">', $none );
	}

	public function test_maps_on_other_pages_have_no_filters(): void {
		$this->activate_fresh_journal();
		$this->set_privacy( array( 'default_level' => 'approximate' ) );
		$session  = $this->publish_session( array( 'local_date' => '2026-06-14' ) );
		$catch_id = $this->catch_at(
			12.3456789,
			-45.6789123,
			array(
				'session'  => $session,
				'location' => 'Breakwater Light',
				'featured' => true,
			)
		);

		foreach ( array(
			array( 'source' => 'all' ),
			array(
				'source'    => 'session',
				'sessionId' => $session,
			),
			array(
				'source'    => 'species',
				'speciesId' => Species::named( 'Walleye' ),
			),
			array(
				'source'     => 'location',
				'locationId' => get_term_by( 'name', 'Breakwater Light', Locations::TAXONOMY )->term_id,
			),
			array( 'source' => 'featured' ),
			array(
				'source'   => 'chosen',
				'catchIds' => array( $catch_id ),
			),
		) as $settings ) {
			$html = $this->page_holding( '<!-- wp:creel/map ' . wp_json_encode( $settings ) . ' /-->' );

			$this->assertNotNull( $this->map_data( $html ), $settings['source'] );
			$this->assertStringNotContainsString( 'creel-catch-filters', $html, $settings['source'] );
		}
		$this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2025-06-14',
			)
		);
		$this->assertSame( array(), $this->map_data( $this->map_page_at( get_permalink( Starting_Content::map_page() ) . '?year=2025' ) )['cells'], 'The Map page\'s filters are its own.' );
		$this->assertCount( 1, $this->map_data( $this->page_holding( '<!-- wp:creel/map /-->' ) )['cells'] );
		$this->assertCount( 1, $this->map_data( $this->map_page_at( get_permalink( $session ) . '?year=2025' ) )['cells'], 'Another page\'s map takes no filters from its address.' );
	}

	public function test_popups_on_maps_of_every_catch_a_species_or_a_location_link_to_their_catches_in_the_list(): void {
		$this->activate_fresh_journal();
		$this->set_privacy( array( 'default_level' => 'approximate' ) );
		$session  = $this->publish_session( array( 'local_date' => '2026-06-14' ) );
		$catch_id = $this->catch_at(
			12.3456789,
			-45.6789123,
			array(
				'session'  => $session,
				'location' => 'Breakwater Light',
				'featured' => true,
			)
		);
		$location = get_term_by( 'name', 'Breakwater Light', Locations::TAXONOMY );
		$catches  = get_permalink( Starting_Content::catches_page() );
		$map_page = get_permalink( Starting_Content::map_page() );

		// Where each map's popups list a square's catches: the Catches page, with the map's filters.
		foreach ( array(
			'the Map page'                   => array( $this->map_page_at( $map_page ), $catches ),
			'the Map page, filtered'         => array( $this->map_page_at( $map_page . '?year=2026&species=walleye' ), $catches . '?species=walleye&year=2026' ),
			'a map of every catch elsewhere' => array( $this->page_holding( '<!-- wp:creel/map /-->' ), $catches ),
			'the species\' page'             => array( $this->map_page_at( get_term_link( Species::named( 'Walleye' ) ) ), $catches . '?species=walleye' ),
			'the location\'s page'           => array( $this->map_page_at( get_term_link( $location ) ), $catches . '?location=breakwater-light' ),
			'a map of a species chosen'      => array( $this->page_holding( '<!-- wp:creel/map {"source":"species","speciesId":' . Species::named( 'Walleye' ) . '} /-->' ), $catches . '?species=walleye' ),
			'the session\'s page'            => array( $this->map_page_at( get_permalink( $session ) ), '' ),
			'a map of featured catches'      => array( $this->page_holding( '<!-- wp:creel/map {"source":"featured"} /-->' ), '' ),
			'a map of chosen catches'        => array( $this->page_holding( '<!-- wp:creel/map {"source":"chosen","catchIds":[' . $catch_id . ']} /-->' ), '' ),
		) as $map => list( $html, $list ) ) {
			$data = $this->map_data( $html );

			$this->assertSame( $list, $data['list'], $map );
		}
	}

	public function test_every_map_but_a_catchs_own_shows_only_cells_even_of_one_exact_catch(): void {
		$this->set_privacy( array( 'default_level' => 'exact' ) );
		$session  = $this->publish_session( array( 'local_date' => '2026-06-14' ) );
		$catch_id = $this->catch_at( 12.3456789, -45.6789123, array( 'session' => $session ) );

		$chosen = $this->page_holding( '<!-- wp:creel/map {"source":"chosen","catchIds":[' . $catch_id . ']} /-->' );
		$this->assertSame( array( $this->cell_of( $catch_id ) + array( 'count' => 1 ) ), $this->counts( $this->map_data( $chosen ) ) );
		$this->assertArrayNotHasKey( 'pin', $this->map_data( $chosen ) );
		$this->assertNoPositionIn( $chosen );

		$session_page = $this->page_holding( '<!-- wp:creel/map {"source":"session","sessionId":' . $session . '} /-->' );
		$this->assertArrayHasKey( 'cells', $this->map_data( $session_page ) );
		$this->assertNoPositionIn( $session_page );
	}

	public function test_session_species_and_location_pages_map_their_own_catches_360_px_high(): void {
		$this->set_privacy( array( 'default_level' => 'approximate' ) );
		$session = $this->publish_session( array( 'local_date' => '2026-06-14' ) );
		$catch   = $this->catch_at(
			12.3456789,
			-45.6789123,
			array(
				'session'  => $session,
				'location' => 'Breakwater Light',
			)
		);
		$this->catch_at( 13.5791357, -46.8021357, array( 'species' => 'Northern Pike' ) );

		foreach ( array(
			'the session\'s page'  => get_permalink( $session ),
			'the species\' page'   => get_term_link( Species::named( 'Walleye' ) ),
			'the location\'s page' => get_term_link( get_term_by( 'name', 'Breakwater Light', Locations::TAXONOMY ) ),
		) as $page => $address ) {
			$html = $this->request_page( $address )['html'];

			$this->assertSame( array( $this->cell_of( $catch ) + array( 'count' => 1 ) ), $this->counts( $this->map_data( $html ) ), $page );
			$this->assertStringContainsString( 'class="creel-map" style="height: 360px"', $html, $page );
		}
	}

	public function test_the_legend_says_how_big_a_square_is_as_the_cell_size_setting_does(): void {
		foreach ( array(
			'1km'  => 'about 1 km',
			'250m' => 'about 250 m',
			'5km'  => 'about 5 km',
		) as $size => $label ) {
			$this->set_privacy(
				array(
					'default_level' => 'approximate',
					'cell_size'     => $size,
				)
			);
			$catch_id = $this->catch_at( 12.3456789, -45.6789123 );

			$html = $this->page_holding( '<!-- wp:creel/map {"source":"chosen","catchIds":[' . $catch_id . ']} /-->' );

			$this->assertSame( $size, $this->map_data( $html )['size'] );
			$this->assertSame( 1, preg_match( '#<p class="creel-map-legend">(.*?)</p>#s', $html, $legend ), $size );
			$this->assertSame( "Fewer More · Each square is {$label}. Catches are never shown at their exact spot.", trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( $legend[1] ) ) ) );
		}
	}

	public function test_the_logged_in_owner_gets_exactly_what_visitors_get(): void {
		$this->activate_fresh_journal();
		$this->set_privacy( array( 'default_level' => 'exact' ) );
		$this->catch_at( 12.3456789, -45.6789123 );
		Catches::create(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-15',
				'position'   => new Position( 13.5791357, -46.8021357 ),
			)
		);
		$address = get_permalink( Starting_Content::map_page() );

		$visitors = $this->request_page( $address )['html'];
		$this->sign_in_as( 'administrator' );
		$owners = $this->request_page( $address )['html'];

		$this->assertNotNull( $this->map_data( $visitors ) );
		$this->assertSame( $this->map_data( $visitors ), $this->map_data( $owners ), 'A page cache may store the page.' );
		$this->assertNoPositionIn( $owners );
	}

	public function test_in_the_editors_the_map_is_a_still_picture_of_its_base_map_and_shading(): void {
		$this->sign_in_as( 'administrator' );
		$this->set_privacy( array( 'default_level' => 'approximate' ) );
		$catch_id = $this->catch_at( 12.3456789, -45.6789123 );

		$preview = $this->preview_block( 'creel/map', array() );

		$this->assertNull( $this->map_data( $preview ), 'No live map: Leaflet misbehaves in the editor\'s frame.' );
		$this->assertStringContainsString( '<p class="creel-map-legend">', $preview );
		$this->assertStringContainsString( 'OpenStreetMap', $preview, 'The base map\'s credit shows.' );
		$this->assertSame( 1, substr_count( $preview, '<rect ' ), 'The one cell is shaded.' );
		$this->assertNoPositionIn( $preview );

		// The base map's tiles, at one zoom, include the tile holding the cell's middle, as
		// OpenStreetMap finds a tile for a place.
		preg_match_all( '#https://tile\.openstreetmap\.org/(\d+)/(\d+)/(\d+)\.png#', $preview, $tiles, PREG_SET_ORDER );
		$zooms = array_unique( array_column( $tiles, 1 ) );
		$this->assertCount( 1, $zooms );
		$zoom = (int) reset( $zooms );
		$this->assertGreaterThanOrEqual( 12, $zoom, 'One cell is shown close.' );
		$this->assertLessThanOrEqual( 15, $zoom );
		$edges     = Catches::cell( $catch_id )->bounds();
		$latitude  = deg2rad( ( $edges['north'] + $edges['south'] ) / 2 );
		$longitude = ( $edges['west'] + $edges['east'] ) / 2;
		$this->assertContains(
			array( (string) $zoom, (string) floor( ( $longitude + 180 ) / 360 * 2 ** $zoom ), (string) floor( ( 1 - log( tan( $latitude ) + 1 / cos( $latitude ) ) / M_PI ) / 2 * 2 ** $zoom ) ),
			array_map( static fn( array $tile ): array => array_slice( $tile, 1 ), $tiles )
		);
	}

	public function test_in_the_editors_a_map_of_the_catch_it_sits_on_pictures_only_that_catchs_cell(): void {
		$this->sign_in_as( 'administrator' );
		$this->set_privacy( array( 'default_level' => 'exact' ) );
		$catch_id = $this->catch_at( 12.3456789, -45.6789123 );
		$this->catch_at( 13.5791357, -46.8021357 );
		$unmapped = $this->catch_at( 14.2461357, -47.1351357, array( 'privacy_level' => 'location_name' ) );

		$preview = $this->preview_block( 'creel/map', array( 'source' => 'catch' ), $catch_id );

		$this->assertNull( $this->map_data( $preview ), 'No live map: Leaflet misbehaves in the editor\'s frame.' );
		$this->assertSame( 1, substr_count( $preview, '<rect ' ), 'Only its own cell is shaded.' );
		$this->assertStringNotContainsString( 'Here it shows every catch.', $preview );
		$this->assertNoPositionIn( $preview );

		$preview = html_entity_decode( $this->preview_block( 'creel/map', array( 'source' => 'catch' ), $unmapped ), ENT_QUOTES );
		$this->assertStringContainsString( 'Visitors see no map here: this catch doesn\'t show where it was made.', $preview );
		$this->assertStringNotContainsString( '<rect ', $preview );
	}

	public function test_in_the_site_editors_layouts_a_map_of_the_pages_record_pictures_every_catch_and_says_so(): void {
		$this->sign_in_as( 'administrator' );
		$this->set_privacy( array( 'default_level' => 'approximate' ) );
		$this->catch_at( 12.3456789, -45.6789123 );
		$this->catch_at( 13.5791357, -46.8021357 );

		foreach ( array(
			'session'  => 'On a fishing session\'s page, this map shows that session\'s catches. Here it shows every catch.',
			'species'  => 'On a species\' page, this map shows that species\' catches. Here it shows every catch.',
			'location' => 'On a location\'s page, this map shows the catches made there. Here it shows every catch.',
			'catch'    => 'On a catch\'s page, this map shows where the catch was made: an exact pin while its privacy level is Exact, the cell it falls in while it\'s Approximate, and nothing below that. Here it shows every catch.',
		) as $source => $said ) {
			$preview = html_entity_decode( $this->preview_block( 'creel/map', array( 'source' => $source ) ), ENT_QUOTES );

			$this->assertSame( 2, substr_count( $preview, '<rect ' ), $source );
			$this->assertStringContainsString( $said, $preview, $source );
		}
	}

	public function test_a_map_with_nothing_to_show_prints_nothing_and_tells_editors_why(): void {
		$this->sign_in_as( 'administrator' );
		$this->set_privacy( array( 'default_level' => 'location_name' ) );
		$catch_id = $this->catch_at( 12.3456789, -45.6789123 );
		$block    = array(
			'source'   => 'chosen',
			'catchIds' => array( $catch_id ),
		);

		$preview = html_entity_decode( $this->preview_block( 'creel/map', $block ), ENT_QUOTES );
		$this->assertStringContainsString( 'Visitors see no map here: none of its catches is published and shows where it was made.', $preview );
		$this->assertStringNotContainsString( '<rect ', $preview );

		$this->assertStringNotContainsString( 'wp-block-creel-map', $this->page_holding( '<!-- wp:creel/map ' . wp_json_encode( $block ) . ' /-->' ) );
	}

	public function test_in_feeds_and_the_posts_route_a_map_is_a_link_to_see_it_in_its_post(): void {
		$shown   = $this->catch_at( 12.3456789, -45.6789123 );
		$unseen  = $this->catch_at( 12.4567891, -45.7891234, array( 'privacy_level' => 'location_name' ) );
		$map     = static fn( int $catch_id ): string => '<!-- wp:creel/map ' . wp_json_encode(
			array(
				'source'   => 'chosen',
				'catchIds' => array( $catch_id ),
			)
		) . ' /-->';
		$post_id = self::factory()->post->create(
			array(
				'post_title'   => 'Where the walleye were',
				'post_content' => $map( $shown ),
			)
		);
		$page_id = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'Season map',
				'post_content' => $map( $shown ),
			)
		);
		$empty   = self::factory()->post->create(
			array(
				'post_title'   => 'Nothing to see',
				'post_content' => $map( $unseen ),
				'post_date'    => wp_date( 'Y-m-d H:i:s', strtotime( '-1 day' ) ),
			)
		);
		wp_set_current_user( 0 );

		foreach ( array(
			'the posts route' => array( $this->rest( 'GET', "/wp/v2/posts/{$post_id}" )->get_data()['content']['rendered'], $post_id ),
			'the pages route' => array( $this->rest( 'GET', "/wp/v2/pages/{$page_id}" )->get_data()['content']['rendered'], $page_id ),
			'the main feed'   => array( $this->request_feed( home_url( '/feed/' ) ), $post_id ),
		) as $output => list( $content, $holder_id ) ) {
			$content = html_entity_decode( $content );
			$this->assertStringContainsString( 'href="' . get_permalink( $holder_id ) . '">See the map →</a>', $content, "{$output} links to the map." );
			$this->assertStringNotContainsString( 'data-creel-map', $content, "{$output} holds no map: a reader would get no script to draw it." );
			$this->assertNoPositionIn( $content );
		}

		$this->assertStringNotContainsString( 'See the map', $this->rest( 'GET', "/wp/v2/posts/{$empty}" )->get_data()['content']['rendered'], 'A map with nothing to show prints nothing there either.' );
	}



	/**
	 * Publishes a Walleye caught at a made-up position.
	 *
	 * @param float                $latitude  Where it was caught.
	 * @param float                $longitude Where it was caught.
	 * @param array<string, mixed> $fields    Its other fields.
	 * @return int The catch's ID.
	 */
	private function catch_at( float $latitude, float $longitude, array $fields = array() ): int {
		$position          = new Position( $latitude, $longitude );
		$this->positions[] = $position;

		return $this->publish_catch(
			$fields + array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
				'position'   => $position,
			)
		);
	}

	/**
	 * A page of the site as a visitor gets it.
	 *
	 * @param string $address The page's address.
	 * @return string The page's HTML.
	 */
	private function map_page_at( string $address ): string {
		wp_set_current_user( 0 );
		$page = $this->request_page( $address );
		$this->assertSame( 200, $page['status'], "{$address} should be found." );

		return $page['html'];
	}

	/**
	 * What a map's filters say of how many catches it shows, as text.
	 *
	 * @param string $html The page.
	 * @return string The words, or '' if it has no filters.
	 */
	private function map_total( string $html ): string {
		if ( ! preg_match( '#<p class="creel-catch-total">(.*?)</p>#s', $html, $total ) ) {
			return '';
		}

		return trim( (string) preg_replace( '/\s+/', ' ', html_entity_decode( wp_strip_all_tags( $total[1] ), ENT_QUOTES ) ) );
	}

	/**
	 * A catch's cell, as a map prints it.
	 *
	 * @param int $catch_id The catch.
	 * @return array{x: int, y: int}
	 */
	private function cell_of( int $catch_id ): array {
		$cell = Catches::cell( $catch_id );

		return array(
			'x' => $cell->x,
			'y' => $cell->y,
		);
	}

	/**
	 * A map's cells and how many catches each holds.
	 *
	 * @param array<string, mixed> $data The map's data.
	 * @return array<int, array{x: int, y: int, count: int}>
	 */
	private function counts( array $data ): array {
		return array_map(
			static fn( array $cell ): array => array(
				'x'     => $cell['x'],
				'y'     => $cell['y'],
				'count' => $cell['count'],
			),
			$data['cells']
		);
	}

	/**
	 * Asserts that a page holds no trace of the made-up positions, as any page would write them.
	 *
	 * @param string $html The page.
	 */
	private function assertNoPositionIn( string $html ): void {
		foreach ( $this->positions as $position ) {
			foreach ( array( $position->latitude, $position->longitude ) as $degrees ) {
				$this->assertStringNotContainsString( sprintf( '%.3f', floor( abs( $degrees ) * 1000 ) / 1000 ), $html );
			}
		}
	}

	/**
	 * The pages holding a Map block.
	 *
	 * @return WP_Post[]
	 */
	private function map_pages(): array {
		return array_values(
			array_filter(
				get_posts(
					array(
						'post_type'   => 'page',
						'post_status' => 'any',
						'numberposts' => -1,
					)
				),
				static fn( WP_Post $page ): bool => has_block( 'creel/map', $page )
			)
		);
	}
}
