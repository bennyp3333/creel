/**
 * The Sessions page: its cards and Load more, with JavaScript and without, at a PC's size and a
 * phone's. The sample journal's sessions fill its first page and leave more to Load more, however
 * many sessions the other tests publish.
 *
 * License: GPL-2.0-or-later
 */
import { test, expect } from './fixtures';
import { loadWholePage, spillingSideways } from './layout';

/**
 * The Sessions page's cards.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @return {import('@playwright/test').Locator} Its cards.
 */
function cardsOf( page ) {
	return page.locator(
		'.wp-block-creel-session-list.has-load-more .creel-session-card',
	);
}

test.describe( 'The Sessions page', () => {
	test.beforeEach( async ( { page, journal } ) => {
		await page.goto( journal.sessionsPage.url );
	} );

	test( 'loads more, and Back returns to the same place', async ( {
		page,
		journal,
		press,
	} ) => {
		const { perPage } = journal.sessionsPage;
		const cards = cardsOf( page );
		await expect( cards ).toHaveCount( perPage );

		await press( page.getByRole( 'link', { name: 'Load more' } ) );
		await expect( page ).toHaveURL( /pages=2$/ );
		const added = cards.nth( perPage ).getByRole( 'link' );
		await expect( added ).toBeFocused();
		const shown = await cards.count();

		await press( added );
		await page.waitForURL(
			( address ) => ! address.search.includes( 'pages' ),
		);
		await page.goBack();
		await expect( page ).toHaveURL( /pages=2$/ );
		await expect( cards ).toHaveCount( shown );
		await expect( cards.nth( perPage ) ).toBeInViewport();
	} );

	test( 'opens a session from anywhere on its card', async ( {
		page,
		press,
	} ) => {
		const card = cardsOf( page ).first();
		const address = await card.getByRole( 'link' ).getAttribute( 'href' );

		// Its middle, wherever the title is.
		await press( card );
		await expect( page ).toHaveURL( address );
	} );

	test( 'spills nothing sideways', async ( { page } ) => {
		await loadWholePage( page );
		expect( await spillingSideways( page ) ).toEqual( [] );
	} );
} );

test.describe( 'The Sessions page without JavaScript', () => {
	test.use( { javaScriptEnabled: false } );

	test( 'Load more is a link to the same page with more sessions', async ( {
		page,
		journal,
		press,
	} ) => {
		const { url, perPage } = journal.sessionsPage;
		const cards = cardsOf( page );
		await page.goto( url );
		await expect( cards ).toHaveCount( perPage );

		await press( page.getByRole( 'link', { name: 'Load more' } ) );
		await expect( page ).toHaveURL( /\?pages=2#creel-session-\d+$/ );
		expect( await cards.count() ).toBeGreaterThan( perPage );
		await expect( cards.nth( perPage ) ).toBeInViewport();

		// Back returns to the first page of sessions.
		await page.goBack();
		await expect( page ).toHaveURL( url );
		await expect( cards ).toHaveCount( perPage );
	} );
} );
