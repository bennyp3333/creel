/**
 * The map on a catch's own page (the Map block): its exact pin, or the cell it falls in, from the
 * data the page holds. The page never holds more than the catch's privacy level allows.
 *
 * License: GPL-2.0-or-later
 */
import { createMap, pinIcon, PIN_ZOOM, L } from './map/base-map';

for ( const element of document.querySelectorAll(
	'.creel-map[data-creel-map]'
) ) {
	const data = JSON.parse( element.dataset.creelMap );
	const map = createMap( element );

	if ( data.pin ) {
		const position = [ data.pin.latitude, data.pin.longitude ];
		L.marker( position, {
			icon: pinIcon(),
			interactive: false,
			keyboard: false,
		} ).addTo( map );
		map.setView( position, PIN_ZOOM );
	} else if ( data.cell ) {
		const cell = [
			[ data.cell.south, data.cell.west ],
			[ data.cell.north, data.cell.east ],
		];
		L.rectangle( cell, { interactive: false, weight: 2 } ).addTo( map );
		map.fitBounds( cell, { padding: [ 32, 32 ] } );
	}
}
