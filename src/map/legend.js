/**
 * A map's legend (Map_Html::legend_box()): an (i) button in the map's corner, closed at first,
 * that opens what the legend says beside it, and closes it again. A legend swapped in later works
 * too, as the page listens for every press.
 *
 * License: GPL-2.0-or-later
 */

/**
 * Lets each map legend's (i) button on the page open and close it.
 */
export function toggleLegendsOnPress() {
	document.addEventListener( 'click', ( event ) => {
		const button = event.target.closest?.( '.creel-map-legend-button' );
		const words =
			button &&
			document.getElementById( button.getAttribute( 'aria-controls' ) );
		if ( ! words ) {
			return;
		}

		const open = 'true' !== button.getAttribute( 'aria-expanded' );
		button.setAttribute( 'aria-expanded', String( open ) );
		words.hidden = ! open;
	} );
}
