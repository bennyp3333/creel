/**
 * Catches › Private map: every catch at its exact position, from the pins the screen holds
 * (Private_Map_Screen), which Leaflet.markercluster merges into numbered bubbles. Clicking a bubble
 * zooms into its pins, and fans them out where they can't be told apart. A pin's popup says which
 * catch it is and links to its edit screen. The map is drawn in the site's look (./map/look.js)
 * and fits every catch.
 *
 * License: GPL-2.0-or-later
 */
import { _n, sprintf } from '@wordpress/i18n';
import { MarkerClusterGroup } from 'leaflet.markercluster';
import 'leaflet.markercluster/dist/MarkerCluster.Default.css';
import { createMap, pinIcon, PIN_ZOOM, L } from './map/base-map';
import { catchEntry } from './map/popup';
import './private-map.css';

/**
 * A catch's pin, as the screen holds it.
 *
 * @typedef {Object} Pin
 * @property {number} latitude  Where the catch was made: its latitude,
 * @property {number} longitude and its longitude.
 * @property {string} title     The catch's title.
 * @property {string} date      When it was caught, as the site writes dates, or ''.
 * @property {string} location  Its location's name, or ''.
 * @property {string} cover     Its cover's small picture, or ''.
 * @property {string} state     How far from published it is, such as Draft, or '' once it is.
 * @property {string} link      Its edit screen, or '' if the user can't edit it.
 */

const element = document.querySelector( '.creel-private-map[data-creel-pins]' );

if ( element ) {
	/** @type {Pin[]} */
	const pins = JSON.parse( element.dataset.creelPins );
	const map = createMap( element, JSON.parse( element.dataset.creelLook ) );
	map.fitBounds(
		L.latLngBounds(
			pins.map( ( pin ) => [ pin.latitude, pin.longitude ] )
		),
		{ maxZoom: PIN_ZOOM, padding: [ 32, 32 ] }
	);

	const bubbles = new MarkerClusterGroup( {
		clusterLabel: ( bubble ) =>
			sprintf(
				/* translators: %d: how many catches a bubble on the map holds. */
				_n( '%d catch', '%d catches', bubble.getChildCount(), 'creel' ),
				bubble.getChildCount()
			),
		showCoverageOnHover: false,
		chunkedLoading: true,
	} );
	bubbles.addLayers(
		pins.map( ( pin ) =>
			L.marker( [ pin.latitude, pin.longitude ], {
				icon: pinIcon(),
				title: pin.title,
			} ).bindPopup( () => popup( pin ) )
		)
	);
	map.addLayer( bubbles );
}

/**
 * A pin's popup: its catch's cover, title, date, location and state, linking to its edit screen.
 *
 * @param {Pin} pin The pin.
 * @return {HTMLElement} The popup's content.
 */
function popup( pin ) {
	const content = document.createElement( 'div' );
	content.className = 'creel-map-popup';
	const list = document.createElement( 'ul' );
	list.append( catchEntry( pin, [ pin.date, pin.location, pin.state ] ) );
	content.append( list );

	return content;
}
