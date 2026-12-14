<?php
/**
 * Gear_List class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * The gear the public sees, as the Gear page lists it (Public_View::gear_list()): combos first,
 * each with its parts, then baits and terminal tackle by type, then the rods, reels and lines not in
 * a current combo, then other gear. Each list is A to Z by name.
 */
final class Gear_List {

	/**
	 * Holds the gear the public sees.
	 *
	 * @param Public_Gear[]                $combos The current combos, with their parts.
	 * @param array<string, Public_Gear[]> $baits  Baits by their type's name, A to Z, then by ''
	 *                                             those without a type.
	 * @param array<string, Public_Gear[]> $tackle Terminal tackle by type, as baits are.
	 * @param Public_Gear[]                $rods   The rods not in a current combo.
	 * @param Public_Gear[]                $reels  The reels not in a current combo.
	 * @param Public_Gear[]                $lines  The lines not in a current combo.
	 * @param Public_Gear[]                $other  The other gear.
	 */
	public function __construct(
		public readonly array $combos,
		public readonly array $baits,
		public readonly array $tackle,
		public readonly array $rods,
		public readonly array $reels,
		public readonly array $lines,
		public readonly array $other,
	) {}

	/**
	 * Every item the list shows, the combos' parts included.
	 *
	 * @return Public_Gear[]
	 */
	public function items(): array {
		$items = array();
		foreach ( $this->combos as $combo ) {
			array_push( $items, $combo, ...array_values( $combo->parts ) );
		}
		foreach ( array( $this->baits, $this->tackle ) as $by_type ) {
			foreach ( $by_type as $typed ) {
				array_push( $items, ...$typed );
			}
		}

		return array( ...$items, ...$this->rods, ...$this->reels, ...$this->lines, ...$this->other );
	}

	/**
	 * Whether the list shows no gear at all.
	 */
	public function is_empty(): bool {
		return ! $this->items();
	}

	/**
	 * Whether any item the list shows has a shop link.
	 */
	public function has_shop_link(): bool {
		foreach ( $this->items() as $item ) {
			if ( $item->shop_links ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether any item the list shows has an affiliate link, so the list needs its disclosure.
	 */
	public function has_affiliate_link(): bool {
		foreach ( $this->items() as $item ) {
			foreach ( $item->shop_links as $link ) {
				if ( $link->affiliate ) {
					return true;
				}
			}
		}

		return false;
	}
}
