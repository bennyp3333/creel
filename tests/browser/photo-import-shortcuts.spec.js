/**
 * Photo import's Fill in shortcuts, signed in as the site's admin, at a PC's size and a phone's:
 * recent-species chips, "Same as previous", gear carried over within the fishing session (a combo's
 * part changed for one catch included), and a location named on one catch filled in on the nearby
 * catches after it. The files are made up, with fake
 * GPS, by tests/browser/sample-journal.php, on days of their own and far from every other test's,
 * so only this test's catches are near enough to suggest a location.
 *
 * License: GPL-2.0-or-later
 */

import { test, expect, catchesOn, openFillIn, pickGear } from './fixtures';

// Signed in as the site's admin, as in photo-import.spec.js.
test.use( { storageState: process.env.STORAGE_STATE_PATH } );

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
		const comboLine = app.locator( '.creel-import-combo-line' );
		const leader = app.getByLabel( 'Leader' );
		const leaderLabel = app.locator( 'label', { hasText: 'Leader' } );
		const backToCombo = app.getByRole( 'button', { name: 'Back to Sample Surf Combo’s parts' } );
		const kept = app.getByRole( 'button', { name: 'Kept', exact: true } );
		const sameAsPrevious = app.getByRole( 'button', { name: '↺ Same as previous' } );
		const next = app.getByRole( 'button', { name: 'Next ›' } );
		const chip = ( name ) =>
			app.getByRole( 'group', { name: 'Recent species' } ).getByRole( 'button', { name } );

		await test.step( 'The first catch starts blank, and names a new place', async () => {
			await expect( sameAsPrevious, 'There is no catch before the first.' ).toBeDisabled();
			await expect( location, 'Nothing is near enough to suggest.' ).toHaveValue( '' );
			await expect( combo ).toHaveValue( '' );

			await species.fill( 'Rock Bass' );
			await press( app.getByRole( 'option', { name: /^Rock Bass/ } ).first() );
			await expect( species ).toHaveValue( 'Rock Bass' );
			await press( kept );
			await location.fill( 'Sample Jetty' );
			await pickGear( combo, press, 'Sample Surf Combo' );
			await expect( combo ).toHaveValue( 'Sample Surf Combo' );
			await pickGear( bait, press, 'Sample Paddle Tail' );
			await expect( bait ).toHaveValue( 'Sample Paddle Tail' );
		} );

		await test.step( 'A part changed for this catch is marked in the combo line', async () => {
			await expect( comboLine, 'The combo brings its own parts, none changed.' ).toHaveText(
				'Sample Surf Rod · Sample Spinning Reel · Sample 15 lb Braid · Change for this catch',
			);
			await press( app.getByRole( 'button', { name: 'Change for this catch' } ) );
			await expect( app.getByLabel( 'Main line' ) ).toHaveValue( 'Sample 15 lb Braid' );
			await pickGear( leader, press, 'Sample 15 lb Braid' );
			await expect( leaderLabel ).toHaveText( 'Leader changed' );
			await expect( app.locator( 'label', { hasText: 'Main line' } ) ).toHaveText( 'Main line' );

			await press( backToCombo );
			await expect( leader, 'The combo has no leader.' ).toHaveValue( '' );
			await expect( leaderLabel ).toHaveText( 'Leader' );
			await expect( backToCombo, 'Nothing differs to go back from.' ).toBeHidden();

			await pickGear( leader, press, 'Sample 15 lb Braid' );
			await press( app.getByRole( 'button', { name: 'Done', exact: true } ) );
			await expect( comboLine ).toHaveText(
				'Sample Surf Rod · Sample Spinning Reel · Sample 15 lb Braid · ● Sample 15 lb Braid (changed) · Change for this catch',
			);
			await press( next );
			await expect( current ).toHaveText( /Fill in: catch 2 of 3/ );
		} );

		await test.step( 'The next catch has the session\'s gear and the place named, and nothing else', async () => {
			await expect( location ).toHaveValue( 'Sample Jetty' );
			await expect( app.getByText( 'Suggested, as one of its catches was made 0.2 km from the pin.' ) ).toBeVisible();
			await expect( combo ).toHaveValue( 'Sample Surf Combo' );
			await expect( comboLine, 'The part changed carries over with the combo.' ).toHaveText(
				'Sample Surf Rod · Sample Spinning Reel · Sample 15 lb Braid · ● Sample 15 lb Braid (changed) · Change for this catch',
			);
			await expect( bait ).toHaveValue( 'Sample Paddle Tail' );
			await expect( species ).toHaveValue( '' );
			await expect( kept ).toHaveAttribute( 'aria-pressed', 'false' );
			await expect( app.getByLabel( 'Length (in)' ) ).toHaveValue( '' );
			await expect( chip( 'Rock Bass' ), 'The species just given is a chip.' ).toBeVisible();
		} );

		await test.step( '"Same as previous" copies the species, gear and kept or released', async () => {
			// Emptied, the field takes the bait off as it's left.
			await bait.clear();
			await bait.blur();
			await press( sameAsPrevious );
			await expect( species ).toHaveValue( 'Rock Bass' );
			await expect( kept ).toHaveAttribute( 'aria-pressed', 'true' );
			await expect( bait, 'The bait taken off comes back.' ).toHaveValue( 'Sample Paddle Tail' );
			await expect( chip( 'Rock Bass' ) ).toHaveAttribute( 'aria-pressed', 'true' );
			await press( next );
			await expect( current ).toHaveText( /Fill in: catch 3 of 3/ );

			const [ first, second ] = await catchesOn( requestUtils, shortcutsSamples.day );
			expect( second.species ).toEqual( first.species );
			expect( second.kept_or_released ).toBe( 'kept' );
			expect( second.location_name ).toBe( 'Sample Jetty' );
			expect( second.combo ).toBe( first.combo );
			expect( second.rod, 'The combo\'s parts come with it.' ).toBe( first.rod );
			expect( first.leader, 'The leader was changed for the first catch.' ).toBe( first.main_line );
			expect( second.leader, 'It carried over to the next.' ).toBe( first.leader );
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
