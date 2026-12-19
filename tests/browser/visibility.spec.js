/**
 * A catch or fishing session is a draft or published: their editors have no Publish box, so no
 * Visibility, which WordPress offers its posts. All Catches and All Sessions have no Quick Edit
 * (all-catches.spec.js, all-sessions.spec.js).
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
