/**
 * Photo import's Fill in step, signed in as the site's admin, at a PC's size and a phone's: the
 * angler gives a catch its species, size, kept or released, location, gear and notes, publishes it,
 * and moves between catches, back to Groups and into Fill in again from a catch there; the last
 * catch's Next opens Finish catches. The files are made up, with fake GPS, by
 * tests/browser/sample-journal.php: each device's Fill in test has its own, taken on a day of
 * their own.
 *
 * License: GPL-2.0-or-later
 */

import { test, expect, catchesOn, pickGear, whenOf } from './fixtures';
import { spillingSideways } from './layout';

// Signed in as the site's admin, as in photo-import.spec.js.
test.use( { storageState: process.env.STORAGE_STATE_PATH } );

/**
 * Where a drag across the strip goes from and to: the middle of one thumbnail, and the start of
 * the place another is at.
 *
 * @param {import('@playwright/test').Locator} strip The strip.
 * @param {number}                             from  The thumbnail dragged, from 0.
 * @param {number}                             to    The place it's dragged to, from 0.
 * @return {Promise<{start: {x: number, y: number}, end: {x: number, y: number}}>} The points.
 */
async function dragPoints( strip, from, to ) {
	await strip.evaluate( ( element ) => element.scrollIntoView( { block: 'center' } ) );
	const [ dragged, place ] = await Promise.all(
		[ from, to ].map( ( at ) => strip.getByRole( 'button' ).nth( at ).boundingBox() ),
	);

	return {
		start: { x: dragged.x + ( dragged.width / 2 ), y: dragged.y + ( dragged.height / 2 ) },
		end: { x: place.x + 4, y: place.y + ( place.height / 2 ) },
	};
}

/**
 * Moves the strip's second file to the front: dragged by mouse, or on a touch screen by a finger
 * held still until the thumbnail lifts, then dragged.
 *
 * @param {import('@playwright/test').Page}    page     The page.
 * @param {import('@playwright/test').Locator} strip    The strip.
 * @param {boolean}                            hasTouch Whether the device has a touch screen.
 */
async function moveSecondFirst( page, strip, hasTouch ) {
	const { start, end } = await dragPoints( strip, 1, 0 );
	if ( hasTouch ) {
		await dragFinger( page, start, end, strip.locator( '.is-held' ) );
		return;
	}
	await page.mouse.move( start.x, start.y );
	await page.mouse.down();
	await page.mouse.move( end.x, end.y, { steps: 8 } );
	await page.mouse.up();
}

/**
 * Uses the poster dialog as the device would: a phone taps its buttons, a PC uses the keyboard.
 *
 * @param {import('@playwright/test').Page}                               page     The page.
 * @param {import('@playwright/test').Locator}                            dialog   The dialog.
 * @param {boolean}                                                       hasTouch Whether the device has a touch screen.
 * @param {(target: import('@playwright/test').Locator) => Promise<void>} press    Clicks, or taps on a touch screen.
 * @param {'Cancel'|'One frame on'|'One frame back'}                      button   The button a phone taps.
 */
async function inPosterDialog( page, dialog, hasTouch, press, button ) {
	if ( hasTouch ) {
		await press( dialog.getByRole( 'button', { name: button } ) );
		return;
	}
	const keys = { Cancel: 'Escape', 'One frame on': 'ArrowRight', 'One frame back': 'ArrowLeft' };
	await page.keyboard.press( keys[ button ] );
}

/**
 * On a touch screen, checks that a finger that moves without holding first moves no file: going up
 * from a thumbnail scrolls the page, and going across doesn't drag it. A mouse has no such moves.
 *
 * @param {import('@playwright/test').Page}    page     The page.
 * @param {import('@playwright/test').Locator} strip    The strip.
 * @param {boolean}                            hasTouch Whether the device has a touch screen.
 */
async function swipeFromStrip( page, strip, hasTouch ) {
	if ( ! hasTouch ) {
		return;
	}
	const first = strip.getByRole( 'button' ).first();
	const name = await first.getAttribute( 'aria-label' );
	const { start } = await dragPoints( strip, 1, 0 );
	const scrolled = () => page.evaluate( () => window.scrollY );
	const before = await scrolled();
	await dragFinger( page, start, { x: start.x, y: start.y - 120 } );
	await expect.poll( scrolled ).toBeGreaterThan( before );
	await expect( first ).toHaveAttribute( 'aria-label', name );

	const across = await dragPoints( strip, 1, 0 );
	await dragFinger( page, across.start, across.end );
	await expect( strip.locator( '.is-held' ) ).toHaveCount( 0 );
	await expect( first ).toHaveAttribute( 'aria-label', name );
}

/**
 * Drags a finger from one point to another and lets go, first holding it still until what it
 * holds lifts, if told what shows then. Chrome takes these touches as a real finger's:
 * Playwright's own touch screen only taps.
 *
 * @param {import('@playwright/test').Page}    page   The page.
 * @param {{x: number, y: number}}             start  Where the finger goes down.
 * @param {{x: number, y: number}}             end    Where it lets go.
 * @param {import('@playwright/test').Locator} [held] What shows once a hold has lifted it.
 */
async function dragFinger( page, start, end, held ) {
	const chrome = await page.context().newCDPSession( page );
	const touch = ( type, at ) =>
		chrome.send( 'Input.dispatchTouchEvent', { type, touchPoints: at ? [ at ] : [] } );
	await touch( 'touchStart', start );
	if ( held ) {
		await expect( held ).toBeVisible();
	}
	for ( let step = 1; step <= 8; step++ ) {
		await touch( 'touchMove', {
			x: start.x + ( ( ( end.x - start.x ) * step ) / 8 ),
			y: start.y + ( ( ( end.y - start.y ) * step ) / 8 ),
		} );
	}
	await touch( 'touchEnd' );
	await chrome.detach();
}

/**
 * How Fill in is laid out: one column, the form under the photos, or two, the form beside them,
 * and whether the photos stay in view as the page scrolls to the end.
 *
 * @param {import('@playwright/test').Page}    page The page.
 * @param {import('@playwright/test').Locator} app  Photo import.
 * @return {Promise<string>} 'one', or 'two, photos in view' or 'two, photos scrolled away', or
 *                           what the boxes are if neither.
 */
async function columnsOf( page, app ) {
	const media = await app.locator( '.creel-import-fill-media' ).boundingBox();
	const form = await app.locator( '.creel-import-fill-form' ).boundingBox();
	if ( form.y >= media.y + media.height - 1 ) {
		return 'one';
	}
	if ( form.x < media.x + media.width || media.width > 561 ) {
		return JSON.stringify( { media, form } );
	}
	await page.mouse.wheel( 0, 3000 );
	await page.waitForFunction( () => window.scrollY > 0 || document.documentElement.scrollHeight <= window.innerHeight );
	// The photos, with the strip and the date line under them, all above the bottom bar.
	const photos = await app.locator( '.creel-import-fill-media' ).boundingBox();
	const bar = await app.locator( '.creel-import-fill-bar' ).boundingBox();

	return photos.y >= 0 && photos.y + photos.height <= bar.y
		? 'two, photos in view'
		: 'two, photos scrolled away';
}

test.describe( 'Photo import: Fill in', () => {
	test( 'fills in a catch and publishes it, one catch per screen', async ( {
		admin,
		page,
		press,
		hasTouch,
		isMobile,
		requestUtils,
		fillInSamples,
	} ) => {
		const app = page.locator( '.creel-photo-import' );
		const steps = app.getByRole( 'navigation', { name: 'Photo import steps' } );
		const current = steps.locator( '[aria-current="step"]' );
		const photos = app.getByRole( 'region', { name: 'Photos and videos' } );
		const strip = app.getByRole( 'group', { name: 'Order of the photos and videos' } );
		const species = app.getByRole( 'combobox', { name: 'Species' } );
		const publish = app.getByRole( 'button', { name: 'Publish', exact: true } );
		const next = app.getByRole( 'button', { name: 'Next ›' } );
		const more = app.locator( 'details.creel-import-more' );
		// Script errors on the way, such as a removed map's still measuring itself.
		const errors = [];
		page.on( 'pageerror', ( error ) => errors.push( error.message ) );

		await test.step( 'Groups\' Next opens Fill in at the first catch', async () => {
			await admin.visitAdminPage( 'edit.php', 'post_type=creel_catch&page=creel-import' );
			await app.getByLabel( 'Add photos and videos' ).setInputFiles( fillInSamples.paths );
			await press( app.getByRole( 'button', { name: 'Next: groups ›' } ) );
			const fillIn = app.getByRole( 'button', { name: 'Next: fill in 3 catches ›' } );
			await expect( fillIn ).toBeEnabled( { timeout: 120_000 } );
			await press( fillIn );
			await expect( current ).toHaveText( /Fill in: catch 1 of 3/ );
			await expect( steps.getByRole( 'button', { name: 'Upload' } ) ).toBeVisible();
			await expect( steps.getByRole( 'button', { name: 'Groups' } ) ).toBeVisible();
		} );

		await test.step( 'The whole photos in a 3:4 box, the strip, and the date line', async () => {
			await expect( photos.getByRole( 'img', { name: 'Photo' } ) ).toHaveCount( 3 );
			const box = await photos.boundingBox();
			expect( box.height / box.width ).toBeCloseTo( 4 / 3, 1 );
			await expect( strip.getByRole( 'button' ) ).toHaveCount( 3 );
			await expect( strip.getByRole( 'button' ).first() ).toContainText( 'Cover' );
			const when = app.locator( '.creel-import-when' );
			await expect( when ).toContainText( whenOf( fillInSamples.day, '06:00' ) );
			await expect( when ).not.toContainText( 'No fishing session' );
			// Dated, its Change is shut.
			await expect( when.getByRole( 'button', { name: 'Change' } ) ).toHaveAttribute(
				'aria-expanded',
				'false',
			);
			await expect( publish ).toBeDisabled();
			await expect( app.getByText( 'Needs a species', { exact: true } ) ).toBeVisible();
			expect( await spillingSideways( page, '.creel-photo-import' ) ).toEqual( [] );
		} );

		await test.step( 'Species, size, kept or released, location and gear', async () => {
			await species.fill( 'Smallmouth' );
			await press( app.getByRole( 'option', { name: /^Smallmouth Bass/ } ).first() );
			await expect( species ).toHaveValue( 'Smallmouth Bass' );
			await expect( app.getByText( 'Needs a species', { exact: true } ) ).toHaveCount( 0 );
			await expect( publish ).toBeEnabled();

			await app.getByLabel( 'Length (in)' ).fill( '18.5' );
			await app.getByLabel( 'Weight (lb)' ).fill( '3.3' );
			const released = app.getByRole( 'button', { name: 'Released' } );
			await press( released );
			await expect( released ).toHaveAttribute( 'aria-pressed', 'true' );
			// The locations are listed under the field as it's typed in, not as autofill hints.
			const location = app.getByRole( 'combobox', { name: 'Location' } );
			const suggestions = app.getByRole( 'listbox', { name: 'Suggestions' } );
			await location.fill( 'breakw' );
			await expect( suggestions ).toBeVisible();
			const field = await location.boundingBox();
			expect( ( await suggestions.boundingBox() ).y ).toBeGreaterThanOrEqual( field.y + field.height );
			await press( suggestions.getByRole( 'option', { name: 'Sample Breakwater' } ) );
			await expect( location ).toHaveValue( 'Sample Breakwater' );
			await expect( suggestions ).toBeHidden();
			// The gear is listed under its fields as it's typed in too.
			await pickGear( app.getByLabel( 'Combo' ), press, 'Sample Surf Combo' );
			await expect( app.getByLabel( 'Combo' ) ).toHaveValue( 'Sample Surf Combo' );
			await pickGear( app.getByLabel( 'Bait' ), press, 'Sample Paddle Tail' );
			await expect( app.getByLabel( 'Bait' ) ).toHaveValue( 'Sample Paddle Tail' );
			// Terminal tackle is listed and shown with its gear note, its paragraphs on one line.
			const jigHead = 'Sample Jig Head - A round head with a strong wire hook, for soft plastics bounced slowly along a sandy bottom in the surf., The paint chips after a few rocks, so carry spares.';
			await pickGear( app.getByLabel( 'Add terminal tackle' ), press, jigHead );
			await expect( app.getByLabel( 'Terminal tackle 1' ) ).toHaveValue( jigHead );
			await expect( app.getByLabel( 'Add terminal tackle' ) ).toHaveValue( '' );
		} );

		await test.step( '"More" holds the notes and the Conditions box, and stays open', async () => {
			await expect( more ).not.toHaveAttribute( 'open', '' );
			await expect( app.getByRole( 'region', { name: 'Conditions' } ), 'Shut, More hides the box.' ).toBeHidden();
			await press( more.locator( 'summary' ) );
			await expect( more ).toHaveAttribute( 'open', '' );
			await more.getByLabel( 'Notes' ).fill( 'Made-up notes from the Fill in test.' );
			await expect( more.getByLabel( 'Private note' ) ).toBeVisible();
			await expect( more.getByLabel( 'Privacy level' ) ).toBeVisible();
			await expect( more.getByLabel( 'Title' ) ).toBeVisible();
			await expect( more.getByRole( 'region', { name: 'Conditions' } ) ).toBeVisible();
			await expect( more.getByRole( 'checkbox', { name: 'Allow comments' } ) ).toBeVisible();
		} );

		await test.step( 'Publish saves and publishes it, and unticked, not its fishing session', async () => {
			// Groups made its session a draft. Published, it would lead the Sessions page, whose
			// tests run alongside this one, so it's published only in finish-catches.spec.js.
			const withSession = app.getByRole( 'checkbox', { name: 'Also publish its fishing session' } );
			await expect( withSession ).toBeChecked();
			await press( withSession );
			await expect( withSession ).not.toBeChecked();
			await press( publish );
			await expect( app.getByText( '✓ Published' ) ).toBeVisible();
			await expect( withSession ).toHaveCount( 0 );

			const [ first ] = await catchesOn( requestUtils, fillInSamples.day );
			expect( first.status ).toBe( 'publish' );
			const session = await requestUtils.rest( {
				path: `/wp/v2/sessions/${ first.session }`,
				params: { context: 'edit', _fields: 'status' },
			} );
			expect( session.status ).toBe( 'draft' );
			expect( first.title.raw ).toContain( 'Smallmouth Bass' );
			expect( first.length_cm ).toBeCloseTo( 46.99, 2 );
			expect( first.weight_kg ).toBeCloseTo( 1.4969, 3 );
			expect( first.kept_or_released ).toBe( 'released' );
			expect( first.location_name ).toBe( 'Sample Breakwater' );
			expect( first.combo ).toBeGreaterThan( 0 );
			expect( first.rod ).toBeGreaterThan( 0 );
			expect( first.bait ).toBeGreaterThan( 0 );
			expect( first.tackle ).toHaveLength( 1 );
			expect( first.notes ).toBe( 'Made-up notes from the Fill in test.' );
		} );

		await test.step( 'Next saves and opens the next catch, and ‹ goes back', async () => {
			await press( next );
			await expect( current ).toHaveText( /Fill in: catch 2 of 3/ );
			await expect( species ).toHaveValue( '' );
			await expect( more, 'More stays as the angler left it.' ).toHaveAttribute( 'open', '' );
			await app.getByLabel( 'Length (in)' ).fill( '12' );

			await press( app.getByRole( 'button', { name: 'Previous catch' } ) );
			await expect( current ).toHaveText( /Fill in: catch 1 of 3/ );
			await expect( species ).toHaveValue( 'Smallmouth Bass' );
			await expect( app.getByLabel( 'Length (in)' ) ).toHaveValue( '18.5' );

			await press( next );
			await expect( current ).toHaveText( /Fill in: catch 2 of 3/ );
			await expect( app.getByLabel( 'Length (in)' ) ).toHaveValue( '12' );
		} );

		await test.step( 'A video plays in its slide, and says which frame is its poster', async () => {
			await press( next );
			await expect( current ).toHaveText( /Fill in: catch 3 of 3/ );
			await expect( strip.getByRole( 'button' ) ).toHaveCount( 2 );
			await expect( photos.getByRole( 'button', { name: 'Play' } ) ).toBeVisible();
			await expect( app.getByText( 'Poster: the frame at 0:01.0' ) ).toBeVisible();
		} );

		await test.step( 'Change poster picks a frame in a dialog as big as the window', async () => {
			const video = photos.locator( 'video' );
			const poster = await video.getAttribute( 'poster' );
			const changePoster = app.getByRole( 'button', { name: 'Change poster' } );
			const dialog = page.getByRole( 'dialog', { name: 'Pick the poster' } );
			const scrubber = dialog.getByRole( 'slider', { name: 'Where in the video' } );

			// Esc, or Cancel on a phone, leaves the poster as it was.
			await press( changePoster );
			await expect( dialog ).toBeVisible();
			await inPosterDialog( page, dialog, hasTouch, press, 'Cancel' );
			await expect( dialog ).toHaveCount( 0 );
			await expect( changePoster ).toBeFocused();

			await press( changePoster );
			const size = page.viewportSize();
			const box = await dialog.boundingBox();
			expect( box.width ).toBeGreaterThan( size.width * 0.95 );
			expect( box.height ).toBeGreaterThan( size.height * 0.95 );

			// Ten frames, drawn in the browser.
			const frames = dialog.getByRole( 'group', { name: 'Frames to pick from' } ).getByRole( 'button' );
			await expect( frames ).toHaveCount( 10 );
			await expect( frames.first().locator( 'img' ) ).toHaveAttribute( 'src', /^data:image\// );

			// The third frame of a clip of about two seconds is from half a second in.
			const third = frames.nth( 2 );
			const at = ( await third.getAttribute( 'aria-label' ) ).replace( 'The frame at ', '' );
			expect( at ).toMatch( /^0:00\.[45]$/ );
			await press( third );
			await expect( third ).toHaveAttribute( 'aria-pressed', 'true' );
			await expect( scrubber ).toHaveAttribute( 'aria-valuetext', at );

			// One frame on, then back: ‹ and › on a phone, the arrow keys on a PC. The clip has ten
			// frames a second, so the next frame starts a tenth of a second on.
			const oneOn = at.replace( /\d$/, ( tenth ) => String( Number( tenth ) + 1 ) );
			await inPosterDialog( page, dialog, hasTouch, press, 'One frame on' );
			await expect( scrubber ).toHaveAttribute( 'aria-valuetext', oneOn );
			await inPosterDialog( page, dialog, hasTouch, press, 'One frame back' );
			await expect( scrubber ).toHaveAttribute( 'aria-valuetext', at );

			await press( dialog.getByRole( 'button', { name: 'Use this frame' } ) );
			await expect( dialog ).toHaveCount( 0, { timeout: 30_000 } );
			await expect( app.getByText( `Poster: the frame at ${ at }` ) ).toBeVisible();
			await expect( video ).not.toHaveAttribute( 'poster', poster );
		} );

		const [ , , clipCatch ] = await catchesOn( requestUtils, fillInSamples.day );
		const [ first, second ] = clipCatch.files;

		await test.step( 'The strip changes the order, and the photo stays the cover', async () => {
			const kinds = { photo: 'Photo', video: 'Video' };
			const label = ( file, place ) => `${ kinds[ file.kind ] } ${ place } of 2`;
			await expect( strip.getByRole( 'button' ).first() ).toHaveAccessibleName( label( first, 1 ) );

			await swipeFromStrip( page, strip, hasTouch );
			await moveSecondFirst( page, strip, hasTouch );
			await expect( strip.getByRole( 'button' ).first() ).toHaveAccessibleName( label( second, 1 ) );

			// The arrow keys move one too, and it keeps the focus.
			await strip.getByRole( 'button' ).first().focus();
			await page.keyboard.press( 'ArrowRight' );
			await expect( strip.getByRole( 'button' ).nth( 1 ) ).toHaveAccessibleName( label( second, 2 ) );
			await expect( strip.getByRole( 'button' ).nth( 1 ) ).toBeFocused();
			await page.keyboard.press( 'ArrowLeft' );
			await expect( strip.getByRole( 'button' ).first() ).toHaveAccessibleName( label( second, 1 ) );
			await expect( strip.getByRole( 'button', { name: /^Photo/ } ) ).toContainText( 'Cover' );
			await expect( strip.getByRole( 'button', { name: /^Video/ } ) ).not.toContainText( 'Cover' );
		} );

		await test.step( 'Groups saves, opens the timeline at this catch, and a catch there opens it here', async () => {
			await press( steps.getByRole( 'button', { name: 'Groups' } ) );
			await expect( current ).toHaveText( /Groups/ );
			await expect( app.getByRole( 'group', { name: 'Catch 3', exact: true } ) ).toBeInViewport();
			const [ , , reordered ] = await catchesOn( requestUtils, fillInSamples.day );
			expect( reordered.media ).toEqual( [ second.id, first.id ] );

			await press( app.getByRole( 'button', { name: 'Fill in catch 2' } ) );
			await expect( current ).toHaveText( /Fill in: catch 2 of 3/ );
			await expect( app.getByLabel( 'Length (in)' ), 'Next saved catch 2.' ).toHaveValue( '12' );
		} );

		await test.step( 'One column on a phone; on a PC two, the photos kept in view', async () => {
			expect( await columnsOf( page, app ) ).toEqual( isMobile ? 'one' : 'two, photos in view' );
			expect( await spillingSideways( page, '.creel-photo-import' ) ).toEqual( [] );
		} );

		await test.step( 'The last catch\'s Next opens Finish catches', async () => {
			await press( next );
			await expect( current ).toHaveText( /Fill in: catch 3 of 3/ );
			await press( next );
			await expect( page ).toHaveURL( /[?&]page=creel-finish/ );
			await expect( page.getByRole( 'heading', { level: 1, name: 'Finish catches' } ) ).toBeVisible();
		} );

		await test.step( 'No script errors on the way', async () => {
			expect( errors ).toEqual( [] );
		} );
	} );
} );
