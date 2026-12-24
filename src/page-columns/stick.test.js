/**
 * Tests for where a page layout's column holds as the page scrolls.
 *
 * License: GPL-2.0-or-later
 */
import { describe, expect, test } from 'vitest';
import { holdsAt } from './stick';

describe( 'A column', () => {
	test( 'that fits the window holds 24 px from its top', () => {
		expect( holdsAt( 500, 900 ) ).toBe( 24 );
	} );

	test( 'that just fits, with 24 px under it too, holds at the top', () => {
		expect( holdsAt( 852, 900 ) ).toBe( 24 );
	} );

	test( "taller than the window holds once its foot shows, 24 px above the window's foot", () => {
		expect( holdsAt( 853, 900 ) ).toBe( 23 );
		expect( holdsAt( 1500, 900 ) ).toBe( -624 );
	} );

	test( "holds under what covers the window's top, such as WordPress's admin bar", () => {
		expect( holdsAt( 500, 900, 32 ) ).toBe( 56 );
		expect( holdsAt( 820, 900, 32 ) ).toBe( 56 );
		expect( holdsAt( 821, 900, 32 ) ).toBe( 55 );
		expect( holdsAt( 1500, 900, 32 ) ).toBe( -624 );
	} );

	test( 'holds 24 px below a sticky site header, with the room above it counted below the header', () => {
		// A 55 px header, signed out.
		expect( holdsAt( 500, 900, 55 ) ).toBe( 79 );
		expect( holdsAt( 797, 900, 55 ) ).toBe( 79 );
		expect( holdsAt( 798, 900, 55 ) ).toBe( 78 );
	} );

	test( 'holds 24 px below a sticky site header under the admin bar, fitting below both or not', () => {
		// The 55 px header under the 32 px admin bar: 87 px covered.
		expect( holdsAt( 500, 900, 87 ) ).toBe( 111 );
		expect( holdsAt( 765, 900, 87 ) ).toBe( 111 );
		expect( holdsAt( 766, 900, 87 ) ).toBe( 110 );
		expect( holdsAt( 1500, 900, 87 ) ).toBe( -624 );
	} );
} );
