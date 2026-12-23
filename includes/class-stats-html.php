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
 * Stats block's graphs of catches by month and by moon phase.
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
	 * With the block's Count on Catches a day fished (decided in #225), each column is its month's
	 * catches over its days fished instead, and its tooltip gives both numbers (see column()). A
	 * month with no catches is still a stub, however many days were fished in it.
	 *
	 * @param array[] $months       The months, as Public_Stats::months() gives them.
	 * @param int     $year         The year in view, or 0 for all time.
	 * @param int[]   $years        Each year with catches, as Public_Stats::years() gives them.
	 * @param string  $catches_page The Catches page's address, or '' for none.
	 * @param bool    $a_day_fished Whether the columns are catches a day fished, not catches.
	 */
	public static function months_graph( array $months, int $year, array $years, string $catches_page, bool $a_day_fished ): string {
		global $wp_locale;

		list( $days, $heights, $lines ) = self::values_of( $months, $a_day_fished );
		$span                           = self::span_of( $years );

		$columns = '';
		$names   = '';
		foreach ( $months as $at => $month ) {
			$name   = $wp_locale->get_month( $month['month'] );
			$names .= '<span' . ( $month['to_come'] ? ' class="is-to-come"' : '' ) . '><span class="creel-stats-month-name">' . esc_html( $wp_locale->get_month_abbrev( $name ) ) . '</span><span class="creel-stats-month-initial">' . esc_html( self::month_initial( $month['month'] ) ) . '</span></span>';
			if ( $month['to_come'] ) {
				$columns .= '<li class="creel-stats-column is-to-come" aria-hidden="true"></li>';
				continue;
			}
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
				self::share( $heights[ $at ], $lines ),
				$month['caught'],
				$days[ $at ],
				$when,
				self::column_address( $catches_page, $year, months: array( $month['month'] ) )
			);
		}

		return '<div class="creel-stats-graph">'
			. self::plot( $lines, $columns )
			. '<div class="creel-stats-month-names" aria-hidden="true">' . $names . '</div>'
			. '</div>';
	}

	/**
	 * The Stats block's graph of catches by moon phase (decided in #225; see
	 * Public_Stats::moon_phases()), drawn as the month graph is: eight columns in the moon's order,
	 * New moon round to Waning crescent, a little wider than the months' and further apart, over the
	 * same faint lines at round numbers. Under each column, its phase's drawing, in the icon style,
	 * then its name in two short lines ("Waxing / gibbous"), which a phone leaves out. A phase with
	 * no catches is a stub.
	 *
	 * Pointing at a column or tabbing to it shows its count, then its phase, in a tooltip that's its
	 * text for screen readers: with the year in view, or in all time the years the journal's catches
	 * span, if any.
	 *
	 * A column with catches opens them on the Catches page, through its Moon filter, with the year
	 * in view (see column_address()). A stub and, with no Catches page, every column stay plain.
	 *
	 * With the block's Count on Catches a day fished (decided in #225), set apart from the month
	 * graph's, each column is its phase's catches over its days fished instead, and its tooltip
	 * gives both numbers (see column()). A phase with no catches is still a stub.
	 *
	 * @param array[] $phases       The moon phases, as Public_Stats::moon_phases() gives them.
	 * @param int     $year         The year in view, or 0 for all time.
	 * @param int[]   $years        Each year with catches, as Public_Stats::years() gives them.
	 * @param string  $catches_page The Catches page's address, or '' for none.
	 * @param bool    $a_day_fished Whether the columns are catches a day fished, not catches.
	 */
	public static function moon_phases_graph( array $phases, int $year, array $years, string $catches_page, bool $a_day_fished ): string {
		list( $days, $heights, $lines ) = self::values_of( $phases, $a_day_fished );
		$span                           = $year ? (string) $year : self::span_of( $years );
		$titles                         = Conditions::moon_phases();

		$columns = '';
		$names   = '';
		foreach ( $phases as $at => $phase ) {
			$name   = $titles[ $phase['phase'] ];
			$words  = explode( ' ', $name, 2 );
			$names .= '<span>' . Icons::svg( $phase['phase'] )
				. '<span class="creel-stats-moon-name">' . implode( ' ', array_map( static fn( string $word ): string => '<span>' . esc_html( $word ) . '</span>', $words ) ) . '</span>'
				. '</span>';

			$columns .= self::column(
				self::share( $heights[ $at ], $lines ),
				$phase['caught'],
				$days[ $at ],
				'' === $span
					? $name
					/* translators: 1: a moon phase's name, 2: the year in view, or the years its catches are summed over, such as Full moon and 2025, or Full moon and 2023–2026. */
					: sprintf( _x( '%1$s, %2$s', 'a moon phase of a year or every year', 'creel' ), $name, $span ),
				self::column_address( $catches_page, $year, moon_phases: array( $phase['phase'] ) )
			);
		}

		return '<div class="creel-stats-graph creel-stats-moon-graph">'
			. self::plot( $lines, $columns )
			. '<div class="creel-stats-moon-names" aria-hidden="true">' . $names . '</div>'
			. '</div>';
	}

	/**
	 * A graph's plot: its faint lines at round numbers, each with its number, in tenths only where
	 * it isn't whole, which screen readers skip as the columns give their values, behind its columns.
	 *
	 * @param array<int|float> $lines   The lines, as scale_lines() gives them.
	 * @param string           $columns The columns, as column() draws them.
	 */
	private static function plot( array $lines, string $columns ): string {
		$plot = '';
		foreach ( $lines as $line ) {
			$plot .= '<span class="creel-stats-line" style="' . esc_attr( '--creel-stats-at:' . self::share( $line, $lines ) ) . '" aria-hidden="true">' . esc_html( number_format_i18n( $line, floor( $line ) === (float) $line ? 0 : 1 ) ) . '</span>';
		}

		return '<div class="creel-stats-plot">' . $plot . '<ol class="creel-stats-columns">' . $columns . '</ol></div>';
	}

	/**
	 * A graph's columns' values and its scale, by its Count.
	 *
	 * @param array[] $rows         Its months or moon phases, each with how many were caught and
	 *                              its days fished, as Public_Stats gives them.
	 * @param bool    $a_day_fished Whether the columns are catches a day fished, not catches.
	 * @return array{0: array<int|null>, 1: float[], 2: array<int|float>} Each column's days fished,
	 *         or null to count catches; each one's value (see value_of()); and the graph's lines
	 *         (see scale_lines()).
	 */
	private static function values_of( array $rows, bool $a_day_fished ): array {
		$days    = array_map( static fn( array $row ): ?int => $a_day_fished ? $row['days_fished'] : null, $rows );
		$heights = array_map( array( self::class, 'value_of' ), array_column( $rows, 'caught' ), $days );

		return array( $days, $heights, self::scale_lines( max( 0, ...$heights ), $a_day_fished ) );
	}

	/**
	 * A column's value: how many were caught, or with its days fished, how many a day fished.
	 *
	 * @param int      $caught      How many catches it counts.
	 * @param int|null $days_fished Its days fished, or null to count catches.
	 */
	private static function value_of( int $caught, ?int $days_fished ): float {
		return null === $days_fished ? $caught : $caught / max( 1, $days_fished );
	}

	/**
	 * A value's height up a graph, as a share of its top line, the last of its scale.
	 *
	 * @param float            $value The value, such as a count.
	 * @param array<int|float> $lines The graph's lines, as scale_lines() gives them.
	 * @return string The share, such as 50%.
	 */
	private static function share( float $value, array $lines ): string {
		return round( 100 * $value / ( $lines ? end( $lines ) : 1 ), 2 ) . '%';
	}

	/**
	 * The years the journal's catches span, as a graph of all time names them.
	 *
	 * @param int[] $years Each year with catches.
	 * @return string The span, such as 2023–2026, the one year, or '' for none.
	 */
	private static function span_of( array $years ): string {
		if ( ! $years ) {
			return '';
		}

		return min( $years ) === max( $years )
			? (string) min( $years )
			/* translators: 1: the first year with catches, 2: the last, such as 2023 and 2026. */
			: sprintf( _x( '%1$s–%2$s', 'a span of years', 'creel' ), min( $years ), max( $years ) );
	}

	/**
	 * A graph's column: its bar, as high as its share of the graph's top, and its tooltip, its value
	 * then what it counts. One with no catches is a stub, which links nowhere. With an address, a
	 * column with catches links there, the link holding its bar and its tooltip, whose text names it
	 * for screen readers; without, the column itself is a step for the keyboard, for its tooltip.
	 *
	 * Counting catches a day fished, its tooltip gives both numbers: "2.4 catches a day fished /
	 * June 2026 · 12 catches in 5 days", the value to one decimal place in the site's locale. A
	 * stub's names its days fished, if any: "No catches / August 2026 · 1 day fished".
	 *
	 * @param string   $height      Its bar's height, as a share of the graph's top, such as 50%.
	 * @param int      $caught      How many catches it counts.
	 * @param int|null $days_fished Its days fished, counting catches a day fished, or null to count
	 *                              catches.
	 * @param string   $when        What it counts, such as "June 2026" or "Full moon, 2025".
	 * @param string   $address     Where it links, or '' for nowhere.
	 */
	private static function column( string $height, int $caught, ?int $days_fished, string $when, string $address ): string {
		$is_stub = 0 === $caught;
		$address = $is_stub ? '' : $address;
		$inside  = '<span class="creel-stats-column-bar"></span>'
			. '<span class="creel-stats-tip"><strong>' . esc_html( self::tip_value( $caught, $days_fished ) ) . '</strong> <span>' . esc_html( self::tip_counts( $caught, $days_fished, $when ) ) . '</span></span>';

		return '<li class="' . esc_attr( 'creel-stats-column' . ( $is_stub ? ' is-empty' : '' ) ) . '"' . ( '' === $address ? ' tabindex="0"' : '' ) . ' style="' . esc_attr( '--creel-stats-height:' . $height ) . '">'
			. ( '' === $address ? $inside : '<a class="creel-stats-column-link" href="' . esc_url( $address ) . '">' . $inside . '</a>' )
			. '</li>';
	}

	/**
	 * A column's tooltip's first line, its value: how many were caught, or how many a day fished.
	 *
	 * @param int      $caught      How many catches it counts.
	 * @param int|null $days_fished Its days fished, or null to count catches.
	 */
	private static function tip_value( int $caught, ?int $days_fished ): string {
		if ( 0 === $caught ) {
			return __( 'No catches', 'creel' );
		}
		if ( null === $days_fished ) {
			/* translators: %s: how many catches. */
			return sprintf( _n( '%s catch', '%s catches', $caught, 'creel' ), number_format_i18n( $caught ) );
		}

		/* translators: %s: how many catches a day fished, to one decimal place, such as 2.4. */
		return sprintf( __( '%s catches a day fished', 'creel' ), number_format_i18n( self::value_of( $caught, $days_fished ), 1 ) );
	}

	/**
	 * A column's tooltip's second line: what it counts, then, counting catches a day fished, the
	 * catches and the days behind its value, or a stub's days fished.
	 *
	 * @param int      $caught      How many catches it counts.
	 * @param int|null $days_fished Its days fished, or null to count catches.
	 * @param string   $when        What it counts, such as "June 2026" or "Full moon, 2025".
	 */
	private static function tip_counts( int $caught, ?int $days_fished, string $when ): string {
		if ( null === $days_fished || ( 0 === $caught && 0 === $days_fished ) ) {
			return $when;
		}
		$counts = 0 === $caught
			/* translators: %s: how many days fished. */
			? sprintf( _n( '%s day fished', '%s days fished', $days_fished, 'creel' ), number_format_i18n( $days_fished ) )
			: sprintf(
				/* translators: 1: how many catches, such as 12 catches. 2: in how many days fished, such as 5 days. */
				_x( '%1$s in %2$s', 'catches in days fished', 'creel' ),
				/* translators: %s: how many catches. */
				sprintf( _n( '%s catch', '%s catches', $caught, 'creel' ), number_format_i18n( $caught ) ),
				/* translators: %s: how many days fished. */
				sprintf( _n( '%s day', '%s days', $days_fished, 'creel' ), number_format_i18n( $days_fished ) )
			);

		/* translators: 1: what a graph's column counts, such as June 2026, or Full moon, 2025. 2: its catches and days fished, such as 12 catches in 5 days. */
		return sprintf( _x( '%1$s · %2$s', 'a graph column\'s month or moon phase, then its catches and days fished', 'creel' ), $when, $counts );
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
	 * A Stats graph's scale: the round numbers its faint lines are drawn at, the last topping the
	 * graph. They step at 1, 2 or 5 times a power of ten, the smallest step giving five lines or
	 * fewer, up to the first at or over the tallest column: three to five lines, or one a catch for
	 * five catches or fewer. Catches a day fished step from a tenth, so they step in tenths where
	 * they need them (0.5, 1, 1.5…); plain counts step from 1. Pure.
	 *
	 * @param float $most      The tallest column: the most caught in a month or a moon phase, or the
	 *                         most catches a day fished.
	 * @param bool  $in_tenths Whether the columns are catches a day fished, which may step in tenths.
	 * @return array<int|float> The lines, from the lowest: whole numbers where the step is whole,
	 *                          else tenths as floats; none for none caught.
	 */
	public static function scale_lines( float $most, bool $in_tenths = false ): array {
		if ( $most <= 0 ) {
			return array();
		}
		// Steps in tenths of a catch, rounded off before ceil() so a float's error never adds a line.
		for ( $power = $in_tenths ? 1 : 10; ; $power *= 10 ) {
			foreach ( array( 1, 2, 5 ) as $times ) {
				$step  = $times * $power;
				$lines = (int) ceil( round( $most * 10 / $step, 6 ) );
				if ( $lines <= 5 ) {
					return array_map( static fn( int $line ): int|float => 0 === $step % 10 ? intdiv( $line * $step, 10 ) : round( $line * $step / 10, 1 ), range( 1, $lines ) );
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
