/**
 * How the location field in a catch's Where box lists locations, and what it holds as the pin
 * moves. The server lists them the same way when it draws the field
 * (Catch_Edit_Screen::render_location_field()).
 *
 * License: GPL-2.0-or-later
 */
import { __, sprintf } from '@wordpress/i18n';

/**
 * A location as the field lists it: its ID, its name as typed, and the distance from the pin to
 * its nearest catch in metres, or null if there's no pin or it has no catch with a position.
 *
 * @typedef {Object} Located
 * @property {number}      id       The location's term ID.
 * @property {string}      name     Its name.
 * @property {number|null} distance The distance, or null.
 */

/**
 * A distance in kilometres, to a tenth under 10 km: "0.2 km".
 *
 * @param {number} metres The distance in metres.
 * @param {string} locale The screen's language, such as en-US.
 * @return {string} The distance.
 */
export function distanceLabel( metres, locale ) {
	const kilometres = metres / 1000;
	const decimals = kilometres < 10 ? 1 : 0;

	return new Intl.NumberFormat( locale, {
		style: 'unit',
		unit: 'kilometer',
		minimumFractionDigits: decimals,
		maximumFractionDigits: decimals,
	} ).format( kilometres );
}

/**
 * A location as the field's list shows it: "McKinley Marina · 0.2 km", or just its name with no
 * distance.
 *
 * @param {Located} located The location.
 * @param {string}  locale  The screen's language.
 * @return {string} The label.
 */
export function listedLabel( located, locale ) {
	if ( null === located.distance ) {
		return located.name;
	}

	return sprintf(
		/* translators: 1: a location's name. 2: how far away its nearest catch is, such as 0.2 km. */
		__( '%1$s · %2$s', 'creel' ),
		located.name,
		distanceLabel( located.distance, locale )
	);
}

/**
 * What the field holds once the pin has moved. An empty field, or one still holding the location
 * filled in for where the pin was, takes the location suggested for the new place, or empties if
 * none is near. A location the angler picked or typed stays.
 *
 * @param {string}       value      What the field holds.
 * @param {string|null}  filled     The location filled in for the pin, or null if the field holds
 *                                  none.
 * @param {Located|null} suggestion The location suggested for the new place, or null for none.
 * @return {{value: string, filled: string|null}} What the field holds, and whether it's a location
 *                                                filled in for the pin.
 */
export function afterPinMoved( value, filled, suggestion ) {
	if ( '' !== value.trim() && value !== filled ) {
		return { value, filled: null };
	}

	return suggestion
		? { value: suggestion.name, filled: suggestion.name }
		: { value: '', filled: null };
}
