/**
 * The Gear card block in the block editor, on a PC: its sidebar adds gear found by search, in the
 * order picked, and the preview shows each item as a tile, after its type or kind, a combo with
 * its parts. The sidebar's toggle hides the catch counts, and the tiles take the card style
 * picked on the block.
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

	test( 'shows the gear chosen in its sidebar as tiles, a combo with its parts', async ( {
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

			await expect( names ).toHaveText( [ `Soft plastic: ${ gear.bait }` ] );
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
				`Soft plastic: ${ gear.bait }`,
				`Combo: ${ gear.combo }`,
				`Rod: ${ gear.rod }`,
				`Reel: ${ gear.reel }`,
				`Main line: ${ gear.line }`,
			] );
		} );

		const tiles = editor.canvas.locator(
			'.wp-block-creel-gear-card .creel-gear-tile',
		);
		const counts = editor.canvas.locator(
			'.wp-block-creel-gear-card .creel-gear-catches',
		);

		await test.step( 'Hide the catch counts, then show them again', async () => {
			// The full catch was made with the combo and the bait.
			await expect( counts ).toHaveCount( 2 );
			await expect( counts.first() ).toHaveText( /^\d+ catch(es)?$/ );
			const toggle = sidebar.getByRole( 'checkbox', {
				name: 'Show catch counts',
			} );
			await expect( toggle ).toBeChecked();

			await toggle.click();
			await expect( counts ).toHaveCount( 0 );
			await expect( tiles ).toHaveCount( 2 );

			await toggle.click();
			await expect( counts ).toHaveCount( 2 );
		} );

		await test.step( 'The tiles take the card style picked on the block', async () => {
			await expect( tiles.first() ).toHaveClass( /\bis-style-tint\b/ );
			await page.evaluate( () => {
				const [ card ] = window.wp.data
					.select( 'core/block-editor' )
					.getBlocksByName( 'creel/gear-card' );
				window.wp.data
					.dispatch( 'core/block-editor' )
					.updateBlockAttributes( card, {
						className: 'is-style-outline',
					} );
			} );

			for ( const tile of await tiles.all() ) {
				await expect( tile ).toHaveClass( /\bis-style-outline\b/ );
			}
		} );
	} );
} );
