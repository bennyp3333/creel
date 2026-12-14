/**
 * What creel's browser tests share. Their test() is WordPress's own, from its Playwright test
 * utilities (@wordpress/e2e-test-utils-playwright), with these added:
 *
 * - journal: the sample journal that tests/browser/sample-journal.php loaded, as it wrote it.
 * - press(): presses a link or button as the device would: a tap on a touch screen, else a click.
 *
 * Every page's base map is blank, so the tests never load OpenStreetMap's.
 *
 * License: GPL-2.0-or-later
 */

/* eslint-disable react-hooks/rules-of-hooks -- A Playwright fixture's use() isn't React's. */

import { Buffer } from 'node:buffer';
import {
	test as wordPressTest,
	expect,
} from '@wordpress/e2e-test-utils-playwright';

// A transparent PNG of one pixel, which Leaflet stretches over each tile.
const BLANK_TILE = Buffer.from(
	'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAAC0lEQVR4nGNgAAIAAAUAAXpeqz8AAAAASUVORK5CYII=',
	'base64',
);

export const test = wordPressTest.extend( {
	page: async ( { page }, use ) => {
		await page.route( 'https://tile.openstreetmap.org/**', ( route ) =>
			route.fulfill( { contentType: 'image/png', body: BLANK_TILE } ),
		);
		await use( page );
	},

	journal: [
		async ( {}, use ) => {
			const journal = process.env.CREEL_SAMPLE_JOURNAL;
			if ( ! journal ) {
				throw new Error(
					'CREEL_SAMPLE_JOURNAL is unset: run the browser tests with bin/check-browser.sh.',
				);
			}
			await use( JSON.parse( journal ) );
		},
		{ scope: 'worker' },
	],

	press: async ( { hasTouch }, use ) => {
		await use( ( target ) => ( hasTouch ? target.tap() : target.click() ) );
	},
} );

export { expect };
