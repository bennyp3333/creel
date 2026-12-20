/**
 * The Stats page: its year drop-down, with JavaScript and without, and its totals card, four
 * across on a PC and two by two on a phone. Its tests look at the sample journal's catches of
 * the Catches page's year, which no other test's catches share.
 *
 * License: GPL-2.0-or-later
 */
import { test, expect } from './fixtures';

/**
 * The totals card's catches total.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @return {import('@playwright/test').Locator} The total.
 */
function catchesTotal( page ) {
	return page.locator( '.wp-block-creel-stats .creel-stats-catches dd' );
}

test.describe( 'The Stats page', () => {
	test( 'picking a year shows its totals at once, and All time takes the year away', async ( {
		page,
		journal,
	} ) => {
		const { url } = journal.statsPage;
		const { year, count } = journal.catchesPage;
		await page.goto( url );
		const years = page.getByRole( 'combobox', { name: 'Year' } );
		await expect( years ).toHaveValue( '' );
		await expect(
			page.getByRole( 'button', { name: 'Show' } ),
			'With JavaScript, no button is needed.',
		).toHaveCount( 0 );

		await years.selectOption( String( year ) );
		await expect( page ).toHaveURL( new RegExp( `\\?year=${ year }$` ) );
		await expect( years ).toHaveValue( String( year ) );
		await expect( catchesTotal( page ) ).toHaveText( String( count ) );
		await expect(
			catchesTotal( page ).getByRole( 'link' ),
			'The total opens the Catches page for the year.',
		).toHaveAttribute( 'href', `${ journal.catchesPage.url }?year=${ year }` );

		await years.selectOption( { label: 'All time' } );
		await expect( page ).toHaveURL( url );
		await expect( years ).toHaveValue( '' );
	} );

	test( 'on a PC, the four totals sit in one row @pc', async ( {
		page,
		journal,
	} ) => {
		await page.goto( journal.statsPage.url );

		expect( await rowsOfTotals( page ) ).toEqual( [ 4 ] );
	} );

	test( 'on a phone, the four totals sit two by two @phone', async ( {
		page,
		journal,
	} ) => {
		await page.goto( journal.statsPage.url );

		expect( await rowsOfTotals( page ) ).toEqual( [ 2, 2 ] );
	} );
} );

test.describe( 'The Stats page without JavaScript', () => {
	test.use( { javaScriptEnabled: false } );

	test( 'Show sends the year picked', async ( { page, journal, press } ) => {
		const { url } = journal.statsPage;
		const { year, count } = journal.catchesPage;
		await page.goto( url );

		await page
			.getByRole( 'combobox', { name: 'Year' } )
			.selectOption( String( year ) );
		await press( page.getByRole( 'button', { name: 'Show' } ) );

		await expect( page ).toHaveURL( new RegExp( `\\?year=${ year }$` ) );
		await expect( catchesTotal( page ) ).toHaveText( String( count ) );
	} );
} );

/**
 * How many of the totals card's four totals sit in each of its rows, top to bottom.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @return {Promise<number[]>} Each row's count.
 */
async function rowsOfTotals( page ) {
	const tops = await page
		.locator( '.wp-block-creel-stats .creel-stats-figures > div' )
		.evaluateAll( ( totals ) =>
			totals.map( ( total ) =>
				Math.round( total.getBoundingClientRect().top ),
			),
		);
	const rows = new Map();
	for ( const top of tops ) {
		rows.set( top, ( rows.get( top ) ?? 0 ) + 1 );
	}

	return [ ...rows.values() ];
}
