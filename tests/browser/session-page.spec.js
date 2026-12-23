/**
 * A fishing session's page with a long story, as a visitor sees it on WordPress's default block
 * theme (decided in #184). The sample session's story places photos, so its page takes the
 * long-story layout: on a computer, the title, Session details and the story on the left, its
 * Map, Conditions and Catch list (3 across) on the right, Like and the comments under both; below
 * 1024 px, one column in today's order. The page is measured, never compared with screenshots.
 *
 * License: GPL-2.0-or-later
 */
import { test, expect } from './fixtures';
import {
	cardRows,
	cardsOutOfLine,
	fittingColumns,
	loadWholePage,
	onThePage,
	outOfOneColumn,
	spillingSideways,
} from './layout';

/**
 * The blocks in each column on a computer.
 */
const LEFT = [ 'h1.wp-block-post-title', '.wp-block-creel-session-details', '.wp-block-creel-notes' ];
const RIGHT = [ '.wp-block-creel-map', '.wp-block-creel-conditions', '.wp-block-creel-catch-list' ];

/**
 * The page's blocks in today's order, the order they take in one column.
 */
const TODAYS_ORDER = [
	'h1.wp-block-post-title',
	'.wp-block-creel-session-details',
	'.wp-block-creel-notes',
	'.wp-block-creel-map',
	'.wp-block-creel-catch-list',
	'.wp-block-creel-conditions',
	'.wp-block-creel-like',
	'.wp-block-comments',
];

test.describe( 'A session page with a long story', () => {
	test.describe( 'at a computer\'s width', () => {
		test.use( { viewport: { width: 1440, height: 900 } } );

		test( 'sets its title, details and story on the left, and its map, conditions and catches on the right @pc', async ( {
			page,
			journal,
		} ) => {
			await page.goto( journal.session.url );
			await loadWholePage( page );
			const columns = page.locator( '.creel-page-columns' );
			const [ left, right ] = await columns.locator( '> .wp-block-column' ).all();

			await test.step( 'Two even halves, 48 px apart, side by side', async () => {
				const [ one, other ] = [ await left.boundingBox(), await right.boundingBox() ];
				expect( Math.abs( one.width - other.width ) ).toBeLessThanOrEqual( 1 );
				expect( other.x - ( one.x + one.width ) ).toBeCloseTo( 48, 0 );
				expect( one.y ).toBeCloseTo( other.y, 0 );
			} );

			await test.step( 'The title, Session details and the story on the left; Map, Conditions and the Catch list on the right', async () => {
				for ( const block of LEFT ) {
					await expect( left.locator( block ) ).toBeVisible();
				}
				for ( const block of RIGHT ) {
					await expect( right.locator( block ) ).toBeVisible();
				}
			} );

			await test.step( 'Its catches 3 across', async () => {
				const { width, gap, rows } = await cardRows(
					right.locator( '.creel-catch-cards' ),
					'creel-catch-card',
				);
				const across = fittingColumns( width, gap, 3 );
				const card = rows[ 0 ][ 0 ];
				expect( across ).toBe( 3 );
				expect( rows ).toHaveLength( 1 );
				expect( card.right - card.left ).toBeCloseTo( ( width - ( ( across - 1 ) * gap ) ) / across, 0 );
				expect( cardsOutOfLine( rows ) ).toEqual( [] );
			} );

			await test.step( 'Like and the comments under both, at the content width in the middle', async () => {
				const both = await onThePage( columns );
				for ( const under of [ '.wp-block-creel-like', '.wp-block-comments' ] ) {
					const box = await onThePage( page.locator( under ) );
					expect( box.y ).toBeGreaterThan( both.y + both.height );
					expect( box.width ).toBeLessThan( ( both.width / 2 ) + 100 );
					expect( box.x + ( box.width / 2 ) ).toBeCloseTo( both.x + ( both.width / 2 ), 0 );
				}
			} );

			await test.step( 'Nothing spills sideways', async () => {
				expect( await spillingSideways( page ) ).toEqual( [] );
			} );
		} );
	} );

	test( 'folds below 1024 px into today\'s order, at the content width', async ( {
		page,
		journal,
	} ) => {
		// A phone as it is, a PC's window narrowed.
		await page.setViewportSize( { ...page.viewportSize(), width: Math.min( page.viewportSize().width, 1000 ) } );
		await page.goto( journal.session.url );
		await loadWholePage( page );

		// The like button's width is the content width, as every block's is.
		expect( await outOfOneColumn( page, TODAYS_ORDER, '.wp-block-creel-like' ) ).toEqual( [] );
		expect( await spillingSideways( page ) ).toEqual( [] );
	} );
} );
