/**
 * A catch or fishing session is a draft or published: a session's edit screen's Publish box offers
 * no Visibility, the catch editor has no Publish box at all, and their lists' Quick Edit offers no
 * Password or Private, which WordPress offers its posts.
 *
 * License: GPL-2.0-or-later
 */
import { test, expect } from './fixtures';

// Signed in as the site's admin, with the sign-in tests/browser/global-setup.js saved.
test.use( { storageState: process.env.STORAGE_STATE_PATH } );

test( 'a fishing session\'s Publish box offers no Visibility, and the catch editor has no Publish box @pc', async ( {
	page,
	admin,
} ) => {
	await admin.visitAdminPage( 'post-new.php', 'post_type=creel_session' );
	await expect( page.locator( '#misc-publishing-actions' ) ).toBeVisible();
	await expect( page.locator( '#visibility' ) ).toBeHidden();

	await admin.visitAdminPage( 'post-new.php', 'post_type=creel_catch' );
	await expect( page.locator( '.creel-catch-editor .creel-editor-bar' ) ).toBeVisible();
	await expect( page.locator( '#submitdiv, #visibility' ) ).toHaveCount( 0 );
} );

for ( const [ name, postType ] of [
	[ 'catch', 'creel_catch' ],
	[ 'fishing session', 'creel_session' ],
] ) {
	test( `a ${ name }'s Quick Edit offers no password or Private @pc`, async ( {
		page,
		admin,
	} ) => {
		await admin.visitAdminPage( 'edit.php', `post_type=${ postType }` );
		const row = page.locator( '#the-list tr' ).first();
		await row.hover();
		await row.locator( 'button.editinline' ).click();
		const quickEdit = page.locator( '#the-list .inline-edit-row' );
		await expect( quickEdit.locator( 'select[name="_status"]' ) ).toBeVisible();
		await expect(
			quickEdit.locator( 'input[name="post_password"]' ),
		).toBeHidden();
		await expect(
			quickEdit.locator( 'input[name="keep_private"]' ),
		).toBeHidden();
	} );
}
