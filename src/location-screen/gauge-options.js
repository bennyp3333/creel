/**
 * The Gauge field's options on a location's edit screen (Location_Screen): None first, then the
 * gauge picked, if the USGS no longer lists it near the location's catches, so it stays picked,
 * then the gauges it lists, nearest first. Each is named as the USGS names it, with its ID.
 *
 * License: GPL-2.0-or-later
 */
import { _x, sprintf } from '@wordpress/i18n';

/**
 * A gauge as an option.
 *
 * @param {{id: string, name: string}} gauge The gauge.
 * @return {{value: string, label: string, name: string}} Its option: its ID, its label and its
 *                                                        name, which the form sends beside it.
 */
const option = ( gauge ) => ( {
	value: gauge.id,
	label: sprintf(
		/* translators: 1: a gauge's name, such as POTOMAC RIVER NEAR WASH, DC. 2: its ID, such as USGS-01646500. */
		_x( '%1$s (%2$s)', 'gauge', 'creel' ),
		gauge.name,
		gauge.id
	),
	name: gauge.name,
} );

/**
 * The Gauge field's options.
 *
 * @param {{id: string, name: string}|null}   picked The gauge picked, or null for None.
 * @param {Array<{id: string, name: string}>} found  The gauges found, nearest first.
 * @return {Array<{value: string, label: string, name: string}>} The options, in order.
 */
export function gaugeOptions( picked, found ) {
	const missing =
		picked && ! found.some( ( gauge ) => gauge.id === picked.id )
			? [ picked ]
			: [];

	return [
		{ value: '', label: _x( 'None', 'gauge', 'creel' ), name: '' },
		...[ ...missing, ...found ].map( option ),
	];
}
