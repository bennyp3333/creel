/**
 * Gear cards as a visitor sees them, on WordPress's default block theme: the sample page's two
 * cards each hold the combo, with its parts, the bait and the tackle, the first in the content
 * column and the second wide. On a phone, in each card style, nothing spills sideways, two tiles
 * fit to a row, the combo spans the row, each photo or icon is a square on top of its tile, the
 * tackle's note is cut to two lines, and the disclosure sits under the tiles. Each shop link is a
 * chip in the card style, inside its tile, the words of one with a long shop name wrapping inside
 * it. On a PC, a combo is two tiles wide in the content column and half the row in a wide block.
 *
 * A card style is the class WordPress prints on each tile for a style picked on the block: it's
 * put on the page in the browser, so the page stays as it is for other tests.
 *
 * License: GPL-2.0-or-later
 */
import { test, expect } from './fixtures';
import { controlsOutOfStyle, loadWholePage, spillingSideways } from './layout';

const CARD_STYLES = [ 'tint', 'outline', 'accent' ];

/**
 * Puts every Gear card's tiles in a card style, as WordPress prints a style picked on each block.
 *
 * @param {string} style The card style: tint, outline or accent.
 */
function putInCardStyle( style ) {
	for ( const tile of document.querySelectorAll( '.creel-gear-tile' ) ) {
		tile.classList.remove( 'is-style-tint', 'is-style-outline', 'is-style-accent' );
		tile.classList.add( `is-style-${ style }` );
	}
}

/**
 * Where each Gear card on the page draws its tiles, rounded to the pixel.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @return {Promise<Array<Object>>} Each card's tile list (its width and gap), its tiles in order
 *                                  (each one's box, its picture's, its kind and, if it has one,
 *                                  its note's height and line height) and its disclosure's top.
 */
function cards( page ) {
	return page.evaluate( () => {
		const box = ( element ) => {
			const { left, top, width, height, bottom } = element.getBoundingClientRect();
			return Object.fromEntries(
				Object.entries( { left, top, width, height, bottom } ).map( ( [ side, value ] ) => [ side, Math.round( value ) ] ),
			);
		};
		return [ ...document.querySelectorAll( '.wp-block-creel-gear-card' ) ].map( ( card ) => {
			const list = card.querySelector( '.creel-gear-tiles' );
			return {
				list: { ...box( list ), gap: Math.round( parseFloat( window.getComputedStyle( list ).columnGap ) ) },
				tiles: [ ...list.children ].map( ( tile ) => {
					const note = tile.querySelector( ':scope > .creel-gear-about > .creel-gear-note' );
					const text = note && window.getComputedStyle( note.querySelector( 'p' ) );
					return {
						...box( tile ),
						combo: tile.classList.contains( 'creel-gear-combo-tile' ),
						picture: box( tile.querySelector( ':scope > .creel-gear-picture' ) ),
						note: note && {
							height: note.getBoundingClientRect().height,
							// A line height of "normal" is about 1.2 times the text.
							lineHeight: parseFloat( text.lineHeight ) || ( 1.2 * parseFloat( text.fontSize ) ),
						},
					};
				} ),
				disclosure: box( card.querySelector( '.creel-gear-disclosure' ) ),
			};
		} );
	} );
}

/**
 * The shop chips in the Gear cards' tiles, as they're drawn: what each says, whether it stays
 * inside its tile, and on how many lines its words are.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @return {Promise<Array<{name: string, inside: boolean, lines: number}>>} Each chip, in order.
 */
function shopChips( page ) {
	return page.evaluate( () =>
		[ ...document.querySelectorAll( '.creel-gear-tile .creel-chip' ) ]
			.filter( ( chip ) => chip.checkVisibility() )
			.map( ( chip ) => {
				const tile = chip.closest( '.creel-gear-tile' ).getBoundingClientRect();
				const box = chip.getBoundingClientRect();
				const words = chip.querySelector( ':scope > span' );
				return {
					name: words.textContent.trim().replace( /\s+/g, ' ' ),
					inside: box.left >= tile.left - 0.5 && box.right <= tile.right + 0.5,
					lines: Math.round( words.getBoundingClientRect().height / parseFloat( window.getComputedStyle( words ).lineHeight ) ),
				};
			} ),
	);
}

test.describe( 'Gear cards', () => {
	test( 'fit two tiles to a row with the combo across it, their shop chips in the card style and inside them, spilling nothing sideways in any card style @phone', async ( {
		page,
		journal,
	} ) => {
		await page.goto( journal.gearCards.url );
		await loadWholePage( page );
		await expect( page.locator( '.creel-gear-tile' ) ).toHaveCount( 6 );
		// The bait's shop, under a long name, in its tile half the row wide.
		const longName = 'Sample Tackle and Bait Emporium of the North Shore';
		await page.locator( '.creel-gear-tile:not(.creel-gear-combo-tile) .creel-chip > span' ).evaluateAll( ( names, name ) => {
			for ( const words of names ) {
				words.firstChild.textContent = `${ name } `;
			}
		}, longName );

		for ( const cardStyle of CARD_STYLES ) {
			await test.step( cardStyle, async () => {
				await page.evaluate( putInCardStyle, cardStyle );
				expect( await spillingSideways( page, 'main' ) ).toEqual( [] );

				for ( const tile of await page.locator( '.creel-gear-tile' ).filter( { has: page.locator( '.creel-chip' ) } ).all() ) {
					expect( await controlsOutOfStyle( tile, '.creel-chip', '.creel-chip', cardStyle ), 'shop chips' ).toEqual( [] );
				}
				const chips = await shopChips( page );
				expect( chips.filter( ( chip ) => ! chip.inside ), 'Each chip should stay inside its tile.' ).toEqual( [] );
				const longNamed = chips.filter( ( chip ) => chip.name.startsWith( longName ) );
				expect( longNamed, 'Each card\'s bait should have its chip.' ).toHaveLength( 2 );
				for ( const chip of longNamed ) {
					expect( chip.lines, 'Its words should wrap inside it.' ).toBeGreaterThan( 1 );
				}

				for ( const { list, tiles, disclosure } of await cards( page ) ) {
					const [ combo, bait, tackle ] = tiles;
					expect( combo.combo ).toBe( true );
					expect( combo.width, 'The combo should span the row.' ).toBe( list.width );
					expect( bait.top, 'The bait and tackle should share a row.' ).toBe( tackle.top );
					expect( bait.top ).toBeGreaterThanOrEqual( combo.bottom );
					for ( const tile of [ bait, tackle ] ) {
						expect( Math.abs( tile.width - ( ( list.width - list.gap ) / 2 ) ), 'Two tiles should fit to a row.' ).toBeLessThanOrEqual( 1 );
						expect( Math.abs( tile.picture.width - tile.picture.height ), 'Its photo or icon should be square.' ).toBeLessThanOrEqual( 1 );
						// Inside the Outline style's hairline.
						expect( tile.picture.top - tile.top, 'Its photo or icon should top it.' ).toBeLessThanOrEqual( 1 );
					}
					expect( tackle.note.height, 'The note should be cut to two lines.' ).toBeLessThanOrEqual( ( 2 * tackle.note.lineHeight ) + 1 );
					expect( disclosure.top, 'The disclosure should sit under the tiles.' ).toBeGreaterThanOrEqual( Math.max( ...tiles.map( ( tile ) => tile.bottom ) ) );
				}
			} );
		}
	} );

	test( 'make a combo two tiles wide in the content column and half the row in a wide block @pc', async ( {
		page,
		journal,
	} ) => {
		await page.goto( journal.gearCards.url );
		await loadWholePage( page );
		const [ column, wide ] = await cards( page );

		const [ combo, bait, tackle ] = column.tiles;
		expect( Math.abs( combo.width - ( ( 2 * bait.width ) + column.list.gap ) ), 'The combo should be two tiles wide.' ).toBeLessThanOrEqual( 1 );
		expect( bait.top, 'The bait should fill the combo\'s row.' ).toBe( combo.top );
		expect( tackle.top ).toBeGreaterThanOrEqual( combo.bottom );

		expect( wide.list.width ).toBeGreaterThan( column.list.width );
		expect( Math.abs( wide.tiles[ 0 ].width - ( ( wide.list.width - wide.list.gap ) / 2 ) ), 'The combo should be half the row.' ).toBeLessThanOrEqual( 1 );
		expect( await spillingSideways( page, 'main' ) ).toEqual( [] );
	} );
} );
