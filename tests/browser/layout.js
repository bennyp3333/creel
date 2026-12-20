/**
 * Layout checks that measure the page in the browser, rather than compare screenshots.
 *
 * License: GPL-2.0-or-later
 */

/**
 * Loads everything a visitor would see by scrolling through the page: lazy images load now.
 *
 * @param {import('@playwright/test').Page} page The page.
 */
export async function loadWholePage( page ) {
	await page.evaluate( () =>
		document
			.querySelectorAll( 'img[loading="lazy"]' )
			.forEach( ( image ) => ( image.loading = 'eager' ) ),
	);
	await page.waitForFunction( () =>
		[ ...document.images ].every( ( image ) => image.complete ),
	);
}

/**
 * What spills sideways out of the window, such as "img.wp-image-12: 40 px past the right edge",
 * or "the page: it scrolls sideways". What a box clips, such as a map's base map beyond its edges, is
 * left out, as only the box shows. An empty list means nothing spills.
 *
 * @param {import('@playwright/test').Page} page     The page.
 * @param {string}                          [within] A selector for the part of the page to look
 *                                                   in, such as an app among WordPress's admin;
 *                                                   the whole body if left out.
 * @return {Promise<string[]>} What spills, and by how much.
 */
export function spillingSideways( page, within = 'body' ) {
	return page.evaluate( ( root ) => {
		const width = document.documentElement.clientWidth;
		const spills = [];
		const selectorOf = ( element ) =>
			element.tagName.toLowerCase() +
			( element.id ? `#${ element.id }` : '' ) +
			[ ...element.classList ].map( ( value ) => `.${ value }` ).join( '' );

		const checkChildren = ( element ) => {
			for ( const child of element.children ) {
				const style = window.getComputedStyle( child );
				if ( style.display === 'none' ) {
					continue;
				}
				// A box of a pixel or none is hidden, as screen reader text is.
				const box = child.getBoundingClientRect();
				if ( box.width > 1 && box.left < -0.5 ) {
					spills.push(
						`${ selectorOf( child ) }: ${ Math.round(
							-box.left,
						) } px past the left edge`,
					);
				}
				if ( box.width > 1 && box.right > width + 0.5 ) {
					spills.push(
						`${ selectorOf( child ) }: ${ Math.round(
							box.right - width,
						) } px past the right edge`,
					);
				}
				if ( style.overflowX === 'visible' ) {
					checkChildren( child );
				}
			}
		};
		checkChildren( document.querySelector( root ) );

		const pageWidth = document.documentElement.scrollWidth;
		if ( pageWidth > width ) {
			spills.push(
				`the page: it scrolls sideways, ${ pageWidth } px wide in a ${ width } px window`,
			);
		}
		return spills;
	}, within );
}

/**
 * How wide a card in a Catch list or Session list may be at the least, in pixels, but for the two
 * columns every list keeps.
 */
const NARROWEST_CARD = 150;

/**
 * How many columns a list of cards should show: as many as fit at the narrowest, up to the number
 * set, and never fewer than two.
 *
 * @param {number} width How wide the list is.
 * @param {number} gap   The gap between its columns.
 * @param {number} set   The number of columns it's set to.
 * @return {number} How many columns.
 */
export function fittingColumns( width, gap, set ) {
	return Math.max(
		2,
		Math.min( set, Math.floor( ( width + gap ) / ( NARROWEST_CARD + gap ) ) ),
	);
}

/**
 * A list of cards as it's laid out: its width, its gap, and its cards in rows, each card's box
 * with the boxes of its text over the photo: its top corners, and each line of its foot.
 *
 * @param {import('@playwright/test').Locator} list The list.
 * @param {string}                             card The cards' class, such as creel-catch-card.
 * @return {Promise<{width: number, gap: number, rows: Object[][]}>} The layout.
 */
export async function cardRows( list, card ) {
	const { width, gap, cards } = await list.evaluate( ( element, name ) => {
		const box = ( part ) => {
			const { top, bottom, left, right } = part.getBoundingClientRect();
			return { top, bottom, left, right };
		};
		return {
			width: element.getBoundingClientRect().width,
			gap: parseFloat( window.getComputedStyle( element ).columnGap ),
			cards: [ ...element.children ].map( ( item ) => ( {
				...box( item ),
				corner: box( item.querySelector( `.${ name }-top` ) ),
				lines: [ ...item.querySelectorAll( `.${ name }-foot > *` ) ].map(
					box,
				),
			} ) ),
		};
	}, card );

	const rows = [];
	for ( const item of cards ) {
		const row = rows.find(
			( [ first ] ) => Math.abs( first.top - item.top ) < 1,
		);
		if ( row ) {
			row.push( item );
		} else {
			rows.push( [ item ] );
		}
	}

	return { width, gap, rows };
}

/**
 * What's out of line in rows of cards: a card whose foot isn't level with its row's first, whose
 * text pokes off it, or whose foot runs over its top corners. An empty list means nothing.
 *
 * @param {Object[][]} rows The cards, in rows (see cardRows()).
 * @return {string[]} What's out of line, such as "row 2, card 3: its text pokes off it".
 */
export function cardsOutOfLine( rows ) {
	const found = [];
	for ( const [ number, row ] of rows.entries() ) {
		for ( const [ place, card ] of row.entries() ) {
			const where = `row ${ number + 1 }, card ${ place + 1 }`;
			if ( Math.abs( card.bottom - row[ 0 ].bottom ) >= 1 ) {
				found.push( `${ where }: its foot isn't level with the row's` );
			}
			const off = [ card.corner, ...card.lines ].some(
				( text ) =>
					text.top < card.top - 1 ||
					text.bottom > card.bottom + 1 ||
					text.left < card.left - 1 ||
					text.right > card.right + 1,
			);
			if ( off ) {
				found.push( `${ where }: its text pokes off it` );
			}
			if ( card.lines.length && card.lines[ 0 ].top < card.corner.bottom - 1 ) {
				found.push( `${ where }: its foot runs over its top corners` );
			}
		}
	}
	return found;
}

/**
 * Whether one box sits to the left of another, level with it.
 *
 * @param {{x: number, y: number, width: number, height: number}} left  The box on the left.
 * @param {{x: number, y: number, width: number, height: number}} right The box on the right.
 * @return {boolean} Whether it does.
 */
export function isBeside( left, right ) {
	return (
		left.x + left.width <= right.x &&
		left.y < right.y + right.height &&
		right.y < left.y + left.height
	);
}

/**
 * The colours of a ribbon in Colour (Icons::COLOUR_RIBBON) and of Colour's lines
 * (Icons::COLOUR_INK), as the browser gives them.
 */
export const COLOUR_RIBBON = 'rgb(30, 99, 196)';
export const COLOUR_INK = 'rgb(38, 50, 56)';

/**
 * The ribbon an icon hangs on in a box (Icons::ribbon()), as it's drawn: the box's edges and the
 * ribbon's, the edges of what it keeps clear of, and the colours of its shape and its icon's lines;
 * with the colours the page's look offers there, as the browser works them out: the icon colour,
 * the page's colour and the accent colour.
 *
 * @param {import('@playwright/test').Locator} box     The box it hangs from, such as a card.
 * @param {string}                             clearOf A selector for what it keeps clear of in the
 *                                                     box, such as the date.
 * @return {Promise<Object>} The edges, and the colours as rgb().
 */
export function ribbonIn( box, clearOf ) {
	return box.evaluate( ( element, selector ) => {
		const ribbon = element.querySelector( '.creel-ribbon' );
		const edges = ( part ) => {
			const { top, bottom, left, right } = part.getBoundingClientRect();
			return { top, bottom, left, right };
		};
		const colourOf = ( value ) => {
			const probe = document.createElement( 'span' );
			probe.style.color = value;
			element.append( probe );
			const colour = window.getComputedStyle( probe ).color;
			probe.remove();
			return colour;
		};
		return {
			box: edges( element ),
			ribbon: edges( ribbon ),
			clearOf: edges( element.querySelector( selector ) ),
			shape: window.getComputedStyle( ribbon.querySelector( '.creel-ribbon-shape' ) ).backgroundColor,
			lines: window.getComputedStyle( ribbon.querySelector( '.creel-icon' ) ).stroke,
			look: {
				icon: colourOf( 'var(--creel-icon-colour)' ),
				page: colourOf( 'var(--creel-on-accent, canvas)' ),
				accent: colourOf( 'var(--creel-accent, currentcolor)' ),
			},
		};
	}, clearOf );
}
