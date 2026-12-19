/**
 * Tests for the poster dialog's frames: the ten to tap, the one-frame steps, where a frame starts
 * when the browser doesn't say, the time creel takes the frame at, and a time as the dialog
 * writes it.
 *
 * License: GPL-2.0-or-later
 */
import { describe, expect, it } from 'vitest';
import {
	frameTimes,
	guessedStart,
	stepped,
	takenAt,
	tappedFrame,
	timeText,
} from './poster-frames';

describe( 'frameTimes', () => {
	it( 'gives ten frames, each from the middle of its tenth of the video', () => {
		expect( frameTimes( 20 ) ).toEqual( [
			1, 3, 5, 7, 9, 11, 13, 15, 17, 19,
		] );
	} );

	it( 'gives none while the video’s length isn’t known', () => {
		expect( frameTimes( NaN ) ).toEqual( [] );
		expect( frameTimes( Infinity ) ).toEqual( [] );
		expect( frameTimes( 0 ) ).toEqual( [] );
	} );
} );

describe( 'tappedFrame', () => {
	it( 'is the frame to tap whose tenth of the video the time is in', () => {
		expect( tappedFrame( 1.5, 20 ) ).toBe( 0 );
		expect( tappedFrame( 2, 20 ) ).toBe( 1 );
		expect( tappedFrame( 19.9, 20 ) ).toBe( 9 );
	} );

	it( 'is the last at the very end, and none while the length isn’t known', () => {
		expect( tappedFrame( 20, 20 ) ).toBe( 9 );
		expect( tappedFrame( 1, NaN ) ).toBe( -1 );
	} );
} );

// From where the frame shown starts, whatever the video's frame rate.
describe( 'stepped', () => {
	it( 'goes back to just before the frame shown starts: the frame before', () => {
		expect( stepped( 1.5, -1, 10 ) ).toBeCloseTo( 1.499, 6 );
	} );

	it( 'goes on a twentieth of a second: into the next frame at 20 to 40 frames a second', () => {
		// At 30 frames a second the next frame is from 1.5333 to 1.5667 seconds; at 24, from
		// 1.5417 to 1.5833; at 25, from 1.54 to 1.58.
		expect( stepped( 1.5, 1, 10 ) ).toBeCloseTo( 1.55, 6 );
	} );

	it( 'stays within the video', () => {
		expect( stepped( 0, -1, 10 ) ).toBe( 0 );
		expect( stepped( 1.98, 1, 2 ) ).toBe( 2 );
	} );
} );

// For browsers that don't say which frame they show: as if the video had 30 frames a second,
// the most a web version has. The frame at 1.5 seconds is then the 46th, from 1.5 to 1.5333.
describe( 'guessedStart', () => {
	it( 'is where the frame a time is in starts', () => {
		expect( guessedStart( 1.52, 10 ) ).toBeCloseTo( 1.5, 6 );
		expect( guessedStart( 1.55, 10 ) ).toBeCloseTo( 1.533333, 6 );
		// 0.7 seconds is where the 22nd frame starts, though 0.7 × 30 comes to a hair under 21.
		expect( guessedStart( 0.7, 10 ) ).toBeCloseTo( 0.7, 6 );
	} );

	it( 'is the last frame’s start at the very end of the video', () => {
		expect( guessedStart( 2, 2 ) ).toBeCloseTo( 1.966667, 6 );
		expect( guessedStart( 2.01, 2.01 ) ).toBeCloseTo( 2, 6 );
	} );
} );

// ffmpeg takes the first frame at or after the time it's given, to the millisecond.
describe( 'takenAt', () => {
	it( 'asks for a frame a hair before it starts', () => {
		expect( takenAt( 1.533333 ) ).toBeCloseTo( 1.532833, 6 );
	} );

	it( 'asks for the first frame from the start', () => {
		expect( takenAt( 0 ) ).toBe( 0 );
	} );
} );

describe( 'timeText', () => {
	it( 'writes minutes, seconds and tenths', () => {
		expect( timeText( 1.5 ) ).toBe( '0:01.5' );
		expect( timeText( 0 ) ).toBe( '0:00.0' );
		expect( timeText( 75.25 ) ).toBe( '1:15.2' );
	} );

	it( 'counts the tenths a time has begun, never rounding up to the next second', () => {
		expect( timeText( 1.55 ) ).toBe( '0:01.5' );
		expect( timeText( 59.96 ) ).toBe( '0:59.9' );
		// 2.3 × 10 comes to a hair under 23.
		expect( timeText( 2.3 ) ).toBe( '0:02.3' );
	} );
} );
