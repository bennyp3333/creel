/**
 * What a browser remembers it liked, kept in its storage for each site, so it likes each record
 * once and a second tap unlikes; and the addresses of creel's likes route
 * (/wp-json/creel/v1/likes), whether the site's addresses are pretty or plain (?rest_route=).
 *
 * The site never stores who liked: only this browser knows.
 *
 * License: GPL-2.0-or-later
 */

/**
 * Where a site's likes are kept in a browser's storage: the route names the site, as two sites
 * can share one address's storage.
 *
 * @param {string} route The likes route's address.
 * @return {string} The storage key.
 */
const keyFor = ( route ) => `creel-liked ${ route }`;

/**
 * The records this browser has liked on a site.
 *
 * @param {Storage|null} storage The browser's storage, if it has any.
 * @param {string}       route   The site's likes route.
 * @return {Set<number>} Their IDs: none if storage refuses or holds something else.
 */
export function remembered( storage, route ) {
	try {
		const ids = JSON.parse( storage?.getItem( keyFor( route ) ) ?? '[]' );

		return new Set(
			Array.isArray( ids )
				? ids.filter( ( id ) => Number.isInteger( id ) && id > 0 )
				: []
		);
	} catch {
		return new Set();
	}
}

/**
 * Remembers that this browser liked or unliked a record on a site. If storage refuses, the page
 * still works: the browser just forgets.
 *
 * @param {Storage|null} storage  The browser's storage, if it has any.
 * @param {string}       route    The site's likes route.
 * @param {number}       recordId The record.
 * @param {boolean}      liked    Whether it's now liked.
 */
export function remember( storage, route, recordId, liked ) {
	const ids = remembered( storage, route );
	if ( liked ) {
		ids.add( recordId );
	} else {
		ids.delete( recordId );
	}
	try {
		storage?.setItem( keyFor( route ), JSON.stringify( [ ...ids ] ) );
	} catch {
		// Storage that's full or turned off forgets.
	}
}

/**
 * The address that gives the counts of records.
 *
 * @param {string}   route The likes route's address.
 * @param {number[]} ids   The records.
 * @return {string} The address.
 */
export function countsAddress( route, ids ) {
	const address = new URL( route );
	address.searchParams.set( 'ids', ids.join( ',' ) );

	return address.href;
}

/**
 * The address that likes (POST) and unlikes (DELETE) a record.
 *
 * @param {string} route    The likes route's address.
 * @param {number} recordId The record.
 * @return {string} The address.
 */
export function likeAddress( route, recordId ) {
	const address = new URL( route );
	const plain = address.searchParams.get( 'rest_route' );
	if ( plain ) {
		address.searchParams.set( 'rest_route', `${ plain }/${ recordId }` );
	} else {
		address.pathname = `${ address.pathname.replace( /\/$/, '' ) }/${ recordId }`;
	}

	return address.href;
}

/**
 * What the Like button says beside it when a like or unlike is refused: past the IP address's
 * allowance (429), the page's words for it, whether creel refused or something before the site,
 * such as the install script's nginx rule. Any other refusal says nothing: the button stays as it
 * was, to try again.
 *
 * @param {number}             status    The answer's status, or 0 if none came.
 * @param {string | undefined} pageWords The page's words for too many likes, if it has them.
 * @return {string} What to say, or '' to say nothing.
 */
export function refusalMessage( status, pageWords ) {
	return status === 429 ? ( pageWords ?? '' ) : '';
}
