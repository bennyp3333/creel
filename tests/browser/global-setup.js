/**
 * Signs in as the site's admin once, before any test runs, and saves the sign-in where
 * STORAGE_STATE_PATH says, as WordPress's own Playwright settings do. The tests that need the admin
 * are handed that file, and each worker's test utilities read it, so no test signs in.
 *
 * WordPress keeps a user's sign-ins together in one value, which each sign-in reads and writes back
 * whole: two at once, from two workers, can drop one, and that test's pages are then refused.
 *
 * License: GPL-2.0-or-later
 */
import { request } from '@playwright/test';
import { RequestUtils } from '@wordpress/e2e-test-utils-playwright';

/**
 * Signs in and saves the sign-in.
 *
 * @param {import('@playwright/test').FullConfig} config Playwright's settings.
 * @return {Promise<void>}
 */
export default async function globalSetup( config ) {
	const requestContext = await request.newContext( {
		baseURL: config.projects[ 0 ].use.baseURL,
	} );
	const requestUtils = new RequestUtils( requestContext, {
		storageStatePath: process.env.STORAGE_STATE_PATH,
	} );
	await requestUtils.setupRest();
	await requestContext.dispose();
}
