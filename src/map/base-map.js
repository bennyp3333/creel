/**
 * creel's shared map code: every creel map starts here, on Leaflet with creel's base map and pin.
 *
 * The base map is OpenStreetMap until Settings › creel › Maps lets the angler choose another.
 *
 * License: GPL-2.0-or-later
 */
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import './map.css';

/**
 * How close a catch's exact pin is shown: near enough to see the bank.
 */
export const PIN_ZOOM = 15;

/**
 * The base map: OpenStreetMap's standard tiles, with the credit they require.
 */
const BASE_MAP = {
	url: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
	attribution:
		'&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
	maxZoom: 19,
};

/**
 * Makes a map in an element, on the base map. The mouse wheel scrolls the page, not the map.
 *
 * @param {HTMLElement} element The element the map fills.
 * @return {L.Map} The map. It still needs a view.
 */
export function createMap( element ) {
	const map = L.map( element, { scrollWheelZoom: false } );
	L.tileLayer( BASE_MAP.url, {
		attribution: BASE_MAP.attribution,
		maxZoom: BASE_MAP.maxZoom,
	} ).addTo( map );

	// Leaflet measures its element once. Boxes that open, close or change width need it to measure again.
	new window.ResizeObserver( () => map.invalidateSize() ).observe( element );

	return map;
}

/**
 * creel's pin, drawn without image files.
 *
 * @return {L.DivIcon} The pin, with its point at the position.
 */
export function pinIcon() {
	return L.divIcon( {
		className: 'creel-map-pin',
		html: '<svg viewBox="0 0 24 36" width="24" height="36" aria-hidden="true" focusable="false"><path d="M12 0C5.4 0 0 5.4 0 12c0 9 12 24 12 24s12-15 12-24C24 5.4 18.6 0 12 0z"/><circle cx="12" cy="12" r="4.5"/></svg>',
		iconSize: [ 24, 36 ],
		iconAnchor: [ 12, 36 ],
	} );
}

export { L };
