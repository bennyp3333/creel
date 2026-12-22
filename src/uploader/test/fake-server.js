/**
 * A fake of creel's uploads routes, and photo import's routes, for the uploader's and photo
 * import's tests. It keeps uploads and catches in memory and follows the server's rules: pieces
 * from where the server's copy ends, an upload resumable by the same file on its way to the same
 * catch, files found again by when they were taken or their image ID, and a catch left with no
 * files by a group fix deleted. It can be told to fail, or to hold the files sent until let go.
 *
 * License: GPL-2.0-or-later
 */

/**
 * A fake server.
 *
 * @param {Object}                               options
 * @param {number}                               [options.pieceSize]    The piece size it asks for.
 * @param {number}                               [options.progressStep] How many bytes at a time it
 *                                                                      says of a piece on its way,
 *                                                                      or the whole piece at once.
 * @param {(name: string) => (Object|undefined)} [options.readFile]     What the server reads from a
 *                                                                      file once it arrives, by its
 *                                                                      name: the facts it answers
 *                                                                      with, or undefined for none.
 * @param {(name: string) => string[]}           [options.noticesFor]   What the server tells of a
 *                                                                      file once it arrives, by its
 *                                                                      name, such as that some
 *                                                                      browsers can't play a clip.
 * @param {(name: string) => (number|null)}      [options.posterAtFor]  Where the browser is to take
 *                                                                      a file's poster once it
 *                                                                      arrives, by its name, as a
 *                                                                      server without ffmpeg says
 *                                                                      for a clip: null for none.
 * @return {Object} The server, as the uploader takes it, with what the tests look at.
 */
export function fakeServer( {
	pieceSize = 4,
	progressStep = Infinity,
	readFile = () => undefined,
	noticesFor = () => [],
	posterAtFor = () => null,
} = {} ) {
	const uploads = new Map();
	const stored = [];
	const failures = [];
	const calls = [];
	let nextUpload = 1;
	let nextAttachment = 100;
	let nextCatch = 500;
	let nextSession = 900;
	const positions = new Set();
	const published = new Set();
	const deleted = new Set();
	const sessions = [];
	let holding = null;

	/**
	 * Deletes the catches given that hold no file now, as a group fix does.
	 *
	 * @param {number[]} records The catches the fix took files from.
	 * @return {number[]} Those deleted.
	 */
	const deleteEmptied = ( records ) => {
		const emptied = [ ...new Set( records ) ].filter(
			( record ) => ! stored.some( ( photo ) => photo.record === record )
		);
		emptied.forEach( ( record ) => deleted.add( record ) );

		return emptied;
	};

	/**
	 * Moves files into a catch.
	 *
	 * @param {number[]} attachments The files.
	 * @param {number}   record      The catch.
	 * @return {number[]} The catches deleted.
	 */
	const moveInto = ( attachments, record ) => {
		const from = [];
		for ( const photo of stored ) {
			if ( attachments.includes( photo.attachment ) ) {
				from.push( photo.record );
				photo.record = record;
			}
		}

		return deleteEmptied( from.filter( ( each ) => each !== record ) );
	};

	/**
	 * Fails a call if the test asked for it.
	 *
	 * @param {string} method The call.
	 */
	const failIfAsked = ( method ) => {
		const failure = failures.findIndex(
			( asked ) => asked.method === method && asked.times > 0
		);
		if ( -1 === failure ) {
			return;
		}
		failures[ failure ].times--;
		throw { ...failures[ failure ].error };
	};

	/**
	 * Takes a piece, as the server does.
	 *
	 * @param {string} upload The upload.
	 * @param {number} offset Where the piece starts.
	 * @param {Blob}   piece  The piece.
	 * @return {Promise<Object>} The answer.
	 */
	async function receive( upload, offset, piece ) {
		const bytes = [ ...new Uint8Array( await piece.arrayBuffer() ) ];
		calls.push( [ 'send', upload, offset, bytes.length ] );
		failIfAsked( 'send' );
		const held = uploads.get( upload );
		if ( ! held ) {
			throw {
				status: 404,
				code: 'creel_no_such_upload',
				message: 'There is no such upload.',
			};
		}
		if ( offset > held.bytes.length ) {
			throw {
				status: 409,
				code: 'creel_upload_offset',
				message: 'The server holds less of this file.',
				received: held.bytes.length,
			};
		}
		if ( 0 === bytes.length || offset + bytes.length > held.size ) {
			throw {
				status: 400,
				code: 'creel_upload_piece',
				message:
					'A piece must hold at least one byte and end within the file.',
			};
		}
		held.bytes = [ ...held.bytes.slice( 0, offset ), ...bytes ];
		if ( held.bytes.length < held.size ) {
			return { upload, received: held.bytes.length, size: held.size };
		}

		uploads.delete( upload );
		// A file on its way to a catch a fix deleted goes into a new draft catch.
		const record =
			held.record && ! deleted.has( held.record )
				? held.record
				: nextCatch++;
		const facts = readFile( held.name );
		const photo = {
			attachment: nextAttachment++,
			record,
			name: held.name,
			bytes: held.bytes,
			...( facts ?? {} ),
		};
		stored.push( photo );

		return {
			upload,
			received: held.size,
			size: held.size,
			added: {
				attachment: photo.attachment,
				record,
				duplicate: false,
				filled: {},
				...( facts ? { facts } : {} ),
				notices: noticesFor( held.name ),
				...posterOf( photo ),
			},
		};
	}

	/**
	 * A clip's poster as the server tells it, with where the browser is to take it, if it is to.
	 *
	 * @param {Object} file The file stored.
	 * @return {Object} poster and poster_at, or nothing.
	 */
	const posterOf = ( file ) => {
		const at = posterAtFor( file.name );

		return null === at
			? {}
			: {
					poster: `https://example.test/${ file.attachment }-poster.jpg`,
					poster_at: at,
				};
	};

	const server = {
		async check( target, files ) {
			calls.push( [ 'check', target, files ] );
			failIfAsked( 'check' );

			return {
				files: files.map( ( file ) => {
					const copies = stored.filter(
						( photo ) =>
							( file.capture_moment &&
								photo.capture_moment ===
									file.capture_moment ) ||
							( file.image_id &&
								photo.image_id === file.image_id )
					);
					const copy =
						copies.find(
							( photo ) => photo.record === target.record
						) ?? copies[ 0 ];
					const resume = [ ...uploads.values() ].find(
						( upload ) =>
							upload.name === file.name &&
							upload.size === file.size &&
							upload.modified === file.modified &&
							upload.record === ( target.record ?? 0 )
					);

					return {
						existing: copy
							? {
									attachment: copy.attachment,
									record: copy.record,
									draft: ! published.has( copy.record ),
								}
							: null,
						fills_position: Boolean(
							copy &&
							file.has_position &&
							! positions.has( copy.record )
						),
						resume: resume
							? {
									upload: resume.id,
									received: resume.bytes.length,
								}
							: null,
					};
				} ),
			};
		},

		async poster( video, time, frame ) {
			calls.push( [ 'poster', video, time, frame ] );
			failIfAsked( 'poster' );

			return {
				poster: nextAttachment++,
				url: `https://example.test/${ video }-poster-1.jpg`,
			};
		},

		async start( target, file ) {
			calls.push( [ 'start', target, file ] );
			failIfAsked( 'start' );
			const id = String( nextUpload++ ).padStart( 32, '0' );
			uploads.set( id, {
				id,
				...file,
				record: target.record ?? 0,
				bytes: [],
			} );

			return { upload: id, received: 0, piece_size: pieceSize };
		},

		async send( upload, offset, piece, { onProgress } = {} ) {
			// The piece leaves the browser, then the server takes it.
			for ( let sent = 0; sent < piece.size; ) {
				sent = Math.min( sent + progressStep, piece.size );
				onProgress?.( sent );
			}
			const answer = await receive( upload, offset, piece );
			// A slow connection: the server has the piece, but its answer is on its way.
			await holding;

			return answer;
		},

		async cancel( upload ) {
			calls.push( [ 'cancel', upload ] );
			uploads.delete( upload );

			return { deleted: true };
		},

		async merge( record, from ) {
			calls.push( [ 'merge', record, from ] );
			failIfAsked( 'merge' );
			if ( deleted.has( record ) || deleted.has( from ) ) {
				throw noSuchCatch();
			}
			moveInto(
				stored
					.filter( ( photo ) => photo.record === from )
					.map( ( photo ) => photo.attachment ),
				record
			);
			deleted.add( from );

			return { catch: record, deleted: [ from ] };
		},

		async split( attachments ) {
			calls.push( [ 'split', attachments ] );
			failIfAsked( 'split' );
			const record = nextCatch++;

			return { catch: record, deleted: moveInto( attachments, record ) };
		},

		async move( attachments, record ) {
			calls.push( [ 'move', attachments, record ] );
			failIfAsked( 'move' );
			if ( deleted.has( record ) ) {
				throw noSuchCatch();
			}

			return { catch: record, deleted: moveInto( attachments, record ) };
		},

		async remove( attachments ) {
			calls.push( [ 'remove', attachments ] );
			failIfAsked( 'remove' );
			const from = [];
			for ( const photo of [ ...stored ] ) {
				if ( attachments.includes( photo.attachment ) ) {
					from.push( photo.record );
					stored.splice( stored.indexOf( photo ), 1 );
				}
			}

			return { deleted: deleteEmptied( from ) };
		},

		async sessionsOn( dates ) {
			calls.push( [ 'sessionsOn', dates ] );
			failIfAsked( 'sessionsOn' );

			return {
				sessions: sessions.filter( ( session ) =>
					dates.includes( session.local_date )
				),
			};
		},

		async linkSessions( plan ) {
			calls.push( [ 'linkSessions', plan ] );
			failIfAsked( 'linkSessions' );

			return {
				sessions: plan.sessions.map(
					( { session } ) => session || nextSession++
				),
			};
		},
	};

	return {
		server,
		calls,
		stored,
		/**
		 * The calls of one kind made so far.
		 *
		 * @param {string} method The kind, such as send.
		 * @return {Array[]} The calls' arguments.
		 */
		callsTo: ( method ) =>
			calls
				.filter( ( [ called ] ) => called === method )
				.map( ( [ , ...args ] ) => args ),
		/**
		 * Makes the next calls of one kind fail.
		 *
		 * @param {string} method The kind, such as send.
		 * @param {Object} error  What they throw: status, code, message.
		 * @param {number} times  How many calls fail.
		 */
		fail: ( method, error, times = 1 ) =>
			failures.push( { method, error, times } ),
		/**
		 * Puts a photo on a catch, as if it was added earlier.
		 *
		 * @param {Object} photo The photo: attachment, record, capture_moment, image_id.
		 */
		has: ( photo ) => stored.push( photo ),
		/**
		 * Gives a catch a position, so a copy of its photo can't fill it.
		 *
		 * @param {number} record The catch.
		 */
		hasPosition: ( record ) => positions.add( record ),
		/**
		 * Publishes a catch: every catch is a draft until then.
		 *
		 * @param {number} record The catch.
		 */
		publish: ( record ) => published.add( record ),
		/**
		 * An unfinished upload from an earlier visit.
		 *
		 * @param {Object} upload The upload: name, size, modified, type, record and the bytes held.
		 * @return {string} Its ID.
		 */
		unfinished: ( upload ) => {
			const id = String( nextUpload++ ).padStart( 32, '0' );
			uploads.set( id, { id, ...upload } );

			return id;
		},
		uploads,
		/**
		 * The catches a group fix deleted.
		 */
		deleted,
		/**
		 * Puts a fishing session in the journal.
		 *
		 * @param {Object} session The session: id, title, local_date, start_time and end_time.
		 */
		hasSession: ( session ) => sessions.push( session ),
		/**
		 * Holds every piece sent from now on until let go, as a slow connection would.
		 *
		 * @return {() => void} Lets them go.
		 */
		hold: () => {
			let letGo;
			const gate = new Promise( ( resolve ) => {
				letGo = resolve;
			} );
			holding = gate;

			return () => {
				holding = null;
				letGo();
			};
		},
	};
}

/**
 * The failure for a catch that isn't there.
 *
 * @return {Object} The failure.
 */
function noSuchCatch() {
	return {
		status: 404,
		code: 'creel_no_such_catch',
		message: 'There is no such catch.',
	};
}

/**
 * A made-up file, as the browser gives it.
 *
 * @param {string} name   Its name.
 * @param {number} size   Its size in bytes: made-up bytes 0, 1, 2…
 * @param {Object} [more] Its type and when it was last changed.
 * @return {File} The file.
 */
export function madeUpFile( name, size, more = {} ) {
	return new File(
		[ Uint8Array.from( { length: size }, ( _, i ) => i % 256 ) ],
		name,
		{ type: 'image/jpeg', lastModified: 1781418730000, ...more }
	);
}
