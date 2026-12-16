/**
 * Tests for the order of the story's Add Media window.
 *
 * License: GPL-2.0-or-later
 */
import { describe, expect, test } from 'vitest';
import { ORDER, storyFirst } from './first';

/**
 * A file as WordPress's window holds it.
 *
 * @param {string}      name  Its name, as WordPress's stand-in order compares it.
 * @param {number|void} place Its place among the files listed first, if it's one of them.
 */
const file = ( name, place ) => ( {
	get: ( key ) => ( { name, [ ORDER ]: place } )[ key ],
} );

/**
 * Sorts files as the window would, with WordPress's own order standing in as by name.
 *
 * @param {Object[]} files The files.
 * @param {Object}   props The window's query, such as its orderby.
 * @return {string[]} Their names, in order.
 */
const sorted = ( files, props = { orderby: 'date', order: 'DESC' } ) => {
	const byWordPress = ( a, b ) =>
		a.get( 'name' ).localeCompare( b.get( 'name' ) );
	const collection = { props: { get: ( key ) => props[ key ] } };
	const compare = storyFirst( byWordPress ).bind( collection );

	return [ ...files ].sort( compare ).map( ( each ) => each.get( 'name' ) );
};

describe( 'The story’s window', () => {
	test( 'lists the files with a place first, by their places, then the rest as WordPress does', () => {
		expect(
			sorted( [
				file( 'a-library-photo' ),
				file( 'a-catchs-photo', 2 ),
				file( 'b-library-photo' ),
				file( 'the-sessions-newest', 0 ),
				file( 'the-sessions-oldest', 1 ),
			] )
		).toEqual( [
			'the-sessions-newest',
			'the-sessions-oldest',
			'a-catchs-photo',
			'a-library-photo',
			'b-library-photo',
		] );
	} );

	test( 'leaves files with the same place, such as one just uploaded, to WordPress', () => {
		expect(
			sorted( [ file( 'b-before', 0 ), file( 'a-uploaded', 0 ) ] )
		).toEqual( [ 'a-uploaded', 'b-before' ] );
	} );

	test( 'leaves every other order to WordPress, such as Uploaded to this post', () => {
		expect(
			sorted( [ file( 'b-placed', 0 ), file( 'a-other' ) ], {
				orderby: 'menuOrder',
				order: 'ASC',
			} )
		).toEqual( [ 'a-other', 'b-placed' ] );
		expect(
			sorted( [ file( 'b-placed', 0 ), file( 'a-other' ) ], {
				orderby: 'date',
				order: 'ASC',
			} )
		).toEqual( [ 'a-other', 'b-placed' ] );
	} );
} );
