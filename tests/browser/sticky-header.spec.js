/**
 * The shorter of two columns held in view below a site header the angler set to Sticky (#238): on
 * the Stats page, 24px below the header's foot, and again once the header grows; on a catch page
 * whose shorter column fits the window but not below the header, with its foot 24px above the
 * window's; and signed in, below the header, which sits under the admin bar. Its tests set the site's
 * header to Sticky for every page, so they run in a project of their own once the PC's and phone's
 * tests and the filter switched off's are done (playwright.config.mjs), and set the theme's header
 * back after, even after one ran out of time. Only on a PC: on a phone, the columns fold into one.
 *
 * License: GPL-2.0-or-later
 */
import { test, expect } from './fixtures';
import { loadWholePage, shorterOutOfHold } from './layout';

/**
 * Sets the site's header to Sticky, as the angler can in the Site Editor: the theme's header in a
 * Group set to Position: Sticky.
 *
 * @param {Object} requestUtils WordPress's test utilities' REST requests.
 */
async function stickHeader( requestUtils ) {
	const [ theme ] = await requestUtils.rest( {
		path: '/wp/v2/themes',
		params: { status: 'active' },
	} );
	const path = `/wp/v2/template-parts/${ theme.stylesheet }//header`;
	const { content } = await requestUtils.rest( { path, params: { context: 'edit' } } );
	await requestUtils.rest( {
		method: 'POST',
		path,
		data: {
			content: [
				'<!-- wp:group {"style":{"position":{"type":"sticky","top":"0px"}},"layout":{"type":"default"}} -->',
				`<div class="wp-block-group">${ content.raw }</div>`,
				'<!-- /wp:group -->',
			].join( '\n' ),
		},
	} );
}

/**
 * The header set to Sticky, as WordPress draws it: the Group, whose foot is the header's.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @return {import('@playwright/test').Locator} The Group.
 */
function stickyHeader( page ) {
	return page.locator( 'header.wp-block-template-part > .is-position-sticky' );
}

/**
 * Two columns, the shorter first.
 *
 * @param {import('@playwright/test').Locator} columns The two columns.
 * @return {Promise<import('@playwright/test').Locator[]>} The shorter, then the longer.
 */
async function shorterFirst( columns ) {
	const both = await columns.all();
	const [ one, other ] = await Promise.all(
		both.map( ( column ) => column.evaluate( ( element ) => element.offsetHeight ) ),
	);
	return one <= other ? both : both.reverse();
}

/**
 * Waits for two frames, by when the columns' script has worked out their hold again.
 *
 * @param {import('@playwright/test').Page} page The page.
 */
function twoFrames( page ) {
	return page.evaluate(
		() => new Promise( ( done ) => window.requestAnimationFrame( () => window.requestAnimationFrame( done ) ) ),
	);
}

/**
 * Opens the Stats page for the year of the Catches page's catches, whose few species are shorter
 * than the totals and graphs.
 *
 * @param {import('@playwright/test').Page} page    The page.
 * @param {Object}                          journal The sample journal.
 * @return {Promise<import('@playwright/test').Locator[]>} The Stats block, its shorter side, its longer.
 */
async function openStats( page, journal ) {
	await page.goto( `${ journal.statsPage.url }?year=${ journal.catchesPage.year }` );
	await loadWholePage( page );
	const block = page.locator( '.wp-block-creel-stats' );
	return [ block, ...( await shorterFirst( block.locator( '.creel-stats-side' ) ) ) ];
}

/**
 * Opens a catch page with every block, whose columns are far apart in height, 1440px wide, the
 * window as tall as the shorter column with 24px above and below it, and half the header's height
 * to spare: below the admin bar it fits, but not below the header.
 *
 * @param {import('@playwright/test').Page} page    The page.
 * @param {Object}                          journal The sample journal.
 * @return {Promise<import('@playwright/test').Locator[]>} The Columns block, its shorter column, its longer.
 */
async function openCatch( page, journal ) {
	await page.setViewportSize( { width: 1440, height: 900 } );
	await page.goto( journal.catches.full.url );
	await loadWholePage( page );
	const columns = page.locator( '.creel-page-columns' );
	const [ shorter, longer ] = await shorterFirst( columns.locator( '> .wp-block-column' ) );

	const header = await stickyHeader( page ).boundingBox();
	const bar = header.y;
	const height = ( await shorter.boundingBox() ).height;
	await page.setViewportSize( {
		width: 1440,
		height: Math.ceil( height + 48 + bar + ( header.height / 2 ) ),
	} );
	await twoFrames( page );
	const room = page.viewportSize().height - ( ( await shorter.boundingBox() ).height + 48 );
	expect( room, 'The shorter column fits the window below the admin bar.' ).toBeGreaterThanOrEqual( bar );
	expect( room, 'It doesn\'t fit below the header.' ).toBeLessThan( bar + header.height );

	return [ columns, shorter, longer ];
}

test.describe( 'Below a site header set to Sticky', () => {
	// Whatever an earlier run left of the header, then the theme's header set to Sticky; after, the
	// theme's header as it was.
	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.deleteAllTemplates( 'wp_template_part' );
		await stickHeader( requestUtils );
	} );

	test.afterAll( ( { requestUtils } ) => requestUtils.deleteAllTemplates( 'wp_template_part' ) );

	test( 'the Stats block\'s shorter column holds 24px below the header, and below it again once the header grows', async ( {
		page,
		journal,
	} ) => {
		const [ block, shorter, longer ] = await openStats( page, journal );
		await expect( stickyHeader( page ) ).toBeVisible();

		await test.step( 'Below the header', async () => {
			expect( await shorterOutOfHold( page, block, shorter, longer, stickyHeader( page ) ) ).toEqual( [] );
		} );

		await test.step( 'Below the header grown 40px, as when its menu wraps', async () => {
			await stickyHeader( page ).evaluate( ( header ) => {
				header.style.paddingBottom = '40px';
			} );
			await twoFrames( page );
			expect( await shorterOutOfHold( page, block, shorter, longer, stickyHeader( page ) ) ).toEqual( [] );
		} );
	} );

	test( 'a catch page\'s shorter column, fitting the window but not below the header, holds with its foot 24px above the window\'s', async ( { page, journal } ) => {
		const [ columns, shorter, longer ] = await openCatch( page, journal );
		await expect( stickyHeader( page ) ).toBeVisible();

		expect( await shorterOutOfHold( page, columns, shorter, longer, stickyHeader( page ) ) ).toEqual( [] );
	} );

	test.describe( 'signed in', () => {
		test.use( { storageState: process.env.STORAGE_STATE_PATH } );

		test( 'the Stats block\'s and a catch page\'s shorter columns hold below the header, which sits under the admin bar', async ( {
			page,
			journal,
		} ) => {
			for ( const [ name, open ] of [ [ 'The Stats page', openStats ], [ 'A catch page', openCatch ] ] ) {
				await test.step( name, async () => {
					const [ columns, shorter, longer ] = await open( page, journal );
					const bar = await page.locator( '#wpadminbar' ).boundingBox();
					expect( bar.height, 'The admin bar shows.' ).toBeGreaterThan( 0 );

					await page.evaluate( () => window.scrollTo( 0, 600 ) );
					expect( ( await stickyHeader( page ).boundingBox() ).y, 'The header holds under the admin bar.' ).toBeCloseTo( bar.y + bar.height, 0 );
					await page.evaluate( () => window.scrollTo( 0, 0 ) );

					expect( await shorterOutOfHold( page, columns, shorter, longer, stickyHeader( page ) ) ).toEqual( [] );
				} );
			}
		} );
	} );
} );
