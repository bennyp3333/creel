/**
 * The Gear list, as the angler reads it on a PC and a phone: each item's photo just before its
 * name, and on a phone, its Kind under the name with Catches behind WordPress's arrow. Edit opens
 * the editor: there's no Quick Edit.
 *
 * License: GPL-2.0-or-later
 */
import { test, expect } from './fixtures';
import { isBeside } from './layout';

// Signed in as the site's admin, with the sign-in tests/browser/global-setup.js saved.
test.use( { storageState: process.env.STORAGE_STATE_PATH } );

/**
 * Opens the Gear list at the sample journal's bait, which has a photo.
 *
 * @param {Object} fixtures         The test's fixtures.
 * @param {Object} fixtures.page    The page.
 * @param {Object} fixtures.admin   wp-admin's helpers.
 * @param {Object} fixtures.journal The sample journal.
 * @return {Promise<Object>} The bait's row, and its photo, name, Kind and Catches.
 */
async function openBait( { page, admin, journal } ) {
	const name = journal.gear.bait;
	await admin.visitAdminPage(
		'edit.php',
		`post_type=creel_gear&s=${ encodeURIComponent( name ) }`,
	);
	const row = page
		.locator( '#the-list tr' )
		.filter( { has: page.getByRole( 'link', { name, exact: true } ) } );

	return {
		row,
		photo: row.locator( 'td.column-creel_photo img' ),
		name: row.locator( 'a.row-title' ),
		kind: row.locator( 'td.column-creel_kind' ),
		catches: row.locator( 'td.column-creel_catches' ),
	};
}

test( 'on a PC, each row shows the photo just before the name, then the columns @pc', async ( {
	page,
	admin,
	journal,
} ) => {
	const { row, photo, name, kind, catches } = await openBait( {
		page,
		admin,
		journal,
	} );

	await expect( photo ).toBeVisible();
	expect( isBeside( await photo.boundingBox(), await name.boundingBox() ) ).toBe( true );
	await expect( kind ).toHaveText( 'Bait · Soft plastic' );
	await expect( catches ).toBeVisible();
	await expect( row.locator( 'button.editinline' ) ).toHaveCount( 0 );
} );

test( 'on a phone, each row shows the photo beside the name and Kind under it, the rest behind the arrow @phone', async ( {
	page,
	admin,
	journal,
	press,
} ) => {
	const { row, photo, name, kind, catches } = await openBait( {
		page,
		admin,
		journal,
	} );

	await expect( photo ).toBeVisible();
	expect( isBeside( await photo.boundingBox(), await name.boundingBox() ) ).toBe( true );
	await expect( kind ).toBeVisible();
	expect( ( await kind.boundingBox() ).y ).toBeGreaterThan(
		( await name.boundingBox() ).y,
	);
	await expect( catches ).toBeHidden();

	await press( row.getByRole( 'button', { name: 'Show more details' } ) );
	await expect( catches ).toBeVisible();
	expect( isBeside( await photo.boundingBox(), await name.boundingBox() ) ).toBe( true );
} );
