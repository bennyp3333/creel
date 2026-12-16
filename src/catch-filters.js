/**
 * The Catches page's filters on the site, a Catch list of every catch with its filters shown, and
 * the Map page's, over a map of every catch. Without this script they're a plain form and links,
 * which load each new address. With it, a change to a filter or the sort, a chip, Clear all and
 * Load more fetch the new address and swap the list in, or the map's filters and data (which
 * src/catch-map.js draws), and the address bar follows, so Back and a reload still find the same
 * catches. On a phone, the Filters button opens the filters as a full-screen sheet. On a PC, a
 * map's filters float over it, and Hide puts them behind that button. A Session list's Load more,
 * as on the Sessions page, swaps its sessions in the same way.
 *
 * Plain JavaScript with no WordPress scripts, as the site's visitors load it: every word it shows
 * comes from the page.
 *
 * License: GPL-2.0-or-later
 */
import { addressOf } from './catch-filters/address';

/**
 * A Catch list or a map with its filters shown, or a Session list with Load more: a "list" below,
 * whichever it is.
 */
const LIST =
	':is(:is(.wp-block-creel-catch-list, .wp-block-creel-map).has-filters, .wp-block-creel-session-list.has-load-more)';

/**
 * A map with its filters shown.
 */
const MAP = '.wp-block-creel-map.has-filters';

/**
 * The filters' form.
 */
const FORM = '.creel-catch-filters';

/**
 * Whether the screen is a phone's, where filters are a full-screen sheet (as the blocks' styles).
 */
const PHONE = window.matchMedia( '(max-width: 599px)' );

/**
 * The fetch under way, which a newer one stops.
 *
 * @type {AbortController|null}
 */
let fetching = null;

/**
 * Where screen readers hear how many catches a change shows, there before anything is said, so
 * they hear it.
 *
 * @type {HTMLElement}
 */
const status = document.createElement( 'p' );

/**
 * Fetches a new address of the page and swaps its list in for one of the page's lists. If the
 * fetch fails, or the page has no such list, the browser loads the address instead.
 *
 * @param {HTMLElement}                 list    The list.
 * @param {string}                      address The address.
 * @param {'push'|'replace'|'none'}     history How the address bar follows: as a new step
 *                                              Back returns from, in place of this one, or not.
 * @param {(list: HTMLElement) => void} [after] What to do once it's swapped in.
 */
async function show( list, address, history, after ) {
	fetching?.abort();
	const controller = new AbortController();
	fetching = controller;
	list.setAttribute( 'aria-busy', 'true' );

	try {
		const response = await fetch( address, {
			signal: controller.signal,
			credentials: 'same-origin',
		} );
		if ( ! response.ok ) {
			throw new Error( `The page answered ${ response.status }.` );
		}
		const page = new window.DOMParser().parseFromString(
			await response.text(),
			'text/html'
		);
		const index = [ ...document.querySelectorAll( LIST ) ].indexOf( list );
		const fresh = page.querySelectorAll( LIST )[ index ];
		if ( ! fresh ) {
			throw new Error( 'The page has no such list.' );
		}

		swap( list, fresh );
		if ( 'push' === history ) {
			window.history.pushState( { creel: true }, '', address );
		} else if ( 'replace' === history ) {
			window.history.replaceState( { creel: true }, '', address );
		}
		after?.( list );
	} catch ( error ) {
		if ( 'AbortError' !== error.name ) {
			window.location.assign( address );
		}
	} finally {
		if ( fetching === controller ) {
			fetching = null;
			list.removeAttribute( 'aria-busy' );
		}
	}
}

/**
 * Puts a fetched list's contents in place of a list's, keeping the dropdowns that were open and
 * the control that had the focus, and says how many catches it shows. A map keeps its map: only
 * its filters are swapped in, and its new data handed to it.
 *
 * @param {HTMLElement} list  The list on the page.
 * @param {Element}     fresh The same list, fetched.
 */
function swap( list, fresh ) {
	const isMap = list.matches( MAP );
	const map = list.querySelector( '[data-creel-map]' );
	const data = fresh.querySelector( '[data-creel-map]' )?.dataset.creelMap;
	const [ shown, fetched ] = isMap
		? [ list.querySelector( FORM ), fresh.querySelector( FORM ) ]
		: [ list, fresh ];
	if ( ! shown || ! fetched || ( isMap && ( ! map || ! data ) ) ) {
		throw new Error( 'The page has no such list.' );
	}
	const open = [ ...list.querySelectorAll( 'details[open]' ) ].map(
		( dropdown ) => dropdown.className
	);
	const focused = list.contains( list.ownerDocument.activeElement )
		? selectorOf( list.ownerDocument.activeElement )
		: '';

	shown.replaceChildren(
		...[ ...fetched.childNodes ].map( ( node ) =>
			document.importNode( node, true )
		)
	);
	if ( isMap ) {
		map.dataset.creelMap = data;
		map.dispatchEvent( new window.CustomEvent( 'creel-map-data' ) );
	}

	for ( const className of open ) {
		list.querySelector(
			`details${ classSelector( className ) }`
		)?.setAttribute( 'open', '' );
	}
	markSheet( list );
	if ( focused ) {
		list.querySelector( focused )?.focus();
	}
	say( list.querySelector( '.creel-catch-total-count' )?.textContent ?? '' );
}

/**
 * A selector that finds a filter's control again once its list is swapped in.
 *
 * @param {Element} element The control.
 * @return {string} The selector, or '' if it isn't a filter's control.
 */
function selectorOf( element ) {
	if ( element.matches( 'input[type="checkbox"]' ) ) {
		return `input[name="${ window.CSS.escape( element.name ) }"][value="${ window.CSS.escape(
			element.value
		) }"]`;
	}
	if ( element.matches( 'select' ) ) {
		return `select[name="${ window.CSS.escape( element.name ) }"]`;
	}
	if ( element.matches( 'summary' ) ) {
		return `details${ classSelector(
			element.parentElement.className
		) } > summary`;
	}
	return '';
}

/**
 * A selector for an element's classes.
 *
 * @param {string} className The element's class attribute.
 * @return {string} The selector, such as .creel-catch-filter.creel-catch-filter-species.
 */
function classSelector( className ) {
	return className
		.trim()
		.split( /\s+/ )
		.map( ( name ) => `.${ window.CSS.escape( name ) }` )
		.join( '' );
}

/**
 * Tells screen readers something, such as how many catches show.
 *
 * @param {string} words What to say.
 */
function say( words ) {
	status.textContent = words;
}

/**
 * The address a list's filters form shows.
 *
 * @param {HTMLFormElement} form The form.
 * @return {string} The address.
 */
function formAddress( form ) {
	return addressOf( form.action, new window.FormData( form ) );
}

/**
 * Shows a list's filters, or puts them away, as the Filters button and Close or Hide do: on a
 * phone they're a full-screen sheet; on a PC, only a map's are ever put away, behind the button.
 *
 * @param {HTMLElement} list The list.
 * @param {boolean}     open Whether to show them.
 */
function toggleFilters( list, open ) {
	if ( PHONE.matches || list.classList.contains( 'is-sheet-open' ) ) {
		toggleSheet( list, open );
		return;
	}
	list.classList.toggle( 'is-filters-hidden', ! open );
	list.querySelector(
		open ? '.creel-catch-filters-close' : '.creel-catch-filters-open'
	)?.focus();
}

/**
 * Opens or closes a list's filters as a full-screen sheet, on a phone.
 *
 * @param {HTMLElement} list The list.
 * @param {boolean}     open Whether to open it.
 */
function toggleSheet( list, open ) {
	list.classList.toggle( 'is-sheet-open', open );
	document.documentElement.classList.toggle( 'creel-has-sheet-open', open );
	markSheet( list );
	list.querySelector(
		open ? '.creel-catch-filters-close' : '.creel-catch-filters-open'
	)?.focus();
}

/**
 * Tells screen readers whether a list's filters are open as a sheet, a dialog over the page: when
 * it opens, and again each time the list is swapped in under it.
 *
 * @param {HTMLElement} list The list.
 */
function markSheet( list ) {
	const sheet = list.querySelector( '.creel-catch-filters-sheet' );
	if ( ! sheet ) {
		return;
	}
	if ( list.classList.contains( 'is-sheet-open' ) ) {
		sheet.setAttribute( 'role', 'dialog' );
		sheet.setAttribute( 'aria-modal', 'true' );
		sheet.setAttribute(
			'aria-label',
			list.querySelector( '.creel-catch-filters-title' )?.textContent ??
				''
		);
	} else {
		sheet.removeAttribute( 'role' );
		sheet.removeAttribute( 'aria-modal' );
		sheet.removeAttribute( 'aria-label' );
	}
}

/**
 * Closes the open dropdowns of a list but one.
 *
 * @param {Element}      list The list.
 * @param {Element|null} kept The dropdown to leave open, if any.
 */
function closeDropdowns( list, kept ) {
	for ( const dropdown of list.querySelectorAll( 'details[open]' ) ) {
		if ( dropdown !== kept ) {
			dropdown.removeAttribute( 'open' );
		}
	}
}

for ( const list of document.querySelectorAll( LIST ) ) {
	list.classList.add( 'is-scripted' );
}
if ( document.querySelector( LIST ) ) {
	status.className = 'screen-reader-text';
	status.setAttribute( 'role', 'status' );
	document.body.append( status );
}

document.addEventListener( 'change', ( event ) => {
	const form = event.target.closest( `${ LIST } ${ FORM }` );
	if ( form ) {
		show( form.closest( LIST ), formAddress( form ), 'push' );
	}
} );

document.addEventListener( 'submit', ( event ) => {
	const form = event.target.closest( `${ LIST } ${ FORM }` );
	if ( ! form ) {
		return;
	}
	event.preventDefault();
	const list = form.closest( LIST );
	// Each change has shown its catches already: the button only closes the sheet.
	if ( list.classList.contains( 'is-sheet-open' ) ) {
		toggleSheet( list, false );
	} else {
		show( list, formAddress( form ), 'push' );
	}
} );

document.addEventListener( 'click', ( event ) => {
	const list = event.target.closest( LIST );
	for ( const other of document.querySelectorAll( LIST ) ) {
		closeDropdowns( other, event.target.closest( 'details' ) );
	}
	if ( ! list ) {
		return;
	}

	const link = event.target.closest( 'a' );
	if (
		! link ||
		event.defaultPrevented ||
		event.button !== 0 ||
		event.metaKey ||
		event.ctrlKey ||
		event.shiftKey ||
		event.altKey
	) {
		return;
	}
	if ( link.matches( '.creel-catch-chip, .creel-catch-chips-clear' ) ) {
		event.preventDefault();
		show( list, link.href, 'push' );
	} else if (
		link.matches( '.creel-catch-more-link, .creel-session-more-link' )
	) {
		event.preventDefault();
		const address = new URL( link.href );
		const first = address.hash.slice( 1 );
		address.hash = '';
		// Load more adds to the catches shown, so Back skips it, as it does a scroll.
		show( list, address.href, 'replace', () =>
			document.getElementById( first )?.querySelector( 'a' )?.focus()
		);
	} else if ( link.matches( '.creel-catch-filters-open' ) ) {
		event.preventDefault();
		toggleFilters( list, true );
	} else if ( link.matches( '.creel-catch-filters-close' ) ) {
		event.preventDefault();
		toggleFilters( list, false );
	}
} );

document.addEventListener( 'keydown', ( event ) => {
	if ( 'Escape' !== event.key ) {
		return;
	}
	for ( const list of document.querySelectorAll( LIST ) ) {
		const dropdown = list.querySelector( 'details[open]' );
		if (
			dropdown &&
			dropdown.contains( list.ownerDocument.activeElement )
		) {
			dropdown.removeAttribute( 'open' );
			dropdown.querySelector( 'summary' ).focus();
		} else if ( list.classList.contains( 'is-sheet-open' ) ) {
			toggleSheet( list, false );
		}
	}
} );

// Back and Forward between the addresses this script went to show their catches.
window.addEventListener( 'popstate', () => {
	for ( const list of document.querySelectorAll( LIST ) ) {
		show( list, window.location.href, 'none' );
	}
} );
