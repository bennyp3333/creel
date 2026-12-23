/**
 * The Stats block in the block editor, on a PC: each graph's Count, Catches or Catches a day
 * fished, sits right under its graph's Show switch and shows only while that switch is on, and the
 * preview's graph follows it, the other graph's staying as it was.
 *
 * License: GPL-2.0-or-later
 */
import { test, expect } from './fixtures';

/**
 * A graph's Count: the field right after its Show switch, while that field is a drop-down.
 *
 * @param {import('@playwright/test').Locator} showSwitch The graph's Show switch.
 * @return {import('@playwright/test').Locator} The Count, or none while it's hidden.
 */
const countUnder = ( showSwitch ) =>
	showSwitch.locator(
		'xpath=following::*[self::input or self::select][1][self::select]',
	);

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
		const count = countUnder( monthSwitch );
		const heading = editor.canvas.locator( '.wp-block-creel-stats .creel-stats-months-head' );

		await test.step( 'At first it counts catches, right under its switch', async () => {
			await expect( monthSwitch ).toBeChecked();
			await expect( count ).toHaveValue( 'catches' );
			await expect( count.locator( 'option' ) ).toHaveText( [ 'Catches', 'Catches a day fished' ] );
			await expect( settings.locator( 'input, select' ) ).toHaveCount( 7 );
			const labels = await settings.locator( 'input, select' ).evaluateAll( ( fields ) =>
				fields.map( ( field ) => field.labels?.[ 0 ]?.textContent.trim() ?? '' ),
			);
			expect( labels ).toEqual( [
				'Year, or empty for the visitor’s choice',
				'Show totals',
				'Show catches by month',
				'Count',
				'Show catches by moon phase',
				'Count',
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

	test( 'shows the moon phase graph\'s Count only while Catches by moon phase is on', async ( {
		page,
		editor,
	} ) => {
		await editor.insertBlock( { name: 'creel/stats' } );
		await editor.openDocumentSettingsSidebar();
		const sidebar = page.getByRole( 'region', { name: 'Editor settings' } );
		const moonSwitch = sidebar.getByRole( 'checkbox', { name: 'Show catches by moon phase' } );
		const count = countUnder( moonSwitch );
		const heading = editor.canvas.locator( '.wp-block-creel-stats .creel-stats-moon-phases-head' );
		const monthsHeading = editor.canvas.locator( '.wp-block-creel-stats .creel-stats-months-head' );

		await test.step( 'At first it counts catches, right under its switch', async () => {
			await expect( moonSwitch ).toBeChecked();
			await expect( count ).toHaveValue( 'catches' );
			await expect( count.locator( 'option' ) ).toHaveText( [ 'Catches', 'Catches a day fished' ] );
			await expect( heading ).toHaveText( 'Catches by moon phase' );
		} );

		await test.step( 'Catches a day fished shows in the preview, on this graph alone', async () => {
			await count.selectOption( 'catches-a-day-fished' );

			await expect( heading ).toHaveText( 'Catches by moon phase · a day fished' );
			await expect( monthsHeading ).toHaveText( 'Catches by month · all years together' );
			await expect( countUnder( sidebar.getByRole( 'checkbox', { name: 'Show catches by month' } ) ) ).toHaveValue( 'catches' );
		} );

		await test.step( 'With the graph off, its Count goes, and comes back with it', async () => {
			await moonSwitch.click();
			await expect( count ).toHaveCount( 0 );
			await expect( heading ).toHaveCount( 0 );

			await moonSwitch.click();
			await expect( count ).toHaveValue( 'catches-a-day-fished' );
			await expect( heading ).toHaveText( 'Catches by moon phase · a day fished' );
		} );
	} );
} );
