/**
 * A location's edit screen, under Catches › Locations: its Gauge field lists the USGS gauges near
 * the location's catches, from creel/v1/locations/<id>/gauges, and says while it looks, or why it
 * found none. The form sends the gauge picked with its name, which this keeps in the field beside
 * it. Without this script, the field offers only None and the gauge picked. The field carries the
 * location's ID only while Settings › creel's "Look up river gauges" is ticked.
 *
 * License: GPL-2.0-or-later
 */
import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';
import { gaugeOptions } from './location-screen/gauge-options';

const field = document.querySelector(
	'select[name="creel_gauge"][data-location]'
);
const named = field?.form?.querySelector( 'input[name="creel_gauge_name"]' );
const status = document.getElementById( 'creel-gauge-status' );

if ( field && named && status ) {
	const pickedOption = field.selectedOptions[ 0 ];
	const picked = pickedOption?.value
		? { id: pickedOption.value, name: pickedOption.dataset.name ?? '' }
		: null;

	field.addEventListener( 'change', () => {
		named.value = field.selectedOptions[ 0 ]?.dataset.name ?? '';
	} );

	status.textContent = __(
		'Finding the USGS gauges near this location’s catches…',
		'creel'
	);
	apiFetch( {
		path: `/creel/v1/locations/${ field.dataset.location }/gauges`,
	} )
		.then( ( { searched, gauges } ) => {
			const chosen = field.value;
			field.replaceChildren(
				...gaugeOptions( picked, gauges ).map(
					( { value, label, name } ) => {
						const option = new window.Option( label, value );
						option.dataset.name = name;
						return option;
					}
				)
			);
			field.value = chosen;
			if ( ! searched ) {
				status.textContent = __(
					'None of this location’s catches has a position, so there’s nowhere to look for gauges.',
					'creel'
				);
			} else if ( ! gauges.length ) {
				status.textContent = __(
					'The USGS has no gauges measuring flow or level near this location’s catches.',
					'creel'
				);
			} else {
				status.textContent = '';
			}
		} )
		.catch( ( error ) => {
			status.textContent =
				error?.message ??
				__( 'The gauges couldn’t be found. Try again later.', 'creel' );
		} );
}
