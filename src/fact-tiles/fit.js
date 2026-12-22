/**
 * Fitting a fact card's value (Fact_Tiles) to its tile, on one line.
 *
 * License: GPL-2.0-or-later
 */

/**
 * The smallest a value shrinks to, as a percentage of its size, before it's cut (decided in #177).
 */
const SMALLEST_PERCENT = 70;

/**
 * How a value fits its room.
 *
 * @param {function(number): number} widthAt How wide the value is at a percentage of its size.
 * @param {number}                   room    How wide its room is.
 * @return {{percent: number, cut: boolean}} The percentage of its size to show it at, and whether
 *                                           it's still too wide there, to be cut.
 */
export function fit( widthAt, room ) {
	const fullWidth = widthAt( 100 );
	if ( fullWidth <= room ) {
		return { percent: 100, cut: false };
	}
	// A line of text's width follows its size, near enough: the first guess is that, and fits or
	// all but fits. Then a step at a time down to the size that does.
	let percent = Math.max(
		SMALLEST_PERCENT,
		Math.floor( ( 100 * room ) / fullWidth )
	);
	let tooWide = widthAt( percent ) > room;
	while ( tooWide && percent > SMALLEST_PERCENT ) {
		percent--;
		tooWide = widthAt( percent ) > room;
	}
	return { percent, cut: tooWide };
}
