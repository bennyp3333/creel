/**
 * Tests for a catch's combo line: the parts it holds, by name, with those that differ from the
 * combo's own marked changed.
 *
 * License: GPL-2.0-or-later
 */
import { describe, expect, it } from 'vitest';
import { comboLine } from './combo-line';

/**
 * The angler's gear, as Fill in is offered it: one combo with its own parts, and a second
 * leader to change to.
 */
const GEAR = {
	combo: [
		{
			id: 10,
			name: 'Combo 1',
			parts: { rod: 1, reel: 2, main_line: 3, leader: 4 },
		},
		{
			id: 11,
			name: 'Combo 2',
			parts: { rod: 1, reel: 2, main_line: 3, leader: 0 },
		},
	],
	rod: [ { id: 1, name: '7′ medium-light spinning rod' } ],
	reel: [ { id: 2, name: '2500 spinning reel' } ],
	line: [
		{ id: 3, name: '10 lb braid' },
		{ id: 4, name: '10 lb fluorocarbon' },
		{ id: 5, name: '12 lb fluorocarbon' },
	],
	bait: [],
	tackle: [],
};

/**
 * The line's parts as the angler reads them: each name, with a ● for a changed one.
 *
 * @param {import('./combo-line').ComboLine} line The line.
 * @return {string} The line's text.
 */
const read = ( line ) =>
	line.shown
		.map( ( shown ) => ( shown.changed ? '● ' : '' ) + shown.text )
		.join( ' · ' );

describe( 'comboLine', () => {
	it( 'lists the parts a combo brings, none of them changed', () => {
		const line = comboLine( { combo: 10, parts: null }, GEAR, {} );

		expect( read( line ) ).toBe(
			'7′ medium-light spinning rod · 2500 spinning reel · 10 lb braid · 10 lb fluorocarbon'
		);
		expect( line.changed ).toEqual( [] );
		expect( line.name ).toBe( 'Combo 1' );
		expect( line.held ).toEqual( {
			rod: 1,
			reel: 2,
			main_line: 3,
			leader: 4,
		} );
	} );

	it( 'marks a part changed for the catch', () => {
		const line = comboLine(
			{ combo: 10, parts: { rod: 1, reel: 2, main_line: 3, leader: 5 } },
			GEAR,
			{}
		);

		expect( read( line ) ).toBe(
			'7′ medium-light spinning rod · 2500 spinning reel · 10 lb braid · ● 12 lb fluorocarbon'
		);
		expect( line.changed ).toEqual( [ 'leader' ] );
	} );

	it( 'names a part taken off for the catch, marked', () => {
		const line = comboLine(
			{ combo: 10, parts: { rod: 1, reel: 2, main_line: 3, leader: 0 } },
			GEAR,
			{}
		);

		expect( read( line ) ).toBe(
			'7′ medium-light spinning rod · 2500 spinning reel · 10 lb braid · ● No leader'
		);
		expect( line.changed ).toEqual( [ 'leader' ] );
	} );

	it( 'leaves out a part neither the combo nor the catch has', () => {
		const line = comboLine(
			{ combo: 11, parts: { rod: 1, reel: 2, main_line: 3, leader: 0 } },
			GEAR,
			{}
		);

		expect( read( line ) ).toBe(
			'7′ medium-light spinning rod · 2500 spinning reel · 10 lb braid'
		);
	} );

	it( 'marks a part added that the combo doesn’t have', () => {
		const line = comboLine(
			{ combo: 11, parts: { rod: 1, reel: 2, main_line: 3, leader: 5 } },
			GEAR,
			{}
		);

		expect( read( line ) ).toBe(
			'7′ medium-light spinning rod · 2500 spinning reel · 10 lb braid · ● 12 lb fluorocarbon'
		);
	} );

	it( 'says so for a combo with no parts', () => {
		const line = comboLine(
			{ combo: 12, parts: { rod: 0, reel: 0, main_line: 0, leader: 0 } },
			{
				...GEAR,
				combo: [
					{
						id: 12,
						name: 'Bare combo',
						parts: { rod: 0, reel: 0, main_line: 0, leader: 0 },
					},
				],
			},
			{}
		);

		expect( read( line ) ).toBe( 'No parts' );
	} );

	it( 'names retired parts by the names given, and one not yet read as …', () => {
		const line = comboLine(
			{ combo: 10, parts: { rod: 7, reel: 8, main_line: 3, leader: 4 } },
			GEAR,
			{ 7: { name: 'Old surf rod' } }
		);

		expect( read( line ) ).toBe(
			'● Old surf rod · ● … · 10 lb braid · 10 lb fluorocarbon'
		);
		expect( line.changed ).toEqual( [ 'rod', 'reel' ] );
	} );

	it( 'marks nothing on a retired combo, whose own parts aren’t known', () => {
		const line = comboLine(
			{ combo: 20, parts: { rod: 1, reel: 2, main_line: 3, leader: 5 } },
			GEAR,
			{ 20: { name: 'Old combo' } }
		);

		expect( read( line ) ).toBe(
			'7′ medium-light spinning rod · 2500 spinning reel · 10 lb braid · 12 lb fluorocarbon'
		);
		expect( line.name ).toBe( 'Old combo' );
		expect( line.own ).toBeNull();
	} );

	it( 'has no line for a catch with no combo', () => {
		expect( comboLine( { combo: 0, parts: null }, GEAR, {} ) ).toBeNull();
	} );
} );
