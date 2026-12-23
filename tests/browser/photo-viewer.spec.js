/**
 * A catch's photos and videos on its page, as a visitor uses them: the strip shows each in the
 * big frame without moving the page, and the big photo opens the photo viewer, swiped through on a
 * phone and stepped with the keyboard on a PC, which closes back at the same place on the page.
 * The big photo steps through them in place too: by its edges, whose arrows show over it on a PC
 * and fade while a video plays, by ← and →, and by a swipe on a phone, stopping at the ends. Its
 * strip fills the row, 4 across on a PC and 3 on a phone, in up to 3 rows: past them, the last
 * square shown says how many more there are, is outlined while any photo it stands for shows, and
 * opens the viewer at its own photo.
 * And a fishing session's story: its gallery as such a big photo and strip, stepping through its
 * own photos, and every photo in the story opening the viewer on every photo and video in it, a
 * photo or video of a catch linking to it.
 * Wherever a video plays, a browser that can't play it shows its poster saying so.
 *
 * The full catch has a wide photo (its cover), a tall one, then a video; another catch has 14
 * photos, more than 3 rows hold on a PC (12) or a phone (9). The fishing session's
 * story places the full catch's wide photo, then a gallery of 11 of its own photos, which a PC's
 * 3 rows hold and a phone's don't, then the full catch's video.
 *
 * License: GPL-2.0-or-later
 */
import { test, expect } from './fixtures';
import {
	loadWholePage,
	spillingSideways,
	squaresOutOfLine,
	stripRows,
} from './layout';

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
 * snap back to that photo. The swipe must scroll the box, unless it's said to start at the last
 * photo, where it has nothing to wait for.
 *
 * @param {import('@playwright/test').Page}    page    The page.
 * @param {import('@playwright/test').Locator} box     The box.
 * @param {{atLast?: boolean}}                 [where] Whether it starts at the last photo.
 */
async function swipeLeft( page, box, { atLast = false } = {} ) {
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
	if ( atLast ) {
		return;
	}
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

test.describe( 'A catch\'s big photo', () => {
	test.beforeEach( async ( { page, journal } ) => {
		await page.goto( journal.catches.full.url );
	} );

	test( 'steps through the photos and video by its edges, their arrows shown over it, and stops at the ends @pc', async ( {
		page,
		journal,
	} ) => {
		const count = journal.catches.full.photos + journal.catches.full.videos;
		const { media, frame, shown, previous, next, squares, viewer } = bigPhoto( page );
		await frame.scrollIntoViewIfNeeded();
		const before = await scrolled( page );

		await test.step( 'Its arrows show only while the pointer is over it', async () => {
			await page.mouse.move( 0, 0 );
			await expect( next.locator( 'svg' ) ).toHaveCSS( 'opacity', '0' );
			await frame.hover();
			await expect( next.locator( 'svg' ) ).not.toHaveCSS( 'opacity', '0' );
		} );

		await test.step( 'The first has no ‹ edge, and its middle opens the photo viewer with the zoom-in pointer', async () => {
			await expect( previous ).toBeDisabled();
			await expect( previous.locator( 'svg' ) ).toHaveCSS( 'opacity', '0' );
			await expect( frame.getByRole( 'button', { name: /full screen/ } ) ).toHaveCSS( 'cursor', 'zoom-in' );
		} );

		await test.step( 'The right quarter steps on, in place, a dark shadow over it', async () => {
			const frameBox = await frame.boundingBox();
			const nextBox = await next.boundingBox();
			expect( nextBox.x + nextBox.width ).toBeCloseTo( frameBox.x + frameBox.width, 0 );
			expect( nextBox.width ).toBeCloseTo( frameBox.width / 4, -1 );
			await next.hover();
			await expect.poll( () => shadowOver( next ) ).toBe( '1' );
			await next.click();
			await expect( shown ).toHaveText( `2 / ${ count }` );
			await expect( frame.getByRole( 'button', { name: /photo 2 of/ } ) ).toBeInViewport( { ratio: 0.99 } );
			await expect( squares.nth( 1 ) ).toHaveAttribute( 'aria-current', 'true' );
			await expect( squares.first() ).toHaveAttribute( 'aria-current', 'false' );
			expect( await scrolled( page ) ).toBe( before );
		} );

		await test.step( 'A click in the middle opens the photo viewer at that photo', async () => {
			await frame.click();
			await expect( viewer ).toBeVisible();
			await expect( viewer.locator( '.creel-viewer-count' ) ).toHaveText( `2 / ${ count }` );
			await page.keyboard.press( 'Escape' );
			await expect( viewer ).toBeHidden();
		} );

		await test.step( 'On to the video, the last: no › edge, and the ‹ edge stops above its play bar', async () => {
			await next.click();
			await expect( shown ).toHaveText( `${ count } / ${ count }` );
			const video = media.locator( '.creel-media-frame video' );
			await expect( video ).toBeInViewport( { ratio: 0.99 } );
			await expectUnplayed( video );
			await expect( next ).toBeDisabled();
			await expect( next.locator( 'svg' ) ).toHaveCSS( 'opacity', '0' );
			const videoBox = await video.boundingBox();
			const previousBox = await previous.boundingBox();
			expect( previousBox.y + previousBox.height ).toBeLessThanOrEqual( videoBox.y + videoBox.height - 48 );
		} );

		await test.step( 'The left quarter steps back', async () => {
			await previous.click();
			await expect( shown ).toHaveText( `${ count - 1 } / ${ count }` );
			await expect( squares.nth( count - 2 ) ).toHaveAttribute( 'aria-current', 'true' );
			await expect( next ).toBeEnabled();
			// The count follows the slide halfway, so the big photo is waited for at rest: a scroll
			// started while it still slides could snap back to this photo, as a swipe could (see
			// swipeLeft()).
			await expectAtRestOn( media.locator( '.creel-media-item' ).nth( count - 2 ) );
			expect( await scrolled( page ) ).toBe( before );
		} );

		await test.step( 'A sideways scroll over an edge slides back too, as a trackpad\'s does', async () => {
			await previous.hover();
			for ( let tick = 0; tick < 3; tick++ ) {
				await page.mouse.wheel( -120, 0 );
			}
			await expect( shown ).toHaveText( `1 / ${ count }` );
			await expectAtRestOn( media.locator( '.creel-media-item' ).first() );
			expect( await scrolled( page ) ).toBe( before );
		} );
	} );

	test( 'steps on → and back on ← while it, an edge or a square has focus @pc', async ( {
		page,
		journal,
	} ) => {
		const count = journal.catches.full.photos + journal.catches.full.videos;
		const { frame, shown, previous, next, squares } = bigPhoto( page );
		await frame.scrollIntoViewIfNeeded();
		await page.mouse.move( 0, 0 );

		await test.step( 'From the big photo, which keeps the focus', async () => {
			await frame.getByRole( 'button', { name: /photo 1 of/ } ).focus();
			await page.keyboard.press( 'ArrowRight' );
			await expect( shown ).toHaveText( `2 / ${ count }` );
			await expect( frame.getByRole( 'button', { name: /photo 2 of/ } ) ).toBeFocused();
		} );

		await test.step( 'Onto the video, the focus going to an edge, its arrow showing', async () => {
			await page.keyboard.press( 'ArrowRight' );
			await expect( shown ).toHaveText( `${ count } / ${ count }` );
			await expect( previous ).toBeFocused();
			await expect( previous.locator( 'svg' ) ).not.toHaveCSS( 'opacity', '0' );
		} );

		await test.step( 'Stopping at the last', async () => {
			await page.keyboard.press( 'ArrowRight' );
			await expect( shown ).toHaveText( `${ count } / ${ count }` );
		} );

		await test.step( 'From an edge, back to the first, the focus handed to the other edge', async () => {
			await page.keyboard.press( 'ArrowLeft' );
			await expect( shown ).toHaveText( `${ count - 1 } / ${ count }` );
			await page.keyboard.press( 'ArrowLeft' );
			await expect( shown ).toHaveText( `1 / ${ count }` );
			await expect( previous ).toBeDisabled();
			await expect( next ).toBeFocused();
			await page.keyboard.press( 'ArrowLeft' );
			await expect( shown ).toHaveText( `1 / ${ count }` );
		} );

		await test.step( 'From a square, the focus following the current square', async () => {
			await squares.first().focus();
			await page.keyboard.press( 'ArrowRight' );
			await expect( shown ).toHaveText( `2 / ${ count }` );
			await expect( squares.nth( 1 ) ).toHaveAttribute( 'aria-current', 'true' );
			await expect( squares.nth( 1 ) ).toBeFocused();
		} );
	} );

	test( 'slides to the next photo on a swipe, with no arrows @phone', async ( {
		page,
		press,
		journal,
	} ) => {
		const count = journal.catches.full.photos + journal.catches.full.videos;
		const { frame, shown, previous, next, squares } = bigPhoto( page );
		await frame.scrollIntoViewIfNeeded();
		const before = await scrolled( page );
		await expect( previous ).toBeHidden();
		await expect( next ).toBeHidden();

		await test.step( 'A swipe slides to the next', async () => {
			await swipeLeft( page, frame );
			await expect( shown ).toHaveText( `2 / ${ count }` );
			await expect( frame.getByRole( 'button', { name: /photo 2 of/ } ) ).toBeInViewport( { ratio: 0.99 } );
			await expect( squares.nth( 1 ) ).toHaveAttribute( 'aria-current', 'true' );
		} );

		await test.step( 'And on to the video', async () => {
			await swipeLeft( page, frame );
			await expect( shown ).toHaveText( `${ count } / ${ count }` );
			await expect( frame.locator( 'video' ) ).toBeInViewport( { ratio: 0.99 } );
			expect( await scrolled( page ) ).toBe( before );
		} );

		await test.step( 'Where it stops, the last', async () => {
			await swipeLeft( page, frame, { atLast: true } );
			await expectAtRestOn( frame.locator( '.creel-media-item' ).last() );
			await expect( shown ).toHaveText( `${ count } / ${ count }` );
		} );

		await test.step( 'A tap on a square still shows its photo', async () => {
			await press( squares.first() );
			await expect( shown ).toHaveText( `1 / ${ count }` );
			await expect( frame.getByRole( 'button', { name: /photo 1 of/ } ) ).toBeInViewport( { ratio: 0.99 } );
		} );
	} );

	test( 'fades its arrows and count while a video plays, back when the pointer moves over it or it pauses @pc', async ( {
		page,
		journal,
	} ) => {
		const count = journal.catches.full.photos + journal.catches.full.videos;
		const { frame, shown, previous, squares } = bigPhoto( page );
		await frame.scrollIntoViewIfNeeded();
		await squares.last().click();
		await expect( shown ).toHaveText( `${ count } / ${ count }` );
		const video = frame.locator( 'video' );
		await expectAtRestOn( frame.locator( '.creel-media-item' ).last() );
		await frame.hover();
		await expect( previous.locator( 'svg' ) ).not.toHaveCSS( 'opacity', '0' );

		await test.step( 'While it plays, they fade as its own controls do', async () => {
			// Muted, so it may play without a press, and looping, as the sample clip is a second long.
			await video.evaluate( ( player ) => {
				player.muted = true;
				player.loop = true;
				return player.play();
			} );
			await expect( previous.locator( 'svg' ) ).toHaveCSS( 'opacity', '0' );
			await expect( shown ).toHaveCSS( 'opacity', '0' );
		} );

		await test.step( 'The pointer moving over it brings them back, for a while', async () => {
			const { x, y, width, height } = await frame.boundingBox();
			await page.mouse.move( x + ( width / 2 ) + 10, y + ( height / 3 ) );
			await expect( previous.locator( 'svg' ) ).not.toHaveCSS( 'opacity', '0' );
			await expect( shown ).not.toHaveCSS( 'opacity', '0' );
			await expect( shown ).toHaveCSS( 'opacity', '0' );
		} );

		await test.step( 'Pausing it brings them back', async () => {
			await video.evaluate( ( player ) => player.pause() );
			await expect( previous.locator( 'svg' ) ).not.toHaveCSS( 'opacity', '0' );
			await expect( shown ).not.toHaveCSS( 'opacity', '0' );
		} );

		await test.step( 'A video stepped away from pauses', async () => {
			await video.evaluate( ( player ) => player.play() );
			await expect( shown ).toHaveCSS( 'opacity', '0' );
			// Faded, the edges let the pointer through until it moves.
			const { x, y, width, height } = await previous.boundingBox();
			await page.mouse.move( x + ( width / 2 ), y + ( height / 2 ) );
			await previous.click();
			await expect( shown ).toHaveText( `${ count - 1 } / ${ count }` );
			await expect.poll( () => video.evaluate( ( player ) => player.paused ) ).toBe( true );
		} );
	} );
} );

test.describe( 'A catch\'s strip, with more photos than 3 rows hold', () => {
	test.beforeEach( async ( { page, journal } ) => {
		await page.goto( journal.catches.manyPhotos.url );
	} );

	test( 'fills the row 4 across, in 3 rows, the 12th square saying how many more, outlined while any it stands for shows @pc', async ( {
		page,
		journal,
	} ) => {
		const count = journal.catches.manyPhotos.photos;
		const { frame, shown, next, squares, viewer } = bigPhoto( page );
		const more = squares.last();
		await squares.last().scrollIntoViewIfNeeded();

		await test.step( 'Twelve squares fill 3 rows of 4, each row ending at the column\'s edges', async () => {
			await expect( squares ).toHaveCount( 12 );
			const layout = await stripRows( page.locator( '.creel-media-strip' ) );
			expect( squaresOutOfLine( layout, 4 ) ).toEqual( [] );
			expect( layout.rows ).toHaveLength( 3 );
			expect( await spillingSideways( page ) ).toEqual( [] );
		} );

		await test.step( 'The 12th says how many more there are, dimmed under it, and no other square is dimmed', async () => {
			await expect( more ).toHaveText( `+${ count - 12 }` );
			await expect( more ).toHaveAccessibleName( `Open ${ journal.catches.manyPhotos.title }, photo 12 of ${ count } full screen: ${ count - 12 } more photos` );
			await expectDimmedUnder( more );
			await expect( squares.first() ).toHaveCSS( 'opacity', '1' );
			await expect( squares.nth( 1 ) ).toHaveCSS( 'opacity', '1' );
		} );

		await test.step( 'The current square is outlined, 3 px thick and 2 px out', async () => {
			await squares.nth( 10 ).click();
			await expect( shown ).toHaveText( `11 / ${ count }` );
			await expectOutlined( squares.nth( 10 ) );
			await expect( more ).toHaveAttribute( 'aria-current', 'false' );
		} );

		await test.step( 'The "+N" square is outlined while its photo, and any after it, shows', async () => {
			await frame.hover();
			for ( const at of [ 12, 13, 14 ] ) {
				await next.click();
				await expect( shown ).toHaveText( `${ at } / ${ count }` );
				await expectOutlined( more );
			}
			await expect( squares.nth( 10 ) ).toHaveAttribute( 'aria-current', 'false' );
		} );

		await test.step( 'It opens the photo viewer at its own photo, and the focus comes back to it', async () => {
			await more.click();
			await expect( viewer ).toBeVisible();
			await expect( viewer.locator( '.creel-viewer-count' ) ).toHaveText( `12 / ${ count }` );
			await page.keyboard.press( 'Escape' );
			await expect( viewer ).toBeHidden();
			await expect( more ).toBeFocused();
		} );

		await test.step( '← and → from a square move the focus onto the "+N" square, and off it', async () => {
			await squares.nth( 10 ).click();
			await expect( shown ).toHaveText( `11 / ${ count }` );
			await page.keyboard.press( 'ArrowRight' );
			await expect( shown ).toHaveText( `12 / ${ count }` );
			await expect( more ).toBeFocused();
			await page.keyboard.press( 'ArrowRight' );
			await expect( shown ).toHaveText( `13 / ${ count }` );
			await expect( more ).toBeFocused();
			await page.keyboard.press( 'ArrowLeft' );
			await expect( shown ).toHaveText( `12 / ${ count }` );
			await expect( more ).toBeFocused();
			await page.keyboard.press( 'ArrowLeft' );
			await expect( shown ).toHaveText( `11 / ${ count }` );
			await expect( squares.nth( 10 ) ).toBeFocused();
		} );
	} );

	test( 'fills the row 3 across on a phone, in 3 rows, the 9th square saying how many more @phone', async ( {
		page,
		press,
		journal,
	} ) => {
		const count = journal.catches.manyPhotos.photos;
		const { frame, shown, squares, viewer } = bigPhoto( page );
		const more = squares.last();
		await squares.last().scrollIntoViewIfNeeded();

		await test.step( 'Nine squares fill 3 rows of 3, each row ending at the column\'s edges', async () => {
			await expect( squares ).toHaveCount( 9 );
			const layout = await stripRows( page.locator( '.creel-media-strip' ) );
			expect( squaresOutOfLine( layout, 3 ) ).toEqual( [] );
			expect( layout.rows ).toHaveLength( 3 );
			expect( await spillingSideways( page ) ).toEqual( [] );
		} );

		await test.step( 'The 9th says how many more there are, dimmed under it', async () => {
			await expect( more ).toHaveText( `+${ count - 9 }` );
			await expect( more ).toHaveAccessibleName( new RegExp( `photo 9 of ${ count } full screen: ${ count - 9 } more photos$` ) );
			await expectDimmedUnder( more );
		} );

		await test.step( 'A swipe past it keeps the "+N" square outlined', async () => {
			await press( squares.nth( 7 ) );
			await expect( shown ).toHaveText( `8 / ${ count }` );
			await expectOutlined( squares.nth( 7 ) );
			await frame.scrollIntoViewIfNeeded();
			await swipeLeft( page, frame );
			await expect( shown ).toHaveText( `9 / ${ count }` );
			await expectOutlined( more );
			await swipeLeft( page, frame );
			await expect( shown ).toHaveText( `10 / ${ count }` );
			await expectOutlined( more );
		} );

		await test.step( 'A tap opens the photo viewer at its own photo', async () => {
			await press( more );
			await expect( viewer ).toBeVisible();
			await expect( viewer.locator( '.creel-viewer-count' ) ).toHaveText( `9 / ${ count }` );
		} );
	} );
} );

test.describe( 'A fishing session\'s story', () => {
	test.beforeEach( async ( { page, journal } ) => {
		await page.goto( journal.session.url );
	} );

	test( 'draws its gallery as a big photo and strip, 4 across in 3 rows, stepping through the gallery\'s photos alone @pc', async ( {
		page,
		journal,
	} ) => {
		const { gallery, photos, videos } = journal.session.story;
		const count = photos + videos;
		const { frame, shown, previous, next, squares, viewer } = bigPhoto( page, STORY_GALLERY );
		await squares.last().scrollIntoViewIfNeeded();

		await test.step( 'Its strip fills the row 4 across, its 3 rows holding every photo', async () => {
			await expect( squares ).toHaveCount( gallery );
			await expect( squares.last() ).not.toContainText( '+' );
			const layout = await stripRows( page.locator( `${ STORY_GALLERY } .creel-media-strip` ) );
			expect( squaresOutOfLine( layout, 4 ) ).toEqual( [] );
			expect( layout.rows ).toHaveLength( 3 );
			expect( await spillingSideways( page ) ).toEqual( [] );
			await loadWholePage( page );
			expect(
				await squares
					.locator( 'img' )
					.evaluateAll( ( pictures ) => pictures.map( ( photo ) => photo.naturalWidth > 0 ) ),
			).toEqual( Array( gallery ).fill( true ) );
		} );

		await test.step( 'Its right edge steps on, in place', async () => {
			await frame.scrollIntoViewIfNeeded();
			const before = await scrolled( page );
			await expect( shown ).toHaveText( `1 / ${ gallery }` );
			await expect( previous ).toBeDisabled();
			await frame.hover();
			await next.click();
			await expect( shown ).toHaveText( `2 / ${ gallery }` );
			await expect( frame.getByRole( 'button', { name: /photo 2 of/ } ) ).toBeInViewport( { ratio: 0.99 } );
			await expect( squares.nth( 1 ) ).toHaveAttribute( 'aria-current', 'true' );
			expect( await scrolled( page ) ).toBe( before );
		} );

		await test.step( 'It stops at the gallery\'s last photo, not going on to the story\'s video', async () => {
			await squares.last().click();
			await expect( shown ).toHaveText( `${ gallery } / ${ gallery }` );
			await frame.getByRole( 'button', { name: new RegExp( `photo ${ gallery } of` ) } ).focus();
			await page.keyboard.press( 'ArrowRight' );
			await expect( shown ).toHaveText( `${ gallery } / ${ gallery }` );
			await expect( next ).toBeDisabled();
		} );

		await test.step( 'Its middle opens the photo viewer at that photo, in the story\'s order, and → goes on to the video', async () => {
			await page.keyboard.press( 'Enter' );
			await expect( viewer ).toBeVisible();
			await expect( viewer.locator( '.creel-viewer-count' ) ).toHaveText( `${ 1 + gallery } / ${ count }` );
			await page.keyboard.press( 'ArrowRight' );
			await expect( viewer.locator( '.creel-viewer-count' ) ).toHaveText( `${ count } / ${ count }` );
			await expectAtStoryVideo( viewer, journal );
		} );

		await test.step( 'Esc closes it, the focus back on the big photo', async () => {
			await page.keyboard.press( 'Escape' );
			await expect( viewer ).toBeHidden();
			await expect( frame.getByRole( 'button', { name: new RegExp( `photo ${ gallery } of` ) } ) ).toBeFocused();
		} );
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

		await test.step( 'A swipe on the gallery\'s big photo steps through its photos in place', async () => {
			const { frame, shown: inPlace } = bigPhoto( page, STORY_GALLERY );
			await frame.scrollIntoViewIfNeeded();
			await swipeLeft( page, frame );
			await expect( inPlace ).toHaveText( `2 / ${ journal.session.story.gallery }` );
			await expect( viewer ).toBeHidden();
		} );

		await test.step( 'Its 9th square says how many more, opening the viewer at its photo, which swipes on past those it hides to the video', async () => {
			const more = lastSquare( story );
			await expect( more ).toHaveText( `+${ journal.session.story.gallery - 9 }` );
			await press( more );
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
		const { story, viewer, shown, slides, before } = await storyPartwayDown( page, galleryPhoto );
		const first = galleryPhoto( story );

		await test.step( 'Enter on the gallery\'s big photo opens the viewer at its photo, after the one placed before it', async () => {
			await first.focus();
			await page.keyboard.press( 'Enter' );
			await expect( viewer ).toBeVisible();
			await expect( shown ).toHaveText( `2 / ${ count }` );
		} );

		await test.step( '→ goes on through the gallery\'s photos to the video, which links to its catch', async () => {
			for ( let at = 3; at <= count; at++ ) {
				await page.keyboard.press( 'ArrowRight' );
				await expect( shown ).toHaveText( `${ at } / ${ count }` );
			}
			await expectAtStoryVideo( viewer, journal );
		} );

		await test.step( 'Esc closes it, back at the same place on the page', async () => {
			await page.keyboard.press( 'Escape' );
			await expect( viewer ).toBeHidden();
			expect( await scrolled( page ) ).toBe( before );
			await expect( first ).toBeFocused();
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

		await test.step( 'Its square shows it in the frame: its poster, saying so, with no controls', async () => {
			await press( squares.last() );
			const item = media.locator( '.creel-media-frame .creel-media-item' ).last();
			await expectAtRestOn( item );
			await expectCantPlay( item );
		} );

		await test.step( 'In the photo viewer too', async () => {
			const viewer = page.getByRole( 'dialog', { name: 'Photos and videos' } );
			await press( squares.first() );
			await expectAtRestOn( media.locator( '.creel-media-frame .creel-media-item' ).first() );
			await press( media.locator( '.creel-media-frame' ).getByRole( 'button', { name: /full screen/ } ) );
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
		await expectAtRestOn( item );
		await expect( item.locator( 'video' ) ).toHaveAttribute( 'controls' );

		await item.locator( 'video' ).evaluate( ( played ) => played.play().catch( () => {} ) );

		await expectCantPlay( item );
	} );
} );

/**
 * A big photo's parts: a catch's Photos & videos block's, or a story gallery's.
 *
 * @param {import('@playwright/test').Page} page     The page.
 * @param {string}                          [within] A selector for what holds it: the catch's
 *                                                   block if left out.
 * @return {Object<string, import('@playwright/test').Locator>} What holds it, its frame, count,
 *                                                              edges and squares, and the photo
 *                                                              viewer.
 */
function bigPhoto( page, within = '.wp-block-creel-photos-and-videos' ) {
	const media = page.locator( within );
	const frame = media.locator( '.creel-media-frame' );

	return {
		media,
		frame,
		shown: frame.locator( '.creel-media-count' ),
		previous: frame.getByRole( 'button', { name: 'Previous photo' } ),
		next: frame.getByRole( 'button', { name: 'Next photo' } ),
		squares: media.locator( '.creel-media-strip' ).getByRole( 'button' ),
		viewer: page.getByRole( 'dialog', { name: 'Photos and videos' } ),
	};
}

/**
 * Waits for the big photo to come to rest on one of its photos or videos, whole in its frame, so
 * what's measured or pressed next isn't still sliding.
 *
 * @param {import('@playwright/test').Locator} item The photo or video (.creel-media-item).
 */
async function expectAtRestOn( item ) {
	await expect
		.poll( () =>
			item.evaluate( ( slide ) =>
				Math.round(
					slide.getBoundingClientRect().left -
						slide.closest( '.creel-media-frame' ).getBoundingClientRect().left,
				),
			),
		)
		.toBe( 0 );
}

/**
 * Checks that a square of the strip is the current one, outlined in the text colour, 3 px thick
 * and 2 px out.
 *
 * @param {import('@playwright/test').Locator} square The square.
 */
async function expectOutlined( square ) {
	await expect( square ).toHaveAttribute( 'aria-current', 'true' );
	await expect( square ).toHaveCSS( 'outline-style', 'solid' );
	await expect( square ).toHaveCSS( 'outline-width', '3px' );
	await expect( square ).toHaveCSS( 'outline-offset', '2px' );
	const { color, outlineColor } = await square.evaluate( ( button ) => {
		const style = window.getComputedStyle( button );
		return { color: style.color, outlineColor: style.outlineColor };
	} );
	expect( outlineColor, 'The outline is in the text colour.' ).toBe( color );
}

/**
 * Checks that a "+N" square shows its photo dimmed under its "+N".
 *
 * @param {import('@playwright/test').Locator} more The square.
 */
async function expectDimmedUnder( more ) {
	await expect( more.locator( 'img' ) ).toBeVisible();
	const count = more.locator( '.creel-media-more-count' );
	await expect( count ).toBeVisible();
	await expect( count ).toHaveCSS( 'background-color', 'rgba(0, 0, 0, 0.5)' );
	const [ square, over ] = await Promise.all( [
		more.boundingBox(),
		count.boundingBox(),
	] );
	expect( over, 'It covers the whole square.' ).toEqual( square );
}

/**
 * How strongly the dark shadow over an edge of the big photo shows, from 0 to 1.
 *
 * @param {import('@playwright/test').Locator} edge The edge.
 * @return {Promise<string>} Its opacity.
 */
const shadowOver = ( edge ) =>
	edge.evaluate( ( button ) => window.getComputedStyle( button, '::before' ).opacity );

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
 * What holds the story's gallery's big photo and strip.
 */
const STORY_GALLERY = '.creel-story .creel-media';

/**
 * The last square a story gallery's strip shows: on a phone, one saying how many more there are.
 *
 * @param {import('@playwright/test').Locator} story The story.
 * @return {import('@playwright/test').Locator} The square.
 */
const lastSquare = ( story ) =>
	story.locator( '.creel-media-strip' ).getByRole( 'button' ).last();

/**
 * The story gallery's big photo, at its first photo: the button opening the photo viewer.
 *
 * @param {import('@playwright/test').Locator} story The story.
 * @return {import('@playwright/test').Locator} The button.
 */
const galleryPhoto = ( story ) =>
	story
		.locator( '.creel-media-frame' )
		.getByRole( 'button', { name: /photo 1 of/ } );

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
