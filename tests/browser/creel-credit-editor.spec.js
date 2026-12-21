/**
 * The creel credit pattern in the block editor, on a PC: the inserter's Patterns tab offers it
 * under creel's category, Fishing journal, and it goes in as one ordinary paragraph, valid as the
 * editor reads it, that the angler can edit.
 *
 * License: GPL-2.0-or-later
 */
import { test, expect } from './fixtures';

test.describe( 'The creel credit pattern in the editor', () => {
	// Signed in as the site's admin, with the sign-in tests/browser/global-setup.js saved.
	test.use( { storageState: process.env.STORAGE_STATE_PATH } );

	test( "goes in from the inserter's Patterns tab as a paragraph the angler can edit", async ( {
		admin,
		page,
		editor,
	} ) => {
		await admin.createNewPost();

		await page
			.getByRole( 'button', { name: 'Block Inserter', exact: true } )
			.click();
		await page.getByRole( 'tab', { name: 'Patterns', exact: true } ).click();
		await page
			.getByRole( 'tab', { name: 'Fishing journal', exact: true } )
			.click();
		await page
			.getByRole( 'option', { name: 'creel credit', exact: true } )
			.click();

		await expect.poll( () => editor.getBlocks() ).toEqual( [
			{
				name: 'core/paragraph',
				attributes: expect.objectContaining( {
					content:
						'Fishing journal made with <a href="https://github.com/bennyp3333/creel">creel</a>',
				} ),
				innerBlocks: [],
			},
		] );
		const valid = await page.evaluate( () =>
			window.wp.data
				.select( 'core/block-editor' )
				.getBlocks()
				.map( ( block ) => block.isValid ),
		);
		expect( valid ).toEqual( [ true ] );

		// The editor gives each block's element a role of its own.
		const line = editor.canvas.getByRole( 'document', {
			name: 'Block: Paragraph',
		} );
		await line.click( { position: { x: 2, y: 2 } } );
		await page.keyboard.press( 'Home' );
		await page.keyboard.type( 'My ' );

		await expect( line ).toHaveText( 'My Fishing journal made with creel' );
		await expect( line.getByRole( 'link', { name: 'creel' } ) ).toHaveAttribute(
			'href',
			'https://github.com/bennyp3333/creel',
		);
	} );
} );
