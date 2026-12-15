/**
 * Photo import's Groups step at a phone's size, signed in as the site's admin: the angler splits,
 * joins and moves files between catches while they upload, switches the day's fishing session,
 * and moving on to Fill in makes those catches and sessions on the site. The files are made up,
 * with fake GPS, by tests/browser/sample-journal.php, taken on a day of their own that already
 * holds a fishing session. playwright.config.mjs runs it on the phone only.
 *
 * License: GPL-2.0-or-later
 */
/* eslint-disable react-hooks/rules-of-hooks -- A Playwright fixture's use() isn't React's. */

import { test, expect } from './fixtures';
import { spillingSideways } from './layout';

// Signed in as the site's admin, as in photo-import.spec.js.
test.use( {
	storageState: async ( { requestUtils }, use ) => {
		const { cookies } = await requestUtils.setupRest();
		await use( { cookies, origins: [] } );
	},
} );

test.describe( 'Photo import: Groups', () => {
	test( 'fixes the groups and settles the day\'s fishing sessions, then makes them on moving on', async ( {
		admin,
		page,
		press,
		requestUtils,
		groupsSamples,
	} ) => {
		const app = page.locator( '.creel-photo-import' );
		const catches = app.getByRole( 'group', { name: /^Catch \d+$/ } );
		const catchBox = ( number ) => app.getByRole( 'group', { name: `Catch ${ number }`, exact: true } );
		const existing = `Add to “${ groupsSamples.session.title }”`;
		const day = app.getByRole( 'group', { name: 'Fishing session', exact: true } );
		const second = app.getByRole( 'group', { name: 'Second fishing session starts here' } );
		// A switch's radios hide under their labels, which take the taps.
		const choice = ( session, name ) => session.getByText( name, { exact: true } );
		const chosen = ( session, name ) => session.getByRole( 'radio', { name, exact: true } );

		await test.step( 'Groups opens while the files upload', async () => {
			await admin.visitAdminPage( 'edit.php', 'post_type=creel_catch&page=creel-import' );
			await app.getByLabel( 'Add photos and videos' ).setInputFiles( groupsSamples.paths );
			await press( app.getByRole( 'button', { name: 'Next: groups ›' } ) );
			const steps = app.getByRole( 'navigation', { name: 'Photo import steps' } );
			await expect( steps.locator( '[aria-current="step"]' ) ).toHaveText( /Groups/ );
		} );

		await test.step( 'A timeline of the day: a box for each catch, a row for each file', async () => {
			await expect( catches ).toHaveCount( 3 );
			await expect( catchBox( 1 ) ).toContainText( '3 files' );
			await expect( catchBox( 1 ) ).toContainText( '3 min later' );
			await expect( catchBox( 3 ) ).toContainText( 'Video, 0:02' );
			await expect( catchBox( 3 ) ).toContainText( 'from the video above' );
			await expect( chosen( day, existing ) ).toBeChecked();
			expect( await spillingSideways( page, '.creel-photo-import' ) ).toEqual( [] );
		} );

		await test.step( '"✂ Split here" cuts a catch in two', async () => {
			await press( catchBox( 1 ).getByRole( 'button', { name: '✂ Split here' } ).nth( 1 ) );
			await expect( catches ).toHaveCount( 4 );
			await expect( catchBox( 1 ) ).toContainText( '2 files' );
			await expect( catchBox( 2 ) ).toContainText( '1 file' );
		} );

		await test.step( '"Join" merges two catches', async () => {
			await press( app.getByRole( 'button', { name: 'Join' } ).first() );
			await expect( catches ).toHaveCount( 3 );
			await expect( catchBox( 1 ) ).toContainText( '3 files' );
		} );

		await test.step( '⋯ moves a file to the previous catch', async () => {
			await press(
				catchBox( 2 ).getByRole( 'button', { name: 'Move or delete creel-import-4.jpg' } ),
			);
			await press( page.getByRole( 'menuitem', { name: 'Move to previous catch' } ) );
			await expect( catches ).toHaveCount( 2 );
			await expect( catchBox( 1 ) ).toContainText( '4 files' );
		} );

		await test.step( 'The session switch, and a second session', async () => {
			await press( choice( day, 'None' ) );
			await expect( chosen( day, 'None' ) ).toBeChecked();
			await expect( app.getByRole( 'button', { name: 'Second session starts here' } ) ).toHaveCount( 0 );
			await press( choice( day, existing ) );
			await expect( chosen( day, existing ) ).toBeChecked();
			await press( app.getByRole( 'button', { name: 'Second session starts here' } ) );
			await expect( chosen( second, 'New' ) ).toBeChecked();
			await expect( chosen( second, existing ) ).not.toBeChecked();
			expect( await spillingSideways( page, '.creel-photo-import' ) ).toEqual( [] );
		} );

		await test.step( 'Moving on makes the catches and sessions shown', async () => {
			const next = app.getByRole( 'button', { name: 'Next: fill in 2 catches ›' } );
			await expect( next ).toBeEnabled( { timeout: 120_000 } );
			await press( next );
			await expect( app.getByText( '2 catches are ready to fill in.', { exact: false } ) ).toBeVisible();

			const [ morning, afternoon ] = await Promise.all(
				[ 1, 2 ].map( async ( number ) => {
					const href = await app.getByRole( 'link', { name: `Catch ${ number }`, exact: true } ).getAttribute( 'href' );

					return requestUtils.rest( {
						path: `/wp/v2/catches/${ new URL( href, 'https://creel.example' ).searchParams.get( 'post' ) }`,
						params: { context: 'edit' },
					} );
				} ),
			);
			expect( morning.media ).toHaveLength( 4 );
			expect( morning.local_date ).toBe( groupsSamples.day );
			expect( morning.local_time ).toMatch( /^06:00/ );
			expect( morning.session ).toBe( groupsSamples.session.id );
			expect( afternoon.media ).toHaveLength( 2 );
			expect( afternoon.session ).not.toBe( 0 );
			expect( afternoon.session ).not.toBe( groupsSamples.session.id );
		} );
	} );
} );
