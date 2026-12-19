<?php
/**
 * Map_Look class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * How one map looks: the site's map settings (Map_Settings), with its Map block's own choices over
 * them. A block can pick its own base map, colours and water, or keep the site's ("Site default",
 * saved as ''). It also sets its shading, starting view, filter panel, buttons and zooming.
 *
 * A map that fills the screen, as on the Map page, zooms with the mouse wheel and has no
 * full-screen button; any other has the button, and its wheel scrolls the page. Either fits all
 * its catches, with zoom buttons, unless its block says otherwise.
 *
 * The shared map code draws a map from to_script(), and Map_Picture its still picture in the editors.
 */
final class Map_Look {

	/**
	 * Water as the base map draws it: the default.
	 */
	public const AS_DRAWN = 'as-drawn';

	/**
	 * Water turned Bolder blue, on base maps whose water colour creel knows (Base_Map_Filters).
	 */
	public const BOLDER = 'bolder';

	/**
	 * Water outlined with USGS's rivers and lakes, over any base map (Base_Maps::outline()).
	 */
	public const OUTLINED = 'outlined';

	/**
	 * The ways water is drawn, the default first.
	 */
	public const WATERS = array( self::AS_DRAWN, self::BOLDER, self::OUTLINED );

	/**
	 * A filter panel shown over the map: the default.
	 */
	public const FILTERS_OPEN = 'open';

	/**
	 * A filter panel behind a Filters button.
	 */
	public const FILTERS_BUTTON = 'button';

	/**
	 * No filter panel.
	 */
	public const NO_FILTERS = 'none';

	/**
	 * The Classic shading, from the fewest catches to the most, as stops.
	 */
	private const CLASSIC = array(
		array( 0.0, '#3b4cc0' ),
		array( 0.35, '#22b8cf' ),
		array( 0.55, '#7bd34f' ),
		array( 0.75, '#ffd23f' ),
		array( 1.0, '#e4261b' ),
	);

	/**
	 * A custom shading's colour until the angler picks one (block.json's).
	 */
	private const SHADING_COLOUR = '#2a7de1';

	/**
	 * How strong shading is until the angler says, in percent (block.json's).
	 */
	private const STRENGTH = 85;

	/**
	 * The weakest shading may be, in percent.
	 */
	private const WEAKEST = 40;

	/**
	 * The strongest shading may be, in percent.
	 */
	private const STRONGEST = 100;

	/**
	 * The closest zoom a chosen view may have.
	 */
	private const CLOSEST_VIEW = 19;

	/**
	 * Holds a map's look. of() works it out.
	 *
	 * @param Base_Map                                                 $base               Its base map.
	 * @param Base_Map|null                                            $second             The visitors' switch's base map, or null for none.
	 * @param string                                                   $colours            One of Base_Map_Filters::COLOURS.
	 * @param string                                                   $water              One of WATERS.
	 * @param array<int, array{0: float, 1: string}>                   $shading            Its shading's stops, from the fewest
	 *                                                                                     catches to the most: where (0 to 1) and
	 *                                                                                     what colour.
	 * @param float                                                    $strength           How strong its shading is, from 0.4 to 1.
	 * @param bool                                                     $zoom_buttons       Whether it has zoom buttons.
	 * @param bool                                                     $wheel_zoom         Whether the mouse wheel zooms it, or scrolls
	 *                                                                                     the page unless Ctrl is held.
	 * @param bool                                                     $full_screen_button Whether it has a full-screen button.
	 * @param array{latitude: float, longitude: float, zoom: int}|null $view               The view it starts at, or null to fit
	 *                                                                                        all its catches.
	 * @param string                                                   $filters            Its filter panel, where it has one:
	 *                                                                                     FILTERS_OPEN, FILTERS_BUTTON or NO_FILTERS.
	 */
	public function __construct(
		public readonly Base_Map $base,
		public readonly ?Base_Map $second,
		public readonly string $colours,
		public readonly string $water,
		public readonly array $shading,
		public readonly float $strength,
		public readonly bool $zoom_buttons,
		public readonly bool $wheel_zoom,
		public readonly bool $full_screen_button,
		public readonly ?array $view,
		public readonly string $filters,
	) {}

	/**
	 * A map's look: the site's settings, with its block's choices over them.
	 *
	 * @param Map_Settings         $site       The site's map settings.
	 * @param array<string, mixed> $attributes The Map block's settings. Content saved before a
	 *                                         setting existed lacks it.
	 */
	public static function of( Map_Settings $site, array $attributes ): self {
		$base     = $site->map( is_string( $attributes['baseMap'] ?? null ) ? $attributes['baseMap'] : '' ) ?? $site->base();
		$second   = $site->second();
		$fills    = ! empty( $attributes['fillScreen'] );
		$chosen   = 'chosen' === ( $attributes['startingView'] ?? 'fit' );
		$water    = self::picked( $attributes['water'] ?? null, self::WATERS, $site->water );
		$shading  = 'custom' === ( $attributes['shading'] ?? 'classic' ) ? self::ramp( $attributes['shadingColour'] ?? null ) : self::CLASSIC;
		$strength = is_int( $attributes['shadingStrength'] ?? null ) ? $attributes['shadingStrength'] : self::STRENGTH;
		if ( self::BOLDER === $water && null === $base->water ) {
			// Bolder blue needs the base map's water colour.
			$water = self::AS_DRAWN;
		}

		return new self(
			base: $base,
			second: $second && $second->id !== $base->id ? $second : null,
			colours: self::picked( $attributes['colours'] ?? null, Base_Map_Filters::COLOURS, $site->colours ),
			water: $water,
			shading: $shading,
			strength: max( self::WEAKEST, min( self::STRONGEST, $strength ) ) / 100,
			zoom_buttons: false !== ( $attributes['zoomButtons'] ?? true ),
			wheel_zoom: is_bool( $attributes['wheelZoom'] ?? null ) ? $attributes['wheelZoom'] : $fills,
			full_screen_button: is_bool( $attributes['fullScreenButton'] ?? null ) ? $attributes['fullScreenButton'] : ! $fills,
			view: $chosen ? self::view( $attributes['chosenView'] ?? null ) : null,
			filters: self::picked( $attributes['filters'] ?? null, array( self::FILTERS_OPEN, self::FILTERS_BUTTON, self::NO_FILTERS ), self::FILTERS_OPEN ),
		);
	}

	/**
	 * The look of a map in wp-admin where the angler places a catch's pin, such as the catch
	 * editor's and photo import's Fill in: the site's base map, colours and water, with zoom buttons. The
	 * mouse wheel scrolls the screen unless Ctrl is held, and there's no full-screen button.
	 *
	 * @param Map_Settings $site The site's map settings.
	 */
	public static function pin_map( Map_Settings $site ): self {
		return self::of(
			$site,
			array(
				'wheelZoom'        => false,
				'fullScreenButton' => false,
			)
		);
	}

	/**
	 * The look of the private map (Catches › Private map): the site's base map, colours, water and
	 * visitors' switch, as it has no settings of its own, fitting every catch. It fills the screen
	 * below wp-admin's bar, so the mouse wheel zooms it, and its full-screen button fills the rest.
	 *
	 * @param Map_Settings $site The site's map settings.
	 */
	public static function private_map( Map_Settings $site ): self {
		return self::of(
			$site,
			array(
				'wheelZoom'        => true,
				'fullScreenButton' => true,
			)
		);
	}

	/**
	 * The look as the shared map code takes it (src/map/look.js): each base map with the CSS
	 * filter over it, the Bolder blue filters those name, the outline of water, if any, and the rest.
	 *
	 * @return array<string, mixed>
	 */
	public function to_script(): array {
		$water_filters = array();
		$layer         = function ( Base_Map $map ) use ( &$water_filters ): array {
			$filter = $this->filter_of( $map );
			if ( $filter['id'] ) {
				$water_filters[ $filter['id'] ] = $filter['svg'];
			}

			return $map->to_script() + array( 'filter' => $filter['css'] );
		};

		return array(
			'base'         => $layer( $this->base ),
			'second'       => $this->second ? $layer( $this->second ) : null,
			'outline'      => self::OUTLINED === $this->water ? Base_Maps::outline()->to_script() : null,
			'waterFilters' => $water_filters,
			'shading'      => $this->shading,
			'strength'     => $this->strength,
			'zoomButtons'  => $this->zoom_buttons,
			'wheelZoom'    => $this->wheel_zoom,
			'fullScreen'   => $this->full_screen_button,
			'view'         => $this->view,
		);
	}

	/**
	 * The filter over a base map in this look: Bolder blue's, where the look has it and the base
	 * map has a water colour, or else its colours'.
	 *
	 * @param Base_Map $map The base map: the look's own, or its visitors' switch's.
	 * @return array{css: string, id: string, svg: string} The CSS filter; and Bolder blue's SVG
	 *                                                     filter, which it names, and its id, or ''.
	 */
	public function filter_of( Base_Map $map ): array {
		if ( self::BOLDER !== $this->water || null === $map->water ) {
			return array(
				'css' => Base_Map_Filters::colours_css( $this->colours ),
				'id'  => '',
				'svg' => '',
			);
		}

		$id = Base_Map_Filters::water_id( $map->water, $this->colours );
		return array(
			'css' => 'url(#' . $id . ')',
			'id'  => $id,
			'svg' => Base_Map_Filters::water_svg( $map->water, $this->colours ),
		);
	}

	/**
	 * A choice, if it's one creel knows, or else the default.
	 *
	 * @param mixed              $choice  The choice, '' for the default.
	 * @param array<int, string> $choices The choices creel knows.
	 * @param string             $fallback The default.
	 */
	private static function picked( mixed $choice, array $choices, string $fallback ): string {
		return in_array( $choice, $choices, true ) ? $choice : $fallback;
	}

	/**
	 * A custom colour as shading: pale with the fewest catches, the colour in the middle, and deep
	 * with the most.
	 *
	 * @param mixed $colour The colour, such as #2a7de1.
	 * @return array<int, array{0: float, 1: string}> The stops.
	 */
	private static function ramp( mixed $colour ): array {
		$colour = is_string( $colour ) && preg_match( '/^#[0-9a-f]{6}$/i', $colour ) ? strtolower( $colour ) : self::SHADING_COLOUR;
		$levels = array_map( 'hexdec', str_split( substr( $colour, 1 ), 2 ) );
		$mix    = static fn( int $towards, float $share ): string => '#' . implode(
			'',
			array_map( static fn( int $level ): string => sprintf( '%02x', (int) round( $level + ( $towards - $level ) * $share ) ), $levels )
		);

		return array(
			array( 0.0, $mix( 255, 0.75 ) ),
			array( 0.5, $colour ),
			array( 1.0, $mix( 0, 0.5 ) ),
		);
	}

	/**
	 * A chosen view, if it's a place on the map.
	 *
	 * @param mixed $view The view, as the block saved it.
	 * @return array{latitude: float, longitude: float, zoom: int}|null The view, or null.
	 */
	private static function view( mixed $view ): ?array {
		$latitude  = $view['latitude'] ?? null;
		$longitude = $view['longitude'] ?? null;
		$zoom      = $view['zoom'] ?? null;
		if ( ! is_numeric( $latitude ) || ! is_numeric( $longitude ) || ! is_int( $zoom ) || abs( (float) $latitude ) > 85 || abs( (float) $longitude ) > 180 || $zoom < 0 || $zoom > self::CLOSEST_VIEW ) {
			return null;
		}

		return array(
			'latitude'  => (float) $latitude,
			'longitude' => (float) $longitude,
			'zoom'      => $zoom,
		);
	}
}
