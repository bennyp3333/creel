/**
 * The combobox's list, as pure rules (combobox.js draws it): which options match what's typed,
 * where the arrow keys move the choice, what Enter picks, and what a field that takes only an
 * option, such as a gear field, holds once it's left.
 *
 * License: GPL-2.0-or-later
 */

/**
 * An option a field takes only from its list. Its label, where it has one, is what the list and the
 * field show in place of its name, as for a bait with its gear note: options that share a name are
 * told apart by it.
 *
 * @typedef {{id: number, name: string, label?: string}} Option
 */

/**
 * What an option is shown as: its label, or else its name, or '' for none.
 *
 * @param {{name: string, label?: string}|undefined} option The option, if there's one.
 * @return {string} The text.
 */
export function labelOf( option ) {
	return option?.label ?? option?.name ?? '';
}

/**
 * The options whose name, or label, holds what's typed, in the order they came, whatever the case
 * and accents. With nothing typed, every option.
 *
 * @template {{name: string, label?: string}} T
 * @param {T[]}    listed The options.
 * @param {string} typed  What the field holds.
 * @return {T[]} The options to offer.
 */
export function matching( listed, typed ) {
	const wanted = folded( typed.trim() );

	return '' === wanted
		? listed
		: listed.filter( ( option ) =>
				folded( labelOf( option ) ).includes( wanted )
			);
}

/**
 * The option an arrow key chooses: down from none goes to the first, up from none to the last,
 * and both round from one end to the other.
 *
 * @param {number}                active The option chosen, by its place, or -1 for none.
 * @param {number}                count  How many options are listed.
 * @param {'ArrowDown'|'ArrowUp'} key    The key pressed.
 * @return {number} The option chosen now, or -1 with none listed.
 */
export function stepped( active, count, key ) {
	if ( ! count ) {
		return -1;
	}
	const last = count - 1;
	if ( 'ArrowDown' === key ) {
		return active >= last ? 0 : active + 1;
	}

	return active <= 0 ? last : active - 1;
}

/**
 * The option Enter picks: the one chosen with the arrow keys while the list is open, else the top
 * one where the field asks for that, else none, which leaves Enter to the screen.
 *
 * @param {Object}  state
 * @param {boolean} state.expanded Whether the list is open.
 * @param {number}  state.active   The option chosen, by its place, or -1 for none.
 * @param {number}  state.count    How many options there are.
 * @param {boolean} state.pickTop  Whether Enter takes the top option when none is chosen.
 * @return {number} The option's place, or -1 for none.
 */
export function enterPick( { expanded, active, count, pickTop } ) {
	if ( expanded && active >= 0 && active < count ) {
		return active;
	}

	return pickTop && count > 0 ? 0 : -1;
}

/**
 * Whether what's typed is the whole of an option's label or name, whatever the case and accents.
 *
 * @param {Option} option The option.
 * @param {string} typed  What the field holds.
 * @return {boolean} Whether it is.
 */
export function isCalled( option, typed ) {
	const wanted = folded( typed.trim() );

	return (
		folded( option.name ) === wanted ||
		folded( labelOf( option ) ) === wanted
	);
}

/**
 * What a field that takes only an option holds once it's left: nothing once it's emptied, the
 * option whose whole label or name was typed (the one held first, if several share it, then one
 * whose label it is), and otherwise the one it held, so a name half typed or typed wrong never
 * takes it off. One held that isn't among the options, as gear not read yet, stays until the field
 * is emptied: the name typed may be its own.
 *
 * @param {string}   typed  What the field holds.
 * @param {number}   held   The option it held, by ID, or 0 for none.
 * @param {Option[]} listed The options, the one held among them once it's known.
 * @return {number} The option it holds, by ID, or 0 for none.
 */
export function leftHolding( typed, held, listed ) {
	const wanted = folded( typed.trim() );
	if ( '' === wanted ) {
		return 0;
	}
	if ( held && ! listed.some( ( option ) => option.id === held ) ) {
		return held;
	}
	const called = listed.filter( ( option ) => isCalled( option, typed ) );
	if ( called.some( ( option ) => option.id === held ) ) {
		return held;
	}
	const labelled = called.find(
		( option ) => folded( labelOf( option ) ) === wanted
	);

	return ( labelled ?? called[ 0 ] )?.id ?? held;
}

/**
 * Text as it's matched: lower case, with no accents.
 *
 * @param {string} text The text.
 * @return {string} It folded.
 */
function folded( text ) {
	return text
		.normalize( 'NFD' )
		.replace( /\p{Diacritic}/gu, '' )
		.toLocaleLowerCase();
}
