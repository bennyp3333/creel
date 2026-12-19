/**
 * The Session list block and the Journal home pattern in the block editor, on a PC: the sidebar
 * sets a list to the latest sessions or to sessions found by search, and its cards' shape and
 * columns, and the pattern's blocks are all valid, as the editor reads them, and draw the journal.
 *
 * License: GPL-2.0-or-later
 */
import { test, expect } from './fixtures';

test.describe( 'The Session list block in the editor', () => {
	// Signed in as the site's admin, with the sign-in tests/browser/global-setup.js saved.
	test.use( { storageState: process.env.STORAGE_STATE_PATH } );

	test.beforeEach( async ( { admin } ) => {
		await admin.createNewPost();
	} );

	test( 'shows the latest sessions, or the ones chosen in its sidebar, in the cards set', async ( {
		page,
		editor,
		journal,
	} ) => {
		const { session } = journal;
		await editor.insertBlock( { name: 'creel/session-list' } );
		await editor.openDocumentSettingsSidebar();
		const sidebar = page.getByRole( 'region', { name: 'Editor settings' } );
		const preview = editor.canvas.locator(
			'.wp-block-creel-session-list .creel-session-card',
		);

		await test.step( 'It shows the latest three', async () => {
			await expect( preview ).toHaveCount( 3 );
		} );

		await test.step( 'Choose a session by searching', async () => {
			await sidebar
				.getByRole( 'combobox', { name: 'Show' } )
				.selectOption( { label: 'Sessions you choose' } );
			await sidebar
				.getByRole( 'combobox', { name: 'Add a fishing session' } )
				.fill( session.title.split( ' ' )[ 0 ] );
			await page
				.getByRole( 'option', { name: session.title, exact: true } )
				.click();

			await expect(
				sidebar.locator( '.creel-session-list-chosen > li' ),
			).toHaveText( [ session.title ] );
			await expect( preview ).toHaveCount( 1 );
			await expect( preview.getByRole( 'link' ) ).toHaveAttribute(
				'href',
				session.url,
			);
		} );

		await test.step( 'Set the cards\' shape and columns', async () => {
			const cards = editor.canvas.locator(
				'.wp-block-creel-session-list .creel-session-cards',
			);
			await expect( cards ).toHaveClass( /\bis-shape-3-4 is-columns-4\b/ );

			await sidebar
				.getByRole( 'combobox', { name: 'Card shape' } )
				.selectOption( { label: 'Square, 1:1' } );
			await sidebar
				.getByRole( 'spinbutton', { name: 'Columns' } )
				.fill( '6' );

			await expect( cards ).toHaveClass( /\bis-shape-1-1 is-columns-6\b/ );
		} );
	} );

	test( 'inserts the Journal home pattern with every block valid', async ( {
		page,
		editor,
	} ) => {
		const { found, invalid } = await page.evaluate( async () => {
			const patterns = await window.wp.apiFetch( {
				path: '/wp/v2/block-patterns/patterns',
			} );
			const pattern = patterns.find(
				( { name } ) => 'creel/journal-home' === name,
			);
			if ( ! pattern ) {
				return { found: false, invalid: [] };
			}
			const blocks = window.wp.blocks.parse( pattern.content );
			const notValid = [];
			const check = ( list ) => {
				for ( const block of list ) {
					if ( ! block.isValid ) {
						notValid.push( block.name );
					}
					check( block.innerBlocks );
				}
			};
			check( blocks );
			window.wp.data
				.dispatch( 'core/block-editor' )
				.resetBlocks( blocks );

			return { found: true, invalid: notValid };
		} );

		expect( found ).toBe( true );
		expect( invalid ).toEqual( [] );
		// The editor gives each block's element a role of its own, a heading's too.
		await expect(
			editor.canvas.locator( 'h2', {
				hasText: 'Latest fishing sessions',
			} ),
		).toBeVisible();
		await expect(
			editor.canvas.locator(
				'.wp-block-creel-session-list .creel-session-card',
			),
		).toHaveCount( 4 );
		await expect(
			editor.canvas.locator( '.wp-block-cover .wp-block-site-title' ),
		).toBeVisible();
	} );
} );
