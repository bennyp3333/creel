/**
 * Catches › Species, as the angler uses it on a PC and a phone: "Add species" with the species
 * field, and a species' photo set from the Media Library window. Each device adds a fish of its
 * own, which no other test uses.
 *
 * License: GPL-2.0-or-later
 */
import { Buffer } from 'node:buffer';
import { test, expect } from './fixtures';

// Signed in as the site's admin, with the sign-in tests/browser/global-setup.js saved.
test.use( { storageState: process.env.STORAGE_STATE_PATH } );

const FISH = {
	PC: 'Black Crappie',
	'Galaxy S23': 'Green Sunfish',
};

// A made-up photo: a PNG of one pixel.
const PHOTO = Buffer.from(
	'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAAC0lEQVR4nGNgAAIAAAUAAXpeqz8AAAAASUVORK5CYII=',
	'base64',
);

test.describe( 'The Species screen', () => {
	test( 'adds a species with the species field and sets its photo', async ( {
		page,
		admin,
		press,
	}, testInfo ) => {
		const fish = FISH[ testInfo.project.name ];
		const search = page.getByRole( 'combobox', { name: 'Species' } );

		await test.step( 'Add a fish from the species list', async () => {
			await admin.visitAdminPage(
				'edit-tags.php',
				'taxonomy=creel_species&post_type=creel_catch',
			);
			await search.fill( fish );
			await press(
				page
					.getByRole( 'option', { name: new RegExp( `^${ fish }` ) } )
					.first(),
			);
			await expect( page ).toHaveURL( /creel_added=\d+/ );
			await expect( page.getByText( `${ fish } was added.` ) ).toBeVisible();
		} );

		await test.step( 'Pick it again', async () => {
			await search.fill( fish );
			await press(
				page
					.getByRole( 'option', { name: new RegExp( `^${ fish }` ) } )
					.first(),
			);
			await expect(
				page.getByText( `${ fish } is already one of your species.` ),
			).toBeVisible();
			await expect(
				page.locator( '.creel-species-message' ).getByRole( 'link', {
					name: fish,
				} ),
			).toHaveAttribute( 'href', /term\.php\?.*tag_ID=\d+/ );
		} );

		await test.step( 'Set its photo from the Media Library', async () => {
			await press(
				page.locator( '.creel-species-message' ).getByRole( 'link', {
					name: fish,
				} ),
			);
			await press( page.getByRole( 'button', { name: 'Set photo' } ) );
			const modal = page.locator( '.media-modal' );
			await modal.locator( 'input[type="file"]' ).setInputFiles( {
				name: `species-photo-${ testInfo.project.name }.png`,
				mimeType: 'image/png',
				buffer: PHOTO,
			} );
			const use = modal.getByRole( 'button', { name: 'Use as photo' } );
			await expect( use ).toBeEnabled();
			await press( use );
			await expect(
				page.locator( '.creel-species-photo-preview img' ),
			).toBeVisible();

			await press( page.getByRole( 'button', { name: 'Update' } ) );
			await expect( page.getByText( 'Item updated.' ) ).toBeVisible();
			await expect(
				page.locator( '.creel-species-photo-preview img' ),
			).toBeVisible();
			await expect(
				page.getByRole( 'button', { name: 'Replace photo' } ),
			).toBeVisible();
		} );
	} );
} );
