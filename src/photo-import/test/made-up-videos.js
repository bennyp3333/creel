/**
 * Made-up videos for photo import's tests: the boxes of an MP4 or QuickTime file that describe the
 * movie, as phones write them, around made-up frames. Every value is made up; never use a real clip
 * or position.
 *
 * License: GPL-2.0-or-later
 */

/**
 * Seconds from 1904, where QuickTime's time starts, to 1970.
 */
const SINCE_1904 = 2082844800;

/**
 * What a made-up clip's movie description holds.
 *
 * @typedef {Object} MadeUpClip
 * @property {number}  [recordedUntil]     When recording ended, in seconds since 1970 (UTC), written
 *                                         as the movie's creation time; 0 writes none.
 * @property {number}  [length]            How long it runs, in seconds.
 * @property {string}  [samsungUtcOffset]  A Samsung phone's offset, such as -0400.
 * @property {string}  [appleCreationDate] An iPhone's local creation date, such as
 *                                         2026-06-14T07:32:10-0400.
 * @property {string}  [xyz]               A position in the user data's ©xyz, such as
 *                                         +12.3456-045.6789/.
 * @property {boolean} [movieLast]         Whether the movie's description comes after the frames,
 *                                         as many phones write it.
 * @property {number}  [frames]            How many bytes of made-up frames.
 */

/**
 * A made-up clip.
 *
 * @param {MadeUpClip} clip What it holds.
 * @return {Uint8Array} Its bytes.
 */
export function madeUpClip( {
	recordedUntil = 0,
	length = 30,
	samsungUtcOffset,
	appleCreationDate,
	xyz,
	movieLast = false,
	frames = 64,
} = {} ) {
	const made = recordedUntil ? recordedUntil + SINCE_1904 : 0;
	const timescale = 1000;
	const movieHeader = box( 'mvhd', [
		// Version 0 and its flags, when it was made and changed, the timescale and the duration.
		...number( 0, 4 ),
		...number( made, 4 ),
		...number( made, 4 ),
		...number( timescale, 4 ),
		...number( Math.round( length * timescale ), 4 ),
		...new Array( 80 ).fill( 0 ),
	] );

	const items = [];
	if ( undefined !== samsungUtcOffset ) {
		items.push( [ 'com.samsung.android.utc_offset', samsungUtcOffset ] );
	}
	if ( undefined !== appleCreationDate ) {
		items.push( [ 'com.apple.quicktime.creationdate', appleCreationDate ] );
	}
	const metadata = items.length
		? box( 'meta', [
				...box( 'hdlr', [
					...number( 0, 8 ),
					...ascii( 'mdta' ),
					...number( 0, 12 ),
					0,
				] ),
				...box( 'keys', [
					...number( 0, 4 ),
					...number( items.length, 4 ),
					...items.flatMap( ( [ name ] ) => [
						...number( 8 + name.length, 4 ),
						...ascii( 'mdta' ),
						...ascii( name ),
					] ),
				] ),
				...box(
					'ilst',
					items.flatMap( ( [ , value ], i ) =>
						box(
							number( i + 1, 4 ),
							box( 'data', [
								...number( 1, 4 ),
								...number( 0, 4 ),
								...ascii( value ),
							] )
						)
					)
				),
			] )
		: [];
	const userData =
		undefined !== xyz
			? box( 'udta', [
					...box( '\xA9xyz', [
						...number( xyz.length, 2 ),
						...number( 0x15c7, 2 ),
						...ascii( xyz ),
					] ),
				] )
			: [];

	const movie = box( 'moov', [ ...movieHeader, ...metadata, ...userData ] );
	const media = box( 'mdat', new Array( frames ).fill( 0x5a ) );

	return Uint8Array.from( [
		...box( 'ftyp', [
			...ascii( 'isom' ),
			...number( 0, 4 ),
			...ascii( 'isommp42' ),
		] ),
		...( movieLast ? [ ...media, ...movie ] : [ ...movie, ...media ] ),
	] );
}

/**
 * A box: its size, its type and its contents.
 *
 * @param {string|number[]} type     Its type: four characters, or four bytes.
 * @param {number[]}        contents Its contents.
 * @return {number[]} Its bytes.
 */
function box( type, contents ) {
	return [
		...number( 8 + contents.length, 4 ),
		...( 'string' === typeof type ? ascii( type ) : type ),
		...contents,
	];
}

/**
 * Text as bytes, one per character (so \xA9 is one byte, as in ©xyz).
 *
 * @param {string} text The text.
 * @return {number[]} Its bytes.
 */
function ascii( text ) {
	return Array.from( text, ( character ) => character.charCodeAt( 0 ) );
}

/**
 * A whole number as big-endian bytes.
 *
 * @param {number} value The number.
 * @param {number} size  How many bytes.
 * @return {number[]} Its bytes.
 */
function number( value, size ) {
	const bytes = [];
	for ( let i = size - 1; i >= 0; i-- ) {
		bytes.push( Math.floor( value / 256 ** i ) % 256 );
	}

	return bytes;
}
