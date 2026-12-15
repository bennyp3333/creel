/**
 * Screenshots of the map looks, on a PC: Bolder blue on each base map that offers it, USGS's
 * rivers and lakes outlined over its imagery, Bolder blue on a grey map, and shading in a colour
 * of the angler's own. The sample journal's page of map looks draws each over the same made-up
 * catches in Gilbert Bay of the Great Salt Lake, at a view whose four tiles of each base map
 * tests/browser/tiles/ holds, so the screenshots never depend on a tile server.
 *
 * The screenshots sit in map-look.spec.js-snapshots/. When a change to the looks is meant, run
 * the "Update screenshots" workflow in GitHub Actions on its branch: it saves the new ones there.
 *
 * License: GPL-2.0-or-later
 */
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { test, expect, BLANK_TILE, TILE_SERVERS } from './fixtures';

// The folder of saved tiles, a folder for each base map: <map>/<zoom>/<column>/<row>.png or .jpg.
const TILES = path.join( __dirname, 'tiles' );

// The USGS's map services, by the folder that holds their tiles.
const USGS_SERVICES = {
	USGSTopo: 'usgs-topo',
	USGSImageryOnly: 'usgs-imagery',
	USGSHydroCached: 'usgs-hydro',
};

// The screenshot: the middle of a map, where its four saved tiles meet.
const SIZE = 512;

/**
 * Where a tile's address says its saved copy is.
 *
 * @param {URL} address The tile's address.
 * @return {string|null} The saved copy's folder, zoom, column and row, or null for another tile.
 */
function savedTile( address ) {
	let match = address.pathname.match( /^\/(\d+)\/(\d+)\/(\d+)\.png$/ );
	if ( match && address.hostname === 'tile.openstreetmap.org' ) {
		return path.join( 'openstreetmap', match[ 1 ], match[ 2 ], match[ 3 ] );
	}
	if ( match && address.hostname.endsWith( '.tile.opentopomap.org' ) ) {
		return path.join( 'opentopomap', match[ 1 ], match[ 2 ], match[ 3 ] );
	}
	match = address.pathname.match(
		/\/services\/(\w+)\/MapServer\/tile\/(\d+)\/(\d+)\/(\d+)$/,
	);
	if ( match && USGS_SERVICES[ match[ 1 ] ] ) {
		// The USGS's address gives the row before the column.
		return path.join(
			USGS_SERVICES[ match[ 1 ] ],
			match[ 2 ],
			match[ 4 ],
			match[ 3 ],
		);
	}
	return null;
}

/**
 * Answers a tile's request with its saved copy, or with a blank tile when there's none.
 *
 * @param {import('@playwright/test').Route} route The tile's request.
 */
async function fulfillTile( route ) {
	const tile = savedTile( new URL( route.request().url() ) );
	for ( const [ extension, contentType ] of [
		[ '.png', 'image/png' ],
		[ '.jpg', 'image/jpeg' ],
	] ) {
		try {
			const body = await readFile( path.join( TILES, tile + extension ) );
			await route.fulfill( { contentType, body } );
			return;
		} catch {
			// Not saved as this kind of file, or not at all.
		}
	}
	await route.fulfill( { contentType: 'image/png', body: BLANK_TILE } );
}

test( 'each map look draws its base map, water and shading as before @pc', async ( {
	page,
	journal,
} ) => {
	test.setTimeout( 120000 );
	for ( const tiles of TILE_SERVERS ) {
		await page.route( tiles, fulfillTile );
	}
	await page.goto( journal.looks.url );
	// The credits, buttons and legend are the site's text, not the look.
	await page.addStyleTag( {
		content:
			'.leaflet-control-container, .creel-map-legend { visibility: hidden; }',
	} );

	const maps = page.locator( '.wp-block-creel-map .creel-map' );
	await expect( maps ).toHaveCount( journal.looks.maps.length );

	for ( const [ index, look ] of journal.looks.maps.entries() ) {
		await test.step( look, async () => {
			const map = maps.nth( index );
			await map.scrollIntoViewIfNeeded();
			await expect( map ).toHaveClass( /leaflet-container/ );
			await expect(
				map.locator( 'img.leaflet-tile-loaded' ).first(),
			).toBeAttached();
			await expect(
				map.locator( 'img.leaflet-tile:not(.leaflet-tile-loaded)' ),
			).toHaveCount( 0 );
			await expect(
				map.locator( 'path.leaflet-interactive' ).first(),
			).toBeAttached();

			const box = await map.boundingBox();
			const width = Math.min( SIZE, Math.floor( box.width ) );
			await expect.soft( page ).toHaveScreenshot( `${ look }.png`, {
				clip: {
					x: Math.round( box.x + ( ( box.width - width ) / 2 ) ),
					y: Math.round( box.y ),
					width,
					height: Math.min( SIZE, Math.floor( box.height ) ),
				},
				maxDiffPixelRatio: 0.01,
			} );
		} );
	}
} );
