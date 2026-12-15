/**
 * An overview map's squares. A map prints its cells, each with how many catches it holds and its
 * newest few; as the map zooms out, neighbouring cells merge into bigger squares, 2 × 2, 4 × 4…
 * cells counted from the grid's corner, so a square is always made of whole cells (ADR 0003).
 *
 * License: GPL-2.0-or-later
 */

/**
 * How many of a square's newest catches its popup lists.
 */
const NEWEST = 4;

/**
 * How many of the smallest cells, about 250 m at 45° latitude, go across the world (as in
 * includes/class-cell.php).
 */
const SMALLEST_ACROSS_WORLD = 113360;

/**
 * How many of the smallest cells go across a cell of each size.
 */
const SMALLEST_ACROSS_CELL = { '250m': 1, '1km': 4, '5km': 20 };

/**
 * How wide the map's world is at zoom 0, in pixels: one 256 px tile.
 */
const WORLD_AT_ZOOM_0 = 256;

/**
 * How small a square may get on screen, in pixels, before neighbouring ones merge: big enough to
 * point at, and to shade.
 */
const SMALLEST_SQUARE = 24;

/**
 * A catch a popup lists, as a map prints it.
 *
 * @typedef {Object} Entry
 * @property {number} rank     Its place among the map's catches, newest first, from 0.
 * @property {string} title    Its title.
 * @property {string} date     When it was caught, as the site writes dates, or ''.
 * @property {string} location The name of its location, or '' where the public sees none.
 * @property {string} cover    The address of its cover's small image, or '' with no cover.
 * @property {string} link     The address of its page.
 */

/**
 * A cell as a map prints it.
 *
 * @typedef {Object} Cell
 * @property {number}  x      Its column, counted east from 180° west, from 0.
 * @property {number}  y      Its row, counted south from the map's northern edge, from 0.
 * @property {number}  count  How many of the map's catches it holds.
 * @property {Entry[]} newest Its newest catches, newest first: four at most.
 */

/**
 * A square: one cell, or neighbouring cells merged.
 *
 * @typedef {Object} Square
 * @property {number}  x      Its column, in squares of its size.
 * @property {number}  y      Its row, in squares of its size.
 * @property {number}  across How many cells go across it: 1, 2, 4…
 * @property {number}  count  How many of the map's catches it holds.
 * @property {Entry[]} newest Its newest catches, newest first: four at most.
 */

/**
 * How many cells go across a square at a zoom: 1 while a cell is at least SMALLEST_SQUARE pixels
 * across, then 2, 4… as the map zooms out.
 *
 * @param {string} size The cells' size: 250m, 1km or 5km.
 * @param {number} zoom The map's zoom.
 * @return {number} How many cells across.
 */
export function cellsAcross( size, zoom ) {
	const pixels =
		( ( WORLD_AT_ZOOM_0 * 2 ** zoom ) / SMALLEST_ACROSS_WORLD ) *
		SMALLEST_ACROSS_CELL[ size ];

	return pixels >= SMALLEST_SQUARE
		? 1
		: 2 ** Math.ceil( Math.log2( SMALLEST_SQUARE / pixels ) );
}

/**
 * A square's edges, in degrees, as Cell::bounds() gives a cell's.
 *
 * @param {string} size   The cells' size: 250m, 1km or 5km.
 * @param {Square} square The square, or a cell as one cell across.
 * @return {{south: number, west: number, north: number, east: number}} Its edges.
 */
export function squareEdges( size, square ) {
	const smallest = SMALLEST_ACROSS_CELL[ size ] * square.across;
	const longitude = ( column ) =>
		( column / SMALLEST_ACROSS_WORLD ) * 360 - 180;
	const latitude = ( row ) =>
		( Math.atan(
			Math.sinh( Math.PI * ( 1 - ( 2 * row ) / SMALLEST_ACROSS_WORLD ) )
		) *
			180 ) /
		Math.PI;

	return {
		south: latitude( ( square.y + 1 ) * smallest ),
		west: longitude( square.x * smallest ),
		north: latitude( square.y * smallest ),
		east: longitude( ( square.x + 1 ) * smallest ),
	};
}

/**
 * Merges cells into squares of so many cells across.
 *
 * @param {Cell[]} cells  The map's cells.
 * @param {number} across How many cells go across a square: 1, 2, 4…
 * @return {Square[]} The squares holding catches, in the order their first cell came.
 */
export function mergeCells( cells, across ) {
	const squares = new Map();
	for ( const cell of cells ) {
		const x = Math.floor( cell.x / across );
		const y = Math.floor( cell.y / across );
		const key = `${ x }:${ y }`;
		const square = squares.get( key ) ?? {
			x,
			y,
			across,
			count: 0,
			newest: [],
		};
		square.count += cell.count;
		// A cell's newest few hold any square's: the newest of a square are the newest of its cells' newest.
		square.newest = [ ...square.newest, ...cell.newest ]
			.sort( ( one, other ) => one.rank - other.rank )
			.slice( 0, NEWEST );
		squares.set( key, square );
	}

	return [ ...squares.values() ];
}

/**
 * A square's ID, as the Catches page takes it to list the square's catches (the PHP Square): its
 * north-west cell's ID, as a catch's cell is saved, then how many cells go across it when that's
 * more than one, such as 1km-8321-11873 or 1km-8320-11872-4.
 *
 * @param {string} size   The cells' size: 250m, 1km or 5km.
 * @param {Square} square The square.
 * @return {string} Its ID.
 */
export function squareId( size, square ) {
	const corner = `${ size }-${ square.x * square.across }-${
		square.y * square.across
	}`;

	return square.across > 1 ? `${ corner }-${ square.across }` : corner;
}
