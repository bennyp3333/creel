<?php
/**
 * Tests for creel's base maps: the presets the angler picks from, and a custom tile address.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Base_Maps;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * creel offers free base maps only: OpenStreetMap (the default), OpenTopoMap, and USGS Topo and
 * USGS Imagery for the United States. Each carries the credit its provider requires, and the
 * three that draw water in one colour say which, for Bolder blue.
 */
final class Base_Maps_Test extends TestCase {

	public function test_the_presets_are_openstreetmap_opentopomap_and_usgs_topo_and_imagery(): void {
		$this->assertSame(
			array( 'OpenStreetMap', 'OpenTopoMap', 'USGS Topo', 'USGS Imagery' ),
			array_values( array_map( static fn( $map ) => $map->name, Base_Maps::presets() ) )
		);
		$this->assertSame( Base_Maps::OPENSTREETMAP, Base_Maps::DEFAULT );
		$this->assertNull( Base_Maps::preset( 'nonsense' ) );
	}

	public function test_each_preset_says_where_its_tiles_are(): void {
		$this->assertSame( 'https://tile.openstreetmap.org/12/770/1537.png', Base_Maps::preset( Base_Maps::OPENSTREETMAP )->tile( 12, 770, 1537 ) );
		$this->assertSame( 'https://a.tile.opentopomap.org/12/770/1537.png', Base_Maps::preset( Base_Maps::OPENTOPOMAP )->tile( 12, 770, 1537 ), 'The first of its servers.' );
		$this->assertSame(
			'https://basemap.nationalmap.gov/arcgis/rest/services/USGSTopo/MapServer/tile/12/1537/770',
			Base_Maps::preset( Base_Maps::USGS_TOPO )->tile( 12, 770, 1537 ),
			'USGS gives the row before the column.'
		);
		$this->assertSame(
			'https://basemap.nationalmap.gov/arcgis/rest/services/USGSImageryOnly/MapServer/tile/12/1537/770',
			Base_Maps::preset( Base_Maps::USGS_IMAGERY )->tile( 12, 770, 1537 )
		);
	}

	public function test_each_preset_carries_its_providers_credit(): void {
		$this->assertStringContainsString( 'OpenStreetMap</a> contributors', Base_Maps::preset( Base_Maps::OPENSTREETMAP )->attribution );
		$this->assertStringContainsString( 'OpenTopoMap', Base_Maps::preset( Base_Maps::OPENTOPOMAP )->attribution );
		$this->assertStringContainsString( 'OpenStreetMap</a> contributors', Base_Maps::preset( Base_Maps::OPENTOPOMAP )->attribution, 'OpenTopoMap is drawn from OpenStreetMap\'s data.' );
		$this->assertStringContainsString( 'U.S. Geological Survey', Base_Maps::preset( Base_Maps::USGS_TOPO )->attribution );
		$this->assertStringContainsString( 'U.S. Geological Survey', Base_Maps::outline()->attribution );
	}

	public function test_only_maps_that_draw_water_in_one_colour_know_it(): void {
		$this->assertSame( '#aad3df', Base_Maps::preset( Base_Maps::OPENSTREETMAP )->water );
		$this->assertSame( '#a3dde8', Base_Maps::preset( Base_Maps::OPENTOPOMAP )->water );
		$this->assertSame( '#cbe7ff', Base_Maps::preset( Base_Maps::USGS_TOPO )->water );
		$this->assertNull( Base_Maps::preset( Base_Maps::USGS_IMAGERY )->water, 'Aerial photos have no one colour of water.' );
	}

	public function test_usgs_maps_cover_only_the_united_states(): void {
		$this->assertFalse( Base_Maps::preset( Base_Maps::OPENSTREETMAP )->us_only );
		$this->assertFalse( Base_Maps::preset( Base_Maps::OPENTOPOMAP )->us_only );
		$this->assertTrue( Base_Maps::preset( Base_Maps::USGS_TOPO )->us_only );
		$this->assertTrue( Base_Maps::preset( Base_Maps::USGS_IMAGERY )->us_only );
		$this->assertTrue( Base_Maps::outline()->us_only );
	}

	public function test_the_outline_is_usgs_rivers_and_lakes(): void {
		$this->assertSame(
			'https://basemap.nationalmap.gov/arcgis/rest/services/USGSHydroCached/MapServer/tile/12/1537/770',
			Base_Maps::outline()->tile( 12, 770, 1537 )
		);
	}

	public function test_a_custom_tile_address_needs_https_and_its_place_holders(): void {
		$custom = Base_Maps::custom( 'https://tiles.example.com/{z}/{x}/{y}.png', 'Tiles &copy; Example', 18 );
		$this->assertSame( Base_Maps::CUSTOM, $custom->id );
		$this->assertSame( 'https://tiles.example.com/12/770/1537.png', $custom->tile( 12, 770, 1537 ) );
		$this->assertSame( 'Tiles &copy; Example', $custom->attribution );
		$this->assertSame( 18, $custom->max_zoom );
		$this->assertNull( $custom->water );

		$this->assertSame( 'https://a.tiles.example.com/12/770/1537.png', Base_Maps::custom( 'https://{s}.tiles.example.com/{z}/{x}/{y}.png', 'Example', 19 )->tile( 12, 770, 1537 ), '{s} is a, b or c, as Leaflet takes it.' );

		foreach ( array(
			'',
			'http://tiles.example.com/{z}/{x}/{y}.png',
			'https://tiles.example.com/{z}/{x}.png',
			'https://tiles.example.com/tile.png',
			'javascript:alert(1)//{z}/{x}/{y}',
		) as $address ) {
			$this->assertFalse( Base_Maps::is_tile_address( $address ), "{$address} isn't a tile address." );
		}
		$this->assertTrue( Base_Maps::is_tile_address( 'https://tiles.example.com/{z}/{y}/{x}.jpg?key=abc' ) );
	}

	public function test_its_highest_zoom_is_kept_between_1_and_22(): void {
		$this->assertSame( 22, Base_Maps::custom( 'https://t.example.com/{z}/{x}/{y}.png', 'Example', 40 )->max_zoom );
		$this->assertSame( 1, Base_Maps::custom( 'https://t.example.com/{z}/{x}/{y}.png', 'Example', -3 )->max_zoom );
	}
}
