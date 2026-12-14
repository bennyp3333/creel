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
