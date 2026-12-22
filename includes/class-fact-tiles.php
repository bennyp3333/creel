<?php
/**
 * Fact_Tiles class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * A fact card's tiles (decided in #177), such as Catch facts': each fact a tile, its icon beside its
 * label over its value, in two bands across the card. A missing fact leaves no tile, and three facts
 * or fewer share one band, in the same order. Each tile is a group of the card's description list,
 * its term the icon and label, its description the value.
 *
 * Each tile says how many share its band (creel-band-of-N), which is all blocks/look.css needs to
 * share a band's width among them and lay them out under 30rem. Each value stays on one line: the
 * tiles bring their script (Assets::FACT_TILES) to the site, which shrinks a long one, then cuts it.
 */
final class Fact_Tiles {

	/** The most facts that share one band, rather than splitting into two. */
	private const MOST_IN_ONE_BAND = 3;

	/**
	 * The tiles of two bands of facts, as the groups of a description list.
	 *
	 * @param array<int, array{0: string, 1: string, 2: string}> $first_band  The first band's facts,
	 *                                                                         in order: each its
	 *                                                                         icon's name, its label
	 *                                                                         and its value as
	 *                                                                         escaped HTML.
	 * @param array<int, array{0: string, 1: string, 2: string}> $second_band The second band's.
	 * @return string The tiles' HTML.
	 */
	public static function html( array $first_band, array $second_band ): string {
		$bands = count( $first_band ) + count( $second_band ) <= self::MOST_IN_ONE_BAND
			? array( array_merge( $first_band, $second_band ) )
			: array( $first_band, $second_band );

		if ( ! Output_Context::is_editor_preview() ) {
			wp_enqueue_script( Assets::FACT_TILES );
		}

		$html = '';
		foreach ( array_filter( $bands ) as $band ) {
			foreach ( $band as list( $icon, $label, $value ) ) {
				$html .= '<div class="creel-fact creel-band-of-' . count( $band ) . '">'
					. '<dt>' . Icons::svg( $icon ) . '<span>' . esc_html( $label ) . '</span></dt>'
					. '<dd>' . $value . '</dd>'
					. '</div>';
			}
		}

		return $html;
	}

	/**
	 * A record's location as a fact's value: its name, linked to its page. A draft's preview names
	 * a location that has no page yet, so there it's the name alone.
	 *
	 * @param \WP_Term $location The location, one the public may see.
	 * @return string The value, as escaped HTML.
	 */
	public static function location( \WP_Term $location ): string {
		return Public_View::location( $location->term_id )
			? '<a href="' . esc_url( get_term_link( $location ) ) . '">' . esc_html( $location->name ) . '</a>'
			: esc_html( $location->name );
	}
}
