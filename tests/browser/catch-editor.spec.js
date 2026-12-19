/**
 * The catch editor, on Add New and Edit catch, signed in as the site's admin: photo import's Fill
 * in screen under a bar holding the catch's title, its Draft or Published label, Save draft,
 * Publish or Update, Feature and the ⋯ menu. On the phone each button is tapped; on the PC each is
 * pressed from the keyboard. Add New starts from photos made up by tests/browser/sample-journal.php
 * on a day of each device's own, and each device has a draft of its own to publish, in a draft
 * fishing session.
 *
 * License: GPL-2.0-or-later
 */
import { test, expect, dayOf } from './fixtures';

// Signed in as the site's admin, as in photo-import.spec.js.
test.use( { storageState: process.env.STORAGE_STATE_PATH } );

/**
 * Presses a button or link as the device would: a tap on the phone, Enter from the keyboard on the
 * PC.
 *
 * @param {import('@playwright/test').Page} page     The page.
 * @param {boolean}                         hasTouch Whether the device has a touch screen.
 * @return {(target: import('@playwright/test').Locator) => Promise<void>} The press.
 */
function pressing( page, hasTouch ) {
	return async ( target ) => {
		if ( hasTouch ) {
			await target.tap();
			return;
		}
		await target.focus();
		await page.keyboard.press( 'Enter' );
	};
}

/**
 * Types a species' name and picks it: a tap on its match on the phone, and on the PC Enter, which
 * picks the top match.
 *
 * @param {import('@playwright/test').Locator} editor   The editor.
 * @param {string}                             name     The species.
 * @param {boolean}                            hasTouch Whether the device has a touch screen.
 */
async function pickSpecies( editor, name, hasTouch ) {
	const species = editor.getByRole( 'combobox', { name: 'Species' } );
	await species.fill( name );
	if ( hasTouch ) {
		await editor.getByRole( 'option', { name: new RegExp( `^${ name }` ) } ).first().tap();
		return;
	}
	await species.press( 'Enter' );
}

/**
 * The editor's parts.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @return {Object} The editor, its bar, the bar's title and label, and the strip's thumbnails.
 */
function editorOn( page ) {
	const editor = page.locator( '.creel-catch-editor' );
	const bar = editor.locator( '.creel-editor-bar' );

	return {
		editor,
		bar,
		title: bar.getByRole( 'heading', { level: 1 } ),
		status: bar.locator( '.creel-editor-status' ),
		thumbs: editor
			.getByRole( 'group', { name: 'Order of the photos and videos' } )
			.getByRole( 'button' ),
	};
}

test( 'Add New starts from photos, its title follows the fields, and Save draft keeps it', async ( {
	page,
	admin,
	hasTouch,
	editorSamples,
} ) => {
	const press = pressing( page, hasTouch );
	const { editor, bar, title, status, thumbs } = editorOn( page );
	await admin.visitAdminPage( 'post-new.php', 'post_type=creel_catch' );
	await expect( bar ).toContainText( 'Add New Catch' );
	await expect( title ).toHaveText( 'New catch' );
	await expect( status ).toHaveText( 'Not saved yet' );
	await expect( editor.getByText( 'Drop them here, or' ) ).toBeVisible();

	await test.step( 'Choose files puts the photos on the catch, and the first fills in its date', async () => {
		const photos = editorSamples.paths.filter( ( file ) =>
			/creel-import-[23]\.jpg$/.test( file ),
		);
		await editor.getByLabel( 'Choose files' ).setInputFiles( photos );
		await expect( thumbs ).toHaveCount( 2, { timeout: 60_000 } );
		await expect( status ).toHaveText( 'Draft' );
		// Saved now, it's at its Edit address, under Edit Catch.
		await expect( page ).toHaveURL( /\/post\.php\?post=\d+&action=edit$/ );
		await expect( bar ).toContainText( 'Edit Catch' );
		await expect( editor.locator( '.creel-import-when' ) ).toContainText(
			dayOf( editorSamples.day ),
		);
	} );

	const publish = bar.getByRole( 'button', { name: 'Publish' } );

	await test.step( 'Publish waits for a species, and the title follows the species and length', async () => {
		await expect( publish ).toBeDisabled();
		await expect( bar ).toContainText( 'Needs a species' );
		await pickSpecies( editor, 'Rock Bass', hasTouch );
		await expect( title ).toHaveText( 'Rock Bass' );
		await editor.getByLabel( /^Length/ ).fill( '9.5' );
		await expect( title ).toHaveText( /^Rock Bass · 9\.5 (in|cm)$/ );
		await expect( publish ).toBeEnabled();
	} );

	let cover;

	await test.step( 'Make cover puts the photo shown first', async () => {
		cover = await thumbs.nth( 1 ).locator( 'img' ).getAttribute( 'src' );
		await press( thumbs.nth( 1 ) );
		await press( editor.getByRole( 'button', { name: 'Make cover' } ) );
		await expect( thumbs.first().locator( 'img' ) ).toHaveAttribute( 'src', cover );
		await expect( editor.getByRole( 'button', { name: 'Make cover' } ) ).toBeHidden();
	} );

	await test.step( 'Save draft keeps it all, and it opens again as Edit Catch', async () => {
		await press( bar.getByRole( 'button', { name: 'Save draft' } ) );
		await expect( editor.getByText( 'Draft saved.' ) ).toBeVisible();
		await page.reload();
		await expect( bar ).toContainText( 'Edit Catch' );
		await expect( title ).toHaveText( /^Rock Bass · 9\.5 (in|cm)$/ );
		await expect( status ).toHaveText( 'Draft' );
		await expect( thumbs.first().locator( 'img' ) ).toHaveAttribute( 'src', cover );
	} );
} );

test( 'publishes a draft with its fishing session, features it, and moves it to the Trash from ⋯', async ( {
	page,
	admin,
	requestUtils,
	hasTouch,
	journal,
}, testInfo ) => {
	const press = pressing( page, hasTouch );
	const { bar, title, status } = editorOn( page );
	const sample = journal.editor[ testInfo.project.name ];
	const read = ( type, id, field ) =>
		requestUtils
			.rest( {
				path: `/wp/v2/${ type }/${ id }`,
				params: { context: 'edit', _fields: field },
			} )
			.then( ( answer ) => answer[ field ] );
	await admin.visitAdminPage( 'post.php', `post=${ sample.catch }&action=edit` );
	await expect( bar ).toContainText( 'Edit Catch' );
	await expect( title ).toHaveText( 'Rock Bass' );
	await expect( status ).toHaveText( 'Draft' );
	// Drawn once, though WordPress asks whether it's replaced while it works out the screen too.
	await expect( page.locator( '.creel-record-editor' ) ).toHaveCount( 1 );

	await test.step( 'Publish publishes its draft fishing session too, as the tick says', async () => {
		const tick = bar.getByRole( 'checkbox', { name: /^Also publish its fishing session, / } );
		await expect( tick ).toBeChecked();
		await press( bar.getByRole( 'button', { name: 'Publish' } ) );
		await expect( status ).toHaveText( 'Published' );
		await expect( bar.getByRole( 'button', { name: 'Update' } ) ).toBeVisible();
		await expect( bar.getByRole( 'button', { name: 'Save draft' } ) ).toHaveCount( 0 );
		await expect( tick ).toHaveCount( 0 );
		expect( await read( 'sessions', sample.session, 'status' ) ).toBe( 'publish' );
	} );

	await test.step( 'Feature features it at once', async () => {
		await press( bar.getByRole( 'button', { name: '☆ Feature' } ) );
		await expect( bar.getByRole( 'button', { name: '★ Featured' } ) ).toHaveAttribute(
			'aria-pressed',
			'true',
		);
		expect( await read( 'catches', sample.catch, 'featured' ) ).toBe( true );
	} );

	await test.step( 'On a PC the bar stays at the top as the page scrolls; on a phone it scrolls away', async () => {
		const size = page.viewportSize();
		// A short window, so the PC's page scrolls too.
		await page.setViewportSize( { width: size.width, height: Math.min( size.height, 480 ) } );
		await page.evaluate( () => window.scrollTo( 0, document.documentElement.scrollHeight ) );
		await expect.poll( () => page.evaluate( () => window.scrollY ) ).toBeGreaterThan( 100 );
		await expect
			.poll( () => bar.evaluate( ( element ) => element.getBoundingClientRect().bottom > 0 ) )
			.toBe( ! hasTouch );
		await page.setViewportSize( size );
		await page.evaluate( () => window.scrollTo( 0, 0 ) );
	} );

	await test.step( '⋯ holds View catch, Switch to draft, Add New Catch and Move to Trash, which opens All Catches', async () => {
		await press( bar.getByRole( 'button', { name: 'More actions' } ) );
		const menu = page.getByRole( 'menu', { name: 'More actions' } );
		await expect( menu.getByRole( 'menuitem' ) ).toHaveText( [
			'View catch',
			'Switch to draft',
			'Add New Catch',
			'Move to Trash',
		] );
		await press( menu.getByRole( 'menuitem', { name: 'Move to Trash' } ) );
		await expect( page ).toHaveURL(
			new RegExp( `/edit\\.php\\?post_type=creel_catch&trashed=1&ids=${ sample.catch }$` ),
		);
		await expect( page.locator( '#message' ) ).toContainText( 'moved to the Trash' );
		expect( await read( 'catches', sample.catch, 'status' ) ).toBe( 'trash' );
	} );
} );
