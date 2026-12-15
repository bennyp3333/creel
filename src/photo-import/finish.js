/**
 * Finish catches' list of every unpublished catch: read whole from the catches route, which gives
 * it in pages, and its ready catches published one at a time, so the publish rule is checked as
 * Fill in's Publish checks it.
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
 * What publishing a list of catches came to.
 *
 * @typedef {Object} Published
 * @property {number[]}                             published The catches published, by ID.
 * @property {Array<{id: number, message: string}>} failed    Those that weren't, with the site's
 *                                                            reason, or '' if it gave none.
 */

/**
 * Publishes catches one at a time, in order, going on past any that fail.
 *
 * @param {number[]}                     catchIds     The catches, by ID.
 * @param {(catchId: number) => Promise} publish      Publishes one.
 * @param {(done: number) => void}       [onProgress] Told how many are done after each.
 * @return {Promise<Published>} What it came to.
 */
export async function publishAll( catchIds, publish, onProgress = () => {} ) {
	const result = { published: [], failed: [] };
	for ( const [ done, catchId ] of catchIds.entries() ) {
		try {
			await publish( catchId );
			result.published.push( catchId );
		} catch ( error ) {
			result.failed.push( {
				id: catchId,
				message: error?.message ?? '',
			} );
		}
		onProgress( done + 1 );
	}

	return result;
}
