/**
 * What a catch's Gear box fills in as its combo changes, as saving does without the script
 * (Catch_Edit_Screen::gear_changes()): the combo's parts; for a combo used earlier in the catch's
 * fishing session, the parts, bait and tackle of its latest catch there; for the combo the box was
 * drawn with, the gear as drawn. An emptied combo, or a new one, empties the parts.
 *
 * License: GPL-2.0-or-later
 */

/**
 * The parts of a combo, as the box names its fields.
 */
export const PARTS = [ 'rod', 'reel', 'main_line', 'leader' ];

/**
 * A gear item's name as names are compared: whatever its case and spacing (Gear::named()).
 *
 * @param {string} name The name.
 * @return {string} The name to compare.
 */
function nameKey( name ) {
	return name.trim().replace( /\s+/g, ' ' ).toLowerCase();
}

/**
 * What the Gear box knows: the angler's combos, each with its parts; the gear the box was drawn
 * with, by field; what each combo used in the session the box was drawn for comes back with; and
 * the session picked now, or null with no field to pick one.
 *
 * @typedef {Object} GearBox
 * @property {Array<{name: string, parts: Object<string, string>}>} combos   The combos.
 * @property {Object<string, string|string[]>}                      drawn    The gear drawn.
 * @property {{session: number, combos: Array<Object>}}             recalled The session's combos.
 * @property {string|null}                                          session  The session picked.
 */

/**
 * The gear each combo the box knows brings, by its name: the one drawn first, then those of the
 * session, then the combos' parts.
 *
 * @param {GearBox} box What the box knows.
 * @return {Array<{name: string, gear: Object<string, string|string[]>}>} The gear, without the combo.
 */
function gearByCombo( { combos, drawn, recalled, session } ) {
	const withoutCombo = ( { combo, ...gear } ) => gear;
	const sameSession =
		null === session || String( recalled.session ) === session;

	return [
		{ name: drawn.combo ?? '', gear: withoutCombo( drawn ) },
		...( sameSession ? recalled.combos : [] ).map( ( { name, gear } ) => ( {
			name,
			gear: withoutCombo( gear ),
		} ) ),
		...combos.map( ( { name, parts } ) => ( { name, gear: parts } ) ),
	].filter( ( { name } ) => '' !== nameKey( name ) );
}

/**
 * The gear a combo brings, by field: the gear it's known with, or no parts.
 *
 * @param {string}  typed The combo, as typed.
 * @param {GearBox} box   What the box knows.
 * @return {Object<string, string|string[]>} The fields to fill in. The parts are always there; the
 *                                           bait and tackle only when the combo brings them back.
 */
export function gearForCombo( typed, box ) {
	const key = nameKey( typed );
	const known =
		'' === key
			? undefined
			: gearByCombo( box ).find(
					( { name } ) => nameKey( name ) === key
				);
	const noParts = Object.fromEntries( PARTS.map( ( part ) => [ part, '' ] ) );

	return { ...noParts, ...( known?.gear ?? {} ) };
}

/**
 * Whether a combo typed so far is one the box knows, so the box can fill it in at once.
 *
 * @param {string}  typed The combo, as typed so far.
 * @param {GearBox} box   What the box knows.
 * @return {boolean} Whether it knows it.
 */
export function knowsCombo( typed, box ) {
	const key = nameKey( typed );

	return (
		'' !== key &&
		gearByCombo( box ).some( ( { name } ) => nameKey( name ) === key )
	);
}
