/**
 * The pin map in a catch's Where box, on its edit screen. Clicking the map places the pin, dragging
 * moves it, and Remove pin takes it off. The pin and the Latitude and Longitude fields follow each
 * other; the fields are what the form sends. A pin moved on the map tells the location field
 * (location-picker.js) with a creel-pin-moved event on the Latitude field.
 *
 * License: GPL-2.0-or-later
 */
import { createMap, pinIcon, PIN_ZOOM, L } from './map/base-map';

/**
 * The view of a catch with no pin yet: the whole world.
 */
const WORLD = { center: [ 20, 0 ], zoom: 2 };

const element = document.getElementById( 'creel-position-map' );
const latitude = document.getElementById( 'creel-latitude' );
const longitude = document.getElementById( 'creel-longitude' );

if ( element && latitude && longitude ) {
	const map = createMap( element, JSON.parse( element.dataset.creelLook ) );
	let pin = null;

	/**
	 * The position the fields hold.
	 *
	 * @return {L.LatLng|null} The position, or null if the fields don't hold one.
	 */
	const typed = () => {
		const lat = Number( latitude.value );
		const lng = Number( longitude.value );

		return '' !== latitude.value.trim() &&
			'' !== longitude.value.trim() &&
			Math.abs( lat ) <= 90 &&
			Math.abs( lng ) <= 180
			? L.latLng( lat, lng )
			: null;
	};

	/**
	 * Writes a position into the fields, to 7 decimals (about a centimetre), or empties them.
	 *
	 * @param {L.LatLng|null} position The position, or null for none.
	 */
	const write = ( position ) => {
		latitude.value = position
			? String( Number( position.lat.toFixed( 7 ) ) )
			: '';
		longitude.value = position
			? String( Number( position.lng.toFixed( 7 ) ) )
			: '';
		latitude.dispatchEvent(
			new Event( 'creel-pin-moved', { bubbles: true } )
		);
	};

	/**
	 * Puts the pin at a position, or takes it off.
	 *
	 * @param {L.LatLng|null} position The position, or null for none.
	 */
	const place = ( position ) => {
		if ( ! position ) {
			pin?.remove();
			pin = null;
		} else if ( pin ) {
			pin.setLatLng( position );
		} else {
			pin = L.marker( position, {
				icon: pinIcon(),
				draggable: true,
				keyboard: false,
			} ).addTo( map );
			pin.on( 'dragend', () => write( pin.getLatLng().wrap() ) );
		}
	};

	const start = typed();
	place( start );
	if ( start ) {
		map.setView( start, PIN_ZOOM );
	} else {
		map.setView( WORLD.center, WORLD.zoom );
	}

	map.on( 'click', ( event ) => {
		const position = event.latlng.wrap();
		place( position );
		write( position );
	} );

	for ( const field of [ latitude, longitude ] ) {
		field.addEventListener( 'change', () => {
			const position = typed();
			place( position );
			if ( position ) {
				map.panTo( position );
			}
		} );
	}

	document
		.getElementById( 'creel-position-clear' )
		?.addEventListener( 'click', () => {
			write( null );
			place( null );
		} );
}
