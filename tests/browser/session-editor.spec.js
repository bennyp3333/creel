/**
 * The session editor, on Add New and Edit fishing session, signed in as the site's admin: the
 * catch editor's bar over the title and story in a wide column, with When, Where, Cover, Catches
 * and More boxes beside them on the PC and under them on the phone. On the phone each button is
 * tapped; on the PC each is pressed from the keyboard. Each device has a draft session of its own
 * from tests/browser/sample-journal.php, with a photo of its own and a published catch with one,
 * and Add New makes a session on a day of each device's own.
 *
 * License: GPL-2.0-or-later
 */
import { test, expect } from './fixtures';

// Signed in as the site's admin, as in photo-import.spec.js.
test.use( { storageState: process.env.STORAGE_STATE_PATH } );

/**
 * Each device's new session: its day, the day as its made title writes it, and its location.
 */
const NEW_SESSIONS = {
	PC: { day: '2026-07-05', written: '5 Jul 2026', place: 'Sample Editor Pond PC' },
	'Galaxy S23': {
		day: '2026-07-06',
		written: '6 Jul 2026',
		place: 'Sample Editor Pond Phone',
	},
};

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
 * Reads a field of a fishing session through its route, in the edit context.
 *
 * @param {Object} requestUtils WordPress's test utilities' REST requests.
 * @return {(id: number, field: string) => Promise<unknown>} The read.
 */
function reading( requestUtils ) {
	return ( id, field ) =>
		requestUtils
			.rest( {
				path: `/wp/v2/sessions/${ id }`,
				params: { context: 'edit', _fields: field },
			} )
			.then( ( answer ) => answer[ field ] );
}

/**
 * The editor's parts.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @return {Object} The editor, its bar, the bar's title and label, and its boxes by heading.
 */
function editorOn( page ) {
	const editor = page.locator( '.creel-session-editor' );
	const bar = editor.locator( '.creel-editor-bar' );

	return {
		editor,
		bar,
		title: bar.getByRole( 'heading', { level: 1 } ),
		status: bar.locator( '.creel-editor-status' ),
		box: ( heading ) =>
			editor.locator( '.creel-session-box' ).filter( {
				has: page.getByRole( 'heading', { name: heading } ),
			} ),
	};
}

/**
 * Where the boxes sit: beside the story, or under it.
 *
 * @param {import('@playwright/test').Locator} editor The editor.
 * @return {Promise<string>} 'beside, 360px wide', 'under the story', or what's wrong.
 */
async function boxesOf( editor ) {
	const main = await editor.locator( '.creel-session-main' ).boundingBox();
	const side = await editor.locator( '.creel-session-side' ).boundingBox();
	if ( side.y >= main.y + main.height ) {
		return 'under the story';
	}
	if ( side.x >= main.x + main.width ) {
		return `beside, ${ Math.round( side.width ) }px wide`;
	}

	return 'overlapping';
}

/**
 * Picks one of Change cover's choices as the device would: a tap on its tile on the phone, Space
 * on its choice from the keyboard on the PC.
 *
 * @param {import('@playwright/test').Page} page     The page.
 * @param {boolean}                         hasTouch Whether the device has a touch screen.
 * @return {(choice: import('@playwright/test').Locator) => Promise<void>} The pick, given the choice.
 */
function picking( page, hasTouch ) {
	return async ( choice ) => {
		if ( hasTouch ) {
			await choice.locator( 'xpath=..' ).tap();
			return;
		}
		await choice.focus();
		await page.keyboard.press( 'Space' );
	};
}

test( 'Add New\'s title follows the fields, Publish waits for a date, and Add a catch saves it as a draft first', async ( {
	page,
	admin,
	requestUtils,
	hasTouch,
}, testInfo ) => {
	const press = pressing( page, hasTouch );
	const read = reading( requestUtils );
	const { editor, bar, title, status, box } = editorOn( page );
	const { day, written, place } = NEW_SESSIONS[ testInfo.project.name ];
	const publish = bar.getByRole( 'button', { name: 'Publish' } );
	await admin.visitAdminPage( 'post-new.php', 'post_type=creel_session' );

	await test.step( 'It opens as Add Fishing Session, waiting for a date', async () => {
		await expect( bar ).toContainText( 'Add Fishing Session' );
		await expect( title ).toHaveText( 'New fishing session' );
		await expect( status ).toHaveText( 'Not saved yet' );
		await expect( publish ).toBeDisabled();
		await expect( bar ).toContainText( 'Needs a date' );
		await expect( editor.getByLabel( 'Title', { exact: true } ) ).toHaveAttribute(
			'placeholder',
			'Made from the location and date',
		);
	} );

	await test.step( 'The title follows the location and date, and a typed one is kept', async () => {
		await box( 'Where' ).getByRole( 'combobox', { name: 'Location' } ).fill( place );
		await expect( title ).toHaveText( place );
		await box( 'When' ).getByLabel( 'Date', { exact: true } ).fill( day );
		await expect( title ).toHaveText( `${ place } · ${ written }` );
		await expect( editor.getByLabel( 'Title', { exact: true } ) ).toHaveAttribute(
			'placeholder',
			`${ place } · ${ written }`,
		);
		await expect( publish ).toBeEnabled();
		await expect( bar ).not.toContainText( 'Needs a date' );
		await editor.getByLabel( 'Title', { exact: true } ).fill( 'Sample evening on the pond' );
		await expect( title ).toHaveText( 'Sample evening on the pond' );
		await editor.getByLabel( 'Title', { exact: true } ).fill( '' );
		await expect( title ).toHaveText( `${ place } · ${ written }` );
	} );

	await test.step( 'The time zone hides behind its line, which opens the offsets', async () => {
		const zone = box( 'When' ).getByLabel( 'Time zone', { exact: true } );
		await expect( zone ).toBeHidden();
		await press( box( 'When' ).getByText( /^Time zone: / ) );
		await expect( zone ).toBeVisible();
		await zone.selectOption( '-05:00' );
		await expect( box( 'When' ).getByText( 'Time zone: UTC-05:00' ) ).toBeVisible();
	} );

	await test.step( 'Add a catch saves the session as a draft, then opens Add New Catch in it on its date', async () => {
		await press( box( 'Catches' ).getByRole( 'link', { name: 'Add a catch' } ) );
		await expect( page ).toHaveURL( /\/post-new\.php\?post_type=creel_catch&creel_session=\d+$/ );
		const session = Number( new URL( page.url() ).searchParams.get( 'creel_session' ) );
		await expect( page.locator( '.creel-catch-editor .creel-import-when' ) ).toContainText(
			`${ place } · ${ written } (draft)`,
		);
		expect( await read( session, 'status' ) ).toBe( 'draft' );
		expect( await read( session, 'local_date' ) ).toBe( day );
		expect( await read( session, 'utc_offset' ) ).toBe( '-05:00' );
		expect( await read( session, 'location_name' ) ).toBe( place );

		await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/sessions/${ session }` } );
	} );
} );

test( 'writes a story with a photo from Add Media, changes the cover, lists the catches, and publishes', async ( {
	page,
	admin,
	requestUtils,
	hasTouch,
	isMobile,
	journal,
}, testInfo ) => {
	const press = pressing( page, hasTouch );
	const pick = picking( page, hasTouch );
	const read = reading( requestUtils );
	const sample = journal.sessionEditor[ testInfo.project.name ];
	const { editor, bar, status, box } = editorOn( page );
	const cover = box( 'Cover' );
	const story = page.frameLocator( '#creel-session-story_ifr' ).locator( 'body' );
	await admin.visitAdminPage( 'post.php', `post=${ sample.session }&action=edit` );

	await test.step( 'It opens as Edit Fishing Session, its boxes beside the story on the PC and under it on the phone', async () => {
		await expect( bar ).toContainText( 'Edit Fishing Session' );
		await expect( status ).toHaveText( 'Draft' );
		expect( await boxesOf( editor ) ).toBe(
			isMobile ? 'under the story' : 'beside, 360px wide',
		);
		await expect( cover ).toContainText( 'Cover: automatic, the cover of its first catch visitors see' );
	} );

	await test.step( 'The Catches box lists its catch, linked, at its time', async () => {
		const listed = box( 'Catches' ).getByRole( 'listitem' );
		await expect( listed ).toHaveCount( 1 );
		await expect( listed ).toContainText( '7:30 am' );
		await expect( listed.getByRole( 'link' ) ).toHaveAttribute(
			'href',
			new RegExp( `post\\.php\\?post=${ sample.catch }&action=edit$` ),
		);
		await expect( box( 'Catches' ).getByRole( 'link', { name: 'Add a catch' } ) ).toHaveAttribute(
			'href',
			new RegExp( `post-new\\.php\\?post_type=creel_catch&creel_session=${ sample.session }$` ),
		);
	} );

	await test.step( 'The story is typed, and Add Media places the session\'s photo, which it lists first', async () => {
		await story.click();
		await page.keyboard.type( 'Sample fog on the water until nine.' );
		await press( editor.getByRole( 'button', { name: 'Add Media' } ) );
		const window = page.locator( '.media-modal' );
		await press( window.getByRole( 'tab', { name: 'Media Library' } ) );
		const first = window.locator( '.attachments .attachment' ).first();
		await expect( first ).toHaveAttribute( 'data-id', String( sample.photo ) );
		await first.click();
		await window.getByRole( 'button', { name: /^Insert into/ } ).click();
		await expect( window ).toBeHidden();
		await expect( story.locator( `img.wp-image-${ sample.photo }` ) ).toBeVisible();
		await expect( cover ).toContainText( 'Cover: automatic, the first photo in the story' );
	} );

	await test.step( 'Change cover opens the strip: Automatic, the story\'s photo, the catch\'s cover, then an upload tile', async () => {
		await press( cover.getByRole( 'button', { name: 'Change cover' } ) );
		const choices = cover.getByRole( 'radio' );
		await expect( choices ).toHaveCount( 3 );
		await expect( choices.first() ).toHaveAccessibleName( 'Automatic' );
		await expect( choices.first() ).toBeChecked();
		await expect( cover.getByLabel( 'Upload a photo' ) ).toBeAttached();
		// The catch's cover, after the story's photo.
		await pick( choices.nth( 2 ) );
		await expect( choices.nth( 2 ) ).toHaveAccessibleName( 'Photo 2' );
		await expect( choices.nth( 2 ) ).toBeChecked();
		await expect( cover ).toContainText( 'Cover: picked by you' );
		await press( cover.getByRole( 'button', { name: 'Done' } ) );
		await expect( choices ).toHaveCount( 0 );
	} );

	await test.step( 'Publish saves it all and publishes it', async () => {
		await press( bar.getByRole( 'button', { name: 'Publish' } ) );
		await expect( editor.getByText( 'Fishing session published.' ) ).toBeVisible();
		await expect( status ).toHaveText( 'Published' );
		await expect( bar.getByRole( 'button', { name: 'Update' } ) ).toBeVisible();
		expect( await read( sample.session, 'status' ) ).toBe( 'publish' );
		expect( await read( sample.session, 'featured_media' ) ).toBe( sample.catchPhoto );
		const { raw } = await read( sample.session, 'content' );
		expect( raw ).toContain( 'Sample fog on the water until nine.' );
		expect( raw ).toContain( `wp-image-${ sample.photo }` );
		expect( raw ).not.toContain( '<p>' );
	} );

	await test.step( 'It opens again as it was saved, with View session in ⋯', async () => {
		await page.reload();
		await expect( story.locator( `img.wp-image-${ sample.photo }` ) ).toBeVisible();
		await expect( cover ).toContainText( 'Cover: picked by you' );
		await press( bar.getByRole( 'button', { name: 'More actions' } ) );
		await expect( page.getByRole( 'menuitem', { name: 'View session' } ) ).toBeVisible();

		// Out of the public pages other tests count.
		await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/catches/${ sample.catch }` } );
		await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/sessions/${ sample.session }` } );
	} );
} );
