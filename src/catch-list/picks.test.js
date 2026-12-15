/**
 * Tests for the Catch list sidebar's chosen catches.
 *
 * License: GPL-2.0-or-later
 */
import { describe, expect, test } from 'vitest';
import { isOneCatch, move, pick, recordLabel, unpick } from './picks';

describe( 'Picking a catch', () => {
	test( 'adds it after those picked before', () => {
		expect( pick( [ 12, 7 ], 30, false ) ).toEqual( [ 12, 7, 30 ] );
	} );

	test( 'leaves a catch already picked where it is', () => {
		expect( pick( [ 12, 7 ], 12, false ) ).toEqual( [ 12, 7 ] );
	} );

	test( 'for the Catch block, puts it in place of the one picked before', () => {
		expect( pick( [ 12 ], 30, true ) ).toEqual( [ 30 ] );
	} );
} );

test( 'unpicking a catch takes it out', () => {
	expect( unpick( [ 12, 7, 30 ], 7 ) ).toEqual( [ 12, 30 ] );
} );

describe( 'Moving a picked catch', () => {
	test( 'up swaps it with the one before', () => {
		expect( move( [ 12, 7, 30 ], 2, -1 ) ).toEqual( [ 12, 30, 7 ] );
	} );

	test( 'down swaps it with the one after', () => {
		expect( move( [ 12, 7, 30 ], 0, 1 ) ).toEqual( [ 7, 12, 30 ] );
	} );

	test( 'past either end leaves the order as it was', () => {
		expect( move( [ 12, 7 ], 0, -1 ) ).toEqual( [ 12, 7 ] );
		expect( move( [ 12, 7 ], 1, 1 ) ).toEqual( [ 12, 7 ] );
	} );
} );

test( 'the Catch block is a list of one chosen catch', () => {
	expect( isOneCatch( { source: 'chosen', count: 1 } ) ).toBe( true );
	expect( isOneCatch( { source: 'chosen', count: 0 } ) ).toBe( false );
	expect( isOneCatch( { source: 'featured', count: 1 } ) ).toBe( false );
} );

describe( 'A record in the pickers', () => {
	test( 'reads as its title, or a term as its name', () => {
		expect(
			recordLabel( {
				id: 12,
				title: { raw: 'Dawn walleye' },
				status: 'publish',
			} )
		).toBe( 'Dawn walleye' );
		expect( recordLabel( { id: 4, name: 'Walleye' } ) ).toBe( 'Walleye' );
	} );

	test( 'says when visitors won’t see it', () => {
		expect(
			recordLabel( {
				id: 12,
				title: { raw: 'Dawn walleye' },
				status: 'draft',
			} )
		).toBe( 'Dawn walleye (not published)' );
	} );

	test( 'with no title, reads as its number', () => {
		expect(
			recordLabel( { id: 12, title: { raw: '' }, status: 'publish' } )
		).toBe( '#12' );
	} );
} );
