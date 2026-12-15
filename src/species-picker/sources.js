/**
 * Where the species picker gets what it searches, and adds species: the species list, downloaded
 * once and kept by the browser until creel's next version, and creel's species routes. Every
 * species picker uses it, with the search (search.js).
 *
 * License: GPL-2.0-or-later
 */
import apiFetch from '@wordpress/api-fetch';

/**
 * The list file's layout that this reader knows (see bin/species-list/file.mjs).
 */
const FORMAT = 1;

/**
 * The species list's download, by address, so a page asks once however many pickers it has.
 *
 * @type {Map<string, Promise<Array>>}
 */
const downloads = new Map();

/**
 * The species list's fish. The address carries creel's version, and the browser's copy is used
 * whenever it has one, so the list is downloaded once per version.
 *
 * @param {string} url The list's address, as the server gives it.
 * @return {Promise<import('./search').ListFish[]>} The fish.
 */
export function loadSpeciesList( url ) {
	if ( ! downloads.has( url ) ) {
		downloads.set(
			url,
			fetch( url, { cache: 'force-cache', credentials: 'omit' } )
				.then( ( response ) => {
					if ( ! response.ok ) {
						throw new Error(
							`The species list answered ${ response.status }.`
						);
					}
					return response.json();
				} )
				.then( ( list ) => {
					if ( FORMAT !== list.format ) {
						throw new Error(
							"The species list is in a layout this creel can't read."
						);
					}
					return list.fish;
				} )
				.catch( ( error ) => {
					// A later picker may try again.
					downloads.delete( url );
					throw error;
				} )
		);
	}

	return downloads.get( url );
}

/**
 * The angler's species, with when the signed-in user last gave each to a catch.
 *
 * @return {Promise<import('./search').Species[]>} The species, by name.
 */
export function fetchMine() {
	return apiFetch( { path: '/creel/v1/species/mine' } );
}

/**
 * Adds a species: from a fish on the species list, with its names filled in, or under a typed name.
 * A name another species uses is refused (HTTP status 409), with that species in the error's data.
 *
 * @param {{list_fish: string}|{name: string}} from The fish's list ID, or the name.
 * @return {Promise<import('./search').Species>} The new species.
 */
export function addSpecies( from ) {
	return apiFetch( {
		path: '/creel/v1/species',
		method: 'POST',
		data: from,
	} );
}

/**
 * How many recent species a species picker shows as chips.
 */
export const CHIPS = 6;

/**
 * The angler's species they last gave to a catch, most recent first: the picker's chips.
 *
 * @param {import('./search').Species[]} mine  The angler's species.
 * @param {number}                       count How many at most.
 * @return {import('./search').Species[]} The species.
 */
export function recentSpecies( mine, count ) {
	return mine
		.filter( ( species ) => null !== species.last_used )
		.sort(
			( a, b ) => Date.parse( b.last_used ) - Date.parse( a.last_used )
		)
		.slice( 0, count );
}

/**
 * The angler's species with one marked as just given to a catch, as the site notes it when the
 * catch is saved, so a page that stays open shows it first among the recent species.
 *
 * @param {import('./search').Species[]} mine    The angler's species.
 * @param {number}                       species The species given, by term ID, or 0 for none.
 * @param {Date}                         when    When it was given.
 * @return {import('./search').Species[]} A new list of the species, that one marked.
 */
export function markedUsed( mine, species, when ) {
	return mine.map( ( each ) =>
		species && each.id === species
			? { ...each, last_used: when.toISOString() }
			: each
	);
}
