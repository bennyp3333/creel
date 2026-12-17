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

import { test, expect, catchesOn, dayOf } from './fixtures';
import { spillingSideways } from './layout';

// Signed in as the site's admin, as in photo-import.spec.js.
test.use( { storageState: process.env.STORAGE_STATE_PATH } );

/**
 * Moves the strip's second file to the front: by mouse, holding and dragging it, or on a touch
 * screen by the arrow keys, as Playwright can't hold and drag a finger.
 *
 * @param {import('@playwright/test').Page}    page     The page.
 * @param {import('@playwright/test').Locator} strip    The strip.
 * @param {boolean}                            hasTouch Whether the device has a touch screen.
 */
async function moveSecondFirst( page, strip, hasTouch ) {
	if ( hasTouch ) {
		await strip.getByRole( 'button' ).nth( 1 ).focus();
		await page.keyboard.press( 'ArrowLeft' );
		return;
	}
	await strip.evaluate( ( element ) => element.scrollIntoView( { block: 'center' } ) );
	const [ to, from ] = await Promise.all(
		[ 0, 1 ].map( ( at ) => strip.getByRole( 'button' ).nth( at ).boundingBox() ),
	);
	await page.mouse.move( from.x + ( from.width / 2 ), from.y + ( from.height / 2 ) );
	await page.mouse.down();
	await page.mouse.move( to.x + 4, to.y + ( to.height / 2 ), { steps: 8 } );
	await page.mouse.up();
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
			await expect( when ).toContainText( dayOf( fillInSamples.day ) );
			await expect( when ).toContainText( '6:00 AM' );
			await expect( when ).not.toContainText( 'No fishing session' );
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
			await app.getByLabel( 'Combo' ).selectOption( { label: 'Sample Surf Combo' } );
			await app.getByLabel( 'Bait' ).selectOption( { label: 'Sample Paddle Tail' } );
			await app.getByLabel( 'Add terminal tackle' ).selectOption( { label: 'Sample Jig Head' } );
			await expect( app.getByLabel( 'Terminal tackle 1' ) ).toHaveValue( /\d+/ );
		} );

		await test.step( '"More" holds the notes, and stays open', async () => {
			await expect( more ).not.toHaveAttribute( 'open', '' );
			await press( more.locator( 'summary' ) );
			await expect( more ).toHaveAttribute( 'open', '' );
			await more.getByLabel( 'Notes' ).fill( 'Made-up notes from the Fill in test.' );
			await expect( more.getByLabel( 'Privacy level' ) ).toBeVisible();
			await expect( more.getByLabel( 'Title' ) ).toBeVisible();
		} );

		await test.step( 'Publish saves and publishes it', async () => {
			await press( publish );
			await expect( app.getByText( '✓ Published' ) ).toBeVisible();

			const [ first ] = await catchesOn( requestUtils, fillInSamples.day );
			expect( first.status ).toBe( 'publish' );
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

		await test.step( 'A video\'s slide carries its own controls', async () => {
			await press( next );
			await expect( current ).toHaveText( /Fill in: catch 3 of 3/ );
			await expect( strip.getByRole( 'button' ) ).toHaveCount( 2 );
			await expect( photos.getByRole( 'button', { name: 'Play' } ) ).toBeVisible();
			await expect( photos.getByRole( 'slider', { name: 'Where in the video' } ) ).toBeVisible();
			await expect( photos.getByText( 'Poster: the frame at 0:01' ) ).toBeVisible();
			await press( photos.getByRole( 'button', { name: 'Use this frame' } ) );
			await expect( photos.getByText( 'Poster: the frame at 0:00' ) ).toBeVisible( { timeout: 30_000 } );
		} );

		const [ , , clipCatch ] = await catchesOn( requestUtils, fillInSamples.day );
		const [ first, second ] = clipCatch.files;

		await test.step( 'The strip changes the order, and the photo stays the cover', async () => {
			const kinds = { photo: 'Photo', video: 'Video' };
			const label = ( file, place ) => `${ kinds[ file.kind ] } ${ place } of 2`;
			await expect( strip.getByRole( 'button' ).first() ).toHaveAccessibleName( label( first, 1 ) );

			await moveSecondFirst( page, strip, hasTouch );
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
	} );
} );
