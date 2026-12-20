/**
 * A species' page: Species details' figures, Caught and Personal best, side by side in a small
 * card. On a PC each icon sits beside its label and value; on a phone it shrinks to sit beside
 * the label, so no value wraps. Above them, the species' photo is never wider than the block. The
 * sample journal's Smallmouth Bass page, whose personal best is the full catch, and whose photo is
 * wider than the page's content.
 *
 * License: GPL-2.0-or-later
 */
import { test, expect } from './fixtures';
import { isBeside, loadWholePage, spillingSideways } from './layout';

/**
 * Each figure's icon, label and value, as boxes, and whether the value keeps to one line.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @return {Promise<Array<{icon: DOMRect, label: DOMRect, value: DOMRect, oneLine: boolean}>>} The figures, in order.
 */
function figures( page ) {
	return page
		.locator( '.wp-block-creel-species-details .creel-species-figures dl > div' )
		.evaluateAll( ( found ) =>
			found.map( ( figure ) => {
				const box = ( element ) => element.getBoundingClientRect().toJSON();
				const value = figure.querySelector( 'dd' );

				return {
					icon: box( figure.querySelector( 'dt .creel-icon' ) ),
					label: box( figure.querySelector( 'dt span' ) ),
					value: box( value ),
					oneLine:
						value.getBoundingClientRect().height <
						1.5 * parseFloat( window.getComputedStyle( value ).lineHeight ),
				};
			} ),
		);
}

test.describe( "A species' page", () => {
	test( 'on a PC, each figure has its icon beside its label and value, side by side @pc', async ( {
		page,
		journal,
	} ) => {
		await page.goto( journal.speciesPage.url );
		await expect(
			page.locator( '.wp-block-creel-species-details dt' ),
		).toHaveText( [ 'Caught', 'Personal best' ] );
		const [ caught, best ] = await figures( page );

		expect( isBeside( caught.label, best.label ), 'The figures sit side by side.' ).toBe( true );
		for ( const figure of [ caught, best ] ) {
			expect( isBeside( figure.icon, figure.label ) ).toBe( true );
			expect( isBeside( figure.icon, figure.value ) ).toBe( true );
			expect( figure.oneLine, 'The value keeps to one line.' ).toBe( true );
		}
	} );

	test( 'on a phone, each icon shrinks to sit beside its label, and no value wraps @phone', async ( {
		page,
		journal,
	} ) => {
		await page.goto( journal.speciesPage.url );
		const [ caught, best ] = await figures( page );

		expect( isBeside( caught.label, best.label ), 'The figures still sit side by side.' ).toBe( true );
		for ( const figure of [ caught, best ] ) {
			expect( isBeside( figure.icon, figure.label ) ).toBe( true );
			expect( figure.icon.bottom, 'The icon sits above the value.' ).toBeLessThanOrEqual( figure.value.top + 0.5 );
			expect( figure.icon.width, 'The icon shrinks.' ).toBeLessThan( 20 );
			expect( figure.oneLine, 'The value keeps to one line.' ).toBe( true );
		}
		expect( await spillingSideways( page ) ).toEqual( [] );
	} );

	test( "the species' photo, wider than the page's content, shrinks to its block's width and keeps its shape", async ( {
		page,
		journal,
	} ) => {
		await page.goto( journal.speciesPage.url );
		await loadWholePage( page );
		const block = await page.locator( '.wp-block-creel-species-details' ).boundingBox();
		const photo = await page.locator( '.wp-block-creel-species-details .creel-species-photo img' ).boundingBox();

		expect( photo.x, 'The photo starts inside its block.' ).toBeGreaterThanOrEqual( block.x - 0.5 );
		expect( photo.x + photo.width, 'The photo ends inside its block.' ).toBeLessThanOrEqual( block.x + block.width + 0.5 );
		expect( photo.width, "The photo fills its block's width." ).toBeGreaterThanOrEqual( block.width - 1 );
		expect( photo.width / photo.height, 'The photo keeps its shape.' ).toBeCloseTo( 1600 / 1000, 1 );
		expect( await spillingSideways( page ) ).toEqual( [] );
	} );
} );
