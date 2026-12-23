/**
 * The Stats block on the site: its year drop-down, and its shorter column staying in view.
 *
 * Picking a year shows it at once, opening the address the drop-down's form would send, a plain
 * GET form the page prints with a Show button for browsers without JavaScript. All time is the
 * page's own address, with no year.
 *
 * When the block sits in two columns, the totals and graphs beside the species table, the shorter
 * stays in view as the page scrolls, as a catch page's columns do (see page-columns/hold.js). Each
 * side is sticky in the block's style only while the two sit side by side.
 *
 * Plain JavaScript with no WordPress scripts, as the site's visitors load it.
 *
 * License: GPL-2.0-or-later
 */
import { holdShorter } from './page-columns/hold';

for ( const dropDown of document.querySelectorAll(
	'.wp-block-creel-stats select[name="year"]'
) ) {
	dropDown.addEventListener( 'change', () => {
		const fields = new URLSearchParams(
			new window.FormData( dropDown.form )
		);
		if ( ! dropDown.value ) {
			fields.delete( 'year' );
		}
		const address = new URL( dropDown.form.action );
		address.search = fields.toString();
		window.location.assign( address.href );
	} );
}

holdShorter(
	document.querySelectorAll(
		'.wp-block-creel-stats:not(.creel-one-column) > .creel-stats-sides > .creel-stats-side'
	)
);
