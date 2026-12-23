/**
 * Keeps the shorter of two columns in view as the page scrolls, as a page layout's columns
 * (page-columns.js) and the Stats block's (stats.js) do. Each column is sticky in its style; this
 * says how far from the window's top it holds: near the top if it fits the window, else with its
 * foot just above the window's foot (see stick.js). The longer column fills the columns' height,
 * so only the shorter moves. It's worked out again whenever a column's height or the window
 * changes, as when photos load, a map draws or a fold opens. Without this script, neither column
 * moves.
 *
 * Plain JavaScript with no WordPress scripts, as the site's visitors load it.
 *
 * License: GPL-2.0-or-later
 */
import { holdsAt } from './stick';

/**
 * How much of the window's top WordPress's admin bar covers, for a signed-in visitor.
 *
 * @return {number} Its height, in px, or 0.
 */
function adminBar() {
	const bar = document.getElementById( 'wpadminbar' );
	return bar && window.getComputedStyle( bar ).position === 'fixed'
		? bar.offsetHeight
		: 0;
}

/**
 * Sets where each column holds as the page scrolls, as its style's --creel-holds-at, and again
 * whenever a column's height or the window changes.
 *
 * @param {NodeList|HTMLElement[]} columns The columns, side by side while their style holds them.
 */
export function holdShorter( columns ) {
	if ( ! columns.length ) {
		return;
	}
	const hold = () => {
		const under = adminBar();
		for ( const column of columns ) {
			column.style.setProperty(
				'--creel-holds-at',
				`${ holdsAt( column.offsetHeight, window.innerHeight, under ) }px`
			);
		}
	};
	hold();
	const resized = new window.ResizeObserver( hold );
	columns.forEach( ( column ) => resized.observe( column ) );
	window.addEventListener( 'resize', hold );
}
