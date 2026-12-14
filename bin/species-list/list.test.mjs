/**
 * Tests for how the species list is built from ITIS and Wikidata: which fish are in it,
 * which name each shows, and how names are written. The fixtures are small made-up records in the
 * shapes itis.mjs and wikidata.mjs read.
 *
 * License: GPL-2.0-or-later
 */
import { describe, expect, it } from 'vitest';
import { buildList } from './list.mjs';

/**
 * An ITIS species as itis.mjs reads it.
 *
 * @param {number} tsn        Its ITIS ID.
 * @param {string} scientific Its scientific name.
 * @param {Array}  names      Its English names: [ name, newest AFS edition citing it or null ].
 * @return {Object} The species.
 */
function itisFish( tsn, scientific, names = [] ) {
	return {
		tsn,
		scientific,
		names: names.map( ( [ name, afs ] ) => ( { name, afs } ) ),
	};
}

/**
 * ITIS's part of the sources.
 *
 * @param {Array} species  Its valid fish species.
 * @param {Array} synonyms Its synonyms of them: { tsn, scientific, acceptedTsn }.
 * @return {Object} ITIS's records.
 */
function itis( species, synonyms = [] ) {
	return { species, synonyms };
}

/**
 * A Wikidata fish as wikidata.mjs reads it.
 *
 * @param {string} item   Its item ID.
 * @param {Object} fields Its scientific name, ITIS ID, label, names and Wikipedia count.
 * @return {Object} The item.
 */
function wikidataFish( item, fields ) {
	return {
		item,
		scientific: '',
		tsn: null,
		label: null,
		names: [],
		wikipedia: null,
		wikipedias: 0,
		...fields,
	};
}

/**
 * The one fish a list is built with.
 *
 * @param {Object} itisRecords     ITIS's records.
 * @param {Array}  wikidataRecords Wikidata's records.
 * @return {Object} The fish as listed.
 */
function onlyFish( itisRecords, wikidataRecords = [] ) {
	const list = buildList( itisRecords, wikidataRecords );
	expect( list ).toHaveLength( 1 );
	return list[ 0 ];
}

describe( 'buildList', () => {
	it( "shows ITIS's AFS-cited name, capitalised on each word", () => {
		const listed = onlyFish(
			itis( [
				itisFish( 167680, 'Morone saxatilis', [
					[ 'rockfish', null ],
					[ 'striped bass', 1991 ],
				] ),
			] )
		);

		expect( listed ).toEqual( {
			id: 'itis:167680',
			scientific: 'Morone saxatilis',
			fame: 0,
			names: { en: [ 'Striped Bass', 'Rockfish' ] },
		} );
	} );

	it( 'writes a word after a hyphen in lower case', () => {
		const listed = onlyFish(
			itis( [
				itisFish( 168370, 'Lepomis auritus', [
					[ 'yellow-bellied sunfish', 2013 ],
					[ 'Blue-Spotted Sunfish', null ],
				] ),
			] )
		);

		expect( listed.names.en ).toEqual( [
			'Yellow-bellied Sunfish',
			'Blue-spotted Sunfish',
		] );
	} );

	it( 'drops a name that is a scientific name, not a common one', () => {
		const list = buildList(
			itis(
				[
					itisFish( 161989, 'Esox lucius', [
						[ 'northern pike', 2013 ],
					] ),
				],
				[
					{
						tsn: 161990,
						scientific: 'Lucius lucius',
						acceptedTsn: 161989,
					},
				]
			),
			[
				wikidataFish( 'Q1', {
					scientific: 'Esox lucius',
					label: 'Lucius lucius',
					names: [ 'Esox lucia', 'pike', 'Esox' ],
				} ),
				wikidataFish( 'Q2', {
					scientific: 'Astronesthes splendidus',
					label: 'Astronesthes splendida',
					names: [ 'Splendid snaggletooth' ],
				} ),
			]
		);

		expect( list.map( ( fish ) => fish.names.en ) ).toEqual( [
			[ 'Splendid Snaggletooth' ],
			[ 'Northern Pike', 'Pike', 'Esox' ],
		] );
	} );

	it( 'capitalises only the first letter of each word', () => {
		const listed = onlyFish(
			itis( [
				itisFish( 172423, 'Thunnus albacares', [
					[ "  allison's   tuna ", null ],
					[ 'McKay tuna (yellowfin)', null ],
				] ),
			] )
		);

		expect( listed.names.en ).toEqual( [
			"Allison's Tuna",
			'McKay Tuna (Yellowfin)',
		] );
	} );

	it( 'tidies names a source wrote untidily', () => {
		const listed = onlyFish(
			itis( [
				itisFish( 650006, 'Callionymus whiteheadi', [
					[ 'WHITEHEAD’S DEEPWATER DRAGONET', null ],
					[ 'Messmate Pipefish;', null ],
					[ ', deepwater dragonet .', null ],
					[ '海南', null ],
					[ 'Deepwater Dragonet', null ],
				] ),
			] )
		);

		expect( listed.names.en ).toEqual( [
			'Whitehead’s Deepwater Dragonet',
			'Messmate Pipefish',
			'Deepwater Dragonet',
		] );
	} );

	it( 'drops hybrid names filed under one parent', () => {
		const listed = onlyFish(
			itis( [
				itisFish( 167680, 'Morone saxatilis', [
					[ 'striped bass', 2013 ],
					[ 'Wiper hybrid', null ],
					[ 'sunshine bass Hybrid', null ],
					[ 'striped bass x white bass', null ],
					[ 'striped bass × white bass', null ],
					[ 'hybrid striped bass', null ],
					[ 'striper', null ],
				] ),
			] )
		);

		expect( listed.names.en ).toEqual( [ 'Striped Bass', 'Striper' ] );
	} );

	it( "shows the name of AFS's newest edition", () => {
		const listed = onlyFish(
			itis( [
				itisFish( 161107, 'Amia calva', [
					[ 'dogfish', null ],
					[ 'bowfin', 2004 ],
					[ 'emerald bowfin', 2023 ],
					[ 'mudfish', 1980 ],
				] ),
			] )
		);

		expect( listed.names.en ).toEqual( [
			'Emerald Bowfin',
			'Dogfish',
			'Bowfin',
			'Mudfish',
		] );
	} );

	it( 'keeps each name once, and drops one that is the scientific name', () => {
		const listed = onlyFish(
			itis( [
				itisFish( 161989, 'Esox lucius', [
					[ 'northern pike', 2013 ],
					[ 'Northern Pike', null ],
					[ 'pike', null ],
					[ 'esox lucius', null ],
					[ 'PIKE', null ],
				] ),
			] )
		);

		expect( listed.names.en ).toEqual( [ 'Northern Pike', 'Pike' ] );
	} );

	it( 'leaves out the language of a fish with no English name', () => {
		const listed = onlyFish(
			itis( [
				itisFish( 650001, 'Aphyosemion fictum', [
					[ 'Fictum hybrid', null ],
				] ),
			] )
		);

		expect( listed.names ).toEqual( {} );
	} );

	it( 'adds a fish ITIS lacks from Wikidata, showing its label', () => {
		const listed = onlyFish( itis( [] ), [
			wikidataFish( 'Q1061538', {
				scientific: 'Hydrocynus vittatus',
				label: 'tigerfish',
				names: [ 'African tigerfish', 'tiger fish' ],
				wikipedias: 23,
			} ),
		] );

		expect( listed ).toEqual( {
			id: 'wikidata:Q1061538',
			scientific: 'Hydrocynus vittatus',
			fame: 23,
			names: { en: [ 'Tigerfish', 'African Tigerfish', 'Tiger Fish' ] },
		} );
	} );

	it( 'merges a fish both have by its ITIS ID, ITIS winning', () => {
		const listed = onlyFish(
			itis( [
				itisFish( 550562, 'Micropterus salmoides', [
					[ 'black bass', null ],
					[ 'largemouth bass', 2013 ],
				] ),
			] ),
			[
				wikidataFish( 'Q755105', {
					scientific: 'Micropterus salmoides floridanus',
					tsn: 550562,
					label: 'Florida bass',
					names: [ 'Largemouth Bass', 'bucketmouth' ],
					wikipedias: 61,
				} ),
			]
		);

		expect( listed ).toEqual( {
			id: 'itis:550562',
			scientific: 'Micropterus salmoides',
			fame: 61,
			names: {
				en: [
					'Largemouth Bass',
					'Black Bass',
					'Florida Bass',
					'Bucketmouth',
				],
			},
		} );
	} );

	it( "shows Wikidata's label when ITIS has no AFS-cited name", () => {
		const listed = onlyFish(
			itis( [
				itisFish( 650002, 'Lates niloticus', [
					[ 'African snook', null ],
				] ),
			] ),
			[
				wikidataFish( 'Q1194568', {
					scientific: 'Lates niloticus',
					tsn: 650002,
					label: 'Nile perch',
					wikipedias: 40,
				} ),
			]
		);

		expect( listed.names.en ).toEqual( [ 'Nile Perch', 'African Snook' ] );
	} );

	it( "shows the first English name when Wikidata's label is the scientific name", () => {
		const listed = onlyFish(
			itis( [
				itisFish( 650003, 'Hucho taimen', [
					[ 'Siberian taimen', null ],
				] ),
			] ),
			[
				wikidataFish( 'Q1059234', {
					scientific: 'Hucho taimen',
					tsn: 650003,
					label: 'Hucho taimen',
					names: [ 'taimen' ],
				} ),
			]
		);

		expect( listed.names.en ).toEqual( [ 'Siberian Taimen', 'Taimen' ] );
	} );

	it( 'merges a fish both have by its scientific name', () => {
		const list = buildList(
			itis( [ itisFish( 650004, 'Arapaima gigas' ) ] ),
			[
				wikidataFish( 'Q193498', {
					scientific: 'Arapaima gigas',
					label: 'arapaima',
					wikipedias: 50,
				} ),
			]
		);

		expect( list ).toEqual( [
			{
				id: 'itis:650004',
				scientific: 'Arapaima gigas',
				fame: 50,
				names: { en: [ 'Arapaima' ] },
			},
		] );
	} );

	it( 'merges a fish ITIS has under another name into ITIS’s species', () => {
		const list = buildList(
			itis(
				[
					itisFish( 167680, 'Morone saxatilis', [
						[ 'Striped Bass', 2013 ],
					] ),
				],
				[
					{
						tsn: 167681,
						scientific: 'Roccus saxatilis',
						acceptedTsn: 167680,
					},
					{
						tsn: 167682,
						scientific: 'Perca saxatilis',
						acceptedTsn: 167680,
					},
				]
			),
			[
				wikidataFish( 'Q1', {
					scientific: 'Roccus saxatilis',
					tsn: 167681,
					names: [ 'striper' ],
					wikipedias: 12,
				} ),
				wikidataFish( 'Q2', {
					scientific: 'Perca saxatilis',
					names: [ 'linesider' ],
					wikipedias: 3,
				} ),
			]
		);

		expect( list ).toEqual( [
			{
				id: 'itis:167680',
				scientific: 'Morone saxatilis',
				fame: 12,
				names: { en: [ 'Striped Bass', 'Striper', 'Linesider' ] },
			},
		] );
	} );

	it( 'leaves out hybrids', () => {
		const list = buildList(
			itis( [
				itisFish( 650005, 'Morone chrysops × Morone saxatilis', [
					[ 'wiper', null ],
				] ),
			] ),
			[
				wikidataFish( 'Q3', {
					scientific: 'Sander vitreus x canadensis',
				} ),
				wikidataFish( 'Q4', { scientific: 'Esox × masquinongy' } ),
			]
		);

		expect( list ).toEqual( [] );
	} );

	it( "puts first the Wikidata name English Wikipedia's article has", () => {
		const listed = onlyFish( itis( [] ), [
			wikidataFish( 'Q654130', {
				scientific: 'Lates niloticus',
				label: 'Lates niloticus',
				names: [ 'African Snook', 'Nile Perch', 'Victoria Perch' ],
				wikipedia: 'Nile perch (fish)',
			} ),
		] );

		expect( listed.names.en ).toEqual( [
			'Nile Perch',
			'African Snook',
			'Victoria Perch',
		] );
	} );

	it( 'lists the fish in the order of their scientific names', () => {
		const list = buildList(
			itis( [
				itisFish( 3, 'Sander vitreus' ),
				itisFish( 1, 'Esox lucius' ),
			] ),
			[
				wikidataFish( 'Q5', { scientific: 'arapaima gigas' } ),
				wikidataFish( 'Q6', { scientific: 'Esox americanus' } ),
			]
		);

		expect( list.map( ( fish ) => fish.scientific ) ).toEqual( [
			'arapaima gigas',
			'Esox americanus',
			'Esox lucius',
			'Sander vitreus',
		] );
	} );
} );
