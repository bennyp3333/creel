/**
 * Checks that measure the page in the browser, its layout and its look's colours, rather than
 * compare screenshots.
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
 * Waits for two frames, by when a script that watches sizes, such as the one holding columns, has
 * worked out what it shows again.
 *
 * @param {import('@playwright/test').Page} page The page.
 */
export function twoFrames( page ) {
	return page.evaluate(
		() => new Promise( ( done ) => window.requestAnimationFrame( () => window.requestAnimationFrame( done ) ) ),
	);
}

/**
 * Where a part of the page is on it, scrolled or not.
 *
 * @param {import('@playwright/test').Locator} part The part.
 * @return {Promise<{x: number, y: number, width: number, height: number}>} Its box, from the page's top.
 */
export function onThePage( part ) {
	return part.evaluate( ( element ) => {
		const box = element.getBoundingClientRect();
		return { x: box.x, y: box.y + window.scrollY, width: box.width, height: box.height };
	} );
}

/**
 * What's wrong with the shorter of two columns staying in view, a page layout's (Page_Columns) or
 * the Stats block's: scrolled until the longer column's foot is just under the window's, the
 * shorter holds 24px below the window's top, or below what covers it there, such as a site header
 * set to Sticky; or, too tall to fit the window below that, its foot 24px above the window's. The
 * longer goes up with the page. Scrolled on, the shorter goes with the page once the columns' foot
 * reaches its own.
 *
 * @param {import('@playwright/test').Page}    page       The page, scrolled to its top.
 * @param {import('@playwright/test').Locator} columns    Both columns' block.
 * @param {import('@playwright/test').Locator} shorter    The column that should hold.
 * @param {import('@playwright/test').Locator} longer     The column that should scroll.
 * @param {import('@playwright/test').Locator} [covering] What stays at the window's top as the page scrolls, if anything.
 * @return {Promise<string[]>} What's wrong; none when the shorter holds as it should.
 */
export async function shorterOutOfHold( page, columns, shorter, longer, covering ) {
	const [ short, long ] = [ await onThePage( shorter ), await onThePage( longer ) ];
	if ( long.height - short.height < 200 ) {
		return [ `the columns are ${ Math.round( short.height ) } and ${ Math.round( long.height ) }px tall: too close to tell` ];
	}
	const view = page.viewportSize().height;
	const longerFoot = long.y + long.height;
	const wrong = [];

	const scrolled = longerFoot - view - 20;
	await page.evaluate( ( top ) => window.scrollTo( 0, top ), scrolled );
	const [ held, gone ] = [ await shorter.boundingBox(), await longer.boundingBox() ];
	let covered = 0;
	if ( covering ) {
		const cover = await covering.boundingBox();
		covered = cover.y + cover.height;
		if ( cover.y < -0.5 || covered < 1 ) {
			wrong.push( `what covers the window's top is ${ Math.round( cover.y ) }px from it, scrolled away` );
		}
	}
	const heldFoot = Math.min( covered + 24 + held.height, view - 24 );
	if ( short.y + short.height - scrolled >= heldFoot ) {
		wrong.push( `the longer column is ${ Math.round( long.height ) }px tall: too short for the window to tell, as the shorter needn't hold` );
	} else if ( Math.abs( held.y + held.height - heldFoot ) >= 1 ) {
		wrong.push( `the shorter's foot is ${ Math.round( held.y + held.height ) }px from the window's top, not ${ Math.round( heldFoot ) }px` );
	}
	if ( Math.abs( gone.y - ( long.y - scrolled ) ) >= 1 ) {
		wrong.push( 'the longer didn\'t go up with the page' );
	}

	// Scrolled on past where the longer's foot passes the shorter's, as far as the page goes.
	await page.evaluate( ( top ) => window.scrollTo( 0, top ), longerFoot - heldFoot + 50 );
	const [ after, end ] = [ await shorter.boundingBox(), await columns.boundingBox() ];
	const foot = Math.min( heldFoot, end.y + end.height );
	if ( Math.abs( after.y + after.height - foot ) >= 1 ) {
		wrong.push( `scrolled on, the shorter's foot is ${ Math.round( after.y + after.height ) }px from the window's top, not ${ Math.round( foot ) }px, held or at the columns' foot` );
	}
	await page.evaluate( () => window.scrollTo( 0, 0 ) );

	return wrong;
}

/**
 * What's out of one column, of a page's blocks in the order they should take there: each block
 * should be under the one before it, starting where one block does and as wide as it, such as
 * ".wp-block-creel-map: not under .wp-block-creel-notes". An empty list means they're in order,
 * in one column.
 *
 * @param {import('@playwright/test').Page} page        The page.
 * @param {string[]}                        blocks      Selectors for the blocks, in order.
 * @param {string}                          alignedWith A selector for the block whose start and
 *                                                      width every block's should be, such as
 *                                                      Like's.
 * @return {Promise<string[]>} What's out of the column.
 */
export async function outOfOneColumn( page, blocks, alignedWith ) {
	const boxes = [];
	for ( const block of blocks ) {
		boxes.push( await onThePage( page.locator( block ).first() ) );
	}
	const column = await onThePage( page.locator( alignedWith ).first() );

	const found = [];
	for ( const [ index, box ] of boxes.entries() ) {
		const above = boxes[ index - 1 ];
		if ( above && box.y < above.y + above.height ) {
			found.push( `${ blocks[ index ] }: not under ${ blocks[ index - 1 ] }` );
		}
		if ( Math.abs( box.x - column.x ) >= 0.5 ) {
			found.push( `${ blocks[ index ] }: starts ${ Math.round( box.x - column.x ) } px from where ${ alignedWith } does` );
		}
		if ( Math.abs( box.width - column.width ) >= 0.5 ) {
			found.push( `${ blocks[ index ] }: ${ Math.round( box.width - column.width ) } px wider than ${ alignedWith }` );
		}
	}
	return found;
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
 * Boxes as they're laid out in rows: each row the boxes level with its first, in order.
 *
 * @param {Array<{top: number}>} boxes The boxes, each with its top edge.
 * @return {Array<Array<Object>>} The boxes, in rows.
 */
function inRows( boxes ) {
	const rows = [];
	for ( const box of boxes ) {
		const row = rows.find( ( [ first ] ) => Math.abs( first.top - box.top ) < 1 );
		if ( row ) {
			row.push( box );
		} else {
			rows.push( [ box ] );
		}
	}
	return rows;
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

	return { width, gap, rows: inRows( cards ) };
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
 * A big photo's strip as it's laid out, a catch's or a story gallery's: its big photo's left and
 * right edges (the column's), its first square's size, and the squares it shows in rows, each its
 * box.
 *
 * @param {import('@playwright/test').Locator} strip The strip (.creel-media-strip).
 * @return {Promise<{left: number, right: number, size: number, rows: Object[][]}>} The layout.
 */
export async function stripRows( strip ) {
	const { left, right, squares } = await strip.evaluate( ( element ) => {
		const box = ( part ) => {
			const { top, bottom, left: start, right: end } = part.getBoundingClientRect();
			return { top, bottom, left: start, right: end };
		};
		return {
			...box( element.closest( '.creel-media' ) ),
			squares: [ ...element.querySelectorAll( 'button' ) ]
				.filter( ( button ) => button.getClientRects().length > 0 )
				.map( box ),
		};
	} );

	return {
		left,
		right,
		size: squares.length ? squares[ 0 ].right - squares[ 0 ].left : 0,
		rows: inRows( squares ),
	};
}

/**
 * What's out of line in the strip's rows: more than 3 rows; a row, bar the last, not as many
 * squares across as it should hold; a square that isn't square, or not the first's size; a row
 * that doesn't start at the column's left edge, or, full, end at its right edge; or squares that
 * take less than nine-tenths of a full row, the rest its gaps. An empty list means nothing.
 *
 * @param {{left: number, right: number, size: number, rows: Object[][]}} layout The strip (see stripRows()).
 * @param {number}                                                        across How many squares a row holds.
 * @return {string[]} What's out of line, such as "row 1: it ends 20 px short of the column's right edge".
 */
export function squaresOutOfLine( { left, right, size, rows }, across ) {
	const found = [];
	if ( rows.length > 3 ) {
		found.push( `it has ${ rows.length } rows, not 3 at most` );
	}
	for ( const [ number, row ] of rows.entries() ) {
		const where = `row ${ number + 1 }`;
		if ( row.length > across || ( row.length < across && number < rows.length - 1 ) ) {
			found.push( `${ where }: it has ${ row.length } squares, not ${ across }` );
		}
		for ( const [ place, square ] of row.entries() ) {
			const width = square.right - square.left;
			if ( Math.abs( width - ( square.bottom - square.top ) ) >= 1 ) {
				found.push( `${ where }, square ${ place + 1 }: it isn't square` );
			}
			if ( Math.abs( width - size ) >= 1 ) {
				found.push( `${ where }, square ${ place + 1 }: it's ${ Math.round( width ) } px wide, not ${ Math.round( size ) } px` );
			}
		}
		if ( Math.abs( row[ 0 ].left - left ) >= 1 ) {
			found.push( `${ where }: it starts ${ Math.round( row[ 0 ].left - left ) } px from the column's left edge` );
		}
		const end = row[ row.length - 1 ].right;
		if ( row.length === across && Math.abs( end - right ) >= 1 ) {
			found.push( `${ where }: it ends ${ Math.round( right - end ) } px short of the column's right edge` );
		}
		if ( row.length === across && size * across < ( right - left ) * 0.9 ) {
			found.push( `${ where }: its squares take ${ Math.round( ( 100 * size * across ) / ( right - left ) ) }% of it, the rest gaps` );
		}
	}
	return found;
}

/**
 * A fact card's tiles (Fact_Tiles) as they're laid out, row by row: each its label, its width, and
 * how many lines its label runs to.
 *
 * @param {import('@playwright/test').Locator} card The card.
 * @return {Promise<{width: number, rows: Array<Array<{top: number, label: string, width: number, lines: number}>>}>} How wide its list of tiles is, and the rows.
 */
export async function factTileRows( card ) {
	const { width, tiles } = await card.evaluate( ( element ) => {
		const list = element.querySelector( '.creel-fact-tiles' );
		// A label's lines: its height over its line height.
		const lines = ( label ) =>
			Math.round(
				label.getBoundingClientRect().height /
					parseFloat( window.getComputedStyle( label ).lineHeight ),
			);
		return {
			width: list.clientWidth,
			tiles: [ ...list.querySelectorAll( ':scope > .creel-fact' ) ].map(
				( tile ) => {
					const { top, width: tileWidth } = tile.getBoundingClientRect();
					const label = tile.querySelector( 'dt > span' );
					return {
						top,
						label: label.textContent.trim(),
						width: tileWidth,
						lines: lines( label ),
					};
				},
			),
		};
	} );

	return { width, rows: inRows( tiles ) };
}

/**
 * What's wrong with fact tiles' rows: a row whose tiles don't share its width equally, or a tile
 * whose label runs onto a second line. An empty list means nothing.
 *
 * @param {{width: number, rows: Object[][]}} layout The tiles' rows (see factTileRows()).
 * @return {string[]} What's wrong, such as "Kept or released: its label runs to 2 lines".
 */
export function tilesOutOfShape( { width, rows } ) {
	const found = [];
	for ( const [ number, row ] of rows.entries() ) {
		const share = width / row.length;
		if ( row.some( ( tile ) => Math.abs( tile.width - share ) > 1 ) ) {
			found.push(
				`row ${ number + 1 }: its tiles are ${ row.map( ( tile ) => Math.round( tile.width ) ).join( ', ' ) } px wide, not ${ Math.round( share ) } px each`,
			);
		}
		for ( const tile of row ) {
			if ( tile.lines > 1 ) {
				found.push( `${ tile.label }: its label runs to ${ tile.lines } lines` );
			}
		}
	}
	return found;
}

/**
 * A fact card's values as they're shown: each its tile's label, its text, its size as a
 * percentage of its tile's, whether it's cut (too wide for its room, so it ends in "…" where CSS
 * says so), its tooltip, and how many lines it runs to.
 *
 * @param {import('@playwright/test').Locator} card The card.
 * @return {Promise<Array<{label: string, text: string, percent: number, cut: boolean, ellipsis: boolean, title: string, lines: number}>>} The values, in order.
 */
export function factValues( card ) {
	return card.evaluate( ( element ) =>
		[ ...element.querySelectorAll( '.creel-fact-tiles > .creel-fact' ) ].map(
			( tile ) => {
				const value = tile.querySelector( ':scope > dd' );
				const style = window.getComputedStyle( value );
				const inner = ( length, start, end ) =>
					length - parseFloat( style[ start ] ) - parseFloat( style[ end ] );
				const text = document.createRange();
				text.selectNodeContents( value );
				return {
					label: tile.querySelector( 'dt > span' ).textContent.trim(),
					text: value.textContent.replace( /\s+/g, ' ' ).trim(),
					percent: Math.round(
						( 100 * parseFloat( style.fontSize ) ) /
							parseFloat( window.getComputedStyle( tile ).fontSize ),
					),
					// To the fraction of a pixel, as a text a fraction too wide is cut.
					cut:
						text.getBoundingClientRect().width >
						inner(
							value.getBoundingClientRect().width,
							'paddingLeft',
							'paddingRight',
						) + 0.01,
					ellipsis: 'ellipsis' === style.textOverflow,
					title: value.title,
					lines: Math.round(
						inner( value.clientHeight, 'paddingTop', 'paddingBottom' ) /
							parseFloat( style.lineHeight ),
					),
				};
			},
		),
	);
}

/**
 * What's wrong with how fact card values fit their tiles: a value that runs onto a second line,
 * shrinks below 70% of its size, is cut before it's shrunk that far, is cut with no "…" or without
 * its whole text as its tooltip, or has a tooltip though it's whole. An empty list means nothing.
 *
 * @param {Object[]} values The values (see factValues()).
 * @return {string[]} What's wrong, such as "Location: cut at 100%, not shrunk to 70% first".
 */
export function valuesOutOfFit( values ) {
	const found = [];
	for ( const { label, text, percent, cut, ellipsis, title, lines } of values ) {
		if ( lines > 1 ) {
			found.push( `${ label }: it runs to ${ lines } lines` );
		}
		if ( percent < 70 ) {
			found.push( `${ label }: shrunk to ${ percent }%, below 70%` );
		}
		if ( cut && percent > 70 ) {
			found.push( `${ label }: cut at ${ percent }%, not shrunk to 70% first` );
		}
		if ( cut && ! ellipsis ) {
			found.push( `${ label }: cut with no "…"` );
		}
		if ( cut && title !== text ) {
			found.push( `${ label }: cut, its tooltip "${ title }" rather than "${ text }"` );
		}
		if ( ! cut && title ) {
			found.push( `${ label }: whole, yet with the tooltip "${ title }"` );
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
 * A chip at the end of a line, such as “See these on the map” after the Catches page's count,
 * once the line is narrowed in the browser to a width with no room for the chip beside what's
 * before it: whether it went under that, whether its words wrapped inside it, and whether it
 * spills out of the line.
 *
 * @param {import('@playwright/test').Locator} line  The line.
 * @param {string}                             chip  A selector for the chip in it.
 * @param {string}                             width The line's width, as CSS, such as 7em.
 * @return {Promise<{under: boolean, wrapped: boolean, spills: boolean}>} Where the chip is.
 */
export function chipInNarrowLine( line, chip, width ) {
	return line.evaluate( ( element, { selector, narrow } ) => {
		element.style.width = narrow;
		const box = element.getBoundingClientRect();
		const before = element.firstElementChild.getBoundingClientRect();
		const found = element.querySelector( selector );
		const chipBox = found.getBoundingClientRect();
		const words = found.querySelector( ':scope > span' ).getBoundingClientRect();

		return {
			under: chipBox.top >= before.bottom - 1,
			// One line of its words is 1.3em high, two 2.6em.
			wrapped: words.height > 2 * parseFloat( window.getComputedStyle( found ).fontSize ),
			spills: chipBox.left < box.left - 1 || chipBox.right > box.right + 1,
		};
	}, { selector: chip, narrow: width } );
}

/**
 * The colours of a ribbon in Colour (Icons::COLOUR_RIBBON) and of Colour's lines
 * (Icons::COLOUR_INK), as the browser gives them.
 */
export const COLOUR_RIBBON = 'rgb(30, 99, 196)';
export const COLOUR_INK = 'rgb(38, 50, 56)';

/**
 * The colour of Colour's price tag (Icons::DRAWINGS), as the browser gives it.
 */
export const PRICE_TAG = 'rgb(255, 202, 40)';

/**
 * The colours of Colour's pin and fish (Icons::DRAWINGS), as the browser gives them.
 */
export const PIN = 'rgb(239, 83, 80)';
export const FISH = 'rgb(79, 179, 191)';

/**
 * The colour of Colour's calendar (Icons::DRAWINGS), as the browser gives it: its page.
 */
export const CALENDAR = 'rgb(255, 255, 255)';

/**
 * The colour of Colour's bar graph (Icons::DRAWINGS), as the browser gives it: its outer columns.
 */
export const BAR_GRAPH = 'rgb(100, 181, 246)';

/**
 * The colour of Colour's moon at each of its phases (Icons::DRAWINGS), as the browser gives it: its
 * lit side.
 */
export const MOON = 'rgb(255, 243, 196)';

/**
 * The colours of Colour's heart (Icons::DRAWINGS), as the browser gives them: not liked yet, pale
 * pink, and liked, red.
 */
export const HEART = 'rgb(255, 225, 225)';
export const LIKED_HEART = 'rgb(239, 83, 80)';

/**
 * Each icon style's custom properties, as Look::icon_properties() prints them, but the colour.
 */
export const ICON_STYLE_PROPERTIES = {
	line: {
		'--creel-icon-ink': 'initial',
		'--creel-icon-fill': 'none',
		'--creel-icon-solid': 'currentColor',
		'--creel-ribbon': 'initial',
	},
	'two-tone': {
		'--creel-icon-ink': 'initial',
		'--creel-icon-fill': 'color-mix(in srgb,currentColor 24%,transparent)',
		'--creel-icon-solid': 'currentColor',
		'--creel-ribbon': 'initial',
	},
	colour: {
		'--creel-icon-ink': '#263238',
		'--creel-icon-fill': 'initial',
		'--creel-icon-solid': 'initial',
		'--creel-ribbon': '#1e63c4',
	},
};

/**
 * Draws a page's icons in an icon style, in the site's icon colour, as Settings › creel would: the
 * style's custom properties (see ICON_STYLE_PROPERTIES), put on the page's root in the browser, so
 * the site's settings stay as they are for other tests.
 *
 * @param {import('@playwright/test').Page} page      The page.
 * @param {string}                          iconStyle The icon style: line, two-tone or colour.
 */
export function putInIconStyle( page, iconStyle ) {
	return page.evaluate( ( properties ) => {
		for ( const [ name, value ] of Object.entries( properties ) ) {
			document.documentElement.style.setProperty( name, value );
		}
	}, ICON_STYLE_PROPERTIES[ iconStyle ] );
}

/**
 * A Custom ribbon colour, as Settings › creel saves it, and as the browser gives it.
 */
export const CUSTOM_RIBBON_PICKED = '#c0392b';
export const CUSTOM_RIBBON = 'rgb(192, 57, 43)';

/**
 * Each ribbon colour's custom properties, as Look::custom_properties() prints them over an icon
 * style's: Same as icons prints none of its own, and Theme accent the accent's, which
 * --creel-accent names too.
 */
export const RIBBON_COLOURS = {
	'same as icons': {},
	'theme accent': { '--creel-ribbon': 'var(--creel-accent)' },
	custom: {
		'--creel-ribbon': CUSTOM_RIBBON_PICKED,
		'--creel-ribbon-in-accent': CUSTOM_RIBBON_PICKED,
	},
};

/**
 * The colour a ribbon's shape should be in a ribbon colour, but on an Accent header: Same as icons
 * the icon colour, or Colour's blue; Theme accent the accent colour; Custom the colour picked.
 *
 * @param {string} iconStyle    The icon style.
 * @param {string} ribbonColour The ribbon colour (see RIBBON_COLOURS).
 * @param {Object} look         The colours the page's look offers (see ribbonIn()).
 * @return {string} The colour, as rgb().
 */
export function ribbonShape( iconStyle, ribbonColour, look ) {
	return {
		'same as icons': iconStyle === 'colour' ? COLOUR_RIBBON : look.icon,
		'theme accent': look.accent,
		custom: CUSTOM_RIBBON,
	}[ ribbonColour ];
}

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

/**
 * The card styles (see Look).
 */
export const CARD_STYLES = [ 'tint', 'outline', 'accent' ];

/**
 * The theme's dark styles: its style variations whose base colour is dark.
 *
 * @param {Object} requestUtils WordPress's REST helpers, signed in.
 * @return {Promise<Array<{title: string, palette: Object<string, string>}>>} Each one's palette, by slug.
 */
export async function darkStyles( requestUtils ) {
	const [ theme ] = await requestUtils.rest( {
		path: '/wp/v2/themes',
		params: { status: 'active' },
	} );
	const variations = await requestUtils.rest( {
		path: `/wp/v2/global-styles/themes/${ theme.stylesheet }/variations`,
	} );
	return variations
		.map( ( variation ) => ( {
			title: variation.title,
			palette: Object.fromEntries(
				( variation.settings?.color?.palette?.theme ??
					variation.settings?.color?.palette ??
					[] ).map( ( { slug, color } ) => [ slug, color ] ),
			),
		} ) )
		.filter( ( { palette } ) => palette.base && isDark( palette.base ) );
}

/**
 * Draws a page in a colour style of the theme's, such as a dark one (see darkStyles()), as it
 * would be drawn: its palette's colours, put on the page's root in the browser in place of anything
 * put there before, such as an icon style, so the site's styles stay as they are for other tests.
 *
 * @param {import('@playwright/test').Page} page    The page.
 * @param {Object<string, string>}          palette Its colours, by slug, or none for the theme's own.
 */
export function putInPalette( page, palette ) {
	return page.evaluate( ( colours ) => {
		document.documentElement.removeAttribute( 'style' );
		for ( const [ slug, colour ] of Object.entries( colours ) ) {
			document.documentElement.style.setProperty( `--wp--preset--color--${ slug }`, colour );
		}
	}, palette );
}

/**
 * Whether a colour, such as #310c25, is dark: its relative luminance is low.
 *
 * @param {string} colour A hex colour, of 3, 6 or 8 digits.
 * @return {boolean} Whether it's dark.
 */
function isDark( colour ) {
	let hex = colour.replace( '#', '' );
	if ( hex.length === 3 ) {
		hex = [ ...hex ].map( ( digit ) => digit + digit ).join( '' );
	}
	const [ red, green, blue ] = [ 0, 2, 4 ].map( ( at ) => {
		const channel = parseInt( hex.slice( at, at + 2 ), 16 ) / 255;
		return channel <= 0.03928
			? channel / 12.92
			: ( ( channel + 0.055 ) / 1.055 ) ** 2.4;
	} );
	return ( 0.2126 * red ) + ( 0.7152 * green ) + ( 0.0722 * blue ) < 0.2;
}

/**
 * Picks a card style on a block, as WordPress prints it: the class on the block's wrapper. It's
 * put on the page in the browser, so the page stays as it is for other tests.
 *
 * @param {import('@playwright/test').Locator} block The block.
 * @param {string}                             style The card style: tint, outline or accent.
 */
export function pickCardStyle( block, style ) {
	return block.evaluate( ( element, { picked, styles } ) => {
		element.classList.remove( ...styles.map( ( name ) => `is-style-${ name }` ) );
		element.classList.add( `is-style-${ picked }` );
	}, { picked: style, styles: CARD_STYLES } );
}

/**
 * A colour as the browser gives it, from rgb(), rgba() or, for a mix, color(srgb), as its channels.
 *
 * @param {string} colour The colour.
 * @return {number[]} Its red, green and blue, from 0 to 255, and its alpha, from 0 to 1.
 */
function channelsOf( colour ) {
	const srgb = colour.match( /^color\(srgb ([^ ]+) ([^ ]+) ([^ )]+)(?: \/ ([^ )]+))?\)$/ );
	if ( srgb ) {
		return [ ...srgb.slice( 1, 4 ).map( ( channel ) => Math.round( channel * 255 ) ), Number( srgb[ 4 ] ?? 1 ) ];
	}
	const [ red, green, blue, alpha = 1 ] = colour.match( /[\d.]+/g ).map( Number );
	return [ red, green, blue, alpha ];
}

/**
 * Whether a colour is another, its alpha aside: their red, green and blue a step apart at most.
 *
 * @param {number[]} colour The colour's channels (see channelsOf()).
 * @param {number[]} of     The other's.
 * @return {boolean} Whether it is.
 */
function isIn( colour, of ) {
	return colour.slice( 0, 3 ).every( ( channel, at ) => Math.abs( channel - of[ at ] ) <= 1 );
}

/**
 * What's out of the card style among a block's controls, such as the Catches page's filters and
 * Load more, or a card's shop chips, in the style picked on the block (see pickCardStyle()):
 * - Tint: each a faint tint of the block's text colour, with no hairline;
 * - Outline: each see-through, with a hairline of the text colour;
 * - Accent: each as in Tint, bar the chips, which are filled with the accent colour, their text in
 *   the colour on it.
 * In every style, a control focused from the keyboard shows an outline in the text colour. An
 * empty list means nothing is out of style.
 *
 * @param {import('@playwright/test').Locator} block    The block, or a card.
 * @param {string}                             controls A selector for its controls: those hidden at
 *                                                      this size are left out.
 * @param {string}                             filled   A selector for those Accent fills: its chips,
 *                                                      such as Load more.
 * @param {string}                             style    The card style picked: tint, outline or accent.
 * @return {Promise<string[]>} What's out of it, such as "Load more: it has a hairline".
 */
export async function controlsOutOfStyle( block, controls, filled, style ) {
	const measured = await block.evaluate( ( element, selectors ) => {
		const colourOf = ( value ) => {
			const probe = document.createElement( 'span' );
			probe.style.color = value;
			element.append( probe );
			const colour = window.getComputedStyle( probe ).color;
			probe.remove();
			return colour;
		};
		// What a control says: a select's label, or its text.
		const nameOf = ( control ) => ( control.labels?.[ 0 ]?.firstChild ?? control ).textContent.trim().replace( /\s+/g, ' ' );
		// The element its text is in, which may be a box inside it.
		const labelOf = ( control ) => {
			const walker = document.createTreeWalker( control, window.NodeFilter.SHOW_TEXT, ( node ) => ( node.textContent.trim() ? window.NodeFilter.FILTER_ACCEPT : window.NodeFilter.FILTER_SKIP ) );
			return walker.nextNode()?.parentElement ?? control;
		};

		return {
			text: window.getComputedStyle( element ).color,
			accent: colourOf( 'var(--creel-accent, currentcolor)' ),
			onAccent: colourOf( 'var(--creel-on-accent, currentcolor)' ),
			shown: [ ...element.querySelectorAll( selectors.controls ) ]
				.filter( ( control ) => control.checkVisibility() )
				.map( ( control ) => {
					const look = window.getComputedStyle( control );
					const drawn = {
						name: nameOf( control ),
						filled: control.matches( selectors.filled ),
						fill: look.backgroundColor,
						hairline: parseFloat( look.borderTopWidth ) > 0 ? look.borderTopColor : null,
						label: window.getComputedStyle( labelOf( control ) ).color,
					};
					control.focus();
					const focused = window.getComputedStyle( control );
					drawn.focus = {
						fromKeyboard: control.matches( ':focus-visible' ),
						outline: focused.outlineStyle === 'none' ? 0 : parseFloat( focused.outlineWidth ),
						colour: focused.outlineColor,
					};
					control.blur();
					return drawn;
				} ),
		};
	}, { controls, filled } );

	const [ text, accent, onAccent ] = [ measured.text, measured.accent, measured.onAccent ].map( channelsOf );
	const shown = measured.shown.map( ( control ) => {
		const hairline = control.hairline && channelsOf( control.hairline );
		return {
			...control,
			fill: channelsOf( control.fill ),
			hairline: hairline && hairline[ 3 ] > 0 ? hairline : null,
			label: channelsOf( control.label ),
			focus: { ...control.focus, colour: channelsOf( control.focus.colour ) },
		};
	} );
	const wrong = shown.some( ( control ) => control.filled ) ? [] : [ `${ filled }: it isn't shown` ];
	for ( const control of shown ) {
		const out = ( what ) => wrong.push( `${ control.name }: ${ what }` );
		if ( style === 'accent' && control.filled ) {
			if ( ! isIn( control.fill, accent ) || control.fill[ 3 ] < 1 ) {
				out( 'it isn\'t filled with the accent colour' );
			}
			if ( ! isIn( control.label, onAccent ) ) {
				out( 'its text isn\'t in the colour on the accent' );
			}
		} else if ( style === 'outline' ) {
			if ( control.fill[ 3 ] > 0 ) {
				out( 'it isn\'t see-through' );
			}
			if ( ! control.hairline || ! isIn( control.hairline, text ) ) {
				out( 'it has no hairline of the text colour' );
			}
		} else {
			// Faint: a fifth of the text's opacity at most.
			if ( ! isIn( control.fill, text ) || control.fill[ 3 ] === 0 || control.fill[ 3 ] > 0.2 * text[ 3 ] ) {
				out( 'it isn\'t a faint tint of the text colour' );
			}
			if ( control.hairline ) {
				out( 'it has a hairline' );
			}
		}
		if ( ! control.focus.fromKeyboard ) {
			out( 'it doesn\'t take focus as from the keyboard' );
		} else if ( control.focus.outline < 1 || ! isIn( control.focus.colour, text ) || Math.abs( control.focus.colour[ 3 ] - text[ 3 ] ) > 0.01 ) {
			out( `its focus outline isn't in the text colour: ${ control.focus.outline }px of rgba(${ control.focus.colour }), the text rgba(${ text })` );
		}
	}
	return wrong;
}

/**
 * What's out of the icon style among some icons in a box, such as the price tags in a card's shop
 * chips (see Icons):
 * - Line: lines in the icon colour, nothing filled;
 * - Two-tone: lines in the icon colour, over a faint tint of it;
 * - Colour: Colour's dark lines, over the icon's own colour.
 * An icon drawn solid, as a liked heart is, is filled in its lines' colour with Line and Two-tone.
 * On an Accent fill, Line's and Two-tone's icon colour is the colour on the accent: Colour keeps its
 * own. An empty list means nothing is out of style.
 *
 * @param {import('@playwright/test').Locator} box       The box, such as a card.
 * @param {string}                             icons     A selector for the icons in it: those hidden
 *                                                       at this size are left out.
 * @param {string}                             iconStyle The icon style: line, two-tone or colour.
 * @param {string}                             own       The icons' own colour in Colour, as rgb(),
 *                                                       such as PRICE_TAG.
 * @param {boolean}                            onAccent  Whether they sit on an Accent fill.
 * @param {boolean}                            solid     Whether they're drawn solid.
 * @return {Promise<string[]>} What's out of it, such as "icon 1: its lines aren't in the icon colour".
 */
export async function iconsOutOfStyle( box, icons, iconStyle, own, onAccent = false, solid = false ) {
	const painted = await box.evaluate( ( element, { selector, accent } ) => {
		const probe = document.createElement( 'span' );
		probe.style.color = accent ? 'var(--creel-on-accent, currentcolor)' : 'var(--creel-icon-colour, currentcolor)';
		element.append( probe );
		const colour = window.getComputedStyle( probe ).color;
		probe.remove();

		return {
			colour,
			drawn: [ ...element.querySelectorAll( selector ) ]
				.filter( ( icon ) => icon.checkVisibility() )
				.map( ( icon ) => ( {
					lines: window.getComputedStyle( icon ).stroke,
					// What the icon's lines, its plain parts, are filled with.
					lineFill: window.getComputedStyle( icon ).fill,
					fill: window.getComputedStyle( icon.querySelector( '.f' ) ).fill,
				} ) ),
		};
	}, { selector: icons, accent: onAccent } );

	const colour = channelsOf( painted.colour );
	const [ ink, ownColour ] = [ COLOUR_INK, own ].map( channelsOf );
	const wrong = painted.drawn.length ? [] : [ `${ icons }: none is shown` ];
	painted.drawn.forEach( ( icon, at ) => {
		const out = ( what ) => wrong.push( `icon ${ at + 1 }: ${ what }` );
		const lines = channelsOf( icon.lines );
		const fill = icon.fill === 'none' ? null : channelsOf( icon.fill );
		if ( icon.lineFill !== 'none' ) {
			out( `its lines are filled with ${ icon.lineFill }` );
		}
		if ( iconStyle === 'colour' ) {
			if ( ! isIn( lines, ink ) ) {
				out( `its lines are rgba(${ lines }), not Colour's ink` );
			}
			if ( ! fill || ! isIn( fill, ownColour ) || fill[ 3 ] < 1 ) {
				out( `it's filled with ${ fill ? `rgba(${ fill })` : 'nothing' }, not its own colour` );
			}
			return;
		}
		if ( ! isIn( lines, colour ) ) {
			out( `its lines are rgba(${ lines }), not ${ onAccent ? 'the colour on the accent' : 'the icon colour' }, rgba(${ colour })` );
		}
		if ( solid ) {
			if ( ! fill || ! isIn( fill, lines ) || fill[ 3 ] < 1 ) {
				out( `it's filled with ${ fill ? `rgba(${ fill })` : 'nothing' }, not solid in its lines' colour` );
			}
			return;
		}
		if ( iconStyle === 'line' && fill && fill[ 3 ] > 0 ) {
			out( `it's filled with rgba(${ fill })` );
		}
		// Faint: between a tenth and two fifths of the colour.
		if ( iconStyle === 'two-tone' && ( ! fill || ! isIn( fill, colour ) || fill[ 3 ] < 0.1 || fill[ 3 ] > 0.4 ) ) {
			out( `it's filled with ${ fill ? `rgba(${ fill })` : 'nothing' }, not a faint tint of its lines' colour` );
		}
	} );
	return wrong;
}

/**
 * What's out of the icon style among menu icons on a menu with a background of its own (see
 * Site_Menu_Icons): their lines in the text colour of the link they're in, Colour's too, over
 * nothing for Line, a faint tint of it for Two-tone, or the icon's own colour for Colour. An empty
 * list means nothing is out of style.
 *
 * @param {import('@playwright/test').Locator} menu      The menu.
 * @param {string}                             iconStyle The icon style: line, two-tone or colour.
 * @param {string}                             own       The icons' own colour in Colour, as rgb().
 * @return {Promise<string[]>} What's out of it, such as "icon 1: its lines aren't in the text colour".
 */
export async function menuIconsOnBackgroundOutOfStyle( menu, iconStyle, own ) {
	const painted = await menu.evaluate( ( element ) =>
		[ ...element.querySelectorAll( '.creel-menu-icon' ) ]
			.filter( ( icon ) => icon.checkVisibility() )
			.map( ( icon ) => ( {
				text: window.getComputedStyle( icon.parentElement ).color,
				lines: window.getComputedStyle( icon ).stroke,
				fill: window.getComputedStyle( icon.querySelector( '.f' ) ).fill,
			} ) ),
	);

	const wrong = painted.length ? [] : [ 'no menu icon is shown' ];
	painted.forEach( ( icon, at ) => {
		const out = ( what ) => wrong.push( `icon ${ at + 1 }: ${ what }` );
		const [ text, lines ] = [ icon.text, icon.lines ].map( channelsOf );
		const fill = icon.fill === 'none' ? null : channelsOf( icon.fill );
		if ( ! isIn( lines, text ) ) {
			out( `its lines are rgba(${ lines }), not the text colour, rgba(${ text })` );
		}
		if ( iconStyle === 'line' && fill && fill[ 3 ] > 0 ) {
			out( `it's filled with rgba(${ fill })` );
		}
		if ( iconStyle === 'two-tone' && ( ! fill || ! isIn( fill, text ) || fill[ 3 ] < 0.1 || fill[ 3 ] > 0.4 ) ) {
			out( `it's filled with ${ fill ? `rgba(${ fill })` : 'nothing' }, not a faint tint of the text colour` );
		}
		if ( iconStyle === 'colour' && ( ! fill || ! isIn( fill, channelsOf( own ) ) || fill[ 3 ] < 1 ) ) {
			out( `it's filled with ${ fill ? `rgba(${ fill })` : 'nothing' }, not its own colour` );
		}
	} );
	return wrong;
}
