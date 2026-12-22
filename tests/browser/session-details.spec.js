/**
 * Session details on a fishing session's page, at a PC's size and a phone's: a card of tiles like
 * Catch facts', Date and Time then Location and Catches, each band's tiles sharing its width and
 * no label wrapping, in each card style, with nothing spilling sideways. With no header to fill,
 * Accent turns each label the theme's accent colour.
 *
 * A card style is the class WordPress prints for a style picked on the block, put on the page in
 * the browser, so the session layout, which other tests look at, stays as it is.
 *
 * License: GPL-2.0-or-later
 */
import { test, expect } from './fixtures';
import {
	CARD_STYLES,
	factTileRows,
	pickCardStyle,
	spillingSideways,
	tilesOutOfShape,
} from './layout';

/*
 * The sample session's facts: its date and times, then its location and its two catches. Two
 * bands of two sit the same way under 30rem, as on a phone.
 */
const ROWS = [
	[ 'Date', 'Time' ],
	[ 'Location', 'Catches' ],
];

/**
 * The colours of Session details' labels, and the accent colour and the card's text colour as the
 * browser works them out, as rgb().
 *
 * @param {import('@playwright/test').Locator} card The card.
 * @return {Promise<{labels: string[], accent: string, text: string}>} The colours.
 */
function labelColours( card ) {
	return card.evaluate( ( element ) => {
		const probe = document.createElement( 'span' );
		probe.style.color = 'var(--creel-accent, currentcolor)';
		element.append( probe );
		const accent = window.getComputedStyle( probe ).color;
		probe.remove();
		return {
			labels: [ ...element.querySelectorAll( '.creel-fact > dt > span' ) ].map(
				( label ) => window.getComputedStyle( label ).color,
			),
			accent,
			text: window.getComputedStyle( element ).color,
		};
	} );
}

test.describe( 'A session page’s Session details', () => {
	test.beforeEach( async ( { page, journal } ) => {
		await page.goto( journal.session.url );
	} );

	test( 'is a card of tiles in two bands in every card style, its labels in the accent colour in Accent', async ( {
		page,
	} ) => {
		const card = page.locator( '.wp-block-creel-session-details' );
		await expect( card.locator( '.creel-fact' ) ).toHaveCount( 4 );
		await expect( card.locator( '.creel-fact' ).last() ).toContainText( '2' );

		for ( const style of CARD_STYLES ) {
			await pickCardStyle( card, style );
			const tiles = await factTileRows( card );
			expect( tiles.rows.map( ( row ) => row.map( ( tile ) => tile.label ) ), style ).toEqual( ROWS );
			expect( tilesOutOfShape( tiles ), style ).toEqual( [] );
			expect( await spillingSideways( page, 'main' ), style ).toEqual( [] );

			const { labels, accent, text } = await labelColours( card );
			expect( accent, 'The theme should have an accent colour.' ).not.toBe( text );
			// Whether each label is in the accent colour: in Accent alone.
			expect( labels.map( ( label ) => label === accent ), style ).toEqual( labels.map( () => style === 'accent' ) );
		}
	} );
} );
