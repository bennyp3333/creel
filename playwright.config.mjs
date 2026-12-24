/**
 * Playwright settings for creel's browser tests (tests/browser/). bin/check-browser.sh runs them
 * against a site the install script built, which it names in these:
 *
 * - WP_BASE_URL: the site's address.
 * - WP_USERNAME and WP_PASSWORD: its admin, for WordPress's Playwright test utilities.
 * - CREEL_SAMPLE_JOURNAL: what tests/browser/sample-journal.php loaded into it.
 * - CREEL_IMPORT_SAMPLES: the folder of files it made for photo import, a folder for each device.
 *
 * Each test runs on a PC and on a Galaxy S23-size phone with a touch screen, but photo import's
 * Groups tests only on the phone: they change their days' catches and fishing sessions, which a
 * second run would find.
 * Its keyboard test runs only on the PC. A test tagged `@phone` runs only on the phone, and one
 * tagged `@pc` only on the PC.
 *
 * Finish catches lists every unpublished catch and publishes all those ready, so its tests run
 * once the others are done, and never two at once: on the PC, then on the phone, then Publish all
 * ready, on the phone, last. The test of a filter switched off switches it off for every page, so
 * it too waits for the PC's and phone's tests, then runs on the PC, then on the phone, beside
 * Finish catches, which never opens the Catches or Map page. The test of a site header set to
 * Sticky sets it for every page, so it runs after that, on the PC only, beside Finish catches,
 * which never opens the site's pages.
 *
 * License: GPL-2.0-or-later
 */
import path from 'node:path';
import { defineConfig, devices } from '@playwright/test';

/**
 * Finish catches' tests: the list's, and Publish all ready's.
 */
const FINISH_CATCHES = 'finish-catches.spec.js';
const PUBLISH_ALL_READY = 'finish-catches-publish.spec.js';

/**
 * The test of a filter switched off in Settings › creel.
 */
const FILTERS_OFFERED = 'filters-offered.spec.js';

/**
 * The test of a site header set to Sticky.
 */
const STICKY_HEADER = 'sticky-header.spec.js';

// Where WordPress's test utilities keep the admin's sign-in, among the test results.
process.env.STORAGE_STATE_PATH ??= path.resolve(
	'test-results/storage-states/admin.json'
);

export default defineConfig( {
	testDir: 'tests/browser',
	globalSetup: './tests/browser/global-setup.js',
	forbidOnly: !! process.env.CI,
	reporter: process.env.CI ? [ [ 'list' ], [ 'github' ] ] : 'list',
	use: {
		baseURL: process.env.WP_BASE_URL,
		locale: 'en-US',
		trace: 'retain-on-failure',
	},
	projects: [
		{
			name: 'PC',
			use: { ...devices[ 'Desktop Chrome' ] },
			grepInvert: /@phone/,
			testIgnore: [
				'photo-import-groups.spec.js',
				FINISH_CATCHES,
				PUBLISH_ALL_READY,
				FILTERS_OFFERED,
				STICKY_HEADER,
			],
		},
		{
			// The Galaxy S23, which Playwright doesn't list, has the S24's 360 by 780 CSS pixels,
			// at three device pixels each, and its touch screen.
			name: 'Galaxy S23',
			use: { ...devices[ 'Galaxy S24' ] },
			grepInvert: /@pc/,
			// Photo import's keyboard, the block editor and the Site Editor are for a PC.
			testIgnore: [
				'photo-import-keyboard.spec.js',
				'catch-list-editor.spec.js',
				'session-list-editor.spec.js',
				'gear-card-editor.spec.js',
				'stats-editor.spec.js',
				'creel-credit-editor.spec.js',
				'menu-icons-editor.spec.js',
				FINISH_CATCHES,
				PUBLISH_ALL_READY,
				FILTERS_OFFERED,
				STICKY_HEADER,
			],
		},
		{
			name: 'Filters offered PC',
			use: { ...devices[ 'Desktop Chrome' ] },
			testMatch: FILTERS_OFFERED,
			dependencies: [ 'PC', 'Galaxy S23' ],
		},
		{
			name: 'Filters offered Galaxy S23',
			use: { ...devices[ 'Galaxy S24' ] },
			testMatch: FILTERS_OFFERED,
			dependencies: [ 'Filters offered PC' ],
		},
		{
			name: 'Sticky header PC',
			use: { ...devices[ 'Desktop Chrome' ] },
			testMatch: STICKY_HEADER,
			dependencies: [ 'Filters offered Galaxy S23' ],
		},
		{
			name: 'Finish catches PC',
			use: { ...devices[ 'Desktop Chrome' ] },
			testMatch: FINISH_CATCHES,
			dependencies: [ 'PC', 'Galaxy S23' ],
		},
		{
			name: 'Finish catches Galaxy S23',
			use: { ...devices[ 'Galaxy S24' ] },
			testMatch: FINISH_CATCHES,
			dependencies: [ 'Finish catches PC' ],
		},
		{
			name: 'Publish all ready',
			use: { ...devices[ 'Galaxy S24' ] },
			testMatch: PUBLISH_ALL_READY,
			dependencies: [ 'Finish catches Galaxy S23' ],
		},
	],
} );
