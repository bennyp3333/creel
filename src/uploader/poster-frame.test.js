/**
 * Tests for the check that a frame drawn in the browser is real: a canvas the browser couldn't
 * draw a video on stays blank, with no error. And for the second draw a blank one gets, once the
 * video has shown a frame: a browser can say a seek is done before the frame it went to is there.
 *
 * License: GPL-2.0-or-later
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import {
	drawnAgainWhenShown,
	isRealFrame,
	nextFrameShown,
} from './poster-frame';

/**
 * A canvas's pixels, as getImageData() gives them: red, green, blue and alpha for each.
 *
 * @param {number[][]} pixels Each pixel's red, green, blue and alpha.
 * @return {Uint8ClampedArray} The pixels.
 */
const canvasOf = ( pixels ) => Uint8ClampedArray.from( pixels.flat() );

describe( 'isRealFrame', () => {
	it( 'finds no frame on a canvas left blank', () => {
		expect( isRealFrame( new Uint8ClampedArray( 4 * 16 ) ) ).toBe( false );
	} );

	it( 'finds a frame drawn, a dark one too', () => {
		expect(
			isRealFrame(
				canvasOf( [
					[ 12, 140, 200, 255 ],
					[ 200, 30, 40, 255 ],
				] )
			)
		).toBe( true );
		expect(
			isRealFrame(
				canvasOf( [
					[ 0, 0, 0, 255 ],
					[ 0, 0, 0, 255 ],
				] )
			),
			'A frame filmed in the dark is still a frame.'
		).toBe( true );
	} );

	it( 'finds a frame drawn on only part of the canvas', () => {
		expect(
			isRealFrame(
				canvasOf( [
					[ 0, 0, 0, 0 ],
					[ 0, 0, 0, 0 ],
					[ 90, 90, 90, 255 ],
				] )
			)
		).toBe( true );
	} );

	it( 'finds no frame on a canvas with no pixels', () => {
		expect( isRealFrame( new Uint8ClampedArray( 0 ) ) ).toBe( false );
	} );
} );

/**
 * Follows a promise, with the clock faked: whether it has settled once the time given has gone by.
 *
 * @param {Promise} promise The promise.
 * @return {(ms?: number) => Promise<boolean>} Lets that time go by, then says whether it has.
 */
const follow = ( promise ) => {
	let settled = false;
	promise.then( () => ( settled = true ) );

	return async ( ms = 0 ) => {
		await vi.advanceTimersByTimeAsync( ms );

		return settled;
	};
};

/**
 * A promise that never settles, as a frame that never shows.
 */
const never = () => new Promise( () => {} );

describe( 'drawnAgainWhenShown', () => {
	beforeEach( () => vi.useFakeTimers() );
	afterEach( () => vi.useRealTimers() );

	const frame = new Blob( [ 'a frame' ], { type: 'image/jpeg' } );

	it( 'keeps a frame drawn at once, without waiting', async () => {
		const draw = vi.fn().mockResolvedValue( frame );

		// With the clock faked, a wait would never end.
		expect( await drawnAgainWhenShown( draw, never(), 1000 ) ).toBe(
			frame
		);
		expect( draw ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'draws again once the video shows a frame, where the first draw found none', async () => {
		const draw = vi
			.fn()
			.mockResolvedValueOnce( null )
			.mockResolvedValueOnce( frame );
		let showFrame;
		const drawn = drawnAgainWhenShown(
			draw,
			new Promise( ( resolve ) => ( showFrame = resolve ) ),
			1000
		);
		const settledAfter = follow( drawn );

		expect( await settledAfter( 500 ) ).toBe( false );
		expect(
			draw,
			'Not drawn again before the video shows a frame.'
		).toHaveBeenCalledTimes( 1 );
		showFrame();

		expect( await settledAfter() ).toBe( true );
		expect( await drawn ).toBe( frame );
	} );

	it( 'draws again once the time has gone by, where the video shows no frame', async () => {
		const draw = vi.fn().mockResolvedValue( null );
		const drawn = drawnAgainWhenShown( draw, never(), 1000 );
		const settledAfter = follow( drawn );

		expect( await settledAfter( 999 ) ).toBe( false );
		expect( await settledAfter( 1 ) ).toBe( true );
		expect(
			await drawn,
			"No frame, as for a clip the browser can't show."
		).toBeNull();
		expect( draw ).toHaveBeenCalledTimes( 2 );
	} );

	it( 'gives the video its time from when the first draw found none, however long that took', async () => {
		let firstDrawn;
		const draw = vi
			.fn()
			.mockReturnValueOnce(
				new Promise( ( resolve ) => ( firstDrawn = resolve ) )
			)
			.mockResolvedValue( null );
		const settledAfter = follow(
			drawnAgainWhenShown( draw, never(), 1000 )
		);

		await settledAfter( 5000 );
		firstDrawn( null );

		expect( await settledAfter( 999 ) ).toBe( false );
		expect( await settledAfter( 1 ) ).toBe( true );
	} );
} );

describe( 'nextFrameShown', () => {
	beforeEach( () => vi.useFakeTimers() );
	afterEach( () => vi.useRealTimers() );

	it( 'resolves once the video shows a frame', async () => {
		const waiting = [];
		const video = {
			requestVideoFrameCallback: ( callback ) => waiting.push( callback ),
		};
		const settledAfter = follow( nextFrameShown( video ) );

		expect( await settledAfter( 500 ) ).toBe( false );
		waiting.forEach( ( callback ) => callback() );

		expect( await settledAfter() ).toBe( true );
	} );

	it( "never resolves in a browser that can't tell when a frame shows", async () => {
		const settledAfter = follow( nextFrameShown( {} ) );

		expect( await settledAfter( 60000 ) ).toBe( false );
	} );
} );
