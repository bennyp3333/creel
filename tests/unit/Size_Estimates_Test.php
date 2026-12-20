<?php
/**
 * Tests for size estimates.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Size_Estimates;
use Creel\Size_Formula;
use Creel\Units;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * A catch's missing length or weight, worked out by its species' standard-weight formula from the
 * figure the angler took, both ways, only within the formula's length range. The worked fish are
 * tests/support/size-estimates.json's, which the editor's estimator (size-estimate.test.js) is
 * checked against too.
 */
final class Size_Estimates_Test extends TestCase {

	/**
	 * The fish both estimators are checked against.
	 *
	 * @return array<string, mixed> The fixture.
	 */
	private static function fixture(): array {
		return json_decode( (string) file_get_contents( dirname( __DIR__ ) . '/support/size-estimates.json' ), true );
	}

	/**
	 * A formula of the fixture's.
	 *
	 * @param string $id Its ID.
	 */
	private static function formula( string $id ): Size_Formula {
		$numbers = self::fixture()['formulas'][ $id ];

		return new Size_Formula( $id, 'A fish', '', $numbers['a'], $numbers['b'], $numbers['q'], $numbers['min'], $numbers['max'] );
	}

	/**
	 * The fixture's worked fish.
	 *
	 * @return array<string, array{string, float, float}> The formula's ID, the length and the weight.
	 */
	public static function worked_fish(): array {
		$cases = array();
		foreach ( self::fixture()['fish'] as $fish ) {
			$cases[ $fish['formula'] . ', ' . $fish['fish'] ] = array( $fish['formula'], (float) $fish['length_cm'], (float) $fish['weight_kg'] );
		}

		return $cases;
	}

	/**
	 * The fixture's fish outside their formula's range.
	 *
	 * @return array<string, array{string, float|null, float|null}> The formula's ID, the length or null, and the weight or null.
	 */
	public static function out_of_range(): array {
		$cases = array();
		foreach ( self::fixture()['out_of_range'] as $fish ) {
			$cases[ $fish['formula'] . ', ' . $fish['why'] ] = array( $fish['formula'], $fish['length_cm'] ?? null, $fish['weight_kg'] ?? null );
		}

		return $cases;
	}

	/**
	 * A weight from a length.
	 *
	 * @dataProvider worked_fish
	 *
	 * @param string $formula   The formula's ID.
	 * @param float  $length_cm The fish's length.
	 * @param float  $weight_kg Its weight by the formula.
	 */
	public function test_a_weight_is_estimated_from_a_length( string $formula, float $length_cm, float $weight_kg ): void {
		$this->assertEqualsWithDelta( $weight_kg, self::formula( $formula )->weight_kg( $length_cm ), self::fixture()['tolerance']['weight_kg'] );
	}

	/**
	 * A length from a weight: the formula turned round.
	 *
	 * @dataProvider worked_fish
	 *
	 * @param string $formula   The formula's ID.
	 * @param float  $length_cm The fish's length by the formula.
	 * @param float  $weight_kg Its weight.
	 */
	public function test_a_length_is_estimated_from_a_weight( string $formula, float $length_cm, float $weight_kg ): void {
		$this->assertEqualsWithDelta( $length_cm, self::formula( $formula )->length_cm( $weight_kg ), self::fixture()['tolerance']['length_cm'] );
	}

	/**
	 * No estimate outside the formula's length range.
	 *
	 * @dataProvider out_of_range
	 *
	 * @param string     $formula   The formula's ID.
	 * @param float|null $length_cm The fish's length, or null to estimate it.
	 * @param float|null $weight_kg Its weight, or null to estimate it.
	 */
	public function test_there_is_no_estimate_outside_the_formula_s_range( string $formula, ?float $length_cm, ?float $weight_kg ): void {
		$formula = self::formula( $formula );

		$this->assertNull( null === $length_cm ? $formula->length_cm( (float) $weight_kg ) : $formula->weight_kg( $length_cm ) );
	}

	public function test_a_fish_with_one_figure_gets_the_other_estimated_and_one_with_both_gets_none(): void {
		$bass = self::formula( 'largemouth-bass' );

		$measured = $bass->estimates( 50.8, null );
		$this->assertNull( $measured['length_cm'] );
		$this->assertEqualsWithDelta( 2.1273, $measured['weight_kg'], 0.003 );
		$weighed = $bass->estimates( null, 2.1273 );
		$this->assertEqualsWithDelta( 50.8, $weighed['length_cm'], 0.05 );
		$this->assertNull( $weighed['weight_kg'] );
		$this->assertSame(
			array(
				'length_cm' => null,
				'weight_kg' => null,
			),
			$bass->estimates( 50.8, 1.9 )
		);
		$this->assertSame(
			array(
				'length_cm' => null,
				'weight_kg' => null,
			),
			$bass->estimates( null, null )
		);
	}

	/**
	 * The formulas creel ships.
	 */
	private static function shipped(): Size_Estimates {
		return new Size_Estimates( dirname( __DIR__, 2 ) . '/data/standard-weights.json' );
	}

	/**
	 * Species from the species list, by their list fish, and the formula each takes.
	 *
	 * @return array<string, array{string, string}> The list fish, then the formula's ID.
	 */
	public static function list_fish(): array {
		return array(
			'one formula'                         => array( 'itis:168160', 'largemouth-bass' ),
			'the overall sub-group (walleye)'     => array( 'itis:650173', 'walleye/overall' ),
			'the overall sub-group (muskellunge)' => array( 'itis:162144', 'muskellunge/overall' ),
			'the overall sub-group (brook trout)' => array( 'itis:162003', 'brook-trout/overall' ),
			'with no overall, rivers (rainbow)'   => array( 'itis:161989', 'rainbow-trout/lotic' ),
			'with no overall, rivers (brown)'     => array( 'itis:161997', 'brown-trout/lotic' ),
			'a fish on the list under two IDs'    => array( 'itis:168520', 'ruffe' ),
			'and under its other one'             => array( 'wikidata:Q187981', 'ruffe' ),
			'a fish FSA lists under two names'    => array( 'itis:623384', 'cisco' ),
			'one with a quadratic formula'        => array( 'itis:168470', 'european-perch' ),
		);
	}

	/**
	 * A species from the species list takes its list fish's formula.
	 *
	 * @dataProvider list_fish
	 *
	 * @param string $list_fish The species' list fish.
	 * @param string $formula   The formula it takes.
	 */
	public function test_a_species_from_the_list_takes_its_list_fish_s_formula( string $list_fish, string $formula ): void {
		$this->assertSame( $formula, self::shipped()->for_species( Size_Estimates::AUTOMATIC, $list_fish, array( 'Any name' ) )?->id );
	}

	public function test_a_species_from_the_list_never_takes_a_formula_by_name(): void {
		// Coho salmon has none; a grouper is called Rock Bass too.
		$this->assertNull( self::shipped()->for_species( Size_Estimates::AUTOMATIC, 'itis:161977', array( 'Coho Salmon' ) ) );
		$this->assertNull( self::shipped()->for_species( Size_Estimates::AUTOMATIC, 'itis:167697', array( 'Rock Bass', 'Spotted Cabrilla' ) ) );
	}

	/**
	 * Species added by hand, by their names, and the formula each takes.
	 *
	 * @return array<string, array{string[], string|null}> The species' names, its own first, then
	 *                                                     the formula's ID or null for none.
	 */
	public static function named_species(): array {
		return array(
			'Steelhead, rainbow trout\'s'         => array( array( 'Steelhead' ), 'rainbow-trout/lotic' ),
			'Tiger Muskie'                        => array( array( 'Tiger Muskie' ), 'tiger-muskellunge' ),
			'Saugeye'                             => array( array( 'Saugeye' ), 'saugeye' ),
			'Wiper'                               => array( array( 'Wiper' ), 'palmetto-bass' ),
			'a fish\'s own name, in any case'     => array( array( 'tiger  MUSKELLUNGE' ), 'tiger-muskellunge' ),
			'by one of the species\' other names' => array( array( 'Hybrid striper', 'Wiper' ), 'palmetto-bass' ),
			'a name no formula has'               => array( array( 'Coho Salmon' ), null ),
		);
	}

	/**
	 * A species added by hand takes a formula by name.
	 *
	 * @dataProvider named_species
	 *
	 * @param string[]    $names   The species' names.
	 * @param string|null $formula The formula it takes, or null for none.
	 */
	public function test_a_species_added_by_hand_takes_a_formula_by_name( array $names, ?string $formula ): void {
		$this->assertSame( $formula, self::shipped()->for_species( Size_Estimates::AUTOMATIC, null, $names )?->id );
	}

	public function test_a_species_can_pick_any_formula_and_sub_group_or_turn_estimates_off(): void {
		$estimates = self::shipped();

		$this->assertSame( 'rainbow-trout/lentic', $estimates->for_species( 'rainbow-trout/lentic', 'itis:161989', array( 'Rainbow Trout' ) )?->id );
		$this->assertSame( 'walleye/overall', $estimates->for_species( 'walleye/overall', null, array( 'Walleye x Sauger' ) )?->id, 'Even one with no formula of its own.' );
		$this->assertNull( $estimates->for_species( Size_Estimates::OFF, 'itis:168160', array( 'Largemouth Bass' ) ) );
		$this->assertSame( 'largemouth-bass', $estimates->for_species( 'no-such-formula', 'itis:168160', array( 'Largemouth Bass' ) )?->id, 'A pick no longer in the file falls back to the automatic one.' );
		foreach ( $estimates->formulas() as $id => $formula ) {
			$this->assertSame( $id, $estimates->for_species( $id, null, array() )?->id );
		}
	}

	public function test_the_worked_fish_use_the_formulas_creel_ships(): void {
		$shipped = self::shipped()->formulas();

		foreach ( self::fixture()['formulas'] as $id => $numbers ) {
			$this->assertArrayHasKey( $id, $shipped );
			$this->assertEquals( $numbers, $shipped[ $id ]->numbers(), "The fixture's {$id} should be the one in data/standard-weights.json." );
		}
	}

	public function test_creel_ships_about_a_hundred_formulas_for_total_length(): void {
		$formulas = self::shipped()->formulas();

		$this->assertGreaterThanOrEqual( 90, count( $formulas ) );
		$this->assertLessThanOrEqual( 110, count( $formulas ) );
		foreach ( $formulas as $formula ) {
			$this->assertGreaterThan( 0, $formula->weight_kg( ( $formula->max_mm ?? $formula->min_mm * 2 ) / 10 ), "{$formula->id} should give a weight across its range." );
			$this->assertGreaterThan( $formula->weight_kg( $formula->min_mm / 10 ), $formula->weight_kg( ( $formula->max_mm ?? $formula->min_mm * 2 ) / 10 ), "{$formula->id} should weigh a longer fish heavier." );
		}
	}

	/**
	 * Estimates and how they round, in each unit system.
	 *
	 * @return array<string, array{string, string, float, float|null}> The size (length or weight),
	 *                                                                  the unit system, the estimate
	 *                                                                  in cm or kg, and it rounded.
	 */
	public static function roundings(): array {
		return array(
			'3 lb 5 oz to 3 lb 4 oz'     => array( 'weight', Units::IMPERIAL, 1.4969, 3.25 * 0.45359237 ),
			'3 lb 7 oz to 3 lb 8 oz'     => array( 'weight', Units::IMPERIAL, 3.4375 * 0.45359237, 3.5 * 0.45359237 ),
			'2 oz to 4 oz'               => array( 'weight', Units::IMPERIAL, 2.1 / 16 * 0.45359237, 0.25 * 0.45359237 ),
			'1.4969 kg to 1.5 kg'        => array( 'weight', Units::METRIC, 1.4969, 1.5 ),
			'1.44 kg to 1.4 kg'          => array( 'weight', Units::METRIC, 1.44, 1.4 ),
			'60 g to 0.1 kg'             => array( 'weight', Units::METRIC, 0.06, 0.1 ),
			'1.5 oz to nothing'          => array( 'weight', Units::IMPERIAL, 1.5 / 16 * 0.45359237, null ),
			'40 g to nothing'            => array( 'weight', Units::METRIC, 0.04, null ),
			'20.3 in to 20.5 in'         => array( 'length', Units::IMPERIAL, 20.3 * 2.54, 20.5 * 2.54 ),
			'20.2 in to 20 in'           => array( 'length', Units::IMPERIAL, 20.2 * 2.54, 20 * 2.54 ),
			'52.4 cm to 52 cm'           => array( 'length', Units::METRIC, 52.4, 52.0 ),
			'52.6 cm to 53 cm'           => array( 'length', Units::METRIC, 52.6, 53.0 ),
			'none stays none (metric)'   => array( 'length', Units::METRIC, 0.0, null ),
			'none stays none (imperial)' => array( 'weight', Units::IMPERIAL, 0.0, null ),
		);
	}

	/**
	 * An estimate is rounded more coarsely than a typed figure: weights to the nearest 4 oz
	 * (0.1 kg), lengths to the nearest 0.5 in (1 cm). One that rounds to nothing isn't shown.
	 *
	 * @dataProvider roundings
	 *
	 * @param string     $size     length or weight.
	 * @param string     $system   The unit system.
	 * @param float      $estimate The estimate, in cm or kg.
	 * @param float|null $rounded  It rounded, or null for none.
	 */
	public function test_an_estimate_is_rounded_coarsely( string $size, string $system, float $estimate, ?float $rounded ): void {
		$shown = 'length' === $size ? Size_Estimates::rounded_length_cm( $estimate, $system ) : Size_Estimates::rounded_weight_kg( $estimate, $system );

		if ( null === $rounded ) {
			$this->assertNull( $shown );
		} else {
			$this->assertEqualsWithDelta( $rounded, $shown, 0.000001 );
		}
	}
}
