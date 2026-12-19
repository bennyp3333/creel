/**
 * Tests for the Affiliate link tick's default.
 *
 * License: GPL-2.0-or-later
 */
import { describe, expect, it } from 'vitest';

import { affiliateDefault, lastTickedByShop } from './affiliate';

const none = new Map();

describe( 'the Affiliate link tick, as an address is typed', () => {
	it( 'is ticked for an Amazon address with an affiliate tag', () => {
		expect(
			affiliateDefault(
				{
					address:
						'https://www.amazon.com/dp/B0FAKE0001?tag=creel-20&th=1',
					shop: 'Amazon',
				},
				none
			)
		).toBe( true );
		expect(
			affiliateDefault(
				{
					address:
						'https://www.amazon.co.uk/gp/product/B0FAKE0002/?th=1&tag=creel-21',
					shop: '',
				},
				none
			)
		).toBe( true );
	} );

	it( "is ticked for Amazon's short links, typed with or without https://", () => {
		for ( const address of [
			'https://amzn.to/3FakeRod',
			'amzn.to/3FakeRod',
			'HTTPS://AMZN.TO/3FakeRod',
			'https://amzn.eu/d/fakeReel',
		] ) {
			expect( affiliateDefault( { address, shop: '' }, none ) ).toBe(
				true
			);
		}
	} );

	it( 'is left unticked for other addresses', () => {
		for ( const address of [
			'https://www.amazon.com/dp/B0FAKE0001',
			'https://www.basspro.com/p/tidecaster-rod',
			'https://www.tackleshack.example/?stag=1',
			'https://notamzn.top/rod',
			'https://shop.example/amzn.to-review',
			'',
		] ) {
			expect( affiliateDefault( { address, shop: '' }, none ) ).toBe(
				false
			);
		}
	} );

	it( "follows the angler's last link to the same shop, whatever its case and spacing", () => {
		const lastTicked = lastTickedByShop( [
			{ shop: 'Bass Pro Shops', affiliate: true },
			{ shop: 'Tackle Shack', affiliate: false },
		] );

		expect(
			affiliateDefault(
				{
					address: 'https://www.basspro.com/p/reel',
					shop: ' bass  pro shops ',
				},
				lastTicked
			)
		).toBe( true );
		expect(
			affiliateDefault(
				{
					address: 'https://www.tackleshack.example/reel',
					shop: 'Tackle Shack',
				},
				lastTicked
			)
		).toBe( false );
		expect(
			affiliateDefault(
				{
					address: 'https://www.newshop.example/reel',
					shop: 'New Shop',
				},
				lastTicked
			)
		).toBe( false );
	} );

	it( 'takes the later of two links to the same shop as the last', () => {
		const lastTicked = lastTickedByShop( [
			{ shop: 'Bass Pro Shops', affiliate: true },
			{ shop: 'bass pro shops', affiliate: false },
		] );

		expect(
			affiliateDefault(
				{
					address: 'https://www.basspro.com/p/reel',
					shop: 'Bass Pro Shops',
				},
				lastTicked
			)
		).toBe( false );
	} );

	it( 'keeps a saved link ticked as it was, ticking it only for an Amazon affiliate address', () => {
		const lastTicked = lastTickedByShop( [
			{ shop: 'Bass Pro Shops', affiliate: false },
		] );
		const saved = ( address, tick ) =>
			affiliateDefault(
				{ address, shop: 'Bass Pro Shops', saved: tick },
				lastTicked
			);

		expect( saved( 'https://www.basspro.com/p/rod-2', true ) ).toBe( true );
		expect( saved( 'https://www.basspro.com/p/rod-2', false ) ).toBe(
			false
		);
		expect( saved( 'https://amzn.to/3FakeRod', false ) ).toBe( true );
	} );
} );
