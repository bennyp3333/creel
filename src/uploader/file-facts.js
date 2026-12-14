/**
 * What creel's uploader reads from a photo before sending it, so the server can say whether creel
 * already has it: when it was taken, the camera's ID for it, and whether it says where it was
 * taken. They're read as the server reads them (see File_Facts), from the EXIF block of a JPEG,
 * PNG or WebP, with ExifReader. Other files give none, and the server still finds a copy by its
 * contents once it arrives.
 *
 * License: GPL-2.0-or-later
 */
import { createReader } from 'exifreader/core';
import { jpeg, png, webp } from 'exifreader/formats';
import {
	DateTimeDigitized,
	DateTimeOriginal,
	GPSLatitude,
	GPSLatitudeRef,
	GPSLongitude,
	GPSLongitudeRef,
	GPSStatus,
	ImageUniqueID,
	SubSecTimeDigitized,
	SubSecTimeOriginal,
} from 'exifreader/tags/exif';

/**
 * How much of a file the facts are read from. A JPEG's EXIF block comes first and fits in 64 KB.
 * A WebP keeps its block after the image, so a large WebP gives no facts until it arrives.
 */
const FACTS_LENGTH = 128 * 1024;

/**
 * Reads only the formats the server reads facts from, and only the tags the facts come from.
 */
const reader = createReader( {
	formats: [ jpeg, png, webp ],
	tags: [
		DateTimeOriginal,
		SubSecTimeOriginal,
		DateTimeDigitized,
		SubSecTimeDigitized,
		ImageUniqueID,
		GPSLatitudeRef,
		GPSLatitude,
		GPSLongitudeRef,
		GPSLongitude,
		GPSStatus,
	],
} );

/**
 * The facts of a file, and what each holds.
 *
 * @typedef {Object} Facts
 * @property {string}  capture_moment When it was taken by the camera's clock, as
 *                                    YYYY-MM-DD HH:MM:SS.hh, or ''.
 * @property {string}  image_id       The camera's ID for it, or ''.
 * @property {boolean} has_position   Whether it says where it was taken.
 */

/**
 * Reads a picked file's facts from its first bytes.
 *
 * @param {Blob} file The file.
 * @return {Promise<Facts>} Its facts.
 */
export async function readFactsOfFile( file ) {
	return readFacts( await file.slice( 0, FACTS_LENGTH ).arrayBuffer() );
}

/**
 * Reads a file's facts from its bytes.
 *
 * @param {ArrayBuffer|Uint8Array} bytes The file, or its first bytes.
 * @return {Promise<Facts>} Its facts; empty for what it doesn't say.
 */
export async function readFacts( bytes ) {
	let tags;
	try {
		tags = await reader.load( bytes, { expanded: false } );
	} catch {
		// Not a photo the server reads facts from.
		tags = {};
	}

	return {
		capture_moment:
			momentOf( tags.DateTimeOriginal, tags.SubSecTimeOriginal ) ||
			momentOf( tags.DateTimeDigitized, tags.SubSecTimeDigitized ),
		image_id: imageIdOf( tags.ImageUniqueID ),
		has_position: hasPosition( tags ),
	};
}

/**
 * A text tag's text, without the spaces and nulls cameras pad it with.
 *
 * @param {{value: unknown}|undefined} tag The tag, as ExifReader reads it.
 * @return {string} The text, or '' if it isn't text.
 */
function textOf( tag ) {
	const value = Array.isArray( tag?.value ) ? tag.value[ 0 ] : tag?.value;

	return 'string' === typeof value
		? value.replace( /^[ \0]+|[ \0]+$/g, '' )
		: '';
}

/**
 * A time tag and its sub-seconds as a moment to the hundredth of a second.
 *
 * @param {Object|undefined} time       The time tag, such as 2026:06:14 06:32:10.
 * @param {Object|undefined} subSeconds Its sub-seconds tag: digits of a second.
 * @return {string} Such as 2026-06-14 06:32:10.47, or '' if there's no valid time.
 */
function momentOf( time, subSeconds ) {
	const parts = textOf( time ).match(
		/^(\d{4}):(\d{2}):(\d{2}) (\d{2}):(\d{2}):(\d{2})$/
	);
	if ( ! parts ) {
		return '';
	}
	const [ , year, month, day, hour, minute, second ] = parts;
	const date = new Date(
		Date.UTC( Number( year ), Number( month ) - 1, Number( day ) )
	);
	if (
		date.getUTCMonth() !== Number( month ) - 1 ||
		date.getUTCDate() !== Number( day ) ||
		Number( hour ) > 23 ||
		Number( minute ) > 59 ||
		Number( second ) > 59
	) {
		return '';
	}

	const digits = textOf( subSeconds );
	const hundredths = /^\d+$/.test( digits )
		? digits.padEnd( 2, '0' ).slice( 0, 2 )
		: '00';

	return `${ year }-${ month }-${ day } ${ hour }:${ minute }:${ second }.${ hundredths }`;
}

/**
 * The camera's ID for an image, if it's a real one: some cameras fill it with zeros.
 *
 * @param {Object|undefined} tag ImageUniqueID as written.
 * @return {string} The ID, or ''.
 */
function imageIdOf( tag ) {
	const id = textOf( tag );

	return '' === id.replace( /^0+|0+$/g, '' ) ||
		! /^[\x21-\x7E][\x20-\x7E]{0,99}$/.test( id )
		? ''
		: id;
}

/**
 * Whether a photo's GPS tags say where it was taken: a whole, valid position that isn't 0, 0,
 * which often means no fix.
 *
 * @param {Object} tags The tags, as ExifReader reads them.
 * @return {boolean} Whether they do.
 */
function hasPosition( tags ) {
	const latitude = coordinate(
		tags.GPSLatitude,
		tags.GPSLatitudeRef,
		'N',
		'S',
		90
	);
	const longitude = coordinate(
		tags.GPSLongitude,
		tags.GPSLongitudeRef,
		'E',
		'W',
		180
	);

	return (
		null !== latitude &&
		null !== longitude &&
		'V' !== textOf( tags.GPSStatus ) &&
		! ( 0 === latitude && 0 === longitude )
	);
}

/**
 * A GPS coordinate in degrees, from its degrees, minutes and seconds and its hemisphere.
 *
 * @param {Object|undefined} tag      The coordinate's tag: up to three rationals.
 * @param {Object|undefined} ref      Its hemisphere's tag.
 * @param {string}           positive The letter of the positive hemisphere (N or E).
 * @param {string}           negative The letter of the negative one (S or W).
 * @param {number}           limit    The largest valid number of degrees.
 * @return {number|null} The coordinate, or null if it isn't valid.
 */
function coordinate( tag, ref, positive, negative, limit ) {
	const parts = Array.isArray( tag?.value ) ? tag.value : [];
	if ( ! parts.length || parts.length > 3 ) {
		return null;
	}
	const numbers = parts.map( ( part ) =>
		Array.isArray( part ) && part[ 1 ] ? part[ 0 ] / part[ 1 ] : NaN
	);
	if ( numbers.some( ( part ) => ! Number.isFinite( part ) || part < 0 ) ) {
		return null;
	}

	const hemisphere = textOf( ref ).toUpperCase();
	if ( hemisphere !== positive && hemisphere !== negative ) {
		return null;
	}
	const degrees = numbers.reduce(
		( sum, part, i ) => sum + part / 60 ** i,
		0
	);

	return degrees <= limit ? degrees : null;
}
