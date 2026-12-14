/**
 * Tests for how the location field lists locations and what it holds as the pin moves. A location
 * the angler picked or typed is theirs; only an empty field, or one still holding the location
 * filled in for the pin, follows the pin.
 *
 * License: GPL-2.0-or-later
 */
import { describe, expect, it } from 'vitest';
import { afterPinMoved, distanceLabel, listedLabel } from './listing';

const REEF = { id: 7, name: 'The Reef', distance: 1600 };

describe( 'distanceLabel', () => {
	it( 'gives kilometres to a tenth under 10 km', () => {
		expect( distanceLabel( 213, 'en' ) ).toBe( '0.2 km' );
		expect( distanceLabel( 1600, 'en' ) ).toBe( '1.6 km' );
		expect( distanceLabel( 2000, 'en' ) ).toBe( '2.0 km' );
	} );

	it( 'gives whole kilometres from 10 km', () => {
		expect( distanceLabel( 12_345, 'en' ) ).toBe( '12 km' );
	} );

	it( "writes the number as the screen's language does", () => {
		expect( distanceLabel( 1600, 'de' ) ).toBe( '1,6 km' );
	} );
} );

describe( 'listedLabel', () => {
	it( 'gives a location with its distance', () => {
		expect(
			listedLabel( { name: 'McKinley Marina', distance: 213 }, 'en' )
		).toBe( 'McKinley Marina · 0.2 km' );
	} );

	it( 'gives just the name of a location with no distance', () => {
		expect(
			listedLabel( { name: 'McKinley Marina', distance: null }, 'en' )
		).toBe( 'McKinley Marina' );
	} );
} );

describe( 'afterPinMoved', () => {
	it( 'fills an empty field with the suggestion', () => {
		expect( afterPinMoved( '', null, REEF ) ).toEqual( {
			value: 'The Reef',
			filled: 'The Reef',
		} );
	} );

	it( 'leaves an empty field empty with nothing suggested', () => {
		expect( afterPinMoved( '', null, null ) ).toEqual( {
			value: '',
			filled: null,
		} );
	} );

	it( 'replaces the location filled in for where the pin was', () => {
		const moved = afterPinMoved( 'Old Pier', 'Old Pier', REEF );

		expect( moved ).toEqual( { value: 'The Reef', filled: 'The Reef' } );
	} );

	it( 'empties the location filled in for where the pin was when nothing is near the new place', () => {
		expect( afterPinMoved( 'Old Pier', 'Old Pier', null ) ).toEqual( {
			value: '',
			filled: null,
		} );
	} );

	it( 'keeps a location the angler picked or typed, even over the one filled in', () => {
		expect( afterPinMoved( 'Bob’s Pond', null, REEF ) ).toEqual( {
			value: 'Bob’s Pond',
			filled: null,
		} );
		expect( afterPinMoved( 'Bob’s Pond', 'Old Pier', REEF ) ).toEqual( {
			value: 'Bob’s Pond',
			filled: null,
		} );
	} );

	it( 'treats a field of spaces as empty', () => {
		expect( afterPinMoved( '  ', null, REEF ) ).toEqual( {
			value: 'The Reef',
			filled: 'The Reef',
		} );
	} );
} );
