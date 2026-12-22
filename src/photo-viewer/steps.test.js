/**
 * Tests for the photo viewer's, the big photo's and the strip's steps: which photo or video shows,
 * its count, the edges it steps by and the square that's current.
 *
 * License: GPL-2.0-or-later
 */
import { describe, expect, test } from 'vitest';
import {
	countOf,
	edgesAt,
	keyStep,
	shownAt,
	squareFor,
	stepFrom,
} from './steps';

describe( 'countOf', () => {
	test( 'says which shows, of how many, counting from one', () => {
		expect( countOf( 0, 7 ) ).toBe( '1 / 7' );
		expect( countOf( 6, 7 ) ).toBe( '7 / 7' );
	} );
} );

describe( 'shownAt', () => {
	test( 'is the one a sideways scroller has come to rest on', () => {
		expect( shownAt( 0, 400, 3 ) ).toBe( 0 );
		expect( shownAt( 800, 400, 3 ) ).toBe( 2 );
	} );

	test( 'is the nearest while a swipe is under way', () => {
		expect( shownAt( 190, 400, 3 ) ).toBe( 0 );
		expect( shownAt( 210, 400, 3 ) ).toBe( 1 );
	} );

	test( 'stays within the photos past either end, as an overscroll goes', () => {
		expect( shownAt( -50, 400, 3 ) ).toBe( 0 );
		expect( shownAt( 1000, 400, 3 ) ).toBe( 2 );
	} );

	test( 'is the first while the scroller has no width yet', () => {
		expect( shownAt( 0, 0, 3 ) ).toBe( 0 );
	} );
} );

describe( 'stepFrom', () => {
	test( 'steps to the next or the previous', () => {
		expect( stepFrom( 1, 1, 3 ) ).toBe( 2 );
		expect( stepFrom( 1, -1, 3 ) ).toBe( 0 );
	} );

	test( 'stops at either end', () => {
		expect( stepFrom( 2, 1, 3 ) ).toBe( 2 );
		expect( stepFrom( 0, -1, 3 ) ).toBe( 0 );
	} );
} );

describe( 'edgesAt', () => {
	test( 'has both edges between the ends', () => {
		expect( edgesAt( 1, 3 ) ).toEqual( { previous: true, next: true } );
	} );

	test( 'has no ‹ edge at the first and no › edge at the last', () => {
		expect( edgesAt( 0, 3 ) ).toEqual( { previous: false, next: true } );
		expect( edgesAt( 2, 3 ) ).toEqual( { previous: true, next: false } );
	} );

	test( 'has neither for a lone photo', () => {
		expect( edgesAt( 0, 1 ) ).toEqual( { previous: false, next: false } );
	} );
} );

describe( 'squareFor', () => {
	test( "is the photo's own square while the strip shows every one", () => {
		expect( squareFor( 0, 7 ) ).toBe( 0 );
		expect( squareFor( 6, 7 ) ).toBe( 6 );
	} );

	test( 'is the last square shown, its "+N", for every photo after it', () => {
		expect( squareFor( 10, 12 ) ).toBe( 10 );
		expect( squareFor( 11, 12 ) ).toBe( 11 );
		expect( squareFor( 12, 12 ) ).toBe( 11 );
		expect( squareFor( 19, 12 ) ).toBe( 11 );
		expect( squareFor( 9, 9 ) ).toBe( 8 );
	} );
} );

describe( 'keyStep', () => {
	test( 'steps forward on → and back on ←', () => {
		expect( keyStep( 'ArrowRight' ) ).toBe( 1 );
		expect( keyStep( 'ArrowLeft' ) ).toBe( -1 );
	} );

	test( 'leaves every other key alone', () => {
		expect( keyStep( 'ArrowUp' ) ).toBe( 0 );
		expect( keyStep( 'Enter' ) ).toBe( 0 );
		expect( keyStep( 'Escape' ) ).toBe( 0 );
	} );
} );
