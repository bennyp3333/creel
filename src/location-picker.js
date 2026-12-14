/**
 * The location field in a catch's Where box, for those who may see exact positions. When the pin
 * moves, it asks creel which locations are nearest the new place (Location_Routes), lists them
 * nearest first, and fills an empty field with the one suggested. Without this script the field
 * still offers every location, as the server drew it.
 *
 * License: GPL-2.0-or-later
 */
import apiFetch from '@wordpress/api-fetch';
import { __, sprintf } from '@wordpress/i18n';
import {
	afterPinMoved,
	distanceLabel,
	listedLabel,
} from './location-picker/listing';

/**
 * How long to wait after the pin moves before asking, in milliseconds: a photo that fills in the
 * latitude and then the longitude asks once.
 */
const WAIT = 250;

const field = document.getElementById( 'creel-location' );
const list = document.getElementById( 'creel-location-list' );
const suggestionNote = document.getElementById( 'creel-location-suggestion' );
const latitude = document.getElementById( 'creel-latitude' );
const longitude = document.getElementById( 'creel-longitude' );

if ( field && list && suggestionNote && latitude && longitude ) {
	const locale = document.documentElement.lang || undefined;
	let locations = JSON.parse( field.dataset.locations || '[]' );
	// The location filled in for the pin, while the field still holds it.
	let filled = field.dataset.suggested ? field.value : null;
	let asked = 0;
	let waiting;

	/**
	 * The position the fields hold.
	 *
	 * @return {{latitude: number, longitude: number}|null} The position, or null for none.
	 */
	const pinned = () => {
		const lat = Number( latitude.value );
		const lng = Number( longitude.value );

		return '' !== latitude.value.trim() &&
			'' !== longitude.value.trim() &&
			Math.abs( lat ) <= 90 &&
			Math.abs( lng ) <= 180
			? { latitude: lat, longitude: lng }
			: null;
	};

	/**
	 * Lists the locations in the field's list, in order.
	 *
	 * @param {Array<{id: number, name: string, distance: number|null}>} listed The locations.
	 */
	const show = ( listed ) => {
		list.replaceChildren(
			...listed.map( ( located ) => {
				const option = document.createElement( 'option' );
				option.value = located.name;
				if ( null !== located.distance ) {
					option.label = listedLabel( located, locale );
				}
				return option;
			} )
		);
	};

	/**
	 * Lists the locations again for the pin's new place, and fills in the field if it follows the pin.
	 */
	const follow = async () => {
		const at = pinned();
		const asking = ++asked;
		let answer = {
			suggestion: null,
			locations: locations
				.map( ( located ) => ( { ...located, distance: null } ) )
				.sort( ( a, b ) => a.name.localeCompare( b.name, locale ) ),
		};

		if ( at ) {
			try {
				answer = await apiFetch( {
					path: `/creel/v1/locations/suggest?latitude=${ at.latitude }&longitude=${ at.longitude }`,
				} );
			} catch {
				// The field keeps what it holds, and the list stays as it was.
				return;
			}
		}
		// Only the answer for where the pin is now.
		if ( asking !== asked ) {
			return;
		}

		locations = answer.locations;
		show( locations );

		const next = afterPinMoved( field.value, filled, answer.suggestion );
		field.value = next.value;
		filled = next.filled;
		suggestionNote.textContent = filled
			? sprintf(
					/* translators: %s: how far from the pin the suggested location's nearest catch was made, such as 0.2 km. */
					__(
						'Suggested, as one of its catches was made %s from the pin.',
						'creel'
					),
					distanceLabel( answer.suggestion.distance, locale )
				)
			: '';
	};

	const followSoon = () => {
		clearTimeout( waiting );
		waiting = setTimeout( follow, WAIT );
	};

	// Typed or filled in by a photo, and placed, dragged or removed on the map.
	for ( const degrees of [ latitude, longitude ] ) {
		degrees.addEventListener( 'change', followSoon );
	}
	latitude.addEventListener( 'creel-pin-moved', followSoon );

	field.addEventListener( 'input', () => {
		if ( field.value !== filled ) {
			suggestionNote.textContent = '';
		}
	} );
}
