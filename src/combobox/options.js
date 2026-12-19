/**
 * The combobox's list, as pure rules (combobox.js draws it): which options match what's typed,
 * where the arrow keys move the choice, what Enter picks, and what a field that takes only an
 * option, such as a gear field, holds once it's left.
 *
 * License: GPL-2.0-or-later
 */

/**
 * The options whose name holds what's typed, in the order they came, whatever the case and
 * accents. With nothing typed, every option.
 *
 * @template {{name: string}} T
 * @param {T[]}    listed The options.
 * @param {string} typed  What the field holds.
 * @return {T[]} The options to offer.
 */
export function matching( listed, typed ) {
	const wanted = folded( typed.trim() );

	return '' === wanted
		? listed
		: listed.filter( ( option ) =>
				folded( option.name ).includes( wanted )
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
 * What a field that takes only an option holds once it's left: nothing once it's emptied, the
 * option whose whole name was typed (the one held first, if two share it), and otherwise the one
 * it held, so a name half typed or typed wrong never takes it off.
 *
 * @param {string}                            typed  What the field holds.
 * @param {number}                            held   The option it held, by ID, or 0 for none.
 * @param {Array<{id: number, name: string}>} listed The options, the one held among them.
 * @return {number} The option it holds, by ID, or 0 for none.
 */
export function leftHolding( typed, held, listed ) {
	const wanted = folded( typed.trim() );
	if ( '' === wanted ) {
		return 0;
	}
	const named = listed.filter(
		( option ) => folded( option.name ) === wanted
	);
	if ( named.some( ( option ) => option.id === held ) ) {
		return held;
	}

	return named[ 0 ]?.id ?? held;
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
