/**
 * Tests for the check that a frame drawn in the browser is real: a canvas the browser couldn't
 * draw a video on stays blank, with no error.
 *
 * License: GPL-2.0-or-later
 */
import { describe, expect, it } from 'vitest';
import { isRealFrame } from './poster-frame';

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
