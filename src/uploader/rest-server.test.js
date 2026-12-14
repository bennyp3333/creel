/**
 * Tests for where the uploader sends a piece.
 *
 * License: GPL-2.0-or-later
 */
import { describe, expect, it, vi } from 'vitest';

// The REST server's other calls go through WordPress's api-fetch, which isn't loaded here.
vi.mock( '@wordpress/api-fetch', () => ( { default: () => {} } ) );
vi.mock( '@wordpress/i18n', () => ( { __: ( text ) => text } ) );

const { pieceUrl } = await import( './rest-server' );

describe( 'pieceUrl', () => {
	it( 'adds the upload and the offset to a pretty REST address', () => {
		expect(
			pieceUrl(
				'https://example.test/wp-json/creel/v1/uploads',
				'c0ffee',
				16
			)
		).toBe(
			'https://example.test/wp-json/creel/v1/uploads/c0ffee?offset=16'
		);
	} );

	it( 'adds them to a plain REST address', () => {
		const url = new URL(
			pieceUrl(
				'https://example.test/?rest_route=/creel/v1/uploads',
				'c0ffee',
				0
			)
		);

		expect( url.searchParams.get( 'rest_route' ) ).toBe(
			'/creel/v1/uploads/c0ffee'
		);
		expect( url.searchParams.get( 'offset' ) ).toBe( '0' );
	} );
} );
