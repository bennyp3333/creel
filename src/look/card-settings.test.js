/**
 * License: GPL-2.0-or-later
 */
import { describe, expect, it } from 'vitest';
import { cardSettings } from './card-settings';

describe( 'cardSettings', () => {
	it( 'gives the card style picked, of the classes WordPress keeps', () => {
		expect(
			cardSettings( { className: 'my-own is-style-accent other' } )
				.className
		).toBe( 'is-style-accent' );
		expect(
			cardSettings( { className: 'my-own' } ).className
		).toBeUndefined();
		expect( cardSettings( {} ).className ).toBeUndefined();
	} );

	it( 'gives the colours, border and padding, but not the margin, type or link colour', () => {
		expect(
			cardSettings( {
				backgroundColor: 'contrast',
				textColor: 'base',
				borderColor: 'accent-1',
				fontSize: 'large',
				style: {
					color: { background: '#0b3d2e', text: '#f5f0e6' },
					border: { width: '2px', radius: '4px' },
					spacing: {
						padding: { top: '12px' },
						margin: { top: '20px' },
					},
					typography: { lineHeight: '1.6' },
					elements: { link: { color: { text: '#f6c344' } } },
				},
			} )
		).toEqual( {
			className: undefined,
			backgroundColor: 'contrast',
			textColor: 'base',
			borderColor: 'accent-1',
			style: {
				color: { background: '#0b3d2e', text: '#f5f0e6' },
				border: { width: '2px', radius: '4px' },
				spacing: { padding: { top: '12px' } },
			},
		} );
	} );
} );
