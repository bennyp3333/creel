/**
 * A catch's photos and videos on its page, as a visitor uses them: the strip swaps each into the
 * big frame without moving the page, and the big photo opens the photo viewer, swiped through on a
 * phone and stepped with the keyboard on a PC, which closes back at the same place on the page.
 * And a fishing session's story: its gallery as a square grid, and every photo in it opening the
 * viewer on every photo and video in the story, a photo or video of a catch linking to it.
 * Wherever a video plays, a browser that can't play it shows its poster saying so.
 *
 * The full catch has a wide photo (its cover), a tall one, then a video. The fishing session's
 * story places the full catch's wide photo, then a gallery of its own photos past nine, then the
 * full catch's video.
 *
 * License: GPL-2.0-or-later
 */
import { test, expect } from './fixtures';
import { loadWholePage, spillingSideways } from './layout';

/**
 * How far down the page is scrolled.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @return {Promise<number>} The distance, in pixels.
 */
const scrolled = ( page ) => page.evaluate( () => window.scrollY );

/**
 * Swipes a finger across a box from right to left, as Chrome takes a real finger's (Playwright's
 * own touch screen only taps), then waits for the scroll it made to settle, snapped to a photo or
 * video, so the next swipe starts from rest. One started while the last was still snapping could
 * snap back to that photo. The swipe must scroll the box: it can't start at the last photo.
 *
 * @param {import('@playwright/test').Page}    page The page.
 * @param {import('@playwright/test').Locator} box  The box.
 */
async function swipeLeft( page, box ) {
	const { x, y, width, height } = await box.boundingBox();
	// The scroll the swipe makes ends after the finger lifts.
	await box.evaluate( ( element ) => {
		window.creelSwipeSettled = false;
		element.addEventListener(
			'touchend',
			() =>
				element.addEventListener(
					'scrollend',
					() => ( window.creelSwipeSettled = true ),
					{ capture: true, once: true },
				),
			{ capture: true, once: true },
		);
	} );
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
	await expect
		.poll( () => page.evaluate( () => window.creelSwipeSettled ), {
			message: 'The swipe scrolled, then settled',
		} )
		.toBe( true );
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

test.describe( 'A fishing session\'s story', () => {
	test.beforeEach( async ( { page, journal } ) => {
		await page.goto( journal.session.url );
	} );

	test( 'draws its gallery as a square grid, the first photo twice the size and the last saying how many more', async ( {
		page,
		journal,
	} ) => {
		const { gallery } = journal.session.story;
		const grid = page.locator( '.creel-story .creel-story-grid' );
		const squares = grid.getByRole( 'button' );

		await expect( squares ).toHaveCount( 9 );
		await expect( squares.last() ).toContainText( `+${ gallery - 9 }` );
		const big = await squares.first().boundingBox();
		const small = await squares.nth( 1 ).boundingBox();
		expect( big.width ).toBeCloseTo( big.height, 0 );
		expect( small.width ).toBeCloseTo( small.height, 0 );
		expect( big.width ).toBeGreaterThan( small.width * 2 );
		await loadWholePage( page );
		expect(
			await grid
				.locator( 'li:not([hidden]) img' )
				.evaluateAll( ( photos ) => photos.map( ( photo ) => photo.naturalWidth > 0 ) ),
		).toEqual( Array( 9 ).fill( true ) );
		expect( await spillingSideways( page ) ).toEqual( [] );
	} );

	test( 'opens the photo viewer on every photo and video in it, swiped through on a phone @phone', async ( {
		page,
		press,
		journal,
	} ) => {
		const { photos, videos } = journal.session.story;
		const count = photos + videos;
		const { story, viewer, shown, slides, before } = await storyPartwayDown( page );

		await test.step( 'A tap on a photo placed on its own opens it, linking to its catch', async () => {
			await press( story.getByRole( 'button', { name: /full screen/ } ).first() );
			await expect( viewer ).toBeVisible();
			await expect( shown ).toHaveText( `1 / ${ count }` );
			await expect( slides ).toHaveCount( count );
			await expect(
				slides.first().getByRole( 'link', { name: `${ journal.catches.full.title } →` } ),
			).toHaveAttribute( 'href', journal.catches.full.url );
		} );

		await test.step( 'A swipe goes on to the gallery\'s first photo, of no catch', async () => {
			await swipeLeft( page, viewer );
			await expect( shown ).toHaveText( `2 / ${ count }` );
			await expect( slides.nth( 1 ) ).toBeInViewport( { ratio: 0.99 } );
			// The angler gave it no description, so it's no img to a screen reader.
			await expect( slides.nth( 1 ).locator( 'img' ) ).toBeVisible();
			await expect( slides.nth( 1 ).getByRole( 'link' ) ).toHaveCount( 0 );
		} );

		await test.step( 'Esc closes it, back at the same place on the page', async () => {
			await page.keyboard.press( 'Escape' );
			await expect( viewer ).toBeHidden();
			expect( await scrolled( page ) ).toBe( before );
		} );

		await test.step( 'The last square opens the viewer at its photo, and swipes on past those it hides to the video', async () => {
			await press( story.locator( '.creel-story-grid' ).getByRole( 'button' ).last() );
			await expect( shown ).toHaveText( `10 / ${ count }` );
			for ( let at = 11; at <= count; at++ ) {
				await swipeLeft( page, viewer );
				await expect( shown ).toHaveText( `${ at } / ${ count }` );
			}
			await expectAtStoryVideo( viewer, journal );
		} );
	} );

	test( 'opens the photo viewer on every photo and video in it, stepped with the keyboard on a PC @pc', async ( {
		page,
		journal,
	} ) => {
		const { photos, videos } = journal.session.story;
		const count = photos + videos;
		const { story, viewer, shown, slides, before } = await storyPartwayDown( page, lastSquare );
		const last = lastSquare( story );

		await test.step( 'Enter on the last square opens the viewer at its photo', async () => {
			await last.focus();
			await page.keyboard.press( 'Enter' );
			await expect( viewer ).toBeVisible();
			await expect( shown ).toHaveText( `10 / ${ count }` );
		} );

		await test.step( '→ goes on past the photos it hides to the video, which links to its catch', async () => {
			for ( let at = 11; at <= count; at++ ) {
				await page.keyboard.press( 'ArrowRight' );
				await expect( shown ).toHaveText( `${ at } / ${ count }` );
			}
			await expectAtStoryVideo( viewer, journal );
		} );

		await test.step( 'Esc closes it, back at the same place on the page', async () => {
			await page.keyboard.press( 'Escape' );
			await expect( viewer ).toBeHidden();
			expect( await scrolled( page ) ).toBe( before );
			await expect( last ).toBeFocused();
		} );

		await test.step( 'The link under a photo of a catch goes to the catch', async () => {
			await story.getByRole( 'button', { name: /full screen/ } ).first().click();
			await slides
				.first()
				.getByRole( 'link', { name: `${ journal.catches.full.title } →` } )
				.click();
			await expect( page ).toHaveURL( journal.catches.full.url );
		} );
	} );
} );

test.describe( 'A video the browser can\'t play', () => {
	test( 'shows its poster saying so in the frame and the photo viewer, where the browser can\'t play its type', async ( {
		page,
		press,
		journal,
	} ) => {
		// As a browser that plays no MP4 says.
		await page.addInitScript( () => {
			window.HTMLMediaElement.prototype.canPlayType = () => '';
		} );
		await page.goto( journal.catches.full.url );
		const media = page.locator( '.wp-block-creel-photos-and-videos' );
		const squares = media.locator( '.creel-media-strip' ).getByRole( 'button' );

		await test.step( 'Its square swaps it into the frame: its poster, saying so, with no controls', async () => {
			await press( squares.last() );
			await expectCantPlay( media.locator( '.creel-media-frame .creel-media-item' ).last() );
		} );

		await test.step( 'In the photo viewer too', async () => {
			const viewer = page.getByRole( 'dialog', { name: 'Photos and videos' } );
			await press( squares.first() );
			await press( media.locator( '.creel-media-frame' ).getByRole( 'button', { name: /full screen/ } ).first() );
			await expect( viewer ).toBeVisible();
			await viewer
				.locator( '.creel-viewer-track' )
				.evaluate( ( track ) => track.scrollTo( { left: track.scrollWidth, behavior: 'instant' } ) );
			const last = viewer.locator( '.creel-viewer-slide' ).last();
			await expect( last ).toBeInViewport( { ratio: 0.99 } );
			await expectCantPlay( last );
		} );
	} );

	test( 'shows its poster saying so in a story, once its file fails to play', async ( {
		page,
		journal,
	} ) => {
		// The video's file as a browser that can't decode it finds it.
		await page.route( /\.mp4(\?.*)?$/, ( route ) =>
			route.fulfill( { contentType: 'video/mp4', body: 'Not a video.' } ),
		);
		await page.goto( journal.session.url );
		const player = page.locator( '.creel-story .wp-video' );
		const video = player.locator( 'video' );
		await expect( video ).toHaveAttribute( 'controls' );
		await expect( player.locator( '.creel-cant-play-line' ) ).toHaveCount( 0 );

		await video.evaluate( ( played ) => played.play().catch( () => {} ) );

		await expectCantPlay( player );
	} );

	test( 'shows its poster saying so in the frame, once it plays with no picture', async ( {
		page,
		press,
		journal,
	} ) => {
		// As a browser lacking HEVC plays an iPhone clip's sound alone, with no error.
		await page.addInitScript( () => {
			Object.defineProperty( window.HTMLVideoElement.prototype, 'videoWidth', {
				get: () => 0,
			} );
		} );
		await page.goto( journal.catches.full.url );
		const media = page.locator( '.wp-block-creel-photos-and-videos' );
		await press( media.locator( '.creel-media-strip' ).getByRole( 'button' ).last() );
		const item = media.locator( '.creel-media-frame .creel-media-item' ).last();
		await expect( item.locator( 'video' ) ).toHaveAttribute( 'controls' );

		await item.locator( 'video' ).evaluate( ( played ) => played.play().catch( () => {} ) );

		await expectCantPlay( item );
	} );
} );

/**
 * Checks that a video in a box shows its poster with "This browser can't play this video." over
 * it, and no controls to play it with.
 *
 * @param {import('@playwright/test').Locator} box The box holding the video.
 */
async function expectCantPlay( box ) {
	const video = box.locator( 'video' );
	const line = box.getByText( 'This browser can’t play this video.' );
	await expect( line ).toBeVisible();
	await expect( video ).toBeVisible();
	await expect( video ).toHaveAttribute( 'poster', /\S/ );
	await expect( video ).not.toHaveAttribute( 'controls' );
	expect( await video.evaluate( ( player ) => player.paused ) ).toBe( true );
	const videoBox = await video.boundingBox();
	const lineBox = await line.boundingBox();
	expect( lineBox.y ).toBeGreaterThan( videoBox.y );
	expect( lineBox.y + lineBox.height ).toBeLessThan( videoBox.y + videoBox.height );
	expect( lineBox.x ).toBeGreaterThanOrEqual( videoBox.x );
	expect( lineBox.x + lineBox.width ).toBeLessThanOrEqual( videoBox.x + videoBox.width );
}

/**
 * The last square a story's grid shows, which says how many more there are.
 *
 * @param {import('@playwright/test').Locator} story The story.
 * @return {import('@playwright/test').Locator} The square.
 */
const lastSquare = ( story ) =>
	story.locator( '.creel-story-grid' ).getByRole( 'button' ).last();

/**
 * Scrolls a fishing session's page partway down, a photo of its story near the top, so coming
 * back to the same place means something.
 *
 * @param {import('@playwright/test').Page}                                                  page    The page.
 * @param {function(import('@playwright/test').Locator): import('@playwright/test').Locator} [photo]
 *                                                                                                   The photo, found in the story: its first if left out.
 */
async function storyPartwayDown(
	page,
	photo = ( story ) =>
		story.getByRole( 'button', { name: /full screen/ } ).first(),
) {
	const story = page.locator( '.creel-story' );
	const viewer = story.getByRole( 'dialog', { name: 'Photos and videos' } );
	await photo( story ).evaluate( ( button ) =>
		window.scrollTo( 0, window.scrollY + button.getBoundingClientRect().top - 40 ),
	);
	const before = await scrolled( page );
	expect( before ).toBeGreaterThan( 0 );

	return {
		story,
		viewer,
		shown: viewer.locator( '.creel-viewer-count' ),
		slides: viewer.locator( '.creel-viewer-slide' ),
		before,
	};
}

/**
 * Checks that the photo viewer has come to the story's video, the last, still and unloaded, with
 * the browser's controls and a link to the full catch, whose it is.
 *
 * @param {import('@playwright/test').Locator} viewer  The viewer.
 * @param {Object}                             journal The sample journal.
 */
async function expectAtStoryVideo( viewer, journal ) {
	const last = viewer.locator( '.creel-viewer-slide' ).last();
	await expect( last ).toBeInViewport( { ratio: 0.99 } );
	await expect( last.locator( 'video' ) ).toHaveAttribute( 'controls' );
	await expectUnplayed( last.locator( 'video' ) );
	await expect(
		last.getByRole( 'link', { name: `${ journal.catches.full.title } →` } ),
	).toHaveAttribute( 'href', journal.catches.full.url );
}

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
