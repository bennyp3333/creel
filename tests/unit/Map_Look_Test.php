<?php
/**
 * Tests for a map's look: the site's map settings, with its Map block's own choices over them.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Base_Maps;
use Creel\Base_Map_Filters;
use Creel\Map_Look;
use Creel\Map_Settings;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Every creel map follows one rule: Settings › creel › Maps holds the site's base map, colours,
 * water, visitors' switch and legend; each Map block can pick its own base map, colours and water
 * ("Site default" otherwise), and sets its own shading, height, starting view, filter panel,
 * buttons and zooming.
 */
final class Map_Look_Test extends TestCase {

	public function test_a_fresh_site_has_openstreetmap_in_full_colour_as_drawn_with_no_switch_and_a_legend(): void {
		$site = Map_Settings::from( array() );

		$this->assertSame( Base_Maps::OPENSTREETMAP, $site->base()->id );
		$this->assertSame( Base_Map_Filters::FULL_COLOUR, $site->colours );
		$this->assertSame( Map_Look::AS_DRAWN, $site->water );
		$this->assertNull( $site->second() );
		$this->assertTrue( $site->legend );
		$this->assertSame( '', $site->legend_text, 'The legend\'s own wording.' );
		$this->assertNull( $site->custom );
	}

	public function test_a_map_takes_the_sites_settings_unless_its_block_picks_its_own(): void {
		$site = Map_Settings::from(
			array(
				'base_map'    => Base_Maps::OPENTOPOMAP,
				'map_colours' => Base_Map_Filters::MUTED,
				'map_water'   => Map_Look::OUTLINED,
			)
		);

		$look = Map_Look::of( $site, array() );
		$this->assertSame( Base_Maps::OPENTOPOMAP, $look->base->id );
		$this->assertSame( Base_Map_Filters::MUTED, $look->colours );
		$this->assertSame( Map_Look::OUTLINED, $look->water );

		$look = Map_Look::of(
			$site,
			array(
				'baseMap' => Base_Maps::USGS_TOPO,
				'colours' => Base_Map_Filters::GREY,
				'water'   => Map_Look::BOLDER,
			)
		);
		$this->assertSame( Base_Maps::USGS_TOPO, $look->base->id );
		$this->assertSame( Base_Map_Filters::GREY, $look->colours );
		$this->assertSame( Map_Look::BOLDER, $look->water );

		$look = Map_Look::of(
			$site,
			array(
				'baseMap' => '',
				'colours' => 'nonsense',
				'water'   => '',
			)
		);
		$this->assertSame( Base_Maps::OPENTOPOMAP, $look->base->id, '"" is the site default.' );
		$this->assertSame( Base_Map_Filters::MUTED, $look->colours, 'What creel doesn\'t know is the site default.' );
		$this->assertSame( Map_Look::OUTLINED, $look->water );
	}

	public function test_a_custom_tile_address_is_the_sites_and_needs_saving_first(): void {
		$saved = array(
			'base_map'           => Base_Maps::CUSTOM,
			'custom_tile_url'    => 'https://tiles.example.com/{z}/{x}/{y}.png',
			'custom_attribution' => 'Tiles &copy; <a href="https://example.com/">Example</a>',
			'custom_max_zoom'    => 18,
		);
		$site  = Map_Settings::from( $saved );
		$this->assertSame( Base_Maps::CUSTOM, $site->base()->id );
		$this->assertSame( 'https://tiles.example.com/{z}/{x}/{y}.png', $site->base()->url );
		$this->assertSame( 18, $site->base()->max_zoom );

		$this->assertSame( Base_Maps::CUSTOM, Map_Look::of( Map_Settings::from( array( 'base_map' => Base_Maps::USGS_TOPO ) + $saved ), array( 'baseMap' => Base_Maps::CUSTOM ) )->base->id, 'A block can pick it.' );

		$unsaved = Map_Settings::from( array( 'base_map' => Base_Maps::CUSTOM ) );
		$this->assertSame( Base_Maps::OPENSTREETMAP, $unsaved->base()->id, 'With no address, the default.' );
		$this->assertSame( Base_Maps::OPENSTREETMAP, Map_Look::of( $unsaved, array( 'baseMap' => Base_Maps::CUSTOM ) )->base->id );
	}

	public function test_the_visitors_switch_adds_a_second_base_map_unless_its_the_maps_own(): void {
		$site = Map_Settings::from( array( 'second_base_map' => Base_Maps::USGS_IMAGERY ) );
		$this->assertSame( Base_Maps::USGS_IMAGERY, $site->second()->id );
		$this->assertSame( Base_Maps::USGS_IMAGERY, Map_Look::of( $site, array() )->second->id );
		$this->assertNull( Map_Look::of( $site, array( 'baseMap' => Base_Maps::USGS_IMAGERY ) )->second, 'A switch to the map already shown is no switch.' );
		$this->assertNull( Map_Settings::from( array( 'second_base_map' => 'nonsense' ) )->second() );
	}

	public function test_bolder_blue_filters_only_base_maps_whose_water_colour_creel_knows(): void {
		$site   = Map_Settings::from(
			array(
				'map_water'       => Map_Look::BOLDER,
				'map_colours'     => Base_Map_Filters::GREY,
				'second_base_map' => Base_Maps::USGS_IMAGERY,
			)
		);
		$script = Map_Look::of( $site, array() )->to_script();

		$this->assertSame( 'url(#creel-water-aad3df-grey)', $script['base']['filter'] );
		$this->assertSame( 'saturate(0) brightness(1.1) contrast(0.85)', $script['second']['filter'], 'Aerial photos are only grey.' );
		$this->assertSame( array( 'creel-water-aad3df-grey' ), array_keys( $script['waterFilters'] ) );
		$this->assertStringStartsWith( '<filter id="creel-water-aad3df-grey"', $script['waterFilters']['creel-water-aad3df-grey'] );
		$this->assertNull( $script['outline'] );
	}

	public function test_bolder_blue_on_a_base_map_with_no_water_colour_is_water_as_drawn(): void {
		$site = Map_Settings::from( array( 'map_water' => Map_Look::BOLDER ) );

		$look = Map_Look::of( $site, array( 'baseMap' => Base_Maps::USGS_IMAGERY ) );
		$this->assertSame( Map_Look::AS_DRAWN, $look->water, 'The site\'s Bolder blue.' );
		$this->assertSame( array(), $look->to_script()['waterFilters'] );

		$look = Map_Look::of(
			Map_Settings::from( array() ),
			array(
				'baseMap' => Base_Maps::USGS_IMAGERY,
				'water'   => Map_Look::BOLDER,
			)
		);
		$this->assertSame( Map_Look::AS_DRAWN, $look->water, 'The block\'s own, kept from a base map that had it.' );
	}

	public function test_a_base_maps_filter_is_bolder_blue_where_it_has_a_water_colour_or_else_its_colours(): void {
		$look = Map_Look::of(
			Map_Settings::from(
				array(
					'map_water'   => Map_Look::BOLDER,
					'map_colours' => Base_Map_Filters::MUTED,
				)
			),
			array()
		);

		$filter = $look->filter_of( Base_Maps::preset( Base_Maps::OPENTOPOMAP ) );
		$this->assertSame( 'url(#creel-water-a3dde8-muted)', $filter['css'] );
		$this->assertSame( 'creel-water-a3dde8-muted', $filter['id'] );
		$this->assertStringStartsWith( '<filter id="creel-water-a3dde8-muted"', $filter['svg'] );

		$this->assertSame(
			array(
				'css' => Base_Map_Filters::colours_css( Base_Map_Filters::MUTED ),
				'id'  => '',
				'svg' => '',
			),
			$look->filter_of( Base_Maps::preset( Base_Maps::USGS_IMAGERY ) )
		);
	}

	public function test_a_pin_map_in_wp_admin_has_the_sites_look_with_zoom_buttons_but_no_wheel_zoom_or_full_screen(): void {
		$look = Map_Look::pin_map(
			Map_Settings::from(
				array(
					'base_map'    => Base_Maps::USGS_TOPO,
					'map_colours' => Base_Map_Filters::GREY,
					'map_water'   => Map_Look::OUTLINED,
				)
			)
		);

		$this->assertSame( Base_Maps::USGS_TOPO, $look->base->id );
		$this->assertSame( Base_Map_Filters::GREY, $look->colours );
		$this->assertSame( Map_Look::OUTLINED, $look->water );
		$this->assertTrue( $look->zoom_buttons );
		$this->assertFalse( $look->wheel_zoom, 'The wheel scrolls the screen unless Ctrl is held.' );
		$this->assertFalse( $look->full_screen_button );
		$this->assertNull( $look->view );
	}

	public function test_the_private_map_has_the_sites_look_and_switch_zooming_with_the_wheel_and_a_full_screen_button(): void {
		$look = Map_Look::private_map(
			Map_Settings::from(
				array(
					'base_map'        => Base_Maps::OPENTOPOMAP,
					'second_base_map' => Base_Maps::USGS_IMAGERY,
					'map_colours'     => Base_Map_Filters::MUTED,
					'map_water'       => Map_Look::BOLDER,
				)
			)
		);

		$this->assertSame( Base_Maps::OPENTOPOMAP, $look->base->id );
		$this->assertSame( Base_Maps::USGS_IMAGERY, $look->second?->id, 'The visitors\' switch too.' );
		$this->assertSame( Base_Map_Filters::MUTED, $look->colours );
		$this->assertSame( Map_Look::BOLDER, $look->water );
		$this->assertTrue( $look->zoom_buttons );
		$this->assertTrue( $look->wheel_zoom, 'It fills the screen below wp-admin\'s bar.' );
		$this->assertTrue( $look->full_screen_button, 'It can fill all of it.' );
		$this->assertNull( $look->view, 'It fits every catch.' );
	}

	public function test_outlined_water_draws_usgs_rivers_and_lakes_over_any_base_map(): void {
		$script = Map_Look::of( Map_Settings::from( array( 'map_water' => Map_Look::OUTLINED ) ), array( 'baseMap' => Base_Maps::USGS_IMAGERY ) )->to_script();

		$this->assertSame( Base_Maps::OUTLINE, $script['outline']['id'] );
		$this->assertSame( '', $script['base']['filter'] );
		$this->assertSame( array(), $script['waterFilters'] );
	}

	public function test_shading_is_classic_or_a_pale_to_deep_ramp_of_a_custom_colour(): void {
		$site = Map_Settings::from( array() );

		$this->assertSame(
			array( array( 0.0, '#3b4cc0' ), array( 0.35, '#22b8cf' ), array( 0.55, '#7bd34f' ), array( 0.75, '#ffd23f' ), array( 1.0, '#e4261b' ) ),
			Map_Look::of( $site, array() )->shading
		);
		$this->assertSame(
			array( array( 0.0, '#cadff8' ), array( 0.5, '#2a7de1' ), array( 1.0, '#153f71' ) ),
			Map_Look::of(
				$site,
				array(
					'shading'       => 'custom',
					'shadingColour' => '#2A7DE1',
				)
			)->shading
		);
		$this->assertSame(
			'#2a7de1',
			Map_Look::of(
				$site,
				array(
					'shading'       => 'custom',
					'shadingColour' => 'blue',
				)
			)->shading[1][1],
			'A colour creel can\'t read is the block\'s default.'
		);
	}

	public function test_shading_strength_is_85_percent_and_kept_between_40_and_100(): void {
		$site = Map_Settings::from( array() );

		$this->assertSame( 0.85, Map_Look::of( $site, array() )->strength );
		$this->assertSame( 0.6, Map_Look::of( $site, array( 'shadingStrength' => 60 ) )->strength );
		$this->assertSame( 0.4, Map_Look::of( $site, array( 'shadingStrength' => 5 ) )->strength );
		$this->assertSame( 1.0, Map_Look::of( $site, array( 'shadingStrength' => 300 ) )->strength );
	}

	public function test_a_full_screen_map_zooms_with_the_mouse_wheel_and_has_no_full_screen_button(): void {
		$site = Map_Settings::from( array() );

		$page = Map_Look::of( $site, array( 'fillScreen' => true ) );
		$this->assertTrue( $page->zoom_buttons );
		$this->assertTrue( $page->wheel_zoom );
		$this->assertFalse( $page->full_screen_button );

		$other = Map_Look::of( $site, array() );
		$this->assertTrue( $other->zoom_buttons );
		$this->assertFalse( $other->wheel_zoom );
		$this->assertTrue( $other->full_screen_button );

		$chosen = Map_Look::of(
			$site,
			array(
				'fillScreen'       => true,
				'zoomButtons'      => false,
				'wheelZoom'        => false,
				'fullScreenButton' => true,
			)
		);
		$this->assertFalse( $chosen->zoom_buttons );
		$this->assertFalse( $chosen->wheel_zoom );
		$this->assertTrue( $chosen->full_screen_button );
	}

	public function test_a_map_fits_all_its_catches_unless_its_angler_chose_a_view(): void {
		$site   = Map_Settings::from( array() );
		$chosen = array(
			'latitude'  => 40.9104,
			'longitude' => -112.2363,
			'zoom'      => 12,
		);

		$this->assertNull( Map_Look::of( $site, array() )->view );
		$this->assertNull( Map_Look::of( $site, array( 'chosenView' => $chosen ) )->view, 'A view is kept, but used only once chosen.' );
		$this->assertSame(
			$chosen,
			Map_Look::of(
				$site,
				array(
					'startingView' => 'chosen',
					'chosenView'   => $chosen,
				)
			)->view
		);
		$this->assertNull(
			Map_Look::of(
				$site,
				array(
					'startingView' => 'chosen',
					'chosenView'   => array( 'latitude' => 95 ) + $chosen,
				)
			)->view,
			'No such place: all catches.'
		);
	}

	public function test_the_filter_panel_is_open_unless_its_block_says_otherwise(): void {
		$site = Map_Settings::from( array() );

		$this->assertSame( Map_Look::FILTERS_OPEN, Map_Look::of( $site, array() )->filters );
		$this->assertSame( Map_Look::FILTERS_BUTTON, Map_Look::of( $site, array( 'filters' => 'button' ) )->filters );
		$this->assertSame( Map_Look::NO_FILTERS, Map_Look::of( $site, array( 'filters' => 'none' ) )->filters );
	}
}
