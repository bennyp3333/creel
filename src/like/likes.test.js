/**
 * Tests for what a browser remembers it liked, and the likes route's addresses.
 *
 * License: GPL-2.0-or-later
 */
import { describe, expect, test } from 'vitest';
import {
	countsAddress,
	likeAddress,
	refusalMessage,
	remember,
	remembered,
} from './likes';

const ROUTE = 'https://fish.example/wp-json/creel/v1/likes';
const PLAIN_ROUTE = 'https://fish.example/?rest_route=/creel/v1/likes';

/**
 * A browser's storage, as localStorage holds it.
 *
 * @param {Object<string, string>} [items] What it holds.
 * @return {Storage} The storage.
 */
function aStorage( items = {} ) {
	const held = new Map( Object.entries( items ) );
	return {
		getItem: ( key ) => ( held.has( key ) ? held.get( key ) : null ),
		setItem: ( key, value ) => held.set( key, String( value ) ),
	};
}

/**
 * A browser's storage that refuses, as one with storage turned off does.
 *
 * @return {Storage} The storage.
 */
function aRefusingStorage() {
	return {
		getItem: () => {
			throw new Error( 'SecurityError' );
		},
		setItem: () => {
			throw new Error( 'QuotaExceededError' );
		},
	};
}

describe( 'What a browser remembers it liked', () => {
	test( 'is nothing at first', () => {
		expect( remembered( aStorage(), ROUTE ) ).toEqual( new Set() );
	} );

	test( 'is each record liked, until it’s unliked', () => {
		const storage = aStorage();
		remember( storage, ROUTE, 12, true );
		remember( storage, ROUTE, 40, true );
		expect( remembered( storage, ROUTE ) ).toEqual( new Set( [ 12, 40 ] ) );

		remember( storage, ROUTE, 12, false );
		expect( remembered( storage, ROUTE ) ).toEqual( new Set( [ 40 ] ) );
	} );

	test( 'is kept apart for each site', () => {
		const storage = aStorage();
		remember( storage, ROUTE, 12, true );
		expect(
			remembered(
				storage,
				'https://fish.example/lake/wp-json/creel/v1/likes'
			)
		).toEqual( new Set() );
	} );

	test( 'is nothing when storage holds something else, or refuses', () => {
		expect(
			remembered(
				aStorage( { [ `creel-liked ${ ROUTE }` ]: '{not json' } ),
				ROUTE
			)
		).toEqual( new Set() );
		expect(
			remembered(
				aStorage( { [ `creel-liked ${ ROUTE }` ]: '"12"' } ),
				ROUTE
			)
		).toEqual( new Set() );
		expect(
			remembered(
				aStorage( { [ `creel-liked ${ ROUTE }` ]: '[12,"x",-3,7]' } ),
				ROUTE
			)
		).toEqual( new Set( [ 12, 7 ] ) );
		expect( remembered( aRefusingStorage(), ROUTE ) ).toEqual( new Set() );
		expect( remembered( null, ROUTE ) ).toEqual( new Set() );
	} );

	test( 'isn’t kept by storage that refuses, without failing', () => {
		expect( () =>
			remember( aRefusingStorage(), ROUTE, 12, true )
		).not.toThrow();
		expect( () => remember( null, ROUTE, 12, true ) ).not.toThrow();
	} );
} );

describe( 'The likes route’s addresses', () => {
	test( 'ask for the counts of each record, by ID', () => {
		expect( countsAddress( ROUTE, [ 12, 40 ] ) ).toBe(
			'https://fish.example/wp-json/creel/v1/likes?ids=12%2C40'
		);
		expect( countsAddress( PLAIN_ROUTE, [ 12 ] ) ).toBe(
			'https://fish.example/?rest_route=%2Fcreel%2Fv1%2Flikes&ids=12'
		);
	} );

	test( 'like and unlike one record', () => {
		expect( likeAddress( ROUTE, 12 ) ).toBe(
			'https://fish.example/wp-json/creel/v1/likes/12'
		);
		expect( likeAddress( PLAIN_ROUTE, 12 ) ).toBe(
			'https://fish.example/?rest_route=%2Fcreel%2Fv1%2Flikes%2F12'
		);
	} );
} );

describe( 'What the Like button says when a like is refused', () => {
	const PAGE_WORDS = 'Too many likes from here. Try again in a minute.';

	test( 'is the page’s words past the allowance, whoever refused', () => {
		expect( refusalMessage( 429, PAGE_WORDS ) ).toBe( PAGE_WORDS );
	} );

	test( 'is nothing past the allowance on a page with no words for it', () => {
		expect( refusalMessage( 429, undefined ) ).toBe( '' );
	} );

	test( 'is nothing for any other refusal, so the button just stays as it was', () => {
		for ( const status of [ 0, 400, 403, 404, 500, 503 ] ) {
			expect( refusalMessage( status, PAGE_WORDS ) ).toBe( '' );
		}
	} );
} );
