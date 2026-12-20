/**
 * Tests for photo import's fishing sessions on Groups: the session each day suggests, the
 * angler's switch, and the plan sent as the angler moves on to Fill in.
 *
 * License: GPL-2.0-or-later
 */
import { describe, expect, it } from 'vitest';
import { daysOf, planOf } from './sessions';

/**
 * A catch of the upload: its group's key, its catch and its date.
 *
 * @param {number} key    The group's key, and its catch less 500.
 * @param {string} [date] Its date, as YYYY-MM-DD, or '' for none.
 * @return {Object} The catch.
 */
const caught = ( key, date = '2026-06-14' ) => ( {
	key,
	catch: 500 + key,
	date,
} );

const MORNING = {
	id: 90,
	title: 'Made-up Lake · 14 Jun 2026',
	local_date: '2026-06-14',
	start_time: '05:30',
};
const EVENING = {
	id: 91,
	title: 'Made-up River · 14 Jun 2026',
	local_date: '2026-06-14',
	start_time: '18:00',
};

describe( 'daysOf', () => {
	it( 'suggests a new session for a day of two or more catches creel has none on, and none for one', () => {
		const days = daysOf(
			[ caught( 1 ), caught( 2 ), caught( 3, '2026-06-15' ) ],
			[]
		);

		expect(
			days.map( ( day ) => [
				day.date,
				day.catches.map( ( { key } ) => key ),
				day.parts.map( ( part ) => [ part.choice, part.options ] ),
			] )
		).toEqual( [
			[ '2026-06-14', [ 1, 2 ], [ [ 'new', [ 'new', 'none' ] ] ] ],
			[ '2026-06-15', [ 3 ], [ [ 'none', [ 'new', 'none' ] ] ] ],
		] );
	} );

	it( 'suggests no session for a catch with no date', () => {
		const days = daysOf( [ caught( 1, '' ) ], [] );

		expect(
			days.map( ( day ) => [
				day.date,
				day.catches.map( ( { key } ) => key ),
				day.parts,
			] )
		).toEqual( [ [ '', [ 1 ], [] ] ] );
	} );

	it( 'keeps suggesting the session it made for a day, once the day is down to one catch', () => {
		const made = { '2026-06-14:0': 901 };
		const days = daysOf( [ caught( 1 ) ], [], {}, made );

		expect( days[ 0 ].parts[ 0 ].choice ).toBe( 'new' );
		expect( planOf( days, made ).sessions ).toEqual( [
			{ key: '2026-06-14:0', session: 901, catches: [ 501 ] },
		] );
	} );

	it( 'takes New for a day of one catch, once the angler switches to it', () => {
		const [ day ] = daysOf( [ caught( 1 ) ], [], {
			'2026-06-14': { first: 'new' },
		} );

		expect( day.parts[ 0 ].choice ).toBe( 'new' );
	} );

	it( "suggests the day's session creel has, even for one catch, and offers each when it has two", () => {
		const [ day ] = daysOf( [ caught( 1 ) ], [ MORNING, EVENING ] );

		expect( day.sessions ).toEqual( [ MORNING, EVENING ] );
		expect( day.parts[ 0 ].choice ).toBe( 90 );
		expect( day.parts[ 0 ].options ).toEqual( [ 90, 91, 'new', 'none' ] );
	} );

	it( 'takes the session the angler switches to', () => {
		const [ day ] = daysOf( [ caught( 1 ) ], [ MORNING ], {
			'2026-06-14': { first: 'none' },
		} );

		expect( day.parts[ 0 ].choice ).toBe( 'none' );
	} );

	it( "starts a second session at the catch the angler says, suggesting the day's other session", () => {
		const [ day ] = daysOf(
			[ caught( 1 ), caught( 2 ), caught( 3 ) ],
			[ MORNING, EVENING ],
			{ '2026-06-14': { second: { from: 2 } } }
		);

		expect(
			day.parts.map( ( part ) => [
				part.catches.map( ( { key } ) => key ),
				part.choice,
				part.options,
			] )
		).toEqual( [
			[ [ 1 ], 90, [ 90, 91, 'new', 'none' ] ],
			[ [ 2, 3 ], 91, [ 90, 91, 'new' ] ],
		] );
	} );

	it( 'drops a second session whose first catch left the day, or when the first is None', () => {
		const [ moved ] = daysOf( [ caught( 1 ), caught( 3 ) ], [], {
			'2026-06-14': { second: { from: 2, choice: 'new' } },
		} );
		const [ none ] = daysOf( [ caught( 1 ), caught( 2 ) ], [], {
			'2026-06-14': { first: 'none', second: { from: 2 } },
		} );

		expect( moved.parts ).toHaveLength( 1 );
		expect( none.parts ).toHaveLength( 1 );
	} );
} );

describe( 'planOf', () => {
	it( 'makes or adds to each session shown, and leaves the rest in none', () => {
		const days = daysOf(
			[
				caught( 1 ),
				caught( 2 ),
				caught( 3, '2026-06-15' ),
				caught( 4, '2026-06-15' ),
				caught( 5, '2026-06-16' ),
				caught( 6, '2026-06-17' ),
				caught( 7, '2026-06-17' ),
				caught( 8, '' ),
			],
			[ MORNING ],
			{
				'2026-06-14': { second: { from: 2 } },
				'2026-06-17': { first: 'none' },
			}
		);

		expect( planOf( days ) ).toEqual( {
			sessions: [
				{ key: '2026-06-14:0', session: 90, catches: [ 501 ] },
				{ key: '2026-06-14:1', session: 0, catches: [ 502 ] },
				{ key: '2026-06-15:0', session: 0, catches: [ 503, 504 ] },
			],
			none: [ 505, 506, 507, 508 ],
		} );
	} );

	it( 'adds to a session it made before, rather than making it again', () => {
		const days = daysOf( [ caught( 1 ), caught( 2 ) ], [] );

		expect(
			planOf( days, { '2026-06-14:0': 901 } ).sessions[ 0 ].session
		).toBe( 901 );
	} );

	it( 'leaves out catches that have no catch on the server yet', () => {
		const days = daysOf( [ { key: 1, catch: 0, date: '2026-06-14' } ], [] );

		expect( planOf( days ) ).toEqual( { sessions: [], none: [] } );
	} );
} );
