/**
 * Reads the species list's records from Wikidata (https://www.wikidata.org), whose data is CC0:
 * every fish species with a FishBase ID, with its ITIS ID, English label, English common names,
 * English Wikipedia's title for it, and how many Wikipedia languages have an article on it. It
 * asks Wikidata's query service, whose queries must each finish within 60 seconds, so the fish are
 * asked for a tenth at a time (by the last digit of their FishBase ID).
 *
 * License: GPL-2.0-or-later
 */
import { existsSync, readFileSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { setTimeout as wait } from 'node:timers/promises';

/**
 * @typedef {import('./list.mjs').WikidataFish} WikidataFish
 */

const ENDPOINT = 'https://query.wikidata.org/sparql';
const USER_AGENT = 'species-list-build/1.0 (Node.js)';
const ATTEMPTS = 6;

/**
 * The fish of one tenth: species-rank items with a FishBase ID ending in the digit. The optimizer
 * is off so the service starts from the FishBase IDs, not from every species.
 *
 * @param {number} digit The digit.
 * @return {string} The query's opening, up to the fish.
 */
function fishOfTenth( digit ) {
	return `hint:Query hint:optimizer "None" .
		?item wdt:P938 ?fishbase . FILTER( STRENDS( ?fishbase, "${ digit }" ) )
		?item wdt:P105 wd:Q7432 .`;
}

/**
 * The queries for one tenth of the fish.
 *
 * @param {number} digit The tenth's digit.
 * @return {Object} The queries, by what they read.
 */
function queries( digit ) {
	const fish = fishOfTenth( digit );

	return {
		basics: `SELECT ?item ?taxon ?tsn ?label WHERE { ${ fish }
			?item wdt:P225 ?taxon .
			OPTIONAL { ?item wdt:P815 ?tsn }
			OPTIONAL { ?item rdfs:label ?label FILTER( LANG( ?label ) = "en" ) }
		}`,
		names: `SELECT ?item ?name WHERE { ${ fish }
			?item wdt:P1843 ?name FILTER( LANGMATCHES( LANG( ?name ), "en" ) )
		}`,
		titles: `SELECT ?item ?title WHERE { ${ fish }
			?article schema:about ?item ; schema:isPartOf <https://en.wikipedia.org/> ;
				schema:name ?title .
		}`,
		fame: `SELECT ?item ( COUNT( DISTINCT ?article ) AS ?wikipedias ) WHERE { ${ fish }
			?article schema:about ?item ; schema:isPartOf ?wiki .
			?wiki wikibase:wikiGroup "wikipedia" .
		} GROUP BY ?item`,
	};
}

/**
 * Asks the query service, trying again with growing pauses when it's busy or the connection
 * drops.
 *
 * @param {string}                 query The query.
 * @param {(line: string) => void} log   Prints a line of progress.
 * @return {Promise<Array>} The result's rows.
 */
async function ask( query, log ) {
	for ( let attempt = 1; ; attempt++ ) {
		let response = null;
		let problem;

		// A dropped connection, or an answer cut off when a query runs out of time, is retried.
		try {
			response = await fetch( ENDPOINT, {
				method: 'POST',
				headers: {
					'User-Agent': USER_AGENT,
					Accept: 'application/sparql-results+json',
					'Content-Type': 'application/x-www-form-urlencoded',
				},
				body: new URLSearchParams( { query } ),
			} );
			if ( response.ok ) {
				return ( await response.json() ).results.bindings;
			}
		} catch ( error ) {
			problem = `failed (${ error.cause?.code ?? error.message })`;
		}

		let pause = 5 * 2 ** attempt;

		if ( response && ! response.ok ) {
			problem = `answered ${ response.status }`;

			// Only being busy (429) or a server error is worth trying again.
			if ( 429 !== response.status && response.status < 500 ) {
				throw new Error(
					`Wikidata's query service ${ problem }: ${ (
						await response.text()
					).slice( 0, 500 ) }`
				);
			}
			const retryAfter = Number( response.headers.get( 'Retry-After' ) );
			if ( retryAfter > 0 ) {
				pause = retryAfter;
			}
		}

		if ( attempt === ATTEMPTS ) {
			throw new Error(
				`Wikidata's query service ${ problem } ${ ATTEMPTS } times.`
			);
		}

		log( `Wikidata: ${ problem }; trying again in ${ pause } s` );
		await wait( pause * 1000 );
	}
}

/**
 * An item's ID from its address: "Q1061538".
 *
 * @param {Object} binding The item's binding in a result row.
 * @return {string} The ID.
 */
function itemId( binding ) {
	return binding.value.slice( binding.value.lastIndexOf( '/' ) + 1 );
}

/**
 * Reads a query's rows into the fish they're about, then pauses a moment before the next query.
 *
 * @param {string}                                    query The query.
 * @param {Map<string, WikidataFish>}                 fish  The fish read so far, by item ID.
 * @param {(item: WikidataFish, row: Object) => void} read  Reads a row into its fish.
 * @param {(line: string) => void}                    log   Prints a line of progress.
 */
async function readRows( query, fish, read, log ) {
	for ( const row of await ask( query, log ) ) {
		const item = fish.get( itemId( row.item ) );

		if ( item ) {
			read( item, row );
		}
	}
	await wait( 1000 );
}

/**
 * Reads one tenth of the fish.
 *
 * @param {number}                    digit The tenth's digit.
 * @param {Map<string, WikidataFish>} fish  The fish read so far, by item ID; this tenth's are added.
 * @param {(line: string) => void}    log   Prints a line of progress.
 */
async function readTenth( digit, fish, log ) {
	const { basics, names, titles, fame } = queries( digit );
	const before = fish.size;

	for ( const row of await ask( basics, log ) ) {
		const id = itemId( row.item );
		const item = fish.get( id ) ?? {
			item: id,
			scientific: row.taxon.value,
			tsn: null,
			label: row.label?.value ?? null,
			names: [],
			wikipedia: null,
			wikipedias: 0,
		};
		const tsn = Number( row.tsn?.value );

		if ( null === item.tsn && Number.isInteger( tsn ) && tsn > 0 ) {
			item.tsn = tsn;
		}
		fish.set( id, item );
	}
	await wait( 1000 );

	await readRows(
		names,
		fish,
		( item, row ) => {
			if ( ! item.names.includes( row.name.value ) ) {
				item.names.push( row.name.value );
			}
		},
		log
	);
	await readRows(
		titles,
		fish,
		( item, row ) => ( item.wikipedia = row.title.value ),
		log
	);
	await readRows(
		fame,
		fish,
		( item, row ) => ( item.wikipedias = Number( row.wikipedias.value ) ),
		log
	);

	log(
		`Wikidata: ${ fish.size - before } fish with FishBase IDs ending in ${ digit }.`
	);
}

/**
 * Wikidata's records for the species list. They're kept in the cache folder for the rest of the
 * day, so a second build that day doesn't ask again.
 *
 * @param {Object}                 options       Options.
 * @param {string}                 options.cache The folder downloads are kept in.
 * @param {string}                 options.today Today's date, YYYY-MM-DD.
 * @param {(line: string) => void} options.log   Prints a line of progress.
 * @return {Promise<{records: WikidataFish[], date: string}>} Its fish, and the day they were read.
 */
export async function readWikidata( { cache, today, log } ) {
	const cacheFile = join( cache, `wikidata-${ today }.json` );

	if ( existsSync( cacheFile ) ) {
		log( `Wikidata: using today's answers in ${ cacheFile }` );
		return {
			records: JSON.parse( readFileSync( cacheFile, 'utf8' ) ),
			date: today,
		};
	}

	const fish = new Map();
	for ( let digit = 0; digit <= 9; digit++ ) {
		await readTenth( digit, fish, log );
	}

	// An item's order in the answers varies; sorting keeps the list the same build to build.
	const records = [ ...fish.values() ].sort( ( a, b ) =>
		a.item.localeCompare( b.item, 'en', { numeric: true } )
	);
	for ( const record of records ) {
		record.names.sort();
	}
	writeFileSync( cacheFile, JSON.stringify( records ) );
	log( `Wikidata: ${ records.length } fish species.` );

	return { records, date: today };
}
