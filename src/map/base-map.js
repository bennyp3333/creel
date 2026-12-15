/**
 * creel's shared map code: every creel map starts here, on Leaflet with creel's base map and pin.
 *
 * The base map is OpenStreetMap until Settings › creel › Maps lets the angler choose another.
 *
 * License: GPL-2.0-or-later
 */
import { __ } from '@wordpress/i18n';
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import './map.css';

/**
 * How close a catch's exact pin is shown: near enough to see the bank.
 */
export const PIN_ZOOM = 15;

/**
 * How long a hint stays up after the last plain scroll or one-finger swipe over a map, in milliseconds.
 */
const HINT_TIME = 1500;

/**
 * How far one finger moves before it's a swipe and not a tap, in pixels.
 */
const SWIPE = 10;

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
 * Makes a map in an element, on the base map. It never catches the page's scrolling: the mouse
 * wheel zooms it only with Ctrl held, and fingers move it only two at a time.
 *
 * @param {HTMLElement} element   The element the map fills.
 * @param {Object}      [options] Leaflet's map options, such as maxZoom.
 * @return {L.Map} The map. It still needs a view.
 */
export function createMap( element, options = {} ) {
	const map = L.map( element, options );
	L.tileLayer( BASE_MAP.url, {
		attribution: BASE_MAP.attribution,
		maxZoom: BASE_MAP.maxZoom,
	} ).addTo( map );
	letPageScroll( element );

	// Leaflet measures its element once. Boxes that open, close or change width need it to measure again.
	new window.ResizeObserver( () => map.invalidateSize() ).observe( element );

	return map;
}

/**
 * Keeps a map from catching the page's scrolling as a reader scrolls past it. The mouse wheel
 * zooms the map only while Ctrl (⌘ on a Mac) is held, as a trackpad pinch does, and fingers
 * move and pinch it only two at a time. A plain scroll or a one-finger swipe goes on scrolling
 * the page, and shows a hint over the map saying what to do instead. A tap still taps the map,
 * and a pin that can be moved still follows one finger.
 *
 * Plain scrolls and one-finger touches are caught on their way down to the map's layers, so
 * Leaflet never sees them.
 *
 * @param {HTMLElement} element The map's element.
 */
function letPageScroll( element ) {
	const hint = L.DomUtil.create( 'div', 'creel-map-hint', element );
	hint.setAttribute( 'aria-hidden', 'true' );
	let hide;

	const show = ( text ) => {
		window.clearTimeout( hide );
		hint.textContent = text;
		hint.classList.add( 'is-shown' );
		hide = window.setTimeout(
			() => hint.classList.remove( 'is-shown' ),
			HINT_TIME
		);
	};
	const clear = () => {
		window.clearTimeout( hide );
		hint.classList.remove( 'is-shown' );
	};

	element.addEventListener(
		'wheel',
		( event ) => {
			if ( event.ctrlKey || event.metaKey ) {
				clear();
				return;
			}
			event.stopImmediatePropagation();
			show( zoomHint() );
		},
		{ capture: true, passive: true }
	);

	// Leaflet's style takes every touch on a map for the map; one finger is the page's again.
	element.style.touchAction = 'pan-x pan-y';
	let pageFinger = null;
	element.addEventListener(
		'touchstart',
		( event ) => {
			const [ touch ] = event.touches;
			pageFinger =
				1 === event.touches.length &&
				! event.target.closest( '.leaflet-marker-draggable' )
					? { x: touch.clientX, y: touch.clientY }
					: null;
			if ( pageFinger ) {
				event.stopImmediatePropagation();
			} else {
				clear();
			}
		},
		{ capture: true, passive: true }
	);
	element.addEventListener(
		'touchmove',
		( event ) => {
			const [ touch ] = event.touches;
			if (
				pageFinger &&
				Math.hypot(
					touch.clientX - pageFinger.x,
					touch.clientY - pageFinger.y
				) > SWIPE
			) {
				show( __( 'Use two fingers to move the map', 'creel' ) );
			}
		},
		{ capture: true, passive: true }
	);
}

/**
 * The mouse wheel's hint, naming the key to hold: ⌘ on a Mac, iPhone or iPad, and Ctrl elsewhere.
 *
 * @return {string} The hint, translated.
 */
function zoomHint() {
	const platform =
		window.navigator.userAgentData?.platform ?? window.navigator.platform;
	if ( /^(mac|iphone|ipad|ipod)/i.test( platform ) ) {
		return __( 'Hold ⌘ and scroll to zoom the map', 'creel' );
	}

	/* translators: Ctrl is the Control key. Use the name printed on keyboards in your language. */
	return __( 'Hold Ctrl and scroll to zoom the map', 'creel' );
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
