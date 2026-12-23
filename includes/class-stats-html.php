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
 * What the Stats and Species details blocks share: a species' best fish, as each shows it. And the
 * Stats block's graph of catches by month.
 */
final class Stats_Html {

	/**
	 * The Stats block's graph of catches by month (decided in #180; see Public_Stats::months()),
	 * in HTML and CSS: twelve columns, January first, growing from a baseline in the theme's
	 * accent colour, with no counts on them but faint lines at round numbers for a scale (see
	 * scale_lines()), and each month's short name under its column, or its initial on a phone. A
	 * month with no catches is a stub; one still to come shows nothing, its name faded.
	 *
	 * Pointing at a column or tabbing to it shows its count, then its month, in a tooltip that's
	 * its text for screen readers: in all time, the month with the years the journal's catches
	 * span, if any. A month still to come has none, and is left to the names.
	 *
	 * A column with catches opens them on the Catches page, through its Month filter (decided in
	 * #224, reversing #180's columns that linked nowhere): in all time that month of every year, else
	 * that month of the year in view (see column_address()). A stub, a month still to come and, with
	 * no Catches page, every column stay plain.
	 *
	 * @param array[] $months       The months, as Public_Stats::months() gives them.
	 * @param int     $year         The year in view, or 0 for all time.
	 * @param int[]   $years        Each year with catches, as Public_Stats::years() gives them.
	 * @param string  $catches_page The Catches page's address, or '' for none.
	 */
	public static function months_graph( array $months, int $year, array $years, string $catches_page ): string {
		global $wp_locale;

		$lines = self::scale_lines( max( 0, ...array_column( $months, 'caught' ) ) );
		$top   = $lines ? end( $lines ) : 1;
		$share = static fn( int $count ): string => round( 100 * $count / $top, 2 ) . '%';
		$span  = $years && min( $years ) !== max( $years )
			/* translators: 1: the first year with catches, 2: the last, such as 2023 and 2026. */
			? sprintf( _x( '%1$s–%2$s', 'a span of years', 'creel' ), min( $years ), max( $years ) )
			: (string) ( $years ? min( $years ) : '' );

		$plot = '';
		foreach ( $lines as $line ) {
			$plot .= '<span class="creel-stats-line" style="' . esc_attr( '--creel-stats-at:' . $share( $line ) ) . '" aria-hidden="true">' . esc_html( number_format_i18n( $line ) ) . '</span>';
		}
		$columns = '';
		$names   = '';
		foreach ( $months as $month ) {
			$name   = $wp_locale->get_month( $month['month'] );
			$names .= '<span' . ( $month['to_come'] ? ' class="is-to-come"' : '' ) . '><span class="creel-stats-month-name">' . esc_html( $wp_locale->get_month_abbrev( $name ) ) . '</span><span class="creel-stats-month-initial">' . esc_html( self::month_initial( $month['month'] ) ) . '</span></span>';
			if ( $month['to_come'] ) {
				$columns .= '<li class="creel-stats-column is-to-come" aria-hidden="true"></li>';
				continue;
			}
			$is_stub     = 0 === $month['caught'];
			$count_words = $is_stub
				? __( 'No catches', 'creel' )
				/* translators: %s: how many catches. */
				: sprintf( _n( '%s catch', '%s catches', $month['caught'], 'creel' ), number_format_i18n( $month['caught'] ) );
			if ( $year ) {
				/* translators: 1: a month's name, 2: a year, such as July and 2025. */
				$when = sprintf( _x( '%1$s %2$s', 'a month of a year', 'creel' ), $name, $year );
			} else {
				$when = '' === $span
					? $name
					/* translators: 1: a month's name, 2: the years its catches are summed over, such as July and 2023–2026. */
					: sprintf( _x( '%1$s, %2$s', 'a month of every year', 'creel' ), $name, $span );
			}

			$columns .= self::column(
				$share( $month['caught'] ),
				$count_words,
				$when,
				$is_stub,
				$is_stub ? '' : self::column_address( $catches_page, $year, months: array( $month['month'] ) )
			);
		}

		return '<div class="creel-stats-graph">'
			. '<div class="creel-stats-plot">' . $plot . '<ol class="creel-stats-columns">' . $columns . '</ol></div>'
			. '<div class="creel-stats-month-names" aria-hidden="true">' . $names . '</div>'
			. '</div>';
	}

	/**
	 * A graph's column: its bar, as high as its share of the graph's top, and its tooltip, its count
	 * then what it counts. One with no catches is a stub. With an address, the column links there,
	 * the link holding its bar and its tooltip, whose text names it for screen readers; without, the
	 * column itself is a step for the keyboard, for its tooltip.
	 *
	 * @param string $height      Its bar's height, as a share of the graph's top, such as 50%.
	 * @param string $count_words Its count in words, such as "12 catches" or "No catches".
	 * @param string $when        What it counts, such as "June 2026".
	 * @param bool   $is_stub     Whether it counts no catches.
	 * @param string $address     Where it links, or '' for nowhere.
	 */
	private static function column( string $height, string $count_words, string $when, bool $is_stub, string $address ): string {
		$inside = '<span class="creel-stats-column-bar"></span>'
			. '<span class="creel-stats-tip"><strong>' . esc_html( $count_words ) . '</strong> <span>' . esc_html( $when ) . '</span></span>';

		return '<li class="' . esc_attr( 'creel-stats-column' . ( $is_stub ? ' is-empty' : '' ) ) . '"' . ( '' === $address ? ' tabindex="0"' : '' ) . ' style="' . esc_attr( '--creel-stats-height:' . $height ) . '">'
			. ( '' === $address ? $inside : '<a class="creel-stats-column-link" href="' . esc_url( $address ) . '">' . $inside . '</a>' )
			. '</li>';
	}

	/**
	 * Where a Stats graph's column with catches links: the Catches page listing the catches it
	 * counts, with the year in view, as the Catches page's filters write it. Pure.
	 *
	 * @param string   $catches_page The Catches page's address, or '' for none.
	 * @param int      $year         The year in view, or 0 for all time.
	 * @param int[]    $months       The months the column counts, each 1 to 12.
	 * @param string[] $moon_phases  The moon phases it counts, each one of Sun_Moon::MOON_PHASES.
	 * @return string The address, or '' with no Catches page.
	 */
	public static function column_address( string $catches_page, int $year, array $months = array(), array $moon_phases = array() ): string {
		if ( '' === $catches_page ) {
			return '';
		}

		return ( new Catch_Filters( years: $year ? array( $year ) : array(), months: $months, moon_phases: $moon_phases ) )->address( $catches_page );
	}

	/**
	 * A month's initial, as the graph names it on a phone.
	 *
	 * @param int $month The month, 1 for January.
	 */
	private static function month_initial( int $month ): string {
		return match ( $month ) {
			1       => _x( 'J', 'January initial', 'creel' ),
			2       => _x( 'F', 'February initial', 'creel' ),
			3       => _x( 'M', 'March initial', 'creel' ),
			4       => _x( 'A', 'April initial', 'creel' ),
			5       => _x( 'M', 'May initial', 'creel' ),
			6       => _x( 'J', 'June initial', 'creel' ),
			7       => _x( 'J', 'July initial', 'creel' ),
			8       => _x( 'A', 'August initial', 'creel' ),
			9       => _x( 'S', 'September initial', 'creel' ),
			10      => _x( 'O', 'October initial', 'creel' ),
			11      => _x( 'N', 'November initial', 'creel' ),
			default => _x( 'D', 'December initial', 'creel' ),
		};
	}

	/**
	 * The catches-by-month graph's scale: the round numbers its faint lines are drawn at, the
	 * last topping the graph. They step at 1, 2 or 5 times a power of ten, the smallest step
	 * giving five lines or fewer, up to the first at or over the most caught: three to five lines,
	 * or one a catch for five or fewer. Pure.
	 *
	 * @param int $most The most caught in a month.
	 * @return int[] The lines, from the lowest; none for none caught.
	 */
	public static function scale_lines( int $most ): array {
		if ( $most < 1 ) {
			return array();
		}
		for ( $power = 1; ; $power *= 10 ) {
			foreach ( array( 1, 2, 5 ) as $times ) {
				$step = $times * $power;
				if ( ceil( $most / $step ) <= 5 ) {
					return range( $step, (int) ceil( $most / $step ) * $step, $step );
				}
			}
		}
	}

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
