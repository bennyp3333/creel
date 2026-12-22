/**
 * The Like button, as a visitor uses it: its count loads after the page, a tap likes, filling the
 * heart with a small pop (none for a visitor who asks for reduced motion), and a second tap unlikes,
 * and the browser remembers what it liked while another browser sees only the count.
 *
 * Counts are the site's, so each device likes a page of its own: the PC the fishing session's, the
 * phone the other catch's. The button's look is checked on the full catch's page, liked or not as
 * the script draws it, with no tap, so its count stays as it is. A card style is the class
 * WordPress prints for a style picked on the block, an icon style the custom properties Settings ›
 * creel prints, and a dark style its palette: each is put on the page in the browser, so the site's
 * layouts and settings, which other tests look at, stay as they are.
 *
 * License: GPL-2.0-or-later
 */
import { test, expect, numberIn, blankTiles } from './fixtures';
import {
	CARD_STYLES,
	HEART,
	ICON_STYLE_PROPERTIES,
	LIKED_HEART,
	controlsOutOfStyle,
	darkStyles,
	iconsOutOfStyle,
	pickCardStyle,
	putInIconStyle,
	putInPalette,
	spillingSideways,
} from './layout';

/**
 * The pop a heart gives as it's drawn now: its animation's name, or none.
 *
 * @param {import('@playwright/test').Locator} button The Like button.
 * @return {Promise<string>} The name, such as creel-like-pop.
 */
function popOf( button ) {
	return button
		.locator( '.creel-icon-heart' )
		.evaluate( ( heart ) => window.getComputedStyle( heart ).animationName );
}

/**
 * Draws a Like button liked or not, as its script does for a browser that liked it or didn't.
 *
 * @param {import('@playwright/test').Locator} button The Like button.
 * @param {boolean}                            liked  Whether it's liked.
 */
function drawLiked( button, liked ) {
	return button.evaluate( ( element, isLiked ) => {
		element.setAttribute( 'aria-pressed', String( isLiked ) );
		element.classList.toggle( 'is-liked', isLiked );
	}, liked );
}

// The heart not liked yet, an outline, and liked, drawn solid: each with Colour's own colour.
const HEARTS = [
	{ liked: false, state: 'not liked', own: HEART },
	{ liked: true, state: 'liked', own: LIKED_HEART },
];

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

			await expect( like ).not.toHaveClass( /\bis-liked\b/ );
			expect( await popOf( like ), 'No pop before a like.' ).toBe( 'none' );

			await test.step( 'A tap likes, the heart filling with a pop, but for reduced motion', async () => {
				await press( like );
				await expect( like ).toHaveAttribute( 'aria-pressed', 'true' );
				await expect( like ).toHaveText( showing( before + 1 ) );
				await expect( like ).toHaveClass( /\bis-liked\b/ );
				expect( await popOf( like ) ).toBe( 'creel-like-pop' );
				await page.emulateMedia( { reducedMotion: 'reduce' } );
				expect( await popOf( like ), 'reduced motion' ).toBe( 'none' );
				await page.emulateMedia( { reducedMotion: null } );
			} );

			await test.step( 'The browser remembers it, and the count holds, with no pop', async () => {
				await page.reload();
				await expect( like ).toHaveAttribute( 'aria-pressed', 'true' );
				await expect( like ).toHaveText( showing( before + 1 ) );
				await expect( like ).toHaveClass( /\bis-liked\b/ );
				expect( await popOf( like ) ).toBe( 'none' );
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
				await expect( like ).not.toHaveClass( /\bis-liked\b/ );
				await page.reload();
				await expect( like ).toHaveAttribute( 'aria-pressed', 'false' );
				await expect( like ).toHaveText( showing( before ) );
			} );
		} );
	}

	test( 'is drawn in the card style picked on the block, focus outlined in each, and its heart in each icon style, liked or not, light and dark', async ( {
		page,
		journal,
		requestUtils,
	} ) => {
		const dark = await darkStyles( requestUtils );
		expect( dark.length, 'The theme should have a dark style.' ).toBeGreaterThan( 0 );

		await page.goto( journal.catches.full.url );
		const block = page.locator( '.wp-block-creel-like' );
		const like = block.getByRole( 'button', { name: /^Like/ } );
		await like.scrollIntoViewIfNeeded();
		await expect( like ).toBeVisible();

		for ( const { title, palette } of [ { title: 'light', palette: {} }, ...dark ] ) {
			await putInPalette( page, palette );
			for ( const cardStyle of CARD_STYLES ) {
				await pickCardStyle( block, cardStyle );
				for ( const iconStyle of Object.keys( ICON_STYLE_PROPERTIES ) ) {
					await putInIconStyle( page, iconStyle );
					for ( const { liked, state, own } of HEARTS ) {
						await drawLiked( like, liked );
						const where = `${ cardStyle } with ${ iconStyle } icons, ${ state }, in the ${ title } style`;
						expect( await controlsOutOfStyle( block, '.creel-like-button', '.creel-like-button', cardStyle ), where ).toEqual( [] );
						expect(
							await iconsOutOfStyle( block, '.creel-like-button .creel-icon', iconStyle, own, cardStyle === 'accent', liked ),
							where,
						).toEqual( [] );
						expect( await spillingSideways( page, 'main' ), where ).toEqual( [] );
					}
				}
			}
		}
	} );
} );
