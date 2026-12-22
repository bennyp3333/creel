/**
 * Tests for photo import's upload: picked files grouped into catches and sent through creel's
 * uploader, against a fake of the uploads routes. Every file and position is made up.
 *
 * License: GPL-2.0-or-later
 */
import { describe, expect, it } from 'vitest';
import { createImport } from './importer';
import { fakeServer, madeUpFile } from '../uploader/test/fake-server';

const NO_ANSWER = { status: 0, code: 'fetch_error', message: 'No answer.' };

/**
 * What a site takes: photos, HEIC and videos up to 500 MB.
 */
const SITE = {
	types: [
		'image/jpeg',
		'image/png',
		'image/gif',
		'image/webp',
		'image/heic',
		'image/heif',
		'video/mp4',
		'video/quicktime',
	],
	heic: true,
	videoLimit: 500 * 1000 * 1000,
};

/**
 * What the browser reads of each made-up file, by its name.
 *
 * @param {Object} read The metadata by name: capture_moment as HH:MM:SS on 14 June 2026, and more.
 * @return {(file: File) => Promise<Object>} The metadata reader.
 */
const reading =
	( read ) =>
	async ( { name } ) => {
		const { moment = '', ...more } = read[ name ] ?? {};

		return {
			kind: name.endsWith( '.mp4' ) ? 'video' : 'photo',
			capture_moment: moment ? `2026-06-14 ${ moment }.00` : '',
			utc_offset: '',
			image_id: '',
			has_position: false,
			position: null,
			length: 0,
			...more,
		};
	};

/**
 * An import with the fake server and no pauses.
 *
 * @param {Object} fake      The fake server.
 * @param {Object} read      What the browser reads of each file, as reading() takes it.
 * @param {Object} [options] More options.
 * @return {Object} The import.
 */
function importFor( fake, read, options = {} ) {
	return createImport( {
		server: fake.server,
		site: SITE,
		readMetadata: reading( read ),
		uploader: { wait: async () => {} },
		...options,
	} );
}

/**
 * The catch each stored file went into, by its name.
 *
 * @param {Object} fake The fake server.
 * @return {Object} The catches.
 */
const catchesOf = ( fake ) =>
	Object.fromEntries(
		fake.stored.map( ( { name, record } ) => [ name, record ] )
	);

describe( 'createImport', () => {
	it( "uploads each file into its group's draft catch, made by its first file", async () => {
		const fake = fakeServer();
		const upload = importFor( fake, {
			'a.jpg': { moment: '06:30:00' },
			'b.jpg': { moment: '06:33:00' },
			'c.jpg': { moment: '09:00:00' },
		} );

		await upload.start( [
			madeUpFile( 'c.jpg', 3 ),
			madeUpFile( 'a.jpg', 3 ),
			madeUpFile( 'b.jpg', 3 ),
		] );

		expect( catchesOf( fake ) ).toEqual( {
			'a.jpg': 500,
			'b.jpg': 500,
			'c.jpg': 501,
		} );
		expect(
			fake.callsTo( 'start' ).map( ( [ target ] ) => target )
		).toEqual( [
			{ new_catch: true, import: true },
			{ record: 500, import: true },
			{ new_catch: true, import: true },
		] );
		expect(
			upload.files.map( ( file ) => [ file.name, file.status ] )
		).toEqual( [
			[ 'c.jpg', 'added' ],
			[ 'a.jpg', 'added' ],
			[ 'b.jpg', 'added' ],
		] );
		expect(
			upload.groups.map( ( group ) => [
				group.catch,
				group.files.map( ( file ) => file.name ),
			] )
		).toEqual( [
			[ 500, [ 'a.jpg', 'b.jpg' ] ],
			[ 501, [ 'c.jpg' ] ],
		] );
	} );

	it( 'takes the grouping gap it is given', async () => {
		const fake = fakeServer();
		const upload = importFor( fake, {
			'a.jpg': { moment: '06:30:00' },
			'b.jpg': { moment: '06:38:00' },
		} );

		await upload.start(
			[ madeUpFile( 'a.jpg', 3 ), madeUpFile( 'b.jpg', 3 ) ],
			{ gap: 10 }
		);

		expect( catchesOf( fake ) ).toEqual( { 'a.jpg': 500, 'b.jpg': 500 } );
	} );

	it( 'skips a file creel already has before anything is sent, and puts the rest of its group on its catch', async () => {
		const fake = fakeServer();
		fake.has( {
			attachment: 7,
			record: 99,
			capture_moment: '2026-06-14 06:33:00.00',
		} );
		const upload = importFor( fake, {
			'a.jpg': { moment: '06:30:00' },
			'b.jpg': { moment: '06:33:00' },
			'c.jpg': { moment: '06:35:00' },
		} );

		await upload.start( [
			madeUpFile( 'a.jpg', 3 ),
			madeUpFile( 'b.jpg', 3 ),
			madeUpFile( 'c.jpg', 3 ),
		] );

		expect( upload.files[ 1 ] ).toMatchObject( {
			status: 'in-creel',
			catch: 99,
		} );
		expect( catchesOf( fake ) ).toMatchObject( {
			'a.jpg': 99,
			'c.jpg': 99,
		} );
		expect(
			fake.callsTo( 'start' ).map( ( [ , file ] ) => file.name )
		).toEqual( [ 'a.jpg', 'c.jpg' ] );
	} );

	it( 'never puts the rest of a group on a published catch that has one of its files', async () => {
		const fake = fakeServer();
		fake.has( {
			attachment: 7,
			record: 99,
			capture_moment: '2026-06-14 06:33:00.00',
		} );
		fake.publish( 99 );
		const upload = importFor( fake, {
			'a.jpg': { moment: '06:30:00' },
			'b.jpg': { moment: '06:33:00' },
			'c.jpg': { moment: '06:35:00' },
		} );

		await upload.start( [
			madeUpFile( 'a.jpg', 3 ),
			madeUpFile( 'b.jpg', 3 ),
			madeUpFile( 'c.jpg', 3 ),
		] );

		expect( upload.files[ 1 ] ).toMatchObject( {
			status: 'in-creel',
			catch: 99,
		} );
		expect( catchesOf( fake ) ).toMatchObject( {
			'a.jpg': 500,
			'c.jpg': 500,
		} );
	} );

	it( "sends a copy creel has to its catch when it would fill the catch's empty position", async () => {
		const fake = fakeServer();
		fake.has( {
			attachment: 7,
			record: 99,
			capture_moment: '2026-06-14 06:30:00.00',
		} );
		const upload = importFor( fake, {
			'a.jpg': {
				moment: '06:30:00',
				has_position: true,
				position: { latitude: 12.3456, longitude: -45.6789 },
			},
		} );

		await upload.start( [ madeUpFile( 'a.jpg', 3 ) ] );

		expect( fake.callsTo( 'start' )[ 0 ][ 0 ] ).toEqual( { record: 99 } );
	} );

	it.each( [
		[
			'a clip over the size limit',
			madeUpFile( 'big.mp4', 3, { type: 'video/mp4' } ),
			{ videoLimit: 2 },
			'too-big',
		],
		[
			"a HEIC the server can't convert",
			madeUpFile( 'IMG_0001.HEIC', 3, { type: '' } ),
			{ heic: false },
			'no-heic',
		],
		[
			"a kind of file creel doesn't take",
			madeUpFile( 'notes.txt', 3, { type: 'text/plain' } ),
			{},
			'refused',
		],
	] )(
		'sets aside %s, sending nothing of it',
		async ( _, picked, site, status ) => {
			const fake = fakeServer();
			const upload = importFor(
				fake,
				{},
				{ site: { ...SITE, ...site } }
			);

			await upload.start( [ picked ] );

			expect( upload.files[ 0 ].status ).toBe( status );
			expect( upload.groups ).toEqual( [] );
			expect( fake.calls ).toEqual( [] );
		}
	);

	it( 'carries on when the same files are picked again after closing the page', async () => {
		const fake = fakeServer( { pieceSize: 4 } );
		// On the earlier visit a.jpg arrived, making catch 500, and b.jpg was half sent to it.
		fake.has( {
			attachment: 7,
			record: 500,
			capture_moment: '2026-06-14 06:30:00.00',
		} );
		const earlier = fake.unfinished( {
			name: 'b.jpg',
			size: 10,
			modified: 1781418730000,
			type: 'image/jpeg',
			record: 500,
			bytes: [ 0, 1, 2, 3 ],
		} );
		const upload = importFor( fake, {
			'a.jpg': { moment: '06:30:00' },
			'b.jpg': { moment: '06:32:00' },
		} );

		await upload.start( [
			madeUpFile( 'a.jpg', 10 ),
			madeUpFile( 'b.jpg', 10 ),
		] );

		expect( upload.files.map( ( file ) => file.status ) ).toEqual( [
			'in-creel',
			'added',
		] );
		expect( fake.callsTo( 'start' ) ).toEqual( [] );
		expect(
			fake.callsTo( 'send' ).map( ( [ id, offset ] ) => [ id, offset ] )
		).toEqual( [ [ earlier, 4 ] ] );
		expect( catchesOf( fake ) ).toMatchObject( { 'b.jpg': 500 } );
	} );

	it( "takes the server's reading of a file over the browser's, and groups the files again", async () => {
		const fake = fakeServer( {
			// The server finds the clip started six minutes later than the browser read.
			readFile: ( name ) =>
				'release.mp4' === name
					? {
							capture_moment: '2026-06-14 06:36:00.00',
							utc_offset: '',
							image_id: '',
							has_position: false,
							length: 60,
						}
					: undefined,
		} );
		const upload = importFor( fake, {
			'release.mp4': { moment: '06:30:00', length: 60 },
			'photo.jpg': { moment: '06:40:00' },
		} );

		await upload.start( [
			madeUpFile( 'release.mp4', 3, { type: 'video/mp4' } ),
			madeUpFile( 'photo.jpg', 3 ),
		] );

		expect( upload.files[ 0 ].metadata.capture_moment ).toBe(
			'2026-06-14 06:36:00.00'
		);
		expect( catchesOf( fake ) ).toEqual( {
			'release.mp4': 500,
			'photo.jpg': 500,
		} );
		expect( upload.groups ).toHaveLength( 1 );
	} );

	it( "moves a file the server's reading puts in a later group into that group's catch, never joining two groups' catches", async () => {
		const fake = fakeServer( {
			// The server finds b.jpg was taken 17 minutes later than the browser read.
			readFile: ( name ) =>
				'b.jpg' === name
					? {
							capture_moment: '2026-06-14 06:19:00.00',
							utc_offset: '',
							image_id: '',
							has_position: false,
						}
					: undefined,
		} );
		const upload = importFor( fake, {
			'a.jpg': { moment: '06:00:00' },
			'b.jpg': { moment: '06:02:00' },
			'c.jpg': { moment: '06:20:00' },
		} );

		await upload.start( [
			madeUpFile( 'a.jpg', 3 ),
			madeUpFile( 'b.jpg', 3 ),
			madeUpFile( 'c.jpg', 3 ),
		] );

		// b.jpg had arrived on a.jpg's catch, and is split off into a catch of its own, which c.jpg
		// joins.
		expect( catchesOf( fake ) ).toEqual( {
			'a.jpg': 500,
			'b.jpg': 501,
			'c.jpg': 501,
		} );
		expect(
			upload.groups.map( ( group ) =>
				group.files.map( ( file ) => file.name )
			)
		).toEqual( [ [ 'a.jpg' ], [ 'b.jpg', 'c.jpg' ] ] );
	} );

	it( "sends a file whose metadata it can't read, as a catch of its own", async () => {
		const fake = fakeServer();
		const read = reading( {
			'a.jpg': { moment: '06:30:00' },
			'b.jpg': { moment: '06:31:00' },
		} );
		const upload = importFor(
			fake,
			{},
			{
				readMetadata: async ( file ) => {
					if ( 'b.jpg' === file.name ) {
						throw new Error( 'The file was moved.' );
					}
					return read( file );
				},
			}
		);

		await upload.start( [
			madeUpFile( 'a.jpg', 3 ),
			madeUpFile( 'b.jpg', 3 ),
		] );

		expect( upload.files.map( ( file ) => file.status ) ).toEqual( [
			'added',
			'added',
		] );
		expect( catchesOf( fake ) ).toEqual( { 'a.jpg': 500, 'b.jpg': 501 } );
	} );

	it( "leaves a failed file for Retry, which puts it on its group's catch", async () => {
		const fake = fakeServer();
		fake.fail( 'start', NO_ANSWER, 4 );
		const upload = importFor( fake, {
			'a.jpg': { moment: '06:30:00' },
			'b.jpg': { moment: '06:31:00' },
		} );

		await upload.start( [
			madeUpFile( 'a.jpg', 3 ),
			madeUpFile( 'b.jpg', 3 ),
		] );

		expect( upload.files.map( ( file ) => file.status ) ).toEqual( [
			'failed',
			'added',
		] );

		await upload.retry( upload.files[ 0 ] );

		expect( upload.files[ 0 ].status ).toBe( 'added' );
		expect( catchesOf( fake ) ).toEqual( { 'a.jpg': 500, 'b.jpg': 500 } );
	} );

	it( "says why the server refused a file, by the server's reason", async () => {
		const fake = fakeServer();
		fake.fail( 'start', {
			status: 413,
			code: 'creel_upload_too_big',
			message: 'This clip is 612 MB.',
		} );
		const upload = importFor( fake, {
			'clip.mp4': { moment: '06:30:00' },
		} );

		await upload.start( [
			madeUpFile( 'clip.mp4', 3, { type: 'video/mp4' } ),
		] );

		expect( upload.files[ 0 ] ).toMatchObject( {
			status: 'too-big',
			message: 'This clip is 612 MB.',
		} );
	} );

	it( 'keeps what the server tells of a file it took, such as a clip some browsers can’t play', async () => {
		const notice = 'Some browsers can’t play this clip.';
		const fake = fakeServer( {
			noticesFor: ( name ) => ( 'clip.mp4' === name ? [ notice ] : [] ),
		} );
		const upload = importFor( fake, {
			'a.jpg': { moment: '06:30:00' },
			'clip.mp4': { moment: '06:31:00' },
		} );

		await upload.start( [
			madeUpFile( 'a.jpg', 3 ),
			madeUpFile( 'clip.mp4', 3, { type: 'video/mp4' } ),
		] );

		expect(
			upload.files.map( ( file ) => [
				file.name,
				file.status,
				file.notices,
			] )
		).toEqual( [
			[ 'a.jpg', 'added', [] ],
			[ 'clip.mp4', 'added', [ notice ] ],
		] );
	} );
} );
