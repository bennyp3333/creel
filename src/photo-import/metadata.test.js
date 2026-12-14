/**
 * Tests for what photo import reads from each picked file before grouping it: when it was taken,
 * the offset of the clock that took it, where, and the camera's ID for it. A video's start must be
 * worked out as the server works it out (File_Facts::of_video()), as the server finds copies by it.
 * Every file and position is made up.
 *
 * License: GPL-2.0-or-later
 */
import { describe, expect, it } from 'vitest';
import { readMetadata } from './metadata';
import {
	madeUpJpeg,
	madeUpPng,
	madeUpWebp,
	notAPhoto,
} from '../uploader/test/made-up-photos';
import { madeUpClip } from './test/made-up-videos';

/**
 * A picked file.
 *
 * @param {Uint8Array} bytes  Its bytes.
 * @param {string}     name   Its name.
 * @param {string}     [type] Its type, as the browser gives it.
 * @return {File} The file.
 */
const picked = ( bytes, name, type = 'image/jpeg' ) =>
	new File( [ bytes ], name, { type } );

describe( 'readMetadata of a photo', () => {
	it( 'reads when it was taken, the offset, where and the image ID', async () => {
		const metadata = await readMetadata(
			picked(
				madeUpJpeg( {
					taken: '2026:06:14 06:32:10',
					subSeconds: '47',
					offset: '-05:00',
					imageId: 'C0FFEE00C0FFEE00C0FFEE00C0FFEE00',
					latitude: 12.3456,
					longitude: -45.6789,
				} ),
				'20260614_063210.jpg'
			)
		);

		expect( metadata ).toEqual( {
			kind: 'photo',
			capture_moment: '2026-06-14 06:32:10.47',
			utc_offset: '-05:00',
			image_id: 'C0FFEE00C0FFEE00C0FFEE00C0FFEE00',
			has_position: true,
			position: {
				latitude: expect.closeTo( 12.3456, 4 ),
				longitude: expect.closeTo( -45.6789, 4 ),
			},
			length: 0,
		} );
	} );

	it( 'reads a PNG and a WebP, whose EXIF block may come anywhere', async () => {
		const facts = { taken: '2026:06:14 06:32:10', offset: '+02:00' };
		for ( const [ bytes, name, type ] of [
			[ madeUpPng( facts ), 'catch.png', 'image/png' ],
			[ madeUpWebp( facts ), 'catch.webp', 'image/webp' ],
		] ) {
			const metadata = await readMetadata( picked( bytes, name, type ) );

			expect( metadata.capture_moment ).toBe( '2026-06-14 06:32:10.00' );
			expect( metadata.utc_offset ).toBe( '+02:00' );
		}
	} );

	it( 'falls back to when it was digitized, with its own offset', async () => {
		const metadata = await readMetadata(
			picked(
				madeUpJpeg( { digitized: '2026:06:14 06:32:10' } ),
				'scan.jpg'
			)
		);

		expect( metadata.capture_moment ).toBe( '2026-06-14 06:32:10.00' );
		expect( metadata.utc_offset ).toBe( '' );
	} );

	it( "takes a HEIC's kind from its name when the browser doesn't know it", async () => {
		const metadata = await readMetadata(
			picked( notAPhoto(), 'IMG_0001.HEIC', '' )
		);

		expect( metadata.kind ).toBe( 'photo' );
		expect( metadata.capture_moment ).toBe( '' );
	} );

	it( 'says nothing of a photo it cannot read', async () => {
		expect(
			await readMetadata( picked( notAPhoto(), 'notes.jpg' ) )
		).toEqual( {
			kind: 'photo',
			capture_moment: '',
			utc_offset: '',
			image_id: '',
			has_position: false,
			position: null,
			length: 0,
		} );
	} );
} );

describe( 'readMetadata of a video', () => {
	// Recording ended at 11:32:40 UTC on 14 June 2026.
	const ENDED = Date.UTC( 2026, 5, 14, 11, 32, 40 ) / 1000;

	it( "starts when a Samsung's recording ended less its length, at its offset", async () => {
		const metadata = await readMetadata(
			picked(
				madeUpClip( {
					recordedUntil: ENDED,
					length: 30.5,
					samsungUtcOffset: '-0400',
				} ),
				'20260614_073209.mp4',
				'video/mp4'
			)
		);

		expect( metadata ).toEqual( {
			kind: 'video',
			capture_moment: '2026-06-14 07:32:09.50',
			utc_offset: '-04:00',
			image_id: '',
			has_position: false,
			position: null,
			length: 30.5,
		} );
	} );

	it( 'finds the movie after the frames, as phones often write it', async () => {
		const metadata = await readMetadata(
			picked(
				madeUpClip( {
					recordedUntil: ENDED,
					length: 30,
					samsungUtcOffset: '+0100',
					movieLast: true,
					frames: 4096,
				} ),
				'clip.mp4',
				'video/mp4'
			)
		);

		expect( metadata.capture_moment ).toBe( '2026-06-14 12:32:10.00' );
		expect( metadata.utc_offset ).toBe( '+01:00' );
	} );

	it( "takes an iPhone's local creation date as it is", async () => {
		const metadata = await readMetadata(
			picked(
				madeUpClip( {
					recordedUntil: ENDED,
					appleCreationDate: '2026-06-14T07:32:10-0400',
				} ),
				'IMG_0002.MOV',
				'video/quicktime'
			)
		);

		expect( metadata.capture_moment ).toBe( '2026-06-14 07:32:10.00' );
		expect( metadata.utc_offset ).toBe( '-04:00' );
	} );

	it( "falls back to the time in an Android clip's name, with no offset", async () => {
		const metadata = await readMetadata(
			picked(
				madeUpClip( { recordedUntil: ENDED } ),
				'VID_20260614_073210.mp4',
				'video/mp4'
			)
		);

		expect( metadata.capture_moment ).toBe( '2026-06-14 07:32:10.00' );
		expect( metadata.utc_offset ).toBe( '' );
	} );

	it( "falls back to the name alone when the movie can't be read", async () => {
		const metadata = await readMetadata(
			picked( notAPhoto(), '20260614_073210.mp4', 'video/mp4' )
		);

		expect( metadata.capture_moment ).toBe( '2026-06-14 07:32:10.00' );
		expect( metadata.length ).toBe( 0 );
	} );

	it.each( [
		// British Summer Time is an hour ahead of UTC.
		[ 'Europe/London', '2026-06-14 12:32:10.00' ],
		[ '+02:00', '2026-06-14 13:32:10.00' ],
		[ 'UTC', '2026-06-14 11:32:10.00' ],
	] )(
		"falls back to the site's time zone, %s, with no offset",
		async ( timeZone, moment ) => {
			const metadata = await readMetadata(
				picked(
					madeUpClip( { recordedUntil: ENDED, length: 30 } ),
					'clip.mp4',
					'video/mp4'
				),
				{ timeZone }
			);

			expect( metadata.capture_moment ).toBe( moment );
			expect( metadata.utc_offset ).toBe( '' );
		}
	);

	it( 'reads where it was made from its user data', async () => {
		const metadata = await readMetadata(
			picked(
				madeUpClip( {
					recordedUntil: ENDED,
					xyz: '+12.3456-045.6789/',
				} ),
				'clip.mp4',
				'video/mp4'
			)
		);

		expect( metadata.has_position ).toBe( true );
		expect( metadata.position ).toEqual( {
			latitude: 12.3456,
			longitude: -45.6789,
		} );
	} );

	it( 'says nothing of a clip with no time anywhere', async () => {
		const metadata = await readMetadata(
			picked( madeUpClip(), 'clip.mp4', 'video/mp4' )
		);

		expect( metadata.capture_moment ).toBe( '' );
		expect( metadata.length ).toBe( 30 );
	} );
} );
