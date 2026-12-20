<?php
/**
 * Size_Estimates class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * Size estimates: the standard-weight formulas that ship with creel (data/standard-weights.json,
 * built from the R package FSA's list; see its header), which formula a species takes, and how an
 * estimate rounds. A Size_Formula works the estimates out.
 */
final class Size_Estimates {

	/**
	 * A species' choice that takes its formula automatically: its list fish's, or one by its name.
	 */
	public const AUTOMATIC = '';

	/**
	 * A species' choice that turns its estimates off.
	 */
	public const OFF = 'off';

	/**
	 * The file's layout that this reader knows. A file in another gives no formulas.
	 */
	private const FORMAT = 1;

	/**
	 * Where a fish has sub-groups, the ones taken automatically, first found first.
	 */
	private const AUTOMATIC_GROUPS = array( 'overall', 'lotic' );

	/**
	 * Each file's formulas once read, by its path, so a page with many catches reads it once.
	 *
	 * @var array<string, array<string, array{formula: Size_Formula, names: string[], list: string[]}>>
	 */
	private static array $read = array();

	/**
	 * Takes a formula file.
	 *
	 * @param string $file The file's path.
	 */
	public function __construct( private readonly string $file ) {}

	/**
	 * The formulas creel ships with.
	 */
	public static function shipped(): self {
		return new self( CREEL_DIR . '/data/standard-weights.json' );
	}

	/**
	 * Every formula, as the file lists them: by fish, then sub-group.
	 *
	 * @return array<string, Size_Formula> The formulas, by ID.
	 */
	public function formulas(): array {
		return array_map( static fn( array $row ): Size_Formula => $row['formula'], $this->rows() );
	}

	/**
	 * The formula a species takes.
	 *
	 * @param string      $choice    The species' choice: AUTOMATIC, OFF or a formula's ID. A formula
	 *                               no longer in the file counts as AUTOMATIC.
	 * @param string|null $list_fish The list ID of the fish it came from on the species list, or
	 *                               null if it was added by hand.
	 * @param string[]    $names     Its names, for one added by hand: its own, then its other names.
	 * @return Size_Formula|null The formula, or null for none: a species from the list takes its list
	 *                           fish's (the overall sub-group where there is one, otherwise the
	 *                           rivers one), and one added by hand the one whose fish has one of its
	 *                           names.
	 */
	public function for_species( string $choice, ?string $list_fish, array $names ): ?Size_Formula {
		if ( self::OFF === $choice ) {
			return null;
		}
		$rows = $this->rows();
		if ( isset( $rows[ $choice ] ) ) {
			return $rows[ $choice ]['formula'];
		}

		$keys    = array_map( array( self::class, 'name_key' ), $names );
		$matches = array_filter(
			$rows,
			static fn( array $row ): bool => null === $list_fish
				? (bool) array_intersect( $keys, $row['names'] )
				: in_array( $list_fish, $row['list'], true )
		);
		foreach ( self::AUTOMATIC_GROUPS as $group ) {
			foreach ( $matches as $row ) {
				if ( $group === $row['formula']->group ) {
					return $row['formula'];
				}
			}
		}

		return $matches ? reset( $matches )['formula'] : null;
	}

	/**
	 * An estimated weight as it's shown: to the nearest 4 oz, or 0.1 kg.
	 *
	 * @param float  $kg     The estimate in kg.
	 * @param string $system The unit system it's shown in.
	 * @return float|null It rounded, in kg, or null if it rounds to nothing.
	 */
	public static function rounded_weight_kg( float $kg, string $system ): ?float {
		$step = Units::IMPERIAL === $system ? Units::KG_PER_POUND / 4 : 0.1;

		return self::rounded( $kg, $step );
	}

	/**
	 * An estimated length as it's shown: to the nearest 0.5 in, or 1 cm.
	 *
	 * @param float  $cm     The estimate in cm.
	 * @param string $system The unit system it's shown in.
	 * @return float|null It rounded, in cm, or null if it rounds to nothing.
	 */
	public static function rounded_length_cm( float $cm, string $system ): ?float {
		$step = Units::IMPERIAL === $system ? Units::CM_PER_INCH / 2 : 1.0;

		return self::rounded( $cm, $step );
	}

	/**
	 * A size to the nearest step.
	 *
	 * @param float $size The size.
	 * @param float $step The step.
	 * @return float|null It rounded, or null if it rounds to nothing.
	 */
	private static function rounded( float $size, float $step ): ?float {
		$steps = round( $size / $step );

		return $steps > 0 ? $steps * $step : null;
	}

	/**
	 * The file's formulas, with the names and list fish each is found by.
	 *
	 * @return array<string, array{formula: Size_Formula, names: string[], list: string[]}> By ID.
	 */
	private function rows(): array {
		if ( isset( self::$read[ $this->file ] ) ) {
			return self::$read[ $this->file ];
		}

		$file = is_readable( $this->file ) ? json_decode( (string) file_get_contents( $this->file ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- creel's own file, read as text.
		$rows = array();
		if ( is_array( $file ) && self::FORMAT === ( $file['format'] ?? null ) ) {
			foreach ( $file['formulas'] ?? array() as $row ) {
				$rows[ $row['id'] ] = array(
					'formula' => new Size_Formula( $row['id'], $row['fish'], $row['group'], (float) $row['a'], (float) $row['b'], (float) $row['q'], (int) $row['min'], null === $row['max'] ? null : (int) $row['max'] ),
					'names'   => array_map( array( self::class, 'name_key' ), array( $row['fish'], ...$row['names'] ) ),
					'list'    => $row['list'],
				);
			}
		}

		self::$read[ $this->file ] = $rows;

		return $rows;
	}

	/**
	 * A name as names are matched: in lower case, its spaces single.
	 *
	 * @param string $name The name.
	 */
	private static function name_key( string $name ): string {
		return (string) preg_replace( '/\s+/u', ' ', mb_strtolower( trim( $name ) ) );
	}
}
