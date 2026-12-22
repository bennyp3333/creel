import { describe, expect, it } from 'vitest';
import { isListed, stateText } from './state-text';

describe( 'stateText', () => {
	it( 'says how much of a file is sent, and when the connection is lost', () => {
		const item = { state: 'uploading', size: 200, sent: 50 };

		expect( stateText( item ) ).toBe( 'Uploading: 25%' );
		expect( stateText( { ...item, retrying: true } ) ).toBe(
			'Connection lost. Trying again…'
		);
	} );

	it( 'says a file the catch has already is there, a photo or a video', () => {
		expect(
			stateText( { state: 'skipped', file: { type: 'video/mp4' } } )
		).toBe( 'The catch already has this video.' );
		expect(
			stateText( {
				state: 'done',
				added: { duplicate: true },
				file: { type: 'image/jpeg' },
			} )
		).toBe( 'The catch already has this photo.' );
		expect( stateText( { state: 'done', added: {} } ) ).toBe( 'Added.' );
	} );

	it( 'says why a file was refused or failed', () => {
		expect( stateText( { state: 'refused', message: 'Too big.' } ) ).toBe(
			'Not added: Too big.'
		);
		expect(
			stateText( { state: 'failed', message: 'Server error.' } )
		).toBe( 'Couldn’t upload: Server error.' );
	} );
} );

describe( 'isListed', () => {
	it( 'lists a file until it is in, already there or cancelled', () => {
		for ( const state of [ 'waiting', 'uploading', 'refused', 'failed' ] ) {
			expect( isListed( { state } ) ).toBe( true );
		}
		expect( isListed( { state: 'done', added: { notices: [] } } ) ).toBe(
			false
		);
		expect( isListed( { state: 'skipped' } ) ).toBe( false );
		expect( isListed( { state: 'cancelled' } ) ).toBe( false );
	} );

	it( 'keeps a file that is in listed while the server has something to tell of it', () => {
		expect(
			isListed( {
				state: 'done',
				added: { notices: [ 'Some browsers can’t play this clip.' ] },
			} )
		).toBe( true );
	} );
} );
