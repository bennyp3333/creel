/**
 * Tests for the catch editor's bar: the catch's title as it follows the fields, its Draft or
 * Published label, and whether it can be published, and what it needs if it can't.
 *
 * License: GPL-2.0-or-later
 */
import { describe, expect, it } from 'vitest';
import { catchTitle, publishing, statusLabel } from './bar';

/**
 * A form as Fill in holds it (see fill-in.js), with only the fields the bar reads.
 *
 * @param {Object} [fields] Fields that differ from an empty catch's.
 * @return {Object} The form.
 */
const form = ( fields = {} ) => ( {
	species: 0,
	length: '',
	weight: '',
	title: '',
	date: '',
	...fields,
} );

describe( 'catchTitle', () => {
	it( 'shows the title the angler gave, over the one made', () => {
		expect(
			catchTitle( form( { species: 3, title: ' Opening day bass ' } ), {
				speciesName: 'Smallmouth Bass',
				units: 'imperial',
			} )
		).toBe( 'Opening day bass' );
	} );

	it( 'makes one from the species and length as creel does, in the site’s units', () => {
		expect(
			catchTitle(
				form( { species: 3, length: '17.25', weight: '3.3' } ),
				{
					speciesName: 'Smallmouth Bass',
					units: 'imperial',
				}
			)
		).toBe( 'Smallmouth Bass · 17.25 in' );
		expect(
			catchTitle( form( { species: 3, length: '45,50' } ), {
				speciesName: 'Walleye',
				units: 'metric',
			} )
		).toBe( 'Walleye · 45.5 cm' );
	} );

	it( 'takes the weight when the fish wasn’t measured: pounds and ounces to the nearest ounce, or kilograms', () => {
		const titled = ( weight, units ) =>
			catchTitle( form( { species: 3, weight } ), {
				speciesName: 'Walleye',
				units,
			} );

		expect( titled( '3.3', 'imperial' ) ).toBe( 'Walleye · 3 lb 5 oz' );
		expect( titled( '4', 'imperial' ) ).toBe( 'Walleye · 4 lb' );
		expect( titled( '0.25', 'imperial' ) ).toBe( 'Walleye · 4 oz' );
		expect( titled( '1.5', 'metric' ) ).toBe( 'Walleye · 1.5 kg' );
	} );

	it( 'makes do with the species or the size alone, and calls a catch with neither a new catch', () => {
		expect(
			catchTitle( form( { species: 3 } ), {
				speciesName: 'Rock Bass',
				units: 'imperial',
			} )
		).toBe( 'Rock Bass' );
		expect(
			catchTitle( form( { length: '9' } ), {
				speciesName: '',
				units: 'imperial',
			} )
		).toBe( '9 in' );
		expect(
			catchTitle( form( { length: 'about 9' } ), {
				speciesName: '',
				units: 'imperial',
			} )
		).toBe( 'New catch' );
	} );
} );

describe( 'statusLabel', () => {
	it( 'calls a catch Published or Draft, and one Add New made that was never saved Not saved yet', () => {
		expect( statusLabel( 'publish' ) ).toBe( 'Published' );
		expect( statusLabel( 'future' ) ).toBe( 'Published' );
		expect( statusLabel( 'draft' ) ).toBe( 'Draft' );
		expect( statusLabel( 'pending' ) ).toBe( 'Draft' );
		expect( statusLabel( 'auto-draft' ) ).toBe( 'Not saved yet' );
	} );
} );

describe( 'publishing', () => {
	const ready = form( { species: 3, date: '2026-12-11' } );

	it( 'offers Publish for a catch with a species and a date, and Update once it’s published', () => {
		expect( publishing( ready, 'draft' ) ).toEqual( {
			published: false,
			button: 'Publish',
			needs: '',
		} );
		expect( publishing( ready, 'auto-draft' ).button ).toBe( 'Publish' );
		expect( publishing( ready, 'publish' ) ).toEqual( {
			published: true,
			button: 'Update',
			needs: '',
		} );
	} );

	it( 'says what a catch needs before it can be published: a species first, then a date', () => {
		expect( publishing( form(), 'draft' ).needs ).toBe( 'Needs a species' );
		expect( publishing( form( { species: 3 } ), 'draft' ).needs ).toBe(
			'Needs a date'
		);
		// The site refuses to save a published catch without them, so Update needs them too.
		expect(
			publishing( form( { date: '2026-12-11' } ), 'publish' ).needs
		).toBe( 'Needs a species' );
	} );
} );
