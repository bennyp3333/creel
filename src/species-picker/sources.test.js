/**
 * Tests for the angler's recent species: the species picker's chips.
 *
 * License: GPL-2.0-or-later
 */
import { describe, expect, it } from 'vitest';
import { recentSpecies, markedUsed } from './sources';

/**
 * The angler's species, made up, as creel's species route gives them.
 */
const mine = [
	{ id: 31, name: 'Smallmouth Bass', last_used: '2026-06-14T11:00:00Z' },
	{ id: 32, name: 'Rock Bass', last_used: '2026-06-20T11:00:00Z' },
	{ id: 33, name: 'Yellow Perch', last_used: null },
];

describe( 'recentSpecies', () => {
	it( 'lists the species the angler gave to a catch, the latest first', () => {
		expect(
			recentSpecies( mine, 6 ).map( ( species ) => species.id )
		).toEqual( [ 32, 31 ] );
		expect(
			recentSpecies( mine, 1 ).map( ( species ) => species.id )
		).toEqual( [ 32 ] );
	} );
} );

describe( 'markedUsed', () => {
	it( 'puts a species just given to a catch first among the recent species', () => {
		const used = markedUsed( mine, 33, new Date( '2026-06-23T11:00:00Z' ) );

		expect(
			recentSpecies( used, 6 ).map( ( species ) => species.id )
		).toEqual( [ 33, 32, 31 ] );
		expect( mine[ 2 ].last_used, 'The list given is left as it was.' ).toBe(
			null
		);
	} );

	it( 'leaves the species as they are for none, or one not among them', () => {
		const when = new Date( '2026-06-23T11:00:00Z' );

		expect( markedUsed( mine, 0, when ) ).toEqual( mine );
		expect( markedUsed( mine, 99, when ) ).toEqual( mine );
	} );
} );
