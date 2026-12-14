/**
 * The species search: what the species picker suggests for what the angler types. It runs in the
 * browser, on the species list and the angler's own species, so nothing goes to the server per
 * letter typed. Every species picker uses it: the catch edit screen's, photo import's and the
 * Species screen's.
 *
 * License: GPL-2.0-or-later
 */

/**
 * A fish as the species list holds it (data/species-list.json): its list ID, its scientific name,
 * its fame score and its names by language, the shown one first.
 *
 * @typedef {[string, string, number, Object<string, string[]>]} ListFish
 */

/**
 * One of the angler's species, as creel's species/mine route gives it.
 *
 * @typedef {Object} Species
 * @property {number}      id              Its term ID.
 * @property {string}      name            Its name.
 * @property {string}      scientific_name Its scientific name, or ''.
 * @property {string[]}    other_names     Its other names.
 * @property {string|null} list_fish       The list ID of the fish it came from, or null.
 * @property {string|null} last_used       When the angler last gave it to a catch (ISO 8601), or null.
 */

/**
 * A suggestion: one of the angler's species, or a fish on the species list.
 *
 * @typedef {Object} Suggestion
 * @property {'mine'|'list'} kind       Which.
 * @property {number}        [species]  The species' term ID, for one of the angler's.
 * @property {string}        [fish]     The fish's list ID, for one on the list.
 * @property {string}        name       Its name: the species', or the fish's shown name.
 * @property {string}        scientific Its scientific name, or ''.
 */

/**
 * Something the search finds: a list fish, or one of the angler's species.
 *
 * @typedef {Object} Entry
 * @property {Suggestion} suggestion What's suggested when it's found.
 * @property {boolean}    mine       Whether it's one of the angler's species.
 * @property {number}     rank       What puts it ahead of entries matching as well: a fish's fame
 *                                   score, or when the angler last used a species (ms since 1970).
 * @property {string[]}   names      The names it's found by first, as key() makes them: a fish's
 *                                   common name, or every name of a species and its list fish.
 * @property {string[]}   others     The names it's found by after every entry whose names match: a
 *                                   fish's scientific and extra names.
 */

/**
 * How well a name matches: it starts with what was typed or holds it as a whole word, or one of
 * its later words starts with it.
 */
const STARTS = 0;
const WORD_STARTS = 1;

/**
 * How far behind a fish matched only by its scientific or extra names comes. A fish whose common
 * name matches comes first, so "bass" finds Largemouth Bass before a fish one of whose many extra
 * names is "Bass", or a Bassozetus with no English name at all.
 */
const BY_OTHER_NAMES = 2;

/**
 * How well a name matches what was typed. A name holding it as a whole word counts as starting
 * with it, so "bass" finds Largemouth Bass with Basslet, and the better-known comes first.
 *
 * @param {string} name  The name, as key() makes it.
 * @param {string} query What was typed, the same way.
 * @return {number|null} STARTS, WORD_STARTS, or null if it doesn't match.
 */
function match( name, query ) {
	if (
		name.startsWith( query ) ||
		` ${ name } `.includes( ` ${ query } ` )
	) {
		return STARTS;
	}

	return name.includes( ' ' + query ) ? WORD_STARTS : null;
}

/**
 * Letters that don't come apart into a letter and an accent, as plain letters. Species::name_key()
 * folds the same ones.
 */
const FOLDED = {
	æ: 'ae',
	ð: 'd',
	đ: 'd',
	ħ: 'h',
	ı: 'i',
	ĳ: 'ij',
	ĸ: 'k',
	ŀ: 'l',
	ł: 'l',
	ŉ: 'n',
	ŋ: 'n',
	ø: 'o',
	œ: 'oe',
	ß: 'ss',
	ſ: 's',
	þ: 'th',
	ŧ: 't',
	ə: 'e',
	ǝ: 'e',
};

/**
 * A name as the search compares it, as Species::name_key() does: in lower case, without accents
 * or apostrophes, and with one space between words, any other punctuation (a hyphen, say)
 * counting as a space.
 *
 * @param {string} name The name.
 * @return {string} The name to compare.
 */
function key( name ) {
	return name
		.normalize( 'NFD' )
		.replace( /\p{M}/gu, '' )
		.toLowerCase()
		.replace( /[æðđħıĳĸŀłŉŋøœßſþŧəǝ]/g, ( letter ) => FOLDED[ letter ] )
		.replace( /['‘’ʼ`]/g, '' )
		.replace( /[^\p{L}\p{N}]+/gu, ' ' )
		.trim();
}

/**
 * The order of two matches: the angler's species first, then by how well they match, then the
 * angler's more recently used species, or the better-known fish.
 *
 * @param {Object} a One match.
 * @param {Object} b The other.
 * @return {number} Which comes first.
 */
function order( a, b ) {
	return (
		Number( b.entry.mine ) - Number( a.entry.mine ) ||
		a.how - b.how ||
		b.entry.rank - a.entry.rank
	);
}

/**
 * Makes a search over the species list and the angler's species.
 *
 * @param {Object}     sources        What to search.
 * @param {ListFish[]} sources.fish   The species list's fish.
 * @param {Species[]}  [sources.mine] The angler's species.
 * @return {function(string): {suggestions: Suggestion[], addable: string|null}} The search: what
 *         it suggests for what was typed, best first, and the name to offer adding as a new
 *         species (as typed), or null when a name is found exactly or nothing was typed.
 */
export function createSearch( { fish, mine = [] } ) {
	/** @type {Entry[]} */
	const fishEntries = fish.map( ( [ id, scientific, fame, names ] ) => {
		const [ common, ...extra ] = names.en ?? [];

		return {
			suggestion: {
				kind: 'list',
				fish: id,
				name: common ?? scientific,
				scientific,
			},
			mine: false,
			rank: fame,
			names: undefined === common ? [] : [ key( common ) ],
			others: [ scientific, ...extra ].map( key ),
		};
	} );

	// A list fish is found by its ID, and by its common or scientific name.
	const byName = new Map();
	for ( const entry of fishEntries ) {
		for ( const name of [
			entry.suggestion.fish,
			...entry.names,
			entry.others[ 0 ],
		] ) {
			byName.set( name, [ ...( byName.get( name ) ?? [] ), entry ] );
		}
	}

	/**
	 * A species' own names: its name, scientific name and other names.
	 *
	 * @param {Species} species The species.
	 * @return {string[]} The names, as key() makes them.
	 */
	const ownNames = ( species ) =>
		[ species.name, species.scientific_name, ...species.other_names ]
			.filter( Boolean )
			.map( key );

	// The list fish an angler's species stands for gives way to it, and the species is found by
	// the fish's names: the fish it came from, and any whose common or scientific name it uses.
	const givenWay = new Set();
	/** @type {Entry[]} */
	const speciesEntries = mine.map( ( one ) => {
		const names = ownNames( one );
		for ( const name of [ one.list_fish, ...ownNames( one ) ] ) {
			for ( const entry of byName.get( name ) ?? [] ) {
				givenWay.add( entry );
				names.push( ...entry.names, ...entry.others );
			}
		}

		return {
			suggestion: {
				kind: 'mine',
				species: one.id,
				name: one.name,
				scientific: one.scientific_name,
			},
			mine: true,
			rank: one.last_used ? Date.parse( one.last_used ) : 0,
			names,
			others: [],
		};
	} );

	const entries = [
		...speciesEntries,
		...fishEntries.filter( ( entry ) => ! givenWay.has( entry ) ),
	];

	// The names that are found exactly, so aren't added as a new species: the angler's species'
	// own names, and every list fish's common and scientific name. A list fish's extra names
	// aren't, as the angler may want one ("Rockfish") for another fish.
	const taken = new Set( [
		...mine.flatMap( ownNames ),
		...fishEntries.flatMap( ( entry ) => [
			...entry.names,
			entry.others[ 0 ],
		] ),
	] );

	/**
	 * How well the best of some names matches.
	 *
	 * @param {string[]} keys  The names, as key() makes them.
	 * @param {string}   query What was typed, the same way.
	 * @return {number|null} STARTS, WORD_STARTS, or null if none matches.
	 */
	const best = ( keys, query ) => {
		let found = null;
		for ( const one of keys ) {
			const how = match( one, query );
			if ( null !== how && ( null === found || how < found ) ) {
				found = how;
			}
		}

		return found;
	};

	return ( typed ) => {
		const query = key( typed );
		if ( '' === query ) {
			return { suggestions: [], addable: null };
		}

		const found = [];
		for ( const entry of entries ) {
			let how = best( entry.names, query );
			if ( null === how ) {
				how = best( entry.others, query );
				how = null === how ? null : BY_OTHER_NAMES + how;
			}
			if ( null !== how ) {
				found.push( { entry, how } );
			}
		}
		found.sort( order );

		return {
			suggestions: found.map( ( { entry } ) => entry.suggestion ),
			addable: taken.has( query ) ? null : typed.trim(),
		};
	};
}
