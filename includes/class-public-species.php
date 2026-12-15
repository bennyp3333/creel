<?php
/**
 * Public_Species class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * What the public may see of a species, as Public_View::species() gives it.
 */
final class Public_Species {

	/**
	 * Holds what the public may see of a species.
	 *
	 * @param int      $id              The species' term ID.
	 * @param string   $name            Its name, as plain text.
	 * @param string   $scientific_name Its scientific name, or '' if it has none.
	 * @param string[] $other_names     Its other names, in the angler's order: "Also called".
	 * @param string   $description     Its description, as plain text, or '' if it has none.
	 * @param int      $photo           Its photo's attachment ID, or 0 if it has none.
	 * @param string   $slug            Its slug, as its address and the Catches page's filter have it.
	 */
	public function __construct(
		public readonly int $id,
		public readonly string $name,
		public readonly string $scientific_name,
		public readonly array $other_names,
		public readonly string $description,
		public readonly int $photo,
		public readonly string $slug,
	) {}
}
