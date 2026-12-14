/**
 * Tests for the species search: which fish and species it finds for what the angler types, and in
 * what order. The fish here are made up in the species list's own shape (ID, scientific name, fame
 * score, names by language); the last tests read the real list.
 *
 * License: GPL-2.0-or-later
 */
import { readFileSync } from 'node:fs';
import { describe, expect, it } from 'vitest';
import { createSearch } from './search';

/**
 * A fish as the species list holds it.
 *
 * @param {string}   id         Its list ID.
 * @param {string}   scientific Its scientific name.
 * @param {number}   fame       Its fame score.
 * @param {string[]} names      Its English names, the shown one first.
 * @return {Array} The fish.
 */
const fish = ( id, scientific, fame, names = [] ) => [
	id,
	scientific,
	fame,
	names.length ? { en: names } : {},
];

/**
 * The names of what a search suggests, in order.
 *
 * @param {Object} found What the search found.
 * @return {string[]} The names.
 */
const named = ( found ) => found.suggestions.map( ( one ) => one.name );

describe( 'searching the species list', () => {
	it( 'finds a fish by the start of its name, with its scientific name', () => {
		const search = createSearch( {
			fish: [
				fish( 'itis:1', 'Sander vitreus', 40, [ 'Walleye' ] ),
				fish( 'itis:2', 'Perca flavescens', 30, [ 'Yellow Perch' ] ),
			],
		} );

		const found = search( 'wall' );

		expect( found.suggestions ).toEqual( [
			expect.objectContaining( {
				kind: 'list',
				fish: 'itis:1',
				name: 'Walleye',
				scientific: 'Sander vitreus',
			} ),
		] );
	} );

	it( 'puts names starting with what was typed before names with a word starting with it, better-known fish first', () => {
		const search = createSearch( {
			fish: [
				fish( 'itis:1', 'Pomoxis nigromaculatus', 20, [
					'Black Crappie',
				] ),
				fish( 'itis:2', 'Centropristis striata', 25, [
					'Black Sea Bass',
				] ),
				fish( 'itis:3', 'Micropterus salmoides', 35, [
					'Largemouth Bass',
				] ),
				fish( 'itis:4', 'Bassozetus fictus', 2, [ 'Bassfish' ] ),
				fish( 'itis:5', 'Ambloplites rupestris', 18, [ 'Rock Bass' ] ),
				fish( 'itis:6', 'Ictalurus punctatus', 30, [
					'Channel Catfish',
				] ),
			],
		} );

		expect( named( search( 'bas' ) ) ).toEqual( [
			'Bassfish',
			'Largemouth Bass',
			'Black Sea Bass',
			'Rock Bass',
		] );
	} );

	it( 'counts a name holding what was typed as a whole word as starting with it, so the better-known fish comes first', () => {
		const search = createSearch( {
			fish: [
				fish( 'itis:1', 'Bassozetus fictus', 2, [ 'Bassfish' ] ),
				fish( 'itis:2', 'Ambloplites rupestris', 18, [ 'Rock Bass' ] ),
				fish( 'itis:3', 'Micropterus salmoides', 35, [
					'Largemouth Bass',
				] ),
				fish( 'itis:4', 'Pomoxis fictus', 20, [ 'Bass-eyed Crappie' ] ),
				fish( 'itis:5', 'Liopropoma fictum', 9, [ 'Basslet' ] ),
			],
		} );

		expect( named( search( 'bass' ) ) ).toEqual( [
			'Largemouth Bass',
			'Bass-eyed Crappie',
			'Rock Bass',
			'Basslet',
			'Bassfish',
		] );
		expect( named( search( 'bassl' ) ) ).toEqual( [ 'Basslet' ] );
	} );

	it( 'matches scientific and extra names too, after fish whose common name matches', () => {
		const search = createSearch( {
			fish: [
				fish( 'itis:1', 'Dicentrarchus labrax', 63, [
					'European Seabass',
					'Bass',
				] ),
				fish( 'itis:2', 'Dissostichus eleginoides', 32, [
					'Patagonian Toothfish',
					'Chilean Sea Bass',
				] ),
				fish( 'wikidata:Q3', 'Bassanago albescens', 8 ),
				fish( 'itis:4', 'Ambloplites rupestris', 18, [ 'Rock Bass' ] ),
			],
		} );

		expect( named( search( 'bass' ) ) ).toEqual( [
			'Rock Bass',
			'European Seabass',
			'Patagonian Toothfish',
			'Bassanago albescens',
		] );
		expect( named( search( 'dissostichus' ) ) ).toEqual( [
			'Patagonian Toothfish',
		] );
	} );

	it( 'ignores case, accents and punctuation, and a hyphen starts a word', () => {
		const search = createSearch( {
			fish: [
				fish( 'itis:1', 'Lepomis fictus', 10, [
					'Blue-spotted Sunfish',
				] ),
				fish( 'itis:2', 'Cichla fictus', 12, [
					'Tucunaré',
					'Peacock Bass',
				] ),
				fish( 'itis:3', 'Lutjanus fictus', 11, [ "Cuvier's Snapper" ] ),
				fish( 'itis:4', 'Micropterus salmoides', 35, [
					'Largemouth Bass',
				] ),
				fish( 'itis:5', 'Salmo fictus', 9, [ 'Ørret' ] ),
				fish( 'itis:6', 'Salmo alter', 8, [ 'Łosoś Æble' ] ),
			],
		} );

		expect( named( search( 'orret' ) ) ).toEqual( [ 'Ørret' ] );
		expect( named( search( 'losos aeb' ) ) ).toEqual( [ 'Łosoś Æble' ] );
		expect( named( search( 'spotted' ) ) ).toEqual( [
			'Blue-spotted Sunfish',
		] );
		expect( named( search( 'blue spot' ) ) ).toEqual( [
			'Blue-spotted Sunfish',
		] );
		expect( named( search( 'TUCUNARE' ) ) ).toEqual( [ 'Tucunaré' ] );
		expect( named( search( 'cuviers' ) ) ).toEqual( [
			"Cuvier's Snapper",
		] );
		expect( named( search( 'largemouth   b' ) ) ).toEqual( [
			'Largemouth Bass',
		] );
	} );
} );

/**
 * One of the angler's species, as creel's species/mine route gives it.
 *
 * @param {number} id     Its term ID.
 * @param {string} name   Its name.
 * @param {Object} fields Its other fields.
 * @return {Object} The species.
 */
const species = ( id, name, fields = {} ) => ( {
	id,
	name,
	scientific_name: '',
	other_names: [],
	list_fish: null,
	last_used: null,
	...fields,
} );

describe( "searching the angler's species", () => {
	it( "puts the angler's species first, found by any of their names, the more recently used first", () => {
		const search = createSearch( {
			fish: [
				fish( 'itis:1', 'Micropterus salmoides', 35, [
					'Largemouth Bass',
				] ),
				fish( 'itis:2', 'Bassozetus fictus', 2, [ 'Bassfish' ] ),
			],
			mine: [
				species( 7, 'Unknown bass', {
					last_used: '2026-05-01T10:00:00+00:00',
				} ),
				species( 8, 'Wiper', {
					scientific_name: 'Morone chrysops × saxatilis',
					other_names: [ 'Hybrid Striped Bass' ],
					last_used: '2026-06-01T10:00:00+00:00',
				} ),
				species( 9, 'Tiger Muskie' ),
			],
		} );

		const found = search( 'bass' );

		expect( named( found ) ).toEqual( [
			'Wiper',
			'Unknown bass',
			'Largemouth Bass',
			'Bassfish',
		] );
		expect( found.suggestions[ 0 ] ).toEqual(
			expect.objectContaining( {
				kind: 'mine',
				species: 8,
				name: 'Wiper',
				scientific: 'Morone chrysops × saxatilis',
			} )
		);
		expect( named( search( 'morone' ) ) ).toEqual( [ 'Wiper' ] );
	} );

	it( "finds a renamed species by its list fish's names, and the list fish gives way to it", () => {
		const search = createSearch( {
			fish: [
				fish( 'itis:550562', 'Micropterus dolomieu', 30, [
					'Smallmouth Bass',
					'Bronzeback',
				] ),
			],
			mine: [ species( 4, 'Smallie', { list_fish: 'itis:550562' } ) ],
		} );

		for ( const typed of [ 'smallmouth', 'bronze', 'micropterus' ] ) {
			expect( search( typed ).suggestions ).toEqual( [
				expect.objectContaining( {
					kind: 'mine',
					species: 4,
					name: 'Smallie',
				} ),
			] );
		}
	} );

	it( "leaves out a list fish whose name or scientific name one of the angler's species uses", () => {
		const search = createSearch( {
			fish: [
				fish( 'itis:1', 'Sander vitreus', 40, [ 'Walleye' ] ),
				fish( 'itis:2', 'Esox masquinongy', 30, [ 'Muskellunge' ] ),
			],
			mine: [
				species( 4, 'Walleye' ),
				species( 5, 'Musky', { scientific_name: 'Esox masquinongy' } ),
			],
		} );

		expect( named( search( 'walleye' ) ) ).toEqual( [ 'Walleye' ] );
		expect( named( search( 'esox' ) ) ).toEqual( [ 'Musky' ] );
	} );
} );

describe( 'adding a new species', () => {
	const search = createSearch( {
		fish: [
			fish( 'itis:1', 'Sander vitreus', 40, [ 'Walleye' ] ),
			fish( 'itis:2', 'Morone saxatilis', 31, [
				'Striped Bass',
				'Rockfish',
			] ),
			fish( 'itis:550562', 'Micropterus dolomieu', 30, [
				'Smallmouth Bass',
			] ),
		],
		mine: [
			species( 4, 'Smallie', { list_fish: 'itis:550562' } ),
			species( 5, 'Tiger Muskie', { other_names: [ 'Tiger Musky' ] } ),
		],
	} );

	it( 'is offered, as typed, when nothing matches exactly', () => {
		expect( search( ' Tiger ' ).addable ).toBe( 'Tiger' );
		expect( search( 'Unknown bass' ).addable ).toBe( 'Unknown bass' );
	} );

	it( "isn't offered for a name or scientific name already found", () => {
		for ( const typed of [
			'walleye',
			'SANDER VITREUS',
			'Tiger Muskie',
			'tiger musky',
			'Smallie',
			'Smallmouth Bass',
			'Micropterus dolomieu',
		] ) {
			expect( search( typed ).addable ).toBeNull();
		}
	} );

	it( "is offered for a list fish's extra name, which may be another fish's", () => {
		const found = search( 'Rockfish' );

		expect( named( found ) ).toEqual( [ 'Striped Bass' ] );
		expect( found.addable ).toBe( 'Rockfish' );
	} );

	it( "isn't offered, and nothing is suggested, before anything is typed", () => {
		expect( search( '   ' ) ).toEqual( { suggestions: [], addable: null } );
	} );
} );

describe( 'searching the real species list', () => {
	const list = JSON.parse(
		readFileSync(
			new URL( '../../data/species-list.json', import.meta.url ),
			'utf8'
		)
	);
	const search = createSearch( { fish: list.fish } );

	it( 'puts Largemouth, Striped, White and Rock Bass ahead of obscure sea basses for "bass", among the eight the picker shows', () => {
		const names = named( search( 'bass' ) );
		const firstSeaBass = names.findIndex( ( name ) =>
			/sea ?bass/i.test( name )
		);

		for ( const bass of [
			'Largemouth Bass',
			'Striped Bass',
			'White Bass',
			'Rock Bass',
		] ) {
			expect( names.indexOf( bass ) ).toBeGreaterThanOrEqual( 0 );
			expect( names.indexOf( bass ) ).toBeLessThan( firstSeaBass );
			expect( names.indexOf( bass ) ).toBeLessThan( 8 );
		}
		expect( names[ 0 ] ).toBe( 'Largemouth Bass' );
	} );

	it( 'puts the best-known fish first for the last word of its name', () => {
		expect( named( search( 'pike' ) )[ 0 ] ).toBe( 'Northern Pike' );
		expect( named( search( 'carp' ) )[ 0 ] ).toBe( 'Common Carp' );
		expect( named( search( 'trout' ) ).slice( 0, 2 ) ).toEqual( [
			'Brown Trout',
			'Rainbow Trout',
		] );
		expect( named( search( 'large' ) )[ 0 ] ).toBe( 'Largemouth Bass' );
	} );
} );
