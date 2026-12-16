/**
 * The order the Add Media window lists files in on a fishing session's edit screen.
 *
 * License: GPL-2.0-or-later
 */

/**
 * The key of a file's place among those the window lists first, in WordPress's data of the file
 * (Story_Media_Window::ORDER): 0 for the first. The others have none.
 */
export const ORDER = 'creelStoryOrder';

/**
 * Wraps WordPress's comparator of files (wp.media.model.Attachments.comparator), which sorts the
 * window's files again by date in the browser, so that wherever the window lists files newest
 * first, the files with a place come first, by their places. Everything else is WordPress's order.
 *
 * @param {(a: Object, b: Object, options: Object) => number} wordpressOrder WordPress's comparator, called with the window's collection as `this`.
 * @return {(a: Object, b: Object, options: Object) => number} The comparator, called the same way.
 */
export function storyFirst( wordpressOrder ) {
	return function ( a, b, options ) {
		const newestFirst =
			'date' === this.props.get( 'orderby' ) &&
			'ASC' !== ( this.props.get( 'order' ) || 'DESC' );
		const placeOfA = a.get( ORDER );
		const placeOfB = b.get( ORDER );

		if ( ! newestFirst || placeOfA === placeOfB ) {
			return wordpressOrder.call( this, a, b, options );
		}
		if ( undefined === placeOfB ) {
			return -1;
		}
		if ( undefined === placeOfA ) {
			return 1;
		}

		return placeOfA < placeOfB ? -1 : 1;
	};
}
