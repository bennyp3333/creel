<?php
/**
 * Tests for the weather panel on a catch's page.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Position;

/**
 * At the foot of a catch's page, the Conditions block shows the catch's conditions under "Conditions
 * at 7:42 am": a big tile for its weather, with the sky's icon, the air temperature and the sky's
 * name over a line with the wind and the pressure, then small tiles, each a card with an icon beside
 * a label and value, for the sun stage and the moon. A condition creel didn't find leaves no gap, and
 * with neither sky nor air temperature the big tile goes. "Weather data by Open-Meteo.com" sits under
 * the panel when weather shows.
 *
 * The positions are made up, out at sea: the Pacific off Oregon, where on June 21, 2026 dawn by its
 * summer clock (UTC-7) runs from 04:56 to 06:33, in the moon's first quarter. The weather is
 * Open-Meteo's recorded answer for there that day (see Fake_Open_Meteo): at noon UTC (5 am there)
 * partly cloudy, 14.2 °C, wind 19.7 km/h from 345° and 1018.8 hPa, steady; at 11 pm UTC (4 pm
 * there) sunny, 15.0 °C, wind 31.5 km/h from 353° and 1017.9 hPa, falling; at 10 pm UTC sunny, 15.0
 * °C, wind 28.4 km/h from 359° and 1018.2 hPa, falling.
 *
 * At a location with a USGS gauge, a second line of small tiles follows the sun stage and moon: the
 * river's flow, its level and its water temperature, where the gauge measures it, with "Water data:
 * U.S. Geological Survey" under the panel. A Hidden catch leaves them off. The gauges are made up
 * (see Fake_Usgs): at 12:15 UTC, nearest 5:10 am off Oregon, the river reads 1049 ft³/s, 2.49 ft
 * and 19.9 °C.
 */
final class Catch_Conditions_Panel_Test extends Journal_Test_Case {

	/**
	 * Off Oregon.
	 */
	private const AT_SEA = array( 45.0012345, -125.0012345 );

	/**
	 * Fake_Usgs's made-up gauge that measures flow, level and water temperature.
	 */
	private const RIVER = 'USGS-99990001';

	/**
	 * Its made-up gauge that measures flow and level only.
	 */
	private const CREEK = 'USGS-99990002';

	public function test_the_panel_sits_at_the_foot_of_the_catch_layout_after_gear_used_and_the_fishing_session_before_posts_and_like(): void {
		$this->sign_in_as( 'administrator' );

		$layouts = $this->rest( 'GET', '/wp/v2/templates' )->get_data();
		$layout  = current( wp_list_filter( $layouts, array( 'slug' => 'single-creel_catch' ) ) );

		$this->assertSame(
			array( 'catch-facts', 'photos-and-videos', 'map', 'gear-used', 'notes', 'fishing-session', 'conditions', 'posts', 'like' ),
			$this->creel_blocks( parse_blocks( $layout['content']['raw'] ) )
		);
	}

	public function test_under_conditions_at_the_catchs_time_a_tile_each_shows_the_sun_stage_and_the_moon(): void {
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-21',
				'local_time' => '05:10',
				'utc_offset' => '-07:00',
				'position'   => new Position( ...self::AT_SEA ),
			)
		);

		$panel = $this->panel( $this->page_as_visitor( $catch_id ) );

		$this->assertSame( 'Conditions at 5:10 am', $this->text_of( $this->find( $panel, './h2' )[0] ) );
		$this->assertSame(
			array(
				array(
					array( 'dawn', 'Sun stage', 'Dawn' ),
					array( 'first-quarter', 'Moon', 'First quarter' ),
				),
			),
			$this->lines( $panel )
		);
	}

	public function test_a_big_tile_leads_with_the_sky_and_air_temperature_over_the_wind_and_pressure_in_imperial(): void {
		$this->set_privacy( array( 'units' => 'imperial' ) );
		$this->look_up_weather();
		$catch_id = $this->publish_catch( $this->caught_off_oregon( '05:10' ) );
		$this->run_background_jobs();

		$panel = $this->panel( $this->page_as_visitor( $catch_id ) );

		$this->assertSame(
			array(
				'icon'        => 'partly-cloudy',
				'temperature' => '58°F',
				'sky'         => 'Partly cloudy',
				'line'        => array( 'Wind 12 mph N', 'Pressure 30.09 inHg, steady' ),
				'arrow'       => 'rotate(180deg)',
			),
			$this->weather_tile( $panel )
		);
		$this->assertSame(
			array(
				array(
					array( 'dawn', 'Sun stage', 'Dawn' ),
					array( 'first-quarter', 'Moon', 'First quarter' ),
				),
			),
			$this->lines( $panel ),
			'The sun stage and moon follow, in small tiles.'
		);
		$this->assertSame( array( 'Weather data by Open-Meteo.com' => 'https://open-meteo.com/' ), $this->credits( $panel ) );

		$this->assertTrue( Catches::update( $catch_id, array( 'local_time' => '16:30' ) ) );
		$this->run_background_jobs();

		$tile = $this->weather_tile( $this->panel( $this->page_as_visitor( $catch_id ) ) );
		$this->assertSame( array( 'sunny', '59°F', 'Sunny' ), array( $tile['icon'], $tile['temperature'], $tile['sky'] ) );
		$this->assertSame( array( 'Wind 20 mph N', 'Pressure 30.06 inHg, falling' ), $tile['line'] );
	}

	public function test_in_metric_the_weather_reads_in_whole_degrees_celsius_kilometres_an_hour_and_hectopascals(): void {
		$this->set_privacy( array( 'units' => 'metric' ) );
		$this->look_up_weather();
		$morning   = $this->publish_catch( $this->caught_off_oregon( '05:10' ) );
		$afternoon = $this->publish_catch( $this->caught_off_oregon( '16:30' ) );
		$this->run_background_jobs();

		$tile = $this->weather_tile( $this->panel( $this->page_as_visitor( $morning ) ) );
		$this->assertSame( '14°C', $tile['temperature'] );
		$this->assertSame( array( 'Wind 20 km/h N', 'Pressure 1019 hPa, steady' ), $tile['line'] );

		$tile = $this->weather_tile( $this->panel( $this->page_as_visitor( $afternoon ) ) );
		$this->assertSame( '15°C', $tile['temperature'] );
		$this->assertSame( array( 'Wind 32 km/h N', 'Pressure 1018 hPa, falling' ), $tile['line'] );
	}

	public function test_a_sunny_sky_at_night_reads_clear_with_a_moon_for_its_icon(): void {
		$this->look_up_weather();
		// Out in the Arabian Sea at 2:30 am by a clock 4 hours ahead of UTC: 10:30 pm UTC.
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-22',
				'local_time' => '02:30',
				'utc_offset' => '+04:00',
				'position'   => new Position( 15.0012345, 65.0012345 ),
			)
		);
		$this->run_background_jobs();

		$panel = $this->panel( $this->page_as_visitor( $catch_id ) );

		$this->assertSame( array( 'clear', 'Clear' ), array( $this->weather_tile( $panel )['icon'], $this->weather_tile( $panel )['sky'] ) );
		$this->assertSame( array( 'night', 'Sun stage', 'Night' ), $this->lines( $panel )[0][0] );
	}

	public function test_a_missing_part_of_the_weather_leaves_no_gap_and_with_neither_sky_nor_air_temperature_the_big_tile_goes(): void {
		$this->set_privacy( array( 'units' => 'imperial' ) );
		$open_meteo = $this->look_up_weather();
		$weather_of = function ( string ...$missing ) use ( $open_meteo ): DOMElement {
			$open_meteo->answers( ...$missing );
			$catch_id = $this->publish_catch( $this->caught_off_oregon( '05:10' ) );
			$this->run_background_jobs();

			return $this->panel( $this->page_as_visitor( $catch_id ) );
		};

		$this->assertSame(
			array(
				'icon'        => 'partly-cloudy',
				'temperature' => '58°F',
				'sky'         => 'Partly cloudy',
				'line'        => array( 'Pressure 30.09 inHg, steady' ),
				'arrow'       => null,
			),
			$this->weather_tile( $weather_of( 'wind_speed_10m', 'wind_direction_10m' ) ),
			'No wind.'
		);
		$this->assertSame( array( 'Wind 12 mph', 'Pressure 30.09 inHg, steady' ), $this->weather_tile( $weather_of( 'wind_direction_10m' ) )['line'], 'No direction, no arrow.' );
		$this->assertNull( $this->weather_tile( $weather_of( 'wind_direction_10m' ) )['arrow'] );
		$this->assertSame(
			array(
				'icon'        => 'partly-cloudy',
				'temperature' => null,
				'sky'         => 'Partly cloudy',
				'line'        => array(),
				'arrow'       => null,
			),
			$this->weather_tile( $weather_of( 'temperature_2m', 'wind_speed_10m', 'wind_direction_10m', 'pressure_msl' ) ),
			'The sky alone.'
		);
		$this->assertSame(
			array(
				'icon'        => null,
				'temperature' => '58°F',
				'sky'         => null,
				'line'        => array( 'Wind 12 mph N', 'Pressure 30.09 inHg, steady' ),
				'arrow'       => 'rotate(180deg)',
			),
			$this->weather_tile( $weather_of( 'weather_code' ) ),
			'No sky.'
		);

		$panel = $weather_of( 'weather_code', 'temperature_2m' );

		$this->assertNull( $this->weather_tile( $panel ), 'Neither sky nor air temperature.' );
		$this->assertSame( array(), $this->credits( $panel ), 'No weather shows, so no credit.' );
		$this->assertCount( 1, $this->lines( $panel ), 'The sun stage and moon still show.' );
	}

	public function test_a_catch_with_no_weather_has_no_big_tile_and_no_credit(): void {
		$catch_id = $this->publish_catch( $this->caught_off_oregon( '05:10' ) );

		$panel = $this->panel( $this->page_as_visitor( $catch_id ) );

		$this->assertNull( $this->weather_tile( $panel ) );
		$this->assertSame( array(), $this->credits( $panel ) );
	}

	public function test_the_big_tile_is_a_card_in_the_style_picked(): void {
		$this->look_up_weather();
		$catch_id = $this->publish_catch( $this->caught_off_oregon( '05:10' ) );
		$this->run_background_jobs();

		foreach ( array(
			'tint'    => array(),
			'outline' => array( 'className' => 'is-style-outline' ),
			'accent'  => array( 'className' => 'is-style-accent' ),
		) as $style => $settings ) {
			$this->customise_catch_layout( '<!-- wp:creel/conditions ' . ( $settings ? wp_json_encode( $settings ) . ' ' : '' ) . '/-->' );

			$tile = $this->find( $this->panel( $this->page_as_visitor( $catch_id ) ), './/*[' . $this->has_class( 'creel-conditions-weather' ) . ']' );

			$this->assertCount( 1, $tile );
			$this->assertContains( 'creel-card', $this->classes( $tile[0] ) );
			$this->assertContains( "is-style-{$style}", $this->classes( $tile[0] ) );
		}
	}

	public function test_a_catch_with_no_time_shows_only_its_moon_under_conditions(): void {
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-01-03',
				'utc_offset' => '-07:00',
				'position'   => new Position( ...self::AT_SEA ),
			)
		);

		$panel = $this->panel( $this->page_as_visitor( $catch_id ) );

		$this->assertSame( 'Conditions', $this->text_of( $this->find( $panel, './h2' )[0] ) );
		$this->assertSame( array( array( array( 'full-moon', 'Moon', 'Full moon' ) ) ), $this->lines( $panel ) );
	}

	public function test_a_hidden_catch_shows_its_sun_stage_and_moon_like_any_other(): void {
		$catch_id = $this->publish_catch(
			array(
				'species'       => 'Walleye',
				'local_date'    => '2026-06-21',
				'local_time'    => '05:10',
				'utc_offset'    => '-07:00',
				'position'      => new Position( ...self::AT_SEA ),
				'privacy_level' => 'hidden',
			)
		);

		$this->assertSame(
			array(
				array(
					array( 'dawn', 'Sun stage', 'Dawn' ),
					array( 'first-quarter', 'Moon', 'First quarter' ),
				),
			),
			$this->lines( $this->panel( $this->page_as_visitor( $catch_id ) ) )
		);
	}

	public function test_at_a_location_with_a_gauge_a_line_after_the_sun_and_moon_shows_the_flow_level_and_water_temperature_in_imperial(): void {
		$this->set_privacy( array( 'units' => 'imperial' ) );
		$this->look_up_weather();
		$this->look_up_gauges();
		$catch_id = $this->publish_catch( $this->caught_off_oregon( '05:10' ) + array( 'location' => $this->location_with_gauge( 'Upper river', self::RIVER ) ) );
		$this->run_background_jobs();

		$panel = $this->panel( $this->page_as_visitor( $catch_id ) );

		$this->assertSame(
			array(
				array(
					array( 'dawn', 'Sun stage', 'Dawn' ),
					array( 'first-quarter', 'Moon', 'First quarter' ),
				),
				array(
					array( 'flow', 'Flow', '1,049 ft³/s' ),
					array( 'level', 'Level', '2.49 ft' ),
					array( 'water-temperature', 'Water temperature', '68°F' ),
				),
			),
			$this->lines( $panel )
		);
		$this->assertSame(
			array(
				'Weather data by Open-Meteo.com'     => 'https://open-meteo.com/',
				'Water data: U.S. Geological Survey' => 'https://www.usgs.gov/',
			),
			$this->credits( $panel )
		);
		$this->assertStringNotContainsString( 'USGS-', $this->page_as_visitor( $catch_id ), 'The gauge shows only in wp-admin.' );
		$this->assertStringNotContainsString( Fake_Usgs::GAUGES[ self::RIVER ][0], $this->page_as_visitor( $catch_id ) );
	}

	public function test_in_metric_the_water_reads_in_cubic_metres_a_second_to_1_decimal_metres_to_2_and_whole_degrees_celsius(): void {
		$this->set_privacy( array( 'units' => 'metric' ) );
		$this->look_up_gauges();
		$catch_id = $this->publish_catch( $this->caught_off_oregon( '05:10' ) + array( 'location' => $this->location_with_gauge( 'Upper river', self::RIVER ) ) );
		$this->run_background_jobs();

		$panel = $this->panel( $this->page_as_visitor( $catch_id ) );

		$this->assertSame(
			array(
				array( 'flow', 'Flow', '29.7 m³/s' ),
				array( 'level', 'Level', '0.76 m' ),
				array( 'water-temperature', 'Water temperature', '20°C' ),
			),
			$this->lines( $panel )[1]
		);
		$this->assertSame( array( 'Water data: U.S. Geological Survey' => 'https://www.usgs.gov/' ), $this->credits( $panel ), 'No weather shows, so only the water\'s credit.' );
	}

	public function test_a_gauge_that_doesnt_measure_water_temperature_leaves_no_gap(): void {
		$this->set_privacy( array( 'units' => 'imperial' ) );
		$this->look_up_gauges();
		$catch_id = $this->publish_catch( $this->caught_off_oregon( '05:10' ) + array( 'location' => $this->location_with_gauge( 'Stony creek', self::CREEK ) ) );
		$this->run_background_jobs();

		$this->assertSame(
			array(
				array( 'flow', 'Flow', '1,049 ft³/s' ),
				array( 'level', 'Level', '2.49 ft' ),
			),
			$this->lines( $this->panel( $this->page_as_visitor( $catch_id ) ) )[1]
		);
	}

	public function test_a_hidden_catch_leaves_its_water_off_and_so_the_waters_credit(): void {
		$this->look_up_weather();
		$this->look_up_gauges();
		$location = $this->location_with_gauge( 'Upper river', self::RIVER );
		$catch_id = $this->publish_catch( $this->caught_off_oregon( '05:10' ) + array( 'location' => $location ) );
		$hidden   = $this->publish_catch(
			$this->caught_off_oregon( '05:10' ) + array(
				'location'      => $location,
				'privacy_level' => 'hidden',
			)
		);
		$this->run_background_jobs();
		$this->assertCount( 2, $this->lines( $this->panel( $this->page_as_visitor( $catch_id ) ) ), 'The catch that isn\'t Hidden shows its water.' );

		$panel = $this->panel( $this->page_as_visitor( $hidden ) );

		$this->assertSame(
			array(
				array(
					array( 'dawn', 'Sun stage', 'Dawn' ),
					array( 'first-quarter', 'Moon', 'First quarter' ),
				),
			),
			$this->lines( $panel )
		);
		$this->assertSame( array( 'Weather data by Open-Meteo.com' => 'https://open-meteo.com/' ), $this->credits( $panel ), 'Its weather still shows.' );
	}

	public function test_the_panel_offers_tint_outline_and_accent_and_each_tile_is_a_card_in_the_style_picked(): void {
		$styles = WP_Block_Styles_Registry::get_instance()->get_registered_styles_for_block( 'creel/conditions' );
		$this->assertSame(
			array(
				'tint'    => 'Tint',
				'outline' => 'Outline',
				'accent'  => 'Accent',
			),
			array_column( $styles, 'label', 'name' )
		);
		$this->assertSame( array( 'tint' ), array_keys( wp_list_filter( array_column( $styles, null, 'name' ), array( 'is_default' => true ) ) ), 'Tint should be the default.' );

		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-21',
				'local_time' => '05:10',
				'utc_offset' => '-07:00',
				'position'   => new Position( ...self::AT_SEA ),
			)
		);
		foreach ( array(
			'tint'    => array(),
			'outline' => array( 'className' => 'is-style-outline' ),
			'accent'  => array( 'className' => 'is-style-accent' ),
		) as $style => $settings ) {
			$this->customise_catch_layout( '<!-- wp:creel/conditions ' . ( $settings ? wp_json_encode( $settings ) . ' ' : '' ) . '/-->' );

			$tiles = $this->find( $this->panel( $this->page_as_visitor( $catch_id ) ), './/dl/div' );

			$this->assertCount( 2, $tiles );
			foreach ( $tiles as $tile ) {
				$this->assertContains( 'creel-card', $this->classes( $tile ), 'Each tile should be a card.' );
				$this->assertContains( "is-style-{$style}", $this->classes( $tile ), "Each tile should be in the {$style} style." );
			}
		}
	}

	public function test_in_the_site_editor_the_panel_shows_what_goes_there(): void {
		$this->sign_in_as( 'administrator' );

		$document = new DOMDocument();
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $this->preview_block( 'creel/conditions' ), LIBXML_NOERROR | LIBXML_NOWARNING );
		$panel = ( new DOMXPath( $document ) )->query( '//body/div' )->item( 0 );

		$this->assertSame( 'Conditions at the time of the catch, if known', $this->text_of( $this->find( $panel, './h2' )[0] ) );
		$this->assertSame(
			array(
				'icon'        => 'partly-cloudy',
				'temperature' => 'Air temperature',
				'sky'         => 'The sky',
				'line'        => array( 'Wind and where it\'s from', 'Pressure and its trend' ),
				'arrow'       => 'rotate(180deg)',
			),
			$this->weather_tile( $panel )
		);
		$this->assertSame(
			array(
				array(
					array( 'dawn', 'Sun stage', 'Dawn, day, dusk or night' ),
					array( 'first-quarter', 'Moon', 'Its phase' ),
				),
				array(
					array( 'flow', 'Flow', 'At the location\'s gauge' ),
					array( 'level', 'Level', 'At the gauge' ),
					array( 'water-temperature', 'Water temperature', 'Where it\'s measured' ),
				),
			),
			$this->lines( $panel )
		);
		$this->assertSame(
			array(
				'Weather data by Open-Meteo.com'     => 'https://open-meteo.com/',
				'Water data: U.S. Geological Survey' => 'https://www.usgs.gov/',
			),
			$this->credits( $panel )
		);
	}

	public function test_the_panel_prints_nothing_outside_a_catch(): void {
		$post_id = self::factory()->post->create( array( 'post_content' => '<!-- wp:creel/conditions /-->' ) );

		$page = $this->request_page( get_permalink( $post_id ) );

		$this->assertSame( 200, $page['status'] );
		$this->assertStringNotContainsString( 'wp-block-creel-conditions', $page['html'] );
	}

	public function test_feeds_and_the_pages_route_get_no_panel(): void {
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-21',
				'local_time' => '05:10',
				'utc_offset' => '-07:00',
				'position'   => new Position( ...self::AT_SEA ),
			)
		);
		$page_id  = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'All my catches',
				'post_content' => '<!-- wp:query {"queryId":1,"query":{"postType":"creel_catch","perPage":20,"inherit":false}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:post-title /--><!-- wp:creel/conditions /--><!-- /wp:post-template --></div><!-- /wp:query -->',
			)
		);

		// On the page, the loop's catch shows its panel.
		$this->assertSame( 'Conditions at 5:10 am', $this->text_of( $this->find( $this->panel( $this->request_page( get_permalink( $page_id ) )['html'] ), './h2' )[0] ) );

		$route = $this->rest( 'GET', "/wp/v2/pages/{$page_id}" );
		$this->assertSame( 200, $route->get_status() );
		// Searched for by its block, the page is in the search feed with its content.
		$feed = $this->request_feed( home_url( '/?s=conditions&feed=rss2' ) );

		foreach ( array(
			'the pages route' => $route->get_data()['content']['rendered'],
			'a feed'          => $feed,
		) as $output => $content ) {
			$content = html_entity_decode( $content );
			$this->assertStringContainsString( get_the_title( $catch_id ), $content, "{$output} lists the catch." );
			$this->assertStringNotContainsString( 'creel-conditions', $content, "{$output} has no panel." );
		}
	}

	/**
	 * A catch's fields, caught on June 21, 2026 off Oregon by its summer clock (UTC-7).
	 *
	 * @param string $time When, such as 05:10.
	 * @return array<string, mixed>
	 */
	private function caught_off_oregon( string $time ): array {
		return array(
			'species'    => 'Walleye',
			'local_date' => '2026-06-21',
			'local_time' => $time,
			'utc_offset' => '-07:00',
			'position'   => new Position( ...self::AT_SEA ),
		);
	}

	/**
	 * The panel's big tile: its icon's name, the air temperature, the sky's name, the texts on its
	 * line (the wind and the pressure), and how the wind's arrow is turned; null for each it lacks.
	 *
	 * @param DOMElement $panel The Conditions block.
	 * @return array{icon: ?string, temperature: ?string, sky: ?string, line: string[], arrow: ?string}|null
	 *         The tile, or null if the panel has none.
	 */
	private function weather_tile( DOMElement $panel ): ?array {
		$tile = $this->find( $panel, './*[' . $this->has_class( 'creel-conditions-weather' ) . ']' );
		if ( ! $tile ) {
			return null;
		}
		$this->assertCount( 1, $tile );
		$icon  = $this->find( $tile[0], './*[local-name()="svg"]' );
		$text  = fn( string $class_name ): ?string => ( $this->find( $tile[0], './/*[' . $this->has_class( $class_name ) . ']' )[0] ?? null ) ? $this->text_of( $this->find( $tile[0], './/*[' . $this->has_class( $class_name ) . ']' )[0] ) : null;
		$arrow = $this->find( $tile[0], './/*[' . $this->has_class( 'creel-conditions-arrow' ) . ']' );
		if ( $icon ) {
			$this->assertSame( 'true', $icon[0]->getAttribute( 'aria-hidden' ), 'The sky\'s name says what the icon shows.' );
		}

		return array(
			'icon'        => $icon ? (string) preg_replace( '/^.*\bcreel-icon-(\S+).*$/', '$1', $icon[0]->getAttribute( 'class' ) ) : null,
			'temperature' => $text( 'creel-conditions-temperature' ),
			'sky'         => $text( 'creel-conditions-sky' ),
			'line'        => array_map( fn( DOMElement $part ): string => $this->text_of( $part ), $this->find( $tile[0], './/*[' . $this->has_class( 'creel-conditions-wind-and-pressure' ) . ']/span' ) ),
			'arrow'       => $arrow ? (string) preg_replace( '/^.*transform:\s*(rotate\([^)]*\)).*$/', '$1', $arrow[0]->getAttribute( 'style' ) ) : null,
		);
	}

	/**
	 * The credits under the panel: each one's text and where it links.
	 *
	 * @param DOMElement $panel The Conditions block.
	 * @return array<string, string>
	 */
	private function credits( DOMElement $panel ): array {
		$credits = array();
		foreach ( $this->find( $panel, './*[' . $this->has_class( 'creel-conditions-credits' ) . ']//a' ) as $link ) {
			$credits[ $this->text_of( $link ) ] = $link->getAttribute( 'href' );
		}

		return $credits;
	}

	/**
	 * The creel blocks in a layout, in order, by name without creel/.
	 *
	 * @param array<int, array<string, mixed>> $blocks The layout's blocks, as parse_blocks() gives them.
	 * @return string[]
	 */
	private function creel_blocks( array $blocks ): array {
		$names = array();
		foreach ( $blocks as $block ) {
			if ( str_starts_with( (string) $block['blockName'], 'creel/' ) ) {
				$names[] = substr( $block['blockName'], strlen( 'creel/' ) );
			}
			array_push( $names, ...$this->creel_blocks( $block['innerBlocks'] ) );
		}

		return $names;
	}

	/**
	 * The Conditions block on a page.
	 *
	 * @param string $html The page.
	 * @return DOMElement The block.
	 */
	private function panel( string $html ): DOMElement {
		$document = new DOMDocument();
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $this->section( 'conditions', $html ), LIBXML_NOERROR | LIBXML_NOWARNING );
		$panel = ( new DOMXPath( $document ) )->query( '//body/div' )->item( 0 );
		$this->assertInstanceOf( DOMElement::class, $panel );

		return $panel;
	}

	/**
	 * The panel's lines of tiles, each tile its icon's name, its label and its value.
	 *
	 * @param DOMElement $panel The Conditions block.
	 * @return array<int, array<int, array{string, string, string}>>
	 */
	private function lines( DOMElement $panel ): array {
		return array_map(
			fn( DOMElement $line ): array => array_map(
				function ( DOMElement $tile ): array {
					$icon = $this->find( $tile, './dt/*[local-name()="svg"]' );
					$this->assertCount( 1, $icon, 'A tile should have its icon in its term.' );
					$this->assertSame( 'true', $icon[0]->getAttribute( 'aria-hidden' ), 'The label says what the icon shows.' );

					return array(
						(string) preg_replace( '/^.*\bcreel-icon-(\S+).*$/', '$1', $icon[0]->getAttribute( 'class' ) ),
						$this->text_of( $this->find( $tile, './dt' )[0] ),
						$this->text_of( $this->find( $tile, './dd' )[0] ),
					);
				},
				$this->find( $line, './div' )
			),
			$this->find( $panel, './/dl' )
		);
	}
}
