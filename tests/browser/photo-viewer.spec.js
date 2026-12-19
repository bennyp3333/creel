/**
 * A catch's photos and videos on its page, as a visitor uses them: the strip swaps each into the
 * big frame without moving the page, and the big photo opens the photo viewer, swiped through on a
 * phone and stepped with the keyboard on a PC, which closes back at the same place on the page.
 *
 * The full catch has a wide photo (its cover), a tall one, then a video.
 *
 * License: GPL-2.0-or-later
 */
import { test, expect } from './fixtures';

/**
 * How far down the page is scrolled.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @return {Promise<number>} The distance, in pixels.
 */
const scrolled = ( page ) => page.evaluate( () => window.scrollY );

/**
 * Swipes a finger across a box from right to left, as Chrome takes a real finger's: Playwright's
 * own touch screen only taps.
 *
 * @param {import('@playwright/test').Page}    page The page.
 * @param {import('@playwright/test').Locator} box  The box.
 */
async function swipeLeft( page, box ) {
	const { x, y, width, height } = await box.boundingBox();
	const chrome = await page.context().newCDPSession( page );
	const touch = ( type, at ) =>
		chrome.send( 'Input.dispatchTouchEvent', { type, touchPoints: at ? [ at ] : [] } );
	const start = { x: x + ( width * 0.8 ), y: y + ( height / 2 ) };
	await touch( 'touchStart', start );
	for ( let step = 1; step <= 8; step++ ) {
		await touch( 'touchMove', { x: start.x - ( ( width * 0.6 * step ) / 8 ), y: start.y } );
	}
	await touch( 'touchEnd' );
	await chrome.detach();
}

/**
 * Checks that a video shows its poster, still and with nothing of it downloaded.
 *
 * @param {import('@playwright/test').Locator} video The video.
 */
async function expectUnplayed( video ) {
	await expect( video ).toHaveAttribute( 'poster', /\S/ );
	expect(
		await video.evaluate( ( player ) => ( {
			paused: player.paused,
			readyState: player.readyState,
		} ) ),
	).toEqual( { paused: true, readyState: 0 } );
}

test.describe( 'A catch\'s photos and videos', () => {
	test.beforeEach( async ( { page, journal } ) => {
		await page.goto( journal.catches.full.url );
	} );

	test( 'swap into the frame from the strip without moving the page', async ( {
		page,
		press,
		journal,
	} ) => {
		const count = journal.catches.full.photos + journal.catches.full.videos;
		const media = page.locator( '.wp-block-creel-photos-and-videos' );
		const frame = media.locator( '.creel-media-frame' );
		const squares = media.locator( '.creel-media-strip' ).getByRole( 'button' );
		await expect( squares ).toHaveCount( count );
		await squares.last().scrollIntoViewIfNeeded();

		await test.step( 'The cover shows big and whole, in a frame its own shape', async () => {
			await expect( frame.getByRole( 'button', { name: /photo 1 of/ } ) ).toBeVisible();
			await expect( frame.locator( '.creel-media-count' ) ).toHaveText( `1 / ${ count }` );
			await expect( squares.first() ).toHaveAttribute( 'aria-current', 'true' );
			const box = await frame.boundingBox();
			expect( box.width / box.height ).toBeCloseTo( 1.5, 1 );
			expect( box.height ).toBeLessThanOrEqual( page.viewportSize().height * 0.8 );
		} );

		const before = await scrolled( page );

		await test.step( 'A square swaps its photo in', async () => {
			await press( squares.nth( 1 ) );
			await expect( frame.getByRole( 'button', { name: /photo 2 of/ } ) ).toBeVisible();
			await expect( frame.getByRole( 'button', { name: /photo 1 of/ } ) ).toBeHidden();
			await expect( frame.locator( '.creel-media-count' ) ).toHaveText( `2 / ${ count }` );
			await expect( squares.nth( 1 ) ).toHaveAttribute( 'aria-current', 'true' );
			await expect( squares.first() ).toHaveAttribute( 'aria-current', 'false' );
			expect( await scrolled( page ) ).toBe( before );
		} );

		await test.step( 'A video\'s square, its poster with a ▶ badge, swaps the video in', async () => {
			await expect( squares.last().locator( '.creel-media-play' ) ).toBeVisible();
			await press( squares.last() );
			const video = frame.locator( 'video' );
			await expect( video ).toBeVisible();
			await expectUnplayed( video );
			await expect( frame.locator( '.creel-media-count' ) ).toHaveText( `${ count } / ${ count }` );
			expect( await scrolled( page ) ).toBe( before );
		} );
	} );

	test( 'open the photo viewer, swiped through on a phone @phone', async ( {
		page,
		press,
		journal,
	} ) => {
		const count = journal.catches.full.photos + journal.catches.full.videos;
		const { big, viewer, shown, slides, before } = await partwayDown( page );

		await test.step( 'A tap on the big photo opens it, full screen', async () => {
			await press( big );
			await expectOpenAtFirst( page, viewer, count );
		} );

		await test.step( 'A swipe goes to the next', async () => {
			await swipeLeft( page, viewer );
			await expect( shown ).toHaveText( `2 / ${ count }` );
			await expect( slides.nth( 1 ) ).toBeInViewport( { ratio: 0.99 } );
			await expect( slides.nth( 1 ).getByRole( 'img' ) ).toBeVisible();
		} );

		await test.step( 'On to the video, which plays where it sits', async () => {
			await swipeLeft( page, viewer );
			await expectAtVideo( viewer, count );
		} );

		await test.step( 'Esc closes it, back at the same place on the page', async () => {
			await page.keyboard.press( 'Escape' );
			await expect( viewer ).toBeHidden();
			expect( await scrolled( page ) ).toBe( before );
		} );

		await test.step( '× closes it too', async () => {
			await press( big );
			await expect( viewer ).toBeVisible();
			await press( viewer.getByRole( 'button', { name: 'Close' } ) );
			await expect( viewer ).toBeHidden();
			expect( await scrolled( page ) ).toBe( before );
		} );
	} );

	test( 'open the photo viewer, stepped with the keyboard on a PC @pc', async ( {
		page,
		journal,
	} ) => {
		const count = journal.catches.full.photos + journal.catches.full.videos;
		const { big, viewer, shown, slides, before } = await partwayDown( page );

		await test.step( 'Enter on the big photo opens it, full screen', async () => {
			await big.focus();
			await page.keyboard.press( 'Enter' );
			await expectOpenAtFirst( page, viewer, count );
		} );

		await test.step( '→ goes to the next', async () => {
			await page.keyboard.press( 'ArrowRight' );
			await expect( shown ).toHaveText( `2 / ${ count }` );
			await expect( slides.nth( 1 ) ).toBeInViewport( { ratio: 0.99 } );
			await expect( slides.nth( 1 ).getByRole( 'img' ) ).toBeVisible();
		} );

		await test.step( 'Its Next arrow goes on to the video, which plays where it sits', async () => {
			await viewer.getByRole( 'button', { name: 'Next' } ).click();
			await expectAtVideo( viewer, count );
		} );

		await test.step( '← goes back', async () => {
			await page.keyboard.press( 'ArrowLeft' );
			await expect( shown ).toHaveText( `${ count - 1 } / ${ count }` );
			await expect( slides.nth( count - 2 ) ).toBeInViewport( { ratio: 0.99 } );
		} );

		await test.step( 'Esc closes it, back at the same place on the page', async () => {
			await page.keyboard.press( 'Escape' );
			await expect( viewer ).toBeHidden();
			expect( await scrolled( page ) ).toBe( before );
			await expect( big ).toBeFocused();
		} );
	} );
} );

/**
 * Scrolls the catch's page partway down, its big photo near the top, so coming back to the same
 * place means something.
 *
 * @param {import('@playwright/test').Page} page The page.
 */
async function partwayDown( page ) {
	const big = page
		.locator( '.wp-block-creel-photos-and-videos .creel-media-frame' )
		.getByRole( 'button', { name: /full screen/ } );
	const viewer = page.getByRole( 'dialog', { name: 'Photos and videos' } );
	await big.evaluate( ( button ) =>
		window.scrollTo( 0, window.scrollY + button.getBoundingClientRect().top - 40 ),
	);
	const before = await scrolled( page );
	expect( before ).toBeGreaterThan( 0 );

	return {
		big,
		viewer,
		shown: viewer.locator( '.creel-viewer-count' ),
		slides: viewer.locator( '.creel-viewer-slide' ),
		before,
	};
}

/**
 * Checks that the photo viewer covers the window, showing the first of the catch's photos.
 *
 * @param {import('@playwright/test').Page}    page   The page.
 * @param {import('@playwright/test').Locator} viewer The viewer.
 * @param {number}                             count  How many photos and videos the catch has.
 */
async function expectOpenAtFirst( page, viewer, count ) {
	await expect( viewer ).toBeVisible();
	await expect( viewer.locator( '.creel-viewer-count' ) ).toHaveText( `1 / ${ count }` );
	const slides = viewer.locator( '.creel-viewer-slide' );
	await expect( slides ).toHaveCount( count );
	await expect( slides.first() ).toBeInViewport( { ratio: 0.99 } );
	const box = await viewer.boundingBox();
	const size = page.viewportSize();
	expect( box.x ).toBe( 0 );
	expect( box.y ).toBe( 0 );
	expect( box.width ).toBeCloseTo( size.width, 0 );
	expect( box.height ).toBeCloseTo( size.height, 0 );
}

/**
 * Checks that the photo viewer has come to the catch's video, the last, still and unloaded.
 *
 * @param {import('@playwright/test').Locator} viewer The viewer.
 * @param {number}                             count  How many photos and videos the catch has.
 */
async function expectAtVideo( viewer, count ) {
	const last = viewer.locator( '.creel-viewer-slide' ).last();
	await expect( viewer.locator( '.creel-viewer-count' ) ).toHaveText( `${ count } / ${ count }` );
	await expect( last ).toBeInViewport( { ratio: 0.99 } );
	await expect( last.locator( 'video' ) ).toHaveAttribute( 'controls', '' );
	await expectUnplayed( last.locator( 'video' ) );
}
