/**
 * Tests for Groups' timeline: the days of an upload's catches and the gaps between their files.
 *
 * License: GPL-2.0-or-later
 */
import { describe, expect, it } from 'vitest';
import { dateOf, gapBefore, gapBetween } from './timeline';

/**
 * A made-up file of the import.
 *
 * @param {string} name     Its name.
 * @param {string} [moment] When it was taken on 14 June 2026, as HH:MM:SS, or '' for no time.
 * @param {number} [length] How long a video runs, in seconds.
 * @return {Object} The file.
 */
const file = ( name, moment = '', length = 0 ) => ( {
	name,
	kind: name.endsWith( '.mp4' ) ? 'video' : 'photo',
	metadata: {
		capture_moment: moment ? `2026-06-14 ${ moment }.00` : '',
		length,
	},
} );

describe( 'dateOf', () => {
	it( "is the date of a catch's earliest file, or none", () => {
		expect(
			dateOf( [ file( 'a.jpg' ), file( 'b.jpg', '06:30:00' ) ] )
		).toBe( '2026-06-14' );
		expect( dateOf( [ file( 'a.jpg' ) ] ) ).toBe( '' );
	} );
} );

describe( 'gapBefore', () => {
	it( 'is the time since the file before ended, a video at its end', () => {
		const files = [
			file( 'a.mp4', '06:30:00', 90 ),
			file( 'b.jpg', '06:33:00' ),
		];

		expect( gapBefore( files, 1 ) ).toEqual( {
			fromVideoAbove: false,
			ms: 90 * 1000,
		} );
	} );

	it( 'says a still is from the video above, its own or after another of its stills', () => {
		const files = [
			file( 'clip.mp4', '11:00:00', 2 ),
			file( 'clip(1).jpg', '11:30:00' ),
			file( 'clip(2).jpg', '11:31:00' ),
			file( 'other(1).jpg', '11:32:00' ),
		];

		expect( gapBefore( files, 1 ).fromVideoAbove ).toBe( true );
		expect( gapBefore( files, 2 ).fromVideoAbove ).toBe( true );
		expect( gapBefore( files, 3 ).fromVideoAbove ).toBe( false );
	} );

	it( 'has no time when a file has none', () => {
		expect(
			gapBefore( [ file( 'a.jpg', '06:30:00' ), file( 'b.jpg' ) ], 1 ).ms
		).toBeNull();
	} );
} );

describe( 'gapBetween', () => {
	it( "is the time from one catch's last file to the next's first", () => {
		expect(
			gapBetween(
				[
					file( 'a.jpg', '06:30:00' ),
					file( 'b.mp4', '06:31:00', 60 ),
				],
				[ file( 'c.jpg', '06:45:00' ) ]
			)
		).toBe( 13 * 60 * 1000 );
	} );
} );
