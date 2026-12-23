<?php
/**
 * Filtered_Catches class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * What the public sees of every catch through some filters, as Public_View gives it to the
 * Catches page: the catches shown so far, how many match, and what each filter offers, with how
 * many published catches each value has.
 */
final class Filtered_Catches {

	/**
	 * Holds every catch the public sees through some filters.
	 *
	 * @param Catch_Filters      $filters     The filters, with only the values the public sees (see
	 *                                        Catch_Filters::among()).
	 * @param Public_Catch[]     $catches     The catches shown, in order: as many pages as the filters ask for.
	 * @param int                $total       How many catches match the filters.
	 * @param int                $next        The ID of the first catch Load more adds, or 0 if every one is shown.
	 * @param array              $species     The species the public sees, by slug, in name order, each with
	 *                                        its name and published catches: array<string, array{name: string, count: int}>.
	 * @param array              $locations   The locations the public sees, by slug, in name order, each with
	 *                                        its name and the published catches that show they were made there.
	 * @param array<int, int>    $years       The years of published catches, newest first, each with its catches.
	 * @param array<int, int>    $months      The months of published catches, 1 to 12, January first,
	 *                                        each with its catches of every year.
	 * @param array<string, int> $sun_stages  The sun stages of published catches, in the day's order
	 *                                        from first light, each with its catches.
	 * @param array<string, int> $moon_phases The moon phases of published catches, in the moon's order
	 *                                        from new, each with its catches.
	 */
	public function __construct(
		public readonly Catch_Filters $filters,
		public readonly array $catches,
		public readonly int $total,
		public readonly int $next,
		public readonly array $species,
		public readonly array $locations,
		public readonly array $years,
		public readonly array $months,
		public readonly array $sun_stages,
		public readonly array $moon_phases,
	) {}
}
