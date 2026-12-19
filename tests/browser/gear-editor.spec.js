/**
 * The gear editor, on Add New and Edit gear item, signed in as the site's admin: the catch
 * editor's bar over one column of the kind as tiles, the photo beside the name and note on the PC
 * and above them on the phone, a bait's type or a combo's parts, and the shop links as cards. On
 * the phone each button is tapped; on the PC each is pressed from the keyboard.
 *
 * The gear these tests make stays off the Gear page, which the Gear page's test counts as it runs
 * beside them: it's saved as a draft, or published only while retired, and goes to the Trash at
 * the end. Each device makes gear of its own name, unlike any sample's.
 *
 * License: GPL-2.0-or-later
 */
import { test, expect } from './fixtures';

// Signed in as the site's admin, as in photo-import.spec.js.
test.use( { storageState: process.env.STORAGE_STATE_PATH } );

/**
 * The names of each device's new gear.
 */
const NAMES = {
	PC: { bait: 'Editor Test Grub PC', combo: 'Editor Test Combo PC' },
	'Galaxy S23': {
		bait: 'Editor Test Grub Phone',
		combo: 'Editor Test Combo Phone',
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
 * Picks a radio button or ticks a box as the device would: a tap on the phone, Space from the
 * keyboard on the PC.
 *
 * @param {import('@playwright/test').Page} page     The page.
 * @param {boolean}                         hasTouch Whether the device has a touch screen.
 * @return {(choice: import('@playwright/test').Locator) => Promise<void>} The pick.
 */
function picking( page, hasTouch ) {
	return async ( choice ) => {
		if ( hasTouch ) {
			await choice.tap();
			return;
		}
		await choice.focus();
		await page.keyboard.press( 'Space' );
	};
}

/**
 * Reads a gear item through its route, in the edit context.
 *
 * @param {Object} requestUtils WordPress's test utilities' REST requests.
 * @return {(id: number) => Promise<Object>} The read.
 */
function reading( requestUtils ) {
	return ( id ) =>
		requestUtils.rest( {
			path: `/wp/v2/gear/${ id }`,
			params: { context: 'edit' },
		} );
}

/**
 * The editor's parts.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @return {Object} The editor, its bar, the bar's title and label, the kinds and a section by its heading.
 */
function editorOn( page ) {
	const editor = page.locator( '.creel-gear-editor' );
	const bar = editor.locator( '.creel-editor-bar' );

	return {
		editor,
		bar,
		title: bar.getByRole( 'heading', { level: 1 } ),
		status: bar.locator( '.creel-editor-status' ),
		kind: ( name ) =>
			editor
				.getByRole( 'radiogroup', { name: 'Kind' } )
				.getByRole( 'radio', { name, exact: true } ),
		section: ( heading ) =>
			editor.locator( '.creel-gear-section' ).filter( {
				has: page.getByRole( 'heading', { name: heading } ),
			} ),
	};
}

/**
 * The item the editor's page is at, once it's saved.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @return {Promise<number>} Its ID.
 */
async function savedItem( page ) {
	await expect( page ).toHaveURL( /\/post\.php\?post=\d+&action=edit$/ );

	return Number( new URL( page.url() ).searchParams.get( 'post' ) );
}

/**
 * Where the photo's square sits: beside the name, or above it.
 *
 * @param {import('@playwright/test').Locator} square    The photo's square.
 * @param {import('@playwright/test').Locator} nameField The Name field.
 * @return {Promise<string>} 'beside the name', 'above the name', or what's wrong.
 */
async function placeOf( square, nameField ) {
	const photo = await square.boundingBox();
	const field = await nameField.boundingBox();
	if ( photo.x + photo.width <= field.x && photo.y < field.y + field.height ) {
		return 'beside the name';
	}
	if ( photo.y + photo.height <= field.y ) {
		return 'above the name';
	}

	return 'overlapping';
}

test( 'Add New waits for a name, then adds a bait with its type, a photo and a shop link whose tick follows its shop', async ( {
	page,
	admin,
	requestUtils,
	hasTouch,
	isMobile,
}, testInfo ) => {
	const press = pressing( page, hasTouch );
	const pick = picking( page, hasTouch );
	const read = reading( requestUtils );
	const { editor, bar, title, status, kind, section } = editorOn( page );
	const name = NAMES[ testInfo.project.name ].bait;
	const nameField = editor.getByLabel( 'Name', { exact: true } );
	const publish = bar.getByRole( 'button', { name: 'Publish' } );
	const links = section( 'Shop links' );
	const photo = { square: editor.locator( '.creel-gear-photo-square' ), id: 0 };
	await admin.visitAdminPage( 'post-new.php', 'post_type=creel_gear' );

	await test.step( 'It opens as Add Gear Item, waiting for a name, its kind Other', async () => {
		await expect( bar ).toContainText( 'Add Gear Item' );
		await expect( title ).toHaveText( 'New gear item' );
		await expect( status ).toHaveText( 'Not saved yet' );
		await expect( nameField ).toHaveValue( '' );
		await expect( publish ).toBeDisabled();
		await expect( bar ).toContainText( 'Needs a name' );
		await expect( bar.getByRole( 'button', { name: 'Retire' } ) ).toHaveCount( 0 );
		await expect(
			editor.getByRole( 'radiogroup', { name: 'Kind' } ).getByRole( 'radio' ),
		).toHaveCount( 7 );
		await expect( kind( 'Other' ) ).toBeChecked();
	} );

	await test.step( 'The photo sits beside the name on the PC and above it on the phone', async () => {
		expect( await placeOf( photo.square, nameField ) ).toBe(
			isMobile ? 'above the name' : 'beside the name',
		);
	} );

	await test.step( 'Bait brings its type, the name the title, and Publish works', async () => {
		await pick( kind( 'Bait' ) );
		await expect( kind( 'Bait' ) ).toBeChecked();
		await expect( section( 'Parts' ) ).toHaveCount( 0 );
		await nameField.fill( name );
		await expect( title ).toHaveText( name );
		await expect( publish ).toBeEnabled();
		await expect( bar ).not.toContainText( 'Needs a name' );
		await editor.getByRole( 'combobox', { name: 'Bait type' } ).fill( 'Soft plastic' );
		await editor.getByLabel( 'Note', { exact: true } ).fill( 'A sample grub for the editor test.' );
	} );

	await test.step( 'The square opens the media window, whose photo it shows', async () => {
		await press( editor.getByRole( 'button', { name: 'Add a photo' } ) );
		const window = page.locator( '.media-modal' );
		await press( window.getByRole( 'tab', { name: 'Media Library' } ) );
		const first = window.locator( '.attachments .attachment' ).first();
		photo.id = Number( await first.getAttribute( 'data-id' ) );
		await first.click();
		await window.getByRole( 'button', { name: 'Use as photo' } ).click();
		await expect( window ).toBeHidden();
		await expect( editor.getByRole( 'button', { name: 'Change the photo' } ).locator( 'img' ) ).toBeVisible();
		await expect( editor.getByRole( 'button', { name: 'Remove the photo' } ) ).toBeVisible();
	} );

	await test.step( 'A shop link\'s tick follows its shop, and Remove takes a card away', async () => {
		await press( links.getByRole( 'button', { name: 'Add a shop link' } ) );
		const first = links.getByRole( 'group', { name: 'Shop link 1' } );
		await expect( first.getByRole( 'combobox', { name: 'Shop' } ) ).toBeFocused();
		// The sample bait's last Amazon link is an affiliate link.
		await first.getByRole( 'combobox', { name: 'Shop' } ).fill( 'Amazon' );
		await expect( first.getByRole( 'checkbox', { name: 'Affiliate link' } ) ).toBeChecked();
		await first.getByLabel( 'Address' ).fill( 'https://www.amazon.com/dp/B0EDITOR01' );

		await press( links.getByRole( 'button', { name: 'Add a shop link' } ) );
		const second = links.getByRole( 'group', { name: 'Shop link 2' } );
		// The sample line's Sample Tackle link isn't.
		await second.getByRole( 'combobox', { name: 'Shop' } ).fill( 'Sample Tackle' );
		await expect( second.getByRole( 'checkbox', { name: 'Affiliate link' } ) ).not.toBeChecked();
		await press( second.getByRole( 'button', { name: 'Remove' } ) );
		await expect( second ).toHaveCount( 0 );
		await expect( links.getByRole( 'button', { name: 'Add a shop link' } ) ).toBeFocused();
	} );

	await test.step( 'Save draft saves it all, at its Edit address, with Retire in the bar', async () => {
		await press( bar.getByRole( 'button', { name: 'Save draft' } ) );
		await expect( editor.getByText( 'Draft saved.' ) ).toBeVisible();
		await expect( status ).toHaveText( 'Draft' );
		await expect( bar ).toContainText( 'Edit Gear Item' );
		await expect( bar.getByRole( 'button', { name: 'Retire' } ) ).toBeVisible();
		const id = await savedItem( page );
		const saved = await read( id );
		expect( saved ).toMatchObject( {
			status: 'draft',
			title: { raw: name },
			kind: 'bait',
			type: 'Soft plastic',
			note: 'A sample grub for the editor test.',
			featured_media: photo.id,
			retired: false,
			shop_links: [
				{
					shop: 'Amazon',
					address: 'https://www.amazon.com/dp/B0EDITOR01',
					affiliate: true,
				},
			],
		} );

		await page.reload();
		await expect( nameField ).toHaveValue( name );
		await expect( kind( 'Bait' ) ).toBeChecked();
		await expect( editor.getByRole( 'combobox', { name: 'Bait type' } ) ).toHaveValue( 'Soft plastic' );
		await expect( links.getByRole( 'group', { name: 'Shop link 1' } ).getByRole( 'checkbox', { name: 'Affiliate link' } ) ).toBeChecked();
		await expect( editor.getByRole( 'button', { name: 'Change the photo' } ) ).toBeVisible();

		await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/gear/${ id }` } );
	} );
} );

test( 'adds a combo of the sample parts, retires it, publishes it retired, brings it back and moves it to the Trash', async ( {
	page,
	admin,
	requestUtils,
	hasTouch,
	journal,
}, testInfo ) => {
	const press = pressing( page, hasTouch );
	const pick = picking( page, hasTouch );
	const read = reading( requestUtils );
	const { editor, bar, status, kind, section } = editorOn( page );
	const name = NAMES[ testInfo.project.name ].combo;
	const parts = section( 'Parts' );
	const menu = page.getByRole( 'menu', { name: 'More actions' } );
	await admin.visitAdminPage( 'post-new.php', 'post_type=creel_gear' );

	await test.step( 'Combo brings its parts, each picked from the sample gear of its kind', async () => {
		await pick( kind( 'Combo' ) );
		await expect( editor.getByRole( 'combobox', { name: /type$/ } ) ).toHaveCount( 0 );
		await editor.getByLabel( 'Name', { exact: true } ).fill( name );
		await parts.getByLabel( 'Rod' ).selectOption( { label: journal.gear.rod } );
		await parts.getByLabel( 'Reel' ).selectOption( { label: journal.gear.reel } );
		await parts.getByLabel( 'Main line' ).selectOption( { label: journal.gear.line } );
		await expect( parts.getByLabel( 'Leader' ) ).toHaveValue( '' );
	} );

	const id = await test.step( 'Save draft, then Retire, which shows ✓ Retired', async () => {
		await press( bar.getByRole( 'button', { name: 'Save draft' } ) );
		await expect( editor.getByText( 'Draft saved.' ) ).toBeVisible();
		const saved = await savedItem( page );

		await press( bar.getByRole( 'button', { name: 'Retire' } ) );
		await expect( editor.getByText( /^Retired: it’s gone from the Gear page/ ) ).toBeVisible();
		await expect( bar.getByRole( 'button', { name: '✓ Retired' } ) ).toHaveAttribute( 'aria-pressed', 'true' );
		const item = await read( saved );
		expect( item.retired ).toBe( true );
		expect( item.kind ).toBe( 'combo' );
		expect( item.parts ).toEqual( {
			rod: expect.any( Number ),
			reel: expect.any( Number ),
			main_line: expect.any( Number ),
			leader: 0,
		} );
		expect( item.parts.rod ).toBeGreaterThan( 0 );

		return saved;
	} );

	await test.step( 'Published while retired, its ⋯ has no View on the Gear page', async () => {
		await press( bar.getByRole( 'button', { name: 'Publish' } ) );
		await expect( editor.getByText( 'Gear item published.' ) ).toBeVisible();
		await expect( status ).toHaveText( 'Published' );
		await expect( bar.getByRole( 'button', { name: 'Update' } ) ).toBeVisible();
		await expect( bar.getByRole( 'button', { name: 'Save draft' } ) ).toHaveCount( 0 );
		expect( ( await read( id ) ).status ).toBe( 'publish' );

		await press( bar.getByRole( 'button', { name: 'More actions' } ) );
		await expect( menu.getByRole( 'menuitem' ) ).toHaveText( [
			'Switch to draft',
			'Add Gear Item',
			'Move to Trash',
		] );
		await press( menu.getByRole( 'menuitem', { name: 'Switch to draft' } ) );
		await expect( editor.getByText( 'Switched to draft: it’s gone from the Gear page.' ) ).toBeVisible();
		await expect( status ).toHaveText( 'Draft' );
	} );

	await test.step( 'Pressing ✓ Retired again brings it back', async () => {
		await press( bar.getByRole( 'button', { name: '✓ Retired' } ) );
		await expect( editor.getByText( 'Active again: it’s in the pick lists.' ) ).toBeVisible();
		await expect( bar.getByRole( 'button', { name: 'Retire', exact: true } ) ).toHaveAttribute( 'aria-pressed', 'false' );
		const item = await read( id );
		expect( item.retired ).toBe( false );
		expect( item.status ).toBe( 'draft' );
	} );

	await test.step( 'Move to Trash, which no catch stops, opens All Gear', async () => {
		await press( bar.getByRole( 'button', { name: 'More actions' } ) );
		// The menu moves the focus to its first item just after it opens: until it has, Enter on
		// Move to Trash could land on Add Gear Item.
		await expect( menu.getByRole( 'menuitem' ) ).toHaveText( [ 'Add Gear Item', 'Move to Trash' ] );
		await expect( menu.getByRole( 'menuitem', { name: 'Add Gear Item' } ) ).toBeFocused();
		await press( menu.getByRole( 'menuitem', { name: 'Move to Trash' } ) );
		// WordPress takes trashed= and ids= off the address as the list loads, so its Undo link says
		// which item went.
		await expect( page ).toHaveURL( /\/edit\.php\?post_type=creel_gear(&|$)/ );
		const moved = page.locator( '#message' );
		await expect( moved ).toContainText( 'moved to the Trash' );
		await expect( moved.getByRole( 'link', { name: 'Undo' } ) ).toHaveAttribute(
			'href',
			new RegExp( `[?&]ids=${ id }(&|$)` ),
		);
		expect( ( await read( id ) ).status ).toBe( 'trash' );
	} );
} );

test( 'greys out Move to Trash while catches use the item, and opens the Gear page from ⋯', async ( {
	page,
	admin,
	requestUtils,
	hasTouch,
	journal,
} ) => {
	const press = pressing( page, hasTouch );
	const { editor, bar, kind, section } = editorOn( page );
	const menu = page.getByRole( 'menu', { name: 'More actions' } );
	// The sample bait, which the full catch was caught on.
	const [ bait ] = await requestUtils.rest( {
		path: '/wp/v2/gear',
		params: { search: journal.gear.bait, _fields: 'id' },
	} );
	await admin.visitAdminPage( 'post.php', `post=${ bait.id }&action=edit` );

	await test.step( 'It opens as it was saved', async () => {
		await expect( bar ).toContainText( 'Edit Gear Item' );
		await expect( kind( 'Bait' ) ).toBeChecked();
		await expect( editor.getByRole( 'combobox', { name: 'Bait type' } ) ).toHaveValue( 'Soft plastic' );
		const link = section( 'Shop links' ).getByRole( 'group', { name: 'Shop link 1' } );
		await expect( link.getByRole( 'combobox', { name: 'Shop' } ) ).toHaveValue( 'Amazon' );
		await expect( link.getByRole( 'checkbox', { name: 'Affiliate link' } ) ).toBeChecked();
	} );

	await test.step( '⋯ greys out Move to Trash, saying why, and links to the Gear page', async () => {
		await press( bar.getByRole( 'button', { name: 'More actions' } ) );
		const trash = menu.getByRole( 'menuitem', { name: /^Move to Trash/ } );
		await expect( trash ).toBeDisabled();
		await expect( trash ).toContainText( /Used for \d+ catch(es)?: retire it instead/ );
		await expect( menu.getByRole( 'menuitem', { name: 'View on the Gear page' } ) ).toHaveAttribute(
			'href',
			journal.gearPage.url,
		);
		await page.keyboard.press( 'Escape' );
		await expect( menu ).toBeHidden();
		expect( ( await requestUtils.rest( { path: `/wp/v2/gear/${ bait.id }`, params: { _fields: 'status' } } ) ).status ).toBe( 'publish' );
	} );
} );
