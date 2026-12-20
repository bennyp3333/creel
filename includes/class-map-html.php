<?php
/**
 * Map_Html class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * The Map block's HTML around the map its script draws: its size, and an overview map's legend
 * behind its (i) button.
 * In a feed or a REST answer, where no script draws it, it's a link instead.
 */
final class Map_Html {

	/**
	 * A map as a feed or a REST answer gives it (see Output_Context::is_feed_or_rest()): a link to
	 * see it in the post it's in, as a reader there gets no script to draw it.
	 *
	 * @param int $post_id The post the map is in, or 0 for the one being shown.
	 * @return string The link's HTML, or '' with no post.
	 */
	public static function link( int $post_id ): string {
		$address = (string) get_permalink( $post_id );
		if ( '' === $address ) {
			return '';
		}

		return '<p class="creel-map-link"><a href="' . esc_url( $address ) . '">' . esc_html__( 'See the map →', 'creel' ) . '</a></p>';
	}

	/**
	 * The classes and style that size a map as its block's settings say: the height of the screen,
	 * or so many pixels.
	 *
	 * @param array<string, mixed> $attributes The block's settings.
	 * @return string The attributes, escaped, starting with a space.
	 */
	public static function size( array $attributes ): string {
		$height = self::height( $attributes );

		return null === $height ? ' class="creel-map is-full-screen"' : ' class="creel-map" style="height: ' . $height . 'px"';
	}

	/**
	 * A map's height as its block's settings say (block.json's minimum and default kept for content
	 * saved without them), or null when it fills the screen.
	 *
	 * @param array<string, mixed> $attributes The block's settings.
	 * @return int|null The height, in pixels.
	 */
	public static function height( array $attributes ): ?int {
		return empty( $attributes['fillScreen'] ) ? max( 120, (int) ( $attributes['height'] ?? 360 ) ) : null;
	}

	/**
	 * Gives the Map block's sidebar what it offers (src/map-block.js): the base maps, with whether
	 * creel knows each one's water colour and whether it covers only the United States, and the
	 * site's own choices, which "Site default" names.
	 * Loads the shared map code's style beside the editor too, for its "Choose starting view"
	 * pop-up. Hooked to enqueue_block_editor_assets.
	 */
	public static function enqueue_editor_assets(): void {
		$maps      = Settings::maps();
		$base_maps = array_map(
			static fn( Base_Map $map ): array => array(
				'id'     => $map->id,
				'name'   => $map->name,
				'water'  => null !== $map->water,
				'usOnly' => $map->us_only,
			),
			array_values( Base_Maps::presets() )
		);
		if ( $maps->custom ) {
			$base_maps[] = array(
				'id'     => Base_Maps::CUSTOM,
				'name'   => __( 'Custom tile address', 'creel' ),
				'water'  => false,
				'usOnly' => false,
			);
		}
		$site = array(
			'baseMap' => $maps->base_map,
			'colours' => $maps->colours,
			'water'   => $maps->water,
		);

		$choices = wp_json_encode(
			array(
				'baseMaps' => $base_maps,
				'site'     => $site,
			)
		);
		wp_add_inline_script( Assets::MAP_BLOCK, 'window.creelMapBlock = ' . $choices . ';', 'before' );
		wp_enqueue_style( Assets::MAP_BLOCK );
	}

	/**
	 * An overview map's legend, as Settings › creel › Maps says: the shading from fewer catches to
	 * more, and what a square is, in the angler's wording or creel's own, behind its (i) button
	 * (see legend_box()); or nothing, turned off.
	 *
	 * @param string                                 $size    The map's cell size: one of
	 *                                                        Privacy_Rules::CELL_SIZES.
	 * @param array<int, array{0: float, 1: string}> $shading The map's shading, as Map_Look holds it.
	 * @return string The legend's HTML, or '' for none.
	 */
	public static function legend( string $size, array $shading ): string {
		$maps = Settings::maps();
		if ( ! $maps->legend ) {
			return '';
		}

		return self::legend_box(
			'<span class="creel-map-legend-scale">' . esc_html__( 'Fewer', 'creel' ) . ' <span class="creel-map-legend-ramp" style="' . esc_attr( 'background: ' . self::ramp( $shading ) ) . '" aria-hidden="true"></span> ' . esc_html__( 'More', 'creel' ) . '</span>'
			. ' <span aria-hidden="true">·</span> '
			. esc_html( str_replace( '{size}', Settings::cell_size_label( $size ), '' !== $maps->legend_text ? $maps->legend_text : self::own_legend_sentence() ) )
		);
	}

	/**
	 * A legend's box, in its map's bottom-left corner: an (i) button that opens what the legend
	 * says beside it, and closes it again (src/map/legend.js). It's closed at first. Without
	 * JavaScript it's open, with no button (blocks/map/style.css).
	 *
	 * @param string $says What the legend says, as escaped HTML: '' for the Settings › creel
	 *                     preview's, which its script fills in.
	 * @return string The box's HTML.
	 */
	public static function legend_box( string $says ): string {
		$words_id = wp_unique_id( 'creel-map-legend-' );

		return '<div class="creel-map-legend">'
			. '<button type="button" class="creel-map-legend-button" aria-expanded="false" aria-controls="' . esc_attr( $words_id ) . '" aria-label="' . esc_attr__( 'Map legend', 'creel' ) . '">'
			. '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="9.25"/><path d="M12 11v6"/><circle cx="12" cy="7.75" r="1.1" fill="currentColor" stroke="none"/></svg>'
			. '</button>'
			. '<p class="creel-map-legend-text" id="' . esc_attr( $words_id ) . '" hidden>' . $says . '</p>'
			. '</div>';
	}

	/**
	 * creel's own wording of the legend's sentence, with {size} for the cell size.
	 */
	public static function own_legend_sentence(): string {
		/* translators: Keep {size} as it is: it stands for a cell size, such as about 1 km. */
		return __( 'Each square is {size}. Catches are never shown at their exact spot.', 'creel' );
	}

	/**
	 * Shading as a CSS gradient, from left to right.
	 *
	 * @param array<int, array{0: float, 1: string}> $shading The shading's stops, as Map_Look holds them.
	 */
	public static function ramp( array $shading ): string {
		return 'linear-gradient(90deg, ' . implode( ', ', array_map( static fn( array $stop ): string => $stop[1] . ' ' . round( $stop[0] * 100, 2 ) . '%', $shading ) ) . ')';
	}
}
