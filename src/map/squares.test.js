/**
 * Tests for an overview map's squares: cells merged as the map zooms out.
 *
 * License: GPL-2.0-or-later
 */
import { describe, expect, test } from 'vitest';
import { cellsAcross, mergeCells, squareEdges, squareId } from './squares';

/**
 * A printed cell with no catches listed, for tests about counts.
 *
 * @param {number} x     Its column.
 * @param {number} y     Its row.
 * @param {number} count How many catches it holds.
 * @return {Object} The cell, as a map prints it.
 */
const cell = ( x, y, count ) => ( { x, y, count, newest: [] } );

describe( 'Merging cells into squares', () => {
	test( 'adds up the catches of the cells in each square, counted from the grid’s corner', () => {
		const squares = mergeCells(
			[ cell( 10, 20, 2 ), cell( 11, 21, 3 ), cell( 12, 20, 1 ) ],
			2
		);

		expect(
			squares.map( ( { x, y, across, count } ) => ( {
				x,
				y,
				across,
				count,
			} ) )
		).toEqual( [
			{ x: 5, y: 10, across: 2, count: 5 },
			{ x: 6, y: 10, across: 2, count: 1 },
		] );
	} );

	test( 'lists each square’s four newest catches from all its cells, newest first', () => {
		// Each catch's rank is its place among the map's catches, newest first.
		const entry = ( rank ) => ( { rank, title: `Catch ${ rank }` } );
		const [ square ] = mergeCells(
			[
				{ x: 4, y: 6, count: 2, newest: [ entry( 5 ), entry( 9 ) ] },
				{
					x: 5,
					y: 7,
					count: 6,
					newest: [ entry( 1 ), entry( 4 ), entry( 7 ), entry( 8 ) ],
				},
			],
			2
		);

		expect( square.count ).toBe( 8 );
		expect( square.newest.map( ( { title } ) => title ) ).toEqual( [
			'Catch 1',
			'Catch 4',
			'Catch 5',
			'Catch 7',
		] );
	} );

	test( 'keeps a cell as it is when squares are one cell across', () => {
		const newest = [ { rank: 3, title: 'Catch 3' } ];

		expect( mergeCells( [ { x: 8, y: 9, count: 1, newest } ], 1 ) ).toEqual(
			[ { x: 8, y: 9, across: 1, count: 1, newest } ]
		);
	} );
} );

describe( 'How many cells go across a square', () => {
	test( 'one while a cell is big enough to see, then 2, 4… as the map zooms out', () => {
		// A 1 km cell is about 296 px across at zoom 15, 37 px at 12, 18.5 px at 11 and 9 px at 10.
		expect(
			[ 15, 12, 11, 10, 8 ].map( ( zoom ) => cellsAcross( '1km', zoom ) )
		).toEqual( [ 1, 1, 2, 4, 16 ] );
	} );

	test( 'follows the cell size', () => {
		// A 250 m cell is about 37 px at zoom 14; a 5 km one is 46 px at zoom 10 and 23 px at 9.
		expect(
			[ 14, 13 ].map( ( zoom ) => cellsAcross( '250m', zoom ) )
		).toEqual( [ 1, 2 ] );
		expect(
			[ 10, 9 ].map( ( zoom ) => cellsAcross( '5km', zoom ) )
		).toEqual( [ 1, 2 ] );
	} );
} );

describe( 'A square’s edges', () => {
	/**
	 * Edges as creel's PHP Cell class gives them, matched to about a centimetre.
	 *
	 * @param {Object} edges The edges Cell::bounds() gives.
	 * @return {Object} What the edges found should equal.
	 */
	const near = ( edges ) =>
		Object.fromEntries(
			Object.entries( edges ).map( ( [ side, degrees ] ) => [
				side,
				expect.closeTo( degrees, 7 ),
			] )
		);

	test( 'are its cell’s while it’s one cell', () => {
		// Cell::bounds() for 5km-2000-1500.
		expect( squareEdges( '5km', { x: 2000, y: 1500, across: 1 } ) ).toEqual(
			near( {
				south: 64.2940883701,
				west: -52.9710656316,
				north: 64.3216241455,
				east: -52.9075511644,
			} )
		);
	} );

	test( 'are its cells’ outer edges when it merges them', () => {
		// The square of 2 × 2 cells from 1km-7000-10000 to 1km-7001-10001, by Cell::bounds().
		expect( squareEdges( '1km', { x: 3500, y: 5000, across: 2 } ) ).toEqual(
			near( {
				south: 46.7039471928,
				west: -91.0797459421,
				north: 46.7213668625,
				east: -91.0543401553,
			} )
		);
	} );
} );

describe( 'A square’s ID, as the Catches page takes it', () => {
	test( 'is its cell’s while it’s one cell', () => {
		expect( squareId( '1km', { x: 8321, y: 11873, across: 1 } ) ).toBe(
			'1km-8321-11873'
		);
	} );

	test( 'is its north-west cell’s and how many cells go across it when it merges them', () => {
		// The PHP Square reads 1km-8320-11872-4 as the same square.
		expect( squareId( '1km', { x: 2080, y: 2968, across: 4 } ) ).toBe(
			'1km-8320-11872-4'
		);
		expect( squareId( '250m', { x: 3, y: 5, across: 2 } ) ).toBe(
			'250m-6-10-2'
		);
	} );
} );
