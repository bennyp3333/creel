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
 * each with its parts, then baits and terminal tackle in compartments, then what's also in the
 * bag: the rods, reels and lines not in an active combo, then other gear.
 */
final class Gear_List {

	/**
	 * The fewest pieces a kind needs for a compartment per type: one with fewer is one compartment.
	 */
	private const FEWEST_TO_SPLIT = 6;

	/**
	 * Holds the gear the public sees.
	 *
	 * @param Public_Gear[] $combos The active combos, with their parts, A to Z.
	 * @param Public_Gear[] $baits  The baits, the most catches first, then A to Z.
	 * @param Public_Gear[] $tackle The terminal tackle, in the baits' order.
	 * @param Public_Gear[] $rods   The rods not in an active combo, A to Z.
	 * @param Public_Gear[] $reels  The reels not in an active combo, A to Z.
	 * @param Public_Gear[] $lines  The lines not in an active combo, A to Z.
	 * @param Public_Gear[] $other  The other gear, A to Z.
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
	 * Baits or terminal tackle in the Gear page's compartments: one per type, A to Z, with the
	 * pieces that have no type last; or one named for the kind, whose pieces each show their type,
	 * for a kind with under six pieces, or whose pieces all have the same type or none. Each keeps
	 * the pieces' order.
	 *
	 * @param string $kind bait or tackle.
	 * @return array<int, array{kind: string, name: string, items: Public_Gear[], with_types: bool}>
	 *         The compartments, none for a kind with no pieces: each one's kind, its name, its
	 *         pieces, and whether each piece shows its type.
	 */
	public function compartments( string $kind ): array {
		$items = 'bait' === $kind ? $this->baits : $this->tackle;
		$names = self::names( $kind );

		$by_type = array();
		foreach ( $items as $item ) {
			$by_type[ $item->type ][] = $item;
		}
		if ( count( $items ) < self::FEWEST_TO_SPLIT || count( $by_type ) < 2 ) {
			return $items ? array( self::compartment( $kind, $names['heading'], $items, true ) ) : array();
		}

		uksort(
			$by_type,
			static fn( int|string $a, int|string $b ): int => match ( true ) {
				'' === (string) $a => 1,
				'' === (string) $b => -1,
				default            => strnatcasecmp( (string) $a, (string) $b ),
			}
		);
		$named = array();
		foreach ( $by_type as $type => $typed ) {
			$named[] = self::compartment( $kind, '' === (string) $type ? $names['untyped'] : (string) $type, $typed, false );
		}

		return $named;
	}

	/**
	 * The heading of a kind on the Gear page, and the name of its compartment when it's one.
	 *
	 * @param string $kind bait or tackle.
	 */
	public static function heading( string $kind ): string {
		return self::names( $kind )['heading'];
	}

	/**
	 * What's also in the bag, which closes the Gear page: the rods, reels and lines not in an
	 * active combo, then other gear, A to Z within each kind.
	 *
	 * @return Public_Gear[]
	 */
	public function also_in_the_bag(): array {
		return array( ...$this->rods, ...$this->reels, ...$this->lines, ...$this->other );
	}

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

		return array( ...$items, ...$this->baits, ...$this->tackle, ...$this->also_in_the_bag() );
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
		return Public_Gear::any_has_shop_link( $this->items() );
	}

	/**
	 * Whether any item the list shows has an affiliate link, so the list needs its disclosure.
	 */
	public function has_affiliate_link(): bool {
		return Public_Gear::any_has_affiliate_link( $this->items() );
	}

	/**
	 * What the Gear page calls a kind, and its pieces with no type.
	 *
	 * @param string $kind bait or tackle.
	 * @return array{heading: string, untyped: string}
	 */
	private static function names( string $kind ): array {
		return 'bait' === $kind
			? array(
				'heading' => __( 'Baits', 'creel' ),
				'untyped' => __( 'Other baits', 'creel' ),
			)
			: array(
				'heading' => __( 'Terminal tackle', 'creel' ),
				'untyped' => __( 'Other tackle', 'creel' ),
			);
	}

	/**
	 * A compartment.
	 *
	 * @param string        $kind       What its pieces are: bait or tackle.
	 * @param string        $name       Its name.
	 * @param Public_Gear[] $items      Its pieces.
	 * @param bool          $with_types Whether each piece shows its type.
	 * @return array{kind: string, name: string, items: Public_Gear[], with_types: bool}
	 */
	private static function compartment( string $kind, string $name, array $items, bool $with_types ): array {
		return array(
			'kind'       => $kind,
			'name'       => $name,
			'items'      => $items,
			'with_types' => $with_types,
		);
	}
}
