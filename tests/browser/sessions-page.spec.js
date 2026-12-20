/**
 * The Sessions page: its cards and Load more, with JavaScript and without, at a PC's size and a
 * phone's, Load more in each card style. The sample journal's sessions fill its first page and
 * leave more to Load more, however many sessions the other tests publish.
 *
 * Other tests can publish a session while one of these runs, which lands at the top of the page and
 * moves every card down a place. So these tests find the cards Load more adds by their sessions, not
 * by their places, and Back's place by how far down the page is, not by which card is there.
 *
 * License: GPL-2.0-or-later
 */
import { test, expect } from './fixtures';
import {
	loadWholePage,
	spillingSideways,
	CARD_STYLES,
	pickCardStyle,
	controlsOutOfStyle,
} from './layout';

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

/**
 * The first card Load more adds: the one its link goes to.
 *
 * @param {import('@playwright/test').Locator} more Load more's link, before it's pressed.
 * @return {Promise<import('@playwright/test').Locator>} That card.
 */
async function firstAddedCardOf( more ) {
	const page = more.page();
	const address = await more.getAttribute( 'href' );
	return page.locator( new URL( address, page.url() ).hash );
}

/**
 * How far down the page is scrolled.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @return {Promise<number>} CSS pixels.
 */
function howFarDown( page ) {
	return page.evaluate( () => window.scrollY );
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
		const more = page.getByRole( 'link', { name: 'Load more' } );
		await expect( cardsOf( page ) ).toHaveCount(
			journal.sessionsPage.perPage,
		);
		const added = await firstAddedCardOf( more );
		const opens = added.getByRole( 'link' );
		await expect( added ).toHaveCount( 0 );

		await press( more );
		await expect( page ).toHaveURL( /pages=2$/ );
		await expect( opens ).toBeFocused();
		await expect( added ).toBeInViewport();
		const place = await howFarDown( page );

		await press( opens );
		await page.waitForURL(
			( address ) => ! address.search.includes( 'pages' ),
		);
		await page.goBack();
		await expect( page ).toHaveURL( /pages=2$/ );
		await expect( added ).toHaveCount( 1 );
		await expect.poll( () => howFarDown( page ) ).toBeCloseTo( place, 0 );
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

	test( 'draws Load more in the card style picked on the block, its focus outline showing in each', async ( {
		page,
	} ) => {
		const list = page.locator( '.wp-block-creel-session-list.has-load-more' );
		for ( const style of CARD_STYLES ) {
			await pickCardStyle( list, style );
			expect(
				await controlsOutOfStyle( list, '.creel-session-more-link', '.creel-session-more-link', style ),
				style,
			).toEqual( [] );
		}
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
		const more = page.getByRole( 'link', { name: 'Load more' } );
		await page.goto( url );
		await expect( cards ).toHaveCount( perPage );
		const added = await firstAddedCardOf( more );

		await press( more );
		await expect( page ).toHaveURL( /\?pages=2#creel-session-\d+$/ );
		expect( await cards.count() ).toBeGreaterThan( perPage );
		await expect( added ).toBeInViewport();

		// Back returns to the first page of sessions.
		await page.goBack();
		await expect( page ).toHaveURL( url );
		await expect( cards ).toHaveCount( perPage );
	} );
} );
