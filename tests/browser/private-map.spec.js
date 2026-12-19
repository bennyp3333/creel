/**
 * Catches › Private map, as the angler opens it on a PC and a phone: every catch at its exact
 * position, its pins merged into numbered bubbles. Opening bubbles reaches a pin, whose popup names
 * its catch and opens its edit screen. The sample journal's six map trout share one position, so a
 * bubble always holds pins that can't be split apart, which it fans out once the map can zoom no
 * closer.
 *
 * License: GPL-2.0-or-later
 */
import { test, expect } from './fixtures';

// Signed in as the site's admin, with the sign-in tests/browser/global-setup.js saved.
test.use( { storageState: process.env.STORAGE_STATE_PATH } );

/**
 * The first of some markers that sits wholly inside the map, where it can be pressed.
 *
 * @param {import('@playwright/test').Locator} map     The map.
 * @param {import('@playwright/test').Locator} markers Its bubbles or pins.
 * @return {Promise<import('@playwright/test').Locator|null>} The marker, or null for none.
 */
async function firstInView( map, markers ) {
	const frame = await map.boundingBox();
	for ( const marker of await markers.all() ) {
		const box = await marker.boundingBox();
		if (
			box &&
			box.x >= frame.x &&
			box.y >= frame.y &&
			box.x + box.width <= frame.x + frame.width &&
			box.y + box.height <= frame.y + frame.height
		) {
			return marker;
		}
	}

	return null;
}

test.describe( 'The private map', () => {
	test( "merges pins into numbered bubbles, and a pin's popup opens its catch's edit screen", async ( {
		page,
		admin,
		press,
	} ) => {
		await admin.visitAdminPage(
			'edit.php',
			'post_type=creel_catch&page=creel-private-map',
		);
		const map = page.locator( '.creel-private-map' );
		const bubbles = map.getByRole( 'button', { name: /^\d+ catches?$/ } );
		const pins = map.locator( '.creel-map-pin' );

		await expect( map ).toHaveClass( /leaflet-container/ );
		await expect( bubbles.first() ).toHaveText( /^\d+$/ );

		// Open bubbles until a pin shows: each zooms into its pins, or fans out those at one position.
		let pin = null;
		await expect( async () => {
			pin = await firstInView( map, pins );
			if ( ! pin ) {
				const bubble = await firstInView( map, bubbles );
				if ( bubble ) {
					await press( bubble );
				}
				pin = await firstInView( map, pins );
			}
			expect( pin ).not.toBeNull();
		} ).toPass( { timeout: 30000 } );

		await press( pin );
		const popup = page.locator( '.leaflet-popup .creel-map-popup' );
		const link = popup.getByRole( 'link' );
		await expect( link ).toHaveAttribute(
			'href',
			/\/wp-admin\/post\.php\?post=\d+&action=edit$/,
		);
		await expect( popup.locator( 'strong' ) ).toHaveText(
			await pin.getAttribute( 'title' ),
		);
		const editScreen = await link.getAttribute( 'href' );

		await press( link );
		await expect( page ).toHaveURL( editScreen );
		await expect(
			page.locator( '.creel-catch-editor .creel-editor-bar' ),
		).toContainText( 'Edit Catch' );
	} );
} );
