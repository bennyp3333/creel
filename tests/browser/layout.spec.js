/**
 * The layout checks themselves (layout.js), on pages made up here, so a check that could never
 * fail doesn't pass for one that found nothing.
 *
 * License: GPL-2.0-or-later
 */
import { test, expect } from './fixtures';
import { spillingSideways } from './layout';

// A page laid out at the device's width, as WordPress's themes lay theirs out.
const laidOut = ( body ) =>
	`<meta name="viewport" content="width=device-width, initial-scale=1"><body style="margin: 0">${ body }</body>`;

test.describe( 'The sideways spill check', () => {
	test( 'finds what pokes past the window', async ( { page } ) => {
		await page.setContent(
			laidOut( '<main><p class="wide" style="width: 2000px">Wide</p></main>' ),
		);
		expect( await spillingSideways( page ) ).toContainEqual(
			expect.stringMatching( /^p\.wide: \d+ px past the right edge$/ ),
		);
	} );

	test( 'says when the page scrolls sideways', async ( { page } ) => {
		await page.setContent(
			laidOut( '<main><p style="width: 2000px">Wide</p></main>' ),
		);
		expect( await spillingSideways( page ) ).toContainEqual(
			expect.stringMatching(
				/^the page: it scrolls sideways, 2000 px wide in a \d+ px window$/,
			),
		);
	} );

	// As a map clips its base map.
	test( 'leaves out what a box clips', async ( { page } ) => {
		await page.setContent(
			laidOut(
				'<main><div style="overflow: hidden"><p style="width: 2000px">Base map</p></div></main>',
			),
		);
		expect( await spillingSideways( page ) ).toEqual( [] );
	} );
} );
