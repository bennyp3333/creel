/**
 * The Catch list sidebar's chosen catches, kept in the order the angler picks them, and how a
 * record reads in its pickers.
 *
 * License: GPL-2.0-or-later
 */
import { __, sprintf } from '@wordpress/i18n';

/**
 * Picks a catch.
 *
 * @param {number[]} catchIds The catches picked before, in order.
 * @param {number}   catchId  The catch picked.
 * @param {boolean}  one      Whether the list shows one catch (the Catch block), so the catch
 *                            takes the place of those picked before.
 * @return {number[]} The catches picked, in order.
 */
export function pick( catchIds, catchId, one ) {
	if ( one ) {
		return [ catchId ];
	}

	return catchIds.includes( catchId ) ? catchIds : [ ...catchIds, catchId ];
}

/**
 * Takes a picked catch out.
 *
 * @param {number[]} catchIds The catches picked, in order.
 * @param {number}   catchId  The catch to take out.
 * @return {number[]} The catches left, in order.
 */
export function unpick( catchIds, catchId ) {
	return catchIds.filter( ( picked ) => picked !== catchId );
}

/**
 * Moves a picked catch one place up or down, or nowhere past either end.
 *
 * @param {number[]} catchIds The catches picked, in order.
 * @param {number}   index    Where the catch to move is.
 * @param {number}   by       -1 to move it up, 1 to move it down.
 * @return {number[]} The catches in their new order.
 */
export function move( catchIds, index, by ) {
	const to = index + by;
	if ( to < 0 || to >= catchIds.length ) {
		return catchIds;
	}

	const moved = [ ...catchIds ];
	[ moved[ index ], moved[ to ] ] = [ moved[ to ], moved[ index ] ];

	return moved;
}

/**
 * Whether a Catch list is the Catch block: one catch, chosen.
 *
 * @param {Object} attributes The block's settings.
 * @return {boolean} Whether it shows one chosen catch.
 */
export function isOneCatch( attributes ) {
	return 'chosen' === attributes.source && 1 === attributes.count;
}

/**
 * How a catch, fishing session, species or location reads in the pickers: a post's title or a
 * term's name, saying when visitors won't see it.
 *
 * @param {Object} record The record, as WordPress's routes give it in the edit context.
 * @return {string} Its label.
 */
export function recordLabel( record ) {
	const name = record.title ? record.title.raw : record.name;
	const label = name || sprintf( '#%d', record.id );
	if ( ! record.status || 'publish' === record.status ) {
		return label;
	}

	return sprintf(
		/* translators: %s: a catch's or fishing session's title. */
		__( '%s (not published)', 'creel' ),
		label
	);
}
