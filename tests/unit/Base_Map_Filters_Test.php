<?php
/**
 * Tests for the filters over a base map: its colours, and Bolder blue water.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Base_Map_Filters;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Muted and Grey are CSS filters on a base map. Bolder blue is an SVG filter keyed to the one
 * colour the base map draws water in: what's near that colour turns Bolder blue, and the rest
 * takes the map's colours, so the blue stands out even on a grey map.
 */
final class Base_Map_Filters_Test extends TestCase {

	public function test_full_colour_has_no_filter_and_muted_and_grey_fade_the_map(): void {
		$this->assertSame( '', Base_Map_Filters::colours_css( Base_Map_Filters::FULL_COLOUR ) );
		$this->assertSame( 'saturate(0.3) brightness(1.06) contrast(0.9)', Base_Map_Filters::colours_css( Base_Map_Filters::MUTED ) );
		$this->assertSame( 'saturate(0) brightness(1.1) contrast(0.85)', Base_Map_Filters::colours_css( Base_Map_Filters::GREY ) );
		$this->assertSame( '', Base_Map_Filters::colours_css( 'nonsense' ) );
	}

	public function test_the_water_colour_and_what_a_jpeg_makes_of_it_are_water(): void {
		$this->assertSame( 1.0, Base_Map_Filters::water_share( '#aad3df', array( 0xaa, 0xd3, 0xdf ) ) );
		$this->assertSame( 1.0, Base_Map_Filters::water_share( '#cbe7ff', array( 0xcb, 0xe5, 0xfe ) ), 'USGS Topo\'s JPEGs wobble a little.' );
	}

	public function test_land_isnt_water(): void {
		foreach ( array(
			'OpenStreetMap\'s land'  => array( '#aad3df', array( 0xf2, 0xef, 0xe9 ) ),
			'OpenStreetMap\'s parks' => array( '#aad3df', array( 0xc8, 0xfa, 0xcc ) ),
			'OpenTopoMap\'s woods'   => array( '#a3dde8', array( 0x94, 0xd0, 0x95 ) ),
			'USGS Topo\'s white'     => array( '#cbe7ff', array( 0xff, 0xff, 0xff ) ),
		) as $what => list( $water, $pixel ) ) {
			$this->assertSame( 0.0, Base_Map_Filters::water_share( $water, $pixel ), "{$what} isn't water." );
		}
	}

	public function test_a_shoreline_blend_is_partly_water(): void {
		$share = Base_Map_Filters::water_share( '#a3dde8', array( 0xa3, 0xdd, 0xdc ) );
		$this->assertGreaterThan( 0.0, $share );
		$this->assertLessThan( 1.0, $share );
	}

	public function test_bolder_blue_is_one_filter_for_each_water_colour_and_colours(): void {
		$this->assertSame( 'creel-water-aad3df-full', Base_Map_Filters::water_id( '#aad3df', Base_Map_Filters::FULL_COLOUR ) );
		$this->assertSame( 'creel-water-cbe7ff-grey', Base_Map_Filters::water_id( '#CBE7FF', Base_Map_Filters::GREY ) );

		$svg = Base_Map_Filters::water_svg( '#aad3df', Base_Map_Filters::GREY );
		$this->assertMatchesRegularExpression( '/^<filter id="creel-water-aad3df-grey" color-interpolation-filters="sRGB">.*<\/filter>$/s', $svg );
		$this->assertStringContainsString( 'flood-color="' . Base_Map_Filters::BOLDER_BLUE . '"', $svg );
		$this->assertStringContainsString( '<feColorMatrix in="SourceGraphic" type="saturate" values="0"', $svg, 'The rest of a grey map is grey.' );
		$this->assertStringNotContainsString( 'type="saturate"', Base_Map_Filters::water_svg( '#aad3df', Base_Map_Filters::FULL_COLOUR ), 'A full-colour map keeps its colours.' );
	}

	public function test_bolder_blue_picks_out_each_channel_near_the_water(): void {
		$svg = Base_Map_Filters::water_svg( '#aad3df', Base_Map_Filters::FULL_COLOUR );
		$this->assertSame( 1, preg_match( '/<feFuncR type="table" tableValues="([^"]+)"/', $svg, $red ) );
		$table = explode( ' ', $red[1] );
		$this->assertCount( 256, $table, 'One value for each level of red.' );
		$this->assertSame( '1', $table[0xaa] );
		$this->assertSame( '0', $table[0xf2] );
		$this->assertSame( '0', $table[0] );
	}
}
