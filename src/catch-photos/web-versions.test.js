/**
 * Tests for what the Photos & videos box asks WordPress's Heartbeat about its videos' web versions,
 * and what an answer changes.
 *
 * License: GPL-2.0-or-later
 */
import { describe, expect, it } from 'vitest';
import { heartbeatAsk, changes } from './web-versions';

describe( 'heartbeatAsk', () => {
	it( 'asks about the videos still being made, and those not known yet', () => {
		expect(
			heartbeatAsk(
				[
					{ id: 4, state: 'waiting' },
					{ id: 5, state: 'ready' },
					{ id: 6, state: 'unknown' },
					{ id: 7, state: 'failed' },
				],
				[]
			)
		).toEqual( { ask: [ 4, 6 ], try_again: [] } );
	} );

	it( 'asks to try failed videos again, and how they stand then', () => {
		expect( heartbeatAsk( [ { id: 7, state: 'failed' } ], [ 7 ] ) ).toEqual(
			{ ask: [ 7 ], try_again: [ 7 ] }
		);
	} );

	it( 'asks nothing once every video is ready, or failed and left', () => {
		expect(
			heartbeatAsk(
				[
					{ id: 5, state: 'ready' },
					{ id: 7, state: 'failed' },
				],
				[]
			)
		).toBeNull();
	} );

	it( 'never asks about a video creel didn’t make a web version of', () => {
		expect( heartbeatAsk( [ { id: 8, state: '' } ], [] ) ).toBeNull();
	} );
} );

describe( 'changes', () => {
	it( 'gives the videos whose state changed, with where a ready one plays from', () => {
		expect(
			changes(
				[
					{ id: 4, state: 'waiting' },
					{ id: 6, state: 'waiting' },
					{ id: 7, state: 'failed' },
				],
				{
					4: {
						state: 'ready',
						url: 'https://example.org/clip.mp4?v=2',
					},
					6: { state: 'waiting' },
					7: { state: 'waiting' },
				}
			)
		).toEqual( [
			{
				id: 4,
				state: 'ready',
				url: 'https://example.org/clip.mp4?v=2',
			},
			{ id: 7, state: 'waiting', url: '' },
		] );
	} );

	it( 'changes nothing without an answer, or for a video it doesn’t mention', () => {
		const videos = [ { id: 4, state: 'waiting' } ];

		expect( changes( videos, undefined ) ).toEqual( [] );
		expect(
			changes( videos, { 9: { state: 'ready', url: 'x' } } )
		).toEqual( [] );
	} );
} );
