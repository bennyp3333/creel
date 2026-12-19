/**
 * What the location field of the catch editor and Fill in says of the location suggested for a
 * catch: how far away one of its catches was made, or that it's the fishing session's location.
 *
 * License: GPL-2.0-or-later
 */
import { __, sprintf } from '@wordpress/i18n';

/**
 * A location suggested: its ID, its name, and the distance from the pin to its nearest catch in
 * metres, or null for the catch's fishing session's location.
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
