/**
 * Tests for the report the species list's build prints: what changed against the committed list,
 * for the maintainer to read before committing the new one.
 *
 * License: GPL-2.0-or-later
 */
import { describe, expect, it } from 'vitest';
import { changeReport } from './report.mjs';

/**
 * A fish on the list.
 *
 * @param {string}   id         Its source and ID.
 * @param {string}   scientific Its scientific name.
 * @param {string[]} en         Its English names, the shown one first.
 * @param {number}   fame       Its fame score.
 * @return {Object} The fish.
 */
function fish( id, scientific, en = [], fame = 0 ) {
	return { id, scientific, fame, names: en.length ? { en } : {} };
}

const PIKE = fish( 'itis:161989', 'Esox lucius', [ 'Northern Pike' ], 80 );
const WALLEYE = fish( 'itis:550563', 'Sander vitreus', [ 'Walleye' ], 40 );

describe( 'changeReport', () => {
	it( 'lists the fish added and removed, the best known first', () => {
		const report = changeReport(
			[ PIKE, fish( 'itis:1', 'Esox fictus' ) ],
			[
				PIKE,
				fish( 'wikidata:Q9', 'Barbus obscurus' ),
				WALLEYE,
				fish(
					'wikidata:Q1061538',
					'Hydrocynus vittatus',
					[ 'Tigerfish' ],
					23
				),
			]
		);

		expect( report ).toBe(
			[
				'Fish: 4 (was 2), 3 with an English name (was 1).',
				'Added (3):',
				'  + Sander vitreus, Walleye (itis:550563)',
				'  + Hydrocynus vittatus, Tigerfish (wikidata:Q1061538)',
				'  + Barbus obscurus (wikidata:Q9)',
				'Removed (1):',
				'  - Esox fictus (itis:1)',
			].join( '\n' )
		);
	} );

	it( 'lists the fish whose names changed', () => {
		const report = changeReport(
			[
				fish( 'itis:168160', 'Micropterus salmoides', [
					'Largemouth Bass',
				] ),
				fish( 'itis:167680', 'Roccus saxatilis', [ 'Striped Bass' ] ),
				fish( 'itis:2', 'Esox masquinongy', [
					'Muskellunge',
					'Musky',
				] ),
				fish( 'itis:3', 'Perca flavescens' ),
				WALLEYE,
			],
			[
				fish( 'itis:168160', 'Micropterus salmoides', [
					'Florida Bass',
				] ),
				fish( 'itis:167680', 'Morone saxatilis', [ 'Striped Bass' ] ),
				fish( 'itis:2', 'Esox masquinongy', [
					'Muskellunge',
					'Muskie',
				] ),
				fish( 'itis:3', 'Perca flavescens', [ 'Yellow Perch' ] ),
				{ ...WALLEYE, fame: 41 },
			]
		);

		expect( report ).toBe(
			[
				'Fish: 5 (was 5), 5 with an English name (was 4).',
				'Shown name changed (2):',
				'  Micropterus salmoides: Largemouth Bass → Florida Bass',
				'  Perca flavescens: (none) → Yellow Perch',
				'Scientific name changed (1):',
				'  Striped Bass (itis:167680): Roccus saxatilis → Morone saxatilis',
				'Extra names changed: 1 fish.',
			].join( '\n' )
		);
	} );

	it( 'lists a fish another source now gives as moved, not added and removed', () => {
		const report = changeReport(
			[ fish( 'wikidata:Q193498', 'Arapaima gigas', [ 'Arapaima' ] ) ],
			[
				fish( 'itis:650004', 'Arapaima gigas', [
					'Pirarucu',
					'Arapaima',
				] ),
			]
		);

		expect( report ).toBe(
			[
				'Fish: 1 (was 1), 1 with an English name (was 1).',
				'Now from another source (1):',
				'  Arapaima gigas: wikidata:Q193498 → itis:650004',
				'Shown name changed (1):',
				'  Arapaima gigas: Arapaima → Pirarucu',
				'Extra names changed: 1 fish.',
			].join( '\n' )
		);
	} );

	it( 'shortens a long section to the best-known fish', () => {
		const report = changeReport(
			[],
			[
				fish( 'itis:1', 'Esox americanus', [], 5 ),
				PIKE,
				WALLEYE,
				fish( 'itis:2', 'Esox niger', [], 9 ),
			],
			{ limit: 2 }
		);

		expect( report ).toBe(
			[
				'Fish: 4 (was 0), 2 with an English name (was 0).',
				'Added (4):',
				'  + Esox lucius, Northern Pike (itis:161989)',
				'  + Sander vitreus, Walleye (itis:550563)',
				'  …and 2 more',
			].join( '\n' )
		);
	} );

	it( 'says when nothing changed', () => {
		expect( changeReport( [ PIKE ], [ { ...PIKE, fame: 81 } ] ) ).toBe(
			[
				'Fish: 1 (was 1), 1 with an English name (was 1).',
				'No fish added, removed or renamed.',
			].join( '\n' )
		);
	} );
} );
