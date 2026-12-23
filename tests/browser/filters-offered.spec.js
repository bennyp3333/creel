/**
 * A filter the angler switched off in Settings › creel: a link that picks it still narrows the
 * Catches page and the Map page, with its chip, and it stays picked as the visitor changes another
 * filter, till its chip takes it off. Its test switches Month off for every page of the site, so it
 * runs in projects of its own, once the PC's and phone's tests are done (playwright.config.mjs), and
 * switches Month on again after, even after it ran out of time. It looks at the map's six trout,
 * all caught in July of a year no other test's catches are: three at dawn, two by day and one at
 * night.
 *
 * License: GPL-2.0-or-later
 */
import {
	test,
	expect,
	catchesPageCards as cardsOf,
	openFilters,
	closeFilters,
	pickFilter as pick,
} from './fixtures';

/**
 * Switches the Month filter on or off in Settings › creel, as the site's admin.
 *
 * @param {import('@playwright/test').Browser} browser The browser.
 * @param {boolean}                            offered Whether visitors are offered it.
 */
async function offerMonth( browser, offered ) {
	const context = await browser.newContext( {
		baseURL: process.env.WP_BASE_URL,
		storageState: process.env.STORAGE_STATE_PATH,
	} );
	try {
		const page = await context.newPage();
		await page.goto( '/wp-admin/options-general.php?page=creel' );
		await page
			.getByRole( 'group', { name: 'Filters offered' } )
			.getByRole( 'checkbox', { name: 'Month', exact: true } )
			.setChecked( offered );
		await page.getByRole( 'button', { name: 'Save Changes' } ).click();
		await expect( page.getByText( 'Settings saved.' ) ).toBeVisible();
	} finally {
		await context.close();
	}
}

test.describe( 'A filter switched off', () => {
	test.beforeAll( ( { browser } ) => offerMonth( browser, false ) );

	test.afterAll( ( { browser } ) => offerMonth( browser, true ) );

	test( 'still narrows the Catches and Map pages from the address, with its chip, and stays picked as another filter changes', async ( {
		page,
		journal,
		isMobile,
		press,
	} ) => {
		const { url } = journal.catchesPage;
		const { year, url: mapUrl } = journal.map;
		const cards = cardsOf( page );
		const july = page.getByRole( 'link', { name: 'Remove filter: July' } );
		const month = page
			.locator( 'details.creel-catch-filter' )
			.filter( { has: page.locator( 'summary', { hasText: 'Month' } ) } );

		await page.goto( `${ url }?year=${ year }&month=7` );
		await expect( cards ).toHaveCount( 6 );
		await expect( july ).toBeVisible();
		await openFilters( page, isMobile, press );
		await expect( month ).toHaveCount( 0 );
		await pick( page, press, 'Sun', 'Dawn' );
		await expect( page ).toHaveURL(
			new RegExp( `\\?year=${ year }&month=7&sun=dawn$` ),
		);
		await expect( cards ).toHaveCount( 3 );
		await closeFilters( page, isMobile, press );
		await expect( july ).toBeVisible();

		await press( page.getByRole( 'link', { name: 'See these on the map' } ) );
		await expect( page ).toHaveURL(
			`${ mapUrl }?year=${ year }&month=7&sun=dawn`,
		);
		const total = page.locator( '.creel-catch-total-count' );
		await expect( total ).toHaveText( '3 catches on the map' );
		await openFilters( page, isMobile, press );
		// The map's box has no Month dropdown either, so the month has its chip there.
		await expect( month ).toHaveCount( 0 );
		await expect( july ).toBeVisible();
		await pick( page, press, 'Sun', 'Day' );
		await expect( page ).toHaveURL(
			`${ mapUrl }?year=${ year }&month=7&sun=dawn&sun=day`,
		);
		await expect( total ).toHaveText( '5 catches on the map' );

		await press( july );
		await expect( page ).toHaveURL(
			`${ mapUrl }?year=${ year }&sun=dawn&sun=day`,
		);
		await expect( july ).toHaveCount( 0 );
		await expect( total ).toHaveText( '5 catches on the map' );
	} );
} );
