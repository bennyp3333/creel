/**
 * The Catch list's List display as a visitor sees it, on WordPress's default block theme: the
 * sample page's two lists of the same catches, the first in the content column and the second
 * wide, one at a location too long for a phone's line. On a phone, in each card style, nothing
 * spills sideways, each list's rows are one column in one card, each photo is a square, and each
 * row's date and location keep to one line, and a personal best's trophy sits after its made
 * title, at text size. On a PC, the wide list shows two columns of rows and the content column's one.
 *
 * A card style is the class WordPress prints on the rows' card for a style picked on the block:
 * it's put on the page in the browser, so the page stays as it is for other tests.
 *
 * License: GPL-2.0-or-later
 */
import { test, expect } from './fixtures';
import { loadWholePage, spillingSideways } from './layout';

const CARD_STYLES = [ 'tint', 'outline', 'accent' ];

/**
 * Puts every list's rows in a card style, as WordPress prints a style picked on each block.
 *
 * @param {string} style The card style: tint, outline or accent.
 */
function putInCardStyle( style ) {
	for ( const card of document.querySelectorAll( '.creel-catch-rows' ) ) {
		card.classList.remove( 'is-style-tint', 'is-style-outline', 'is-style-accent' );
		card.classList.add( `is-style-${ style }` );
	}
}

/**
 * Where each Catch list on the page draws its rows, rounded to the pixel.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @return {Promise<Array<Object>>} Each list's card (its box) and its rows in order (each one's
 *                                  box, its photo's, its text's, and its date and location line's
 *                                  height and line height).
 */
function lists( page ) {
	return page.evaluate( () => {
		const box = ( element ) => {
			const { left, top, width, height, right, bottom } = element.getBoundingClientRect();
			return Object.fromEntries(
				Object.entries( { left, top, width, height, right, bottom } ).map( ( [ side, value ] ) => [ side, Math.round( value ) ] ),
			);
		};
		return [ ...document.querySelectorAll( '.wp-block-creel-catch-list' ) ].map( ( list ) => {
			const card = list.querySelector( '.creel-catch-rows' );
			return {
				card: box( card ),
				rows: [ ...card.children ].map( ( row ) => {
					const facts = row.querySelector( '.creel-catch-row-facts' );
					const text = window.getComputedStyle( facts );
					return {
						...box( row ),
						photo: box( row.querySelector( '.creel-catch-row-photo' ) ),
						text: box( row.querySelector( '.creel-catch-row-text' ) ),
						facts: {
							height: facts.getBoundingClientRect().height,
							// A line height of "normal" is about 1.2 times the text.
							lineHeight: parseFloat( text.lineHeight ) || ( 1.2 * parseFloat( text.fontSize ) ),
						},
					};
				} ),
			};
		} );
	} );
}

/**
 * Each personal best's trophy in the rows, as it's drawn: its box, the last line of the made title
 * it follows, and the title's text size.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @return {Promise<Array<Object>>} Each trophy.
 */
function trophies( page ) {
	return page.evaluate( () =>
		[ ...document.querySelectorAll( '.creel-catch-row-title .creel-icon-trophy' ) ].map( ( trophy ) => {
			const title = trophy.closest( '.creel-catch-row-title' );
			const words = document.createRange();
			words.setStart( title, 0 );
			words.setEndBefore( trophy );
			const lines = [ ...words.getClientRects() ].filter( ( line ) => line.width > 0 );
			const { top, bottom, left, height } = trophy.getBoundingClientRect();
			return {
				left,
				height,
				middle: ( top + bottom ) / 2,
				lastLine: lines[ lines.length - 1 ].toJSON(),
				textSize: parseFloat( window.getComputedStyle( title ).fontSize ),
			};
		} ),
	);
}

test.describe( 'Catch rows', () => {
	test( 'sit one column to a card, each date and location on one line, spilling nothing sideways in any card style @phone', async ( {
		page,
		journal,
	} ) => {
		const { url, count } = journal.catchRows;
		await page.goto( url );
		await loadWholePage( page );
		await expect( page.locator( '.creel-catch-row' ) ).toHaveCount( 2 * count );

		for ( const cardStyle of CARD_STYLES ) {
			await test.step( cardStyle, async () => {
				await page.evaluate( putInCardStyle, cardStyle );
				expect( await spillingSideways( page, 'main' ) ).toEqual( [] );

				for ( const { card, rows } of await lists( page ) ) {
					rows.slice( 1 ).forEach( ( row, number ) => {
						expect( row.top, 'Each row should sit under the last.' ).toBeGreaterThanOrEqual( rows[ number ].bottom - 1 );
					} );
					for ( const row of rows ) {
						// Inside the Outline style's hairline.
						expect( row.width, 'One row should fill the card\'s width.' ).toBeGreaterThanOrEqual( card.width - 2 );
						expect( Math.abs( row.photo.width - row.photo.height ), 'Its photo should be square.' ).toBeLessThanOrEqual( 1 );
						expect( row.photo.right, 'Its photo should come before its text.' ).toBeLessThanOrEqual( row.text.left );
						expect( row.facts.height, 'Its date and location should keep to one line.' ).toBeLessThanOrEqual( row.facts.lineHeight + 1 );
					}
				}

				const found = await trophies( page );
				expect( found.length, 'Each list flags its personal bests.' ).toBeGreaterThanOrEqual( 2 );
				for ( const { left, height, middle, lastLine, textSize } of found ) {
					expect( left, 'The trophy comes after the made title.' ).toBeGreaterThanOrEqual( lastLine.right );
					expect( middle, 'On its last line.' ).toBeGreaterThan( lastLine.top );
					expect( middle ).toBeLessThan( lastLine.bottom );
					expect( height, 'At text size.' ).toBeGreaterThanOrEqual( textSize );
					expect( height ).toBeLessThanOrEqual( 1.25 * textSize );
				}
			} );
		}
	} );

	test( 'show two columns in a wide block, and one in the content column @pc', async ( {
		page,
		journal,
	} ) => {
		await page.goto( journal.catchRows.url );
		await loadWholePage( page );
		const [ column, wide ] = await lists( page );

		const [ first, second ] = column.rows;
		expect( second.top, 'In the content column, the second row should sit under the first.' ).toBeGreaterThanOrEqual( first.bottom - 1 );

		expect( wide.card.width ).toBeGreaterThan( column.card.width );
		const [ left, right, under ] = wide.rows;
		expect( right.top, 'In a wide block, the first two rows should share a line.' ).toBe( left.top );
		expect( right.left ).toBeGreaterThanOrEqual( left.right - 1 );
		expect( Math.abs( left.width - right.width ), 'The two columns should be as wide.' ).toBeLessThanOrEqual( 1 );
		expect( under.left, 'The third row should start the next line.' ).toBe( left.left );
		expect( under.top ).toBeGreaterThanOrEqual( Math.max( left.bottom, right.bottom ) - 1 );
		expect( await spillingSideways( page, 'main' ) ).toEqual( [] );
	} );
} );
