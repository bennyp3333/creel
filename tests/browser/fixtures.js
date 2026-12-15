/**
 * What creel's browser tests share. Their test() is WordPress's own, from its Playwright test
 * utilities (@wordpress/e2e-test-utils-playwright), with these added:
 *
 * - journal: the sample journal that tests/browser/sample-journal.php loaded, as it wrote it.
 * - importSamples: the files it made for photo import on this test's device: their paths, the day
 *   they were taken, and the catches they make (their files, local time and position).
 * - groupsSamples: the same files, taken on a day of their own for the Groups test, with the
 *   fishing session creel has on that day.
 * - fillInSamples: the same files, taken on a day of their own for this device's Fill in test.
 * - press(): presses a link or button as the device would: a tap on a touch screen, else a click.
 *
 * catchesOn() finds the catches made on a day, through the catches route.
 *
 * Every page's base map is blank, so the tests never load OpenStreetMap's.
 *
 * License: GPL-2.0-or-later
 */

/* eslint-disable react-hooks/rules-of-hooks -- A Playwright fixture's use() isn't React's. */

import { Buffer } from 'node:buffer';
import path from 'node:path';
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

	importSamples: async ( { journal }, use, testInfo ) => {
		await use( samplesIn( journal, testInfo.project.name ) );
	},

	groupsSamples: async ( { journal }, use ) => {
		await use( {
			...samplesIn( journal, 'Groups' ),
			session: journal.import.session,
		} );
	},

	fillInSamples: async ( { journal }, use, testInfo ) => {
		await use( samplesIn( journal, `Fill in ${ testInfo.project.name }` ) );
	},

	press: async ( { hasTouch }, use ) => {
		await use( ( target ) => ( hasTouch ? target.tap() : target.click() ) );
	},
} );

/**
 * The files the sample journal made for photo import in one of its folders.
 *
 * @param {Object} journal The sample journal.
 * @param {string} folder  The folder: a device's name, Groups, or Fill in and a device's name.
 * @return {Object} Their paths, the day they were taken and the catches they make.
 */
function samplesIn( journal, folder ) {
	const samples = process.env.CREEL_IMPORT_SAMPLES;
	if ( ! samples ) {
		throw new Error(
			'CREEL_IMPORT_SAMPLES is unset: run the browser tests with bin/check-browser.sh.',
		);
	}
	const { days, catches } = journal.import;

	return {
		day: days[ folder ],
		catches,
		paths: catches
			.flatMap( ( { files } ) => files )
			.map( ( name ) => path.join( samples, folder, name ) ),
	};
}

export { expect };

/**
 * The catches made on a day, in the order taken, as the catches route gives them to editors.
 *
 * @param {Object} requestUtils WordPress's request utilities.
 * @param {string} day          The day, as YYYY-MM-DD.
 * @return {Promise<Object[]>} The catches.
 */
export async function catchesOn( requestUtils, day ) {
	const catches = await requestUtils.rest( {
		path: '/wp/v2/catches',
		params: {
			context: 'edit',
			status: 'publish,draft',
			per_page: 100,
		},
	} );

	return catches
		.filter( ( made ) => made.local_date === day )
		.sort( ( a, b ) => a.local_time.localeCompare( b.local_time ) );
}
