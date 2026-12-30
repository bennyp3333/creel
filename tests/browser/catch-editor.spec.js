/**
 * The catch editor, on Add New and Edit catch, signed in as the site's admin: photo import's Fill
 * in screen under a bar holding the catch's title, its Draft or Published label, Save draft,
 * Publish or Update, Feature and the ⋯ menu; the when line under the photos, whose Change opens
 * Date, Time and Fishing session; the fields in the order they're filled; and More. On the phone
 * each button is tapped; on the PC each is pressed from the keyboard. Add New starts from photos
 * made up by tests/browser/sample-journal.php on a day of each device's own, and each device has a
 * draft of its own to publish, in a draft fishing session. New… makes a fishing session from a new
 * catch, on a day and at a location of each device's own. The Personal best tick is tried on a
 * species of each device's own: a published catch and a heavier draft. The Bait field is tried on
 * baits of each device's own that share a name, which the test makes and deletes.
 *
 * License: GPL-2.0-or-later
 */
import { test, expect, whenOf } from './fixtures';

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
 * Ticks or unticks a box as the device would: a tap on the phone, Space from the keyboard on the
 * PC.
 *
 * @param {import('@playwright/test').Page} page     The page.
 * @param {boolean}                         hasTouch Whether the device has a touch screen.
 * @return {(box: import('@playwright/test').Locator) => Promise<void>} The tick.
 */
function ticking( page, hasTouch ) {
	return async ( box ) => {
		if ( hasTouch ) {
			await box.tap();
			return;
		}
		await box.focus();
		await page.keyboard.press( 'Space' );
	};
}

/**
 * Reads a field of a record through its route, in the edit context.
 *
 * @param {Object} requestUtils WordPress's test utilities' REST requests.
 * @return {(type: string, id: number, field: string) => Promise<unknown>} The read: a route's name,
 *                                                                        such as catches, an ID
 *                                                                        and a field.
 */
function reading( requestUtils ) {
	return ( type, id, field ) =>
		requestUtils
			.rest( {
				path: `/wp/v2/${ type }/${ id }`,
				params: { context: 'edit', _fields: field },
			} )
			.then( ( answer ) => answer[ field ] );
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
 * How the editor's photos, when line and species sit: in one column, or the fields in a second
 * beside the first.
 *
 * @param {import('@playwright/test').Locator} editor The editor.
 * @return {Promise<string>} 'photos, when line, fields', 'fields beside the photos and when line',
 *                           or what's wrong.
 */
async function layoutOf( editor ) {
	// The photos, or with none yet, where they're dropped.
	const photos = await editor.locator( '.creel-import-photos' ).boundingBox();
	const when = await editor.locator( '.creel-import-when' ).boundingBox();
	const species = await editor.getByRole( 'combobox', { name: 'Species' } ).boundingBox();
	if ( when.y < photos.y + photos.height ) {
		return 'the when line beside the photos';
	}
	if ( species.y > when.y + when.height ) {
		return 'photos, when line, fields';
	}

	return species.x > when.x + when.width
		? 'fields beside the photos and when line'
		: 'fields overlapping';
}

/**
 * Where kept or released sits beside the length and weight, which share a row.
 *
 * @param {import('@playwright/test').Locator} editor The editor.
 * @return {Promise<string>} 'one row', 'under the sizes', or what's wrong.
 */
async function sizeRowOf( editor ) {
	const length = await editor.getByLabel( /^Length/ ).boundingBox();
	const weight = await editor.getByLabel( /^Weight/ ).boundingBox();
	const kept = await editor.getByRole( 'group', { name: 'Kept or released' } ).boundingBox();
	if ( Math.abs( weight.y - length.y ) > 3 ) {
		return 'the sizes on two rows';
	}
	if ( Math.abs( kept.y - length.y ) <= 3 ) {
		return 'one row';
	}

	return kept.y > length.y + length.height ? 'under the sizes' : 'out of line';
}

/**
 * How far down the page a part's top is.
 *
 * @param {import('@playwright/test').Locator} target The part.
 * @return {Promise<number>} Its top, in pixels.
 */
async function top( target ) {
	return ( await target.boundingBox() ).y;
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
			whenOf( editorSamples.day ),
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

	await test.step( 'A name typed over the species is none until one is picked', async () => {
		await editor.getByRole( 'combobox', { name: 'Species' } ).fill( 'Rock Ba' );
		await expect( publish ).toBeDisabled();
		await expect( bar ).toContainText( 'Needs a species' );
		await pickSpecies( editor, 'Rock Bass', hasTouch );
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

test( 'Change opens Date, Time and Fishing session, the fields come in order, and More holds Conditions and Allow comments', async ( {
	page,
	admin,
	requestUtils,
	hasTouch,
	isMobile,
	journal,
}, testInfo ) => {
	const press = pressing( page, hasTouch );
	const { editor, bar } = editorOn( page );
	const sample = journal.editor[ testInfo.project.name ];
	const { default_comment_status: byDefault } = await requestUtils.rest( {
		path: '/wp/v2/settings',
	} );
	const { title: sessionTitle } = await requestUtils.rest( {
		path: `/wp/v2/sessions/${ sample.session }`,
		params: { context: 'edit', _fields: 'title' },
	} );
	const when = editor.locator( '.creel-import-when' );
	const toggle = when.getByRole( 'button' );
	const date = editor.getByLabel( 'Date', { exact: true } );
	const time = editor.getByLabel( 'Time', { exact: true } );
	const session = editor.getByLabel( 'Fishing session', { exact: true } );
	const more = editor.locator( 'details.creel-import-more' );
	const allow = more.getByRole( 'checkbox', { name: 'Allow comments' } );
	await admin.visitAdminPage( 'post-new.php', 'post_type=creel_catch' );

	await test.step( 'With no date, Change starts open on Date, Time and Fishing session', async () => {
		await expect( when ).toContainText( 'No date yet · No fishing session' );
		await expect( toggle ).toHaveText( 'Done' );
		await expect( toggle ).toHaveAttribute( 'aria-expanded', 'true' );
		await expect( date ).toBeVisible();
		await expect( time ).toBeVisible();
		await expect( session ).toBeVisible();
	} );

	await test.step( 'The when line follows them, and Done shuts them', async () => {
		await date.fill( '2026-06-14' );
		await time.fill( '06:30' );
		// The sessions are read as the fields open.
		await expect( session.locator( `option[value="${ sample.session }"]` ) ).toHaveCount( 1 );
		await session.selectOption( String( sample.session ) );
		await expect( when ).toContainText( `${ whenOf( '2026-06-14', '06:30' ) } · ${ sessionTitle.raw }` );
		await press( toggle );
		await expect( toggle ).toHaveText( 'Change' );
		await expect( toggle ).toHaveAttribute( 'aria-expanded', 'false' );
		await expect( date ).toHaveCount( 0 );
		await press( toggle );
		await expect( session ).toHaveValue( String( sample.session ) );
		await session.selectOption( '0' );
		await expect( when ).toContainText( 'No fishing session' );
	} );

	await test.step( 'Phones show one column: the photos, the when line, then the fields', async () => {
		expect( await layoutOf( editor ) ).toBe(
			isMobile ? 'photos, when line, fields' : 'fields beside the photos and when line',
		);
	} );

	await test.step( 'Species; length, weight, and kept or released on one row; location; gear; More', async () => {
		const species = editor.getByRole( 'combobox', { name: 'Species' } );
		const length = editor.getByLabel( /^Length/ );
		const kept = editor.getByRole( 'group', { name: 'Kept or released' } );
		const location = editor.getByRole( 'combobox', { name: 'Location' } );
		const gear = editor.getByRole( 'group', { name: 'Gear', exact: true } );
		const keptBox = await kept.boundingBox();

		expect( await sizeRowOf( editor ) ).toBe( 'one row' );
		expect( await top( length ) ).toBeGreaterThan( await top( species ) );
		expect( await top( location ) ).toBeGreaterThan( keptBox.y + keptBox.height );
		expect( await top( gear ) ).toBeGreaterThan( await top( location ) );
		expect( await top( more ) ).toBeGreaterThan( await top( gear ) );
		await expect( length ).toHaveAccessibleDescription(
			'Length is total length: nose to the tip of the tail, with the lobes pinched together.',
		);
	} );

	await test.step( 'More holds the Conditions box and Allow comments, ticked as Settings › Discussion says, and saved', async () => {
		// The new catch has no position, so that's out of More, as in Fill in.
		await expect( more.locator( 'summary' ) ).toContainText(
			'Notes, private note, privacy level, title, conditions, comments',
		);
		await expect( more ).not.toHaveAttribute( 'open', '' );
		await expect( editor.getByRole( 'region', { name: 'Conditions' } ), 'Shut, More hides the box.' ).toBeHidden();
		await press( more.locator( 'summary' ) );
		await expect( more ).toHaveAttribute( 'open', '' );
		await expect( more.getByRole( 'region', { name: 'Conditions' } ) ).toBeVisible();
		await expect( allow ).toBeChecked( { checked: 'open' === byDefault } );
		await allow.setChecked( 'open' !== byDefault );
		await press( bar.getByRole( 'button', { name: 'Save draft' } ) );
		await expect( editor.getByText( 'Draft saved.' ) ).toBeVisible();
	} );

	const catchId = Number( new URL( page.url() ).searchParams.get( 'post' ) );

	await test.step( 'Opened again, dated, Change starts shut, and the tick is as it was saved', async () => {
		const saved = await requestUtils.rest( {
			path: `/wp/v2/catches/${ catchId }`,
			params: { context: 'edit', _fields: 'comment_status,local_date,local_time,session' },
		} );
		expect( saved ).toEqual( {
			comment_status: { open: 'closed', closed: 'open' }[ byDefault ],
			local_date: '2026-06-14',
			local_time: '06:30',
			session: 0,
		} );
		await page.reload();
		await expect( toggle ).toHaveText( 'Change' );
		await expect( date ).toHaveCount( 0 );
		await expect( more, 'More stays as the angler left it.' ).toHaveAttribute( 'open', '' );
		await expect( allow ).toBeChecked( { checked: 'open' !== byDefault } );
	} );

	// Out of Finish catches' list, which counts every draft.
	await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/catches/${ catchId }` } );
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
	const read = reading( requestUtils );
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
		// WordPress takes trashed= and ids= off the address as the list loads, so its Undo link says
		// which catch went.
		await expect( page ).toHaveURL( /\/edit\.php\?post_type=creel_catch(&|$)/ );
		const moved = page.locator( '#message' );
		await expect( moved ).toContainText( 'moved to the Trash' );
		await expect( moved.getByRole( 'link', { name: 'Undo' } ) ).toHaveAttribute(
			'href',
			new RegExp( `[?&]ids=${ sample.catch }(&|$)` ),
		);
		expect( await read( 'catches', sample.catch, 'status' ) ).toBe( 'trash' );
	} );
} );

test( 'the Conditions box in More shows the weather, and a correction typed in it is saved and undone', async ( {
	page,
	admin,
	requestUtils,
	hasTouch,
	journal,
}, testInfo ) => {
	const press = pressing( page, hasTouch );
	const { editor, bar, status } = editorOn( page );
	const catchId = journal.conditions[ testInfo.project.name ];
	const read = reading( requestUtils );
	const corrections = async () => Object.entries( ( await read( 'catches', catchId, 'conditions' ) ).corrections );
	await admin.visitAdminPage( 'post.php', `post=${ catchId }&action=edit` );
	await expect( status ).toHaveText( 'Draft' );
	const more = editor.locator( 'details.creel-import-more' );
	const box = editor.getByRole( 'region', { name: 'Conditions' } );
	const sky = box.locator( '.creel-conditions-list > div' ).filter( { hasText: /^Sky/ } );

	await test.step( 'It sits in More, after Title, the weather as text, with where it came from', async () => {
		await expect( more.locator( 'summary' ) ).toContainText( 'title, conditions, position, comments' );
		await expect( more ).not.toHaveAttribute( 'open', '' );
		await expect( box, 'Shut, More hides the box.' ).toBeHidden();
		await press( more.locator( 'summary' ) );
		await expect( more.getByRole( 'region', { name: 'Conditions' } ) ).toBeVisible();
		expect( await top( box ) ).toBeGreaterThan( await top( more.getByLabel( 'Title' ) ) );
		expect( await top( more.getByRole( 'checkbox', { name: 'Allow comments' } ) ) ).toBeGreaterThan( await top( box ) );
		await expect( sky ).toHaveText( 'SkyPartly cloudy' );
		await expect( box.getByRole( 'listitem' ).first() ).toContainText( /^Weather from Open-Meteo\.com, looked up / );
		await expect( box.getByRole( 'link', { name: 'Open-Meteo.com' } ) ).toHaveAttribute( 'href', 'https://open-meteo.com/' );
	} );

	await test.step( 'Correct opens fields, and the sky picked is marked typed', async () => {
		await press( box.getByRole( 'button', { name: 'Correct' } ) );
		const field = box.getByRole( 'combobox', { name: 'Sky' } );
		await expect( field ).toHaveValue( 'partly-cloudy' );
		await field.selectOption( 'fog' );
		await expect( box.locator( '.creel-conditions-field.is-typed' ) ).toHaveCount( 1 );
		await expect( box.locator( '.creel-conditions-field.is-typed' ) ).toContainText( 'typed creel found Partly cloudy ·' );
		await expect( box.getByText( 'Worked out from the date, time and position.' ) ).toBeVisible();
	} );

	await test.step( 'Saving with a correction that isn’t a number opens More', async () => {
		const air = box.getByLabel( /^Air temperature/ );
		await air.fill( 'warm' );
		await press( more.locator( 'summary' ) );
		await expect( more ).not.toHaveAttribute( 'open', '' );
		await press( bar.getByRole( 'button', { name: 'Save draft' } ) );
		await expect( editor.getByText( 'Air temperature: type a number, or empty the field to keep creel’s value.' ) ).toBeVisible();
		await expect( more ).toHaveAttribute( 'open', '' );
		await expect( air ).toBeVisible();
		await air.fill( '' );
	} );

	await test.step( 'Done shows it as text, marked typed, and saving keeps it', async () => {
		await press( box.getByRole( 'button', { name: 'Done' } ) );
		await expect( sky ).toHaveText( 'SkyFog typed Use creel’s value (Partly cloudy)' );
		await press( bar.getByRole( 'button', { name: 'Save draft' } ) );
		await expect.poll( corrections ).toEqual( [ [ 'sky', 'fog' ] ] );
	} );

	await test.step( 'Use creel’s value puts creel’s back, and saving keeps that', async () => {
		await page.reload();
		await expect( more, 'More stays open.' ).toHaveAttribute( 'open', '' );
		await expect( sky ).toHaveText( 'SkyFog typed Use creel’s value (Partly cloudy)' );
		await press( sky.getByRole( 'button', { name: 'Use creel’s value (Partly cloudy)' } ) );
		await expect( sky ).toHaveText( 'SkyPartly cloudy' );
		await press( bar.getByRole( 'button', { name: 'Save draft' } ) );
		await expect.poll( corrections ).toEqual( [] );
	} );
} );

test( 'the Personal best tick under Size: creel’s pick greyed and ticked, the angler’s ticked, and a hint when a fish beats it', async ( {
	page,
	admin,
	requestUtils,
	hasTouch,
	journal,
}, testInfo ) => {
	const { editor, bar } = editorOn( page );
	const press = pressing( page, hasTouch );
	const { species, published, draft } = journal.personalBest[ testInfo.project.name ];
	const read = reading( requestUtils );
	const picked = async ( catchId ) => ( await read( 'catches', catchId, 'personal_best' ) ).hand_picked;
	const field = editor.locator( '.creel-import-personal-best' );
	const tick = editor.getByRole( 'checkbox', { name: 'Personal best' } );
	const hint = field.locator( '.creel-import-pick-hint' );
	const toggle = () => ticking( page, hasTouch )( tick );

	await test.step( 'Under Size, creel’s pick is greyed and ticked, with the trophy before its words', async () => {
		await admin.visitAdminPage( 'post.php', `post=${ published }&action=edit` );
		await expect( tick ).toBeChecked();
		await expect( field ).toHaveClass( /\bis-creels\b/ );
		await expect( tick ).toHaveAccessibleDescription( `Your biggest ${ species }, so creel marks it. Tick to keep it as your personal best even when a bigger one comes in.` );
		const trophy = field.locator( 'label .creel-icon-trophy' );
		await expect( trophy ).toBeVisible();
		const words = field.locator( 'label' );
		expect( ( await trophy.boundingBox() ).x ).toBeLessThan( ( await words.boundingBox() ).x + 4 );
		const weight = await editor.getByLabel( /^Weight/ ).boundingBox();
		expect( ( await tick.boundingBox() ).y ).toBeGreaterThan( weight.y + weight.height );
	} );

	await test.step( 'Ticking it makes the fish the angler’s pick', async () => {
		await toggle();
		await expect( tick ).toBeChecked();
		await expect( field ).toHaveClass( /\bis-hand\b/ );
		await expect( tick ).toHaveAccessibleDescription( 'Your pick. It stays your personal best until you untick it.' );
		await press( bar.getByRole( 'button', { name: 'Update' } ) );
		await expect.poll( () => picked( published ) ).toBe( true );
	} );

	await test.step( 'A fish beating every other hints that the pick stands, and ticking it moves the pick', async () => {
		await admin.visitAdminPage( 'post.php', `post=${ draft }&action=edit` );
		await expect( tick ).not.toBeChecked();
		await expect( hint ).toHaveText( /^This fish beats your pick, .+ of .+\. Tick to make this one your personal best\.$/ );
		await expect( hint.getByRole( 'link' ) ).toHaveAttribute( 'href', new RegExp( `post=${ published }&action=edit` ) );
		await toggle();
		await expect( hint ).toHaveCount( 0 );
		await press( bar.getByRole( 'button', { name: 'Save draft' } ) );
		await expect.poll( () => picked( draft ) ).toBe( true );
		await expect.poll( () => picked( published ) ).toBe( false );
	} );

	await test.step( 'Unticking it hands it back to creel’s pick', async () => {
		await toggle();
		await expect( field ).toHaveClass( /\bis-creels\b/ );
		await press( bar.getByRole( 'button', { name: 'Save draft' } ) );
		await expect.poll( () => picked( draft ) ).toBe( false );
		await expect( tick ).toBeChecked();
	} );

	await test.step( 'Picking another species unticks it, as saving would clear the pick', async () => {
		await toggle();
		await expect( field ).toHaveClass( /\bis-hand\b/ );
		await pickSpecies( editor, 'Walleye', hasTouch );
		await expect( tick ).not.toBeChecked();
		await expect( field ).toHaveClass( /\bis-none\b/ );
	} );
} );

test( 'baits that share a name are told apart by their gear notes, and leaving the field never swaps them', async ( {
	page,
	admin,
	requestUtils,
	hasTouch,
}, testInfo ) => {
	const { editor, bar } = editorOn( page );
	const press = pressing( page, hasTouch );
	const read = reading( requestUtils );
	const bait = editor.getByRole( 'combobox', { name: 'Bait' } );
	const options = page.getByRole( 'listbox', { name: 'Suggestions' } ).getByRole( 'option' );
	const name = `Sample Craw ${ testInfo.project.name }`;
	const make = ( path, data ) =>
		requestUtils.rest( { method: 'POST', path, data: { status: 'draft', ...data } } ).then( ( { id } ) => id );
	const craw = ( note, retired = false ) => make( '/wp/v2/gear', { title: name, kind: 'bait', note, retired } );
	const pumpkin = await craw( 'Color: Green Pumpkin' );
	const mudbug = await craw( 'Color: Mudbug\n\nScented' );
	const chartreuse = await craw( 'Color: Chartreuse', true );
	const catchId = await make( '/wp/v2/catches', { local_date: '2019-05-04', bait: chartreuse } );

	await test.step( 'Retired gear that couldn’t be read isn’t swapped for another of the name typed', async () => {
		const itsRoute = new RegExp( `gear(/|%2F)${ chartreuse }\\b` );
		await page.route( itsRoute, ( route ) => route.abort() );
		await admin.visitAdminPage( 'post.php', `post=${ catchId }&action=edit` );
		await expect( bait ).toHaveValue( '…' );
		for ( const key of [ 'Tab', 'Enter' ] ) {
			await bait.fill( name );
			await expect( options ).toHaveCount( 2 );
			await bait.press( key );
			await expect( bait ).toHaveValue( '…' );
		}
		await page.unroute( itsRoute );
	} );

	await test.step( 'Retired gear the catch holds shows its note, and its bare name typed keeps it', async () => {
		await admin.visitAdminPage( 'post.php', `post=${ catchId }&action=edit` );
		await expect( bait ).toHaveValue( `${ name } - Color: Chartreuse` );
		await bait.fill( name );
		await expect( options, 'Retired gear isn’t offered.' ).toHaveText( [
			`${ name } - Color: Green Pumpkin`,
			`${ name } - Color: Mudbug, Scented`,
		] );
		await bait.press( 'Tab' );
		await expect( bait ).toHaveValue( `${ name } - Color: Chartreuse` );
	} );

	await test.step( 'A word of the note finds the bait, which then shows its note', async () => {
		await bait.fill( 'mudbug' );
		await expect( options.filter( { hasText: name } ) ).toHaveText( [ `${ name } - Color: Mudbug, Scented` ] );
		const found = options.filter( { hasText: name } );
		if ( hasTouch ) {
			await found.tap();
		} else {
			await bait.fill( `${ name } - color: mud` );
			await bait.press( 'Enter' );
		}
		await expect( bait ).toHaveValue( `${ name } - Color: Mudbug, Scented` );
	} );

	await test.step( 'Enter on its bare name keeps it too, though another of that name is listed first', async () => {
		await bait.fill( name );
		await expect( options.first() ).toHaveText( `${ name } - Color: Green Pumpkin` );
		await bait.press( 'Enter' );
		await expect( bait ).toHaveValue( `${ name } - Color: Mudbug, Scented` );
		await press( bar.getByRole( 'button', { name: 'Save draft' } ) );
		await expect.poll( () => read( 'catches', catchId, 'bait' ) ).toBe( mudbug );
	} );

	// The catch first, as gear in use can't be deleted.
	for ( const path of [ `catches/${ catchId }`, ...[ pumpkin, mudbug, chartreuse ].map( ( id ) => `gear/${ id }` ) ] ) {
		await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/${ path }`, params: { force: true } } );
	}
} );

/**
 * Each device's new catch for New…: its day and a location of its own, made as the catch is saved.
 */
const NEW_SESSION_CATCHES = {
	PC: { day: '2026-07-03', label: 'Jul 3', place: 'Sample Tern Shoal' },
	'Galaxy S23': { day: '2026-07-04', label: 'Jul 4', place: 'Sample Heron Shoal' },
};

/**
 * A day of 2026 as New…'s suggested title gives it: with the year only in another year.
 *
 * @param {string} label The day, such as "Jul 3".
 * @return {string} The day as given.
 */
function dayIn2026( label ) {
	return 2026 === new Date().getFullYear() ? label : `${ label }, 2026`;
}

/**
 * The height halfway down a box.
 *
 * @param {{y: number, height: number}} box The box.
 * @return {number} Its middle.
 */
function middleOf( box ) {
	return box.y + ( box.height / 2 );
}

test( 'New… makes a draft fishing session from Add New\'s catch, and Publish publishes both', async ( {
	page,
	admin,
	requestUtils,
	hasTouch,
}, testInfo ) => {
	const press = pressing( page, hasTouch );
	const { editor, bar, status } = editorOn( page );
	const { day, label, place } = NEW_SESSION_CATCHES[ testInfo.project.name ];
	const title = `${ dayIn2026( label ) } · ${ place }`;
	const read = reading( requestUtils );
	const sessionList = editor.getByLabel( 'Fishing session', { exact: true } );
	const newButton = editor.getByRole( 'button', { name: 'New…' } );
	const form = editor.getByRole( 'group', { name: 'New fishing session' } );
	await admin.visitAdminPage( 'post-new.php', 'post_type=creel_catch' );

	await test.step( 'New… sits beside the Fishing session list, under Change', async () => {
		await editor.getByLabel( 'Date', { exact: true } ).fill( day );
		await editor.getByLabel( 'Time', { exact: true } ).fill( '06:15' );
		await pickSpecies( editor, 'Rock Bass', hasTouch );
		await editor.getByRole( 'combobox', { name: 'Location' } ).fill( place );
		const list = await sessionList.boundingBox();
		const button = await newButton.boundingBox();
		expect( button.x ).toBeGreaterThanOrEqual( list.x + list.width );
		expect( Math.abs( middleOf( button ) - middleOf( list ) ) ).toBeLessThan( 3 );
	} );

	await test.step( 'It opens Title, suggested from the catch\'s date and location, Date, From and an empty To', async () => {
		await press( newButton );
		await expect( form.getByLabel( 'Title' ) ).toBeFocused();
		await expect( form.getByLabel( 'Title' ) ).toHaveValue( title );
		await expect( form.getByLabel( 'Date' ) ).toHaveValue( day );
		await expect( form.getByLabel( 'From' ) ).toHaveValue( '06:15' );
		await expect( form.getByLabel( 'To' ) ).toHaveValue( '' );
		await expect( newButton ).toHaveCount( 0 );
	} );

	await test.step( 'Cancel shuts it, making nothing', async () => {
		await press( form.getByRole( 'button', { name: 'Cancel' } ) );
		await expect( form ).toHaveCount( 0 );
		await expect( sessionList ).toHaveValue( '0' );
		await press( newButton );
		await expect( form.getByLabel( 'Title' ) ).toHaveValue( title );
	} );

	let session;

	await test.step( '"Make the session" makes it at once, as a draft, and picks it for the catch', async () => {
		await press( form.getByRole( 'button', { name: 'Make the session' } ) );
		await expect( form ).toHaveCount( 0 );
		await expect( editor.getByText( 'Made just now, as a draft.' ) ).toBeVisible();
		await expect( sessionList.locator( 'option:checked' ) ).toHaveText( `${ title } (draft)` );
		await expect( editor.locator( '.creel-import-when' ) ).toContainText( `${ title } (draft)` );
		session = Number( await sessionList.inputValue() );
		expect( await read( 'sessions', session, 'status' ) ).toBe( 'draft' );
	} );

	await test.step( 'Publish publishes the catch and, as the tick offers, its new session', async () => {
		const tick = bar.getByRole( 'checkbox', {
			name: `Also publish its fishing session, ${ title }`,
		} );
		await expect( tick ).toBeChecked();
		await press( bar.getByRole( 'button', { name: 'Publish' } ) );
		await expect( status ).toHaveText( 'Published' );
		await expect( tick ).toHaveCount( 0 );
		await expect( editor.getByText( 'Made just now, as a draft.' ) ).toHaveCount( 0 );
		await expect( sessionList.locator( 'option:checked' ) ).toHaveText( title );
		const catchId = Number( new URL( page.url() ).searchParams.get( 'post' ) );
		expect( await read( 'catches', catchId, 'session' ) ).toBe( session );
		expect( await read( 'sessions', session, 'status' ) ).toBe( 'publish' );
		expect( ( await read( 'sessions', session, 'title' ) ).raw ).toBe( title );

		// Out of the public pages other tests count.
		await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/catches/${ catchId }` } );
		await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/sessions/${ session }` } );
	} );
} );
