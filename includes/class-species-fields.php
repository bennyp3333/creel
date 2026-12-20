<?php
/**
 * Species_Fields class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * What creel has stored about one of the angler's species, as Species::get() reads it for its editors.
 */
final class Species_Fields {

	/**
	 * Holds a species' stored fields.
	 *
	 * @param int         $id              The species' term ID.
	 * @param string      $name            Its name, as plain text.
	 * @param string      $scientific_name Its scientific name, or '' if it has none.
	 * @param string[]    $other_names     Its other names, in the angler's order: searched, and shown as
	 *                                     "Also called".
	 * @param string|null $list_fish       The list ID of the species list's fish it came from, such as
	 *                                     itis:550562, or null if it was typed. It's kept out of sight.
	 * @param string      $description     Its description, as plain text, or '' if it has none.
	 * @param int         $photo           Its photo's attachment ID, or 0 if it has none.
	 * @param string      $size_estimates  The formula its size estimates use: Size_Estimates::AUTOMATIC,
	 *                                     Size_Estimates::OFF, or a formula's ID picked on its screen.
	 */
	public function __construct(
		public readonly int $id,
		public readonly string $name,
		public readonly string $scientific_name,
		public readonly array $other_names,
		public readonly ?string $list_fish,
		public readonly string $description,
		public readonly int $photo,
		public readonly string $size_estimates = Size_Estimates::AUTOMATIC,
	) {}

	/**
	 * The species' own names: its name, scientific name and other names, each one it has.
	 *
	 * @return string[]
	 */
	public function names(): array {
		return array_values( array_filter( array( $this->name, $this->scientific_name, ...$this->other_names ), static fn( string $name ): bool => '' !== $name ) );
	}
}
