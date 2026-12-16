/**
 * The Gear card block in the block editor, on a PC: its sidebar adds gear found by search, in the
 * order picked, and the preview shows each item as the Gear page does, a combo with its parts.
 *
 * License: GPL-2.0-or-later
 */
import { test, expect } from './fixtures';

test.describe( 'The Gear card block in the editor', () => {
	// Signed in as the site's admin, with the sign-in tests/browser/global-setup.js saved.
	test.use( { storageState: process.env.STORAGE_STATE_PATH } );

	test.beforeEach( async ( { admin } ) => {
		await admin.createNewPost();
	} );

	test( 'shows the gear chosen in its sidebar, a combo with its parts', async ( {
		page,
		editor,
		journal,
	} ) => {
		const { gear } = journal;
		await editor.insertBlock( { name: 'creel/gear-card' } );
		await editor.openDocumentSettingsSidebar();
		const sidebar = page.getByRole( 'region', { name: 'Editor settings' } );
		const search = sidebar.getByRole( 'combobox', {
			name: 'Add a gear item',
		} );
		const names = editor.canvas.locator(
			'.wp-block-creel-gear-card .creel-gear-name',
		);

		await test.step( 'Add the bait, with its paid link', async () => {
			await search.fill( 'Paddle' );
			await page
				.getByRole( 'option', { name: gear.bait, exact: true } )
				.click();

			await expect( names ).toHaveText( [ gear.bait ] );
			await expect(
				editor.canvas.locator( '.wp-block-creel-gear-card .creel-paid-link' ),
			).toHaveText( '(paid link)' );
		} );

		await test.step( 'Add the combo, which brings its parts', async () => {
			await search.fill( 'Combo' );
			await page
				.getByRole( 'option', { name: gear.combo, exact: true } )
				.click();

			await expect(
				sidebar.locator( '.creel-gear-card-chosen > li' ),
			).toHaveText( [ gear.bait, gear.combo ] );
			await expect( names ).toHaveText( [
				gear.bait,
				gear.combo,
				`Rod: ${ gear.rod }`,
				`Reel: ${ gear.reel }`,
				`Main line: ${ gear.line }`,
			] );
		} );
	} );
} );
