/**
 * creel's uploader: sends files to creel's uploads routes in pieces, one file at a time. Before
 * sending a file it asks the server whether creel already has it, and skips it if so; and whether
 * an unfinished upload of it can resume, and from where. A failed piece is tried again by itself,
 * pausing longer each time, from the last piece the server holds; after that the file waits for
 * Retry. On a site without ffmpeg, it draws a clip's poster in the browser once the clip is in,
 * and sends it before it says the clip is done; where the browser can't, creel's placeholder stays.
 *
 * It knows nothing of the page or of HTTP: it's given the server as five calls (see the server
 * option) and the drawing of a frame, so it's tested against fakes.
 *
 * License: GPL-2.0-or-later
 */
import { readFactsOfFile } from './file-facts';
import { frameOfFile } from './poster-frame';

/**
 * The size of the pieces the server takes, used when resuming an upload started on an earlier
 * visit. A new upload is told its size by the server.
 */
export const PIECE_SIZE = 16 * 1024 * 1024;

/**
 * Whether a file is on its way: waiting its turn, being checked or being sent. A file is otherwise
 * done, skipped as creel already has it, refused by the server, failed after its tries (it can be
 * retried) or cancelled.
 *
 * @param {Object} item The file's item.
 * @return {boolean} Whether it's on its way; leaving the page would stop it.
 */
export const isUnderway = ( item ) =>
	[ 'waiting', 'checking', 'uploading' ].includes( item.state );

/**
 * Whether a file can be cancelled: it's on its way, or it failed and waits for Retry. A clip that
 * is in, whose poster is on its way, can't be.
 *
 * @param {Object} item The file's item.
 * @return {boolean} Whether it can be cancelled.
 */
export const mayCancel = ( item ) =>
	( isUnderway( item ) && ! item.added ) || 'failed' === item.state;

/**
 * Pauses before a try: 2, 4, then 8 seconds.
 *
 * @param {number} attempt The try being paused for: 1 for the first one again.
 * @return {Promise<void>} Resolves when it's time.
 */
const pause = ( attempt ) =>
	new Promise( ( resolve ) => setTimeout( resolve, 1000 * 2 ** attempt ) );

/**
 * Draws a clip's frame in the browser, as a JPEG (see frameOfFile()).
 *
 * @callback DrawFrame
 * @param {File}   file The clip.
 * @param {number} at   Where the frame is, in seconds from the start.
 * @return {Promise<Blob|null>} The frame, or null if the browser can't show the clip.
 */

/**
 * Makes an uploader.
 *
 * Errors the server's calls throw are objects with the HTTP status (0 when there was no answer),
 * the error's code and message, and, for a piece sent past what the server holds, how much it holds
 * (received).
 *
 * @param {Object}                             options
 * @param {Object}                             options.server      The uploads routes:
 *                                                                 check( target, files ) answers { files: [ { existing, fills_position, resume } ] };
 *                                                                 start( target, { name, size, type, modified } ) answers { upload, received, piece_size };
 *                                                                 send( upload, offset, piece, { signal, onProgress } ) answers { upload, received, size, added? },
 *                                                                 telling onProgress( bytes ) how much of the piece has left;
 *                                                                 cancel( upload ) gives up an unfinished upload;
 *                                                                 poster( video, time, frame ) makes a frame drawn in the browser, a JPEG, a video's poster,
 *                                                                 and answers { poster, url }.
 * @param {Object|((item: Object) => Object)}  options.target      What files join: { record } for a catch, or
 *                                                                 { new_catch: true } for a new draft catch for each;
 *                                                                 import: true as well for photo import, which skips
 *                                                                 a file creel has on any catch. Or a function that
 *                                                                 gives a file's target from its item, asked before
 *                                                                 each try.
 * @param {(file: File) => Promise<Object>}    [options.readFacts] Reads a file's facts:
 *                                                                 { capture_moment, image_id, has_position }.
 * @param {DrawFrame}                          [options.drawFrame] Draws a clip's frame at a time, as a JPEG.
 * @param {number}                             [options.retries]   How many times a file is tried again by itself.
 * @param {(attempt: number) => Promise<void>} [options.wait]      Pauses before a try.
 * @param {(item: Object) => void}             [options.onChange]  Called with a file's item whenever it changes.
 * @return {Object} The uploader: add( files ), retry( item ), cancel( item ), idle() and its items.
 */
export function createUploader( {
	server,
	target,
	readFacts = readFactsOfFile,
	drawFrame = frameOfFile,
	retries = 3,
	wait = pause,
	onChange = () => {},
} ) {
	const items = [];
	let running = null;

	/**
	 * Tells that an item changed.
	 *
	 * @param {Object} item The item.
	 */
	const changed = ( item ) => onChange( item );

	/**
	 * Sends the waiting files, one at a time, until none is left.
	 */
	const work = () => {
		// With nothing to send, the loop below would end before it's kept as running, and stay so.
		if ( ! items.some( ( each ) => 'waiting' === each.state ) ) {
			return;
		}
		running ??= ( async () => {
			let item;
			while (
				( item = items.find( ( each ) => 'waiting' === each.state ) )
			) {
				await send( item );
			}
			running = null;
		} )();
	};

	/**
	 * Sends a file, trying again by itself when it fails along the way.
	 *
	 * @param {Object} item The file's item.
	 */
	const send = async ( item ) => {
		for ( let attempt = 0; ; attempt++ ) {
			if ( attempt > 0 ) {
				item.retrying = attempt;
				changed( item );
				await wait( attempt );
				if ( 'cancelled' === item.state ) {
					return;
				}
			}

			try {
				await tryToSend( item );
				item.retrying = 0;
				item.message = '';

				return;
			} catch ( error ) {
				if ( 'cancelled' === item.state ) {
					return;
				}
				item.message = error?.message ?? '';
				if ( ! mayTryAgain( error ) || attempt >= retries ) {
					item.retrying = 0;
				}
				if ( ! mayTryAgain( error ) ) {
					item.code = error?.code ?? '';
					item.state = 'refused';
					changed( item );

					return;
				}
				if ( attempt >= retries ) {
					item.state = 'failed';
					changed( item );

					return;
				}
			}
		}
	};

	/**
	 * Checks a file with the server, then sends what the server doesn't hold of it yet.
	 *
	 * @param {Object} item The file's item.
	 */
	const tryToSend = async ( item ) => {
		item.state = 'checking';
		if ( 'function' === typeof target ) {
			item.target = { ...target( item ) };
		}
		changed( item );
		item.facts ??= await factsOf( item.file );
		const description = {
			name: item.name,
			size: item.size,
			modified: item.file.lastModified,
		};
		const [ answer ] = (
			await server.check( item.target, [
				{ ...description, ...item.facts },
			] )
		).files;
		if ( 'cancelled' === item.state ) {
			return;
		}

		const existing = answer.existing;
		if (
			existing &&
			( item.target.new_catch ||
				item.target.import ||
				existing.record === item.target.record )
		) {
			if ( ! answer.fills_position ) {
				item.existing = existing;
				item.state = 'skipped';
				changed( item );

				return;
			}
			// A copy that says where it was taken still fills its catch's empty position.
			item.target = { record: existing.record };
		}

		if ( answer.resume ) {
			item.upload = answer.resume.upload;
			item.received = answer.resume.received;
			item.sent = item.received;
		} else {
			const started = await server.start( item.target, {
				...description,
				type: item.file.type,
			} );
			if ( 'cancelled' === item.state ) {
				server.cancel( started.upload ).catch( () => {} );

				return;
			}
			item.upload = started.upload;
			item.received = started.received;
			item.sent = item.received;
			item.pieceSize = started.piece_size ?? item.pieceSize;
		}
		item.state = 'uploading';
		changed( item );

		while ( 'uploading' === item.state ) {
			item.controller = new AbortController();
			// An upload the server holds whole but never finished, as when its last answer was lost,
			// is finished by sending its last byte again: the server takes no empty piece.
			const from = Math.max(
				0,
				Math.min( item.received, item.size - 1 )
			);
			let answered;
			try {
				answered = await server.send(
					item.upload,
					from,
					item.file.slice( from, from + item.pieceSize ),
					{
						signal: item.controller.signal,
						onProgress: ( bytes ) => onTheWay( item, bytes ),
					}
				);
			} catch ( error ) {
				item.sent = item.received;
				if (
					409 === error?.status &&
					Number.isInteger( error.received )
				) {
					// The server holds another amount: carry on from where its copy ends.
					item.received = error.received;
					item.sent = item.received;
					continue;
				}
				throw error;
			}
			if ( 'cancelled' === item.state ) {
				// A file whose last piece was on its way arrived all the same: it's told, so its copy
				// can be let go of.
				if ( answered.added ) {
					item.added = answered.added;
					changed( item );
				}

				return;
			}

			item.received = answered.received;
			item.sent = item.received;
			if ( answered.added ) {
				item.upload = null;
				item.added = answered.added;
				item.added = await withPoster( item.file, item.added );
				item.state = 'done';
			}
			changed( item );
		}
	};

	/**
	 * Sends a clip's poster, drawn in the browser, where the server asks for one, as a site
	 * without ffmpeg does. The clip is in all the same: without a frame, creel's placeholder stays,
	 * and the angler can pick one with Change poster.
	 *
	 * @param {File}   file  The clip.
	 * @param {Object} added What the server added (see send).
	 * @return {Promise<Object>} The same, with the new poster's address once it's sent.
	 */
	const withPoster = async ( file, added ) => {
		if ( ! Number.isFinite( added.poster_at ) ) {
			return added;
		}
		try {
			const frame = await drawFrame( file, added.poster_at );
			if ( ! frame ) {
				return added;
			}
			const made = await server.poster(
				added.attachment,
				added.poster_at,
				frame
			);

			return { ...added, poster: made.url };
		} catch {
			return added;
		}
	};

	/**
	 * Counts the bytes of a piece on their way as sent, and tells so as each whole percent of the
	 * file goes, not at every step the browser reports.
	 *
	 * @param {Object} item  The file's item.
	 * @param {number} bytes How much of the piece has left.
	 */
	const onTheWay = ( item, bytes ) => {
		if ( 'uploading' !== item.state ) {
			return;
		}
		const percent = ( sent ) =>
			Math.floor( ( 100 * sent ) / ( item.size || 1 ) );
		const before = percent( item.sent );
		item.sent = Math.min( item.size, item.received + bytes );
		if ( percent( item.sent ) !== before ) {
			changed( item );
		}
	};

	/**
	 * Reads a file's facts, or none if they can't be read.
	 *
	 * @param {File} file The file.
	 * @return {Promise<Object>} Its facts.
	 */
	const factsOf = async ( file ) => {
		let facts = {};
		try {
			facts = ( await readFacts( file ) ) ?? {};
		} catch {
			// A file whose facts can't be read is still sent; the server reads it again.
		}

		return {
			capture_moment: facts.capture_moment ?? '',
			image_id: facts.image_id ?? '',
			has_position: Boolean( facts.has_position ),
		};
	};

	return {
		items,

		/**
		 * Adds files to send, after those already waiting.
		 *
		 * @param {Iterable<File>} files The files.
		 * @return {Object[]} Their items: file, name, size, state, received (bytes the server holds),
		 *     sent (those and the bytes of the piece on its way), message (why it was refused or
		 *     failed, or why it's being tried again), code (the
		 *     server's code for a refusal, such as creel_upload_too_big), retrying (the
		 *     try it's pausing for, or 0), existing (the copy creel already has, for a
		 *     skipped file) and added (what the server added: attachment, record, duplicate, filled).
		 */
		add( files ) {
			const added = Array.from( files, ( file ) => ( {
				file,
				name: file.name,
				size: file.size,
				state: 'waiting',
				received: 0,
				sent: 0,
				message: '',
				code: '',
				retrying: 0,
				existing: null,
				added: null,
				target: 'function' === typeof target ? null : { ...target },
				upload: null,
				pieceSize: PIECE_SIZE,
			} ) );
			items.push( ...added );
			added.forEach( changed );
			work();

			return added;
		},

		/**
		 * Tries a failed file again, from the last piece the server holds.
		 *
		 * @param {Object} item The file's item.
		 */
		retry( item ) {
			if ( 'failed' !== item.state ) {
				return;
			}
			item.state = 'waiting';
			item.message = '';
			changed( item );
			work();
		},

		/**
		 * Cancels a file that's waiting, being sent or failed, and gives up what the server holds of it.
		 *
		 * @param {Object} item The file's item.
		 */
		cancel( item ) {
			if ( ! mayCancel( item ) ) {
				return;
			}
			item.state = 'cancelled';
			item.controller?.abort();
			if ( item.upload ) {
				server.cancel( item.upload ).catch( () => {} );
				item.upload = null;
			}
			changed( item );
		},

		/**
		 * Waits until no file is being sent or waiting.
		 *
		 * @return {Promise<void>} Resolves once the uploader is idle.
		 */
		async idle() {
			while ( running ) {
				await running;
			}
		},
	};
}

/**
 * Whether a failure may pass if the file is tried again: no answer, a timeout, too many requests,
 * a server error, or an upload the server no longer holds, which starts again.
 *
 * @param {Object} error What the server's call threw.
 * @return {boolean} Whether to try again.
 */
function mayTryAgain( error ) {
	const status = Number.isInteger( error?.status ) ? error.status : 0;

	return (
		0 === status ||
		408 === status ||
		429 === status ||
		status >= 500 ||
		'creel_no_such_upload' === error?.code
	);
}
