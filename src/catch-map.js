/**
 * The Map block's maps, from the data the page holds: on a catch's own page its exact pin or the
 * cell it falls in, and elsewhere overview maps of cells (./map/overview.js). The page never holds
 * more than the catches' privacy levels allow. A map of every catch has filters over its top-left
 * corner (src/catch-filters.js), which swap in new data and say so with a creel-map-data event.
 * Each map is drawn in the look the page gives it (./map/look.js), and an overview map's legend
 * opens from its (i) button (./map/legend.js).
 *
 * License: GPL-2.0-or-later
 */
import { createMap, pinIcon, PIN_ZOOM, L } from './map/base-map';
import { drawOverview } from './map/overview';
import { toggleLegendsOnPress } from './map/legend';

/**
 * How many zoom levels further out than its closest framing a catch's own map starts, so it shows
 * the land and water around the catch and not only the spot.
 */
const ROOM_AROUND = 2;

toggleLegendsOnPress();

for ( const element of document.querySelectorAll(
	'.creel-map[data-creel-map]'
) ) {
	const data = JSON.parse( element.dataset.creelMap );
	const look = JSON.parse( element.dataset.creelLook );
	if ( data.cells ) {
		const overview = drawOverview( element, data, {
			look,
			zoomAt: element.closest( '.has-filters' ) ? 'topright' : 'topleft',
		} );
		element.addEventListener( 'creel-map-data', () =>
			overview.show( JSON.parse( element.dataset.creelMap ) )
		);
		continue;
	}
	const map = createMap( element, look );

	if ( data.pin ) {
		const position = [ data.pin.latitude, data.pin.longitude ];
		L.marker( position, {
			icon: pinIcon(),
			interactive: false,
			keyboard: false,
		} ).addTo( map );
		map.setView( position, PIN_ZOOM - ROOM_AROUND );
	} else if ( data.cell ) {
		const cell = [
			[ data.cell.south, data.cell.west ],
			[ data.cell.north, data.cell.east ],
		];
		L.rectangle( cell, { interactive: false, weight: 2 } ).addTo( map );
		// The zoom that fits the square inside 32 pixels each side, then room around it.
		const bounds = L.latLngBounds( cell );
		map.setView(
			bounds.getCenter(),
			map.getBoundsZoom( bounds, false, L.point( 64, 64 ) ) - ROOM_AROUND
		);
	}
}
