/**
 * All Sessions, as the angler reads it on a PC and a phone: each fishing session's cover just
 * before its title, and on a phone, its Date under the title with the rest behind WordPress's
 * arrow. Edit opens the editor: there's no Quick Edit.
 *
 * License: GPL-2.0-or-later
 */
import { test, expect } from './fixtures';
import { isBeside } from './layout';

// Signed in as the site's admin, with the sign-in tests/browser/global-setup.js saved.
test.use( { storageState: process.env.STORAGE_STATE_PATH } );

/**
 * Opens All Sessions at the sample journal's fishing session, whose story places a photo.
 *
 * @param {Object} fixtures         The test's fixtures.
 * @param {Object} fixtures.page    The page.
 * @param {Object} fixtures.admin   wp-admin's helpers.
 * @param {Object} fixtures.journal The sample journal.
 * @return {Promise<Object>} The session's row, and its cover, title, Date and Species.
 */
async function openSession( { page, admin, journal } ) {
	const { title } = journal.session;
	await admin.visitAdminPage(
		'edit.php',
		`post_type=creel_session&s=${ encodeURIComponent( title ) }`,
	);
	const row = page
		.locator( '#the-list tr' )
		.filter( { has: page.getByRole( 'link', { name: title, exact: true } ) } );

	return {
		row,
		cover: row.locator( 'td.column-creel_cover img' ),
		title: row.locator( 'a.row-title' ),
		date: row.locator( 'td.column-creel_date' ),
		species: row.locator( 'td.column-creel_species' ),
	};
}

test( 'on a PC, each row shows the cover just before the title, then the columns @pc', async ( {
	page,
	admin,
	journal,
} ) => {
	const { row, cover, title, date, species } = await openSession( {
		page,
		admin,
		journal,
	} );

	await expect( cover ).toBeVisible();
	expect( isBeside( await cover.boundingBox(), await title.boundingBox() ) ).toBe( true );
	await expect( species ).toBeVisible();
	await expect( date ).toBeVisible();
	await expect( row.locator( 'button.editinline' ) ).toHaveCount( 0 );
} );

test( 'on a phone, each row shows the cover beside the title and Date under it, the rest behind the arrow @phone', async ( {
	page,
	admin,
	journal,
	press,
} ) => {
	const { row, cover, title, date, species } = await openSession( {
		page,
		admin,
		journal,
	} );

	await expect( cover ).toBeVisible();
	expect( isBeside( await cover.boundingBox(), await title.boundingBox() ) ).toBe( true );
	await expect( date ).toBeVisible();
	expect( ( await date.boundingBox() ).y ).toBeGreaterThan(
		( await title.boundingBox() ).y,
	);
	await expect( species ).toBeHidden();

	await press( row.getByRole( 'button', { name: 'Show more details' } ) );
	await expect( species ).toBeVisible();
	expect( isBeside( await cover.boundingBox(), await title.boundingBox() ) ).toBe( true );
} );
