/**
 * The Session list's cards at each number of columns, at a PC's size and a phone's: the cards
 * step down to fewer columns only where the list is too narrow for the number set, so none is
 * under about 150px wide and never fewer than two, each row's cards line up, and nothing spills.
 *
 * License: GPL-2.0-or-later
 */
import { test, expect } from './fixtures';
import {
	cardRows,
	cardsOutOfLine,
	fittingColumns,
	loadWholePage,
	spillingSideways,
} from './layout';

test.describe( 'Session cards', () => {
	test.beforeEach( async ( { page, journal } ) => {
		await page.goto( journal.sessionCards.url );
	} );

	test( 'step down to fit each number of columns, in rows that line up', async ( {
		page,
		journal,
	} ) => {
		const lists = page.locator( '.creel-session-cards' );
		await expect( lists ).toHaveCount( journal.sessionCards.columns.length );

		for ( const [ index, set ] of journal.sessionCards.columns.entries() ) {
			const { width, gap, rows } = await cardRows(
				lists.nth( index ),
				'creel-session-card',
			);
			const at = `The list set to ${ set } columns, ${ Math.round(
				width,
			) } px wide`;
			const columns = fittingColumns( width, gap, set );

			expect( rows[ 0 ], at ).toHaveLength( columns );
			expect(
				rows.slice( 0, -1 ).map( ( row ) => row.length ),
				`${ at }: every row but the last is full`,
			).toEqual( Array( rows.length - 1 ).fill( columns ) );
			expect( cardsOutOfLine( rows ), at ).toEqual( [] );
		}
	} );

	test( 'spill nothing sideways', async ( { page } ) => {
		await loadWholePage( page );
		expect( await spillingSideways( page ) ).toEqual( [] );
	} );
} );
