/**
 * Photo import's Fill in from the keyboard on a PC, signed in as the site's admin: Tab moves
 * between fields, skips the species chips and stops in the Conditions box, Enter in the species
 * box picks the top match and moves to Length, Enter picks a location chosen with the arrow keys,
 * and Enter in another field means Next. The files are made up, with fake GPS, by
 * tests/browser/sample-journal.php, on a day of their own.
 *
 * License: GPL-2.0-or-later
 */

import { test, expect, catchesOn, openFillIn } from './fixtures';

// Signed in as the site's admin, as in photo-import.spec.js.
test.use( { storageState: process.env.STORAGE_STATE_PATH } );

test.describe( 'Photo import: Fill in from the keyboard', () => {
	test( 'works from the keyboard on a PC', async ( {
		admin,
		page,
		press,
		requestUtils,
		keyboardSamples,
	} ) => {
		const app = await openFillIn( page, admin, press, keyboardSamples );
		const current = app.locator( '[aria-current="step"]' );
		const species = app.getByRole( 'combobox', { name: 'Species' } );
		const length = app.getByLabel( 'Length (in)' );
		const focusedChip = () =>
			species.evaluate( ( element ) => Boolean( element.ownerDocument.activeElement?.closest( '.creel-import-species-chips' ) ) );

		await test.step( 'Enter in the species box picks the top match and moves to Length', async () => {
			await species.focus();
			await page.keyboard.type( 'Smallm' );
			await expect( app.getByRole( 'option', { name: /^Smallmouth Bass/ } ).first() ).toBeVisible();
			await page.keyboard.press( 'Enter' );
			await expect( species ).toHaveValue( 'Smallmouth Bass' );
			await expect( length ).toBeFocused();
		} );

		await test.step( 'Tab moves between fields, and Enter in one means Next', async () => {
			await page.keyboard.type( '18.5' );
			await page.keyboard.press( 'Tab' );
			await expect( app.getByLabel( 'Weight (lb)' ) ).toBeFocused();
			await page.keyboard.type( '3.3' );
			await page.keyboard.press( 'Enter' );
			await expect( current ).toHaveText( /Fill in: catch 2 of 3/ );
			await expect( species, 'The next catch opens in its species box.' ).toBeFocused();

			const [ first ] = await catchesOn( requestUtils, keyboardSamples.day );
			expect( first.title.raw ).toContain( 'Smallmouth Bass' );
			expect( first.length_cm ).toBeCloseTo( 46.99, 2 );
		} );

		await test.step( 'Tab skips the species chips', async () => {
			await expect( app.getByRole( 'group', { name: 'Recent species' } ).getByRole( 'button', { name: 'Smallmouth Bass' } ) ).toBeVisible();
			await page.keyboard.press( 'Shift+Tab' );
			await expect( species ).not.toBeFocused();
			expect( await focusedChip() ).toBe( false );
			await page.keyboard.press( 'Tab' );
			await expect( species ).toBeFocused();
		} );

		await test.step( 'Through the fields to the combo, where Enter means Next', async () => {
			await page.keyboard.type( 'Smallmouth' );
			await expect( app.getByRole( 'option', { name: /^Smallmouth Bass/ } ).first() ).toBeVisible();
			await page.keyboard.press( 'Enter' );
			await expect( length ).toBeFocused();
			await page.keyboard.press( 'Tab' );
			await page.keyboard.press( 'Tab' );
			const released = app.getByRole( 'button', { name: 'Released' } );
			await expect( released ).toBeFocused();
			await page.keyboard.press( 'Space' );
			await expect( released ).toHaveAttribute( 'aria-pressed', 'true' );
			await page.keyboard.press( 'Tab' );
			await page.keyboard.press( 'Tab' );
			// The Personal best tick sits under Size.
			await expect( app.getByRole( 'checkbox', { name: 'Personal best' } ) ).toBeFocused();
			await page.keyboard.press( 'Tab' );
			await expect( app.getByLabel( 'Location' ) ).toBeFocused();
			// The arrow keys choose a location in the list, and Enter picks it rather than meaning Next.
			await page.keyboard.press( 'ControlOrMeta+A' );
			await page.keyboard.type( 'breakw' );
			await page.keyboard.press( 'ArrowDown' );
			await page.keyboard.press( 'Enter' );
			await expect( app.getByLabel( 'Location' ) ).toHaveValue( 'Sample Breakwater' );
			await expect( app.getByRole( 'listbox', { name: 'Suggestions' } ) ).toBeHidden();
			await expect( current ).toHaveText( /Fill in: catch 2 of 3/ );
			// Then the Conditions box: its Correct button, and the link in its line saying the
			// weather isn't looked up, as the test site has the lookups off.
			const conditions = app.getByRole( 'region', { name: 'Conditions' } );
			await page.keyboard.press( 'Tab' );
			await expect( conditions.getByRole( 'button', { name: 'Correct' } ) ).toBeFocused();
			await page.keyboard.press( 'Tab' );
			await expect( conditions.getByRole( 'link', { name: 'Settings › creel' } ) ).toBeFocused();
			await page.keyboard.press( 'Tab' );
			await expect( app.getByLabel( 'Combo' ) ).toBeFocused();
			await page.keyboard.press( 'Enter' );
			await expect( current ).toHaveText( /Fill in: catch 3 of 3/ );

			const [ , second ] = await catchesOn( requestUtils, keyboardSamples.day );
			expect( second.title.raw ).toContain( 'Smallmouth Bass' );
			expect( second.kept_or_released ).toBe( 'released' );
		} );
	} );
} );
