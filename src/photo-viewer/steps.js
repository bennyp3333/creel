/**
 * The photo viewer's, the big photo's and the strip's steps: which photo or video shows, its
 * count, where a step or a key goes, the edges it can step by and the square that's current.
 *
 * License: GPL-2.0-or-later
 */

/**
 * Keeps a place within the photos and videos.
 *
 * @param {number} index Where, from 0.
 * @param {number} count How many there are.
 * @return {number} The place, from 0 to the last.
 */
const within = ( index, count ) => Math.max( 0, Math.min( count - 1, index ) );

/**
 * The count that shows on the frame and in the viewer, such as "2 / 7": figures only, as the page
 * prints it.
 *
 * @param {number} index Which shows, from 0.
 * @param {number} count How many there are.
 * @return {string} The count.
 */
export const countOf = ( index, count ) => `${ index + 1 } / ${ count }`;

/**
 * Which photo or video a sideways scroller of full-width slides shows: the one nearest to where
 * it's scrolled to.
 *
 * @param {number} scrolled How far it's scrolled, in pixels.
 * @param {number} width    A slide's width: the scroller's own.
 * @param {number} count    How many slides it has.
 * @return {number} Which shows, from 0.
 */
export const shownAt = ( scrolled, width, count ) =>
	width > 0 ? within( Math.round( scrolled / width ), count ) : 0;

/**
 * Where a step from one photo or video goes, stopping at either end.
 *
 * @param {number} index Which shows, from 0.
 * @param {number} step  1 for the next, -1 for the previous.
 * @param {number} count How many there are.
 * @return {number} Which to show, from 0.
 */
export const stepFrom = ( index, step, count ) => within( index + step, count );

/**
 * The big photo's edges a photo or video has: none past either end, so the first has no ‹ edge
 * and the last no › edge.
 *
 * @param {number} index Which shows, from 0.
 * @param {number} count How many there are.
 * @return {{previous: boolean, next: boolean}} Whether it has each.
 */
export const edgesAt = ( index, count ) => ( {
	previous: index > 0,
	next: index < count - 1,
} );

/**
 * Whether a square of the strip is current while a photo or video shows: its own square, or a "+N"
 * square, the last the strip shows, standing for its own and every one after it.
 *
 * @param {Object}  square      A square.
 * @param {number}  square.of   Which photo or video it's of, from 0.
 * @param {boolean} square.more Whether it's a "+N" square.
 * @param {number}  index       Which shows, from 0.
 * @return {boolean} Whether it's current.
 */
export const isCurrentSquare = ( { of, more }, index ) =>
	more ? index >= of : index === of;

/**
 * The step a key takes in the viewer and on the big photo: → to the next, ← to the previous.
 *
 * @param {string} key The key, as KeyboardEvent.key names it.
 * @return {number} 1, -1, or 0 for any other key.
 */
export const keyStep = ( key ) =>
	( { ArrowRight: 1, ArrowLeft: -1 } )[ key ] ?? 0;
