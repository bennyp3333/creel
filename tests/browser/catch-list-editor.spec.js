/**
 * The Catch list block in the block editor, on a PC: its sidebar sets a list to catches found by
 * search, in the order picked, and the block menu offers it as Catch, one catch as one large card,
 * which visitors then see on the published post.
 *
 * License: GPL-2.0-or-later
 */
import { test, expect } from './fixtures';

test.describe( 'The Catch list block in the editor', () => {
	// Signed in as the site's admin, with the sign-in tests/browser/global-setup.js saved.
	test.use( { storageState: process.env.STORAGE_STATE_PATH } );

	test.beforeEach( async ( { admin } ) => {
		await admin.createNewPost();
	} );

	test( 'lists the catches chosen in its sidebar, in the order picked', async ( {
		page,
		editor,
		journal,
	} ) => {
		const { full, other } = journal.catches;
		await editor.insertBlock( { name: 'creel/catch-list' } );
		await editor.openDocumentSettingsSidebar();
		const sidebar = page.getByRole( 'region', { name: 'Editor settings' } );
		const chosen = sidebar.locator( '.creel-catch-list-chosen > li' );
		const preview = editor.canvas.locator(
			'.wp-block-creel-catch-list .creel-catch-card-title',
		);

		await test.step( 'Choose two catches by searching', async () => {
			await sidebar
				.getByRole( 'combobox', { name: 'Show' } )
				.selectOption( { label: 'Catches you choose' } );
			const search = sidebar.getByRole( 'combobox', {
				name: 'Add a catch',
			} );
			for ( const fish of [ other, full ] ) {
				await search.fill( fish.title.split( ' ' )[ 0 ] );
				await page
					.getByRole( 'option', { name: fish.title, exact: true } )
					.click();
			}

			await expect( chosen ).toHaveText( [ other.title, full.title ] );
			await expect( preview ).toHaveText( [ other.title, full.title ] );
		} );

		await test.step( 'Move one up', async () => {
			await chosen
				.nth( 1 )
				.getByRole( 'button', { name: 'Move up' } )
				.click();

			await expect( chosen ).toHaveText( [ full.title, other.title ] );
			await expect( preview ).toHaveText( [ full.title, other.title ] );
		} );

		await test.step( 'Show them as a list', async () => {
			await sidebar
				.getByRole( 'combobox', { name: 'Layout' } )
				.selectOption( { label: 'List' } );

			await expect(
				editor.canvas.locator(
					'.wp-block-creel-catch-list .creel-catch-row-title',
				),
			).toHaveText( [ full.title, other.title ] );
		} );
	} );

	test( 'is offered as Catch, one catch as one large card', async ( {
		page,
		editor,
		journal,
	} ) => {
		const { full } = journal.catches;

		await test.step( 'Insert Catch from the block menu', async () => {
			// The empty paragraph a new post opens with, or before it, the button that adds one.
			await editor.canvas.getByLabel( 'Add default block' ).click();
			await page.keyboard.type( '/Catch' );
			await page.getByRole( 'option', { name: 'Catch', exact: true } ).click();

			expect( await editor.getBlocks() ).toMatchObject( [
				{
					name: 'creel/catch-list',
					attributes: { source: 'chosen', count: 1 },
				},
			] );
		} );

		await test.step( 'Choose the catch', async () => {
			await editor.openDocumentSettingsSidebar();
			await page
				.getByRole( 'region', { name: 'Editor settings' } )
				.getByRole( 'combobox', { name: 'Catch', exact: true } )
				.fill( full.title.split( ' ' )[ 0 ] );
			await page
				.getByRole( 'option', { name: full.title, exact: true } )
				.click();

			await expect(
				editor.canvas.locator(
					'.creel-catch-cards.is-single .creel-catch-card-title',
				),
			).toHaveText( [ full.title ] );
		} );

		await test.step( 'Visitors see it on the published post', async () => {
			const postId = await editor.publishPost();
			await page.context().clearCookies();
			await page.goto( `/?p=${ postId }` );

			const card = page.locator( '.creel-catch-cards.is-single > li' );
			await expect( card ).toHaveCount( 1 );
			await expect(
				card.getByRole( 'link', { name: full.title } ),
			).toHaveAttribute( 'href', full.url );
		} );
	} );
} );
