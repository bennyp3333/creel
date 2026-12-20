/**
 * Tests for the editor's size estimates: the same worked fish as the PHP estimator's
 * (tests/support/size-estimates.json), then what the empty size field shows as the angler types.
 *
 * License: GPL-2.0-or-later
 */
import { readFileSync } from 'node:fs';
import { describe, expect, it } from 'vitest';
import { estimatesShown, lengthCm, weightKg } from './size-estimate';

const fixture = JSON.parse(
	readFileSync(
		new URL( '../../tests/support/size-estimates.json', import.meta.url ),
		'utf8'
	)
);

/**
 * The number of decimals that keeps a value within a tolerance, for toBeCloseTo.
 *
 * @param {number} tolerance The tolerance.
 * @return {number} The decimals.
 */
const decimals = ( tolerance ) => -Math.log10( 2 * tolerance );

describe( 'the worked fish, as the PHP estimator gives them', () => {
	it.each( fixture.fish )(
		'$formula: $fish, a weight from a length',
		( fish ) => {
			expect(
				weightKg( fixture.formulas[ fish.formula ], fish.length_cm )
			).toBeCloseTo(
				fish.weight_kg,
				decimals( fixture.tolerance.weight_kg )
			);
		}
	);

	it.each( fixture.fish )(
		'$formula: $fish, a length from a weight',
		( fish ) => {
			expect(
				lengthCm( fixture.formulas[ fish.formula ], fish.weight_kg )
			).toBeCloseTo(
				fish.length_cm,
				decimals( fixture.tolerance.length_cm )
			);
		}
	);

	it.each( fixture.out_of_range )( '$formula: none when $why', ( fish ) => {
		const formula = fixture.formulas[ fish.formula ];

		expect(
			undefined === fish.length_cm
				? lengthCm( formula, fish.weight_kg )
				: weightKg( formula, fish.length_cm )
		).toBeNull();
	} );
} );

describe( 'the estimate in the empty size field', () => {
	const bass = fixture.formulas[ 'largemouth-bass' ];

	it( 'shows the weight of a measured fish, to the nearest 4 oz, in pounds as the field takes them', () => {
		// 20 in weighs 4.69 lb.
		expect(
			estimatesShown( bass, { length: '20', weight: '' }, 'imperial' )
		).toEqual( { length: '', weight: '~4.75' } );
	} );

	it( 'shows the length of a weighed fish, to the nearest 0.5 in', () => {
		expect(
			estimatesShown( bass, { length: '', weight: '4.69' }, 'imperial' )
		).toEqual( { length: '~20', weight: '' } );
		expect(
			estimatesShown( bass, { length: '', weight: '5' }, 'imperial' )
		).toEqual( { length: '~20.5', weight: '' } );
	} );

	it( 'rounds to 0.1 kg and 1 cm on a metric site', () => {
		// 50.8 cm weighs 2.127 kg.
		expect(
			estimatesShown( bass, { length: '50.8', weight: '' }, 'metric' )
		).toEqual( { length: '', weight: '~2.1' } );
		expect(
			estimatesShown( bass, { length: '', weight: '2,127' }, 'metric' )
		).toEqual( { length: '~51', weight: '' } );
	} );

	it( 'shows nothing once both are typed, or neither, or with no formula', () => {
		expect(
			estimatesShown( bass, { length: '20', weight: '4' }, 'imperial' )
		).toEqual( { length: '', weight: '' } );
		expect(
			estimatesShown( bass, { length: '', weight: '' }, 'imperial' )
		).toEqual( { length: '', weight: '' } );
		expect(
			estimatesShown( null, { length: '20', weight: '' }, 'imperial' )
		).toEqual( { length: '', weight: '' } );
	} );

	it( 'shows nothing for what isn’t a size, a fish outside the formula’s range, or one that rounds to nothing', () => {
		expect(
			estimatesShown( bass, { length: '20 in', weight: '' }, 'imperial' )
		).toEqual( { length: '', weight: '' } );
		expect(
			estimatesShown( bass, { length: '5', weight: '' }, 'imperial' )
		).toEqual( { length: '', weight: '' } );
		const bluegill = { a: -5.374, b: 3.316, q: 0, min: 80, max: null };
		// A 4 in bluegill weighs about 0.6 oz.
		expect(
			estimatesShown( bluegill, { length: '4', weight: '' }, 'imperial' )
		).toEqual( { length: '', weight: '' } );
	} );
} );
