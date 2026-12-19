/**
 * The Catch list's Photo cards at each number of columns, at a PC's size and a phone's: the cards
 * step down to fewer columns only where the list is too narrow for the number set, so none is
 * under about 150px wide and never fewer than two, each row's cards line up, and nothing spills.
 *
 * License: GPL-2.0-or-later
 */
import { test, expect } from './fixtures';
import { loadWholePage, spillingSideways } from './layout';

/**
 * How wide a card may be at the least, in pixels, but for the two columns every list keeps.
 */
const NARROWEST = 150;

/**
 * How many columns a list of cards should show: as many as fit at the narrowest, up to the number
 * set, and never fewer than two.
 *
 * @param {number} width How wide the list is.
 * @param {number} gap   The gap between its columns.
 * @param {number} set   The number of columns it's set to.
 * @return {number} How many columns.
 */
function fitting( width, gap, set ) {
	return Math.max(
		2,
		Math.min( set, Math.floor( ( width + gap ) / ( NARROWEST + gap ) ) ),
	);
}

/**
 * A list of cards as it's laid out: its width, its gap, and its cards in rows, each card's box
 * with the boxes of its text over the photo: its top corners, and each line of its foot.
 *
 * @param {import('@playwright/test').Locator} list The list.
 * @return {Promise<{width: number, gap: number, rows: Object[][]}>} The layout.
 */
async function layoutOf( list ) {
	const { width, gap, cards } = await list.evaluate( ( element ) => {
		const box = ( part ) => {
			const { top, bottom, left, right } = part.getBoundingClientRect();
			return { top, bottom, left, right };
		};
		return {
			width: element.getBoundingClientRect().width,
			gap: parseFloat( window.getComputedStyle( element ).columnGap ),
			cards: [ ...element.children ].map( ( card ) => ( {
				...box( card ),
				corner: box( card.querySelector( '.creel-catch-card-top' ) ),
				lines: [
					...card.querySelectorAll( '.creel-catch-card-foot > *' ),
				].map( box ),
			} ) ),
		};
	} );

	const rows = [];
	for ( const card of cards ) {
		const row = rows.find(
			( [ first ] ) => Math.abs( first.top - card.top ) < 1,
		);
		if ( row ) {
			row.push( card );
		} else {
			rows.push( [ card ] );
		}
	}

	return { width, gap, rows };
}

/**
 * What's out of line in rows of cards: a card whose foot isn't level with its row's first, whose
 * text pokes off it, or whose foot runs over its top corners. An empty list means nothing.
 *
 * @param {Object[][]} rows The cards, in rows.
 * @return {string[]} What's out of line, such as "row 2, card 3: its text pokes off it".
 */
function outOfLine( rows ) {
	const found = [];
	for ( const [ number, row ] of rows.entries() ) {
		for ( const [ place, card ] of row.entries() ) {
			const where = `row ${ number + 1 }, card ${ place + 1 }`;
			if ( Math.abs( card.bottom - row[ 0 ].bottom ) >= 1 ) {
				found.push( `${ where }: its foot isn't level with the row's` );
			}
			const off = [ card.corner, ...card.lines ].some(
				( text ) =>
					text.top < card.top - 1 ||
					text.bottom > card.bottom + 1 ||
					text.left < card.left - 1 ||
					text.right > card.right + 1,
			);
			if ( off ) {
				found.push( `${ where }: its text pokes off it` );
			}
			if ( card.lines.length && card.lines[ 0 ].top < card.corner.bottom - 1 ) {
				found.push( `${ where }: its foot runs over its top corners` );
			}
		}
	}
	return found;
}

test.describe( 'Catch cards', () => {
	test.beforeEach( async ( { page, journal } ) => {
		await page.goto( journal.catchCards.url );
	} );

	test( 'step down to fit each number of columns, in rows that line up', async ( {
		page,
		journal,
	} ) => {
		const lists = page.locator( '.creel-catch-cards' );
		await expect( lists ).toHaveCount( journal.catchCards.columns.length );

		for ( const [ index, set ] of journal.catchCards.columns.entries() ) {
			const { width, gap, rows } = await layoutOf( lists.nth( index ) );
			const at = `The list set to ${ set } columns, ${ Math.round(
				width,
			) } px wide`;
			const columns = fitting( width, gap, set );

			expect( rows[ 0 ], at ).toHaveLength( columns );
			expect(
				rows.slice( 0, -1 ).map( ( row ) => row.length ),
				`${ at }: every row but the last is full`,
			).toEqual( Array( rows.length - 1 ).fill( columns ) );
			expect( outOfLine( rows ), at ).toEqual( [] );
		}
	} );

	test( 'spill nothing sideways', async ( { page } ) => {
		await loadWholePage( page );
		expect( await spillingSideways( page ) ).toEqual( [] );
	} );
} );
