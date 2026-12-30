/**
 * Photo import's routes, through WordPress's REST API, signed in with the page's REST nonce: its
 * own (/creel/v1/import/...), as its groups take them, and those Fill in reads and saves a catch
 * through: WordPress's catches route with creel's fields, what to fill in on it, the poster route,
 * and the gear, session and media routes, which New… makes a session through. Finish catches reads
 * its list from the catches route too, and the catch editor moves a catch to the Trash through it.
 * A failure is the route's answer: its code and message.
 *
 * License: GPL-2.0-or-later
 */
import apiFetch from '@wordpress/api-fetch';
import { posterRequest } from '../uploader/rest-server';
import { takenAt } from './poster-frames';

/**
 * The routes' path under the REST API's root.
 */
const ROUTE = '/creel/v1/import';

/**
 * The most records WordPress's routes give a page.
 */
const PER_PAGE = 100;

/**
 * What Finish catches reads of each catch.
 */
const LISTED = [
	'id',
	'species',
	'local_date',
	'local_time',
	'missing',
	'cover',
	'session',
	'session_draft',
];

/**
 * A fishing session's statuses, but the Trash.
 */
const SESSION_STATUSES = [ 'publish', 'future', 'draft', 'pending', 'private' ];

/**
 * Those of a session yet to be published (Sessions::UNPUBLISHED), which publishing a catch offers
 * to publish too.
 */
const SESSION_UNPUBLISHED = [ 'draft', 'pending' ];

/**
 * Makes the routes.
 *
 * @return {Object} merge, split, move, remove, sessionsOn and linkSessions; readCatch,
 *                  saveCatch, prefill, makePoster, deleteFile, gearItem, sessionTitle and
 *                  sessionsToPick; publishCatch, trashCatch and unpublishedPage; and
 *                  makeSession and publishSession.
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
		// The frame that starts at a time, which ffmpeg takes when asked a hair before it; without
		// ffmpeg, the frame drawn in the browser.
		makePoster: ( videoId, start, frame = null ) =>
			apiFetch( posterRequest( videoId, takenAt( start ), frame ) ),
		deleteFile: ( attachmentId ) =>
			apiFetch( {
				path: `/wp/v2/media/${ attachmentId }?force=true`,
				method: 'DELETE',
			} ),
		/**
		 * A gear item that isn't offered, such as retired gear a catch holds.
		 *
		 * @param {number} gearId Its ID.
		 * @return {Promise<import('../combobox/options').Option>} The item, as those offered are given.
		 */
		gearItem: ( gearId ) =>
			apiFetch( {
				path: `/wp/v2/gear/${ gearId }?context=edit&_fields=title,label`,
			} ).then( ( { title, label } ) => ( {
				id: gearId,
				name: title.raw,
				label,
			} ) ),
		sessionTitle: ( sessionId ) =>
			apiFetch( {
				path: `/wp/v2/sessions/${ sessionId }?context=edit&_fields=title`,
			} ).then( ( session ) => session.title.raw ),
		/**
		 * Every fishing session, newest first, as the Fishing session field offers them.
		 *
		 * @return {Promise<Array<{id: number, title: string, draft: boolean}>>} The sessions.
		 */
		sessionsToPick: async () => {
			const listed = [];
			for ( let page = 1, pages = 1; page <= pages; page++ ) {
				const response = await apiFetch( {
					path: `/wp/v2/sessions?${ new URLSearchParams( {
						context: 'edit',
						status: SESSION_STATUSES.join( ',' ),
						orderby: 'date',
						order: 'desc',
						per_page: PER_PAGE,
						page,
						_fields: 'id,title,status',
					} ) }`,
					parse: false,
				} );
				listed.push( ...( await response.json() ) );
				pages =
					Number( response.headers.get( 'X-WP-TotalPages' ) ) || 1;
			}

			return listed.map( ( session ) => ( {
				id: session.id,
				title: session.title.raw,
				draft: SESSION_UNPUBLISHED.includes( session.status ),
			} ) );
		},
		publishCatch: ( catchId ) =>
			apiFetch( {
				path: `/wp/v2/catches/${ catchId }?_fields=id,status`,
				method: 'POST',
				data: { status: 'publish' },
			} ),
		trashCatch: ( catchId ) =>
			apiFetch( {
				path: `/wp/v2/catches/${ catchId }?_fields=id,status`,
				method: 'DELETE',
			} ),
		/**
		 * Makes a draft fishing session, as New… does from a catch.
		 *
		 * @param {import('./new-session').NewSession} fields What was typed.
		 * @return {Promise<{id: number, title: string}>} The session.
		 */
		makeSession: ( { title, date, from, to } ) =>
			apiFetch( {
				path: '/wp/v2/sessions?context=edit&_fields=id,title',
				method: 'POST',
				data: {
					status: 'draft',
					title,
					local_date: date,
					start_time: from,
					end_time: to,
				},
			} ).then( ( session ) => ( {
				id: session.id,
				title: session.title.raw,
			} ) ),
		publishSession: ( sessionId ) =>
			apiFetch( {
				path: `/wp/v2/sessions/${ sessionId }?_fields=id,status`,
				method: 'POST',
				data: { status: 'publish' },
			} ),
		/**
		 * A page of the unpublished catches, oldest first, with what each is missing and its cover.
		 *
		 * @param {number}   page     The page, counted from 1.
		 * @param {string[]} statuses The statuses of an unpublished catch.
		 * @return {Promise<import('./finish').Page>} The page.
		 */
		unpublishedPage: ( page, statuses ) =>
			apiFetch( {
				path: `/wp/v2/catches?${ new URLSearchParams( {
					context: 'edit',
					status: statuses.join( ',' ),
					orderby: 'date',
					order: 'asc',
					per_page: PER_PAGE,
					page,
					_fields: LISTED.join( ',' ),
				} ) }`,
				parse: false,
			} ).then(
				async ( response ) => ( {
					items: await response.json(),
					totalPages:
						Number( response.headers.get( 'X-WP-TotalPages' ) ) ||
						1,
				} ),
				// Unparsed, a refusal is the response, whose body says why.
				async ( refusal ) => {
					throw typeof refusal?.json === 'function'
						? await refusal.json().catch( () => refusal )
						: refusal;
				}
			),
	};
}
