/**
 * A site without ffmpeg (the fixtures' ffmpeg option), signed in as the site's admin, at a PC's
 * size and a phone's: photo import takes an iPhone's HEVC clip, cleaned in place, and says by it
 * that some browsers can't play it; and it takes a clip the browser plays with a poster drawn in
 * the browser. Each device's clips are made up by tests/browser/sample-journal.php, taken on a day
 * of their own.
 *
 * License: GPL-2.0-or-later
 */

import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { test, expect, catchesOn } from './fixtures';
import { spillingSideways } from './layout';

// Signed in as the site's admin, with the sign-in tests/browser/global-setup.js saved.
test.use( { storageState: process.env.STORAGE_STATE_PATH, ffmpeg: false } );

test.describe( 'Without ffmpeg', () => {
	test( 'photo import takes an HEVC clip, saying by it that some browsers can’t play it', async ( {
		admin,
		page,
		withoutFfmpegSamples,
	} ) => {
		const app = page.locator( '.creel-photo-import' );
		await admin.visitAdminPage( 'edit.php', 'post_type=creel_catch&page=creel-import' );

		// As a phone's or a PC's browser types a MOV, which Playwright doesn't for a path.
		await app.getByLabel( 'Add photos and videos' ).setInputFiles( {
			name: path.basename( withoutFfmpegSamples.hevc ),
			mimeType: 'video/quicktime',
			buffer: await readFile( withoutFfmpegSamples.hevc ),
		} );

		await expect( app.locator( '.creel-import-summary p' ) ).toHaveText( '1 file added · 1 needs a look' );
		const row = app
			.getByRole( 'list', { name: 'Files that need a look' } )
			.getByRole( 'listitem' )
			.filter( { hasText: 'creel-import-hevc.mov' } );
		await expect( row ).toContainText( '✓ In catch 1' );
		await expect( row ).toContainText(
			'Some browsers, such as Edge on Windows without a paid extension, can’t play this clip. To record clips every browser plays, set your iPhone’s Camera › Formats to Most Compatible.',
		);
		expect( await spillingSideways( page, '.creel-photo-import' ) ).toEqual( [] );
	} );

	test( 'photo import takes a clip with its poster drawn in the browser', async ( {
		admin,
		page,
		requestUtils,
		withoutFfmpegSamples,
	} ) => {
		const app = page.locator( '.creel-photo-import' );
		await admin.visitAdminPage( 'edit.php', 'post_type=creel_catch&page=creel-import' );

		await app.getByLabel( 'Add photos and videos' ).setInputFiles( withoutFfmpegSamples.clip );

		// The clip is in once its poster is.
		await expect( app.locator( '.creel-import-summary p' ) ).toHaveText( '1 file added' );
		const clip = ( await catchesOn( requestUtils, withoutFfmpegSamples.day ) )
			.flatMap( ( made ) => made.files )
			.find( ( file ) => file.url.includes( 'creel-import-clip' ) );
		const poster = await page.evaluate( async ( url ) => {
			const image = new window.Image();
			image.src = url;
			await image.decode();
			return { width: image.naturalWidth, height: image.naturalHeight };
		}, clip.poster );
		expect(
			poster.height,
			'The poster is the upright clip\'s frame, not creel\'s wide placeholder.',
		).toBeGreaterThan( poster.width );
	} );
} );
