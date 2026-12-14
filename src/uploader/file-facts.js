/**
 * What creel's uploader reads from a photo before sending it, so the server can say whether creel
 * already has it: when it was taken, the camera's ID for it, and whether it says where it was
 * taken; and, for photo import, the offset of the clock that took it and where. They're read as
 * the server reads them (see File_Facts), from the EXIF block of a JPEG, PNG, WebP or HEIC, with
 * ExifReader. Other files give none, and the server still finds a copy by its contents once it
 * arrives.
 *
 * License: GPL-2.0-or-later
 */
import { createReader } from 'exifreader/core';
import { heic, jpeg, png, webp } from 'exifreader/formats';
import {
	DateTimeDigitized,
	DateTimeOriginal,
	GPSLatitude,
	GPSLatitudeRef,
	GPSLongitude,
	GPSLongitudeRef,
	GPSStatus,
	ImageUniqueID,
	OffsetTimeDigitized,
	OffsetTimeOriginal,
	SubSecTimeDigitized,
	SubSecTimeOriginal,
} from 'exifreader/tags/exif';

/**
 * How much of a file the facts are read from. A JPEG's EXIF block comes first and fits in 64 KB.
 * A WebP keeps its block after the image, so a large WebP gives no facts until it arrives.
 */
export const FACTS_LENGTH = 128 * 1024;

/**
 * Reads only the formats the server reads facts from, and only the tags the facts come from.
 */
const reader = createReader( {
	formats: [ jpeg, png, webp, heic ],
	tags: [
		DateTimeOriginal,
		SubSecTimeOriginal,
		OffsetTimeOriginal,
		DateTimeDigitized,
		SubSecTimeDigitized,
		OffsetTimeDigitized,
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
 * @property {string}  utc_offset     The offset of that clock from UTC, as ±HH:MM, or ''.
 * @property {string}  image_id       The camera's ID for it, or ''.
 * @property {boolean} has_position   Whether it says where it was taken.
 * @property {?Object} position       Where: { latitude, longitude } in degrees, or null.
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

	// The moment the photo was taken, or else when it was digitized, each with its own offset.
	let moment = momentOf( tags.DateTimeOriginal, tags.SubSecTimeOriginal );
	let offset = offsetOf( tags.OffsetTimeOriginal );
	if ( ! moment ) {
		moment = momentOf( tags.DateTimeDigitized, tags.SubSecTimeDigitized );
		offset = offsetOf( tags.OffsetTimeDigitized );
	}
	const position = positionOf( tags );

	return {
		capture_moment: moment,
		utc_offset: moment ? offset : '',
		image_id: imageIdOf( tags.ImageUniqueID ),
		has_position: null !== position,
		position,
	};
}

/**
 * An offset tag's value, such as -05:00, as the server reads it.
 *
 * @param {Object|undefined} tag The tag.
 * @return {string} The offset as ±HH:MM, or '' if it isn't a valid one.
 */
function offsetOf( tag ) {
	return offsetText( textOf( tag ) );
}

/**
 * An offset written ±HH:MM or ±HHMM, as ±HH:MM, as the server reads offsets.
 *
 * @param {string} value The offset as written.
 * @return {string} The offset, or '' if it isn't a valid one.
 */
export function offsetText( value ) {
	const parts = value.trim().match( /^([+-])(\d{2}):?(\d{2})$/ );
	if ( ! parts || Number( parts[ 2 ] ) > 14 || Number( parts[ 3 ] ) > 59 ) {
		return '';
	}

	return `${ parts[ 1 ] }${ parts[ 2 ] }:${ parts[ 3 ] }`;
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
 * The camera's ID for an image, if it's a real one: 128 bits in hex, as EXIF defines it. Some
 * cameras fill it with zeros. Samsung phones write a camera model code ("F50XLPE00SM"), the same in
 * every photo, which would make each photo a copy of the last.
 *
 * @param {Object|undefined} tag ImageUniqueID as written.
 * @return {string} The ID, or ''.
 */
function imageIdOf( tag ) {
	const id = textOf( tag );

	return '' === id.replace( /^0+|0+$/g, '' ) ||
		! /^[0-9A-Fa-f]{32}$/.test( id )
		? ''
		: id;
}

/**
 * Where a photo's GPS tags say it was taken: a whole, valid position that isn't 0, 0, which often
 * means no fix.
 *
 * @param {Object} tags The tags, as ExifReader reads them.
 * @return {?{latitude: number, longitude: number}} The position, or null if they don't say.
 */
function positionOf( tags ) {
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

	if (
		null === latitude ||
		null === longitude ||
		'V' === textOf( tags.GPSStatus ) ||
		( 0 === latitude && 0 === longitude )
	) {
		return null;
	}

	return {
		latitude:
			'S' === textOf( tags.GPSLatitudeRef ).toUpperCase()
				? -latitude
				: latitude,
		longitude:
			'W' === textOf( tags.GPSLongitudeRef ).toUpperCase()
				? -longitude
				: longitude,
	};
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
