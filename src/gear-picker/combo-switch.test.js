/**
 * Tests for what the Gear box fills in as its combo changes.
 *
 * License: GPL-2.0-or-later
 */
import { describe, expect, it } from 'vitest';

import { gearForCombo, knowsCombo } from './combo-switch';

const combos = [
	{
		name: 'Combo 4',
		parts: {
			rod: 'Tidecaster Rod',
			reel: 'Driftline 2500 Reel',
			main_line: '20 lb Braid',
			leader: '12 lb Fluoro Leader',
		},
	},
	{
		name: 'Combo 2',
		parts: { rod: 'Finesse Rod', reel: '', main_line: '', leader: '' },
	},
];

const noParts = { rod: '', reel: '', main_line: '', leader: '' };

const drawn = {
	combo: 'Combo 2',
	rod: 'Finesse Rod',
	reel: '',
	main_line: '',
	leader: '8 lb Fluoro Leader',
	bait: 'Ned Rig Worm',
	tackle: [ 'Split Shot' ],
};

// Combo 4 was used earlier in session 7, rigged with a heavier leader.
const recalled = {
	session: 7,
	combos: [
		{
			name: 'Combo 4',
			gear: {
				combo: 'Combo 4',
				rod: 'Tidecaster Rod',
				reel: 'Driftline 2500 Reel',
				main_line: '20 lb Braid',
				leader: '20 lb Fluoro Leader',
				bait: 'Paddle Shad',
				tackle: [ '3/8 oz Jig Head', 'Barrel Swivel' ],
			},
		},
	],
};

const box = { combos, drawn, recalled, session: '7' };

describe( 'the Gear box, as its combo changes', () => {
	it( "fills in a combo's parts, leaving the bait and tackle", () => {
		expect(
			gearForCombo( 'Combo 4', {
				...box,
				recalled: { session: 0, combos: [] },
			} )
		).toEqual( combos[ 0 ].parts );
	} );

	it( 'finds a combo whatever its case and spacing', () => {
		expect(
			gearForCombo( '  combo   4 ', {
				...box,
				recalled: { session: 0, combos: [] },
			} )
		).toEqual( combos[ 0 ].parts );
	} );

	it( "brings back the gear of a combo's latest catch in the session: parts as on that catch, bait and tackle", () => {
		const { combo, ...gear } = recalled.combos[ 0 ].gear;

		expect( gearForCombo( 'Combo 4', box ) ).toEqual( gear );
	} );

	it( 'brings back nothing from the session once another session is picked', () => {
		expect( gearForCombo( 'Combo 4', { ...box, session: '9' } ) ).toEqual(
			combos[ 0 ].parts
		);
		expect( gearForCombo( 'Combo 4', { ...box, session: '' } ) ).toEqual(
			combos[ 0 ].parts
		);
	} );

	it( 'brings back the session with no session field to pick another', () => {
		expect(
			gearForCombo( 'Combo 4', { ...box, session: null } ).leader
		).toBe( '20 lb Fluoro Leader' );
	} );

	it( 'puts back the gear as drawn when the combo drawn is picked again', () => {
		const { combo, ...gear } = drawn;

		expect( gearForCombo( 'combo 2', box ) ).toEqual( gear );
	} );

	it( 'empties the parts when the combo is emptied, leaving the bait and tackle', () => {
		expect( gearForCombo( '  ', box ) ).toEqual( noParts );
	} );

	it( 'empties the parts for a new combo, which has none yet', () => {
		expect( gearForCombo( 'Combo 9', box ) ).toEqual( noParts );
	} );
} );

describe( 'whether a combo typed so far is one the Gear box knows', () => {
	it( 'knows the current combos, those of the session and the one drawn', () => {
		expect( knowsCombo( 'Combo 4', box ) ).toBe( true );
		expect( knowsCombo( 'COMBO 2', { ...box, combos: [] } ) ).toBe( true );
		expect(
			knowsCombo( 'Combo 4', { ...box, combos: [], drawn: noParts } )
		).toBe( true );
	} );

	it( 'knows neither part of a name nor no name', () => {
		expect( knowsCombo( 'Combo', box ) ).toBe( false );
		expect( knowsCombo( '', box ) ).toBe( false );
	} );
} );
