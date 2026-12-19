<?php
/**
 * Public_Gear class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * What the public may see of one gear item, as Public_View gives it to creel's gear blocks: only
 * gear the angler has published and not retired. Only gear blocks print its shop links, always
 * with their labels and the disclosure (Gear_Html).
 */
final class Public_Gear {

	/**
	 * The kinds of gear that have a catch count: a catch is made with one combo, one bait and its
	 * terminal tackle. A rod, reel or line shows none, in a combo or not, and other gear can't be
	 * on a catch.
	 */
	public const COUNTED_KINDS = array( 'combo', 'bait', 'tackle' );

	/**
	 * Holds what the public may see of a gear item.
	 *
	 * @param int                        $id         The item's ID.
	 * @param string                     $name       Its name.
	 * @param string                     $kind       One of Gear::KINDS.
	 * @param string                     $type       Its bait or tackle type's name, or ''.
	 * @param string                     $note       Its note, as typed, or ''.
	 * @param int                        $photo      Its photo's attachment ID, or 0 for none.
	 * @param Shop_Link[]                $shop_links Where it can be bought, in the angler's order.
	 * @param array<string, Public_Gear> $parts     A combo's parts the public sees, by part (rod,
	 *                                              reel, main_line, leader), in that order.
	 * @param bool                       $published Whether it's published: false only in an editor's
	 *                                              preview of a Gear card that holds an item that
	 *                                              isn't, which visitors never get
	 *                                              (Public_View::gear_card()).
	 * @param int                        $catches   Its catch count: how many published catches were
	 *                                              made with it. Counted only for combos, baits and
	 *                                              terminal tackle on the Gear page and in Gear
	 *                                              cards, and 0 otherwise.
	 */
	public function __construct(
		public readonly int $id,
		public readonly string $name,
		public readonly string $kind,
		public readonly string $type,
		public readonly string $note,
		public readonly int $photo,
		public readonly array $shop_links,
		public readonly array $parts,
		public readonly bool $published,
		public readonly int $catches = 0,
	) {}

	/**
	 * Whether any of some items has a shop link, of its own rather than its parts'.
	 *
	 * @param Public_Gear[] $items The items.
	 */
	public static function any_has_shop_link( array $items ): bool {
		foreach ( $items as $item ) {
			if ( $item->shop_links ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether any of some items has an affiliate link, of its own rather than its parts', so a gear
	 * block showing them needs its disclosure.
	 *
	 * @param Public_Gear[] $items The items.
	 */
	public static function any_has_affiliate_link( array $items ): bool {
		foreach ( $items as $item ) {
			foreach ( $item->shop_links as $link ) {
				if ( $link->affiliate ) {
					return true;
				}
			}
		}

		return false;
	}
}
