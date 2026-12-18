/**
 * Finish catches' Publish all ready, signed in as the site's admin on a phone. It publishes every
 * catch that has a species and a date, and their draft fishing sessions, so it runs once, after
 * every other browser test (see playwright.config.mjs). The sample journal's drafts for Finish
 * catches include one ready on each device's day, each in a draft session of its own, the phone's
 * with no date (see tests/browser/sample-journal.php).
 *
 * License: GPL-2.0-or-later
 */

import { test, expect, catchesOn, numberIn, openFinishCatches } from './fixtures';

// Signed in as the site's admin, as in photo-import.spec.js.
test.use( { storageState: process.env.STORAGE_STATE_PATH } );

test( 'publishes every ready catch at once, asking once, with their fishing sessions', async ( {
	page,
	press,
	requestUtils,
	journal,
	admin,
} ) => {
	const { app, list, rows, goThrough, publishReady, bubbles } = await openFinishCatches(
		page,
		admin,
	);
	const count = await numberIn( goThrough );
	const ready = await numberIn( publishReady );
	expect( ready, 'Each device\'s ready draft is waiting.' ).toBeGreaterThanOrEqual( 2 );
	const dialog = page.getByRole( 'dialog', { name: 'Publish all ready' } );
	const withSessions = dialog.getByRole( 'checkbox', {
		name: 'Also publish their fishing sessions',
	} );

	await test.step( 'It asks first, and Cancel publishes nothing', async () => {
		await press( publishReady );
		await expect( dialog ).toContainText(
			`Publish ${ ready } catches? Visitors will see them on your site.`,
		);
		await expect( withSessions, 'Their fishing sessions are drafts.' ).toBeChecked();
		await press( dialog.getByRole( 'button', { name: 'Cancel' } ) );
		await expect( dialog ).toBeHidden();
		await expect( publishReady ).toHaveText( `Publish all ready (${ ready })` );
		await expect( rows ).toHaveCount( count );
	} );

	await test.step( 'Publish publishes them all and their fishing sessions, asking nothing more', async () => {
		await press( publishReady );
		await expect( withSessions ).toBeChecked();
		await press( dialog.getByRole( 'button', { name: 'Publish', exact: true } ) );
		await expect( dialog ).toBeHidden();
		const outcome = app.getByText( `${ ready } catches published.` );
		await expect( outcome ).toBeVisible( { timeout: 60_000 } );
		await expect( outcome ).toContainText( /fishing sessions? published\./ );
		await expect( outcome, 'A session with no date stays a draft, and the screen says so.' ).toContainText(
			/fishing sessions? stays? (a draft|drafts): .*A fishing session needs a date to be published\./,
		);
		await expect( rows ).toHaveCount( count - ready );
		await expect( list.locator( '.creel-import-finish-status.is-ready' ) ).toHaveCount( 0 );
		await expect( publishReady ).toHaveText( 'Publish all ready (0)' );
		await expect( publishReady ).toBeDisabled();
		for ( const species of Object.values( journal.finish.species ) ) {
			await expect( rows.filter( { hasText: species } ) ).toContainText( 'Needs a date' );
		}
		await expect( bubbles ).toHaveText( [ String( count - ready ), String( count - ready ) ] );

		// Each device's ready draft's fishing session, by device.
		const sessions = {};
		for ( const [ device, day ] of Object.entries( journal.finish.days ) ) {
			const readyOne = ( await catchesOn( requestUtils, day ) ).find( ( each ) =>
				each.local_time.startsWith( '07:00' ),
			);
			expect( readyOne.status, `${ day }'s ready draft is published.` ).toBe( 'publish' );
			sessions[ device ] = (
				await requestUtils.rest( {
					path: `/wp/v2/sessions/${ readyOne.session }`,
					params: { context: 'edit', _fields: 'status' },
				} )
			).status;
		}
		const { [ journal.finish.undated ]: undated, ...dated } = sessions;
		expect( undated, 'A session with no date stays a draft.' ).toBe( 'draft' );
		expect( Object.values( dated ), 'The others are published with their catches.' ).toEqual( [ 'publish' ] );
	} );
} );
