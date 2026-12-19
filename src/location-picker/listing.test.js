/**
 * Tests for what the location field says of the location suggested for a catch.
 *
 * License: GPL-2.0-or-later
 */
import { describe, expect, it } from 'vitest';
import { distanceLabel, suggestionNote } from './listing';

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
