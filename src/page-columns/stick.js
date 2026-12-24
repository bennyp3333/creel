/**
 * Where a page layout's column holds as the page scrolls (decided in #184): one that fits the
 * window holds near its top; a taller one scrolls with the page until its foot shows, then holds
 * there. Pure, so its tests run without a browser.
 *
 * License: GPL-2.0-or-later
 */

/** The room a held column keeps from the window's top, and from its foot. */
const ROOM = 24;

/**
 * How far from the window's top a column holds, as CSS's sticky `top`.
 *
 * @param {number} height  The column's height, in px.
 * @param {number} view    The window's height, in px.
 * @param {number} [under] How much of the window's top is covered, as by WordPress's admin bar and a site header set to Sticky, in px.
 * @return {number} The column's distance from the window's top, in px: below 0 when taller than the window.
 */
export function holdsAt( height, view, under = 0 ) {
	return height + 2 * ROOM <= view - under
		? under + ROOM
		: view - ROOM - height;
}
