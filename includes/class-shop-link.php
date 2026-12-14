<?php
/**
 * Shop_Link class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * A shop link: where a gear item can be bought, labelled with the shop's name. An affiliate link
 * earns the angler a commission, and readers always see it marked as a paid link.
 */
final class Shop_Link {

	/**
	 * Holds a shop link.
	 *
	 * @param string $shop      The shop's name, such as Bass Pro Shops.
	 * @param string $address   The link's address, exactly as the angler pasted it: an http or https
	 *                          address.
	 * @param bool   $affiliate Whether it's an affiliate link.
	 */
	public function __construct(
		public readonly string $shop,
		public readonly string $address,
		public readonly bool $affiliate,
	) {}
}
