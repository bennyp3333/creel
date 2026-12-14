/**
 * Made-up photos for the uploader's tests: the bytes a camera writes around the image, with an EXIF
 * block holding what's asked for. Every value is made up; never use a real photo or position.
 *
 * License: GPL-2.0-or-later
 */

const ASCII = 2;
const SHORT = 3;
const LONG = 4;
const RATIONAL = 5;

/**
 * What a made-up photo's EXIF block holds.
 *
 * @typedef {Object} MadeUpFacts
 * @property {string}  [taken]        DateTimeOriginal, such as 2026:06:14 06:32:10.
 * @property {string}  [subSeconds]   SubSecTimeOriginal, such as 47.
 * @property {string}  [offset]       OffsetTimeOriginal, such as -05:00.
 * @property {string}  [digitized]    DateTimeDigitized.
 * @property {string}  [imageId]      ImageUniqueID.
 * @property {number}  [latitude]     Where it was taken: south is negative.
 * @property {number}  [longitude]    West is negative.
 * @property {string}  [gpsStatus]    GPSStatus: A for a fix, V for none.
 * @property {boolean} [littleEndian] Whether the EXIF block is little-endian, as many phones write it.
 */

/**
 * A made-up JPEG.
 *
 * @param {MadeUpFacts & {xmpFirst?: boolean}} photo What its EXIF block holds, and whether an XMP
 *                                                   block, another APP1 segment, comes first.
 * @return {Uint8Array} Its bytes.
 */
export function madeUpJpeg( { xmpFirst = false, ...facts } = {} ) {
	const exifSegment = segment( 0xe1, [
		...[ 0x45, 0x78, 0x69, 0x66, 0, 0 ],
		...exifBlock( facts ),
	] );
	const xmp = xmpFirst
		? segment( 0xe1, [
				...ascii( 'http://ns.adobe.com/xap/1.0/\0' ),
				...ascii( '<x:xmpmeta/>' ),
			] )
		: [];

	return Uint8Array.from( [
		0xff,
		0xd8,
		...segment( 0xe0, ascii( 'JFIF\0\x01\x01\0\0\x01\0\x01\0\0' ) ),
		...xmp,
		...exifSegment,
		// The image data, made up, then the end.
		0xff,
		0xda,
		0,
		2,
		...new Array( 32 ).fill( 0x5a ),
		0xff,
		0xd9,
	] );
}

/**
 * A made-up PNG of one pixel, with its EXIF block in an eXIf chunk before the image data.
 *
 * @param {MadeUpFacts} facts What its EXIF block holds.
 * @return {Uint8Array} Its bytes.
 */
export function madeUpPng( facts = {} ) {
	return Uint8Array.from( [
		...[ 0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a ],
		// One pixel wide and high, 8-bit colour.
		...pngChunk( 'IHDR', [ 0, 0, 0, 1, 0, 0, 0, 1, 8, 2, 0, 0, 0 ] ),
		...pngChunk( 'eXIf', exifBlock( facts ) ),
		...pngChunk( 'IDAT', new Array( 12 ).fill( 0x5a ) ),
		...pngChunk( 'IEND', [] ),
	] );
}

/**
 * A made-up WebP of one pixel, with its EXIF block in an EXIF chunk after the image data, where
 * WebP keeps it.
 *
 * @param {MadeUpFacts} facts What its EXIF block holds.
 * @return {Uint8Array} Its bytes.
 */
export function madeUpWebp( facts = {} ) {
	const chunks = [
		// Extended format, saying an EXIF chunk follows, on a canvas of one pixel.
		...riffChunk( 'VP8X', [ 0x08, 0, 0, 0, 0, 0, 0, 0, 0, 0 ] ),
		...riffChunk( 'VP8L', [ 0x2f, ...new Array( 11 ).fill( 0x5a ) ] ),
		...riffChunk( 'EXIF', exifBlock( facts ) ),
	];

	return Uint8Array.from( [
		...ascii( 'RIFF' ),
		...number( 4 + chunks.length, 4, true ),
		...ascii( 'WEBP' ),
		...chunks,
	] );
}

/**
 * A made-up photo's EXIF block: a TIFF structure.
 *
 * @param {MadeUpFacts} facts What it holds.
 * @return {number[]} Its bytes.
 */
function exifBlock( {
	taken,
	subSeconds,
	offset,
	digitized,
	imageId,
	latitude,
	longitude,
	gpsStatus,
	littleEndian = false,
} ) {
	const exif = [];
	if ( undefined !== taken ) {
		exif.push( [ 0x9003, ASCII, taken ] );
	}
	if ( undefined !== digitized ) {
		exif.push( [ 0x9004, ASCII, digitized ] );
	}
	if ( undefined !== offset ) {
		exif.push( [ 0x9011, ASCII, offset ] );
	}
	if ( undefined !== subSeconds ) {
		exif.push( [ 0x9291, ASCII, subSeconds ] );
	}
	if ( undefined !== imageId ) {
		exif.push( [ 0xa420, ASCII, imageId ] );
	}

	const gps = [];
	if ( undefined !== latitude ) {
		gps.push( [ 0x0001, ASCII, latitude < 0 ? 'S' : 'N' ] );
		gps.push( [ 0x0002, RATIONAL, sexagesimal( latitude ) ] );
	}
	if ( undefined !== longitude ) {
		gps.push( [ 0x0003, ASCII, longitude < 0 ? 'W' : 'E' ] );
		gps.push( [ 0x0004, RATIONAL, sexagesimal( longitude ) ] );
	}
	if ( undefined !== gpsStatus ) {
		gps.push( [ 0x0009, ASCII, gpsStatus ] );
	}

	return tiffBlock(
		[ [ 0x010f, ASCII, 'Made-up Camera Co' ] ],
		exif,
		gps,
		littleEndian
	);
}

/**
 * Bytes that aren't a photo at all.
 *
 * @return {Uint8Array} Some bytes.
 */
export function notAPhoto() {
	return Uint8Array.from( ascii( 'Made-up notes, not a photo.' ) );
}

/**
 * A JPEG segment.
 *
 * @param {number}   marker Its marker's second byte, such as 0xe1 for APP1.
 * @param {number[]} data   Its data.
 * @return {number[]} Its bytes.
 */
function segment( marker, data ) {
	const length = data.length + 2;

	return [ 0xff, marker, Math.floor( length / 256 ), length % 256, ...data ];
}

/**
 * A PNG chunk, with its checksum.
 *
 * @param {string}   type Its four-letter type.
 * @param {number[]} data Its data.
 * @return {number[]} Its bytes.
 */
function pngChunk( type, data ) {
	const checked = [ ...ascii( type ), ...data ];

	return [
		...number( data.length, 4, false ),
		...checked,
		...number( crc32( checked ), 4, false ),
	];
}

/**
 * A RIFF chunk, as WebP is made of, padded to an even length.
 *
 * @param {string}   type Its four-letter type.
 * @param {number[]} data Its data.
 * @return {number[]} Its bytes.
 */
function riffChunk( type, data ) {
	return [
		...ascii( type ),
		...number( data.length, 4, true ),
		...data,
		...( data.length % 2 ? [ 0 ] : [] ),
	];
}

/**
 * The CRC-32 checksum PNG chunks end with.
 *
 * @param {number[]} bytes What it's of.
 * @return {number} The checksum.
 */
function crc32( bytes ) {
	let crc = 0xffffffff;
	for ( const byte of bytes ) {
		crc = ( crc ^ byte ) >>> 0; // eslint-disable-line no-bitwise -- A checksum is bitwise.
		for ( let bit = 0; bit < 8; bit++ ) {
			// eslint-disable-next-line no-bitwise -- As above.
			crc = crc & 1 ? ( crc >>> 1 ) ^ 0xedb88320 : crc >>> 1;
		}
	}

	return ( crc ^ 0xffffffff ) >>> 0; // eslint-disable-line no-bitwise -- As above.
}

/**
 * Text as bytes.
 *
 * @param {string} text The text.
 * @return {number[]} Its bytes.
 */
function ascii( text ) {
	return Array.from( text, ( character ) => character.charCodeAt( 0 ) );
}

/**
 * Degrees as EXIF writes them: degrees, minutes and seconds to the hundredth.
 *
 * @param {number} degrees The coordinate.
 * @return {number[][]} Three rationals, as [numerator, denominator].
 */
function sexagesimal( degrees ) {
	const whole = Math.floor( Math.abs( degrees ) );
	const minutes = Math.floor( ( Math.abs( degrees ) - whole ) * 60 );
	const seconds = ( Math.abs( degrees ) - whole - minutes / 60 ) * 3600;

	return [
		[ whole, 1 ],
		[ minutes, 1 ],
		[ Math.round( seconds * 100 ), 100 ],
	];
}

/**
 * A TIFF structure with a first directory and, if they have tags, EXIF and GPS directories.
 *
 * @param {Array[]} first        The first directory's tags, as [tag, type, value].
 * @param {Array[]} exif         The EXIF directory's tags.
 * @param {Array[]} gps          The GPS directory's tags.
 * @param {boolean} littleEndian Whether numbers are little-endian.
 * @return {number[]} Its bytes.
 */
function tiffBlock( first, exif, gps, littleEndian ) {
	const encoded = ( tags ) =>
		tags.map( ( [ tag, type, value ] ) => [
			tag,
			type,
			...encode( type, value, littleEndian ),
		] );
	const directories = [ encoded( first ) ];
	const pointers = [];
	if ( exif.length ) {
		pointers.push( 0x8769 );
		directories.push( encoded( exif ) );
	}
	if ( gps.length ) {
		pointers.push( 0x8825 );
		directories.push( encoded( gps ) );
	}
	// The first directory points at the others: LONG offsets, filled in once they're placed.
	for ( const pointer of pointers ) {
		directories[ 0 ].push( [ pointer, LONG, 1, [ 0, 0, 0, 0 ] ] );
	}
	for ( const directory of directories ) {
		directory.sort( ( a, b ) => a[ 0 ] - b[ 0 ] );
	}

	const sizeOf = ( directory ) =>
		2 +
		directory.length * 12 +
		4 +
		directory.reduce(
			( sum, [ , , , bytes ] ) =>
				sum +
				( bytes.length > 4 ? bytes.length + ( bytes.length % 2 ) : 0 ),
			0
		);
	const offsets = [];
	let next = 8;
	for ( const directory of directories ) {
		offsets.push( next );
		next += sizeOf( directory );
	}
	pointers.forEach( ( pointer, i ) => {
		const entry = directories[ 0 ].find( ( [ tag ] ) => tag === pointer );
		entry[ 3 ] = number( offsets[ i + 1 ], 4, littleEndian );
	} );

	const bytes = [
		...( littleEndian ? [ 0x49, 0x49 ] : [ 0x4d, 0x4d ] ),
		...number( 42, 2, littleEndian ),
		...number( 8, 4, littleEndian ),
	];
	directories.forEach( ( directory, i ) => {
		let data = offsets[ i ] + 2 + directory.length * 12 + 4;
		const values = [];
		bytes.push( ...number( directory.length, 2, littleEndian ) );
		for ( const [ tag, type, count, value ] of directory ) {
			bytes.push(
				...number( tag, 2, littleEndian ),
				...number( type, 2, littleEndian ),
				...number( count, 4, littleEndian )
			);
			if ( value.length <= 4 ) {
				bytes.push(
					...value,
					...new Array( 4 - value.length ).fill( 0 )
				);
			} else {
				bytes.push( ...number( data, 4, littleEndian ) );
				const padded = value.length % 2 ? [ ...value, 0 ] : value;
				values.push( ...padded );
				data += padded.length;
			}
		}
		bytes.push( 0, 0, 0, 0, ...values );
	} );

	return bytes;
}

/**
 * A tag's value as bytes, with its count.
 *
 * @param {number}  type         Its type.
 * @param {unknown} value        Text, or rationals as [numerator, denominator].
 * @param {boolean} littleEndian Whether numbers are little-endian.
 * @return {Array} Its count and bytes.
 */
function encode( type, value, littleEndian ) {
	if ( ASCII === type ) {
		const text = ascii( `${ value }\0` );

		return [ text.length, text ];
	}
	if ( SHORT === type ) {
		return [ 1, number( value, 2, littleEndian ) ];
	}

	return [
		value.length,
		value.flatMap( ( [ numerator, denominator ] ) => [
			...number( numerator, 4, littleEndian ),
			...number( denominator, 4, littleEndian ),
		] ),
	];
}

/**
 * A whole number as bytes.
 *
 * @param {number}  value        The number.
 * @param {number}  size         How many bytes.
 * @param {boolean} littleEndian Whether the least significant byte comes first.
 * @return {number[]} Its bytes.
 */
function number( value, size, littleEndian ) {
	const bytes = [];
	for ( let i = size - 1; i >= 0; i-- ) {
		bytes.push( Math.floor( value / 256 ** i ) % 256 );
	}

	return littleEndian ? bytes.reverse() : bytes;
}
