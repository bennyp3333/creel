/**
 * Tests for what the uploader reads from a photo before sending it. The facts must match what the
 * server reads (File_Facts), as the server finds copies by them.
 *
 * License: GPL-2.0-or-later
 */
import { describe, expect, it } from 'vitest';
import { readFacts } from './file-facts';
import {
	madeUpJpeg,
	madeUpPng,
	madeUpWebp,
	notAPhoto,
} from './test/made-up-photos';

describe( 'readFacts', () => {
	it( 'reads when a photo was taken, its image ID and that it says where', async () => {
		const facts = await readFacts(
			madeUpJpeg( {
				taken: '2026:06:14 06:32:10',
				subSeconds: '47',
				imageId: 'C0FFEE00C0FFEE00C0FFEE00C0FFEE00',
				latitude: 12.3456,
				longitude: -45.6789,
			} )
		);

		expect( facts ).toEqual( {
			capture_moment: '2026-06-14 06:32:10.47',
			utc_offset: '',
			image_id: 'C0FFEE00C0FFEE00C0FFEE00C0FFEE00',
			has_position: true,
			position: {
				latitude: expect.closeTo( 12.3456, 6 ),
				longitude: expect.closeTo( -45.6789, 6 ),
			},
		} );
	} );

	it( 'reads a little-endian EXIF block, as many phones write it', async () => {
		const facts = await readFacts(
			madeUpJpeg( {
				taken: '2026:06:14 06:32:10',
				latitude: -12.3456,
				longitude: 45.6789,
				littleEndian: true,
			} )
		);

		expect( facts.capture_moment ).toBe( '2026-06-14 06:32:10.00' );
		expect( facts.has_position ).toBe( true );
	} );

	it( 'finds the EXIF block after another APP1 segment', async () => {
		const facts = await readFacts(
			madeUpJpeg( { taken: '2026:06:14 06:32:10', xmpFirst: true } )
		);

		expect( facts.capture_moment ).toBe( '2026-06-14 06:32:10.00' );
	} );

	it.each( [
		[ '4', '40' ],
		[ '476', '47' ],
		[ 'ab', '00' ],
	] )(
		'keeps sub-seconds %s to the hundredth, as %s',
		async ( subSeconds, hundredths ) => {
			const facts = await readFacts(
				madeUpJpeg( { taken: '2026:06:14 06:32:10', subSeconds } )
			);

			expect( facts.capture_moment ).toBe(
				`2026-06-14 06:32:10.${ hundredths }`
			);
		}
	);

	it( 'falls back to when the photo was digitized', async () => {
		const facts = await readFacts(
			madeUpJpeg( { digitized: '2026:06:14 06:32:11' } )
		);

		expect( facts.capture_moment ).toBe( '2026-06-14 06:32:11.00' );
	} );

	it.each( [
		[ 'a date that does not exist', '2026:02:30 06:32:10' ],
		[ 'an hour past 23', '2026:06:14 24:00:00' ],
		[
			'a blank date, as cameras without a clock write it',
			'    :  :     :  :  ',
		],
	] )( 'gives no moment for %s', async ( _, taken ) => {
		expect(
			( await readFacts( madeUpJpeg( { taken } ) ) ).capture_moment
		).toBe( '' );
	} );

	it.each( [
		[ 'zeros', '00000000000000000000000000000000' ],
		[ 'text that is not printable', 'C0FFEE\u0001' ],
		[
			'the camera model code Samsung phones write in every photo',
			'F50XLPE00SM',
		],
		[
			'hex digits short of the 128 bits EXIF asks for',
			'C0FFEE00C0FFEE00',
		],
	] )( 'gives no image ID for one filled with %s', async ( _, imageId ) => {
		expect(
			( await readFacts( madeUpJpeg( { imageId } ) ) ).image_id
		).toBe( '' );
	} );

	it.each( [
		[ 'no GPS at all', {} ],
		[ 'only a latitude', { latitude: 12.3456 } ],
		[ '0, 0, often written for no fix', { latitude: 0, longitude: 0 } ],
		[
			'a void fix',
			{ latitude: 12.3456, longitude: -45.6789, gpsStatus: 'V' },
		],
		[ 'a latitude past 90', { latitude: 91.5, longitude: -45.6789 } ],
	] )( 'says a photo with %s does not say where', async ( _, gps ) => {
		expect(
			(
				await readFacts(
					madeUpJpeg( { taken: '2026:06:14 06:32:10', ...gps } )
				)
			).has_position
		).toBe( false );
	} );

	it.each( [
		[ 'PNG', madeUpPng ],
		[ 'WebP', madeUpWebp ],
	] )( 'reads the facts of a %s, as the server does', async ( _, madeUp ) => {
		const facts = await readFacts(
			madeUp( {
				taken: '2026:06:14 06:32:10',
				subSeconds: '47',
				imageId: 'C0FFEE00C0FFEE00C0FFEE00C0FFEE00',
				latitude: 12.3456,
				longitude: -45.6789,
			} )
		);

		expect( facts ).toEqual( {
			capture_moment: '2026-06-14 06:32:10.47',
			utc_offset: '',
			image_id: 'C0FFEE00C0FFEE00C0FFEE00C0FFEE00',
			has_position: true,
			position: {
				latitude: expect.closeTo( 12.3456, 6 ),
				longitude: expect.closeTo( -45.6789, 6 ),
			},
		} );
	} );

	it( 'gives no facts for a file that is not a photo', async () => {
		expect( await readFacts( notAPhoto() ) ).toEqual( {
			capture_moment: '',
			utc_offset: '',
			image_id: '',
			has_position: false,
			position: null,
		} );
	} );

	it( 'gives no facts for a damaged EXIF block', async () => {
		const bytes = madeUpJpeg( {
			taken: '2026:06:14 06:32:10',
			latitude: 12.3456,
			longitude: -45.6789,
		} );

		// Cut off partway through the block, as if only part of the file was read.
		expect(
			( await readFacts( bytes.slice( 0, 60 ) ) ).capture_moment
		).toBe( '' );
	} );

	it( 'reads the facts from an ArrayBuffer too', async () => {
		const bytes = madeUpJpeg( { taken: '2026:06:14 06:32:10' } );

		expect( ( await readFacts( bytes.buffer ) ).capture_moment ).toBe(
			'2026-06-14 06:32:10.00'
		);
	} );
} );
