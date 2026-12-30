/**
 * What creel's browser tests share. Their test() is WordPress's own, from its Playwright test
 * utilities (@wordpress/e2e-test-utils-playwright), with these added:
 *
 * - journal: the sample journal that tests/browser/sample-journal.php loaded, as it wrote it.
 * - importSamples: the files it made for photo import on this test's device: their paths, the day
 *   they were taken, and the catches they make (their files, local time and position).
 * - groupsSamples: the same files, taken on a day of their own for the first Groups test, with the
 *   fishing session creel has on that day.
 * - newDaySamples: the same, taken on a day of their own with no fishing session, for the Groups
 *   test of the session a day with none suggests.
 * - fillInSamples: the same files, taken on a day of their own for this device's Fill in test.
 * - shortcutsSamples and keyboardSamples: the same, for this device's Fill in shortcuts test and
 *   for the keyboard test, on days of their own and far from any other test's.
 * - finishSamples: the drafts the sample journal made for this device's Finish catches test, by
 *   the day they were caught on, with the species of the one that has no date.
 * - withoutFfmpegSamples: the files it made for this device's tests of a site without ffmpeg: the
 *   day they were taken, and the paths of an iPhone's HEVC clip and of an upright H.264 clip that
 *   browsers play.
 * - press(): presses a link or button as the device would: a tap on a touch screen, else a click.
 * - ffmpeg: an option, true unless a test says `test.use( { ffmpeg: false } )`, which runs it on a
 *   site without ffmpeg: its pages' requests carry NO_FFMPEG, for which bin/check-browser.sh's
 *   site names no ffmpeg.
 *
 * catchesOn() finds the catches made on a day, through the catches route, openFillIn() takes
 * samples through Upload and Groups to Fill in, and openFinishCatches() opens Finish catches.
 * dayOf() says a day as creel's screens do, and numberIn() reads the number in a button's name.
 *
 * Every page's base map is blank, so the tests never load a real base map's tiles.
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
export const BLANK_TILE = Buffer.from(
	'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAAC0lEQVR4nGNgAAIAAAUAAXpeqz8AAAAASUVORK5CYII=',
	'base64',
);

// Where creel's base maps come from: OpenStreetMap, OpenTopoMap and the USGS's National Map.
export const TILE_SERVERS = [
	'https://tile.openstreetmap.org/**',
	'https://*.tile.opentopomap.org/**',
	'https://basemap.nationalmap.gov/**',
];

/**
 * Gives a page, or every page of a browser context, a blank base map: each tile is BLANK_TILE.
 *
 * @param {import('@playwright/test').Page|import('@playwright/test').BrowserContext} target The page or context.
 */
export async function blankTiles( target ) {
	for ( const tiles of TILE_SERVERS ) {
		await target.route( tiles, ( route ) =>
			route.fulfill( { contentType: 'image/png', body: BLANK_TILE } ),
		);
	}
}

/**
 * The header a test's pages send to run it on a site without ffmpeg (see the ffmpeg option).
 */
export const NO_FFMPEG = { 'X-Creel-Tests-Ffmpeg': 'off' };

export const test = wordPressTest.extend( {
	ffmpeg: [ true, { option: true } ],

	page: async ( { page, ffmpeg }, use ) => {
		await blankTiles( page );
		if ( ! ffmpeg ) {
			await page.setExtraHTTPHeaders( NO_FFMPEG );
		}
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

	newDaySamples: async ( { journal }, use ) => {
		await use( samplesIn( journal, 'Groups new day' ) );
	},

	fillInSamples: async ( { journal }, use, testInfo ) => {
		await use( samplesIn( journal, `Fill in ${ testInfo.project.name }` ) );
	},

	shortcutsSamples: async ( { journal }, use, testInfo ) => {
		await use( samplesIn( journal, `Shortcuts ${ testInfo.project.name }` ) );
	},

	editorSamples: async ( { journal }, use, testInfo ) => {
		await use( samplesIn( journal, `Editor ${ testInfo.project.name }` ) );
	},

	keyboardSamples: async ( { journal }, use ) => {
		await use( samplesIn( journal, 'Keyboard' ) );
	},

	finishSamples: async ( { journal }, use, testInfo ) => {
		const device = testInfo.project.name.replace( /^Finish catches /, '' );
		await use( {
			day: journal.finish.days[ device ],
			noDateSpecies: journal.finish.species[ device ],
		} );
	},

	withoutFfmpegSamples: async ( { journal }, use, testInfo ) => {
		const { day, hevc, clip } = journal.withoutFfmpeg[ testInfo.project.name ];
		const folder = path.join( importSamplesFolder(), `Without ffmpeg ${ testInfo.project.name }` );
		await use( {
			day,
			hevc: path.join( folder, hevc ),
			clip: path.join( folder, clip ),
		} );
	},

	press: async ( { hasTouch }, use ) => {
		await use( ( target ) => ( hasTouch ? target.tap() : target.click() ) );
	},
} );

/**
 * Opens a page's filters, the Catches page's or the Map page's, on a phone: the sheet its Filters
 * button opens. On a PC they're in view.
 *
 * @param {import('@playwright/test').Page}                               page     The page.
 * @param {boolean}                                                       isMobile Whether it's a phone.
 * @param {(target: import('@playwright/test').Locator) => Promise<void>} press    Clicks, or taps on a touch screen.
 */
export async function openFilters( page, isMobile, press ) {
	if ( isMobile ) {
		await press( page.getByRole( 'link', { name: /^Filters/ } ) );
	}
}

/**
 * Closes the filters once a change shows its catches: the phone's sheet, or the PC's dropdown.
 *
 * @param {import('@playwright/test').Page}                               page     The page.
 * @param {boolean}                                                       isMobile Whether it's a phone.
 * @param {(target: import('@playwright/test').Locator) => Promise<void>} press    Clicks, or taps on a touch screen.
 */
export async function closeFilters( page, isMobile, press ) {
	if ( isMobile ) {
		const show = page.getByRole( 'button', { name: /^Show \d+ catch/ } );
		await press( show );
		await expect( show ).toBeHidden();
	} else {
		await page.keyboard.press( 'Escape' );
		await expect( page.locator( 'details.creel-catch-filter[open]' ) ).toHaveCount( 0 );
	}
}

/**
 * The Catches page's cards.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @return {import('@playwright/test').Locator} Its cards.
 */
export function catchesPageCards( page ) {
	return page.locator(
		'.wp-block-creel-catch-list.has-filters .creel-catch-card',
	);
}

/**
 * Ticks a value in one of a page's filters, the Catches page's or a map's, opening its dropdown.
 *
 * @param {import('@playwright/test').Page}                               page   The page.
 * @param {(target: import('@playwright/test').Locator) => Promise<void>} press  Clicks, or taps on a touch screen.
 * @param {string}                                                        filter The filter: Species, Location or Year.
 * @param {string}                                                        value  The value's label.
 */
export async function pickFilter( page, press, filter, value ) {
	const dropdown = page
		.locator( 'details.creel-catch-filter' )
		.filter( { has: page.locator( 'summary', { hasText: filter } ) } );
	if ( null === ( await dropdown.getAttribute( 'open' ) ) ) {
		await press( dropdown.locator( 'summary' ) );
	}
	await press(
		dropdown.getByRole( 'checkbox', { name: new RegExp( `^${ value }` ) } ),
	);
}

/**
 * The files the sample journal made for photo import in one of its folders.
 *
 * @param {Object} journal The sample journal.
 * @param {string} folder  The folder: a device's name, Groups, Groups new day, Keyboard, or Fill
 *                         in or Shortcuts and a device's name.
 * @return {Object} Their paths, the day they were taken and the catches they make.
 */
function samplesIn( journal, folder ) {
	const { days, catches } = journal.import;

	return {
		day: days[ folder ],
		catches,
		paths: catches
			.flatMap( ( { files } ) => files )
			.map( ( name ) => path.join( importSamplesFolder(), folder, name ) ),
	};
}

/**
 * Where the files the sample journal made for photo import are, a folder for each test's.
 *
 * @return {string} The folder.
 */
function importSamplesFolder() {
	const samples = process.env.CREEL_IMPORT_SAMPLES;
	if ( ! samples ) {
		throw new Error(
			'CREEL_IMPORT_SAMPLES is unset: run the browser tests with bin/check-browser.sh.',
		);
	}

	return samples;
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

/**
 * Picks a gear item in a gear field of the catch editor or Fill in: types its label (its name, and
 * for a bait or terminal tackle its gear note), and presses it in the list under the field. A field
 * then holds the item's label, but an "Add …" field hands it to a new field and empties.
 *
 * @param {import('@playwright/test').Locator}                            field The gear field.
 * @param {(target: import('@playwright/test').Locator) => Promise<void>} press Presses as the
 *                                                                              device would.
 * @param {string}                                                        label The item's label.
 */
export async function pickGear( field, press, label ) {
	await field.fill( label );
	await press( field.page().getByRole( 'option', { name: label, exact: true } ) );
}

/**
 * Uploads the samples and moves on through Groups, which puts the day's catches in one fishing
 * session, to Fill in's first catch.
 *
 * @param {import('@playwright/test').Page}                               page    The page.
 * @param {Object}                                                        admin   WordPress's admin utilities.
 * @param {(target: import('@playwright/test').Locator) => Promise<void>} press   Presses as the
 *                                                                                device would.
 * @param {Object}                                                        samples The samples.
 * @return {Promise<import('@playwright/test').Locator>} Photo import.
 */
export async function openFillIn( page, admin, press, samples ) {
	const app = page.locator( '.creel-photo-import' );
	await admin.visitAdminPage( 'edit.php', 'post_type=creel_catch&page=creel-import' );
	await app.getByLabel( 'Add photos and videos' ).setInputFiles( samples.paths );
	await press( app.getByRole( 'button', { name: 'Next: groups ›' } ) );
	const fillIn = app.getByRole( 'button', { name: 'Next: fill in 3 catches ›' } );
	await expect( fillIn ).toBeEnabled( { timeout: 120_000 } );
	await press( fillIn );
	await expect( app.locator( '[aria-current="step"]' ) ).toHaveText( /Fill in: catch 1 of 3/ );

	return app;
}

/**
 * Opens Finish catches and waits for its list.
 *
 * @param {import('@playwright/test').Page} page  The page.
 * @param {Object}                          admin WordPress's admin utilities.
 * @return {Promise<Object>} The app; its list and the list's rows; Go through all and Publish all
 *                           ready; and the menu's count bubbles, the Catches menu's and Finish
 *                           catches'.
 */
export async function openFinishCatches( page, admin ) {
	const app = page.locator( '.creel-photo-import' );
	const list = app.getByRole( 'list', { name: 'Unpublished catches' } );
	const finish = {
		app,
		list,
		rows: list.getByRole( 'button' ),
		goThrough: app.getByRole( 'button', { name: /^Go through all \d+$/ } ),
		publishReady: app.getByRole( 'button', { name: /^Publish all ready \(\d+\)$/ } ),
		// WordPress also copies the menu's name, bubble and all, over its folded flyout.
		bubbles: page.locator(
			[
				'#menu-posts-creel_catch .wp-menu-name .creel-waiting .pending-count',
				'#menu-posts-creel_catch .wp-submenu a[href$="page=creel-finish"] .creel-waiting .pending-count',
			].join( ', ' ),
		),
	};
	await admin.visitAdminPage( 'edit.php', 'post_type=creel_catch&page=creel-finish' );
	await expect( finish.goThrough ).toBeVisible();

	return finish;
}

/**
 * The number a button's name holds, such as 14 in "Go through all 14".
 *
 * @param {import('@playwright/test').Locator} button The button.
 * @return {Promise<number>} The number.
 */
export async function numberIn( button ) {
	return Number( ( await button.textContent() ).match( /\d+/ )[ 0 ] );
}

/**
 * A day as photo import's screens and Finish catches say it, such as "Tuesday, May 1, 2001".
 *
 * @param {string} day The day, as YYYY-MM-DD.
 * @return {string} The day.
 */
export function dayOf( day ) {
	return new Date( `${ day }T00:00:00Z` ).toLocaleDateString( 'en-US', {
		weekday: 'long',
		month: 'long',
		day: 'numeric',
		year: 'numeric',
		timeZone: 'UTC',
	} );
}

/**
 * When a catch was made as Fill in's when line says it, such as "Fri, Dec 11, 7:42 AM", with the
 * year only for another year's.
 *
 * @param {string} day    The day, as YYYY-MM-DD.
 * @param {string} [time] The time, as HH:MM, if it's known.
 * @return {string} The day and time.
 */
export function whenOf( day, time = '' ) {
	const year = Number( day.slice( 0, 4 ) );

	return new Date( `${ day }T${ time || '00:00' }:00Z` ).toLocaleString( 'en-US', {
		weekday: 'short',
		month: 'short',
		day: 'numeric',
		...( year === new Date().getFullYear() ? {} : { year: 'numeric' } ),
		...( time ? { hour: 'numeric', minute: '2-digit' } : {} ),
		timeZone: 'UTC',
	} );
}
