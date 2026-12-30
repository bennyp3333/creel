/**
 * A catch's combo line, under the Combo field: the parts the catch holds, by name, with each that
 * differs from the combo's own marked changed, as a part swapped for one catch is. The line and the
 * fields that change the parts both read it.
 *
 * It knows nothing of the page, so it's tested on its own.
 *
 * License: GPL-2.0-or-later
 */
import { __ } from '@wordpress/i18n';
import { PART_KINDS, partsOf } from './fill-in';

/**
 * A catch's combo and its parts, as the line shows them.
 *
 * @typedef {Object} ComboLine
 * @property {string}                                                name    The combo's name.
 * @property {import('./fill-in').Parts|null}                        own     Its own parts, or null for a combo not offered (retired), whose parts aren't known.
 * @property {import('./fill-in').Parts}                             held    The parts the catch holds.
 * @property {string[]}                                              changed The parts that differ from the combo's own, in order: none if they aren't known.
 * @property {Array<{part: string, text: string, changed: boolean}>} shown   The line: each part held, and each taken off the combo's own, in order.
 */

/**
 * The combo line of a catch.
 *
 * @param {import('./fill-in').Form}                                          form      The form.
 * @param {Object<string, Array<{id: number, name: string, parts?: Object}>>} gear      The gear offered, by kind, each combo with its own parts.
 * @param {Object<number, {name: string}>}                                    unoffered Gear the form holds that isn't offered, by ID.
 * @return {ComboLine|null} The line, or null for a catch with no combo.
 */
export function comboLine( form, gear, unoffered ) {
	if ( ! form.combo ) {
		return null;
	}
	const combo = gear.combo.find( ( item ) => item.id === form.combo );
	const own = combo ? partsOf( combo.parts ) : null;
	const held = partsOf( form.parts ?? own ?? {} );
	const changed = own
		? Object.keys( PART_KINDS ).filter(
				( part ) => held[ part ] !== own[ part ]
			)
		: [];
	const shown = Object.keys( PART_KINDS )
		.filter( ( part ) => held[ part ] || changed.includes( part ) )
		.map( ( part ) => ( {
			part,
			text: held[ part ]
				? nameOf(
						held[ part ],
						gear[ PART_KINDS[ part ] ] ?? [],
						unoffered
					)
				: takenOff( part ),
			changed: changed.includes( part ),
		} ) );

	return {
		name: combo?.name ?? unoffered[ form.combo ]?.name ?? '…',
		own,
		held,
		changed,
		shown: shown.length
			? shown
			: [ { part: '', text: __( 'No parts', 'creel' ), changed: false } ],
	};
}

/**
 * A gear item's name: as it's offered, or as read for gear held but not offered, or … until it's
 * read.
 *
 * @param {number}                            id        Its gear ID.
 * @param {Array<{id: number, name: string}>} offered   The items of its kind offered.
 * @param {Object<number, {name: string}>}    unoffered Gear held but not offered, by ID.
 * @return {string} Its name.
 */
function nameOf( id, offered, unoffered ) {
	return (
		( offered.find( ( item ) => item.id === id ) ?? unoffered[ id ] )
			?.name ?? '…'
	);
}

/**
 * What the line says of a part the combo has that's taken off for the catch.
 *
 * @param {string} part The part.
 * @return {string} What it says, such as "No leader".
 */
function takenOff( part ) {
	return {
		rod: __( 'No rod', 'creel' ),
		reel: __( 'No reel', 'creel' ),
		main_line: __( 'No main line', 'creel' ),
		leader: __( 'No leader', 'creel' ),
	}[ part ];
}
