/**
 * Tests for which of the catch form's When and Where fields a photo fills in. The form must end up
 * as the server's rule leaves the catch: a photo fills only what's empty, and a time and offset go
 * only with their own day.
 *
 * License: GPL-2.0-or-later
 */
import { describe, expect, it } from 'vitest';
import { fieldsToFill } from './fields-to-fill';

const EMPTY = {
	local_date: '',
	local_time: '',
	utc_offset: '',
	latitude: '',
	longitude: '',
};

const PHOTO_DAY = {
	local_date: '2026-06-14',
	local_time: '06:32',
	utc_offset: '+02:00',
};

describe( 'fieldsToFill', () => {
	it( "fills an empty form's date, time and offset from a photo", () => {
		expect( fieldsToFill( EMPTY, '', PHOTO_DAY ) ).toEqual( PHOTO_DAY );
	} );

	it( "leaves a typed date alone, and doesn't pair it with a time from the photo's other day", () => {
		const form = { ...EMPTY, local_date: '2026-06-20' };

		expect( fieldsToFill( form, '', PHOTO_DAY ) ).toEqual( {} );
	} );

	it( "fills the time and offset beside a typed date that is the photo's day", () => {
		const form = { ...EMPTY, local_date: '2026-06-14' };

		expect( fieldsToFill( form, '', PHOTO_DAY ) ).toEqual( {
			local_time: '06:32',
			utc_offset: '+02:00',
		} );
	} );

	it( 'fills the time and offset beside the saved date the form still shows', () => {
		const form = { ...EMPTY, local_date: '2026-06-14' };
		const filled = { local_time: '06:32', utc_offset: '+02:00' };

		expect( fieldsToFill( form, '2026-06-14', filled ) ).toEqual( filled );
	} );

	it( 'fills no time beside a date changed since the catch was saved', () => {
		const form = { ...EMPTY, local_date: '2026-06-20' };
		const filled = { local_time: '06:32', utc_offset: '+02:00' };

		expect( fieldsToFill( form, '2026-06-14', filled ) ).toEqual( {} );
	} );

	it( 'never overwrites a typed time or offset', () => {
		const form = {
			...EMPTY,
			local_time: '18:00',
			utc_offset: '+01:00',
		};

		expect( fieldsToFill( form, '', PHOTO_DAY ) ).toEqual( {
			local_date: '2026-06-14',
		} );
	} );

	it( 'fills an empty position', () => {
		const filled = { latitude: 12.3456, longitude: -45.6789 };

		expect( fieldsToFill( EMPTY, '', filled ) ).toEqual( {
			latitude: '12.3456',
			longitude: '-45.6789',
		} );
	} );

	it.each( [
		[ 'a typed position', { latitude: '1.5', longitude: '2.5' } ],
		[ 'half of one', { latitude: '1.5' } ],
	] )( 'never overwrites %s', ( _, typed ) => {
		const form = { ...EMPTY, ...typed };
		const filled = { latitude: 12.3456, longitude: -45.6789 };

		expect( fieldsToFill( form, '', filled ) ).toEqual( {} );
	} );
} );
