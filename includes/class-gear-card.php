<?php
/**
 * Gear_Card class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * The gear the public sees in a Gear card, the items the angler picked for a post
 * (Public_View::gear_card()): published gear only, retired gear included, since a post shows what
 * it was written about.
 */
final class Gear_Card {

	/**
	 * Holds the gear the public sees in a Gear card.
	 *
	 * @param Public_Gear[] $chosen The items, in the order picked.
	 */
	public function __construct(
		public readonly array $chosen,
	) {}

	/**
	 * Every item shown, the combos' parts included.
	 *
	 * @return Public_Gear[]
	 */
	public function items(): array {
		$items = array();
		foreach ( $this->chosen as $item ) {
			array_push( $items, $item, ...array_values( $item->parts ) );
		}

		return $items;
	}

	/**
	 * Whether no gear is shown at all.
	 */
	public function is_empty(): bool {
		return ! $this->chosen;
	}

	/**
	 * Whether any item shown has a shop link.
	 */
	public function has_shop_link(): bool {
		return Public_Gear::any_has_shop_link( $this->items() );
	}

	/**
	 * Whether any item shown has an affiliate link, so the card needs its disclosure.
	 */
	public function has_affiliate_link(): bool {
		return Public_Gear::any_has_affiliate_link( $this->items() );
	}
}
