/**
 * Tests for the New… fishing session's suggested title, made from the catch's date and location.
 *
 * License: GPL-2.0-or-later
 */
import { describe, expect, it } from 'vitest';
import { locationHidden, suggestedTitle } from './new-session';

/**
 * Where the tests are: English as the US writes it, in 2026.
 */
const HERE = { locale: 'en-US', thisYear: 2026 };

describe( 'suggestedTitle', () => {
	it( 'names the catch’s day and its location', () => {
		expect(
			suggestedTitle(
				{ date: '2026-12-11', location: 'Mill Pond', hidden: false },
				HERE
			)
		).toBe( 'Dec 11 · Mill Pond' );
	} );

	it( 'gives the year of a catch from another year', () => {
		expect(
			suggestedTitle(
				{ date: '2025-06-14', location: 'Mill Pond', hidden: false },
				HERE
			)
		).toBe( 'Jun 14, 2025 · Mill Pond' );
	} );

	it( 'never names a location kept from the public, as titles creel makes don’t', () => {
		expect(
			suggestedTitle(
				{ date: '2026-12-11', location: 'Mill Pond', hidden: true },
				HERE
			)
		).toBe( 'Dec 11' );
	} );

	it( 'names what the catch has of its day and location, or nothing', () => {
		expect(
			suggestedTitle(
				{ date: '', location: ' Mill Pond ', hidden: false },
				HERE
			)
		).toBe( 'Mill Pond' );
		expect(
			suggestedTitle(
				{ date: '2026-12-11', location: '  ', hidden: false },
				HERE
			)
		).toBe( 'Dec 11' );
		expect(
			suggestedTitle(
				{ date: '', location: 'Mill Pond', hidden: true },
				HERE
			)
		).toBe( '' );
	} );
} );

describe( 'locationHidden', () => {
	const site = {
		locations: [
			{ id: 1, name: 'Mill Pond', hidden: false },
			{ id: 2, name: 'Secret Creek', hidden: true },
		],
		newLocationsHidden: false,
	};

	it( 'keeps the place of a catch Hidden by its own level', () => {
		expect(
			locationHidden( { location: 'Mill Pond', privacy: 'hidden' }, site )
		).toBe( true );
		expect(
			locationHidden(
				{ location: 'Mill Pond', privacy: 'location_name' },
				site
			)
		).toBe( false );
		expect(
			locationHidden( { location: 'Mill Pond', privacy: '' }, site )
		).toBe( false );
	} );

	it( 'keeps a location Hidden by its own level, or a new one while the site’s default is Hidden', () => {
		expect(
			locationHidden( { location: 'Secret Creek', privacy: '' }, site )
		).toBe( true );
		expect(
			locationHidden( { location: 'New Bay', privacy: '' }, site )
		).toBe( false );
		expect(
			locationHidden(
				{ location: 'New Bay', privacy: '' },
				{ ...site, newLocationsHidden: true }
			)
		).toBe( true );
	} );
} );
