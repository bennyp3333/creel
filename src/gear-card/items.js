/**
 * The Gear card sidebar's chosen items, kept in the order the angler picks them. A combo keeps a
 * copy of its parts as they were when it was picked, so a post stays as written after the angler
 * re-rigs it; picking it again brings them up to date.
 *
 * License: GPL-2.0-or-later
 */

/**
 * An item of the card, as its block saves it: a gear item's ID and, for a combo, its parts by part
 * (rod, reel, main_line, leader), each a gear item's ID or 0.
 *
 * @typedef {{id: number, parts?: Object<string, number>}} CardItem
 */

/**
 * Picks a gear item.
 *
 * @param {CardItem[]}                                                items   The items picked before, in order.
 * @param {{id: number, kind: string, parts: Object<string, number>}} record  The item picked, as the gear route gives it.
 * @param {number[]}                                                  retired Those of a combo's parts that are retired, which
 *                                                                            the card leaves out, as the Gear page does.
 * @return {CardItem[]} The items picked, in order.
 */
export function pickGear( items, record, retired = [] ) {
	const parts = Object.fromEntries(
		Object.entries( record.parts ).map( ( [ part, id ] ) => [
			part,
			retired.includes( id ) ? 0 : id,
		] )
	);
	const item =
		'combo' === record.kind ? { id: record.id, parts } : { id: record.id };
	if ( ! items.some( ( { id } ) => id === record.id ) ) {
		return [ ...items, item ];
	}

	return items.map( ( picked ) =>
		picked.id === record.id ? item : picked
	);
}

/**
 * The items in a new order, such as after one is moved or taken out.
 *
 * @param {CardItem[]} items The items, in their old order.
 * @param {number[]}   ids   Their IDs in the new order, without any taken out.
 * @return {CardItem[]} The items in the new order, each with its parts.
 */
export function inOrder( items, ids ) {
	return ids
		.map( ( id ) => items.find( ( item ) => item.id === id ) )
		.filter( Boolean );
}
