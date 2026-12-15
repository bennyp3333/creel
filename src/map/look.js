/**
 * A map's look, as the page holds it (Map_Look::to_script()): its base map and the visitors'
 * switch to a second one, each with the CSS filter over it for its colours or Bolder blue water,
 * and USGS's rivers and lakes over them for Outlined water. Every base map shows its credit.
 *
 * License: GPL-2.0-or-later
 */
import { __ } from '@wordpress/i18n';
import L from 'leaflet';

/**
 * The SVG namespace, for the element holding Bolder blue's filters.
 */
const SVG = 'http://www.w3.org/2000/svg';

/**
 * A base map, as the look holds it.
 *
 * @typedef {Object} BaseMap
 * @property {string} id          Its ID, such as openstreetmap or custom.
 * @property {string} name        Its name.
 * @property {string} url         Its tiles' address, as Leaflet takes it.
 * @property {string} attribution The credit its provider requires, as HTML.
 * @property {number} maxZoom     The closest zoom its provider draws.
 * @property {string} servers     The letters {s} stands for, or '' for none.
 * @property {string} [filter]    The CSS filter over it, or '' for none.
 */

/**
 * A map's look.
 *
 * @typedef {Object} Look
 * @property {BaseMap}                                                  base         Its base map.
 * @property {BaseMap|null}                                             second       The visitors' switch's base map, or null.
 * @property {BaseMap|null}                                             outline      USGS's rivers and lakes, for Outlined water, or null.
 * @property {Object<string, string>}                                   waterFilters The Bolder blue filters its base maps name, as SVG, by ID.
 * @property {Array<[number, string]>}                                  shading      Its shading's stops, from the fewest catches to the most.
 * @property {number}                                                   strength     How strong its shading is, from 0.4 to 1.
 * @property {boolean}                                                  zoomButtons  Whether it has zoom buttons.
 * @property {boolean}                                                  wheelZoom    Whether the mouse wheel zooms it.
 * @property {boolean}                                                  fullScreen   Whether it has a full-screen button.
 * @property {{latitude: number, longitude: number, zoom: number}|null} view         The view it starts at,
 *                                                                                   or null to fit its catches.
 */

/**
 * Adds a look's base maps to a map: its base map, the visitors' switch to its second, if it has
 * one, and the outline of water over either.
 *
 * @param {L.Map} map  The map.
 * @param {Look}  look Its look.
 */
export function addBaseMaps( map, look ) {
	addWaterFilters( look.waterFilters );
	const base = baseLayer( look.base ).addTo( map );
	if ( look.second ) {
		L.control
			.layers( {
				[ nameOf( look.base ) ]: base,
				[ nameOf( look.second ) ]: baseLayer( look.second ),
			} )
			.addTo( map );
	}
	if ( look.outline ) {
		// Over whichever base map is shown.
		L.tileLayer( look.outline.url, tileOptions( look.outline, 2 ) ).addTo(
			map
		);
	}
}

/**
 * A base map as a layer, with its filter over it.
 *
 * @param {BaseMap} base The base map.
 * @return {L.TileLayer} The layer.
 */
function baseLayer( base ) {
	const layer = L.tileLayer( base.url, tileOptions( base, 1 ) );
	// Leaflet makes the layer's element afresh each time it's added, as the switch does.
	layer.on( 'add', () => {
		layer.getContainer().style.filter = base.filter ?? '';
	} );

	return layer;
}

/**
 * A base map's options for Leaflet: its credit, its servers, and the closest zoom it draws, past
 * which its tiles are stretched. Tiles ask with the page's address, as OpenStreetMap requires.
 *
 * @param {BaseMap} base   The base map.
 * @param {number}  zIndex Its place in the stack of tile layers.
 * @return {Object} The options.
 */
function tileOptions( base, zIndex ) {
	return {
		attribution: base.attribution,
		maxNativeZoom: base.maxZoom,
		maxZoom: Math.max( 19, base.maxZoom ),
		subdomains: base.servers || 'abc',
		referrerPolicy: 'strict-origin-when-cross-origin',
		zIndex,
	};
}

/**
 * A base map's name in the visitors' switch.
 *
 * @param {BaseMap} base The base map.
 * @return {string} Its name.
 */
function nameOf( base ) {
	return 'custom' === base.id ? __( 'Custom map', 'creel' ) : base.name;
}

/**
 * Puts Bolder blue's filters in the page, once each, in a hidden SVG that CSS's url() finds.
 *
 * @param {Object<string, string>} filters The filters, as SVG, by ID.
 */
export function addWaterFilters( filters ) {
	let defs = document.getElementById( 'creel-map-filters' )?.firstChild;
	if ( ! defs ) {
		const svg = document.createElementNS( SVG, 'svg' );
		svg.id = 'creel-map-filters';
		svg.setAttribute( 'width', '0' );
		svg.setAttribute( 'height', '0' );
		svg.setAttribute( 'aria-hidden', 'true' );
		svg.setAttribute( 'focusable', 'false' );
		svg.style.position = 'absolute';
		defs = document.createElementNS( SVG, 'defs' );
		svg.append( defs );
		document.body.append( svg );
	}
	for ( const [ id, filter ] of Object.entries( filters ) ) {
		if ( ! document.getElementById( id ) ) {
			defs.insertAdjacentHTML( 'beforeend', filter );
		}
	}
}
