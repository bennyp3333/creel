/**
 * creel's shared map code: every creel map starts here, on Leaflet with creel's pin, in the look
 * the page gives it (./look.js): Settings › creel › Maps, with its Map block's choices over them.
 *
 * License: GPL-2.0-or-later
 */
import { __ } from '@wordpress/i18n';
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { addBaseMaps } from './look';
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
 * Makes a map in an element, in its look: its base maps, and its zoom buttons and full-screen
 * button if it has them. Fingers move it only two at a time, and unless its look says the mouse
 * wheel zooms it, or it's full screen, the wheel scrolls the page and zooms it only with Ctrl held.
 *
 * @param {HTMLElement}           element          The element the map fills.
 * @param {import('./look').Look} look             The map's look.
 * @param {Object}                [options]        Leaflet's map options, such as maxZoom.
 * @param {string}                [options.zoomAt] The corner of its buttons, as Leaflet names
 *                                                 it, such as topright, out of the way of
 *                                                 filters at the top left.
 * @return {L.Map} The map. It still needs a view.
 */
export function createMap(
	element,
	look,
	{ zoomAt = 'topleft', ...options } = {}
) {
	const map = L.map( element, { ...options, zoomControl: false } );
	addBaseMaps( map, look );
	if ( look.zoomButtons ) {
		L.control.zoom( { position: zoomAt } ).addTo( map );
	}
	if ( look.fullScreen ) {
		new FullScreenButton( { position: zoomAt } ).addTo( map );
	}
	const frame = frameOf( element );
	letPageScroll( element, () => look.wheelZoom || isFullScreen( frame ) );

	// Leaflet measures its element once. Boxes that open, close or change width need it to measure
	// again, until the map is removed: a removed map can't measure, and throws.
	const resized = new window.ResizeObserver( () => map.invalidateSize() );
	resized.observe( element );
	map.on( 'unload', () => resized.disconnect() );

	return map;
}

/**
 * Keeps a map from catching the page's scrolling as a reader scrolls past it. Unless the map
 * zooms with the mouse wheel, the wheel zooms it only while Ctrl (⌘ on a Mac) is held, as a
 * trackpad pinch does. Fingers move and pinch it only two at a time. A plain scroll or a
 * one-finger swipe goes on scrolling the page, and shows a hint over the map saying what to do
 * instead. A tap still taps the map, and a pin that can be moved still follows one finger.
 *
 * Plain scrolls and one-finger touches are caught on their way down to the map's layers, so
 * Leaflet never sees them.
 *
 * @param {HTMLElement}   element       The map's element.
 * @param {() => boolean} wheelZoomsNow Whether the mouse wheel zooms the map now.
 */
function letPageScroll( element, wheelZoomsNow ) {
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
			if ( wheelZoomsNow() || event.ctrlKey || event.metaKey ) {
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
 * What a map's full-screen button shows full screen: its frame, with its legend and filters, or,
 * with none, the map alone.
 *
 * @param {HTMLElement} element The map's element.
 * @return {HTMLElement} Its frame, or the map's element.
 */
function frameOf( element ) {
	return element.closest( '.creel-map-frame' ) ?? element;
}

/**
 * Whether a map's frame is full screen: by the browser, or filling the window instead.
 *
 * @param {HTMLElement} frame The map's frame (frameOf()).
 * @return {boolean} Whether it's full screen.
 */
function isFullScreen( frame ) {
	return (
		document.fullscreenElement === frame ||
		frame.classList.contains( 'is-expanded' )
	);
}

/**
 * A button that shows a map full screen, with its legend and filters, and back. Where a browser
 * can't show part of a page full screen, as an iPhone's can't, the map fills the window instead.
 */
const FullScreenButton = L.Control.extend( {
	onAdd( map ) {
		const frame = frameOf( map.getContainer() );
		const bar = L.DomUtil.create(
			'div',
			'leaflet-bar creel-map-full-screen'
		);
		const button = L.DomUtil.create( 'a', '', bar );
		button.href = '#';
		button.setAttribute( 'role', 'button' );
		button.innerHTML =
			'<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><path d="M4 9V4h5M15 4h5v5M20 15v5h-5M9 20H4v-5" fill="none" stroke="currentColor" stroke-width="2"/></svg>';

		const label = () => {
			const full = isFullScreen( frame );
			button.title = full
				? __( 'Exit full screen', 'creel' )
				: __( 'Full screen', 'creel' );
			button.setAttribute( 'aria-label', button.title );
			button.setAttribute( 'aria-pressed', String( full ) );
		};
		const expand = ( on ) => {
			frame.classList.toggle( 'is-expanded', on );
			document.documentElement.classList.toggle(
				'creel-has-map-expanded',
				on
			);
			label();
		};

		L.DomEvent.disableClickPropagation( bar );
		L.DomEvent.on( button, 'click', ( event ) => {
			L.DomEvent.preventDefault( event );
			if ( document.fullscreenElement === frame ) {
				document.exitFullscreen();
			} else if ( frame.classList.contains( 'is-expanded' ) ) {
				expand( false );
			} else if ( frame.requestFullscreen ) {
				frame.requestFullscreen().catch( () => expand( true ) );
			} else {
				expand( true );
			}
		} );
		document.addEventListener( 'fullscreenchange', label );
		frame.addEventListener( 'keydown', ( event ) => {
			if (
				'Escape' === event.key &&
				frame.classList.contains( 'is-expanded' )
			) {
				expand( false );
				button.focus();
			}
		} );
		label();

		return bar;
	},
} );

/**
 * creel's pin, drawn without image files.
 *
 * @return {L.DivIcon} The pin, with its point at the position, and any popup over its head.
 */
export function pinIcon() {
	return L.divIcon( {
		className: 'creel-map-pin',
		html: '<svg viewBox="0 0 24 36" width="24" height="36" aria-hidden="true" focusable="false"><path d="M12 0C5.4 0 0 5.4 0 12c0 9 12 24 12 24s12-15 12-24C24 5.4 18.6 0 12 0z"/><circle cx="12" cy="12" r="4.5"/></svg>',
		iconSize: [ 24, 36 ],
		iconAnchor: [ 12, 36 ],
		popupAnchor: [ 0, -34 ],
	} );
}

export { L };
