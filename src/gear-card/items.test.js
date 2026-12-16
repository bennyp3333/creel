/**
 * Tests for the Gear card sidebar's chosen items.
 *
 * License: GPL-2.0-or-later
 */
import { describe, expect, test } from 'vitest';
import { inOrder, pickGear } from './items';

const combo4 = {
	id: 30,
	kind: 'combo',
	parts: { rod: 3, reel: 4, main_line: 5, leader: 0 },
};

describe( 'Picking a gear item', () => {
	test( 'adds it after those picked before', () => {
		expect(
			pickGear( [ { id: 12 } ], { id: 7, kind: 'bait', parts: {} } )
		).toEqual( [ { id: 12 }, { id: 7 } ] );
	} );

	test( 'keeps a copy of a combo’s parts as they are now', () => {
		expect( pickGear( [ { id: 12 } ], combo4 ) ).toEqual( [
			{ id: 12 },
			{ id: 30, parts: { rod: 3, reel: 4, main_line: 5, leader: 0 } },
		] );
	} );

	test( 'leaves out a combo’s parts that are retired, as the Gear page does', () => {
		expect( pickGear( [], combo4, [ 4 ] ) ).toEqual( [
			{ id: 30, parts: { rod: 3, reel: 0, main_line: 5, leader: 0 } },
		] );
	} );

	test( 'again, for a combo, brings its parts up to date where it is', () => {
		const items = [
			{ id: 30, parts: { rod: 3, reel: 4, main_line: 5, leader: 0 } },
			{ id: 12 },
		];
		const respooled = {
			...combo4,
			parts: { rod: 3, reel: 4, main_line: 9, leader: 10 },
		};

		expect( pickGear( items, respooled ) ).toEqual( [
			{ id: 30, parts: { rod: 3, reel: 4, main_line: 9, leader: 10 } },
			{ id: 12 },
		] );
	} );

	test( 'again, for any other item, leaves it where it is', () => {
		const items = [ { id: 12 }, { id: 7 } ];

		expect( pickGear( items, { id: 12, kind: 'rod', parts: {} } ) ).toEqual(
			items
		);
	} );
} );

describe( 'Putting the items in a new order', () => {
	const items = [
		{ id: 12 },
		{ id: 30, parts: { rod: 3, reel: 4, main_line: 5, leader: 0 } },
		{ id: 7 },
	];

	test( 'moves each with its parts', () => {
		expect( inOrder( items, [ 30, 12, 7 ] ) ).toEqual( [
			{ id: 30, parts: { rod: 3, reel: 4, main_line: 5, leader: 0 } },
			{ id: 12 },
			{ id: 7 },
		] );
	} );

	test( 'leaves out an item taken out', () => {
		expect( inOrder( items, [ 12, 7 ] ) ).toEqual( [
			{ id: 12 },
			{ id: 7 },
		] );
	} );
} );
