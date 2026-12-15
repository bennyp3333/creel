<?php
/**
 * The live check of the base maps: one live tile from each preset, which must still come. Bolder
 * blue finds water by the colour each base map draws it in (Base_Map::$water), so a base map with
 * a water colour fails if that colour no longer fills its tile. The tile is in Gilbert Bay of the
 * Great Salt Lake, almost all water on every base map, the place the screenshot tests' saved
 * tiles show (tests/browser/tiles/). CI runs it every Monday, with `composer test:live`.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Base_Map;
use Creel\Base_Maps;
use Creel\Base_Map_Filters;
use PHPUnit\Framework\TestCase;

/**
 * Tests that each base map's tiles still come, with water in the colour creel expects.
 */
final class Water_Colour_Test extends TestCase {

	/**
	 * The tile: zoom 12, column 770, row 1537, in Gilbert Bay.
	 */
	private const TILE = array( 12, 770, 1537 );

	/**
	 * How much of the tile must be the water's colour: 98% of it is, on each base map.
	 */
	private const WATER = 0.9;

	/**
	 * The presets.
	 *
	 * @return array<string, array{Base_Map}> Each preset, by its id.
	 */
	public static function presets(): array {
		return array_map( static fn( Base_Map $base_map ): array => array( $base_map ), Base_Maps::presets() );
	}

	/**
	 * The preset's live tile comes, and most of it is its water colour, if it has one.
	 *
	 * @dataProvider presets
	 *
	 * @param Base_Map $base_map The preset.
	 */
	public function test_its_tile_comes_with_water_still_the_colour_creel_expects( Base_Map $base_map ): void {
		$tile = $this->fetch( $base_map->tile( ...self::TILE ) );
		if ( null === $base_map->water ) {
			$this->assertGreaterThan( 0, imagesx( $tile ), $base_map->name . '\'s tile came.' );
			return;
		}

		$water   = 0;
		$colours = array();
		$width   = imagesx( $tile );
		$height  = imagesy( $tile );
		for ( $x = 0; $x < $width; $x++ ) {
			for ( $y = 0; $y < $height; $y++ ) {
				$colour = imagecolorat( $tile, $x, $y );
				$pixel  = array( ( $colour >> 16 ) & 0xff, ( $colour >> 8 ) & 0xff, $colour & 0xff );
				if ( Base_Map_Filters::water_share( $base_map->water, $pixel ) >= 1 ) {
					++$water;
				}
				$colours[ $colour ] = ( $colours[ $colour ] ?? 0 ) + 1;
			}
		}
		arsort( $colours );

		$this->assertGreaterThanOrEqual(
			self::WATER,
			$water / ( $width * $height ),
			sprintf(
				'%s no longer draws its water in %s: the tile is mostly %s. Bolder blue looks for the colour in Base_Maps::presets().',
				$base_map->name,
				$base_map->water,
				sprintf( '#%06x', array_key_first( $colours ) )
			)
		);
	}

	/**
	 * Fetches a tile, as a true-colour image. A tile server that doesn't answer at all skips the
	 * test, as the next week's run tries again; one that answers with anything but an image fails
	 * it, as its address may have moved.
	 *
	 * @param string $url The tile's address.
	 * @return GdImage The tile.
	 */
	private function fetch( string $url ): GdImage {
		$context = stream_context_create(
			array(
				'http' => array(
					'user_agent' => 'map-tile-colour-check/1.0',
					'timeout'    => 30,
				),
			)
		);
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- No WordPress here.
		$body = @file_get_contents( $url, false, $context ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- The answer is checked below.
		// PHP sets $http_response_header to the answer's headers, empty when there was none.
		if ( empty( $http_response_header ) ) {
			$this->markTestSkipped( 'The tile server didn\'t answer for ' . $url . '.' );
		}
		$image = false === $body ? false : @imagecreatefromstring( $body ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Not every answer is an image.
		$this->assertNotFalse( $image, $url . ' answered ' . $http_response_header[0] . ', not with a tile.' );
		imagepalettetotruecolor( $image );
		return $image;
	}
}
