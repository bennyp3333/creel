<?php
/**
 * Gear_Fields class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * One gear item's fields, as Gear::get() gives them to wp-admin's screens.
 */
final class Gear_Fields {

	/**
	 * Holds a gear item's fields.
	 *
	 * @param int           $id         The item's ID.
	 * @param string        $name       Its name, such as 7' Medium Spinning Rod.
	 * @param string        $kind       One of Gear::KINDS.
	 * @param \WP_Term|null $type       Its bait type or tackle type, or null for none (and for the
	 *                                  kinds that have no types).
	 * @param string        $note       Its note, as typed, or ''.
	 * @param int           $photo      Its photo's attachment ID, or 0 for none.
	 * @param bool          $retired    Whether the angler no longer uses it.
	 * @param Shop_Link[]   $shop_links Where it can be bought, in the angler's order.
	 * @param int           $rod        A combo's rod, or 0 for none (and for every other kind).
	 * @param int           $reel       A combo's reel, or 0.
	 * @param int           $main_line  A combo's main line, or 0.
	 * @param int           $leader     A combo's leader, or 0.
	 */
	public function __construct(
		public readonly int $id,
		public readonly string $name,
		public readonly string $kind,
		public readonly ?\WP_Term $type,
		public readonly string $note,
		public readonly int $photo,
		public readonly bool $retired,
		public readonly array $shop_links,
		public readonly int $rod,
		public readonly int $reel,
		public readonly int $main_line,
		public readonly int $leader,
	) {}

	/**
	 * What a catch's gear fields and All Catches call it: its name, and for a bait or terminal
	 * tackle its gear note too, on one line, as items that share a name differ by their notes. The
	 * other kinds' notes can be whole spec sheets, so they go by name alone.
	 *
	 * @return string Such as Craw 2.5" - Color: Mudbug.
	 */
	public function label(): string {
		$lines = in_array( $this->kind, array( 'bait', 'tackle' ), true )
			? array_filter( array_map( 'trim', explode( "\n", str_replace( "\r", "\n", $this->note ) ) ), 'strlen' )
			: array();

		return $lines ? $this->name . ' - ' . implode( ', ', $lines ) : $this->name;
	}

	/**
	 * A combo's parts, by part: rod, reel, main_line and leader, each 0 for none.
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
}
