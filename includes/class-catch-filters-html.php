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
 * The HTML of a Catch list with its filters shown, as on the Catches page (see Catches_Page), and
 * of a map of every catch's filters, as on the Map page. Its filters are a real form, its chips and
 * Load more real links, all with the filters in the address (see Catch_Filters), so it works
 * without JavaScript; with it, src/catch-filters.js fetches each new address and swaps the list,
 * or the map's data, in. The angler chooses which filters it offers (Settings::filters_offered()).
 */
final class Catch_Filters_Html {

	/**
	 * A Catch list with its filters: the row of filters and the sort, the chips of what's picked,
	 * how many catches match with a link to them on the map, the catches, and Load more.
	 *
	 * @param Filtered_Catches     $found      The catches, through the filters.
	 * @param array<string, mixed> $attributes The Catch list block's attributes, which say how it
	 *                                         draws the catches (see Catch_List_Html::html()).
	 * @param string               $base       The address the filters apply to.
	 * @param string               $map        The Map page's address, or '' for none.
	 */
	public static function html( Filtered_Catches $found, array $attributes, string $base, string $map ): string {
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
			$html .= ' ' . Look::chip( $filters->for_map()->address( $map ), __( 'See these on the map', 'creel' ), 'pin', 'creel-catch-map-link' );
		}
		$html .= '</p>';

		if ( ! $found->catches ) {
			return $html . '<p class="creel-catch-none">' . esc_html__( 'No catches match these filters.', 'creel' ) . '</p>';
		}

		$html .= Catch_List_Html::html( $found->catches, $attributes, anchored: true );
		if ( $found->next ) {
			$html .= '<p class="creel-catch-more">' . Look::chip( $filters->next_page()->address( $base ) . '#' . Catch_List_Html::anchor( $found->next ), __( 'Load more', 'creel' ), class_name: 'creel-catch-more-link' ) . '</p>';
		}

		return $html;
	}

	/**
	 * A map of every catch's filters, over the map's top-left corner: a dropdown for each filter
	 * offered, a chip for each value a link picked in a filter switched off, how many of the
	 * catches they pick are on the map and how many aren't, and a link listing them on the Catches
	 * page. Hide puts them behind a Filters button, which on a phone opens them as a sheet.
	 *
	 * @param Filtered_Catches $found   The catches, through the filters.
	 * @param int              $on_map  How many of them are on the map.
	 * @param string           $base    The address the filters apply to: the map's page's.
	 * @param string           $listing The Catches page's address listing them, or '' for none.
	 */
	public static function map_html( Filtered_Catches $found, int $on_map, string $base, string $listing ): string {
		$not_on_map = $found->total - $on_map;
		$count      = sprintf(
			/* translators: %s: how many catches. */
			_n( '%s catch on the map', '%s catches on the map', $on_map, 'creel' ),
			number_format_i18n( $on_map )
		);
		if ( $not_on_map > 0 ) {
			$count .= ' · ' . sprintf(
				/* translators: %s: how many of the catches the map's filters pick aren't on the map, as they don't show where they were made. */
				_n( '%s isn\'t', '%s aren\'t', $not_on_map, 'creel' ),
				number_format_i18n( $not_on_map )
			);
		}

		$html  = self::form_start( $found, $base, __( 'Filter the map', 'creel' ), __( 'Hide', 'creel' ) );
		$html .= '<div class="creel-catch-filters-row">' . self::dropdowns( $found ) . '</div>';
		$html .= self::chips( $found, $base, in_map_box: true );
		$html .= '<p class="creel-catch-total"><span class="creel-catch-total-count">' . esc_html( $count ) . '</span>';
		if ( '' !== $listing ) {
			$html .= ' ' . Look::chip( $listing, __( 'List them', 'creel' ), 'fish', 'creel-map-list-link' );
		}
		$html .= '</p>';

		return $html . self::form_end( $on_map );
	}

	/**
	 * The filters' form: a dropdown for each filter offered, the sort, which always shows, and the
	 * button that shows the catches. On a phone it's a sheet the Filters button opens.
	 *
	 * @param Filtered_Catches $found The catches, through the filters.
	 * @param string           $base  The address the filters apply to.
	 */
	private static function form( Filtered_Catches $found, string $base ): string {
		$filters = $found->filters;

		$html  = self::form_start( $found, $base, __( 'Filters', 'creel' ), __( 'Close', 'creel' ) );
		$html .= '<div class="creel-catch-filters-row">';
		$html .= self::dropdowns( $found );
		// A map square has no dropdown: its chip takes it away, and the form keeps it till then.
		if ( $filters->square ) {
			$html .= self::hidden_field( 'square', $filters->square->id() );
		}
		$html .= '<label class="creel-catch-sort"><span class="creel-catch-sort-label">' . esc_html__( 'Sort', 'creel' ) . '</span>';
		$html .= '<select name="sort">';
		foreach ( self::sort_labels() as $sort => $label ) {
			$html .= '<option value="' . esc_attr( $sort ) . '"' . selected( $filters->sort, $sort, false ) . '>' . esc_html( $label ) . '</option>';
		}
		$html .= '</select></label>';
		$html .= '</div>';

		return $html . self::form_end( $found->total );
	}

	/**
	 * The start of a filters' form, up to its filters: the form, with its address's own query in
	 * hidden fields; the Filters button, which on a phone opens the filters as a sheet; and the
	 * sheet's heading.
	 *
	 * @param Filtered_Catches $found The catches, through the filters.
	 * @param string           $base  The address the filters apply to.
	 * @param string           $title The sheet's heading.
	 * @param string           $close The label of the link that closes it.
	 */
	private static function form_start( Filtered_Catches $found, string $base, string $title, string $close ): string {
		$filters = $found->filters;
		$picked  = count( $filters->species ) + count( $filters->locations ) + count( $filters->years ) + count( $filters->months ) + count( $filters->sun_stages ) + count( $filters->moon_phases ) + ( $filters->square ? 1 : 0 );
		$sheet   = wp_unique_id( 'creel-catch-filters-' );

		$html  = self::form_tag_to( $base, 'creel-catch-filters', __( 'Filters', 'creel' ) );
		$html .= '<a class="creel-catch-filters-open" href="#' . esc_attr( $sheet ) . '" aria-controls="' . esc_attr( $sheet ) . '">' . esc_html__( 'Filters', 'creel' ) . self::picked_badge( $picked ) . '</a>';
		$html .= '<div class="creel-catch-filters-sheet" id="' . esc_attr( $sheet ) . '">';
		$html .= '<div class="creel-catch-filters-head">';
		$html .= '<span class="creel-catch-filters-title">' . esc_html( $title ) . '</span>';
		$html .= '<a class="creel-catch-filters-close" href="#">' . esc_html( $close ) . '</a>';

		return $html . '</div>';
	}

	/**
	 * The opening tag of a GET form sent to an address, as the filters' and the Stats page's year
	 * drop-down are, so a visitor's picks are kept in the address. A form sends its fields in place
	 * of its address's query, so a plain address's own query, such as ?page_id=12, goes in hidden
	 * fields.
	 *
	 * @param string $base       The address, or '' for the one being drawn.
	 * @param string $class_name The form's class.
	 * @param string $label      Its name for screen readers, or '' for none.
	 */
	public static function form_tag_to( string $base, string $class_name, string $label = '' ): string {
		$action = strtok( $base, '?' );
		wp_parse_str( (string) wp_parse_url( $base, PHP_URL_QUERY ), $base_fields );

		$html = '<form class="' . esc_attr( $class_name ) . '" method="get" action="' . esc_url( (string) $action ) . '"' . ( '' === $label ? '' : ' aria-label="' . esc_attr( $label ) . '"' ) . '>';
		foreach ( $base_fields as $name => $value ) {
			if ( is_string( $value ) ) {
				$html .= self::hidden_field( (string) $name, $value );
			}
		}

		return $html;
	}

	/**
	 * The end of a filters' form: the button that shows the catches. With JavaScript, each change
	 * shows its catches at once, and the button only closes the phone's sheet, so it can say how
	 * many it shows.
	 *
	 * @param int $shown How many catches the filters show.
	 */
	private static function form_end( int $shown ): string {
		$html  = '<button type="submit" class="creel-catch-filters-show">';
		$html .= '<span class="creel-when-scripted">' . esc_html(
			sprintf(
				/* translators: %s: how many catches. */
				_n( 'Show %s catch', 'Show %s catches', $shown, 'creel' ),
				number_format_i18n( $shown )
			)
		) . '</span>';
		$html .= '<span class="creel-when-unscripted">' . esc_html__( 'Show catches', 'creel' ) . '</span>';
		$html .= '</button>';

		return $html . '</div></form>';
	}

	/**
	 * The filters' names as visitors and the angler read them, by their names in the address
	 * (Catch_Filters::FILTERS).
	 *
	 * @return array<string, string>
	 */
	public static function filter_labels(): array {
		return array(
			'species'  => __( 'Species', 'creel' ),
			'location' => __( 'Location', 'creel' ),
			'year'     => __( 'Year', 'creel' ),
			'month'    => __( 'Month', 'creel' ),
			'sun'      => __( 'Sun', 'creel' ),
			'moon'     => __( 'Moon', 'creel' ),
		);
	}

	/**
	 * The dropdowns of the filters offered (see Settings::filters_offered()): the species,
	 * locations, years, months, sun stages and moon phases the public sees, with their counts.
	 * Months go January first, named in the site's language. A filter switched off has no
	 * dropdown, but what a link picked in it stays in the form as hidden fields, in its place, as a
	 * map square does, so the form keeps it as other filters change, till its chip takes it away.
	 *
	 * @param Filtered_Catches $found The catches, through the filters.
	 */
	private static function dropdowns( Filtered_Catches $found ): string {
		$filters    = $found->filters;
		$with_names = static fn( array $counts, array $names ): array => array_map( static fn( string $value, int $count ): array => array( $names[ $value ], $count ), array_keys( $counts ), $counts );
		$numbered   = static fn( array $counts, callable $name ): array => array_combine(
			array_map( 'strval', array_keys( $counts ) ),
			array_map( static fn( int $number, int $count ): array => array( $name( $number ), $count ), array_keys( $counts ), $counts )
		);
		// Each filter's choices, each with its label and count, and the values picked in it.
		$choices_and_picks = array(
			'species'  => array( array_map( static fn( array $choice ): array => array( $choice['name'], $choice['count'] ), $found->species ), $filters->species ),
			'location' => array( array_map( static fn( array $choice ): array => array( $choice['name'], $choice['count'] ), $found->locations ), $filters->locations ),
			'year'     => array( $numbered( $found->years, 'strval' ), $filters->years ),
			'month'    => array( $numbered( $found->months, static fn( int $month ): string => self::month_name( $month ) ), $filters->months ),
			'sun'      => array( array_combine( array_keys( $found->sun_stages ), $with_names( $found->sun_stages, Conditions::sun_stages() ) ), $filters->sun_stages ),
			'moon'     => array( array_combine( array_keys( $found->moon_phases ), $with_names( $found->moon_phases, Conditions::moon_phases() ) ), $filters->moon_phases ),
		);
		$offered           = Settings::filters_offered();

		$html = '';
		foreach ( Catch_Filters::FILTERS as $filter ) {
			list( $choices, $picked ) = $choices_and_picks[ $filter ];
			if ( in_array( $filter, $offered, true ) ) {
				$html .= self::dropdown( $filter, self::filter_labels()[ $filter ], $choices, $picked );
				continue;
			}
			foreach ( $picked as $value ) {
				$html .= self::hidden_field( $filter, (string) $value );
			}
		}

		return $html;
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
	 * A hidden field the form sends as it is.
	 *
	 * @param string $name  The field's name.
	 * @param string $value Its value.
	 */
	private static function hidden_field( string $name, string $value ): string {
		return '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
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
	 * The chips of what's picked, each a link to the catches without it, and Clear all. A map's box
	 * shows what's picked in its dropdowns, so it has chips only for what a link picked in a filter
	 * switched off, which has none (see dropdowns()), and no Clear all.
	 *
	 * @param Filtered_Catches $found      The catches, through the filters.
	 * @param string           $base       The address the filters apply to.
	 * @param bool             $in_map_box Whether they're for a map's box.
	 * @return string The chips, or '' if there are none.
	 */
	private static function chips( Filtered_Catches $found, string $base, bool $in_map_box = false ): string {
		$filters = $found->filters;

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
		foreach ( $filters->months as $month ) {
			$chips[] = array( 'month', (string) $month, self::month_name( $month ) );
		}
		foreach ( $filters->sun_stages as $stage ) {
			$chips[] = array( 'sun', $stage, Conditions::sun_stages()[ $stage ] );
		}
		foreach ( $filters->moon_phases as $phase ) {
			$chips[] = array( 'moon', $phase, Conditions::moon_phases()[ $phase ] );
		}
		if ( $filters->square ) {
			$chips[] = array( 'square', $filters->square->id(), __( 'In one map square', 'creel' ) );
		}
		if ( $in_map_box ) {
			$offered = Settings::filters_offered();
			$chips   = array_filter( $chips, static fn( array $chip ): bool => ! in_array( $chip[0], $offered, true ) );
		}
		if ( ! $chips ) {
			return '';
		}

		$html = '<p class="creel-catch-chips">';
		foreach ( $chips as list( $filter, $value, $label ) ) {
			$html .= '<a class="creel-catch-chip" href="' . esc_url( $filters->without( $filter, $value )->address( $base ) ) . '" aria-label="' . esc_attr(
				sprintf(
					/* translators: %s: a filter's value, such as Walleye, 2025, June, Dawn, Full moon or In one map square. */
					__( 'Remove filter: %s', 'creel' ),
					$label
				)
			) . '">' . esc_html( $label ) . '<span class="creel-catch-chip-remove" aria-hidden="true">×</span></a>';
		}
		if ( ! $in_map_box ) {
			$html .= '<a class="creel-catch-chips-clear" href="' . esc_url( $filters->cleared()->address( $base ) ) . '">' . esc_html__( 'Clear all', 'creel' ) . '</a>';
		}

		return $html . '</p>';
	}

	/**
	 * A month's name in the site's language, such as June.
	 *
	 * @param int $month The month, 1 to 12.
	 */
	private static function month_name( int $month ): string {
		global $wp_locale;

		return $wp_locale->get_month( $month );
	}

	/**
	 * The sorts' labels, by sort (see Catch_Filters::SORTS).
	 *
	 * @return array<string, string>
	 */
	private static function sort_labels(): array {
		return array(
			'newest'  => __( 'Newest first', 'creel' ),
			'oldest'  => __( 'Oldest first', 'creel' ),
			'biggest' => __( 'Biggest', 'creel' ),
		);
	}
}
