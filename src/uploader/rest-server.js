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
 * @return {Object} The server: check, start, send and cancel.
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
		// body bigger than its post_max_size, often smaller than a piece.
		send: async ( upload, offset, piece, { signal } = {} ) => {
			let response;
			try {
				response = await fetch(
					pieceUrl( uploadsUrl, upload, offset ),
					{
						method: 'PUT',
						body: piece,
						credentials: 'same-origin',
						headers: {
							'Content-Type': 'application/octet-stream',
							Accept: 'application/json',
							'X-WP-Nonce': apiFetch.nonceMiddleware?.nonce ?? '',
						},
						signal,
					}
				);
			} catch ( error ) {
				if ( 'AbortError' === error?.name ) {
					throw error;
				}
				throw noAnswer();
			}

			const body = await response.json().catch( () => null );
			if ( ! response.ok ) {
				throw {
					status: response.status,
					code: body?.code ?? '',
					message: body?.message ?? response.statusText,
					received: body?.data?.received,
				};
			}
			if ( ! body ) {
				throw noAnswer();
			}

			return body;
		},

		cancel: ( upload ) =>
			call( { path: `${ ROUTE }/${ upload }`, method: 'DELETE' } ),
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
