/**
 * The Stats block's year drop-down: picking a year shows it at once, opening the address the
 * drop-down's form would send, a plain GET form the page prints with a Show button for browsers
 * without JavaScript. All time is the page's own address, with no year.
 *
 * Plain JavaScript with no WordPress scripts, as the site's visitors load it.
 *
 * License: GPL-2.0-or-later
 */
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
