/**
 * A fake of creel's uploads routes for the uploader's tests. It keeps uploads in memory and follows
 * the server's rules: pieces from where the server's copy ends, an upload resumable by the same
 * file on its way to the same catch, and files found again by when they were taken or their image
 * ID. It can be told to fail.
 *
 * License: GPL-2.0-or-later
 */

/**
 * A fake server.
 *
 * @param {Object}                               options
 * @param {number}                               [options.pieceSize] The piece size it asks for.
 * @param {(name: string) => (Object|undefined)} [options.readFile]  What the server reads from a
 *                                                                   file once it arrives, by its
 *                                                                   name: the facts it answers
 *                                                                   with, or undefined for none.
 * @return {Object} The server, as the uploader takes it, with what the tests look at.
 */
export function fakeServer( {
	pieceSize = 4,
	readFile = () => undefined,
} = {} ) {
	const uploads = new Map();
	const stored = [];
	const failures = [];
	const calls = [];
	let nextUpload = 1;
	let nextAttachment = 100;
	let nextCatch = 500;
	const positions = new Set();
	const published = new Set();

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

		async send( upload, offset, piece ) {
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
			held.bytes = [ ...held.bytes.slice( 0, offset ), ...bytes ];
			if ( held.bytes.length < held.size ) {
				return { upload, received: held.bytes.length, size: held.size };
			}

			uploads.delete( upload );
			const record = held.record || nextCatch++;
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
				},
			};
		},

		async cancel( upload ) {
			calls.push( [ 'cancel', upload ] );
			uploads.delete( upload );

			return { deleted: true };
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
