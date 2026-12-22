/**
 * creel's uploads routes, as the uploader takes its server: through WordPress's REST API, signed in
 * with the page's REST nonce.
 *
 * License: GPL-2.0-or-later
 */
import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';

/**
 * The routes' path under the REST API's root.
 */
const ROUTE = '/creel/v1/uploads';

/**
 * Makes the server.
 *
 * @param {Object} options
 * @param {string} options.uploadsUrl The uploads route's full address, as rest_url() gives it.
 * @return {Object} The server: check, start, send, cancel and poster.
 */
export function createRestServer( { uploadsUrl } ) {
	return {
		check: ( target, files ) =>
			call( {
				path: `${ ROUTE }/check`,
				method: 'POST',
				data: { ...target, files },
			} ),

		start: ( target, file ) =>
			call( {
				path: ROUTE,
				method: 'POST',
				data: { ...target, ...file },
			} ),

		// A piece is sent as it is, with PUT. api-fetch would send it as POST, and PHP drops a POST
		// body bigger than its post_max_size, often smaller than a piece. XMLHttpRequest, as fetch
		// doesn't tell how much of a body has left.
		send: ( upload, offset, piece, { signal, onProgress } = {} ) =>
			new Promise( ( resolve, reject ) => {
				const stopped = () =>
					reject(
						new DOMException(
							'The upload was stopped.',
							'AbortError'
						)
					);
				if ( signal?.aborted ) {
					stopped();
					return;
				}
				const request = new window.XMLHttpRequest();
				request.open( 'PUT', pieceUrl( uploadsUrl, upload, offset ) );
				request.setRequestHeader(
					'Content-Type',
					'application/octet-stream'
				);
				request.setRequestHeader( 'Accept', 'application/json' );
				request.setRequestHeader(
					'X-WP-Nonce',
					apiFetch.nonceMiddleware?.nonce ?? ''
				);
				request.upload.addEventListener( 'progress', ( event ) =>
					onProgress?.( event.loaded )
				);
				request.addEventListener( 'load', () => {
					let body = null;
					try {
						body = JSON.parse( request.responseText );
					} catch {
						// No JSON: no answer, unless the status says more.
					}
					if ( request.status < 200 || request.status > 299 ) {
						reject( {
							status: request.status,
							code: body?.code ?? '',
							message: body?.message ?? request.statusText,
							received: body?.data?.received,
						} );
					} else if ( ! body ) {
						reject( noAnswer() );
					} else {
						resolve( body );
					}
				} );
				request.addEventListener( 'error', () => reject( noAnswer() ) );
				request.addEventListener( 'abort', stopped );
				signal?.addEventListener( 'abort', () => request.abort(), {
					once: true,
				} );
				request.send( piece );
			} ),

		cancel: ( upload ) =>
			call( { path: `${ ROUTE }/${ upload }`, method: 'DELETE' } ),

		poster: ( video, time, frame ) =>
			call( posterRequest( video, time, frame ) ),
	};
}

/**
 * The request that makes a frame a video's poster ("Use this frame"): its time, which ffmpeg takes
 * it at, and on a site without ffmpeg the frame drawn in the browser too, a JPEG, as the poster
 * route's body. A server that has gained ffmpeg since the page opened takes the time.
 *
 * @param {number}    video   The video's attachment ID.
 * @param {number}    time    Where the frame is, in seconds from the start.
 * @param {Blob|null} [frame] The frame drawn in the browser, or none.
 * @return {Object} The request, as api-fetch takes it.
 */
export function posterRequest( video, time, frame = null ) {
	const path = `/creel/v1/videos/${ video }/poster`;
	if ( ! frame ) {
		return { path, method: 'POST', data: { time } };
	}

	return {
		path: `${ path }?time=${ encodeURIComponent( time ) }`,
		method: 'POST',
		headers: { 'Content-Type': 'image/jpeg' },
		body: frame,
	};
}

/**
 * The address a piece is sent to, whether the site's REST addresses are pretty
 * (/wp-json/creel/v1/uploads) or plain (?rest_route=/creel/v1/uploads).
 *
 * @param {string} uploadsUrl The uploads route's full address.
 * @param {string} upload     The upload's ID.
 * @param {number} offset     Where the piece starts in the file.
 * @return {string} The address.
 */
export function pieceUrl( uploadsUrl, upload, offset ) {
	const url = new URL( uploadsUrl );
	const route = url.searchParams.get( 'rest_route' );
	if ( null !== route ) {
		url.searchParams.set(
			'rest_route',
			`${ route.replace( /\/$/, '' ) }/${ upload }`
		);
	} else {
		url.pathname = `${ url.pathname.replace( /\/$/, '' ) }/${ upload }`;
	}
	url.searchParams.set( 'offset', String( offset ) );

	return url.toString();
}

/**
 * Calls a route through api-fetch, giving its failure as the uploader takes it.
 *
 * @param {Object} options api-fetch's options.
 * @return {Promise<Object>} The route's answer.
 */
async function call( options ) {
	try {
		return await apiFetch( options );
	} catch ( error ) {
		if ( 'AbortError' === error?.name ) {
			throw error;
		}
		throw {
			// api-fetch gives a route's error as its body; no status means no answer, or no JSON.
			status: error?.data?.status ?? 0,
			code: error?.code ?? '',
			message: error?.message ?? '',
			received: error?.data?.received,
		};
	}
}

/**
 * The failure for a request that got no answer.
 *
 * @return {Object} The failure.
 */
function noAnswer() {
	return {
		status: 0,
		code: 'fetch_error',
		message: __( 'The connection to the site was lost.', 'creel' ),
	};
}
