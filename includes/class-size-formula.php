<?php
/**
 * Size_Formula class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * One standard-weight formula of data/standard-weights.json (see Size_Estimates): the weight of a
 * well-fed fish of a total length, as log10(W) = a + b × log10(L) + q × log10(L)², in grams and
 * millimetres, for lengths from its minimum to its maximum. Most have no q, which makes it the
 * plain W = 10^a × L^b.
 *
 * The editor works out the same estimates (src/photo-import/size-estimate.js), and both are
 * checked against tests/support/size-estimates.json.
 */
final class Size_Formula {

	/**
	 * Holds a formula.
	 *
	 * @param string   $id     Its ID in the file, such as rainbow-trout/lotic, kept by a species that picks it.
	 * @param string   $fish   The fish it's for, as FSA names it, such as Rainbow Trout.
	 * @param string   $group  Its sub-group, such as lotic, or '' for none.
	 * @param float    $a      Its a.
	 * @param float    $b      Its b.
	 * @param float    $q      Its q, 0 for none.
	 * @param int      $min_mm The shortest total length it holds for, in mm.
	 * @param int|null $max_mm The longest, or null for no limit.
	 */
	public function __construct(
		public readonly string $id,
		public readonly string $fish,
		public readonly string $group,
		public readonly float $a,
		public readonly float $b,
		public readonly float $q,
		public readonly int $min_mm,
		public readonly ?int $max_mm,
	) {}

	/**
	 * The weight of a well-fed fish of a length.
	 *
	 * @param float $length_cm The fish's total length in cm.
	 * @return float|null Its weight in kg, or null if the length is outside the formula's range.
	 */
	public function weight_kg( float $length_cm ): ?float {
		$length_mm = $length_cm * 10;
		if ( ! $this->holds_for( $length_mm ) ) {
			return null;
		}
		$x = log10( $length_mm );

		return 10 ** ( $this->a + $this->b * $x + $this->q * $x * $x ) / 1000;
	}

	/**
	 * The length of a well-fed fish of a weight: the formula turned round. With q, log10(L) is the
	 * root of q·x² + b·x + (a − log10(W)) = 0 on the side where weight grows with length, written
	 * so that it's also the plain one's −c ÷ b when q is 0.
	 *
	 * @param float $weight_kg The fish's weight in kg.
	 * @return float|null Its total length in cm, or null if that's outside the formula's range.
	 */
	public function length_cm( float $weight_kg ): ?float {
		if ( $weight_kg <= 0 ) {
			return null;
		}
		$c            = $this->a - log10( $weight_kg * 1000 );
		$discriminant = $this->b * $this->b - 4 * $this->q * $c;
		if ( $discriminant < 0 || $this->b + sqrt( $discriminant ) <= 0 ) {
			return null;
		}
		$length_mm = 10 ** ( -2 * $c / ( $this->b + sqrt( $discriminant ) ) );

		return $this->holds_for( $length_mm ) ? $length_mm / 10 : null;
	}

	/**
	 * The estimates for a fish with only one of its length and weight: the other, worked out from it.
	 *
	 * @param float|null $length_cm The fish's length in cm, or null if it wasn't measured.
	 * @param float|null $weight_kg Its weight in kg, or null if it wasn't weighed.
	 * @return array{length_cm: float|null, weight_kg: float|null} The estimated length and weight,
	 *                                                             each null where it was taken or
	 *                                                             can't be worked out.
	 */
	public function estimates( ?float $length_cm, ?float $weight_kg ): array {
		return array(
			'length_cm' => null === $length_cm && null !== $weight_kg ? $this->length_cm( $weight_kg ) : null,
			'weight_kg' => null === $weight_kg && null !== $length_cm ? $this->weight_kg( $length_cm ) : null,
		);
	}

	/**
	 * The formula as the editor works it out (src/photo-import/size-estimate.js).
	 *
	 * @return array{a: float, b: float, q: float, min: int, max: int|null}
	 */
	public function numbers(): array {
		return array(
			'a'   => $this->a,
			'b'   => $this->b,
			'q'   => $this->q,
			'min' => $this->min_mm,
			'max' => $this->max_mm,
		);
	}

	/**
	 * Whether the formula holds for a length.
	 *
	 * @param float $length_mm The total length in mm.
	 */
	private function holds_for( float $length_mm ): bool {
		return $length_mm > 0 && $length_mm >= $this->min_mm && ( null === $this->max_mm || $length_mm <= $this->max_mm );
	}
}
