/**
 * The location field in a catch's Where box, on a PC and on a phone: the locations are listed
 * under it as it's typed in, not as the browser's autofill hints, and a click or a tap picks one.
 *
 * License: GPL-2.0-or-later
 */
import { test, expect } from './fixtures';

// Signed in as the site's admin, with the sign-in tests/browser/global-setup.js saved.
test.use( { storageState: process.env.STORAGE_STATE_PATH } );

test( 'lists the locations under the field, and a press picks one', async ( {
	admin,
	page,
	press,
} ) => {
	await admin.visitAdminPage( 'post-new.php', 'post_type=creel_catch' );
	const location = page.getByRole( 'combobox', { name: 'Location' } );
	const suggestions = page.getByRole( 'listbox', { name: 'Suggestions' } );
	await expect( location ).not.toHaveAttribute( 'list' );

	await test.step( 'Typing lists those whose name holds it, under the field', async () => {
		await location.fill( 'pike' );
		await expect( suggestions.getByRole( 'option' ) ).toHaveText( [
			'Sample Pike Point',
		] );
		const field = await location.boundingBox();
		expect( ( await suggestions.boundingBox() ).y ).toBeGreaterThanOrEqual(
			field.y + field.height,
		);
		await press( suggestions.getByRole( 'option', { name: 'Sample Pike Point' } ) );
		await expect( location ).toHaveValue( 'Sample Pike Point' );
		await expect( suggestions ).toBeHidden();
	} );

	await test.step( 'Pressing the field lists them all, and Escape closes the list', async () => {
		await press( location );
		await expect(
			suggestions.getByRole( 'option', { name: 'Sample Breakwater' } ),
		).toBeVisible();
		await expect(
			suggestions.getByRole( 'option', { name: 'Sample Pike Point' } ),
		).toBeVisible();
		await page.keyboard.press( 'Escape' );
		await expect( suggestions ).toBeHidden();
		await expect( location ).toHaveValue( 'Sample Pike Point' );
	} );
} );
