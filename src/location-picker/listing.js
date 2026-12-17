/**
 * How the location field in a catch's Where box lists locations, and what it holds as the pin
 * moves or the catch's fishing session changes. The server lists them the same way when it draws
 * the field (Catch_Edit_Screen::render_location_field()).
 *
 * License: GPL-2.0-or-later
 */
import { __, sprintf } from '@wordpress/i18n';

/**
 * A location as the field lists it: its ID, its name as typed, and the distance from the pin to
 * its nearest catch in metres, or null if there's no pin or it has no catch with a position. A
 * suggestion with no distance is the catch's fishing session's location.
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

/**
 * The locations to offer under the field for what's typed in it: those whose name holds it, in
 * the order they came (nearest first, when there's a pin), whatever the case and accents. With
 * nothing typed, every location.
 *
 * @template {{name: string}} T
 * @param {T[]}    listed The locations listed.
 * @param {string} typed  What the field holds.
 * @return {T[]} The locations to offer.
 */
export function matching( listed, typed ) {
	const wanted = folded( typed.trim() );

	return '' === wanted
		? listed
		: listed.filter( ( located ) =>
				folded( located.name ).includes( wanted )
			);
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

/**
 * The note under the field for the location suggested: how far from the pin one of its catches
 * was made, or that it's the fishing session's location.
 *
 * @param {Located|null} suggestion The location suggested, or null for none.
 * @param {string}       locale     The screen's language.
 * @return {string} The note, or nothing with nothing suggested.
 */
export function suggestionNote( suggestion, locale ) {
	if ( ! suggestion ) {
		return '';
	}
	if ( null === suggestion.distance ) {
		return __( "Suggested: its fishing session's location.", 'creel' );
	}

	return sprintf(
		/* translators: %s: how far from the pin the suggested location's nearest catch was made, such as 0.2 km. */
		__(
			'Suggested, as one of its catches was made %s from the pin.',
			'creel'
		),
		distanceLabel( suggestion.distance, locale )
	);
}

/**
 * The location route to ask about a catch at a position and in a fishing session
 * (Location_Routes).
 *
 * @param {{latitude: number, longitude: number}|null} at        The pin, or null for none.
 * @param {number}                                     sessionId The fishing session, or 0 for none.
 * @return {string|null} The route's path, or null with nothing to ask about.
 */
export function suggestPath( at, sessionId ) {
	const asked = [];
	if ( at ) {
		asked.push(
			`latitude=${ at.latitude }`,
			`longitude=${ at.longitude }`
		);
	}
	if ( sessionId ) {
		asked.push( `session=${ sessionId }` );
	}

	return asked.length
		? `/creel/v1/locations/suggest?${ asked.join( '&' ) }`
		: null;
}
