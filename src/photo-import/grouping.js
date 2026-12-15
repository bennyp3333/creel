/**
 * Photo import's grouping rule: which of the files picked in one upload make one catch.
 *
 * A file taken within the gap (5 minutes unless the angler changes it) of the one before goes into
 * the same catch, and a video spans its start to its end. A still, which the owner's phone names
 * <video name>(n).jpg, always joins its video's catch, when its video is in the same upload;
 * otherwise it's grouped by its own time. A file with no time makes a catch of its own. Grouping
 * never looks beyond the files it's given: one upload.
 *
 * A catch's time is its earliest file's, and its position comes from the first file with GPS.
 *
 * License: GPL-2.0-or-later
 */

/**
 * The gap, in minutes, unless the angler changes it.
 */
export const DEFAULT_GAP = 5;

/**
 * A still's name: its video's name without the extension, then (n), as a JPEG.
 */
const STILL_NAME = /^(.+)\((\d+)\)\.jpe?g$/i;

/**
 * A group of files: one catch.
 *
 * @typedef {Object} Group
 * @property {Object[]} files    Its files, in the order taken: each video followed by its stills.
 * @property {string}   time     Its earliest file's capture moment, or '' if no file has one.
 * @property {?Object}  position Its first file's position that has one, or null.
 */

/**
 * Groups files into catches.
 *
 * @param {Object[]} files         The files: each with a name, a kind (photo or video), a
 *                                 capture_moment (YYYY-MM-DD HH:MM:SS.hh, or ''), a length in
 *                                 seconds and a position (or null), as the metadata reader gives.
 * @param {Object}   [options]
 * @param {number}   [options.gap] The gap in minutes.
 * @return {Group[]} The groups, in the order taken, then those with no time.
 */
export function groupFiles( files, { gap = DEFAULT_GAP } = {} ) {
	const stillsOf = new Map();
	const videos = new Map(
		files
			.filter( ( each ) => 'video' === each.kind )
			.map( ( video ) => [ baseName( video.name ), video ] )
	);
	const rest = [];
	for ( const each of files ) {
		const video = videos.get( stillVideoName( each ) );
		if ( video ) {
			stillsOf.set( video, [ ...( stillsOf.get( video ) ?? [] ), each ] );
		} else {
			rest.push( each );
		}
	}

	const timed = rest
		.filter( ( each ) => null !== startOf( each ) )
		.sort( ( a, b ) => startOf( a ) - startOf( b ) );
	const chains = [];
	let reach = -Infinity;
	for ( const each of timed ) {
		if ( startOf( each ) - reach > gap * 60 * 1000 || ! chains.length ) {
			chains.push( [] );
			reach = -Infinity;
		}
		chains[ chains.length - 1 ].push( each );
		reach = Math.max( reach, startOf( each ) + each.length * 1000 );
	}
	for ( const each of rest ) {
		if ( null === startOf( each ) ) {
			chains.push( [ each ] );
		}
	}

	return chains.map( ( chain ) => {
		const inOrder = chain.flatMap( ( each ) => [
			each,
			...( stillsOf.get( each ) ?? [] ).sort(
				( a, b ) => stillNumber( a ) - stillNumber( b )
			),
		] );
		const times = inOrder
			.map( ( each ) => each.capture_moment )
			.filter( Boolean )
			.sort();

		return {
			files: inOrder,
			time: times[ 0 ] ?? '',
			position:
				inOrder.find( ( each ) => each.position )?.position ?? null,
		};
	} );
}

/**
 * When a file was taken, as a number to measure gaps with.
 *
 * @param {Object} file The file.
 * @return {?number} Milliseconds since 1970 by the clock that took it, or null with no time.
 */
export function startOf( file ) {
	const parts = ( file.capture_moment ?? '' ).match(
		/^(\d{4})-(\d{2})-(\d{2}) (\d{2}):(\d{2}):(\d{2})\.(\d{2})$/
	);
	if ( ! parts ) {
		return null;
	}
	const [ year, month, day, hour, minute, second, hundredths ] = parts
		.slice( 1 )
		.map( Number );

	return Date.UTC(
		year,
		month - 1,
		day,
		hour,
		minute,
		second,
		hundredths * 10
	);
}

/**
 * A file's name without its extension, in lower case.
 *
 * @param {string} name The name.
 * @return {string} The name without its extension.
 */
export function baseName( name ) {
	return name.replace( /\.[^.]*$/, '' ).toLowerCase();
}

/**
 * The name of the video a still was taken from, if it's named as one.
 *
 * @param {Object} file The file.
 * @return {?string} The video's name without its extension, in lower case, or null.
 */
export function stillVideoName( file ) {
	const parts = 'photo' === file.kind ? file.name.match( STILL_NAME ) : null;

	return parts ? parts[ 1 ].toLowerCase() : null;
}

/**
 * A still's number: n in <video name>(n).jpg.
 *
 * @param {Object} still The still.
 * @return {number} Its number.
 */
function stillNumber( still ) {
	return Number( still.name.match( STILL_NAME )[ 2 ] );
}
