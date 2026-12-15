/**
 * Groups' timeline: the day each of an upload's catches is on, and the gaps between files, which
 * the angler reads to see where one fish ends and the next begins.
 *
 * License: GPL-2.0-or-later
 */
import { baseName, startOf, stillVideoName } from './grouping';

/**
 * The day a catch is on: its earliest file's date.
 *
 * @param {Object[]} files The catch's files, each with its metadata.
 * @return {string} The date, as YYYY-MM-DD, or '' if no file has a time.
 */
export function dateOf( files ) {
	const moments = files
		.map( ( file ) => file.metadata?.capture_moment ?? '' )
		.filter( Boolean )
		.sort();

	return moments.length ? moments[ 0 ].slice( 0, 10 ) : '';
}

/**
 * What sits between a file of a catch and the one before it.
 *
 * @param {Object[]} files The catch's files, in order.
 * @param {number}   at    The file's place among them, after the first.
 * @return {{fromVideoAbove: boolean, ms: ?number}} Whether it's a still from the video above
 *         (with only that video's stills between), and the time since the file before ended, or
 *         null if either has no time.
 */
export function gapBefore( files, at ) {
	return {
		fromVideoAbove: isFromVideoAbove( files, at ),
		ms: between( files[ at - 1 ], files[ at ] ),
	};
}

/**
 * The time from one catch's end to the next one's start.
 *
 * @param {Object[]} earlier The earlier catch's files.
 * @param {Object[]} later   The later catch's files.
 * @return {?number} Milliseconds, or null if either has no file with a time.
 */
export function gapBetween( earlier, later ) {
	const ends = earlier.map( endOf ).filter( ( end ) => null !== end );
	const starts = later
		.map( ( file ) => moment( file ) )
		.filter( ( start ) => null !== start );
	if ( ! ends.length || ! starts.length ) {
		return null;
	}

	return Math.max( 0, Math.min( ...starts ) - Math.max( ...ends ) );
}

/**
 * The time from one file's end to another's start.
 *
 * @param {Object} earlier The earlier file.
 * @param {Object} later   The later file.
 * @return {?number} Milliseconds, or null if either has no time.
 */
function between( earlier, later ) {
	const end = endOf( earlier );
	const start = moment( later );

	return null === end || null === start ? null : Math.max( 0, start - end );
}

/**
 * When a file ends: a video at its start plus its length, any other when it was taken.
 *
 * @param {Object} file The file.
 * @return {?number} Milliseconds by the clock that took it, or null with no time.
 */
function endOf( file ) {
	const start = moment( file );

	return null === start
		? null
		: start + ( file.metadata?.length ?? 0 ) * 1000;
}

/**
 * When a file was taken.
 *
 * @param {Object} file The file.
 * @return {?number} Milliseconds by the clock that took it, or null with no time.
 */
function moment( file ) {
	return startOf( file.metadata ?? {} );
}

/**
 * Whether a file is a still from the video above it, with only that video's stills between.
 *
 * @param {Object[]} files The catch's files, in order.
 * @param {number}   at    The file's place among them.
 * @return {boolean} Whether it is.
 */
function isFromVideoAbove( files, at ) {
	const video = stillVideoName( files[ at ] );
	if ( ! video ) {
		return false;
	}
	for ( let i = at - 1; i >= 0; i-- ) {
		if (
			'video' === files[ i ].kind &&
			baseName( files[ i ].name ) === video
		) {
			return true;
		}
		if ( stillVideoName( files[ i ] ) !== video ) {
			return false;
		}
	}

	return false;
}
