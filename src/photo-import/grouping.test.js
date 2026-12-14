/**
 * Tests for photo import's grouping rule: which picked files make one catch, in what order they're
 * sent, and each catch's time and position. Every position is made up.
 *
 * License: GPL-2.0-or-later
 */
import { describe, expect, it } from 'vitest';
import { groupFiles } from './grouping';

/**
 * A picked file, as the grouping rule takes it.
 *
 * @param {string} name   Its name.
 * @param {string} moment When it was taken, as HH:MM:SS or HH:MM:SS.hh on 14 June 2026, or '' if
 *                        not known.
 * @param {Object} [more] Its kind (photo by default), length in seconds and position.
 * @return {Object} The file.
 */
const file = ( name, moment, more = {} ) => ( {
	name,
	kind: 'photo',
	capture_moment: moment
		? `2026-06-14 ${ moment.includes( '.' ) ? moment : `${ moment }.00` }`
		: '',
	length: 0,
	position: null,
	...more,
} );

/**
 * The groups' files, by name.
 *
 * @param {Object[]} groups The groups.
 * @return {string[][]} Each group's files' names.
 */
const names = ( groups ) =>
	groups.map( ( group ) => group.files.map( ( each ) => each.name ) );

describe( 'groupFiles', () => {
	it( 'puts a file taken within 5 minutes of the one before into the same catch', () => {
		const groups = groupFiles( [
			file( 'a.jpg', '06:30:00' ),
			file( 'b.jpg', '06:33:00' ),
			file( 'c.jpg', '06:37:30' ),
			file( 'd.jpg', '06:43:00' ),
		] );

		expect( names( groups ) ).toEqual( [
			[ 'a.jpg', 'b.jpg', 'c.jpg' ],
			[ 'd.jpg' ],
		] );
	} );

	it( 'counts exactly 5 minutes as within', () => {
		const groups = groupFiles( [
			file( 'a.jpg', '06:30:00' ),
			file( 'b.jpg', '06:35:00' ),
		] );

		expect( names( groups ) ).toEqual( [ [ 'a.jpg', 'b.jpg' ] ] );
	} );

	it( 'takes the gap it is given', () => {
		const files = [
			file( 'a.jpg', '06:30:00' ),
			file( 'b.jpg', '06:38:00' ),
		];

		expect( names( groupFiles( files, { gap: 10 } ) ) ).toEqual( [
			[ 'a.jpg', 'b.jpg' ],
		] );
		expect( names( groupFiles( files, { gap: 2 } ) ) ).toEqual( [
			[ 'a.jpg' ],
			[ 'b.jpg' ],
		] );
	} );

	it( 'sorts files and catches by when they were taken', () => {
		const groups = groupFiles( [
			file( 'late.jpg', '09:00:00' ),
			file( 'b.jpg', '06:31:00' ),
			file( 'a.jpg', '06:30:00' ),
		] );

		expect( names( groups ) ).toEqual( [
			[ 'a.jpg', 'b.jpg' ],
			[ 'late.jpg' ],
		] );
	} );

	it( 'lets a video span its start to its end', () => {
		const groups = groupFiles( [
			file( 'release.mp4', '06:30:00', { kind: 'video', length: 600 } ),
			file( 'after.jpg', '06:44:00' ),
			file( 'next.jpg', '06:50:00' ),
		] );

		expect( names( groups ) ).toEqual( [
			[ 'release.mp4', 'after.jpg' ],
			[ 'next.jpg' ],
		] );
	} );

	it( 'measures from the latest end, not the last start', () => {
		const groups = groupFiles( [
			file( 'long.mp4', '06:30:00', { kind: 'video', length: 1200 } ),
			file( 'during.jpg', '06:35:00' ),
			file( 'after.jpg', '06:53:00' ),
		] );

		expect( names( groups ) ).toEqual( [
			[ 'long.mp4', 'during.jpg', 'after.jpg' ],
		] );
	} );

	it( "always puts a still with its video's catch, right after the video", () => {
		const groups = groupFiles( [
			file( '20260614_063000.mp4', '06:30:00', {
				kind: 'video',
				length: 40,
			} ),
			file( 'photo.jpg', '06:31:00' ),
			// Taken from the video at home, hours later.
			file( '20260614_063000(1).jpg', '20:00:00' ),
			file( '20260614_063000(2).JPG', '' ),
			file( 'dinner.jpg', '20:02:00' ),
		] );

		expect( names( groups ) ).toEqual( [
			[
				'20260614_063000.mp4',
				'20260614_063000(1).jpg',
				'20260614_063000(2).JPG',
				'photo.jpg',
			],
			[ 'dinner.jpg' ],
		] );
	} );

	it( 'groups a still by its own time when its video is not in the upload', () => {
		const groups = groupFiles( [
			file( 'a.jpg', '06:30:00' ),
			file( '20260614_063000(1).jpg', '06:32:00' ),
		] );

		expect( names( groups ) ).toEqual( [
			[ 'a.jpg', '20260614_063000(1).jpg' ],
		] );
	} );

	it( 'makes a catch of each file with no time, after the others', () => {
		const groups = groupFiles( [
			file( 'unknown-1.gif', '' ),
			file( 'a.jpg', '06:30:00' ),
			file( 'unknown-2.gif', '' ),
		] );

		expect( names( groups ) ).toEqual( [
			[ 'a.jpg' ],
			[ 'unknown-1.gif' ],
			[ 'unknown-2.gif' ],
		] );
		expect( groups[ 1 ].time ).toBe( '' );
	} );

	it( "gives a catch its earliest file's time and its first position", () => {
		const groups = groupFiles( [
			file( 'c.jpg', '06:34:00', {
				position: { latitude: 12.9, longitude: -45.9 },
			} ),
			file( 'a.jpg', '06:30:00.47' ),
			file( 'b.jpg', '06:32:00', {
				position: { latitude: 12.3, longitude: -45.6 },
			} ),
		] );

		expect( groups ).toEqual( [
			expect.objectContaining( {
				time: '2026-06-14 06:30:00.47',
				position: { latitude: 12.3, longitude: -45.6 },
			} ),
		] );
	} );

	it( 'gives no position to a catch with none', () => {
		expect(
			groupFiles( [ file( 'a.jpg', '06:30:00' ) ] )[ 0 ].position
		).toBeNull();
	} );
} );
