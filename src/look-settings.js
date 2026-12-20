/**
 * Settings › creel › Look's Ribbon colour (Settings_Screen::render_ribbon_colour_field()): picking
 * a colour in Custom's colour picker picks Custom, and Custom's ribbon takes the colour, as pages
 * will once it's saved.
 *
 * License: GPL-2.0-or-later
 */

document
	.querySelectorAll( 'input[type="color"][data-creel-custom-ribbon]' )
	.forEach( ( picker ) => {
		const custom = picker
			.closest( 'fieldset' )
			?.querySelector( 'input[type="radio"][value="custom"]' );
		const sample = custom
			?.closest( 'label' )
			?.querySelector( '.creel-ribbon-sample' );
		if ( ! sample ) {
			return;
		}

		picker.addEventListener( 'input', () => {
			custom.checked = true;
			sample.style.setProperty( '--creel-ribbon', picker.value );
		} );
	} );
