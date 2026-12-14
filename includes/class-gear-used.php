<?php
/**
 * Gear_Used class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * The gear the public sees a catch was made on, as its Gear used block shows it
 * (Public_View::gear_used()): the combo with the parts the catch had, or those parts on their own
 * with no combo, then the bait and terminal tackle. Only published gear shows, retired gear
 * included, since the catch was made on it.
 */
final class Gear_Used {

	/**
	 * Holds the gear the public sees a catch was made on.
	 *
	 * @param Public_Gear|null           $combo  The combo, its parts the catch's own, or null.
	 * @param array<string, Public_Gear> $parts  With no combo shown, the parts by part (rod, reel,
	 *                                           main_line, leader), in that order.
	 * @param Public_Gear|null           $bait   The bait, or null.
	 * @param Public_Gear[]              $tackle The terminal tackle, in the angler's order.
	 */
	public function __construct(
		public readonly ?Public_Gear $combo,
		public readonly array $parts,
		public readonly ?Public_Gear $bait,
		public readonly array $tackle,
	) {}

	/**
	 * Every item shown, the combo's parts included.
	 *
	 * @return Public_Gear[]
	 */
	public function items(): array {
		$items = $this->combo ? array( $this->combo, ...array_values( $this->combo->parts ) ) : array();

		return array( ...$items, ...array_values( $this->parts ), ...( $this->bait ? array( $this->bait ) : array() ), ...$this->tackle );
	}

	/**
	 * Whether no gear is shown at all.
	 */
	public function is_empty(): bool {
		return ! $this->items();
	}

	/**
	 * Whether any item shown has a shop link.
	 */
	public function has_shop_link(): bool {
		return Public_Gear::any_has_shop_link( $this->items() );
	}

	/**
	 * Whether any item shown has an affiliate link, so the gear needs its disclosure.
	 */
	public function has_affiliate_link(): bool {
		return Public_Gear::any_has_affiliate_link( $this->items() );
	}
}
