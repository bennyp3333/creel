/**
 * Keeps the shorter of two columns in view as the page scrolls, as a page layout's columns
 * (page-columns.js) and the Stats block's (stats.js) do. Each column is sticky in its style; this
 * says how far from the window's top it holds: near the top, below whatever stays there (WordPress's
 * admin bar, a site header set to Sticky), if it fits the window below that, else with its foot
 * just above the window's foot (see stick.js). The longer column fills the columns' height, so only
 * the shorter moves. It's worked out again whenever a column's height, a sticky block's or the
 * window changes, as when photos load, a map draws, a fold opens or the header's menu wraps.
 * Without this script, neither column moves.
 *
 * Plain JavaScript with no WordPress scripts, as the site's visitors load it.
 *
 * License: GPL-2.0-or-later
 */
import { holdsAt } from './stick';

/**
 * Blocks set to Sticky in the Site Editor (Position), as WordPress marks them.
 */
const STICKY_BLOCKS = '.is-position-sticky';

/**
 * What keeps a block set to Sticky in the window while the columns scroll past: the block itself,
 * or the box around it that stays, as a theme can make a header sticky for a block in it. A box
 * stays if it's fixed, or sticky within something that holds the columns. Only a block before the
 * columns can stay over them: not one in them or after them. A block set to Sticky in a wrapper no
 * taller than itself goes up with the page, and nothing keeps it.
 *
 * @param {Element} block  The block.
 * @param {Element} column One of the columns.
 * @return {?Element} What stays, or null.
 */
function keeperOf( block, column ) {
	// Exactly PRECEDING: a block around the columns is CONTAINS too; one in or after them, not.
	if (
		column.compareDocumentPosition( block ) !==
		window.Node.DOCUMENT_POSITION_PRECEDING
	) {
		return null;
	}
	for ( let box = block; box.parentElement; box = box.parentElement ) {
		const { position } = window.getComputedStyle( box );
		if (
			position === 'fixed' ||
			( position === 'sticky' && box.parentElement.contains( column ) )
		) {
			return box;
		}
	}
	return null;
}

/**
 * How much of the window's top stays covered as the page scrolls: by WordPress's admin bar, for a
 * signed-in visitor, and by what keeps a block set to Sticky there, such as a site header, which
 * holds under the bar.
 *
 * @param {Element} column One of the columns.
 * @return {number} How far down from the window's top it's covered, in px, or 0.
 */
function coveredTop( column ) {
	const bar = document.getElementById( 'wpadminbar' );
	let covered =
		bar && window.getComputedStyle( bar ).position === 'fixed'
			? bar.offsetHeight
			: 0;
	for ( const block of document.querySelectorAll( STICKY_BLOCKS ) ) {
		const keeper = keeperOf( block, column );
		const top =
			keeper && parseFloat( window.getComputedStyle( keeper ).top );
		if ( keeper && ! Number.isNaN( top ) ) {
			covered = Math.max(
				covered,
				top + keeper.getBoundingClientRect().height
			);
		}
	}
	return covered;
}

/**
 * Sets where each column holds as the page scrolls, as its style's --creel-holds-at, and again
 * whenever a column's height, a sticky block's or the window changes.
 *
 * @param {NodeList|HTMLElement[]} columns The columns, side by side while their style holds them.
 */
export function holdShorter( columns ) {
	if ( ! columns.length ) {
		return;
	}
	const hold = () => {
		const under = coveredTop( columns[ 0 ] );
		for ( const column of columns ) {
			column.style.setProperty(
				'--creel-holds-at',
				`${ holdsAt( column.offsetHeight, window.innerHeight, under ) }px`
			);
		}
	};
	hold();
	// The columns, each block set to Sticky and what keeps it: their whole boxes, padding and
	// borders too, as a header's covers the window.
	const watched = new Set( columns );
	for ( const block of document.querySelectorAll( STICKY_BLOCKS ) ) {
		watched.add( block ).add( keeperOf( block, columns[ 0 ] ) ?? block );
	}
	const resized = new window.ResizeObserver( hold );
	watched.forEach( ( element ) =>
		resized.observe( element, { box: 'border-box' } )
	);
	window.addEventListener( 'resize', hold );
}
