/**
 * Photo import's metadata reader: what each picked file says of when and where it was taken, read
 * in the browser so files are grouped, and copies creel already has are skipped, before anything is
 * sent. It reads as the server reads (File_Facts), which reads each file again once it arrives and
 * wins any disagreement.
 *
 * Photos are read with ExifReader. Videos are read by a small reader of an MP4 or QuickTime file's
 * movie description, which finds when recording started and how long it ran, falling back to the
 * date and time in the file's name as Android phones name clips.
 *
 * License: GPL-2.0-or-later
 */
import { FACTS_LENGTH, offsetText, readFacts } from '../uploader/file-facts';
import { readMovie } from './mp4-header';

/**
 * The biggest photo read whole, for formats that may keep their EXIF block anywhere (PNG, WebP,
 * HEIC). A bigger one is read only as far as this.
 */
const LONGEST_PHOTO = 64 * 1024 * 1024;

/**
 * What a file says, as the reader gives it.
 *
 * @typedef {Object} Metadata
 * @property {string}  kind           photo, video, or other for a file that's neither.
 * @property {string}  capture_moment When it was taken (a video: when recording started), by the
 *                                    clock at the water, as YYYY-MM-DD HH:MM:SS.hh, or ''.
 * @property {string}  utc_offset     That clock's offset from UTC, as ±HH:MM, or ''.
 * @property {string}  image_id       The camera's ID for a photo, or ''.
 * @property {boolean} has_position   Whether it says where it was taken.
 * @property {?Object} position       Where: { latitude, longitude } in degrees, or null.
 * @property {number}  length         How long a video runs, in seconds; 0 for a photo.
 */

/**
 * Reads what a picked file says.
 *
 * @param {File}   file               The file.
 * @param {Object} [options]
 * @param {string} [options.timeZone] The site's time zone (such as Europe/London, or +02:00), for a
 *                                    clip whose clock's offset isn't known.
 * @return {Promise<Metadata>} What it says; empty for what it doesn't.
 */
export async function readMetadata( file, { timeZone = 'UTC' } = {} ) {
	const kind = kindOf( file );
	const none = {
		kind,
		capture_moment: '',
		utc_offset: '',
		image_id: '',
		has_position: false,
		position: null,
		length: 0,
	};
	if ( 'photo' === kind ) {
		const length =
			// A JPEG's EXIF block comes first.
			'image/jpeg' === typeOf( file ) ? FACTS_LENGTH : LONGEST_PHOTO;
		const facts = await readFacts(
			new Uint8Array( await file.slice( 0, length ).arrayBuffer() )
		);

		return { ...none, ...facts };
	}
	if ( 'video' === kind ) {
		const movie = await readMovie( file );
		const [ moment, offset ] = videoStart( movie, file.name, timeZone );

		return {
			...none,
			capture_moment: moment,
			utc_offset: offset,
			has_position: Boolean( movie?.position ),
			position: movie?.position ?? null,
			length: movie?.length ?? 0,
		};
	}

	return none;
}

/**
 * When a clip's recording started, by the clock at the water, as the server works it out
 * (File_Facts::of_video()). An iPhone's local creation date is used as it is. Otherwise it's when
 * recording ended (as Android phones write the movie's creation time, in UTC) less the clip's
 * length, turned into local time with a Samsung's UTC offset; or else the time in the file's name
 * (YYYYMMDD_HHMMSS, already local, with no offset); or else that start in the site's time zone,
 * with no offset. A time zone is never worked out from where the clip was made.
 *
 * @param {?Object} movie    What the clip's movie description says, or null.
 * @param {string}  name     The file's name.
 * @param {string}  timeZone The site's time zone.
 * @return {string[]} The moment, as YYYY-MM-DD HH:MM:SS.hh, and its offset, each '' if not known.
 */
function videoStart( movie, name, timeZone ) {
	const iphone = isoDateTime( movie?.apple_creation_date ?? '' );
	if ( iphone ) {
		return iphone;
	}

	// In hundredths of a second since 1970, UTC.
	const started =
		null === ( movie?.recorded_until ?? null )
			? null
			: movie.recorded_until * 100 - Math.round( movie.length * 100 );
	const offset = offsetText( movie?.samsung_utc_offset ?? '' );
	if ( null !== started && offset ) {
		return [ localMoment( started, offsetSeconds( offset ) ), offset ];
	}

	const named = namedMoment( name );
	if ( named ) {
		return [ named, '' ];
	}

	if ( null !== started ) {
		return [
			localMoment(
				started,
				offsetThere( timeZone, Math.floor( started / 100 ) )
			),
			'',
		];
	}

	return [ '', '' ];
}

/**
 * A local date and time with its offset, as ISO 8601 writes it (such as
 * 2026-06-14T07:32:10-0400, as iPhones do).
 *
 * @param {string} value The text.
 * @return {?string[]} The moment and its offset as ±HH:MM, or null if the text isn't one.
 */
function isoDateTime( value ) {
	const parts = value
		.trim()
		.match(
			/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2}):(\d{2})(?:\.(\d+))?(Z|[+-]\d{2}:?\d{2})$/
		);
	if ( ! parts ) {
		return null;
	}
	const [ , year, month, day, hour, minute, second, fraction = '', zone ] =
		parts;
	const offset = 'Z' === zone ? '+00:00' : offsetText( zone );
	if ( ! isDateTime( year, month, day, hour, minute, second ) || ! offset ) {
		return null;
	}

	return [
		`${ year }-${ month }-${ day } ${ hour }:${ minute }:${ second }.${ fraction
			.padEnd( 2, '0' )
			.slice( 0, 2 ) }`,
		offset,
	];
}

/**
 * The local time in a clip's name, as Android phones name them: 20260614_073210.mp4, or
 * VID_20260614_073210.mp4 on older ones. A Pixel's PXL_ names are in UTC, so they don't count.
 *
 * @param {string} name The file's name.
 * @return {string} The moment, or '' if the name holds none.
 */
function namedMoment( name ) {
	const parts = name.match(
		/^(?:VID_)?(\d{4})(\d{2})(\d{2})_(\d{2})(\d{2})(\d{2})(?!\d)/
	);
	if ( ! parts || ! isDateTime( ...parts.slice( 1 ) ) ) {
		return '';
	}
	const [ , year, month, day, hour, minute, second ] = parts;

	return `${ year }-${ month }-${ day } ${ hour }:${ minute }:${ second }.00`;
}

/**
 * A moment in UTC as the local time at an offset.
 *
 * @param {number} hundredths The moment, in hundredths of a second since 1970, UTC.
 * @param {number} east       The offset, in seconds east of UTC.
 * @return {string} Such as 2026-06-14 07:32:13.97.
 */
function localMoment( hundredths, east ) {
	const local = hundredths + east * 100;
	const date = new Date( Math.floor( local / 100 ) * 1000 );
	const pad = ( value ) => String( value ).padStart( 2, '0' );

	return `${ date.getUTCFullYear() }-${ pad( date.getUTCMonth() + 1 ) }-${ pad(
		date.getUTCDate()
	) } ${ pad( date.getUTCHours() ) }:${ pad( date.getUTCMinutes() ) }:${ pad(
		date.getUTCSeconds()
	) }.${ pad( ( ( local % 100 ) + 100 ) % 100 ) }`;
}

/**
 * An offset as ±HH:MM, in seconds east of UTC.
 *
 * @param {string} offset The offset.
 * @return {number} The seconds.
 */
function offsetSeconds( offset ) {
	const seconds =
		Number( offset.slice( 1, 3 ) ) * 3600 +
		Number( offset.slice( 4, 6 ) ) * 60;

	return '-' === offset[ 0 ] ? -seconds : seconds;
}

/**
 * A time zone's offset from UTC at a moment.
 *
 * @param {string} timeZone The time zone: a name, such as Europe/London, or a fixed offset, such
 *                          as +02:00, as WordPress gives a site's.
 * @param {number} seconds  The moment, in seconds since 1970.
 * @return {number} The offset, in seconds east of UTC.
 */
function offsetThere( timeZone, seconds ) {
	const fixed = offsetText( timeZone );
	if ( fixed ) {
		return offsetSeconds( fixed );
	}

	let parts;
	try {
		parts = Object.fromEntries(
			new Intl.DateTimeFormat( 'en-US', {
				timeZone,
				hourCycle: 'h23',
				year: 'numeric',
				month: 'numeric',
				day: 'numeric',
				hour: 'numeric',
				minute: 'numeric',
				second: 'numeric',
			} )
				.formatToParts( new Date( seconds * 1000 ) )
				.map( ( { type, value } ) => [ type, Number( value ) ] )
		);
	} catch {
		// A time zone the browser doesn't know: UTC, as the server would take an unknown one.
		return 0;
	}

	return (
		Date.UTC(
			parts.year,
			parts.month - 1,
			parts.day,
			parts.hour,
			parts.minute,
			parts.second
		) /
			1000 -
		seconds
	);
}

/**
 * Whether a date and time's parts are a real date and time.
 *
 * @param {...string} parts The year, month, day, hour, minute and second.
 * @return {boolean} Whether they are.
 */
function isDateTime( ...parts ) {
	const [ year, month, day, hour, minute, second ] = parts.map( Number );
	const date = new Date( Date.UTC( year, month - 1, day ) );

	return (
		date.getUTCMonth() === month - 1 &&
		date.getUTCDate() === day &&
		hour <= 23 &&
		minute <= 59 &&
		second <= 59
	);
}

/**
 * A file's type, from what the browser says or else from its name, as a browser on a PC that can't
 * show HEIC may not know its type.
 *
 * @param {File} file The file.
 * @return {string} Its type, such as image/jpeg, or ''.
 */
export function typeOf( file ) {
	if ( file.type ) {
		return file.type.toLowerCase();
	}
	const extension = file.name.split( '.' ).pop().toLowerCase();

	return (
		{
			jpg: 'image/jpeg',
			jpeg: 'image/jpeg',
			png: 'image/png',
			gif: 'image/gif',
			webp: 'image/webp',
			heic: 'image/heic',
			heif: 'image/heif',
			mp4: 'video/mp4',
			mov: 'video/quicktime',
		}[ extension ] ?? ''
	);
}

/**
 * Whether a file is a photo or a video.
 *
 * @param {File} file The file.
 * @return {string} photo, video or other.
 */
export function kindOf( file ) {
	const type = typeOf( file );
	if ( type.startsWith( 'image/' ) ) {
		return 'photo';
	}

	return type.startsWith( 'video/' ) ? 'video' : 'other';
}
