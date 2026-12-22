/**
 * Tests for creel's uploader, against a fake of the uploads routes.
 *
 * License: GPL-2.0-or-later
 */
import { describe, expect, it, vi } from 'vitest';
import { createUploader, mayCancel } from './uploader';
import { fakeServer, madeUpFile } from './test/fake-server';

const CATCH = 12;
const NO_ANSWER = { status: 0, code: 'fetch_error', message: 'No answer.' };

/**
 * An uploader for a catch, with the fake server, no pauses and no facts read unless given.
 *
 * @param {Object} fake      The fake server.
 * @param {Object} [options] More options.
 * @return {Object} The uploader.
 */
function uploaderFor( fake, options = {} ) {
	return createUploader( {
		server: fake.server,
		target: { record: CATCH },
		readFacts: async () => ( {} ),
		wait: async () => {},
		...options,
	} );
}

describe( 'createUploader', () => {
	it( 'sends a file in pieces of the size the server asks for, and says what was added', async () => {
		const fake = fakeServer( { pieceSize: 4 } );
		const uploader = uploaderFor( fake );

		const [ item ] = uploader.add( [ madeUpFile( 'pike.jpg', 10 ) ] );
		await uploader.idle();

		expect(
			fake
				.callsTo( 'send' )
				.map( ( [ , offset, length ] ) => [ offset, length ] )
		).toEqual( [
			[ 0, 4 ],
			[ 4, 4 ],
			[ 8, 2 ],
		] );
		expect( fake.stored[ 0 ].bytes ).toEqual( [
			0, 1, 2, 3, 4, 5, 6, 7, 8, 9,
		] );
		expect( item.state ).toBe( 'done' );
		expect( item.received ).toBe( 10 );
		expect( item.added ).toMatchObject( {
			attachment: 100,
			record: CATCH,
		} );
	} );

	it( "starts the upload for its catch with the file's name, size, type and when it was changed", async () => {
		const fake = fakeServer();
		const uploader = uploaderFor( fake );

		uploader.add( [
			madeUpFile( 'pike.jpg', 10, {
				type: 'image/png',
				lastModified: 1781418731000,
			} ),
		] );
		await uploader.idle();

		expect( fake.callsTo( 'start' ) ).toEqual( [
			[
				{ record: CATCH },
				{
					name: 'pike.jpg',
					size: 10,
					type: 'image/png',
					modified: 1781418731000,
				},
			],
		] );
	} );

	it( 'tells as each file moves along', async () => {
		const fake = fakeServer( { pieceSize: 4 } );
		const seen = [];
		const uploader = uploaderFor( fake, {
			onChange: ( item ) =>
				seen.push(
					`${ item.state } ${ item.received } of ${ item.sent }`
				),
		} );

		uploader.add( [ madeUpFile( 'pike.jpg', 10 ) ] );
		await uploader.idle();

		// Each piece is sent, then the server says it holds it.
		expect( seen ).toEqual( [
			'waiting 0 of 0',
			'checking 0 of 0',
			'uploading 0 of 0',
			'uploading 0 of 4',
			'uploading 4 of 4',
			'uploading 4 of 8',
			'uploading 8 of 8',
			'uploading 8 of 10',
			'done 10 of 10',
		] );
	} );

	it( 'counts the bytes of a piece on its way as sent, before the server answers', async () => {
		const fake = fakeServer( { pieceSize: 4 } );
		const letGo = fake.hold();
		const uploader = uploaderFor( fake );

		const [ item ] = uploader.add( [ madeUpFile( 'pike.jpg', 10 ) ] );
		await vi.waitFor( () => expect( item.sent ).toBe( 4 ) );
		expect( item.received ).toBe( 0 );

		letGo();
		await uploader.idle();
		expect( item.sent ).toBe( 10 );
	} );

	it( 'tells of a piece on its way only as each whole percent of the file goes', async () => {
		const fake = fakeServer( { pieceSize: 1000, progressStep: 1 } );
		const seen = [];
		const uploader = uploaderFor( fake, {
			onChange: ( item ) =>
				'uploading' === item.state && seen.push( item.sent ),
		} );

		uploader.add( [ madeUpFile( 'pike.jpg', 1000 ) ] );
		await uploader.idle();

		// The fake says a byte at a time how much of the piece is sent: 1000 times, 100 percents.
		expect( seen ).toHaveLength( 1 + 100 );
		expect( seen.slice( 0, 3 ) ).toEqual( [ 0, 10, 20 ] );
	} );

	it( 'sends files one at a time, in the order picked', async () => {
		const fake = fakeServer( { pieceSize: 4 } );
		const uploader = uploaderFor( fake );

		uploader.add( [
			madeUpFile( 'first.jpg', 6 ),
			madeUpFile( 'second.jpg', 3 ),
		] );
		await uploader.idle();

		expect(
			fake.calls.map( ( [ method, ...args ] ) =>
				'start' === method ? `start ${ args[ 1 ].name }` : method
			)
		).toEqual( [
			'check',
			'start first.jpg',
			'send',
			'send',
			'check',
			'start second.jpg',
			'send',
		] );
	} );

	it( "reads each file's facts and asks the server whether it already has it", async () => {
		const fake = fakeServer();
		const uploader = uploaderFor( fake, {
			readFacts: async ( file ) => ( {
				capture_moment: '2026-06-14 06:32:10.47',
				image_id: `ID-${ file.name }`,
				has_position: true,
			} ),
		} );

		uploader.add( [ madeUpFile( 'pike.jpg', 10 ) ] );
		await uploader.idle();

		expect( fake.callsTo( 'check' ) ).toEqual( [
			[
				{ record: CATCH },
				[
					{
						name: 'pike.jpg',
						size: 10,
						modified: 1781418730000,
						capture_moment: '2026-06-14 06:32:10.47',
						image_id: 'ID-pike.jpg',
						has_position: true,
					},
				],
			],
		] );
	} );

	it( "still sends a file whose facts can't be read", async () => {
		const fake = fakeServer();
		const uploader = uploaderFor( fake, {
			readFacts: async () => {
				throw new Error( 'Unreadable.' );
			},
		} );

		const [ item ] = uploader.add( [ madeUpFile( 'pike.jpg', 10 ) ] );
		await uploader.idle();

		expect( fake.callsTo( 'check' )[ 0 ][ 1 ][ 0 ] ).toMatchObject( {
			capture_moment: '',
			image_id: '',
			has_position: false,
		} );
		expect( item.state ).toBe( 'done' );
	} );

	describe( 'when the connection fails', () => {
		it( 'tries again by itself, pausing longer each time, and carries on from the last piece the server holds', async () => {
			const fake = fakeServer( { pieceSize: 4 } );
			const wait = vi.fn( async () => {} );
			const uploader = uploaderFor( fake, { wait } );
			fake.fail( 'send', NO_ANSWER, 2 );

			const [ item ] = uploader.add( [ madeUpFile( 'pike.jpg', 10 ) ] );
			await uploader.idle();

			expect( item.state ).toBe( 'done' );
			expect( fake.stored[ 0 ].bytes ).toEqual( [
				0, 1, 2, 3, 4, 5, 6, 7, 8, 9,
			] );
			expect( wait.mock.calls ).toEqual( [ [ 1 ], [ 2 ] ] );
		} );

		it( 'says which try it pauses for, and why', async () => {
			const fake = fakeServer();
			const seen = [];
			let item = null;
			const uploader = uploaderFor( fake, {
				wait: async () => seen.push( [ item.retrying, item.message ] ),
			} );
			fake.fail( 'send', NO_ANSWER, 2 );

			[ item ] = uploader.add( [ madeUpFile( 'pike.jpg', 10 ) ] );
			await uploader.idle();

			expect( seen ).toEqual( [
				[ 1, 'No answer.' ],
				[ 2, 'No answer.' ],
			] );
			expect( [ item.retrying, item.message ] ).toEqual( [ 0, '' ] );
		} );

		it( 'resumes partway through rather than sending the file again', async () => {
			const fake = fakeServer( { pieceSize: 4 } );
			const uploader = uploaderFor( fake );
			let sent = 0;
			const send = fake.server.send;
			fake.server.send = async ( ...args ) => {
				// The second piece arrives, but its answer is lost.
				if ( 2 === ++sent ) {
					await send( ...args );
					throw NO_ANSWER;
				}
				return send( ...args );
			};

			uploader.add( [ madeUpFile( 'pike.jpg', 10 ) ] );
			await uploader.idle();

			expect( fake.callsTo( 'start' ) ).toHaveLength( 1 );
			expect(
				fake.callsTo( 'send' ).map( ( [ , offset ] ) => offset )
			).toEqual( [ 0, 4, 8 ] );
		} );

		it.each( [
			[
				'the server is busy',
				{ status: 503, code: 'busy', message: 'Busy.' },
			],
			[
				'the server fails',
				{ status: 500, code: 'broken', message: 'Broken.' },
			],
			[
				'too many requests are sent',
				{ status: 429, code: 'slow_down', message: 'Slow down.' },
			],
			[
				'the request times out',
				{ status: 408, code: 'timeout', message: 'Timed out.' },
			],
		] )( 'tries again when %s', async ( _, error ) => {
			const fake = fakeServer();
			const uploader = uploaderFor( fake );
			fake.fail( 'send', error );

			const [ item ] = uploader.add( [ madeUpFile( 'pike.jpg', 10 ) ] );
			await uploader.idle();

			expect( item.state ).toBe( 'done' );
		} );

		it( 'gives up after its tries, saying why, and Retry carries on from the last piece', async () => {
			const fake = fakeServer( { pieceSize: 4 } );
			const uploader = uploaderFor( fake, { retries: 2 } );
			const [ item ] = uploader.add( [ madeUpFile( 'pike.jpg', 10 ) ] );
			const send = fake.server.send;
			let sent = 0;
			fake.server.send = async ( ...args ) => {
				// The first piece arrives; then the connection drops for good.
				if ( ++sent > 1 && sent <= 4 ) {
					throw NO_ANSWER;
				}
				return send( ...args );
			};

			await uploader.idle();
			expect( item.state ).toBe( 'failed' );
			expect( item.message ).toBe( 'No answer.' );
			expect( item.received ).toBe( 4 );

			uploader.retry( item );
			await uploader.idle();

			expect( item.state ).toBe( 'done' );
			expect( fake.callsTo( 'start' ) ).toHaveLength( 1 );
			expect( fake.stored[ 0 ].bytes ).toEqual( [
				0, 1, 2, 3, 4, 5, 6, 7, 8, 9,
			] );
		} );

		it( 'starts again when the server no longer holds the upload', async () => {
			const fake = fakeServer( { pieceSize: 4 } );
			const uploader = uploaderFor( fake );
			const send = fake.server.send;
			let sent = 0;
			fake.server.send = async ( upload, ...args ) => {
				// After the first piece, the unfinished upload is given up, as after 24 hours.
				if ( 2 === ++sent ) {
					fake.uploads.delete( upload );
				}
				return send( upload, ...args );
			};

			const [ item ] = uploader.add( [ madeUpFile( 'pike.jpg', 10 ) ] );
			await uploader.idle();

			expect( item.state ).toBe( 'done' );
			expect( fake.callsTo( 'start' ) ).toHaveLength( 2 );
			expect( fake.stored[ 0 ].bytes ).toEqual( [
				0, 1, 2, 3, 4, 5, 6, 7, 8, 9,
			] );
		} );
	} );

	it( "carries on from where the server's copy ends when it holds less than sent", async () => {
		const fake = fakeServer( { pieceSize: 4 } );
		const uploader = uploaderFor( fake );
		const send = fake.server.send;
		let sent = 0;
		fake.server.send = async ( upload, offset, piece, ...args ) => {
			// The server lost the second piece it was sent.
			if ( 3 === ++sent ) {
				fake.uploads.get( upload ).bytes.length = 4;
			}
			return send( upload, offset, piece, ...args );
		};

		const [ item ] = uploader.add( [ madeUpFile( 'pike.jpg', 10 ) ] );
		await uploader.idle();

		expect( item.state ).toBe( 'done' );
		expect(
			fake.callsTo( 'send' ).map( ( [ , offset ] ) => offset )
		).toEqual( [ 0, 4, 8, 4, 8 ] );
		expect( fake.stored[ 0 ].bytes ).toEqual( [
			0, 1, 2, 3, 4, 5, 6, 7, 8, 9,
		] );
	} );

	it( 'stops at a file the server refuses, saying why, and goes on to the next', async () => {
		const fake = fakeServer();
		const uploader = uploaderFor( fake );
		fake.fail( 'send', {
			status: 400,
			code: 'creel_upload_refused',
			message: 'This photo is damaged.',
		} );

		const [ damaged, next ] = uploader.add( [
			madeUpFile( 'damaged.jpg', 3 ),
			madeUpFile( 'pike.jpg', 3 ),
		] );
		await uploader.idle();

		expect( damaged.state ).toBe( 'refused' );
		expect( damaged.message ).toBe( 'This photo is damaged.' );
		expect( fake.callsTo( 'send' ) ).toHaveLength( 2 );
		expect( next.state ).toBe( 'done' );
	} );

	it( "stops at a file type creel doesn't take", async () => {
		const fake = fakeServer();
		const uploader = uploaderFor( fake );
		fake.fail( 'start', {
			status: 415,
			code: 'creel_upload_type',
			message: 'creel adds JPEG, PNG, GIF and WebP photos to catches.',
		} );

		const [ item ] = uploader.add( [
			madeUpFile( 'clip.mp4', 3, { type: 'video/mp4' } ),
		] );
		await uploader.idle();

		expect( item.state ).toBe( 'refused' );
		expect( item.code ).toBe( 'creel_upload_type' );
		expect( item.message ).toBe(
			'creel adds JPEG, PNG, GIF and WebP photos to catches.'
		);
		expect( fake.callsTo( 'send' ) ).toHaveLength( 0 );
	} );

	it( "sends a clip's frame drawn in the browser, where the server says, as its poster before it's done", async () => {
		const fake = fakeServer( {
			posterAtFor: ( name ) => ( name.endsWith( '.mp4' ) ? 1 : null ),
		} );
		const frame = new Blob( [ 'a frame' ], { type: 'image/jpeg' } );
		const drawn = [];
		const postersWhenDone = [];
		const uploader = uploaderFor( fake, {
			drawFrame: async ( file, at ) => {
				drawn.push( [ file.name, at ] );
				return frame;
			},
			onChange: ( item ) => {
				if ( 'done' === item.state ) {
					postersWhenDone.push( fake.callsTo( 'poster' ).length );
				}
			},
		} );

		const [ clip, photo ] = uploader.add( [
			madeUpFile( 'clip.mp4', 3, { type: 'video/mp4' } ),
			madeUpFile( 'pike.jpg', 3 ),
		] );
		await uploader.idle();

		expect( drawn ).toEqual( [ [ 'clip.mp4', 1 ] ] );
		expect( fake.callsTo( 'poster' ) ).toEqual( [ [ 100, 1, frame ] ] );
		expect( clip.state ).toBe( 'done' );
		expect( clip.added.poster ).toBe(
			'https://example.test/100-poster-1.jpg'
		);
		expect( photo.state ).toBe( 'done' );
		expect(
			postersWhenDone[ 0 ],
			'The clip is done once its poster is in, so a screen reading its catch again finds it.'
		).toBe( 1 );
	} );

	it( 'leaves the placeholder where the browser drew no frame', async () => {
		const fake = fakeServer( { posterAtFor: () => 1 } );
		const uploader = uploaderFor( fake, { drawFrame: async () => null } );

		const [ clip ] = uploader.add( [
			madeUpFile( 'IMG_0003.mov', 3, { type: 'video/quicktime' } ),
		] );
		await uploader.idle();

		expect( fake.callsTo( 'poster' ) ).toEqual( [] );
		expect( clip.state ).toBe( 'done' );
		expect( clip.added.poster ).toBe(
			'https://example.test/100-poster.jpg'
		);
	} );

	it( "still adds a clip whose poster couldn't be drawn or sent, without sending it again", async () => {
		const fake = fakeServer( { posterAtFor: () => 1 } );
		fake.fail( 'poster', NO_ANSWER );
		const uploader = uploaderFor( fake, {
			drawFrame: async ( file ) => {
				if ( 'broken.mp4' === file.name ) {
					throw new Error( 'The canvas was lost.' );
				}
				return new Blob( [ 'a frame' ], { type: 'image/jpeg' } );
			},
		} );

		const clips = uploader.add( [
			madeUpFile( 'clip.mp4', 3, { type: 'video/mp4' } ),
			madeUpFile( 'broken.mp4', 3, { type: 'video/mp4' } ),
		] );
		await uploader.idle();

		expect( clips.map( ( clip ) => clip.state ) ).toEqual( [
			'done',
			'done',
		] );
		expect( clips.map( ( clip ) => clip.message ) ).toEqual( [ '', '' ] );
		expect( fake.callsTo( 'send' ) ).toHaveLength( 2 );
		expect( fake.callsTo( 'poster' ) ).toHaveLength( 1 );
	} );

	it( 'offers no Cancel once a clip is in, while its poster is drawn and sent', async () => {
		const fake = fakeServer( { posterAtFor: () => 1 } );
		let draw;
		const drawing = new Promise( ( resolve ) => {
			draw = resolve;
		} );
		let asked;
		const askedToDraw = new Promise( ( resolve ) => {
			asked = resolve;
		} );
		const uploader = uploaderFor( fake, {
			drawFrame: () => {
				asked();
				return drawing;
			},
		} );

		const [ clip ] = uploader.add( [
			madeUpFile( 'clip.mp4', 3, { type: 'video/mp4' } ),
		] );
		await askedToDraw;
		const offered = mayCancel( clip );
		uploader.cancel( clip );
		draw( new Blob( [ 'a frame' ], { type: 'image/jpeg' } ) );
		await uploader.idle();

		expect( offered ).toBe( false );
		expect( clip.state ).toBe( 'done' );
		expect( fake.callsTo( 'cancel' ) ).toEqual( [] );
		expect( fake.callsTo( 'poster' ) ).toHaveLength( 1 );
	} );

	it( 'is idle at once when given no files', async () => {
		const uploader = uploaderFor( fakeServer() );

		uploader.add( [] );

		await expect( uploader.idle() ).resolves.toBeUndefined();
	} );

	it( "asks for a file's target as its turn comes, and again on Retry", async () => {
		const fake = fakeServer();
		let target = { new_catch: true };
		const uploader = uploaderFor( fake, {
			target: () => target,
			retries: 0,
		} );
		fake.fail( 'start', NO_ANSWER );

		const [ item ] = uploader.add( [ madeUpFile( 'pike.jpg', 3 ) ] );
		await uploader.idle();
		target = { record: CATCH };
		uploader.retry( item );
		await uploader.idle();

		expect( fake.callsTo( 'start' ).map( ( [ asked ] ) => asked ) ).toEqual(
			[ { new_catch: true }, { record: CATCH } ]
		);
		expect( item.added.record ).toBe( CATCH );
	} );

	it( 'resumes an unfinished upload of the same file from an earlier visit', async () => {
		const fake = fakeServer( { pieceSize: 4 } );
		const uploader = uploaderFor( fake );
		const earlier = fake.unfinished( {
			name: 'pike.jpg',
			size: 10,
			modified: 1781418730000,
			type: 'image/jpeg',
			record: CATCH,
			bytes: [ 0, 1, 2, 3, 4, 5 ],
		} );

		const [ item ] = uploader.add( [ madeUpFile( 'pike.jpg', 10 ) ] );
		await uploader.idle();

		expect( fake.callsTo( 'start' ) ).toHaveLength( 0 );
		expect(
			fake
				.callsTo( 'send' )
				.map( ( [ upload, offset ] ) => [ upload, offset ] )
		).toEqual( [ [ earlier, 6 ] ] );
		expect( item.state ).toBe( 'done' );
		expect( fake.stored[ 0 ].bytes ).toEqual( [
			0, 1, 2, 3, 4, 5, 6, 7, 8, 9,
		] );
	} );

	it( 'finishes an unfinished upload the server holds whole by sending its last byte again', async () => {
		const fake = fakeServer( { pieceSize: 4 } );
		const uploader = uploaderFor( fake );
		const earlier = fake.unfinished( {
			name: 'pike.jpg',
			size: 10,
			modified: 1781418730000,
			type: 'image/jpeg',
			record: CATCH,
			bytes: [ 0, 1, 2, 3, 4, 5, 6, 7, 8, 9 ],
		} );

		const [ item ] = uploader.add( [ madeUpFile( 'pike.jpg', 10 ) ] );
		await uploader.idle();

		expect( fake.callsTo( 'send' ) ).toEqual( [ [ earlier, 9, 1 ] ] );
		expect( item.state ).toBe( 'done' );
		expect( item.sent ).toBe( 10 );
		expect( fake.stored[ 0 ].bytes ).toEqual( [
			0, 1, 2, 3, 4, 5, 6, 7, 8, 9,
		] );
	} );

	describe( 'files creel already has', () => {
		const taken = async () => ( {
			capture_moment: '2026-06-14 06:32:10.47',
			image_id: '',
			has_position: false,
		} );

		it( 'skips a file already on the catch', async () => {
			const fake = fakeServer();
			fake.has( {
				attachment: 7,
				record: CATCH,
				capture_moment: '2026-06-14 06:32:10.47',
			} );
			const uploader = uploaderFor( fake, { readFacts: taken } );

			const [ item ] = uploader.add( [ madeUpFile( 'pike.jpg', 10 ) ] );
			await uploader.idle();

			expect( item.state ).toBe( 'skipped' );
			expect( item.existing ).toEqual( {
				attachment: 7,
				record: CATCH,
				draft: true,
			} );
			expect( fake.callsTo( 'start' ) ).toHaveLength( 0 );
		} );

		it( "sends a copy that would fill the catch's empty position", async () => {
			const fake = fakeServer();
			fake.has( {
				attachment: 7,
				record: CATCH,
				capture_moment: '2026-06-14 06:32:10.47',
			} );
			const uploader = uploaderFor( fake, {
				readFacts: async () => ( {
					...( await taken() ),
					has_position: true,
				} ),
			} );

			const [ item ] = uploader.add( [ madeUpFile( 'pike.jpg', 10 ) ] );
			await uploader.idle();

			expect( item.state ).toBe( 'done' );
			expect( fake.callsTo( 'start' )[ 0 ][ 0 ] ).toEqual( {
				record: CATCH,
			} );
		} );

		it( 'skips a copy when the catch already has a position', async () => {
			const fake = fakeServer();
			fake.has( {
				attachment: 7,
				record: CATCH,
				capture_moment: '2026-06-14 06:32:10.47',
			} );
			fake.hasPosition( CATCH );
			const uploader = uploaderFor( fake, {
				readFacts: async () => ( {
					...( await taken() ),
					has_position: true,
				} ),
			} );

			const [ item ] = uploader.add( [ madeUpFile( 'pike.jpg', 10 ) ] );
			await uploader.idle();

			expect( item.state ).toBe( 'skipped' );
		} );

		it( 'sends a file creel has on another catch, as each catch keeps its own copy', async () => {
			const fake = fakeServer();
			fake.has( {
				attachment: 7,
				record: 99,
				capture_moment: '2026-06-14 06:32:10.47',
			} );
			const uploader = uploaderFor( fake, { readFacts: taken } );

			const [ item ] = uploader.add( [ madeUpFile( 'pike.jpg', 10 ) ] );
			await uploader.idle();

			expect( item.state ).toBe( 'done' );
			expect( item.added.record ).toBe( CATCH );
		} );

		it( 'skips the second of two copies picked together', async () => {
			const fake = fakeServer();
			const send = fake.server.send;
			fake.server.send = async ( ...args ) => {
				const answer = await send( ...args );
				if ( answer.added ) {
					fake.stored.at( -1 ).capture_moment =
						'2026-06-14 06:32:10.47';
				}
				return answer;
			};
			const uploader = uploaderFor( fake, { readFacts: taken } );

			const [ first, second ] = uploader.add( [
				madeUpFile( 'pike.jpg', 3 ),
				madeUpFile( 'pike copy.jpg', 3 ),
			] );
			await uploader.idle();

			expect( first.state ).toBe( 'done' );
			expect( second.state ).toBe( 'skipped' );
			expect( second.existing ).toEqual( {
				attachment: first.added.attachment,
				record: CATCH,
				draft: true,
			} );
		} );

		it( 'for new catches, skips a file creel has on any catch', async () => {
			const fake = fakeServer();
			fake.has( {
				attachment: 7,
				record: 99,
				capture_moment: '2026-06-14 06:32:10.47',
			} );
			const uploader = uploaderFor( fake, {
				target: { new_catch: true },
				readFacts: taken,
			} );

			const [ item ] = uploader.add( [ madeUpFile( 'pike.jpg', 10 ) ] );
			await uploader.idle();

			expect( item.state ).toBe( 'skipped' );
			expect( item.existing ).toEqual( {
				attachment: 7,
				record: 99,
				draft: true,
			} );
		} );

		it( 'for photo import, skips a file creel has on any catch, whichever catch it joins', async () => {
			const fake = fakeServer();
			fake.has( {
				attachment: 7,
				record: 99,
				capture_moment: '2026-06-14 06:32:10.47',
			} );
			const uploader = uploaderFor( fake, {
				target: { record: CATCH, import: true },
				readFacts: taken,
			} );

			const [ item ] = uploader.add( [ madeUpFile( 'pike.jpg', 10 ) ] );
			await uploader.idle();

			expect( item.state ).toBe( 'skipped' );
			expect( item.existing ).toEqual( {
				attachment: 7,
				record: 99,
				draft: true,
			} );
		} );

		it( "for new catches, sends a copy that would fill its catch's empty position to that catch", async () => {
			const fake = fakeServer();
			fake.has( {
				attachment: 7,
				record: 99,
				capture_moment: '2026-06-14 06:32:10.47',
			} );
			const uploader = uploaderFor( fake, {
				target: { new_catch: true },
				readFacts: async () => ( {
					...( await taken() ),
					has_position: true,
				} ),
			} );

			const [ item ] = uploader.add( [ madeUpFile( 'pike.jpg', 10 ) ] );
			await uploader.idle();

			expect( fake.callsTo( 'start' )[ 0 ][ 0 ] ).toEqual( {
				record: 99,
			} );
			expect( item.state ).toBe( 'done' );
		} );
	} );

	describe( 'cancelling', () => {
		it( 'stops a file being sent and tells the server to give it up', async () => {
			const fake = fakeServer( { pieceSize: 4 } );
			const uploader = uploaderFor( fake );
			const send = fake.server.send;
			let item = null;
			fake.server.send = async ( ...args ) => {
				const answer = await send( ...args );
				uploader.cancel( item );
				return answer;
			};

			[ item ] = uploader.add( [ madeUpFile( 'pike.jpg', 10 ) ] );
			await uploader.idle();

			expect( item.state ).toBe( 'cancelled' );
			expect( fake.callsTo( 'send' ) ).toHaveLength( 1 );
			expect( fake.callsTo( 'cancel' ) ).toEqual( [
				[ fake.callsTo( 'send' )[ 0 ][ 0 ] ],
			] );
			expect( fake.uploads.size ).toBe( 0 );
		} );

		it( 'never sends a waiting file, and goes on to the next', async () => {
			const fake = fakeServer();
			const uploader = uploaderFor( fake );

			const [ first, second, third ] = uploader.add( [
				madeUpFile( 'a.jpg', 3 ),
				madeUpFile( 'b.jpg', 3 ),
				madeUpFile( 'c.jpg', 3 ),
			] );
			uploader.cancel( second );
			await uploader.idle();

			expect( [ first.state, second.state, third.state ] ).toEqual( [
				'done',
				'cancelled',
				'done',
			] );
			expect(
				fake.callsTo( 'start' ).map( ( [ , file ] ) => file.name )
			).toEqual( [ 'a.jpg', 'c.jpg' ] );
		} );

		it( 'tells of a file that arrived all the same, as its last piece was on its way', async () => {
			const fake = fakeServer( { pieceSize: 4 } );
			const uploader = uploaderFor( fake );
			const letGo = fake.hold();

			const [ item ] = uploader.add( [ madeUpFile( 'pike.jpg', 3 ) ] );
			await vi.waitFor( () =>
				expect( fake.callsTo( 'send' ) ).toHaveLength( 1 )
			);
			uploader.cancel( item );
			letGo();
			await uploader.idle();

			expect( item.state ).toBe( 'cancelled' );
			expect( item.added ).toMatchObject( {
				attachment: fake.stored[ 0 ].attachment,
			} );
		} );

		it( 'stops a file pausing before its next try', async () => {
			const fake = fakeServer();
			let item = null;
			const uploader = uploaderFor( fake, {
				wait: async () => uploader.cancel( item ),
			} );
			fake.fail( 'send', NO_ANSWER );

			[ item ] = uploader.add( [ madeUpFile( 'pike.jpg', 10 ) ] );
			await uploader.idle();

			expect( item.state ).toBe( 'cancelled' );
			expect( fake.callsTo( 'send' ) ).toHaveLength( 1 );
		} );
	} );
} );
