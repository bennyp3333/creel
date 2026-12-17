/**
 * Tests for how the location field lists locations and what it holds as the pin moves. A location
 * the angler picked or typed is theirs; only an empty field, or one still holding the location
 * filled in for the pin, follows the pin.
 *
 * License: GPL-2.0-or-later
 */
import { describe, expect, it } from 'vitest';
import {
	afterPinMoved,
	distanceLabel,
	listedLabel,
	matching,
	suggestionNote,
	suggestPath,
} from './listing';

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

describe( 'suggestionNote', () => {
	it( 'says how far from the pin the suggested location has a catch', () => {
		expect( suggestionNote( REEF, 'en' ) ).toBe(
			'Suggested, as one of its catches was made 1.6 km from the pin.'
		);
	} );

	it( "says the suggestion is the fishing session's location when no catch is close", () => {
		expect(
			suggestionNote( { id: 3, name: 'Harbor', distance: null }, 'en' )
		).toBe( "Suggested: its fishing session's location." );
	} );

	it( 'says nothing with nothing suggested', () => {
		expect( suggestionNote( null, 'en' ) ).toBe( '' );
	} );
} );

describe( 'suggestPath', () => {
	it( 'asks about the position and the fishing session', () => {
		expect( suggestPath( { latitude: 30.5, longitude: -40.25 }, 12 ) ).toBe(
			'/creel/v1/locations/suggest?latitude=30.5&longitude=-40.25&session=12'
		);
	} );

	it( 'asks about the position alone outside a session', () => {
		expect( suggestPath( { latitude: 30.5, longitude: -40.25 }, 0 ) ).toBe(
			'/creel/v1/locations/suggest?latitude=30.5&longitude=-40.25'
		);
	} );

	it( 'asks about the session alone with no position', () => {
		expect( suggestPath( null, 12 ) ).toBe(
			'/creel/v1/locations/suggest?session=12'
		);
	} );

	it( 'has nothing to ask with neither', () => {
		expect( suggestPath( null, 0 ) ).toBeNull();
	} );
} );

describe( 'matching', () => {
	const listed = [
		{ id: 1, name: 'North Pier', distance: 200 },
		{ id: 2, name: 'Lac Édouard', distance: 900 },
		{ id: 3, name: 'The Reef', distance: 1600 },
		{ id: 4, name: 'Pier 9', distance: 2500 },
	];
	const names = ( found ) => found.map( ( located ) => located.name );

	it( 'lists every location, in order, when nothing is typed', () => {
		expect( matching( listed, '' ) ).toEqual( listed );
		expect( matching( listed, '   ' ) ).toEqual( listed );
	} );

	it( 'lists those whose name holds what is typed, nearest first as they came', () => {
		expect( names( matching( listed, 'pier' ) ) ).toEqual( [
			'North Pier',
			'Pier 9',
		] );
		expect( names( matching( listed, 'ree' ) ) ).toEqual( [ 'The Reef' ] );
	} );

	it( 'ignores case, accents and spaces around what is typed', () => {
		expect( names( matching( listed, ' EDOUARD ' ) ) ).toEqual( [
			'Lac Édouard',
		] );
		expect( names( matching( listed, 'lac éd' ) ) ).toEqual( [
			'Lac Édouard',
		] );
	} );

	it( 'lists nothing when no name holds it', () => {
		expect( matching( listed, 'Jetty' ) ).toEqual( [] );
	} );
} );
