/**
 * The Like sections on a page of the site: a button holding the heart and a count for each catch,
 * fishing session or post it shows. The page holds no counts, so a page cache can't freeze them:
 * this loads them all in one request, then shows each button, pressed and its heart filled
 * (is-liked) if this browser liked it. A tap likes, and a second tap unlikes, each answered with
 * the new count; the heart pops on the tap that likes (is-just-liked: blocks/like/style.css). Past
 * the IP address's allowance, the button stays as it was and says to try again in a minute beside
 * it. Without this script, or if the counts can't be loaded, the buttons stay hidden.
 *
 * Plain JavaScript with no WordPress scripts, as the site's visitors load it: every word it shows
 * comes from the page. It asks with no sign-in, as visitors like without an account.
 *
 * License: GPL-2.0-or-later
 */
import {
	countsAddress,
	likeAddress,
	refusalMessage,
	remember,
	remembered,
} from './like/likes';

/**
 * The browser's storage, or none if it refuses to give it, as with storage turned off.
 *
 * @type {Storage|null}
 */
const storage = ( () => {
	try {
		return window.localStorage;
	} catch {
		return null;
	}
} )();

/**
 * Asks the likes route, as a visitor.
 *
 * @param {string} address The address.
 * @param {string} method  GET, POST or DELETE.
 * @return {Promise<Object>} What it answered. A refusal throws an error holding its status.
 */
async function ask( address, method ) {
	const response = await window.fetch( address, {
		method,
		credentials: 'omit',
		cache: 'no-store',
		headers: { Accept: 'application/json' },
	} );
	if ( ! response.ok ) {
		const refusal = new Error(
			`The likes route answered ${ response.status }.`
		);
		refusal.status = response.status;
		throw refusal;
	}

	return response.json();
}

/**
 * Shows a Like section's count and whether this browser liked it: the button pressed, and its
 * heart filled.
 *
 * @param {HTMLElement} section The section.
 * @param {number}      count   The count.
 * @param {boolean}     liked   Whether this browser liked it.
 */
function show( section, count, liked ) {
	section.querySelector( '.creel-like-count' ).textContent =
		count.toLocaleString( document.documentElement.lang || undefined );
	const button = section.querySelector( '.creel-like-button' );
	button.setAttribute( 'aria-pressed', liked ? 'true' : 'false' );
	button.classList.toggle( 'is-liked', liked );
	// Its pop is over, so the next like pops again, whichever button it's tapped on.
	button.classList.remove( 'is-just-liked' );
	say( section, '' );
	section.hidden = false;
}

/**
 * Says something beside a Like section's button, or nothing.
 *
 * @param {HTMLElement} section The section.
 * @param {string}      words   What to say: '' for nothing.
 */
function say( section, words ) {
	const place = section.querySelector( '.creel-like-refusal' );
	// A page cached from before there was a place has nowhere to say it.
	if ( place ) {
		place.textContent = words;
	}
}

/**
 * Likes or unlikes a section's record, as its button isn't or is pressed: what this browser
 * remembers, or what it did on this page if storage forgets.
 *
 * @param {HTMLElement} section The section.
 */
async function toggle( section ) {
	const route = section.dataset.likesRoute;
	const recordId = Number( section.dataset.recordId );
	const button = section.querySelector( '.creel-like-button' );
	const liking = button.getAttribute( 'aria-pressed' ) !== 'true';

	button.disabled = true;
	try {
		const { count } = await ask(
			likeAddress( route, recordId ),
			liking ? 'POST' : 'DELETE'
		);
		remember( storage, route, recordId, liking );
		// Every section for the same record, as a post's may show twice.
		for ( const same of document.querySelectorAll(
			`.wp-block-creel-like[data-record-id="${ recordId }"]`
		) ) {
			show( same, count, liking );
		}
		// The heart tapped pops as it fills.
		if ( liking ) {
			button.classList.add( 'is-just-liked' );
		}
	} catch ( refusal ) {
		// Refused, such as for a record unpublished since the page was made, too many likes from
		// here, or a busy server: the button stays as it was, to try again, saying why if it's too
		// many.
		say(
			section,
			refusalMessage( refusal.status ?? 0, section.dataset.tooManyLikes )
		);
	} finally {
		button.disabled = false;
	}
}

/**
 * Loads the counts of every Like section on the page, then shows them.
 */
async function start() {
	const sections = [
		...document.querySelectorAll( '.wp-block-creel-like[data-record-id]' ),
	];
	if ( ! sections.length ) {
		return;
	}

	const route = sections[ 0 ].dataset.likesRoute;
	const ids = [
		...new Set(
			sections.map( ( section ) => Number( section.dataset.recordId ) )
		),
	];
	let counts;
	try {
		counts = await ask( countsAddress( route, ids ), 'GET' );
	} catch {
		return;
	}

	const liked = remembered( storage, route );
	for ( const section of sections ) {
		const recordId = Number( section.dataset.recordId );
		if ( typeof counts[ recordId ] !== 'number' ) {
			continue;
		}
		show( section, counts[ recordId ], liked.has( recordId ) );
		section
			.querySelector( '.creel-like-button' )
			.addEventListener( 'click', () => toggle( section ) );
	}
}

start();
