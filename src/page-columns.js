/**
 * A page layout's two columns on the site (Page_Columns): its style, and the shorter column staying
 * in view. Each column is sticky (page-columns.css); this says how far from the window's top it
 * holds: near the top if it fits the window, else with its foot just above the window's foot (see
 * page-columns/stick.js). The longer column fills the columns' height, so only the shorter moves.
 * It's worked out again whenever a column's height or the window changes, as when photos load, a
 * map draws or a fold opens. Without this script, neither column moves.
 *
 * Plain JavaScript with no WordPress scripts, as the site's visitors load it.
 *
 * License: GPL-2.0-or-later
 */
import { holdsAt } from './page-columns/stick';
import './page-columns.css';

/**
 * The page's columns, side by side on a computer.
 */
const columns = document.querySelectorAll(
	'.creel-page-columns:not(.creel-one-column) > .wp-block-column'
);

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
 * Sets where each column holds as the page scrolls.
 */
function hold() {
	const under = adminBar();
	for ( const column of columns ) {
		column.style.setProperty(
			'--creel-holds-at',
			`${ holdsAt( column.offsetHeight, window.innerHeight, under ) }px`
		);
	}
}

if ( columns.length ) {
	hold();
	const resized = new window.ResizeObserver( hold );
	columns.forEach( ( column ) => resized.observe( column ) );
	window.addEventListener( 'resize', hold );
}
