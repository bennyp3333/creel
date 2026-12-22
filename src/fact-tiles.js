/**
 * Fact cards' values, Catch facts' and Session details' (Fact_Tiles), on the site: each stays on
 * one line. A value too long for its tile shrinks, down to 70% of its size, then is cut with "…",
 * its whole text its tooltip; a cut location stays the link to its page. Each fits again when its
 * tile's width changes, as when the window is resized or a phone turned, and once the page's fonts
 * have loaded. Without this script, CSS cuts a long value with "…" at its size (blocks/look.css).
 *
 * Plain JavaScript with no WordPress scripts, as the site's visitors load it.
 *
 * License: GPL-2.0-or-later
 */
import { fit } from './fact-tiles/fit';

/**
 * The values on the page, each a tile's description.
 */
const values = document.querySelectorAll(
	'.creel-fact-tiles > .creel-fact > dd'
);

/**
 * The width each value was last fitted to.
 *
 * @type {WeakMap<HTMLElement, number>}
 */
const fittedTo = new WeakMap();

/**
 * How wide a value's text is, as it's laid out on its one line, cut or not.
 *
 * @param {HTMLElement} value The value.
 * @return {number} Its width, in px.
 */
function textWidth( value ) {
	const text = document.createRange();
	text.selectNodeContents( value );
	return text.getBoundingClientRect().width;
}

/**
 * How wide a value's box is, to the fraction of a pixel, as a text a fraction too wide is cut.
 *
 * @param {HTMLElement} value The value.
 * @return {number} Its width, in px.
 */
const widthOf = ( value ) => value.getBoundingClientRect().width;

/**
 * Fits a value to its tile: its size, and its whole text as its tooltip if it's cut. Its line
 * keeps its height as it shrinks, so its tile doesn't move. A value that isn't shown, with no
 * room, keeps its size until it is.
 *
 * @param {HTMLElement} value The value.
 */
function fitValue( value ) {
	value.style.fontSize = '';
	value.style.lineHeight = '';
	value.removeAttribute( 'title' );
	const style = window.getComputedStyle( value );
	const width = widthOf( value );
	const room =
		width -
		parseFloat( style.paddingLeft ) -
		parseFloat( style.paddingRight );
	fittedTo.set( value, width );
	if ( room <= 0 ) {
		return;
	}

	// Read before shrinking it changes them: the computed style is live.
	const size = parseFloat( style.fontSize );
	const { lineHeight } = style;
	const sizeAt = ( percent ) => `${ ( size * percent ) / 100 }px`;
	const { percent, cut } = fit( ( at ) => {
		value.style.fontSize = sizeAt( at );
		return textWidth( value );
	}, room );

	if ( percent < 100 ) {
		value.style.fontSize = sizeAt( percent );
		value.style.lineHeight = lineHeight;
	} else {
		value.style.fontSize = '';
	}
	if ( cut ) {
		value.title = value.textContent.replace( /\s+/g, ' ' ).trim();
	}
}

/*
 * A value is fitted when it's first laid out, again whenever its width changes (a change of height
 * alone changes nothing), and once the page's fonts have loaded, which changes its text's width.
 */
if ( values.length && 'ResizeObserver' in window ) {
	const observer = new window.ResizeObserver( ( entries ) => {
		for ( const { target } of entries ) {
			if ( fittedTo.get( target ) !== widthOf( target ) ) {
				fitValue( target );
			}
		}
	} );
	values.forEach( ( value ) => observer.observe( value ) );
	document.fonts?.ready.then( () => values.forEach( fitValue ) );
}
