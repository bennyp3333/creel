/**
 * The Map page and overview maps, as a visitor sees them at a PC's size and a phone's: soft
 * shading of the squares catches fall in, never their exact spots, a legend, zooming that stops
 * at level 15, and a square's popup that opens its newest catches.
 *
 * License: GPL-2.0-or-later
 */
import { test, expect } from './fixtures';

test.describe( 'The Map page', () => {
	test( 'fills the screen with shading and a legend, and stops zooming in at level 15', async ( {
		page,
		journal,
		press,
	} ) => {
		await page.goto( journal.map.url );
		const map = page.locator( '.wp-block-creel-map .creel-map' );

		await expect( map ).toHaveClass( /leaflet-container/ );
		await expect( map.locator( 'canvas.leaflet-heatmap-layer' ) ).toBeAttached();
		await expect(
			map.locator( 'path.leaflet-interactive' ).first(),
		).toBeAttached();
		await expect( page.locator( '.creel-map-legend' ) ).toHaveText(
			'Fewer More · Each square is about 1 km. Catches are never shown at their exact spot.',
		);
		expect( ( await map.boundingBox() ).height ).toBe(
			page.viewportSize().height,
		);

		// Zoom in until the button turns off: the map starts at level 13 at most.
		const zoomIn = map.getByRole( 'button', { name: 'Zoom in' } );
		await expect( async () => {
			await press( zoomIn );
			await expect( zoomIn ).toHaveAttribute( 'aria-disabled', 'true', {
				timeout: 1000,
			} );
		} ).toPass( { timeout: 30000 } );
		await expect(
			map.locator( 'img.leaflet-tile[src*="/15/"]' ).first(),
		).toBeAttached();
		await expect( map.locator( 'img.leaflet-tile[src*="/16/"]' ) ).toHaveCount(
			0,
		);
	} );

	test( 'a square shows how many catches it holds, and its popup opens the newest', async ( {
		page,
		journal,
		press,
	} ) => {
		const { oneSquare, count, newest } = journal.map;
		await page.goto( oneSquare );
		const square = page.locator( '.creel-map path.leaflet-interactive' );
		await expect( square ).toHaveCount( 1 );

		await square.hover();
		await expect( page.locator( '.leaflet-tooltip' ) ).toHaveText(
			`${ count } catches`,
		);

		await press( square );
		const popup = page.locator( '.creel-map-popup' );
		await expect( popup.locator( '.creel-map-popup-count' ) ).toHaveText(
			`${ count } catches in this square`,
		);
		await expect( popup.locator( 'li strong' ) ).toHaveText(
			newest.map( ( { title } ) => title ),
		);
		await expect( popup.locator( 'li img' ) ).toHaveCount( 4 );
		await expect( popup.locator( '.creel-map-popup-more' ) ).toHaveText(
			`and ${ count - newest.length } more`,
		);

		await press( popup.getByRole( 'link' ).first() );
		await expect( page ).toHaveURL( newest[ 0 ].url );
	} );
} );
