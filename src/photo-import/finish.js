/**
 * Finish catches' list of every unpublished catch: read whole from the catches route, which gives
 * it in pages, and its ready catches published one at a time, so the publish rule is checked as
 * Fill in's Publish checks it, then, if the angler asks, their draft fishing sessions.
 *
 * It knows nothing of the page or of HTTP, so it's tested on its own.
 *
 * License: GPL-2.0-or-later
 */

/**
 * A page of a list, as a route gives it.
 *
 * @typedef {Object} Page
 * @property {Array}  items      The page's items.
 * @property {number} totalPages How many pages the list has.
 */

/**
 * Reads a whole list, page by page, in order.
 *
 * @param {(page: number) => Promise<Page>} readPage Reads a page, counted from 1.
 * @return {Promise<Array>} The list.
 */
export async function readAll( readPage ) {
	const first = await readPage( 1 );
	const list = [ ...first.items ];
	for ( let page = 2; page <= first.totalPages; page++ ) {
		list.push( ...( await readPage( page ) ).items );
	}

	return list;
}

/**
 * What publishing a list of catches or fishing sessions came to.
 *
 * @typedef {Object} Published
 * @property {number[]}                             published Those published, by ID.
 * @property {Array<{id: number, message: string}>} failed    Those that weren't, with the site's
 *                                                            reason, or '' if it gave none.
 */

/**
 * Publishes catches or fishing sessions one at a time, in order, going on past any that fail.
 *
 * @param {number[]}                ids          The catches or sessions, by ID.
 * @param {(id: number) => Promise} publish      Publishes one.
 * @param {(done: number) => void}  [onProgress] Told how many are done after each.
 * @return {Promise<Published>} What it came to.
 */
export async function publishAll( ids, publish, onProgress = () => {} ) {
	const result = { published: [], failed: [] };
	for ( const [ done, id ] of ids.entries() ) {
		try {
			await publish( id );
			result.published.push( id );
		} catch ( error ) {
			result.failed.push( {
				id,
				message: error?.message ?? '',
			} );
		}
		onProgress( done + 1 );
	}

	return result;
}

/**
 * The fishing sessions to publish with catches just published: each draft session of theirs,
 * once, in the list's order. A catch that wasn't published leaves its session as it is.
 *
 * @param {Array<{id: number, session: number, session_draft: boolean}>} listed    The catches as the list reads them.
 * @param {number[]}                                                     published The catches published, by ID.
 * @return {number[]} The sessions, by ID.
 */
export function draftSessionsOf( listed, published ) {
	const wasPublished = new Set( published );

	return [
		...new Set(
			listed
				.filter(
					( each ) =>
						wasPublished.has( each.id ) && each.session_draft
				)
				.map( ( each ) => each.session )
		),
	];
}
