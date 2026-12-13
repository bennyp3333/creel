<?php
/**
 * Privacy_Rules class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * creel's location privacy rules. Pure: everything they depend on, today's date included, is given.
 */
final class Privacy_Rules {

	/**
	 * The location name and the exact position, on the catch's own page only.
	 */
	public const EXACT = 'exact';

	/**
	 * The location name and the cell the position falls in.
	 */
	public const APPROXIMATE = 'approximate';

	/**
	 * The location name, with no map.
	 */
	public const LOCATION_NAME = 'location_name';

	/**
	 * Nothing about where.
	 */
	public const HIDDEN = 'hidden';

	/**
	 * The privacy levels, each showing less than the one before.
	 */
	public const LEVELS = array( self::EXACT, self::APPROXIMATE, self::LOCATION_NAME, self::HIDDEN );

	/**
	 * The cell sizes: about 250 m, 1 km or 5 km across, smallest first.
	 */
	public const CELL_SIZES = array( '250m', '1km', '5km' );

	/**
	 * The cell a position falls in. Cells are a fixed grid, the same for every site, and smaller
	 * cells nest whole inside bigger ones (see Cell).
	 *
	 * @param Position $position The position.
	 * @param string   $size     One of CELL_SIZES.
	 */
	public static function cell( Position $position, string $size ): Cell {
		return Cell::containing( $position, $size );
	}

	/**
	 * How much the public sees of where a catch was made: the most private of its own level, its
	 * location's level (or else the site's default) and, once its exact period is over, the fade-to level.
	 *
	 * @param Privacy_Settings $site           The site's privacy settings.
	 * @param string           $catch_level    The catch's own level, or '' if it has none.
	 * @param string           $location_level Its location's level, or '' if it has no location or its
	 *                                         location goes by the site's default.
	 * @param string           $catch_date     The catch's date, as YYYY-MM-DD, or '' if it has none.
	 * @param string           $today          Today's date, as YYYY-MM-DD.
	 * @return string One of LEVELS.
	 */
	public static function effective_level( Privacy_Settings $site, string $catch_level, string $location_level, string $catch_date, string $today ): string {
		$faded = self::exact_period_over( $site->exact_period_days, $catch_date, $today ) ? $site->fade_to : '';

		return self::most_private( $catch_level, '' !== $location_level ? $location_level : $site->default_level, $faded );
	}

	/**
	 * Whether a catch's exact period is over: whether the catch is older than that many days. A
	 * catch of 1 November is 30 days old on 1 December, so a 30-day period ends after that day.
	 *
	 * @param int    $days       The exact period in days, or 0 if catches never fade.
	 * @param string $catch_date The catch's date, as YYYY-MM-DD, or '' if it has none.
	 * @param string $today      Today's date, as YYYY-MM-DD.
	 */
	private static function exact_period_over( int $days, string $catch_date, string $today ): bool {
		if ( $days <= 0 || '' === $catch_date ) {
			return false;
		}

		$last_exact_day = ( new \DateTimeImmutable( $catch_date, new \DateTimeZone( 'UTC' ) ) )->modify( "+{$days} days" )->format( 'Y-m-d' );

		return $today > $last_exact_day;
	}

	/**
	 * The most private of some levels. A level creel doesn't know counts as Hidden.
	 *
	 * @param string ...$levels Levels, with '' for none.
	 * @return string One of LEVELS.
	 */
	private static function most_private( string ...$levels ): string {
		$rank = 0;
		foreach ( array_filter( $levels, static fn( string $level ): bool => '' !== $level ) as $level ) {
			$found = array_search( $level, self::LEVELS, true );
			$rank  = max( $rank, false === $found ? count( self::LEVELS ) - 1 : $found );
		}

		return self::LEVELS[ $rank ];
	}
}
