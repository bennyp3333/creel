/**
 * Tests for the Personal best tick under Size: how it shows for the catch being filled in.
 *
 * License: GPL-2.0-or-later
 */
import { describe, expect, it } from 'vitest';
import { tickShown, withSpecies } from './personal-best';

/**
 * The form fields the tick goes by.
 *
 * @param {Object} [fields] Fields that differ: a walleye, not picked.
 * @return {Object} The form.
 */
const form = ( fields = {} ) => ( {
	species: 31,
	personalBest: false,
	...fields,
} );

/**
 * The catches route's personal_best field.
 *
 * @param {Object} [fields] Fields that differ: no pick of the angler's, and not creel's pick.
 * @return {Object} The field.
 */
const field = ( fields = {} ) => ( {
	hand_picked: false,
	creels_pick: false,
	standing_pick: null,
	beats_pick: false,
	...fields,
} );

const pick = {
	id: 12,
	title: 'Walleye · 22 in',
	date: 'April 4, 2026',
	link: 'https://example.com/wp-admin/post.php?post=12&action=edit',
};

describe( 'tickShown', () => {
	it( 'is greyed and ticked on creel’s pick', () => {
		expect(
			tickShown( form(), form(), field( { creels_pick: true } ) )
		).toEqual( { state: 'creels', pick: null } );
	} );

	it( 'is ticked on the angler’s pick, whatever creel would pick', () => {
		const picked = form( { personalBest: true } );
		expect( tickShown( picked, picked, field() ) ).toEqual( {
			state: 'hand',
			pick: null,
		} );
		expect(
			tickShown( picked, form(), field( { standing_pick: pick } ) ).state
		).toBe( 'hand' );
	} );

	it( 'gives the hint when the angler’s pick stands and this fish beats every other', () => {
		expect(
			tickShown(
				form(),
				form(),
				field( {
					creels_pick: true,
					standing_pick: pick,
					beats_pick: true,
				} )
			)
		).toEqual( { state: 'hint', pick } );
		expect(
			tickShown( form(), form(), field( { standing_pick: pick } ) )
		).toEqual( { state: 'none', pick: null } );
	} );

	it( 'gives no hint beside a pick never measured, nor shows creel’s while the angler’s stands', () => {
		expect(
			tickShown(
				form(),
				form(),
				field( { creels_pick: true, standing_pick: pick } )
			)
		).toEqual( { state: 'none', pick: null } );
	} );

	it( 'hands an unticked pick back to creel’s', () => {
		const stored = form( { personalBest: true } );
		expect(
			tickShown(
				form(),
				stored,
				field( { hand_picked: true, creels_pick: true } )
			).state
		).toBe( 'creels' );
		expect(
			tickShown( form(), stored, field( { hand_picked: true } ) ).state
		).toBe( 'none' );
	} );

	it( 'leaves creel out for a species picked but not yet saved, or none', () => {
		expect(
			tickShown(
				form( { species: 40 } ),
				form(),
				field( { creels_pick: true } )
			).state
		).toBe( 'none' );
		expect(
			tickShown(
				form( { species: 40, personalBest: true } ),
				form(),
				field()
			).state
		).toBe( 'hand' );
		expect(
			tickShown(
				form( { species: 0, personalBest: true } ),
				form( { species: 0 } ),
				field( { creels_pick: true } )
			).state
		).toBe( 'none' );
	} );

	it( 'reads a catch the route gave no field for as no one’s pick', () => {
		expect( tickShown( form(), form(), undefined ).state ).toBe( 'none' );
	} );
} );

describe( 'withSpecies', () => {
	it( 'unticks the angler’s pick as another species is picked, as saving would clear it', () => {
		expect(
			withSpecies( form( { personalBest: true, other: 'kept' } ), 40 )
		).toEqual( { species: 40, personalBest: false, other: 'kept' } );
	} );

	it( 'leaves the tick as it is for the same species', () => {
		expect( withSpecies( form( { personalBest: true } ), 31 ) ).toEqual(
			form( { personalBest: true } )
		);
	} );
} );
