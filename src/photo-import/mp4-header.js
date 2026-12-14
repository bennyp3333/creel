/**
 * A small reader of an MP4 or QuickTime file's movie description (its moov box): when recording
 * ended and how long the clip runs, where it was made, an iPhone's local creation date and a
 * Samsung's UTC offset. It reads as the server reads (Video_File): only the top-level boxes'
 * headers and the movie's description, never the frames, so a big clip is never read into memory.
 *
 * License: GPL-2.0-or-later
 */

/**
 * The biggest movie description read: a clip's, even an hour long, is a few MB.
 */
const LONGEST_DESCRIPTION = 64 * 1024 * 1024;

/**
 * Seconds from 1904, where QuickTime's time starts, to 1970.
 */
const SINCE_1904 = 2082844800;

/**
 * The boxes an MP4 or QuickTime file can start with.
 */
const FIRST_BOXES = [ 'ftyp', 'moov', 'mdat', 'free', 'skip', 'wide', 'pnot' ];

/**
 * The boxes holding other boxes that are looked into within the movie.
 */
const CONTAINERS = [ 'moov', 'trak', 'mdia', 'minf', 'udta', 'edts' ];

/**
 * Metadata keys whose names say they hold a position.
 */
const POSITION_KEY = /location|iso6709|gps/i;

/**
 * What a clip says of itself.
 *
 * @typedef {Object} Movie
 * @property {?number} recorded_until      When recording ended, as phones write the movie's
 *                                         creation time: seconds since 1970 in UTC, or null.
 * @property {number}  length              How long it runs, in seconds, or 0.
 * @property {?Object} position            Where it was made: { latitude, longitude }, or null.
 * @property {string}  apple_creation_date An iPhone's local creation date as written, or ''.
 * @property {string}  samsung_utc_offset  A Samsung's UTC offset as written, or ''.
 */

/**
 * Reads a clip's movie description.
 *
 * @param {Blob} file The clip.
 * @return {Promise<?Movie>} What it says, or null if it isn't an MP4 or QuickTime file with a movie
 *                           that can be read.
 */
export async function readMovie( file ) {
	const read = async ( at, length ) =>
		new Uint8Array( await file.slice( at, at + length ).arrayBuffer() );
	const movie = {
		recorded_until: null,
		length: 0,
		position: null,
		apple_creation_date: '',
		samsung_utc_offset: '',
	};

	let found = false;
	for ( let at = 0, first = true; at + 8 <= file.size; first = false ) {
		const header = await read( at, 16 );
		let size = uint( header, 0, 4 );
		const type = text( header.subarray( 4, 8 ) );
		if ( first && ! FIRST_BOXES.includes( type ) ) {
			return null;
		}
		let headerSize = 8;
		if ( 1 === size ) {
			if ( header.length < 16 ) {
				return null;
			}
			size = uint( header, 8, 8 );
			headerSize = 16;
		} else if ( 0 === size ) {
			size = file.size - at;
		}
		if ( size < headerSize ) {
			return null;
		}

		if ( 'moov' === type ) {
			const contentsSize = size - headerSize;
			if ( contentsSize > LONGEST_DESCRIPTION ) {
				return null;
			}
			const contents = await read( at + headerSize, contentsSize );
			if ( contents.length < contentsSize ) {
				return null;
			}
			walk( contents, movie );
			found = true;
		}
		at += size;
	}

	return found ? movie : null;
}

/**
 * Reads boxes in the movie's description, and the boxes within those that hold others.
 *
 * @param {Uint8Array} bytes The boxes.
 * @param {Movie}      movie What's been read so far.
 */
function walk( bytes, movie ) {
	for ( const [ type, contents ] of boxes( bytes ) ) {
		if ( 'mvhd' === type ) {
			readMovieHeader( contents, movie );
		} else if ( '\xA9xyz' === type ) {
			movie.position ??= iso6709( userDataText( contents ) );
		} else if ( 'loci' === type ) {
			movie.position ??= location3gpp( contents );
		} else if ( 'meta' === type ) {
			readMetadataBox( contents, movie );
		} else if ( CONTAINERS.includes( type ) ) {
			walk( contents, movie );
		}
	}
}

/**
 * Reads the movie's header: when it was made (which phones write when recording ends) and how
 * long it is.
 *
 * @param {Uint8Array} contents The mvhd box's contents.
 * @param {Movie}      movie    What's been read so far.
 */
function readMovieHeader( contents, movie ) {
	let made, timescale, duration;
	if ( 1 === contents[ 0 ] && contents.length >= 32 ) {
		made = uint( contents, 4, 8 );
		timescale = uint( contents, 20, 4 );
		duration = uint( contents, 24, 8 );
	} else if ( contents.length >= 20 ) {
		made = uint( contents, 4, 4 );
		timescale = uint( contents, 12, 4 );
		duration = uint( contents, 16, 4 );
	} else {
		return;
	}

	// No time is written as 0, which is 1904.
	const since1970 = made - SINCE_1904;
	movie.recorded_until = made > 0 && since1970 > 0 ? since1970 : null;
	movie.length = timescale > 0 ? duration / timescale : 0;
}

/**
 * Reads a metadata box: QuickTime's metadata keys and their values, or iTunes-style items.
 *
 * @param {Uint8Array} contents The meta box's contents.
 * @param {Movie}      movie    What's been read so far.
 */
function readMetadataBox( contents, movie ) {
	// QuickTime's meta box has no version and flags, and ISO's has them before its handler.
	const inside =
		'hdlr' === text( contents.subarray( 4, 8 ) )
			? contents
			: contents.subarray( 4 );
	let keys = [];
	for ( const [ type, box ] of boxes( inside ) ) {
		if ( 'keys' === type ) {
			keys = keyNames( box );
		} else if ( 'ilst' === type ) {
			for ( const [ item, itemContents, itemBytes ] of boxes( box ) ) {
				const index = uint( itemBytes, 4, 4 );
				readItem(
					keys[ index ] ?? item,
					itemValue( itemContents ),
					movie
				);
			}
		}
	}
}

/**
 * Reads a metadata item.
 *
 * @param {string} name  Its key's name, or its type for an iTunes-style item (such as ©xyz).
 * @param {string} value Its value as text.
 * @param {Movie}  movie What's been read so far.
 */
function readItem( name, value, movie ) {
	if ( 'com.apple.quicktime.creationdate' === name ) {
		movie.apple_creation_date = value.trim();
	} else if ( 'com.samsung.android.utc_offset' === name ) {
		movie.samsung_utc_offset = value.trim();
	} else if ( '\xA9xyz' === name || POSITION_KEY.test( name ) ) {
		movie.position ??= iso6709( value );
	}
}

/**
 * The boxes among bytes. A box running past the end is cut there.
 *
 * @param {Uint8Array} bytes The bytes.
 * @return {Array<[string, Uint8Array, Uint8Array]>} Each box's type, its contents, and the whole
 *                                                   box.
 */
function boxes( bytes ) {
	const found = [];
	for ( let at = 0, size; at + 8 <= bytes.length; at += size ) {
		size = uint( bytes, at, 4 );
		let headerSize = 8;
		if ( 1 === size && at + 16 <= bytes.length ) {
			size = uint( bytes, at + 8, 8 );
			headerSize = 16;
		} else if ( 0 === size ) {
			size = bytes.length - at;
		}
		if ( size < headerSize ) {
			break;
		}
		found.push( [
			text( bytes.subarray( at + 4, at + 8 ) ),
			bytes.subarray( at + headerSize, at + size ),
			bytes.subarray( at, at + size ),
		] );
	}

	return found;
}

/**
 * The names in a keys box, by their place from 1, as metadata items refer to them.
 *
 * @param {Uint8Array} contents The keys box's contents.
 * @return {string[]} The names.
 */
function keyNames( contents ) {
	const names = [];
	const count = contents.length >= 8 ? uint( contents, 4, 4 ) : 0;
	for (
		let i = 1, at = 8, size;
		i <= count && at + 8 <= contents.length;
		i++, at += size
	) {
		size = uint( contents, at, 4 );
		if ( size < 8 ) {
			break;
		}
		names[ i ] = text( contents.subarray( at + 8, at + size ) );
	}

	return names;
}

/**
 * A metadata item's value: its data box's, after the type and locale.
 *
 * @param {Uint8Array} contents The item's contents.
 * @return {string} The value.
 */
function itemValue( contents ) {
	const data = boxes( contents ).find( ( [ type ] ) => 'data' === type );

	return data ? text( data[ 1 ].subarray( 8 ) ) : '';
}

/**
 * QuickTime user data text: its length and language, then the text.
 *
 * @param {Uint8Array} contents The box's contents.
 * @return {string} The text.
 */
function userDataText( contents ) {
	return contents.length < 4
		? ''
		: text( contents.subarray( 4, 4 + uint( contents, 0, 2 ) ) );
}

/**
 * A 3GPP location box's position, in fixed-point degrees.
 *
 * @param {Uint8Array} contents The loci box's contents.
 * @return {?Object} The position, or null.
 */
function location3gpp( contents ) {
	// The version and flags, the language, then the place's name up to its nul, and its role.
	const nameEnd = contents.indexOf( 0, 6 );
	if ( -1 === nameEnd || contents.length < nameEnd + 10 ) {
		return null;
	}
	const signed = ( fixed ) =>
		( fixed >= 0x80000000 ? fixed - 0x100000000 : fixed ) / 65536;

	return validPosition(
		signed( uint( contents, nameEnd + 6, 4 ) ),
		signed( uint( contents, nameEnd + 2, 4 ) )
	);
}

/**
 * A position written as ISO 6709 text: degrees (±DD.D±DDD.D), degrees and minutes
 * (±DDMM.M±DDDMM.M) or degrees, minutes and seconds (±DDMMSS.S±DDDMMSS.S), then an altitude or
 * not, ending with a slash.
 *
 * @param {string} value The text.
 * @return {?Object} The position, or null.
 */
function iso6709( value ) {
	const parts = value.match(
		/^\s*([+-])(\d{6}|\d{4}|\d{2})(\.\d+)?([+-])(\d{7}|\d{5}|\d{3})(\.\d+)?(?=[+-]|\/|CRS|\s*$)/
	);
	if ( ! parts ) {
		return null;
	}

	return validPosition(
		sexagesimal( parts[ 2 ], parts[ 3 ] ?? '', 2 ) *
			( '-' === parts[ 1 ] ? -1 : 1 ),
		sexagesimal( parts[ 5 ], parts[ 6 ] ?? '', 3 ) *
			( '-' === parts[ 4 ] ? -1 : 1 )
	);
}

/**
 * Degrees from ISO 6709's digits.
 *
 * @param {string} whole    The digits before the decimal point: degrees, then minutes and seconds.
 * @param {string} fraction The decimal point and the digits after it, or ''.
 * @param {number} width    How many digits the degrees take: 2 for latitude, 3 for longitude.
 * @return {number} The degrees.
 */
function sexagesimal( whole, fraction, width ) {
	const rest = whole.slice( width );
	if ( '' === rest ) {
		return Number( whole + fraction );
	}

	const parts = rest.match( /\d{2}/g );

	return parts.reduce(
		( degrees, part, i ) =>
			degrees +
			Number( part + ( i === parts.length - 1 ? fraction : '' ) ) /
				60 ** ( i + 1 ),
		Number( whole.slice( 0, width ) )
	);
}

/**
 * A position, if it's a valid one that isn't 0, 0, which often means no fix.
 *
 * @param {number} latitude  Its latitude.
 * @param {number} longitude Its longitude.
 * @return {?Object} The position, or null.
 */
function validPosition( latitude, longitude ) {
	if (
		! Number.isFinite( latitude ) ||
		! Number.isFinite( longitude ) ||
		Math.abs( latitude ) > 90 ||
		Math.abs( longitude ) > 180 ||
		( 0 === latitude && 0 === longitude )
	) {
		return null;
	}

	// As the server keeps them.
	const rounded = ( degrees ) => Math.round( degrees * 1e7 ) / 1e7;

	return { latitude: rounded( latitude ), longitude: rounded( longitude ) };
}

/**
 * A big-endian whole number.
 *
 * @param {Uint8Array} bytes The bytes.
 * @param {number}     at    Where it starts.
 * @param {number}     size  How many bytes it takes: 2, 4 or 8.
 * @return {number} The number (past 2^53, not exact, which no box size reaches).
 */
function uint( bytes, at, size ) {
	let value = 0;
	for ( let i = 0; i < size; i++ ) {
		value = value * 256 + ( bytes[ at + i ] ?? 0 );
	}

	return value;
}

/**
 * Bytes as text, one character per byte, as box types and these values are written.
 *
 * @param {Uint8Array} bytes The bytes.
 * @return {string} The text.
 */
function text( bytes ) {
	return String.fromCharCode( ...bytes );
}
