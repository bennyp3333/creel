/**
 * The species list's file, data/species-list.json: the list the species picker searches in the
 * browser. It's JSON, a header line, then one fish per line, so a refresh's changes read fish by
 * fish in a diff:
 *
 *     {"format":1,"built":"2026-12-13","sources":{…},"columns":["id","scientific","fame","names"],"fish":[
 *     ["itis:167680","Morone saxatilis",45,{"en":["Striped Bass","Rockfish"]}],
 *     ["wikidata:Q1061538","Hydrocynus vittatus",23,{"en":["Tigerfish"]}]
 *     ]}
 *
 * Each fish is an array in the order of "columns", which keeps the file small:
 * - id: its source and its ID there, "itis:<TSN>" or "wikidata:<item>". It stays the same from
 *   build to build while the source keeps the fish, so a species remembers the list fish it came
 *   from by it.
 * - scientific: its scientific name.
 * - fame: how many Wikipedia languages have an article on it, which orders search results.
 * - names: its common names by language code. Each language's first name is the one shown, and
 *   the rest are extra names for search. Only English ("en") is built so far; another language is
 *   another key, and a fish with no names in a language leaves that key out.
 *
 * "format" goes up only if a change would break code that reads the file.
 *
 * License: GPL-2.0-or-later
 */

/**
 * @typedef {import('./list.mjs').ListFish} ListFish
 */

/**
 * When the list was built and the date of each source's data.
 *
 * @typedef {Object} About
 * @property {string} built   The day it was built, YYYY-MM-DD.
 * @property {Object} sources Each source's data date, YYYY-MM-DD: itis, wikidata.
 */

const FORMAT = 1;
const COLUMNS = [ 'id', 'scientific', 'fame', 'names' ];

/**
 * The file's text.
 *
 * @param {ListFish[]} list  The list, in the order to write it.
 * @param {About}      about When it was built, from which data.
 * @return {string} The text.
 */
export function toFileText( list, about ) {
	const header = JSON.stringify( {
		format: FORMAT,
		built: about.built,
		sources: about.sources,
		columns: COLUMNS,
	} );
	const lines = list.map( ( fish ) =>
		JSON.stringify( COLUMNS.map( ( column ) => fish[ column ] ) )
	);

	return `${ header.slice( 0, -1 ) },"fish":[\n${ lines.join( ',\n' ) }${
		lines.length ? '\n' : ''
	}]}\n`;
}

/**
 * The list a file holds.
 *
 * @param {string} text The file's text.
 * @return {{about: About, list: ListFish[]}} When it was built, and the list.
 */
export function fromFileText( text ) {
	const file = JSON.parse( text );

	if ( FORMAT !== file.format ) {
		throw new Error(
			`The species list's format is ${ file.format }, and this script reads format ${ FORMAT }.`
		);
	}

	return {
		about: { built: file.built, sources: file.sources },
		list: file.fish.map( ( row ) =>
			Object.fromEntries(
				file.columns.map( ( column, index ) => [
					column,
					row[ index ],
				] )
			)
		),
	};
}
