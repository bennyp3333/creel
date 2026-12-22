/**
 * Tests for fitting a fact card's value to its tile.
 *
 * License: GPL-2.0-or-later
 */
import { describe, expect, test } from 'vitest';
import { fit } from './fit';

/**
 * A value whose width follows its size, as a line of text's does.
 *
 * @param {number} fullWidth How wide it is at its full size, in px.
 * @param {number} [fixed]   How much of that doesn't shrink with it, in px.
 * @return {function(number): number} Its width at a percentage of its size.
 */
function aValue( fullWidth, fixed = 0 ) {
	return ( percent ) => fixed + ( ( fullWidth - fixed ) * percent ) / 100;
}

/**
 * A value fitted whole, at a percentage of its size.
 *
 * @param {number} percent The percentage.
 * @return {{percent: number, cut: boolean}} The fit.
 */
const whole = ( percent ) => ( { percent, cut: false } );

/** A value shrunk to 70% of its size and cut. */
const CUT = { percent: 70, cut: true };

describe( 'Fitting a value to its tile', () => {
	test( 'leaves a value that fits at its size, whole', () => {
		expect( fit( aValue( 120 ), 150 ) ).toEqual( whole( 100 ) );
		expect( fit( aValue( 150 ), 150 ) ).toEqual( whole( 100 ) );
	} );

	test( 'shrinks a value too wide for its tile to the largest whole percentage that fits', () => {
		expect( fit( aValue( 200 ), 170 ) ).toEqual( whole( 85 ) );
		expect( fit( aValue( 200 ), 171.9 ) ).toEqual( whole( 85 ) );
	} );

	test( 'shrinks a value no further than 70% of its size, cutting it if it’s still too wide', () => {
		expect( fit( aValue( 200 ), 140 ) ).toEqual( whole( 70 ) );
		expect( fit( aValue( 200 ), 139 ) ).toEqual( CUT );
		expect( fit( aValue( 400 ), 100 ) ).toEqual( CUT );
	} );

	test( 'finds the largest size that fits when the value’s width doesn’t shrink in step with it', () => {
		// 20 px of it stays as it is: at 85% it's 173 px, at 84% 171.2 px, at 83% 169.4 px.
		expect( fit( aValue( 200, 20 ), 170 ) ).toEqual( whole( 83 ) );
		// At 70% it's 146 px.
		expect( fit( aValue( 200, 20 ), 146 ) ).toEqual( whole( 70 ) );
		expect( fit( aValue( 200, 20 ), 145 ) ).toEqual( CUT );
	} );
} );
