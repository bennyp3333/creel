/**
 * The species list, built from ITIS's and Wikidata's records: which fish are on it, which English
 * name each shows, and its extra names for search.
 *
 * License: GPL-2.0-or-later
 */

/**
 * A fish on the species list. It's only a suggestion until an angler picks it; then it becomes one
 * of their species.
 *
 * @typedef {Object} ListFish
 * @property {string} id         Its source and its ID there: "itis:167680" or "wikidata:Q1234".
 * @property {string} scientific Its scientific name.
 * @property {number} fame       How many Wikipedia languages have an article on it.
 * @property {Object} names      Its common names by language ("en"): the name shown first, then
 *                               extra names for search. A language with no names is left out.
 */

/**
 * A valid fish species in ITIS, as itis.mjs reads it.
 *
 * @typedef {Object} ItisFish
 * @property {number}                                  tsn        Its ITIS ID (taxonomic serial number).
 * @property {string}                                  scientific Its scientific name.
 * @property {Array<{name: string, afs: number|null}>} names      Its English names in ITIS's order,
 *                                                                each with the year of the newest AFS "Names of Fishes" edition
 *                                                                citing it, or null.
 */

/**
 * ITIS's records, as itis.mjs reads them.
 *
 * @typedef {Object} ItisRecords
 * @property {ItisFish[]}                                                    species  Its valid fish species.
 * @property {Array<{tsn: number, scientific: string, acceptedTsn: number}>} synonyms Other
 *                                                                                    species names it files under them.
 */

/**
 * A fish species in Wikidata, as wikidata.mjs reads it.
 *
 * @typedef {Object} WikidataFish
 * @property {string}      item       Its item ID: "Q654130".
 * @property {string}      scientific Its scientific name.
 * @property {number|null} tsn        Its ITIS ID, if it has one.
 * @property {string|null} label      Its English label, which is often just its scientific name.
 * @property {string[]}    names      Its English common names, in alphabetical order.
 * @property {string|null} wikipedia  The title of its English Wikipedia article, if it has one.
 * @property {number}      wikipedias How many Wikipedia languages have an article on it.
 */

/**
 * A scientific name as the sources are matched on: in lower case, with single spaces.
 *
 * @param {string} scientific A scientific name.
 * @return {string} The key.
 */
export function nameKey( scientific ) {
	return scientific.trim().replace( /\s+/g, ' ' ).toLowerCase();
}

/**
 * A fish's shown name, or null if it has no English name.
 *
 * @param {ListFish} fish The fish.
 * @return {string|null} Its name.
 */
export function shownName( fish ) {
	return fish.names.en?.[ 0 ] ?? null;
}

/**
 * A fish's extra English names, for search.
 *
 * @param {ListFish} fish The fish.
 * @return {string[]} Its names.
 */
export function extraNames( fish ) {
	return ( fish.names.en ?? [] ).slice( 1 );
}

/**
 * A common name with each word capitalised: "largemouth bass" is "Largemouth Bass". Only a word's
 * first letter is touched ("McKay"), and a word after a hyphen is lower case ("Yellow-bellied").
 * A word may start with a bracket or quote: "(yellowfin)" is "(Yellowfin)". A name in capitals is
 * lowered first, and stray spaces and punctuation at either end are dropped.
 *
 * @param {string} name The name as the source writes it.
 * @return {string} The name.
 */
function capitalise( name ) {
	const tidied = name
		.replace( /\s+/g, ' ' )
		.replace( /^[\s,;:.]+|[\s,;:.]+$/g, '' );
	const lowered = /\p{Ll}/u.test( tidied ) ? tidied : tidied.toLowerCase();

	return lowered
		.replace(
			/(^| )(["'(\[‘“]*)(\p{Ll})/gu,
			( match, space, opening, letter ) =>
				space + opening + letter.toUpperCase()
		)
		.replace(
			/-(\p{Lu})/gu,
			( match, letter ) => `-${ letter.toLowerCase() }`
		);
}

/**
 * Whether a name is a hybrid's: "Wiper hybrid", "striped bass x white bass". ITIS files hybrid
 * names under one parent, and the list holds true species only.
 *
 * @param {string} name A name.
 * @return {boolean} Whether it names a hybrid.
 */
function isHybrid( name ) {
	return /\bhybrids?\b|×| x /iu.test( name );
}

/**
 * Whether a name, as the source writes it, is a scientific name rather than a common one: a genus
 * either source knows, then one or two words in lower case ("Esox lucia", "Lucius lucius").
 * Sources give old names and misspellings as English names and labels.
 *
 * @param {string}      name   The name.
 * @param {Set<string>} genera The genera of every scientific name read.
 * @return {boolean} Whether it's a scientific name.
 */
function isScientific( name, genera ) {
	const binomial = name.trim().match( /^(\p{Lu}\p{Ll}+)( \p{Ll}+){1,2}$/u );

	return null !== binomial && genera.has( binomial[ 1 ] );
}

/**
 * A fish's English names, the shown one first: each capitalised and kept once (in any case), with
 * hybrid names, scientific names and names in another script dropped.
 *
 * @param {string[]}    candidates Its names in order, the one to show first.
 * @param {string}      scientific Its scientific name.
 * @param {Set<string>} genera     The genera of every scientific name read.
 * @return {string[]} The names.
 */
function englishNames( candidates, scientific, genera ) {
	const seen = new Set( [ nameKey( scientific ) ] );
	const names = [];

	for ( const candidate of candidates ) {
		const name = capitalise( candidate );
		const key = name.toLowerCase();

		if (
			/\p{Script=Latin}/u.test( name ) &&
			! isHybrid( name ) &&
			! isScientific( candidate, genera ) &&
			! seen.has( key )
		) {
			seen.add( key );
			names.push( name );
		}
	}

	return names;
}

/**
 * The ITIS name an ITIS fish shows: the one cited to AFS's newest edition, or none.
 *
 * @param {ItisFish} fish The fish.
 * @return {string|null} The name.
 */
function afsName( fish ) {
	let newest = null;

	for ( const name of fish.names ) {
		if (
			null !== name.afs &&
			! isHybrid( name.name ) &&
			( null === newest || name.afs > newest.afs )
		) {
			newest = name;
		}
	}

	return newest ? newest.name : null;
}

/**
 * Wikidata items' English labels that are names, not just their scientific names.
 *
 * @param {WikidataFish[]} items The items.
 * @return {string[]} Their labels.
 */
function labels( items ) {
	return items
		.filter(
			( item ) =>
				null !== item.label &&
				nameKey( item.label ) !== nameKey( item.scientific )
		)
		.map( ( item ) => item.label );
}

/**
 * A Wikidata item's English common names, the one English Wikipedia titles its article with
 * first. Wikidata's query service gives the names in no order, so that's the best sign of the
 * name English speakers use; the rest stay in the order read.
 *
 * @param {WikidataFish} item The item.
 * @return {string[]} Its names.
 */
function commonNames( item ) {
	const title = ( item.wikipedia ?? '' )
		.replace( / \([^)]*\)$/, '' )
		.toLowerCase();
	const titled = item.names.find( ( name ) => name.toLowerCase() === title );

	return titled
		? [ titled, ...item.names.filter( ( name ) => name !== titled ) ]
		: item.names;
}

/**
 * Orders fish by scientific name in any case, then by ID, the same on every computer, so a rebuilt
 * list differs from the last only where the fish do.
 *
 * @param {ListFish} a A fish.
 * @param {ListFish} b Another.
 * @return {number} Which comes first.
 */
function byScientificName( a, b ) {
	const aKey = nameKey( a.scientific );
	const bKey = nameKey( b.scientific );

	if ( aKey !== bKey ) {
		return aKey < bKey ? -1 : 1;
	}
	if ( a.id !== b.id ) {
		return a.id < b.id ? -1 : 1;
	}
	return 0;
}

/**
 * The species list. ITIS's fish come first: a Wikidata item joins one by ITIS ID, then by
 * scientific name, then through a synonym ITIS files under it. Wikidata adds the names ITIS lacks
 * and the fame score. An item that joins none is a fish of its own.
 *
 * @param {ItisRecords}    itis     ITIS's records.
 * @param {WikidataFish[]} wikidata Wikidata's fish.
 * @return {ListFish[]} The list, in the order of the fish's scientific names.
 */
export function buildList( itis, wikidata ) {
	const genera = new Set(
		[ ...itis.species, ...itis.synonyms, ...wikidata ].map(
			( record ) => record.scientific.trim().split( /\s+/ )[ 0 ]
		)
	);
	const species = itis.species.filter(
		( fish ) => ! isHybrid( fish.scientific )
	);
	const byTsn = new Map( species.map( ( fish ) => [ fish.tsn, fish ] ) );
	const byName = new Map(
		species.map( ( fish ) => [ nameKey( fish.scientific ), fish ] )
	);
	const bySynonymTsn = new Map();
	const bySynonymName = new Map();

	for ( const synonym of itis.synonyms ) {
		const fish = byTsn.get( synonym.acceptedTsn );

		if ( fish ) {
			bySynonymTsn.set( synonym.tsn, fish );
			bySynonymName.set( nameKey( synonym.scientific ), fish );
		}
	}

	/**
	 * A fish on the list.
	 *
	 * @param {string}   id         Its source and ID there.
	 * @param {string}   scientific Its scientific name.
	 * @param {number}   fame       Its fame score.
	 * @param {string[]} candidates Its English names in order, the one to show first.
	 * @return {ListFish} The fish.
	 */
	const listed = ( id, scientific, fame, candidates ) => {
		const en = englishNames( candidates, scientific, genera );

		return { id, scientific, fame, names: en.length ? { en } : {} };
	};

	// Each ITIS fish's Wikidata items: those that name it first, then those under another name.
	const matched = new Map(
		species.map( ( fish ) => [ fish, { same: [], other: [] } ] )
	);
	const fromWikidata = [];

	for ( const item of wikidata ) {
		if ( isHybrid( item.scientific ) ) {
			continue;
		}

		const key = nameKey( item.scientific );
		const same = byTsn.get( item.tsn ) ?? byName.get( key );
		const other = bySynonymTsn.get( item.tsn ) ?? bySynonymName.get( key );

		if ( same ) {
			matched.get( same ).same.push( item );
		} else if ( other ) {
			matched.get( other ).other.push( item );
		} else {
			fromWikidata.push(
				listed(
					`wikidata:${ item.item }`,
					item.scientific,
					item.wikipedias,
					[ ...labels( [ item ] ), ...commonNames( item ) ]
				)
			);
		}
	}

	const fromItis = species.map( ( fish ) => {
		const { same, other } = matched.get( fish );
		const items = [ ...same, ...other ];
		const shown = afsName( fish );
		const itisNames = fish.names.map( ( name ) => name.name );
		const wikidataNames = items.flatMap( commonNames );

		return listed(
			`itis:${ fish.tsn }`,
			fish.scientific,
			Math.max( 0, ...items.map( ( item ) => item.wikipedias ) ),
			null === shown
				? [ ...labels( items ), ...itisNames, ...wikidataNames ]
				: [ shown, ...itisNames, ...labels( items ), ...wikidataNames ]
		);
	} );

	return [ ...fromItis, ...fromWikidata ].sort( byScientificName );
}
