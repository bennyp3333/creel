/**
 * Photo import's routes (/creel/v1/import/...), as its groups take them: through WordPress's REST
 * API, signed in with the page's REST nonce. A failure is the route's answer: its code and
 * message.
 *
 * License: GPL-2.0-or-later
 */
import apiFetch from '@wordpress/api-fetch';

/**
 * The routes' path under the REST API's root.
 */
const ROUTE = '/creel/v1/import';

/**
 * Makes the routes.
 *
 * @return {Object} merge, split, move, remove, sessionsOn and linkSessions.
 */
export function createImportRoutes() {
	const post = ( path, data ) =>
		apiFetch( { path: `${ ROUTE }/${ path }`, method: 'POST', data } );

	return {
		merge: ( catchId, from ) => post( 'merge', { catch: catchId, from } ),
		split: ( files ) => post( 'split', { files } ),
		move: ( files, catchId ) => post( 'move', { files, catch: catchId } ),
		remove: ( files ) => post( 'delete', { files } ),
		sessionsOn: ( dates ) =>
			apiFetch( {
				path: `${ ROUTE }/sessions?${ dates
					.map(
						( date ) => `dates[]=${ encodeURIComponent( date ) }`
					)
					.join( '&' ) }`,
			} ),
		linkSessions: ( { sessions, none } ) =>
			post( 'sessions', {
				sessions: sessions.map( ( { session, catches } ) => ( {
					session,
					catches,
				} ) ),
				none,
			} ),
	};
}
