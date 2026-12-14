<?php
/**
 * Catch_Gear class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * The gear a catch was caught with, as Catches gives it: a combo with the catch's own copy of its
 * parts, one bait and any number of terminal tackle items, each a gear item's ID. All are optional,
 * and parts can be picked with no combo.
 */
final class Catch_Gear {

	/**
	 * Holds a catch's gear.
	 *
	 * @param int   $combo     The combo, or 0 for none.
	 * @param int   $rod       The rod, or 0 for none.
	 * @param int   $reel      The reel, or 0 for none.
	 * @param int   $main_line The main line, or 0 for none.
	 * @param int   $leader    The leader, or 0 for none.
	 * @param int   $bait      The bait, or 0 for none.
	 * @param int[] $tackle    The terminal tackle, in the angler's order.
	 */
	public function __construct(
		public readonly int $combo = 0,
		public readonly int $rod = 0,
		public readonly int $reel = 0,
		public readonly int $main_line = 0,
		public readonly int $leader = 0,
		public readonly int $bait = 0,
		public readonly array $tackle = array(),
	) {}

	/**
	 * The parts, by part: rod, reel, main_line and leader, each 0 for none.
	 *
	 * @return array<string, int>
	 */
	public function parts(): array {
		return array(
			'rod'       => $this->rod,
			'reel'      => $this->reel,
			'main_line' => $this->main_line,
			'leader'    => $this->leader,
		);
	}

	/**
	 * The gear as Catches::create() and Catches::update() take it, every field included.
	 *
	 * @return array<string, int|int[]>
	 */
	public function fields(): array {
		return array( 'combo' => $this->combo ) + $this->parts() + array(
			'bait'   => $this->bait,
			'tackle' => $this->tackle,
		);
	}

	/**
	 * Whether the catch records no gear at all.
	 */
	public function is_empty(): bool {
		return ! array_filter( $this->fields() );
	}
}
