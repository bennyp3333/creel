/**
 * A catch or fishing session is a draft or published: its edit screen's Publish box offers no
 * Visibility, and its list's Quick Edit no Password or Private, which WordPress offers its posts.
 *
 * License: GPL-2.0-or-later
 */
import { test, expect } from './fixtures';

// Signed in as the site's admin, with the sign-in tests/browser/global-setup.js saved.
test.use( { storageState: process.env.STORAGE_STATE_PATH } );

for ( const [ name, postType ] of [
	[ 'catch', 'creel_catch' ],
	[ 'fishing session', 'creel_session' ],
] ) {
	test( `a ${ name } offers no password or Private @pc`, async ( {
		page,
		admin,
	} ) => {
		await admin.visitAdminPage( 'post-new.php', `post_type=${ postType }` );
		await expect( page.locator( '#misc-publishing-actions' ) ).toBeVisible();
		await expect( page.locator( '#visibility' ) ).toBeHidden();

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
