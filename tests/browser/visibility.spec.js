/**
 * A catch or fishing session is a draft or published: their editors have no Publish box, so no
 * Visibility, and their lists' Quick Edit offers no Password or Private, which WordPress offers its
 * posts.
 *
 * License: GPL-2.0-or-later
 */
import { test, expect } from './fixtures';

// Signed in as the site's admin, with the sign-in tests/browser/global-setup.js saved.
test.use( { storageState: process.env.STORAGE_STATE_PATH } );

test( 'the catch and fishing session editors have no Publish box, so no Visibility @pc', async ( {
	page,
	admin,
} ) => {
	for ( const [ postType, editor ] of [
		[ 'creel_catch', '.creel-catch-editor' ],
		[ 'creel_session', '.creel-session-editor' ],
	] ) {
		await admin.visitAdminPage( 'post-new.php', `post_type=${ postType }` );
		await expect( page.locator( `${ editor } .creel-editor-bar` ) ).toBeVisible();
		await expect( page.locator( '#submitdiv, #visibility' ) ).toHaveCount( 0 );
	}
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
