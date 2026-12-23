/**
 * The Stats block in the block editor, on a PC: its sidebar's Count, Catches or Catches a day
 * fished, sits right under Show catches by month and shows only while that switch is on, and the
 * preview's month graph follows it.
 *
 * License: GPL-2.0-or-later
 */
import { test, expect } from './fixtures';

test.describe( 'The Stats block in the editor', () => {
	// Signed in as the site's admin, with the sign-in tests/browser/global-setup.js saved.
	test.use( { storageState: process.env.STORAGE_STATE_PATH } );

	test.beforeEach( async ( { admin } ) => {
		await admin.createNewPost();
	} );

	test( 'shows the month graph\'s Count only while Catches by month is on', async ( {
		page,
		editor,
	} ) => {
		await editor.insertBlock( { name: 'creel/stats' } );
		await editor.openDocumentSettingsSidebar();
		const sidebar = page.getByRole( 'region', { name: 'Editor settings' } );
		const settings = sidebar.locator( '.components-panel__body' ).filter( { hasText: 'Show catches by month' } );
		const monthSwitch = sidebar.getByRole( 'checkbox', { name: 'Show catches by month' } );
		const count = sidebar.getByRole( 'combobox', { name: 'Count' } );
		const heading = editor.canvas.locator( '.wp-block-creel-stats .creel-stats-months-head' );

		await test.step( 'At first it counts catches, right under its switch', async () => {
			await expect( monthSwitch ).toBeChecked();
			await expect( count ).toHaveValue( 'catches' );
			await expect( count.locator( 'option' ) ).toHaveText( [ 'Catches', 'Catches a day fished' ] );
			await expect( settings.locator( 'input, select' ) ).toHaveCount( 6 );
			const labels = await settings.locator( 'input, select' ).evaluateAll( ( fields ) =>
				fields.map( ( field ) => field.labels?.[ 0 ]?.textContent.trim() ?? '' ),
			);
			expect( labels ).toEqual( [
				'Year, or empty for the visitor’s choice',
				'Show totals',
				'Show catches by month',
				'Count',
				'Show catches by moon phase',
				'Show species',
			] );
			await expect( heading ).toHaveText( 'Catches by month · all years together' );
		} );

		await test.step( 'Catches a day fished shows in the preview', async () => {
			await count.selectOption( 'catches-a-day-fished' );

			await expect( heading ).toHaveText( 'Catches by month · all years together, a day fished' );
		} );

		await test.step( 'With the graph off, its Count goes, and comes back with it', async () => {
			await monthSwitch.click();
			await expect( count ).toHaveCount( 0 );
			await expect( heading ).toHaveCount( 0 );

			await monthSwitch.click();
			await expect( count ).toHaveValue( 'catches-a-day-fished' );
			await expect( heading ).toHaveText( 'Catches by month · all years together, a day fished' );
		} );
	} );
} );
