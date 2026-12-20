<?php
/**
 * Public_Stats class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * What the public may see of the journal's stats, as Public_View gives them: each species' personal
 * best, of its published catches only.
 */
final class Public_Stats {

	/**
	 * Holds the stats.
	 *
	 * @param array<int, int> $personal_bests Each species' personal best: the catch's ID, by the
	 *                                        species' term ID. A species with no published catch
	 *                                        that has a size has none.
	 */
	public function __construct(
		public readonly array $personal_bests,
	) {}

	/**
	 * Whether a catch is its species' personal best, which only a published catch can be.
	 *
	 * @param int $catch_id The catch's ID.
	 */
	public function is_personal_best( int $catch_id ): bool {
		return in_array( $catch_id, $this->personal_bests, true );
	}
}
