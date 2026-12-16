/**
 * Asks to confirm ticking Settings › creel › Data's "Delete all creel data when creel is deleted",
 * with how much it deletes, which the box carries (Settings::render_delete_data_field()).
 * Cancelling leaves it unticked. Unticking it asks nothing.
 *
 * License: GPL-2.0-or-later
 */

document
	.querySelectorAll( 'input[type="checkbox"][data-confirm]' )
	.forEach( ( box ) => {
		box.addEventListener( 'click', ( event ) => {
			// A click has already ticked the box: cancelling the click unticks it again.
			// eslint-disable-next-line no-alert -- wp-admin's own way to confirm what can't be undone.
			if ( box.checked && ! window.confirm( box.dataset.confirm ) ) {
				event.preventDefault();
			}
		} );
	} );
