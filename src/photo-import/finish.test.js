/**
 * Tests for Finish catches' list: read whole, page by page, and its ready catches published one
 * at a time.
 *
 * License: GPL-2.0-or-later
 */
import { describe, expect, it } from 'vitest';
import { draftSessionsOf, publishAll, readAll } from './finish';

/**
 * A route that gives a list in pages, and notes which pages it was asked for.
 *
 * @param {number[]} list    The list.
 * @param {number}   perPage How many it gives a page.
 * @return {{readPage: (page: number) => Promise<Object>, asked: number[]}} The route, and the pages asked for.
 */
function pagedRoute( list, perPage ) {
	const asked = [];

	return {
		asked,
		readPage: async ( page ) => {
			asked.push( page );

			return {
				items: list.slice( ( page - 1 ) * perPage, page * perPage ),
				totalPages: Math.max( 1, Math.ceil( list.length / perPage ) ),
			};
		},
	};
}

describe( 'readAll', () => {
	it( 'reads every page, in order', async () => {
		const route = pagedRoute( [ 1, 2, 3, 4, 5, 6, 7 ], 3 );

		expect( await readAll( route.readPage ) ).toEqual( [
			1, 2, 3, 4, 5, 6, 7,
		] );
		expect( route.asked ).toEqual( [ 1, 2, 3 ] );
	} );

	it( 'reads one page of an empty list', async () => {
		const route = pagedRoute( [], 3 );

		expect( await readAll( route.readPage ) ).toEqual( [] );
		expect( route.asked ).toEqual( [ 1 ] );
	} );

	it( 'fails as the route does', async () => {
		const failure = new Error( 'The connection to the site was lost.' );

		await expect(
			readAll( async ( page ) => {
				if ( 2 === page ) {
					throw failure;
				}
				return { items: [ 1 ], totalPages: 2 };
			} )
		).rejects.toBe( failure );
	} );
} );

describe( 'publishAll', () => {
	it( 'publishes each catch in turn, never two at once, and says how far it is', async () => {
		const events = [];
		let publishing = 0;
		const publish = async ( catchId ) => {
			publishing++;
			events.push( `start ${ catchId }, ${ publishing } at once` );
			await Promise.resolve();
			publishing--;
		};

		const result = await publishAll( [ 11, 12, 13 ], publish, ( done ) =>
			events.push( `${ done } done` )
		);

		expect( events ).toEqual( [
			'start 11, 1 at once',
			'1 done',
			'start 12, 1 at once',
			'2 done',
			'start 13, 1 at once',
			'3 done',
		] );
		expect( result ).toEqual( { published: [ 11, 12, 13 ], failed: [] } );
	} );

	it( 'goes on past a catch that fails, and says why it failed', async () => {
		const publish = async ( catchId ) => {
			if ( 12 === catchId ) {
				throw new Error( 'A catch needs a species to be published.' );
			}
		};

		expect( await publishAll( [ 11, 12, 13 ], publish ) ).toEqual( {
			published: [ 11, 13 ],
			failed: [
				{
					id: 12,
					message: 'A catch needs a species to be published.',
				},
			],
		} );
	} );

	it( 'says a catch failed even when the site gave no reason', async () => {
		const publish = async () => {
			throw {};
		};

		expect( await publishAll( [ 11 ], publish ) ).toEqual( {
			published: [],
			failed: [ { id: 11, message: '' } ],
		} );
	} );
} );

describe( 'draftSessionsOf', () => {
	const listed = [
		{ id: 11, session: 7, session_draft: true },
		{ id: 12, session: 7, session_draft: true },
		{ id: 13, session: 8, session_draft: false },
		{ id: 14, session: 0, session_draft: false },
		{ id: 15, session: 9, session_draft: true },
	];

	it( "gives each draft session of the catches published once, in the list's order", () => {
		expect( draftSessionsOf( listed, [ 11, 12, 13, 14, 15 ] ) ).toEqual( [
			7, 9,
		] );
	} );

	it( "leaves out the sessions of catches that weren't published", () => {
		expect( draftSessionsOf( listed, [ 12, 13 ] ) ).toEqual( [ 7 ] );
		expect( draftSessionsOf( listed, [] ) ).toEqual( [] );
	} );
} );
