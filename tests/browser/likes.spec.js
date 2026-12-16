/**
 * The Like button, as a visitor uses it: its count loads after the page, a tap likes and a second
 * tap unlikes, and the browser remembers what it liked while another browser sees only the count.
 *
 * Counts are the site's, so each device likes a page of its own: the PC the fishing session's, the
 * phone the other catch's.
 *
 * License: GPL-2.0-or-later
 */
import { test, expect, numberIn, blankTiles } from './fixtures';

// Each device's page, by the tag that picks the device.
const PAGES = [
	{
		what: 'a fishing session’s page',
		tag: '@pc',
		urlIn: ( journal ) => journal.session.url,
	},
	{
		what: 'a catch’s page',
		tag: '@phone',
		urlIn: ( journal ) => journal.catches.other.url,
	},
];

test.describe( 'The Like button', () => {
	for ( const { what, tag, urlIn } of PAGES ) {
		test( `on ${ what } likes and unlikes ${ tag }`, async ( {
			page,
			browser,
			journal,
			press,
		} ) => {
			const url = urlIn( journal );
			const like = page.getByRole( 'button', { name: /^Like/ } );
			const showing = ( count ) => new RegExp( `\\b${ count }$` );

			await page.goto( url );
			await like.scrollIntoViewIfNeeded();
			await expect( like ).toBeVisible();
			await expect( like ).toHaveAttribute( 'aria-pressed', 'false' );
			await expect( like ).toHaveText( /\d/ );
			const before = await numberIn( like );

			await test.step( 'A tap likes', async () => {
				await press( like );
				await expect( like ).toHaveAttribute( 'aria-pressed', 'true' );
				await expect( like ).toHaveText( showing( before + 1 ) );
			} );

			await test.step( 'The browser remembers it, and the count holds', async () => {
				await page.reload();
				await expect( like ).toHaveAttribute( 'aria-pressed', 'true' );
				await expect( like ).toHaveText( showing( before + 1 ) );
			} );

			await test.step( 'Another browser sees the count, not the like', async () => {
				const other = await browser.newContext();
				await blankTiles( other );
				try {
					const otherPage = await other.newPage();
					await otherPage.goto( url );
					const otherLike = otherPage.getByRole( 'button', { name: /^Like/ } );
					await expect( otherLike ).toHaveAttribute( 'aria-pressed', 'false' );
					await expect( otherLike ).toHaveText( showing( before + 1 ) );
				} finally {
					await other.close();
				}
			} );

			await test.step( 'A second tap unlikes', async () => {
				await press( like );
				await expect( like ).toHaveAttribute( 'aria-pressed', 'false' );
				await expect( like ).toHaveText( showing( before ) );
				await page.reload();
				await expect( like ).toHaveAttribute( 'aria-pressed', 'false' );
				await expect( like ).toHaveText( showing( before ) );
			} );
		} );
	}
} );
