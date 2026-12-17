/**
 * Photo import's Upload screen while a file is on its way over a slow connection, signed in as the
 * site's admin: the file's stage bar reaches uploading and fills as the bytes go, not all at once
 * when the server answers. The page is left before the file arrives, so it never makes a catch.
 *
 * License: GPL-2.0-or-later
 */
import { randomBytes } from 'node:crypto';
import { test, expect } from './fixtures';

// Signed in as the site's admin, as in photo-import.spec.js.
test.use( { storageState: process.env.STORAGE_STATE_PATH } );

/**
 * How fast the connection sends, in bytes a second: the file takes about six seconds.
 */
const UPLOAD_SPEED = 256 * 1024;

test( "a file's stage bar fills as its bytes go", async ( { admin, page } ) => {
	await admin.visitAdminPage( 'edit.php', 'post_type=creel_catch&page=creel-import' );
	const chrome = await page.context().newCDPSession( page );
	await chrome.send( 'Network.enable' );
	await chrome.send( 'Network.emulateNetworkConditions', {
		offline: false,
		latency: 0,
		downloadThroughput: -1,
		uploadThroughput: UPLOAD_SPEED,
	} );

	// A JPEG's first bytes, then noise: no time or camera ID, so creel never has it already.
	const name = `creel-progress-${ Date.now() }.jpg`;
	await page
		.locator( '.creel-photo-import' )
		.getByLabel( 'Add photos and videos' )
		.setInputFiles( {
			name,
			mimeType: 'image/jpeg',
			buffer: Buffer.concat( [
				Buffer.from( [ 0xff, 0xd8, 0xff, 0xe0 ] ),
				randomBytes( 1.5 * 1024 * 1024 ),
			] ),
		} );

	const bar = page.getByRole( 'progressbar', { name: `Upload of ${ name }` } );
	await expect( bar ).toHaveAttribute( 'aria-valuetext', /^Uploading: \d+%$/, {
		timeout: 30_000,
	} );
	await expect
		.poll( async () => Number( await bar.getAttribute( 'aria-valuenow' ) ) )
		.toBeGreaterThan( 0 );
	expect( Number( await bar.getAttribute( 'aria-valuenow' ) ) ).toBeLessThan( 100 );
	// Waiting and checking are done, and uploading fills.
	await expect( bar.locator( '.creel-import-stage.is-done' ) ).toHaveCount( 2 );
	await expect( bar.locator( '.creel-import-stage-fill' ) ).toBeVisible();

	await page.close( { runBeforeUnload: false } );
} );
