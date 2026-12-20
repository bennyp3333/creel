<?php
/**
 * Stats_Html class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * What the Stats and Species details blocks share: a species' best fish, as each shows it.
 */
final class Stats_Html {

	/**
	 * A best fish, as HTML: its size as its card shows it, linking to its catch, or "Not
	 * measured" for a hand-picked fish never measured. With none, a dash, which screen readers
	 * hear as words. Its link takes the creel-best-fish class, for each block to style.
	 *
	 * @param array|null $best The fish, as Public_Stats gives catches, or null for none.
	 */
	public static function best( ?array $best ): string {
		if ( null === $best ) {
			return '<span class="creel-no-best"><span aria-hidden="true">—</span><span class="screen-reader-text">' . esc_html__( 'None weighed or measured', 'creel' ) . '</span></span>';
		}
		$size = Units::size_html( $best['length_cm'], $best['estimated_length_cm'], $best['weight_kg'], $best['estimated_weight_kg'], Settings::units() );

		return '<a class="creel-best-fish" href="' . esc_url( (string) get_permalink( $best['id'] ) ) . '">'
			. ( '' === $size ? '<span class="creel-not-measured">' . esc_html__( 'Not measured', 'creel' ) . '</span>' : $size )
			. '</a>';
	}
}
