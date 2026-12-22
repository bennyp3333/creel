/**
 * The photo viewer: full screen, each photo or video whole, one at a time, in a sideways scroller
 * that snaps to each, so a finger swipes through them natively. On a computer, its arrows and the
 * ← → keys step through them. × or Esc closes it, back at the same place on the page, with the
 * focus back on what opened it.
 *
 * The page prints the viewer closed, with every word it shows (Photos_Html::viewer()). Each photo
 * or video is copied in as it opens, a photo picking the size that fits the whole screen. A video
 * plays where it sits, with the browser's controls, and nothing of it downloads until play is
 * pressed; one the browser can't play shows its poster saying so (see cant-play.js).
 *
 * License: GPL-2.0-or-later
 */
import { watchVideo } from './cant-play';
import { countOf, keyStep, shownAt, stepFrom } from './steps';

/**
 * The open viewer and its parts, what opened it, and which of its photos or videos shows; or null
 * when none is open. One viewer opens at a time, as it covers the page.
 *
 * @type {{dialog: HTMLDialogElement, opener: HTMLElement, shown: number, track: HTMLElement, count: HTMLElement, close: HTMLButtonElement, previous: HTMLButtonElement, next: HTMLButtonElement}|null}
 */
let viewing = null;

/**
 * The viewers whose buttons and scroller are already wired.
 *
 * @type {WeakSet<HTMLDialogElement>}
 */
const wired = new WeakSet();

/**
 * How a step scrolls: smoothly, unless the visitor asks for less motion.
 *
 * @return {string} The behaviour: instant or smooth.
 */
const behaviour = () =>
	window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches
		? 'instant'
		: 'smooth';

/**
 * A viewer's parts.
 *
 * @param {HTMLDialogElement} dialog The viewer.
 */
function partsOf( dialog ) {
	return {
		track: dialog.querySelector( '.creel-viewer-track' ),
		count: dialog.querySelector( '.creel-viewer-count' ),
		close: dialog.querySelector( '.creel-viewer-close' ),
		previous: dialog.querySelector( '.creel-viewer-previous' ),
		next: dialog.querySelector( '.creel-viewer-next' ),
	};
}

/**
 * A photo or video copied into a slide of the viewer, with the link to its catch under it if the
 * page gave it one (Story_Html), such as "Smallmouth Bass · 17.25 in →".
 *
 * @param {HTMLImageElement|HTMLVideoElement} media   The photo or video on the page.
 * @param {boolean}                           loadNow Whether it shows now or next, so a photo loads now.
 * @return {HTMLElement} The slide.
 */
function slideOf( media, loadNow ) {
	const copy = media.cloneNode( true );
	if ( copy instanceof window.HTMLImageElement ) {
		copy.sizes = '100vw';
		copy.loading = loadNow ? 'eager' : 'lazy';
		copy.removeAttribute( 'fetchpriority' );
	} else {
		// A story's video has an id, which stays the page's own.
		copy.removeAttribute( 'id' );
	}
	const slide = document.createElement( 'div' );
	slide.className = 'creel-viewer-slide';
	slide.append( copy );
	if ( copy instanceof window.HTMLVideoElement ) {
		watchVideo( copy );
	}

	const { creelCatchLink: link, creelCatchText: text } = media.dataset;
	if ( link ) {
		const toCatch = document.createElement( 'a' );
		toCatch.className = 'creel-viewer-catch';
		toCatch.href = link;
		toCatch.textContent = text;
		slide.append( toCatch );
	}

	return slide;
}

/**
 * Follows the open viewer's scroller to the photo or video it has come to: its count, the arrows
 * it may take, and its neighbours' photos loading. A video left behind pauses.
 */
function followScroll() {
	const { track, count, close, previous, next } = viewing;
	const slides = [ ...track.children ];
	const shown = shownAt( track.scrollLeft, track.clientWidth, slides.length );
	if ( shown === viewing.shown ) {
		return;
	}
	viewing.shown = shown;

	count.textContent = countOf( shown, slides.length );
	const focused = [ previous, next ].find(
		( arrow ) => arrow === arrow.ownerDocument.activeElement
	);
	previous.disabled = shown === 0;
	next.disabled = shown === slides.length - 1;
	// An arrow that's gone at either end hands the keyboard on.
	if ( focused?.disabled ) {
		close.focus( { preventScroll: true } );
	}
	slides.forEach( ( slide, at ) => {
		if ( at !== shown ) {
			slide.querySelector( 'video' )?.pause();
		}
		const photo = slide.querySelector( 'img' );
		if ( photo && Math.abs( at - shown ) <= 1 ) {
			photo.loading = 'eager';
		}
	} );
}

/**
 * Steps the open viewer to the next or the previous photo or video.
 *
 * @param {number} step 1 for the next, -1 for the previous.
 */
function go( step ) {
	const { track } = viewing;
	const to = stepFrom( viewing.shown, step, track.children.length );
	track.scrollTo( { left: to * track.clientWidth, behavior: behaviour() } );
}

/**
 * Wires a viewer's scroller and buttons, once.
 *
 * @param {HTMLDialogElement} dialog The viewer.
 */
function wire( dialog ) {
	if ( wired.has( dialog ) ) {
		return;
	}
	wired.add( dialog );
	const { track, close, previous, next } = partsOf( dialog );

	track.addEventListener( 'scroll', () => viewing && followScroll(), {
		passive: true,
	} );
	previous.addEventListener( 'click', () => go( -1 ) );
	next.addEventListener( 'click', () => go( 1 ) );
	close.addEventListener( 'click', () => dialog.close() );
	// However it closes: ×, Esc, or the browser's own back gesture.
	dialog.addEventListener( 'close', () => {
		track.querySelectorAll( 'video' ).forEach( ( video ) => video.pause() );
		track.replaceChildren();
		const { opener } = viewing ?? {};
		viewing = null;
		opener?.focus( { preventScroll: true } );
	} );
}

document.addEventListener( 'keydown', ( event ) => {
	const step = keyStep( event.key );
	if (
		! viewing ||
		! step ||
		event.altKey ||
		event.ctrlKey ||
		event.metaKey ||
		// A video's own keys seek it.
		( event.target instanceof window.Element &&
			event.target.closest( 'video' ) )
	) {
		return;
	}
	event.preventDefault();
	go( step );
} );

/**
 * Opens a viewer on photos and videos.
 *
 * @param {HTMLDialogElement}                        dialog The viewer, closed.
 * @param {Array<HTMLImageElement|HTMLVideoElement>} media  The photos and videos, in the page's order.
 * @param {number}                                   index  Which to show first, from 0.
 * @param {HTMLElement}                              opener What opened it, which the focus goes back to.
 */
export function openViewer( dialog, media, index, opener ) {
	wire( dialog );
	viewing = { dialog, opener, shown: -1, ...partsOf( dialog ) };
	const { track } = viewing;
	track.replaceChildren(
		...media.map( ( element, at ) =>
			slideOf( element, Math.abs( at - index ) <= 1 )
		)
	);
	dialog.showModal();
	track.scrollTo( { left: index * track.clientWidth, behavior: 'instant' } );
	followScroll();
}
