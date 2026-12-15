/**
 * Photo import's Fill in shortcuts, signed in as the site's admin, at a PC's size and a phone's:
 * recent-species chips, "Same as previous", gear carried over within the fishing session, and a
 * location named on one catch filled in on the nearby catches after it. The files are made up, with fake
 * GPS, by tests/browser/sample-journal.php, on days of their own and far from every other test's,
 * so only this test's catches are near enough to suggest a location.
 *
 * License: GPL-2.0-or-later
 */
/* eslint-disable react-hooks/rules-of-hooks -- A Playwright fixture's use() isn't React's. */

import { test, expect, catchesOn, openFillIn } from './fixtures';

// Signed in as the site's admin, as in photo-import.spec.js.
test.use( {
	storageState: async ( { requestUtils }, use ) => {
		const { cookies } = await requestUtils.setupRest();
		await use( { cookies, origins: [] } );
	},
} );

test.describe( 'Photo import: Fill in shortcuts', () => {
	test( 'carries gear and the location on, and copies the catch before', async ( {
		admin,
		page,
		press,
		requestUtils,
		shortcutsSamples,
	} ) => {
		const app = await openFillIn( page, admin, press, shortcutsSamples );
		const current = app.locator( '[aria-current="step"]' );
		const species = app.getByRole( 'combobox', { name: 'Species' } );
		const location = app.getByLabel( 'Location' );
		const combo = app.getByLabel( 'Combo' );
		const bait = app.getByLabel( 'Bait' );
		const kept = app.getByRole( 'button', { name: 'Kept', exact: true } );
		const sameAsPrevious = app.getByRole( 'button', { name: '↺ Same as previous' } );
		const next = app.getByRole( 'button', { name: 'Next ›' } );
		const chip = ( name ) =>
			app.getByRole( 'group', { name: 'Recent species' } ).getByRole( 'button', { name } );

		await test.step( 'The first catch starts blank, and names a new place', async () => {
			await expect( sameAsPrevious, 'There is no catch before the first.' ).toBeDisabled();
			await expect( location, 'Nothing is near enough to suggest.' ).toHaveValue( '' );
			await expect( combo.locator( 'option:checked' ) ).toHaveText( '—' );

			await species.fill( 'Rock Bass' );
			await press( app.getByRole( 'option', { name: /^Rock Bass/ } ).first() );
			await expect( species ).toHaveValue( 'Rock Bass' );
			await press( kept );
			await location.fill( 'Sample Jetty' );
			await combo.selectOption( { label: 'Sample Surf Combo' } );
			await bait.selectOption( { label: 'Sample Paddle Tail' } );
			await press( next );
			await expect( current ).toHaveText( /Fill in: catch 2 of 3/ );
		} );

		await test.step( 'The next catch has the session\'s gear and the place named, and nothing else', async () => {
			await expect( location ).toHaveValue( 'Sample Jetty' );
			await expect( app.getByText( 'Suggested, as one of its catches was made 0.2 km from the pin.' ) ).toBeVisible();
			await expect( combo.locator( 'option:checked' ) ).toHaveText( 'Sample Surf Combo' );
			await expect( bait.locator( 'option:checked' ) ).toHaveText( 'Sample Paddle Tail' );
			await expect( species ).toHaveValue( '' );
			await expect( kept ).toHaveAttribute( 'aria-pressed', 'false' );
			await expect( app.getByLabel( 'Length (in)' ) ).toHaveValue( '' );
			await expect( chip( 'Rock Bass' ), 'The species just given is a chip.' ).toBeVisible();
		} );

		await test.step( '"Same as previous" copies the species, gear and kept or released', async () => {
			await bait.selectOption( { label: '—' } );
			await press( sameAsPrevious );
			await expect( species ).toHaveValue( 'Rock Bass' );
			await expect( kept ).toHaveAttribute( 'aria-pressed', 'true' );
			await expect( bait.locator( 'option:checked' ), 'The bait taken off comes back.' ).toHaveText( 'Sample Paddle Tail' );
			await expect( chip( 'Rock Bass' ) ).toHaveAttribute( 'aria-pressed', 'true' );
			await press( next );
			await expect( current ).toHaveText( /Fill in: catch 3 of 3/ );

			const [ first, second ] = await catchesOn( requestUtils, shortcutsSamples.day );
			expect( second.species ).toEqual( first.species );
			expect( second.kept_or_released ).toBe( 'kept' );
			expect( second.location_name ).toBe( 'Sample Jetty' );
			expect( second.combo ).toBe( first.combo );
			expect( second.rod, 'The combo\'s parts come with it.' ).toBe( first.rod );
			expect( second.bait ).toBe( first.bait );
		} );

		await test.step( 'The place carries on along the chain, and a chip picks a species', async () => {
			await expect( location ).toHaveValue( 'Sample Jetty' );
			await expect( species ).toHaveValue( '' );
			await press( chip( 'Rock Bass' ) );
			await expect( species ).toHaveValue( 'Rock Bass' );
			await expect( chip( 'Rock Bass' ) ).toHaveAttribute( 'aria-pressed', 'true' );
		} );
	} );
} );
