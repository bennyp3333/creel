/**
 * What creel's map popups are made of: a catch as a popup lists it, and words as text. An overview
 * map's popup lists a square's newest catches (./overview.js), and a pin's popup on the private
 * map its own catch (../private-map.js).
 *
 * License: GPL-2.0-or-later
 */

/**
 * A catch as a popup lists it: its cover, its title and what else the popup says of it, linking
 * to its page, or to nothing.
 *
 * @param {Object}   entry       The catch.
 * @param {string}   entry.title Its title.
 * @param {string}   entry.cover Its cover's small picture, or ''.
 * @param {string}   entry.link  Where it links to, or '' for nowhere.
 * @param {string[]} facts       What else the popup says of it, in order, such as its date and
 *                               location, each '' where it says nothing.
 * @return {HTMLElement} The list item.
 */
export function catchEntry( { title, cover, link }, facts ) {
	const holder = document.createElement( link ? 'a' : 'span' );
	if ( link ) {
		holder.href = link;
	}
	if ( cover ) {
		const picture = document.createElement( 'img' );
		picture.src = cover;
		picture.alt = '';
		picture.loading = 'lazy';
		holder.append( picture );
	}
	const text = document.createElement( 'span' );
	text.append( textElement( 'strong', title ) );
	const said = facts.filter( Boolean ).join( ' · ' );
	if ( said ) {
		text.append( textElement( 'span', said, 'creel-map-popup-facts' ) );
	}
	holder.append( text );
	const item = document.createElement( 'li' );
	item.append( holder );

	return item;
}

/**
 * An element holding some words, as text.
 *
 * @param {string} tag         The element's tag.
 * @param {string} text        The words.
 * @param {string} [className] Its class.
 * @return {HTMLElement} The element.
 */
export function textElement( tag, text, className = '' ) {
	const element = document.createElement( tag );
	element.textContent = text;
	if ( className ) {
		element.className = className;
	}
	return element;
}
