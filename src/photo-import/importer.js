/**
 * Photo import's upload: the files the angler picked, grouped into catches by the grouping rule
 * and sent one at a time through creel's uploader, each straight into its group's draft catch.
 *
 * Before anything is sent, each file's metadata is read in the browser, files creel won't take
 * are set aside (videos over the size limit, videos without ffmpeg, HEIC where the server can't
 * convert it, other kinds), and the server is asked which files it already has. A file creel has
 * is skipped, on the catch it's on, unless it would fill that catch's empty position. A group's
 * catch is the catch of its first file that has one: a file already in creel on a draft catch, or
 * the first file to arrive, which the server puts into a new draft catch. So closing the page loses
 * nothing that arrived, and picking the same files again carries on where it stopped; but a late
 * file never joins a published catch.
 *
 * The server reads each file again as it arrives, and its reading is saved. Where it disagrees
 * with the browser's, the server's wins and the files are grouped again, so the files still to
 * send go to the right catch.
 *
 * It knows nothing of the page or of HTTP, so it's tested against a fake server.
 *
 * License: GPL-2.0-or-later
 */
import { createUploader } from '../uploader/uploader';
import { DEFAULT_GAP, groupFiles } from './grouping';
import { kindOf, readMetadata as readFileMetadata, typeOf } from './metadata';

/**
 * The most files the server checks in one request.
 */
const CHECKED_AT_ONCE = 1000;

/**
 * What the server read from a file that can differ from the browser's reading.
 */
const SERVER_FACTS = [
	'capture_moment',
	'utc_offset',
	'image_id',
	'has_position',
];

/**
 * Makes an import.
 *
 * @param {Object}                          options
 * @param {Object}                          options.server         The uploads routes, as the uploader takes them.
 * @param {Object}                          options.site           What the site takes: types (such as image/jpeg), heic and
 *                                                                 videos (whether it converts HEIC and has ffmpeg), and
 *                                                                 videoLimit (the biggest clip, in bytes); and timeZone.
 * @param {(file: File) => Promise<Object>} [options.readMetadata] Reads a file's metadata (see
 *                                                                 metadata.js).
 * @param {Object}                          [options.uploader]     More of the uploader's options, such as retries.
 * @param {(upload: Object) => void}        [options.onChange]     Called whenever a file or the groups change.
 * @return {Object} The import: start( files, { gap } ), retry( file ), and its files and groups.
 */
export function createImport( {
	server,
	site,
	readMetadata = ( file ) =>
		readFileMetadata( file, { timeZone: site.timeZone } ),
	uploader: uploaderOptions = {},
	onChange = () => {},
} ) {
	const upload = {
		/**
		 * The files picked, in the order picked: each with its name, size, kind, metadata, status
		 * (see statusOf()), message (why it was refused or failed), catch (the catch it's in, or
		 * would fill, or 0), joinable (whether its group's other files may join that catch: it
		 * arrived there, or the catch is a draft), title (that catch's title, if known) and
		 * received (bytes sent).
		 */
		files: [],

		/**
		 * The groups, in the order taken: each with its files, time, position and catch (see
		 * catchOf(), or 0 until one arrives).
		 */
		groups: [],

		start,
		retry,
	};
	let gap = DEFAULT_GAP;
	const byFile = new Map();

	const uploader = createUploader( {
		server,
		target: ( item ) => targetOf( byFile.get( item.file ) ),
		readFacts: async ( file ) => byFile.get( file )?.metadata ?? {},
		...uploaderOptions,
		onChange: ( item ) => {
			const file = byFile.get( item.file );
			if ( file ) {
				follow( file, item );
			}
		},
	} );

	/**
	 * Tells that the import changed.
	 */
	const changed = () => onChange( upload );

	/**
	 * Picks up where a file's upload stands.
	 *
	 * @param {Object} file The import's file.
	 * @param {Object} item The uploader's item for it.
	 */
	function follow( file, item ) {
		file.received = item.received;
		file.message = item.message;
		if ( 'done' === item.state ) {
			file.catch = item.added.record;
			file.joinable =
				! item.added.duplicate || Boolean( item.added.draft );
			file.title = item.added.title ?? file.title;
			file.status = item.added.duplicate ? 'in-creel' : 'added';
			heedTheServer( file, item.added.facts );
		} else if ( 'skipped' === item.state ) {
			file.catch = item.existing.record;
			file.joinable = Boolean( item.existing.draft );
			file.title = item.existing.title ?? '';
			file.status = 'in-creel';
		} else if ( 'refused' === item.state ) {
			file.status = refusalOf( file, item.code );
		} else {
			file.status = item.state;
		}
		changed();
	}

	/**
	 * Takes the server's reading of a file over the browser's, and groups the files again if they
	 * differ.
	 *
	 * @param {Object}  file  The import's file.
	 * @param {?Object} facts What the server read, if it said.
	 */
	function heedTheServer( file, facts ) {
		if ( ! facts ) {
			return;
		}
		const read = { ...file.metadata };
		for ( const fact of SERVER_FACTS ) {
			if ( undefined !== facts[ fact ] ) {
				read[ fact ] = facts[ fact ];
			}
		}
		if ( 'video' === file.kind && facts.length ) {
			// WordPress gives a clip's length in whole seconds.
			read.length =
				Math.abs( facts.length - read.length ) >= 1
					? facts.length
					: read.length;
		}
		if ( ! read.has_position ) {
			read.position = null;
		} else if ( undefined !== facts.latitude ) {
			read.position = {
				latitude: facts.latitude,
				longitude: facts.longitude,
			};
		}
		const differs = Object.keys( read ).some(
			( key ) =>
				JSON.stringify( read[ key ] ) !==
				JSON.stringify( file.metadata[ key ] )
		);
		if ( differs ) {
			file.metadata = read;
			regroup();
		}
	}

	/**
	 * Groups the files that are grouped (those creel takes) again.
	 */
	function regroup() {
		const grouped = upload.files.filter( ( file ) => file.grouped );
		upload.groups = groupFiles(
			grouped.map( ( file ) => ( {
				...file.metadata,
				name: file.name,
				file,
			} ) ),
			{ gap }
		).map( ( group ) => {
			const files = group.files.map( ( each ) => each.file );

			return {
				files,
				time: group.time,
				position: group.position,
				get catch() {
					return catchOf( this );
				},
			};
		} );
	}

	/**
	 * A group's catch: that of its first file whose catch its other files may join, unless an
	 * earlier group has that catch already, as when the server's reading moved a file that had
	 * arrived into a later group. So groups never share a catch.
	 *
	 * @param {Object} group The group.
	 * @return {number} The catch, or 0 for none yet.
	 */
	function catchOf( group ) {
		const taken = new Set();
		for ( const each of upload.groups ) {
			const own =
				each.files.find(
					( file ) =>
						file.joinable && file.catch && ! taken.has( file.catch )
				)?.catch ?? 0;
			if ( each === group ) {
				return own;
			}
			taken.add( own );
		}

		return 0;
	}

	/**
	 * What a file joins as its turn comes: the catch it would fill, or its group's catch, or else a
	 * new draft catch.
	 *
	 * @param {Object} file The import's file.
	 * @return {Object} Its target, as the uploader takes it.
	 */
	function targetOf( file ) {
		const record =
			file.catch ||
			upload.groups.find( ( group ) => group.files.includes( file ) )
				?.catch;

		return record
			? { record, import: true }
			: { new_catch: true, import: true };
	}

	/**
	 * Why a file is set aside before it's sent, if it is.
	 *
	 * @param {Object} file The import's file.
	 * @return {string} too-big, no-videos, no-heic or refused; or '' if it's sent.
	 */
	function setAside( file ) {
		if ( 'video' === file.kind ) {
			if ( ! site.videos ) {
				return 'no-videos';
			}
			if ( file.size > site.videoLimit ) {
				return 'too-big';
			}
		}
		if ( isHeic( file ) && ! site.heic ) {
			return 'no-heic';
		}

		return site.types.includes( typeOf( file.file ) ) ? '' : 'refused';
	}

	/**
	 * The status of a file the server refused, by its reason.
	 *
	 * @param {Object} file The import's file.
	 * @param {string} code The server's code for the refusal.
	 * @return {string} Its status.
	 */
	function refusalOf( file, code ) {
		if ( 'creel_upload_too_big' === code ) {
			return 'too-big';
		}
		if ( 'creel_upload_type' === code ) {
			if ( 'video' === file.kind ) {
				return 'no-videos';
			}
			if ( isHeic( file ) ) {
				return 'no-heic';
			}
		}

		return 'refused';
	}

	/**
	 * Whether a file is a HEIC photo.
	 *
	 * @param {Object} file The import's file.
	 * @return {boolean} Whether it is.
	 */
	function isHeic( file ) {
		return [ 'image/heic', 'image/heif' ].includes( typeOf( file.file ) );
	}

	/**
	 * Asks the server which files creel already has, and whether each would fill its catch's empty
	 * position. A failed check is passed over: the uploader asks again for each file.
	 *
	 * @param {Object[]} files The import's files.
	 */
	async function checkWithServer( files ) {
		for ( let at = 0; at < files.length; at += CHECKED_AT_ONCE ) {
			const some = files.slice( at, at + CHECKED_AT_ONCE );
			let answer;
			try {
				answer = await server.check(
					{ new_catch: true },
					some.map( ( file ) => ( {
						name: file.name,
						size: file.size,
						modified: file.file.lastModified,
						capture_moment: file.metadata.capture_moment,
						image_id: file.metadata.image_id,
						has_position: file.metadata.has_position,
					} ) )
				);
			} catch {
				continue;
			}
			some.forEach( ( file, i ) => {
				const existing = answer.files[ i ]?.existing;
				if ( ! existing ) {
					return;
				}
				file.catch = existing.record;
				file.joinable = Boolean( existing.draft );
				file.title = existing.title ?? '';
				if ( ! answer.files[ i ].fills_position ) {
					file.status = 'in-creel';
				}
			} );
		}
	}

	/**
	 * Starts the import: reads, groups, checks and sends the files picked.
	 *
	 * @param {Iterable<File>} picked        The files picked.
	 * @param {Object}         [options]
	 * @param {number}         [options.gap] The grouping gap, in minutes.
	 * @return {Promise<void>} Resolves once no file is on its way.
	 */
	async function start( picked, { gap: given = DEFAULT_GAP } = {} ) {
		gap = given;
		upload.files = Array.from( picked, ( file, key ) => ( {
			key,
			file,
			name: file.name,
			size: file.size,
			kind: kindOf( file ),
			metadata: null,
			status: 'reading',
			message: '',
			catch: 0,
			joinable: false,
			title: '',
			received: 0,
			grouped: false,
			item: null,
		} ) );
		changed();

		for ( const file of upload.files ) {
			const aside = setAside( file );
			if ( aside ) {
				file.status = aside;
				continue;
			}
			try {
				file.metadata = await readMetadata( file.file );
			} catch {
				// Sent all the same, with no time: if its bytes can't be read either, it fails there,
				// with Retry.
				file.metadata = {
					kind: file.kind,
					capture_moment: '',
					utc_offset: '',
					image_id: '',
					has_position: false,
					position: null,
					length: 0,
				};
			}
			file.grouped = true;
		}
		regroup();
		const grouped = upload.files.filter( ( file ) => file.grouped );
		await checkWithServer( grouped );
		for ( const file of grouped ) {
			if ( 'reading' === file.status ) {
				file.status = 'waiting';
			}
		}
		changed();

		const toSend = upload.groups
			.flatMap( ( group ) => group.files )
			.filter( ( file ) => 'waiting' === file.status );
		for ( const file of toSend ) {
			byFile.set( file.file, file );
		}
		uploader
			.add( toSend.map( ( file ) => file.file ) )
			.forEach( ( item, i ) => {
				toSend[ i ].item = item;
			} );
		await uploader.idle();
	}

	/**
	 * Tries a failed file again, from the last piece the server holds.
	 *
	 * @param {Object} file The import's file.
	 * @return {Promise<void>} Resolves once no file is on its way.
	 */
	async function retry( file ) {
		if ( file.item ) {
			uploader.retry( file.item );
		}
		await uploader.idle();
	}

	return upload;
}
