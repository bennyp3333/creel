/**
 * Settings › creel › Data, as the angler uses it on a PC and a phone: ticking "Delete all creel
 * data when creel is deleted" asks to confirm, with how much it deletes. The test never saves, so
 * the sample journal keeps the box unticked for every other test.
 *
 * License: GPL-2.0-or-later
 */
import { test, expect } from './fixtures';

// Signed in as the site's admin, with the sign-in tests/browser/global-setup.js saved.
test.use( { storageState: process.env.STORAGE_STATE_PATH } );

test.describe( 'Settings › creel › Data', () => {
	test( 'asks to confirm ticking Delete all creel data, and cancelling leaves it unticked', async ( {
		page,
		admin,
		press,
	} ) => {
		await admin.visitAdminPage( 'options-general.php', 'page=creel' );
		const box = page.getByRole( 'checkbox', {
			name: 'Delete all creel data when creel is deleted',
		} );
		await expect( box ).not.toBeChecked();

		let asked = '';
		page.once( 'dialog', async ( dialog ) => {
			asked = dialog.message();
			await dialog.dismiss();
		} );
		await press( box );
		expect( asked ).toMatch(
			/^When creel is deleted, this also deletes [\d,]+ catch(es)?, [\d,]+ sessions?, [\d,]+ gear items? and creel's settings\. This can't be undone\.$/,
		);
		await expect( box, 'Cancelling leaves it unticked.' ).not.toBeChecked();

		page.once( 'dialog', ( dialog ) => dialog.accept() );
		await press( box );
		await expect( box ).toBeChecked();

		// Unticking asks nothing: a question no one answers would be cancelled, and keep the tick.
		await press( box );
		await expect( box ).not.toBeChecked();
	} );
} );
