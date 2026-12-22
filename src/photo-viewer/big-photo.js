/**
 * The big photo: a frame showing one photo or video at a time, in a sideways scroller that snaps
 * to each, so a finger swipes and a trackpad scrolls through them natively. Its edges, buttons over
 * its left and right quarters, step back and on, as do ← and → while it, an edge or a square of the
 * strip under it has focus, and a square shows its own. It stops at the ends. Its middle stays the
 * photo viewer's opener, as does a "+N" square (see photo-viewer.js). The edges sit in the
 * scroller, held in place as it scrolls, so a trackpad's sideways scroll over them still slides it.
 *
 * The page prints every photo and video in the frame, all but the cover hidden, its edges hidden,
 * and its count and strip at the cover (Photos_Html). The strip's "+N" squares are printed for
 * both its cut-offs, and the block's style.css shows the one that applies: past it, the "+N"
 * square is current for every photo after its own. Without this script, the cover stays.
 *
 * On a computer, the edges' arrows show while the pointer is over the frame or it has keyboard
 * focus. While a video plays they fade with the count, as its own controls do, and come back when
 * the pointer moves over it or it's paused: the frame says so with three classes, for the block's
 * style.css. A video stepped away from pauses.
 *
 * License: GPL-2.0-or-later
 */
import { scrollBehaviour } from './motion';
import {
	countOf,
	edgesAt,
	isCurrentSquare,
	keyStep,
	shownAt,
	stepFrom,
} from './steps';

/**
 * The frame's class while it shows a video, whose play bar its edges stop above.
 */
const ON_VIDEO_CLASS = 'creel-on-video';

/**
 * The frame's class while a video in it plays.
 */
const PLAYING_CLASS = 'creel-playing';

/**
 * The frame's class for a while after the pointer moves over it.
 */
const AWAKE_CLASS = 'creel-awake';

/**
 * How long the pointer moving over a playing video keeps the arrows and count showing, in
 * milliseconds: about as long as browsers keep a video's own controls.
 */
const AWAKE_FOR = 2500;

/**
 * Wires a big photo, if it has more than one photo or video to step through.
 *
 * @param {HTMLElement}      frame The frame (.creel-media-frame).
 * @param {HTMLElement|null} strip The strip of squares under it (.creel-media-strip), if any.
 */
export function wireBigPhoto( frame, strip ) {
	const track = frame.querySelector( '.creel-media-track' );
	const slides = [
		...track.querySelectorAll( ':scope > .creel-media-item' ),
	];
	if ( slides.length < 2 ) {
		return;
	}
	// Each square: its button, which photo or video it's of, and whether it's a "+N" square.
	const squares = [
		...strip.querySelectorAll( '.creel-media-pick, .creel-media-more' ),
	].map( ( button ) => ( {
		button,
		of: [ ...strip.children ].indexOf( button.parentElement ),
		more: button.classList.contains( 'creel-media-more' ),
	} ) );
	const picks = squares.filter( ( square ) => ! square.more );
	const count = frame.querySelector( '.creel-media-count' );
	const previous = frame.querySelector( '.creel-media-previous' );
	const next = frame.querySelector( '.creel-media-next' );
	let shown = slides.findIndex( ( slide ) => ! slide.hidden );

	/**
	 * Shows a photo or video as the one the frame has come to: its count, its edges, its square,
	 * and its neighbours' photos loading. The others are hidden from screen readers and the
	 * keyboard, a video among them pausing. Focus on the big photo, or on an edge gone at an end,
	 * stays in the frame.
	 *
	 * @param {number} at   Which, from 0.
	 * @param {number} from Which showed before, from 0.
	 */
	function show( at, from ) {
		const focused = frame.ownerDocument.activeElement;
		const wasOnPhoto = slides[ from ]?.contains( focused );
		shown = at;

		count.textContent = countOf( at, slides.length );
		slides.forEach( ( slide, index ) => {
			const away = index !== at;
			slide.inert = away;
			if ( away ) {
				slide.setAttribute( 'aria-hidden', 'true' );
				slide.querySelector( 'video' )?.pause();
			} else {
				slide.removeAttribute( 'aria-hidden' );
			}
			const photo = slide.querySelector( 'img' );
			if ( photo && Math.abs( index - at ) <= 1 ) {
				photo.loading = 'eager';
			}
		} );
		squares.forEach( ( square ) =>
			square.button.setAttribute(
				'aria-current',
				String( isCurrentSquare( square, at ) )
			)
		);
		const edges = edgesAt( at, slides.length );
		previous.disabled = ! edges.previous;
		next.disabled = ! edges.next;
		frame.classList.toggle(
			ON_VIDEO_CLASS,
			!! slides[ at ].querySelector( 'video' )
		);

		// The big photo keeps the focus; a video gives it to the edge it was stepped toward, as
		// a video's own keys seek it.
		const toward = at < from ? previous : next;
		const edge = toward.disabled ? otherThan( toward ) : toward;
		if ( wasOnPhoto ) {
			( slides[ at ].querySelector( '.creel-media-open' ) ?? edge ).focus(
				{ preventScroll: true }
			);
		} else if (
			focused?.disabled &&
			[ previous, next ].includes( focused )
		) {
			otherThan( focused ).focus( { preventScroll: true } );
		}
	}

	/**
	 * The edge on the other side.
	 *
	 * @param {HTMLButtonElement} edge An edge.
	 * @return {HTMLButtonElement} The other.
	 */
	const otherThan = ( edge ) => ( edge === previous ? next : previous );

	/**
	 * Follows the scroller to the photo or video it has come to, or is nearest while it moves.
	 */
	function follow() {
		const at = shownAt(
			track.scrollLeft,
			track.clientWidth,
			slides.length
		);
		if ( at !== shown ) {
			show( at, shown );
		}
	}

	/**
	 * Slides the frame to a photo or video.
	 *
	 * @param {number} to          Which, from 0.
	 * @param {string} [behaviour] How: smoothly unless the visitor asks for less motion, or at once.
	 */
	function go( to, behaviour = scrollBehaviour() ) {
		track.scrollTo( { left: to * track.clientWidth, behavior: behaviour } );
	}

	/**
	 * Steps on → and back on ←, from the big photo, an edge or a square, the focus following
	 * to the current square the strip shows when a square had it: its own, or a "+N" square
	 * standing for it. A video's own keys seek it.
	 *
	 * @param {KeyboardEvent} event The key pressed.
	 */
	function onKey( event ) {
		const step = keyStep( event.key );
		if (
			! step ||
			event.altKey ||
			event.ctrlKey ||
			event.metaKey ||
			event.defaultPrevented ||
			event.target.closest( 'video' )
		) {
			return;
		}
		event.preventDefault();
		const to = stepFrom( shown, step, slides.length );
		go( to );
		if ( squares.some( ( { button } ) => button === event.target ) ) {
			squares
				.find(
					( square ) =>
						isCurrentSquare( square, to ) &&
						square.button.getClientRects().length > 0
				)
				?.button.focus();
		}
	}

	slides.forEach( ( slide ) => ( slide.hidden = false ) );
	previous.hidden = false;
	next.hidden = false;
	show( shown, shown );
	// Each time the frame changes size, the cover first, it stays on the one it shows.
	new window.ResizeObserver( () => go( shown, 'instant' ) ).observe( track );

	track.addEventListener( 'scroll', follow, { passive: true } );
	previous.addEventListener( 'click', () =>
		go( stepFrom( shown, -1, slides.length ) )
	);
	next.addEventListener( 'click', () =>
		go( stepFrom( shown, 1, slides.length ) )
	);
	picks.forEach( ( { button, of } ) =>
		button.addEventListener( 'click', () => go( of ) )
	);
	squares.forEach( ( { button } ) =>
		button.addEventListener( 'keydown', onKey )
	);
	frame.addEventListener( 'keydown', onKey );

	// A video's events don't bubble, so the frame hears them on their way down.
	frame.addEventListener(
		'play',
		() => frame.classList.add( PLAYING_CLASS ),
		true
	);
	for ( const type of [ 'pause', 'ended' ] ) {
		frame.addEventListener(
			type,
			() => frame.classList.remove( PLAYING_CLASS ),
			true
		);
	}
	let asleep;
	for ( const type of [ 'pointermove', 'pointerdown' ] ) {
		frame.addEventListener( type, () => {
			frame.classList.add( AWAKE_CLASS );
			window.clearTimeout( asleep );
			asleep = window.setTimeout(
				() => frame.classList.remove( AWAKE_CLASS ),
				AWAKE_FOR
			);
		} );
	}
}
