<?php
/**
 * Catch_Filters_Html class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * The HTML of a Catch list with its filters shown, as on the Catches page (see Catches_Page). Its
 * filters are a real form, its chips and Load more real links, all with the filters in the
 * address (see Catch_Filters), so it works without JavaScript; with it, src/catch-filters.js
 * fetches each new address and swaps the list in.
 */
final class Catch_Filters_Html {

	/**
	 * A Catch list with its filters: the row of filters and the sort, the chips of what's picked,
	 * how many catches match with a link to them on the map, the catches, and Load more.
	 *
	 * @param Filtered_Catches $found   The catches, through the filters.
	 * @param string           $display The block's layout: cards or list.
	 * @param string           $shape   The cards' shape (see Catch_List_Html::CARD_SHAPES).
	 * @param string           $base    The address the filters apply to.
	 * @param string           $map     The Map page's address, or '' for none.
	 */
	public static function html( Filtered_Catches $found, string $display, string $shape, string $base, string $map ): string {
		$filters = $found->filters;

		$html  = self::form( $found, $base );
		$html .= self::chips( $found, $base );

		$html .= '<p class="creel-catch-total">';
		$html .= '<span class="creel-catch-total-count">' . esc_html(
			sprintf(
				/* translators: %s: how many catches. */
				_n( '%s catch', '%s catches', $found->total, 'creel' ),
				number_format_i18n( $found->total )
			)
		) . '</span>';
		if ( '' !== $map ) {
			$html .= ' <a class="creel-catch-map-link" href="' . esc_url( $filters->without_sort_or_pages()->address( $map ) ) . '">' . esc_html__( 'See these on the map →', 'creel' ) . '</a>';
		}
		$html .= '</p>';

		if ( ! $found->catches ) {
			return $html . '<p class="creel-catch-none">' . esc_html__( 'No catches match these filters.', 'creel' ) . '</p>';
		}

		$html .= 'list' === $display ? Catch_List_Html::rows( $found->catches, true ) : Catch_List_Html::cards( $found->catches, $shape, false, true );
		if ( $found->next ) {
			$html .= '<p class="creel-catch-more"><a class="creel-catch-more-link" href="' . esc_url( $filters->next_page()->address( $base ) . '#' . Catch_List_Html::anchor( $found->next ) ) . '">' . esc_html__( 'Load more', 'creel' ) . '</a></p>';
		}

		return $html;
	}

	/**
	 * The filters' form: a dropdown for each filter, the sort, and the button that shows the
	 * catches. On a phone it's a sheet the Filters button opens.
	 *
	 * @param Filtered_Catches $found The catches, through the filters.
	 * @param string           $base  The address the filters apply to.
	 */
	private static function form( Filtered_Catches $found, string $base ): string {
		$filters = $found->filters;
		$picked  = count( $filters->species ) + count( $filters->locations ) + count( $filters->years );
		$sheet   = wp_unique_id( 'creel-catch-filters-' );

		// A form sends its fields in place of its address's query, so a plain address's own query,
		// such as ?post_type=creel_catch, goes in hidden fields.
		$action = strtok( $base, '?' );
		wp_parse_str( (string) wp_parse_url( $base, PHP_URL_QUERY ), $base_fields );

		$html = '<form class="creel-catch-filters" method="get" action="' . esc_url( (string) $action ) . '" aria-label="' . esc_attr__( 'Filters', 'creel' ) . '">';
		foreach ( $base_fields as $name => $value ) {
			if ( is_string( $value ) ) {
				$html .= '<input type="hidden" name="' . esc_attr( (string) $name ) . '" value="' . esc_attr( $value ) . '">';
			}
		}
		$html .= '<a class="creel-catch-filters-open" href="#' . esc_attr( $sheet ) . '" aria-controls="' . esc_attr( $sheet ) . '">' . esc_html__( 'Filters', 'creel' ) . self::picked_badge( $picked ) . '</a>';
		$html .= '<div class="creel-catch-filters-sheet" id="' . esc_attr( $sheet ) . '">';
		$html .= '<div class="creel-catch-filters-head">';
		$html .= '<span class="creel-catch-filters-title">' . esc_html__( 'Filters', 'creel' ) . '</span>';
		$html .= '<a class="creel-catch-filters-close" href="#">' . esc_html__( 'Close', 'creel' ) . '</a>';
		$html .= '</div>';

		$html .= '<div class="creel-catch-filters-row">';
		$html .= self::dropdown( 'species', __( 'Species', 'creel' ), array_map( static fn( array $choice ): array => array( $choice['name'], $choice['count'] ), $found->species ), $filters->species );
		$html .= self::dropdown( 'location', __( 'Location', 'creel' ), array_map( static fn( array $choice ): array => array( $choice['name'], $choice['count'] ), $found->locations ), $filters->locations );
		$html .= self::dropdown(
			'year',
			__( 'Year', 'creel' ),
			array_combine(
				array_map( 'strval', array_keys( $found->years ) ),
				array_map( static fn( int $year, int $count ): array => array( (string) $year, $count ), array_keys( $found->years ), $found->years )
			),
			$filters->years
		);
		$html .= '<label class="creel-catch-sort"><span class="creel-catch-sort-label">' . esc_html__( 'Sort', 'creel' ) . '</span>';
		$html .= '<select name="sort">';
		foreach ( self::sort_labels() as $sort => $label ) {
			$html .= '<option value="' . esc_attr( $sort ) . '"' . selected( $filters->sort, $sort, false ) . '>' . esc_html( $label ) . '</option>';
		}
		$html .= '</select></label>';
		$html .= '</div>';

		// With JavaScript, each change shows its catches at once, and the button only closes the
		// phone's sheet, so it can say how many it shows.
		$html .= '<button type="submit" class="creel-catch-filters-show">';
		$html .= '<span class="creel-when-scripted">' . esc_html(
			sprintf(
				/* translators: %s: how many catches. */
				_n( 'Show %s catch', 'Show %s catches', $found->total, 'creel' ),
				number_format_i18n( $found->total )
			)
		) . '</span>';
		$html .= '<span class="creel-when-unscripted">' . esc_html__( 'Show catches', 'creel' ) . '</span>';
		$html .= '</button>';
		$html .= '</div>';

		return $html . '</form>';
	}

	/**
	 * One filter's dropdown: a box for each value, with how many published catches have it.
	 *
	 * @param string                                  $name    The filter's field name.
	 * @param string                                  $label   Its label.
	 * @param array<string, array{0: string, 1: int}> $choices Its values, each with its label and count.
	 * @param array<int, string|int>                  $picked  The values picked.
	 * @return string The dropdown, or '' if it has no values.
	 */
	private static function dropdown( string $name, string $label, array $choices, array $picked ): string {
		if ( ! $choices ) {
			return '';
		}
		$picked = array_map( 'strval', $picked );

		$html  = '<details class="creel-catch-filter creel-catch-filter-' . esc_attr( $name ) . '">';
		$html .= '<summary>' . esc_html( $label ) . self::picked_badge( count( $picked ) ) . '</summary>';
		$html .= '<fieldset class="creel-catch-filter-choices">';
		$html .= '<legend class="screen-reader-text">' . esc_html( $label ) . '</legend>';
		foreach ( $choices as $value => list( $choice, $count ) ) {
			$html .= '<label class="creel-catch-filter-choice">';
			$html .= '<input type="checkbox" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '"' . checked( in_array( (string) $value, $picked, true ), true, false ) . '>';
			$html .= '<span class="creel-catch-filter-name">' . esc_html( $choice ) . '</span>';
			$html .= ' <span class="creel-catch-filter-count">' . esc_html( number_format_i18n( $count ) ) . '</span>';
			$html .= '</label>';
		}
		$html .= '</fieldset>';

		return $html . '</details>';
	}

	/**
	 * How many values are picked, beside a filter's name.
	 *
	 * @param int $count How many.
	 * @return string The count, or '' for none.
	 */
	private static function picked_badge( int $count ): string {
		if ( ! $count ) {
			return '';
		}

		return ' <span class="creel-catch-filter-picked"><span class="screen-reader-text">' . esc_html__( 'picked:', 'creel' ) . ' </span>' . esc_html( number_format_i18n( $count ) ) . '</span>';
	}

	/**
	 * The chips of what's picked, each a link to the catches without it, and Clear all.
	 *
	 * @param Filtered_Catches $found The catches, through the filters.
	 * @param string           $base  The address the filters apply to.
	 * @return string The chips, or '' if nothing's picked.
	 */
	private static function chips( Filtered_Catches $found, string $base ): string {
		$filters = $found->filters;
		if ( ! $filters->is_filtered() ) {
			return '';
		}

		$chips = array();
		foreach ( $filters->species as $slug ) {
			$chips[] = array( 'species', $slug, $found->species[ $slug ]['name'] ?? $slug );
		}
		foreach ( $filters->locations as $slug ) {
			$chips[] = array( 'location', $slug, $found->locations[ $slug ]['name'] ?? $slug );
		}
		foreach ( $filters->years as $year ) {
			$chips[] = array( 'year', (string) $year, (string) $year );
		}

		$html = '<p class="creel-catch-chips">';
		foreach ( $chips as list( $filter, $value, $label ) ) {
			$html .= '<a class="creel-catch-chip" href="' . esc_url( $filters->without( $filter, $value )->address( $base ) ) . '" aria-label="' . esc_attr(
				sprintf(
					/* translators: %s: a filter's value, such as Walleye or 2025. */
					__( 'Remove filter: %s', 'creel' ),
					$label
				)
			) . '">' . esc_html( $label ) . '<span class="creel-catch-chip-remove" aria-hidden="true">×</span></a>';
		}
		$html .= '<a class="creel-catch-chips-clear" href="' . esc_url( $filters->cleared()->address( $base ) ) . '">' . esc_html__( 'Clear all', 'creel' ) . '</a>';

		return $html . '</p>';
	}

	/**
	 * The sorts' labels, by sort (see Catch_Filters::SORTS).
	 *
	 * @return array<string, string>
	 */
	private static function sort_labels(): array {
		return array(
			'newest'   => __( 'Newest first', 'creel' ),
			'oldest'   => __( 'Oldest first', 'creel' ),
			'heaviest' => __( 'Heaviest', 'creel' ),
			'longest'  => __( 'Longest', 'creel' ),
		);
	}
}
