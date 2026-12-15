<?php
/**
 * Base_Maps class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * The base maps creel offers: free ones only, with no account to make (from the map tiles research,
 * #6). OpenStreetMap is the default, then OpenTopoMap, and USGS Topo and USGS Imagery for the
 * United States. The angler can also give a custom tile address. USGS's rivers and lakes outline
 * water over any of them.
 *
 * Bolder blue needs the one colour a map draws water in. The weekly live-tile check
 * (tests/live/) warns when a provider changes it.
 */
final class Base_Maps {

	/**
	 * OpenStreetMap's standard tiles: the default.
	 */
	public const OPENSTREETMAP = 'openstreetmap';

	/**
	 * OpenTopoMap: contour lines and terrain.
	 */
	public const OPENTOPOMAP = 'opentopomap';

	/**
	 * USGS The National Map's topo map, of the United States.
	 */
	public const USGS_TOPO = 'usgs-topo';

	/**
	 * USGS The National Map's aerial photos, of the United States.
	 */
	public const USGS_IMAGERY = 'usgs-imagery';

	/**
	 * The angler's own tile address.
	 */
	public const CUSTOM = 'custom';

	/**
	 * USGS's rivers and lakes, drawn over a base map for Outlined water.
	 */
	public const OUTLINE = 'usgs-hydro';

	/**
	 * The base map a fresh install starts with.
	 */
	public const DEFAULT = self::OPENSTREETMAP;

	/**
	 * The closest zoom a custom tile address may say its provider draws.
	 */
	public const CLOSEST_ZOOM = 22;

	/**
	 * A custom tile address's closest zoom until the angler gives one.
	 */
	public const CUSTOM_ZOOM = 19;

	/**
	 * OpenStreetMap's credit, which OpenTopoMap includes.
	 */
	private const OPENSTREETMAP_CREDIT = '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors';

	/**
	 * USGS's credit.
	 */
	private const USGS_CREDIT = 'Map services and data available from <a href="https://www.usgs.gov/">U.S. Geological Survey</a>, National Geospatial Program';

	/**
	 * The presets, in the order the angler sees them.
	 *
	 * @return array<string, Base_Map> The presets, by ID.
	 */
	public static function presets(): array {
		return array(
			self::OPENSTREETMAP => new Base_Map(
				id: self::OPENSTREETMAP,
				name: 'OpenStreetMap',
				url: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
				attribution: self::OPENSTREETMAP_CREDIT,
				max_zoom: 19,
				water: '#aad3df',
			),
			self::OPENTOPOMAP   => new Base_Map(
				id: self::OPENTOPOMAP,
				name: 'OpenTopoMap',
				url: 'https://{s}.tile.opentopomap.org/{z}/{x}/{y}.png',
				attribution: 'Map data: ' . self::OPENSTREETMAP_CREDIT . ', SRTM | Map style: &copy; <a href="https://opentopomap.org">OpenTopoMap</a> (<a href="https://creativecommons.org/licenses/by-sa/3.0/">CC-BY-SA</a>)',
				max_zoom: 17,
				servers: 'abc',
				water: '#a3dde8',
			),
			self::USGS_TOPO     => self::usgs( self::USGS_TOPO, 'USGS Topo', 'USGSTopo', '#cbe7ff' ),
			self::USGS_IMAGERY  => self::usgs( self::USGS_IMAGERY, 'USGS Imagery', 'USGSImageryOnly', null ),
		);
	}

	/**
	 * A preset.
	 *
	 * @param string $id Its ID.
	 * @return Base_Map|null The preset, or null if there's none with that ID.
	 */
	public static function preset( string $id ): ?Base_Map {
		return self::presets()[ $id ] ?? null;
	}

	/**
	 * USGS's rivers and lakes, which Outlined water draws over a base map.
	 */
	public static function outline(): Base_Map {
		return self::usgs( self::OUTLINE, 'USGS rivers and lakes', 'USGSHydroCached', null );
	}

	/**
	 * A custom tile address as a base map. Check the address with is_tile_address() first.
	 *
	 * @param string $url         Its tiles' address.
	 * @param string $attribution Its provider's credit, as HTML (links only).
	 * @param int    $max_zoom    The closest zoom its provider draws, kept between 1 and
	 *                            CLOSEST_ZOOM.
	 */
	public static function custom( string $url, string $attribution, int $max_zoom ): Base_Map {
		return new Base_Map(
			id: self::CUSTOM,
			name: 'Custom',
			url: $url,
			attribution: $attribution,
			max_zoom: max( 1, min( self::CLOSEST_ZOOM, $max_zoom ) ),
			// Leaflet's own, for an address with {s}.
			servers: 'abc',
		);
	}

	/**
	 * Whether an address is one of a tile's: https, with {z}, {x} and {y} in it.
	 *
	 * @param string $address The address.
	 */
	public static function is_tile_address( string $address ): bool {
		return str_starts_with( $address, 'https://' )
			&& str_contains( $address, '{z}' )
			&& str_contains( $address, '{x}' )
			&& str_contains( $address, '{y}' )
			&& ! preg_match( '/[\s"\'<>\\\\]/', $address );
	}

	/**
	 * One of USGS The National Map's tile services, which give the row before the column.
	 *
	 * @param string      $id      Its ID.
	 * @param string      $name    Its name.
	 * @param string      $service The service's name.
	 * @param string|null $water   The one colour it draws water in, if it has one.
	 */
	private static function usgs( string $id, string $name, string $service, ?string $water ): Base_Map {
		return new Base_Map(
			id: $id,
			name: $name,
			url: 'https://basemap.nationalmap.gov/arcgis/rest/services/' . $service . '/MapServer/tile/{z}/{y}/{x}',
			attribution: self::USGS_CREDIT,
			max_zoom: 16,
			water: $water,
			us_only: true,
		);
	}
}
