/**
 * Tests for the photo viewer's and the strip's steps: which photo or video shows, and its count.
 *
 * License: GPL-2.0-or-later
 */
import { describe, expect, test } from 'vitest';
import { countOf, keyStep, shownAt, stepFrom } from './steps';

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
