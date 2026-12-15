/**
 * The Catch list block on a fishing session's page, which lists the session's catches as Photo
 * cards, at a PC's size and a phone's. catch-list-editor.spec.js has the block in the editor.
 *
 * License: GPL-2.0-or-later
 */
import { test, expect } from './fixtures';
import { loadWholePage, spillingSideways } from './layout';

test.describe( 'A session page’s Catch list', () => {
	test.beforeEach( async ( { page, journal } ) => {
		await page.goto( journal.session.url );
	} );

	test( 'shows its catches as photo cards, in the order caught', async ( {
		page,
		journal,
	} ) => {
		const cards = page
			.getByRole( 'main' )
			.locator( '.wp-block-creel-catch-list' )
			.getByRole( 'listitem' );

		await expect( cards ).toHaveCount( 2 );
		await expect(
			cards
				.nth( 0 )
				.getByRole( 'link', { name: journal.catches.full.title } ),
		).toBeVisible();
		await expect(
			cards
				.nth( 1 )
				.getByRole( 'link', { name: journal.catches.other.title } ),
		).toBeVisible();

		const cover = cards.nth( 0 ).locator( '.creel-catch-card-cover' );
		await cover.scrollIntoViewIfNeeded();
		await expect
			.poll( () =>
				cover.locator( 'img' ).evaluate( ( image ) => image.naturalWidth ),
			)
			.toBeGreaterThan( 0 );
		// Cropped to the card's shape, 3:4 by default.
		const { width, height } = await cover.boundingBox();
		expect( width / height ).toBeCloseTo( 3 / 4, 2 );
	} );

	test( 'spills nothing sideways', async ( { page } ) => {
		await loadWholePage( page );
		expect( await spillingSideways( page ) ).toEqual( [] );
	} );
} );
