/**
 * Photo import's routes, through WordPress's REST API, signed in with the page's REST nonce: its
 * own (/creel/v1/import/...), as its groups take them, and those Fill in reads and saves a catch
 * through: WordPress's catches route with creel's fields, what to fill in on it, the poster route,
 * and the gear, session and media routes. A failure is the route's answer: its code and message.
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
 * @return {Object} merge, split, move, remove, sessionsOn and linkSessions; and readCatch,
 *                  saveCatch, prefill, makePoster, deleteFile, gearName and sessionTitle.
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
		readCatch: ( catchId ) =>
			apiFetch( { path: `/wp/v2/catches/${ catchId }?context=edit` } ),
		saveCatch: ( catchId, changes ) =>
			apiFetch( {
				path: `/wp/v2/catches/${ catchId }?context=edit`,
				method: 'POST',
				data: changes,
			} ),
		prefill: ( catchId ) =>
			apiFetch( { path: `${ ROUTE }/prefill?catch=${ catchId }` } ),
		makePoster: ( videoId, time ) =>
			apiFetch( {
				path: `/creel/v1/videos/${ videoId }/poster`,
				method: 'POST',
				data: { time },
			} ),
		deleteFile: ( attachmentId ) =>
			apiFetch( {
				path: `/wp/v2/media/${ attachmentId }?force=true`,
				method: 'DELETE',
			} ),
		gearName: ( gearId ) =>
			apiFetch( {
				path: `/wp/v2/gear/${ gearId }?context=edit&_fields=title`,
			} ).then( ( item ) => item.title.raw ),
		sessionTitle: ( sessionId ) =>
			apiFetch( {
				path: `/wp/v2/sessions/${ sessionId }?context=edit&_fields=title`,
			} ).then( ( session ) => session.title.raw ),
	};
}
