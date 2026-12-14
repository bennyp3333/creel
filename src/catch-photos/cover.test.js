/**
 * Tests for which of a catch's photos and videos the Photos & videos box labels as the cover. It
 * must follow the server's rule (Catches::save_media()): the first photo, skipping videos, or
 * else the first video that has a poster.
 *
 * License: GPL-2.0-or-later
 */
import { describe, expect, it } from 'vitest';
import { coverIndex } from './cover';

const PHOTO = { video: false, poster: false };
const VIDEO = { video: true, poster: true };
const VIDEO_WITHOUT_POSTER = { video: true, poster: false };

describe( 'coverIndex', () => {
	it( 'is the first photo', () => {
		expect( coverIndex( [ PHOTO, PHOTO ] ) ).toBe( 0 );
	} );

	it( 'skips videos for the first photo', () => {
		expect( coverIndex( [ VIDEO, VIDEO, PHOTO ] ) ).toBe( 2 );
	} );

	it( "is the first video's poster when there's no photo", () => {
		expect( coverIndex( [ VIDEO_WITHOUT_POSTER, VIDEO, VIDEO ] ) ).toBe(
			1
		);
	} );

	it( 'is none without photos or posters', () => {
		expect( coverIndex( [ VIDEO_WITHOUT_POSTER ] ) ).toBe( -1 );
		expect( coverIndex( [] ) ).toBe( -1 );
	} );
} );
