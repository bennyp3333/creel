/**
 * Tests for how the Upload screen sorts the import's files: those that need a look first, then
 * those still on their way, with the rest folded into one line.
 *
 * License: GPL-2.0-or-later
 */
import { describe, expect, it } from 'vitest';
import { summarise } from './summary';

/**
 * An import's file.
 *
 * @param {string} name     Its name.
 * @param {string} status   Its status.
 * @param {number} received How many of its 10 bytes were sent.
 * @return {Object} The file.
 */
const file = ( name, status, received = 0 ) => ( {
	name,
	status,
	size: 10,
	received,
} );

const names = ( files ) => files.map( ( each ) => each.name );

describe( 'summarise', () => {
	const files = [
		file( 'added-1.jpg', 'added' ),
		file( 'heic.heic', 'no-heic' ),
		file( 'in-creel.jpg', 'in-creel' ),
		file( 'clip.mp4', 'no-videos' ),
		file( 'sending.jpg', 'uploading', 5 ),
		file( 'failed.jpg', 'failed' ),
		file( 'notes.txt', 'refused' ),
		file( 'big.mp4', 'too-big' ),
		file( 'waiting.jpg', 'waiting' ),
		file( 'added-2.jpg', 'added' ),
		file( 'reading.jpg', 'reading' ),
	];

	it( 'puts the files that need a look first: failed, too big, already in creel, then refused', () => {
		expect( names( summarise( files ).needsALook ) ).toEqual( [
			'failed.jpg',
			'big.mp4',
			'in-creel.jpg',
			'clip.mp4',
			'heic.heic',
			'notes.txt',
		] );
	} );

	it( 'then the files still on their way, the one being sent first', () => {
		expect( names( summarise( files ).underway ) ).toEqual( [
			'sending.jpg',
			'waiting.jpg',
			'reading.jpg',
		] );
	} );

	it( 'folds the files added', () => {
		expect( names( summarise( files ).added ) ).toEqual( [
			'added-1.jpg',
			'added-2.jpg',
		] );
	} );

	it( 'counts the files settled, with the part sent of the one on its way', () => {
		// Eight of eleven are settled, and half of one more is sent.
		expect( summarise( files ).progress ).toBeCloseTo( 8.5 / 11 );
	} );

	it( 'is whole with no files', () => {
		expect( summarise( [] ) ).toEqual( {
			needsALook: [],
			underway: [],
			added: [],
			progress: 1,
		} );
	} );
} );
