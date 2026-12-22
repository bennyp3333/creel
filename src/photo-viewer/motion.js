/**
 * How a step through photos and videos scrolls, in the photo viewer and the big photo.
 *
 * License: GPL-2.0-or-later
 */

/**
 * How a step scrolls: smoothly, unless the visitor asks for less motion.
 *
 * @return {string} The behaviour: instant or smooth.
 */
export const scrollBehaviour = () =>
	window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches
		? 'instant'
		: 'smooth';
