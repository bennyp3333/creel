/**
 * Photo import's Upload step, signed in as the site's admin, at a PC's size and a phone's: the
 * files it's given become a draft catch for each group, and picked again they're found already in
 * creel. The files are made up, with fake GPS, by tests/browser/sample-journal.php: each device
 * has its own, taken on a day of their own.
 *
 * License: GPL-2.0-or-later
 */
/* eslint-disable react-hooks/rules-of-hooks -- A Playwright fixture's use() isn't React's. */

import { test, expect } from './fixtures';
import { spillingSideways } from './layout';

// The browser is signed in as the site's admin, with the cookies WordPress's test utilities sign in
// with. They're handed over here, not read from the file the utilities save them in, which each
// device's worker writes as it signs in.
test.use( {
	storageState: async ( { requestUtils }, use ) => {
		const { cookies } = await requestUtils.setupRest();
		await use( { cookies, origins: [] } );
	},
} );

/**
 * The catch a file's row links to, by its ID.
 *
 * @param {import('@playwright/test').Locator} row The file's row.
 * @return {Promise<string>} The catch's ID.
 */
async function catchOf( row ) {
	const href = await row.getByRole( 'link' ).getAttribute( 'href' );

	return new URL( href, 'https://creel.example' ).searchParams.get( 'post' );
}

/**
 * wp-admin's menu, opened: a phone's wp-admin folds it behind the toolbar's Menu button.
 *
 * @param {import('@playwright/test').Page}                               page  The page.
 * @param {(target: import('@playwright/test').Locator) => Promise<void>} press The device's press().
 * @return {Promise<import('@playwright/test').Locator>} The menu.
 */
async function adminMenu( page, press ) {
	const menuButton = page.locator( '#wp-admin-bar-menu-toggle > a' );
	if ( await menuButton.isVisible() ) {
		await press( menuButton );
	}

	return page.locator( '#adminmenu' );
}

test.describe( 'Photo import', () => {
	test( 'uploads the files it is given into a draft catch for each group, then finds them in creel', async ( {
		admin,
		page,
		press,
		requestUtils,
		importSamples,
	} ) => {
		const app = page.locator( '.creel-photo-import' );
		const summary = app.locator( '.creel-import-summary p' );
		const pick = () =>
			app
				.getByLabel( 'Add photos and videos' )
				.setInputFiles( importSamples.paths );
		const catchesByFile = {};

		await test.step( 'Catches › Import photos', async () => {
			await admin.visitAdminPage( 'edit.php', 'post_type=creel_catch' );
			const menu = await adminMenu( page, press );
			await press(
				menu.locator( '#menu-posts-creel_catch' ).getByRole( 'link', { name: 'Import photos' } ),
			);
			await expect( page ).toHaveURL( /[?&]page=creel-import/ );
			await expect( page.getByRole( 'heading', { level: 1 } ) ).toHaveText( 'Import photos' );
			const steps = app.getByRole( 'navigation', { name: 'Photo import steps' } );
			await expect( steps.getByRole( 'listitem' ) ).toHaveText( [ /Upload/, /Groups/, /Fill in/ ] );
			await expect( steps.locator( '[aria-current="step"]' ) ).toHaveText( /Upload/ );
		} );

		await test.step( 'The grouping gap, folded above the tile', async () => {
			await press( app.getByText( /^Grouping: files taken within 5 minutes/ ) );
			await expect( app.getByRole( 'button', { name: 'More minutes' } ) ).toBeVisible();
			await expect( app.getByRole( 'button', { name: 'Fewer minutes' } ) ).toBeVisible();
			await expect( app.getByText( 'Add photos and videos' ) ).toBeVisible();
			expect( await spillingSideways( page, '.creel-photo-import' ) ).toEqual( [] );
		} );

		await test.step( 'Upload', async () => {
			await pick();
			await expect( summary ).toHaveText( `${ importSamples.paths.length } files added`, {
				timeout: 120_000,
			} );
			await expect( app.locator( 'progress' ) ).toHaveJSProperty( 'value', 1 );
			await press( app.getByRole( 'button', { name: 'Show' } ) );
			const added = app.getByRole( 'list', { name: 'Files added' } );
			await expect( added.getByRole( 'listitem' ) ).toHaveCount( importSamples.paths.length );
			for ( const { files } of importSamples.catches ) {
				for ( const name of files ) {
					catchesByFile[ name ] = await catchOf(
						added.getByRole( 'listitem' ).filter( { hasText: name } ),
					);
				}
			}
			expect( await spillingSideways( page, '.creel-photo-import' ) ).toEqual( [] );
		} );

		await test.step( 'A draft catch for each group, at its earliest file\'s time and first position', async () => {
			const catchIds = importSamples.catches.map( ( { files } ) => {
				const ids = new Set( files.map( ( name ) => catchesByFile[ name ] ) );
				expect( ids.size, `${ files.join( ', ' ) } are on one catch` ).toBe( 1 );
				return [ ...ids ][ 0 ];
			} );
			expect( new Set( catchIds ).size ).toBe( importSamples.catches.length );

			for ( const [ i, { time, position } ] of importSamples.catches.entries() ) {
				const made = await requestUtils.rest( {
					path: `/wp/v2/catches/${ catchIds[ i ] }`,
					params: { context: 'edit' },
				} );
				expect( made.status ).toBe( 'draft' );
				expect( made.local_date ).toBe( importSamples.day );
				expect( made.local_time ).toMatch( new RegExp( `^${ time }` ) );
				expect( made.latitude ).toBeCloseTo( position[ 0 ], 5 );
				expect( made.longitude ).toBeCloseTo( position[ 1 ], 5 );
			}
		} );

		await test.step( 'Picked again after leaving the page, each is already in creel', async () => {
			await page.reload();
			await pick();
			await expect( summary ).toHaveText(
				`0 files added · ${ importSamples.paths.length } need a look`,
				{ timeout: 60_000 },
			);
			const rows = app
				.getByRole( 'list', { name: 'Files that need a look' } )
				.getByRole( 'listitem' );
			await expect( rows ).toHaveCount( importSamples.paths.length );
			for ( const [ name, catchId ] of Object.entries( catchesByFile ) ) {
				const row = rows.filter( { hasText: name } );
				await expect( row ).toContainText( 'Already in creel, on' );
				expect( await catchOf( row ) ).toBe( catchId );
			}
		} );
	} );
} );
