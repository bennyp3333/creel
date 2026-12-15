<?php
/**
 * Map_Settings class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * The site's map settings, as Settings › creel › Maps holds them: its base map, colours, water,
 * visitors' switch and legend. Each Map block can pick its own base map, colours and water (see
 * Map_Look).
 */
final class Map_Settings {

	/**
	 * Holds the site's map settings. from() reads them from the option.
	 *
	 * @param string        $base_map        The base map's ID: one of Base_Maps' presets, or
	 *                                       Base_Maps::CUSTOM when $custom is set.
	 * @param Base_Map|null $custom          The custom tile address saved, or null for none.
	 * @param string        $colours         One of Base_Map_Filters::COLOURS.
	 * @param string        $water           One of Map_Look::WATERS.
	 * @param string        $second_base_map The visitors' switch's base map, the same kind of ID
	 *                                       as $base_map, or '' for no switch.
	 * @param bool          $legend          Whether overview maps show their legend.
	 * @param string        $legend_text     The legend's wording, with {size} for the cell size, or
	 *                                       '' for creel's own.
	 */
	public function __construct(
		public readonly string $base_map = Base_Maps::DEFAULT,
		public readonly ?Base_Map $custom = null,
		public readonly string $colours = Base_Map_Filters::FULL_COLOUR,
		public readonly string $water = Map_Look::AS_DRAWN,
		public readonly string $second_base_map = '',
		public readonly bool $legend = true,
		public readonly string $legend_text = '',
	) {}

	/**
	 * The map settings some saved settings hold, with a fresh install's for any they lack or creel
	 * doesn't accept.
	 *
	 * @param array<string, mixed> $saved The settings, as the option holds them.
	 */
	public static function from( array $saved ): self {
		$url    = $saved['custom_tile_url'] ?? '';
		$custom = is_string( $url ) && Base_Maps::is_tile_address( $url )
			? Base_Maps::custom( $url, is_string( $saved['custom_attribution'] ?? null ) ? $saved['custom_attribution'] : '', is_int( $saved['custom_max_zoom'] ?? null ) ? $saved['custom_max_zoom'] : Base_Maps::CUSTOM_ZOOM )
			: null;
		$known  = static fn( mixed $id ): bool => is_string( $id ) && ( null !== Base_Maps::preset( $id ) || ( Base_Maps::CUSTOM === $id && $custom ) );

		return new self(
			base_map: $known( $saved['base_map'] ?? null ) ? $saved['base_map'] : Base_Maps::DEFAULT,
			custom: $custom,
			colours: in_array( $saved['map_colours'] ?? null, Base_Map_Filters::COLOURS, true ) ? $saved['map_colours'] : Base_Map_Filters::FULL_COLOUR,
			water: in_array( $saved['map_water'] ?? null, Map_Look::WATERS, true ) ? $saved['map_water'] : Map_Look::AS_DRAWN,
			second_base_map: $known( $saved['second_base_map'] ?? null ) ? $saved['second_base_map'] : '',
			legend: false !== ( $saved['map_legend'] ?? true ),
			legend_text: is_string( $saved['map_legend_text'] ?? null ) ? $saved['map_legend_text'] : '',
		);
	}

	/**
	 * The site's base map.
	 */
	public function base(): Base_Map {
		return $this->map( $this->base_map ) ?? Base_Maps::preset( Base_Maps::DEFAULT );
	}

	/**
	 * The visitors' switch's base map, or null when there's no switch.
	 */
	public function second(): ?Base_Map {
		return $this->map( $this->second_base_map );
	}

	/**
	 * A base map by its ID: a preset, or the custom tile address once saved.
	 *
	 * @param string $id Its ID.
	 * @return Base_Map|null The base map, or null if there's none with that ID.
	 */
	public function map( string $id ): ?Base_Map {
		return Base_Maps::CUSTOM === $id ? $this->custom : Base_Maps::preset( $id );
	}
}
