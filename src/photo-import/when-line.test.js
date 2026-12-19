/**
 * Tests for the when line under a catch's photos: its day, time and fishing session, and a
 * session as the Fishing session list names it.
 *
 * License: GPL-2.0-or-later
 */
import { describe, expect, it } from 'vitest';
import { sessionLabel, whenLine } from './when-line';

/**
 * Where the tests are: English as the US writes it, in 2026.
 */
const HERE = { locale: 'en-US', thisYear: 2026 };

/**
 * A line with its spaces made plain: some languages' times put a narrow one before AM.
 *
 * @param {string} line The line.
 * @return {string} The line, plain.
 */
const plain = ( line ) => line.replace( /\s/g, ' ' );

describe( 'whenLine', () => {
	it( 'names the day, the time and the fishing session, marking a draft one', () => {
		expect(
			plain(
				whenLine(
					{ date: '2026-12-11', time: '07:42' },
					{ title: 'Dec 11 · Mill Pond', draft: true },
					HERE
				)
			)
		).toBe( 'Fri, Dec 11, 7:42 AM · Dec 11 · Mill Pond (draft)' );
	} );

	it( 'leaves out a time not known, and marks no published session', () => {
		expect(
			whenLine(
				{ date: '2026-12-11', time: '' },
				{ title: 'Dec 11 · Mill Pond', draft: false },
				HERE
			)
		).toBe( 'Fri, Dec 11 · Dec 11 · Mill Pond' );
	} );

	it( 'names the year of a catch from another year', () => {
		expect(
			plain(
				whenLine( { date: '2025-06-14', time: '18:05' }, null, HERE )
			)
		).toBe( 'Sat, Jun 14, 2025, 6:05 PM · No fishing session' );
	} );

	it( 'says a catch has no date yet', () => {
		expect( whenLine( { date: '', time: '' }, null, HERE ) ).toBe(
			'No date yet · No fishing session'
		);
	} );

	it( 'holds the place of a session whose title is still being read', () => {
		expect(
			whenLine( { date: '2026-12-11', time: '' }, undefined, HERE )
		).toBe( 'Fri, Dec 11 · …' );
	} );
} );

describe( 'sessionLabel', () => {
	it( 'names a session by its title, marking a draft one', () => {
		expect(
			sessionLabel( { title: 'Dec 11 · Mill Pond', draft: true } )
		).toBe( 'Dec 11 · Mill Pond (draft)' );
		expect(
			sessionLabel( { title: 'Dec 11 · Mill Pond', draft: false } )
		).toBe( 'Dec 11 · Mill Pond' );
	} );

	it( 'names one with no title as WordPress does', () => {
		expect( sessionLabel( { title: '', draft: false } ) ).toBe(
			'(no title)'
		);
	} );
} );
