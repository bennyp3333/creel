/**
 * The Gear page's folds: on a phone, its combo cards and compartments start folded to one line,
 * opening on a tap. The page prints each one open, as a <details>, and the Gear list's style says
 * which start folded by the list's own width (--creel-gear-starts, in blocks/gear-list/style.css),
 * since CSS can't fold a <details> itself. Without this script, they all stay open.
 *
 * Plain JavaScript with no WordPress scripts, as the site's visitors load it.
 *
 * License: GPL-2.0-or-later
 */
for ( const box of document.querySelectorAll(
	'.wp-block-creel-gear-list .creel-gear-box[open]'
) ) {
	const starts = window
		.getComputedStyle( box )
		.getPropertyValue( '--creel-gear-starts' );
	if ( 'folded' === starts.trim() ) {
		box.open = false;
	}
}
