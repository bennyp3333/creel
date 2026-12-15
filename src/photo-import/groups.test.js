/**
 * Tests for photo import's Groups: the angler's fixes to the groups, and the server's catches
 * kept in step with them, against a fake of the routes. Every file is made up.
 *
 * License: GPL-2.0-or-later
 */
import { describe, expect, it, vi } from 'vitest';
import { createImport } from './importer';
import { fakeServer, madeUpFile } from '../uploader/test/fake-server';

/**
 * What a site takes: photos and videos.
 */
const SITE = {
	types: [ 'image/jpeg', 'video/mp4' ],
	heic: false,
	videos: true,
	videoLimit: 500 * 1000 * 1000,
};

/**
 * An import of made-up photos with the fake server and no pauses. Each is taken on 14 June 2026.
 *
 * @param {Object} fake  The fake server.
 * @param {Object} taken When each photo was taken, as HH:MM:SS, by its name.
 * @return {Object} The import.
 */
function importFor( fake, taken ) {
	return createImport( {
		server: fake.server,
		site: SITE,
		readMetadata: async ( { name } ) => ( {
			kind: 'photo',
			capture_moment: taken[ name ]
				? `2026-06-14 ${ taken[ name ] }.00`
				: '',
			utc_offset: '',
			image_id: '',
			has_position: false,
			position: null,
			length: 0,
		} ),
		uploader: { wait: async () => {} },
	} );
}

/**
 * Picks made-up photos, in the order given.
 *
 * @param {Object} taken When each was taken, by its name.
 * @return {File[]} The files.
 */
const photos = ( taken ) =>
	Object.keys( taken ).map( ( name ) => madeUpFile( name, 3 ) );

/**
 * The import's file of a name.
 *
 * @param {Object} upload The import.
 * @param {string} name   The name.
 * @return {Object} The file.
 */
const named = ( upload, name ) =>
	upload.files.find( ( file ) => file.name === name );

/**
 * The groups as the angler sees them: each a list of its files' names.
 *
 * @param {Object} upload The import.
 * @return {string[][]} The groups.
 */
const groupsOf = ( upload ) =>
	upload.groups.map( ( group ) => group.files.map( ( file ) => file.name ) );

/**
 * The catch each file is in on the server, by its name.
 *
 * @param {Object} fake The fake server.
 * @return {Object} The catches.
 */
const catchesOf = ( fake ) =>
	Object.fromEntries(
		fake.stored.map( ( { name, record } ) => [ name, record ] )
	);

describe( 'Groups', () => {
	it( '"Split here" puts the files from there on into a new catch', async () => {
		const fake = fakeServer();
		const taken = {
			'a.jpg': '06:30:00',
			'b.jpg': '06:33:00',
			'c.jpg': '06:35:00',
		};
		const upload = importFor( fake, taken );
		await upload.start( photos( taken ) );

		upload.split( named( upload, 'b.jpg' ) );
		await upload.settled();

		expect( groupsOf( upload ) ).toEqual( [
			[ 'a.jpg' ],
			[ 'b.jpg', 'c.jpg' ],
		] );
		expect( catchesOf( fake ) ).toEqual( {
			'a.jpg': 500,
			'b.jpg': 501,
			'c.jpg': 501,
		} );
		expect( upload.groups.map( ( group ) => group.catch ) ).toEqual( [
			500, 501,
		] );
	} );

	it( '"Join" merges a catch into the one before it', async () => {
		const fake = fakeServer();
		const taken = { 'a.jpg': '06:30:00', 'b.jpg': '06:40:00' };
		const upload = importFor( fake, taken );
		await upload.start( photos( taken ) );

		upload.join( upload.groups[ 0 ] );
		await upload.settled();

		expect( groupsOf( upload ) ).toEqual( [ [ 'a.jpg', 'b.jpg' ] ] );
		expect( fake.callsTo( 'merge' ) ).toEqual( [ [ 500, 501 ] ] );
		expect( catchesOf( fake ) ).toEqual( { 'a.jpg': 500, 'b.jpg': 500 } );
	} );

	it( 'moves a file to the previous or the next catch', async () => {
		const fake = fakeServer();
		const taken = {
			'a.jpg': '06:30:00',
			'b.jpg': '06:40:00',
			'c.jpg': '06:42:00',
			'd.jpg': '06:50:00',
		};
		const upload = importFor( fake, taken );
		await upload.start( photos( taken ) );

		upload.move( named( upload, 'b.jpg' ), -1 );
		upload.move( named( upload, 'c.jpg' ), 1 );
		await upload.settled();

		expect( groupsOf( upload ) ).toEqual( [
			[ 'a.jpg', 'b.jpg' ],
			[ 'c.jpg', 'd.jpg' ],
		] );
		expect( catchesOf( fake ) ).toEqual( {
			'a.jpg': 500,
			'b.jpg': 500,
			'c.jpg': 502,
			'd.jpg': 502,
		} );
		expect( fake.deleted ).toEqual( new Set( [ 501 ] ) );
	} );

	it( 'splits a file off as a new catch, in the order taken', async () => {
		const fake = fakeServer();
		const taken = {
			'a.jpg': '06:30:00',
			'b.jpg': '06:31:00',
			'c.jpg': '06:32:00',
		};
		const upload = importFor( fake, taken );
		await upload.start( photos( taken ) );

		upload.splitOff( named( upload, 'b.jpg' ) );
		upload.splitOff( named( upload, 'a.jpg' ) );
		await upload.settled();

		expect( groupsOf( upload ) ).toEqual( [
			[ 'a.jpg' ],
			[ 'b.jpg' ],
			[ 'c.jpg' ],
		] );
		expect( catchesOf( fake ) ).toEqual( {
			'a.jpg': 502,
			'b.jpg': 501,
			'c.jpg': 500,
		} );
	} );

	it( 'sends the files still on their way to the catches a split made', async () => {
		const fake = fakeServer();
		const taken = {
			'a.jpg': '06:30:00',
			'b.jpg': '06:33:00',
			'c.jpg': '06:35:00',
		};
		const upload = importFor( fake, taken );
		const letGo = fake.hold();
		const started = upload.start( photos( taken ) );
		await vi.waitFor( () =>
			expect( named( upload, 'a.jpg' ).status ).toBe( 'uploading' )
		);

		upload.split( named( upload, 'b.jpg' ) );
		letGo();
		await started;
		await upload.settled();

		expect( catchesOf( fake ) ).toEqual( {
			'a.jpg': 500,
			'b.jpg': 501,
			'c.jpg': 501,
		} );
	} );

	it( 'puts a file into the catch it was joined to while it was on its way', async () => {
		const fake = fakeServer();
		const taken = {
			'a.jpg': '06:30:00',
			'b.jpg': '06:40:00',
			'c.jpg': '06:41:00',
		};
		const upload = importFor( fake, taken );
		await upload.start( photos( { 'b.jpg': taken[ 'b.jpg' ] } ) );
		const later = importFor( fake, taken );
		const letGo = fake.hold();
		const started = later.start( photos( taken ) );
		await vi.waitFor( () =>
			expect( named( later, 'a.jpg' ).status ).toBe( 'uploading' )
		);

		// b.jpg is in creel on draft catch 500, which its group took; a.jpg is on its way into a
		// new catch.
		later.join( later.groups[ 0 ] );
		letGo();
		await started;
		await later.settled();

		expect( later.groups ).toHaveLength( 1 );
		const [ { catch: record } ] = later.groups;
		expect( catchesOf( fake ) ).toEqual( {
			'a.jpg': record,
			'b.jpg': record,
			'c.jpg': record,
		} );
	} );

	it( 'joins catches while earlier fixes are still on their way to the site', async () => {
		const fake = fakeServer();
		const taken = {
			'a.jpg': '06:30:00',
			'b.jpg': '06:40:00',
			'c.jpg': '06:41:00',
			'd.jpg': '06:42:00',
		};
		const upload = importFor( fake, taken );
		await upload.start( photos( taken ) );
		let letGo;
		const split = fake.server.split;
		fake.server.split = async ( ...args ) => {
			await new Promise( ( resolve ) => ( letGo = resolve ) );
			return split( ...args );
		};

		// The split of d.jpg is on its way when the angler splits c.jpg off and joins b.jpg to a.jpg.
		upload.split( named( upload, 'd.jpg' ) );
		upload.split( named( upload, 'c.jpg' ) );
		upload.join( upload.groups[ 0 ] );
		letGo();
		await vi.waitFor( () =>
			expect( fake.callsTo( 'split' ) ).toHaveLength( 1 )
		);
		await upload.settled();

		expect( upload.problem ).toBe( '' );
		expect( groupsOf( upload ) ).toEqual( [
			[ 'a.jpg', 'b.jpg' ],
			[ 'c.jpg' ],
			[ 'd.jpg' ],
		] );
		const onSite = catchesOf( fake );
		expect(
			upload.groups.map( ( group ) =>
				group.files.map( ( file ) => onSite[ file.name ] )
			)
		).toEqual(
			upload.groups.map( ( group ) =>
				group.files.map( () => group.catch )
			)
		);
		expect(
			new Set( upload.groups.map( ( group ) => group.catch ) ).size
		).toBe( 3 );
	} );

	it( 'keeps the groups the angler fixed when the server reads a file differently', async () => {
		const fake = fakeServer( {
			readFile: ( name ) =>
				'c.jpg' === name
					? {
							capture_moment: '2026-06-14 09:00:00.00',
							utc_offset: '',
							image_id: '',
							has_position: false,
						}
					: undefined,
		} );
		const taken = {
			'a.jpg': '06:30:00',
			'b.jpg': '06:33:00',
			'c.jpg': '06:35:00',
		};
		const upload = importFor( fake, taken );
		const letGo = fake.hold();
		const started = upload.start( photos( taken ) );
		await vi.waitFor( () =>
			expect( named( upload, 'a.jpg' ).status ).toBe( 'uploading' )
		);

		upload.split( named( upload, 'b.jpg' ) );
		letGo();
		await started;

		expect( groupsOf( upload ) ).toEqual( [
			[ 'a.jpg' ],
			[ 'b.jpg', 'c.jpg' ],
		] );
		expect( named( upload, 'c.jpg' ).metadata.capture_moment ).toBe(
			'2026-06-14 09:00:00.00'
		);
	} );

	it( 'shows a fix the server failed, and makes it on Try again', async () => {
		const fake = fakeServer();
		const taken = { 'a.jpg': '06:30:00', 'b.jpg': '06:33:00' };
		const upload = importFor( fake, taken );
		await upload.start( photos( taken ) );
		fake.fail( 'split', {
			status: 0,
			code: 'fetch_error',
			message: 'The connection to the site was lost.',
		} );

		upload.split( named( upload, 'b.jpg' ) );
		await upload.settled();

		expect( upload.problem ).toBe( 'The connection to the site was lost.' );
		expect( catchesOf( fake ) ).toEqual( { 'a.jpg': 500, 'b.jpg': 500 } );

		upload.tryAgain();
		await upload.settled();

		expect( upload.problem ).toBe( '' );
		expect( catchesOf( fake ) ).toEqual( { 'a.jpg': 500, 'b.jpg': 501 } );
	} );

	it( 'deletes a file that arrived, and never sends one still waiting', async () => {
		const fake = fakeServer();
		const taken = {
			'a.jpg': '06:30:00',
			'b.jpg': '06:31:00',
			'c.jpg': '07:30:00',
		};
		const upload = importFor( fake, taken );
		const letGo = fake.hold();
		const started = upload.start( photos( taken ) );
		await vi.waitFor( () =>
			expect( named( upload, 'a.jpg' ).status ).toBe( 'uploading' )
		);

		upload.remove( named( upload, 'c.jpg' ) );
		letGo();
		await started;
		upload.remove( named( upload, 'a.jpg' ) );
		await upload.settled();

		expect( groupsOf( upload ) ).toEqual( [ [ 'b.jpg' ] ] );
		expect( catchesOf( fake ) ).toEqual( { 'b.jpg': 500 } );
		expect(
			fake.callsTo( 'start' ).map( ( [ , file ] ) => file.name )
		).toEqual( [ 'a.jpg', 'b.jpg' ] );
	} );
} );
