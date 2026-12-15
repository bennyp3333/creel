/**
 * Tests for the address the Catches page's filters show.
 *
 * License: GPL-2.0-or-later
 */
import { describe, expect, test } from 'vitest';
import { addressOf } from './address';

describe( 'The address of the filters', () => {
	test( 'holds each value picked as its own field, as a form sends them', () => {
		expect(
			addressOf( 'https://fish.example/catches/', [
				[ 'species', 'walleye' ],
				[ 'species', 'yellow-perch' ],
				[ 'year', '2025' ],
				[ 'sort', 'heaviest' ],
			] )
		).toBe(
			'https://fish.example/catches/?species=walleye&species=yellow-perch&year=2025&sort=heaviest'
		);
	} );

	test( 'leaves out the first sort, as the page’s own links do', () => {
		expect(
			addressOf( 'https://fish.example/catches/', [
				[ 'location', 'breakwater-light' ],
				[ 'sort', 'newest' ],
			] )
		).toBe( 'https://fish.example/catches/?location=breakwater-light' );
		expect(
			addressOf( 'https://fish.example/catches/', [
				[ 'sort', 'newest' ],
			] )
		).toBe( 'https://fish.example/catches/' );
	} );

	test( 'keeps a plain address’s own fields, which the form holds hidden', () => {
		expect(
			addressOf( 'https://fish.example/', [
				[ 'post_type', 'creel_catch' ],
				[ 'year', '2025' ],
			] )
		).toBe( 'https://fish.example/?post_type=creel_catch&year=2025' );
	} );

	test( 'writes a slug’s escapes as the page does', () => {
		expect(
			addressOf( 'https://fish.example/catches/', [
				[ 'species', 'ruffe-caf%c3%a9' ],
			] )
		).toBe( 'https://fish.example/catches/?species=ruffe-caf%25c3%25a9' );
	} );
} );
