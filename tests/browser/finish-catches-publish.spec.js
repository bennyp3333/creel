/**
 * Finish catches' Publish all ready, signed in as the site's admin on a phone. It publishes every
 * catch that has a species and a date, so it runs once, after every other browser test (see
 * playwright.config.mjs). The sample journal's drafts for Finish catches include one ready on each
 * device's day (see tests/browser/sample-journal.php).
 *
 * License: GPL-2.0-or-later
 */
/* eslint-disable react-hooks/rules-of-hooks -- A Playwright fixture's use() isn't React's. */

import { test, expect, catchesOn, numberIn, openFinishCatches } from './fixtures';

// Signed in as the site's admin, as in photo-import.spec.js.
test.use( {
	storageState: async ( { requestUtils }, use ) => {
		const { cookies } = await requestUtils.setupRest();
		await use( { cookies, origins: [] } );
	},
} );

test( 'publishes every ready catch at once, asking once', async ( {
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
	const asked = [];
	page.on( 'dialog', ( dialog ) => {
		asked.push( dialog.message() );
		return 1 === asked.length ? dialog.dismiss() : dialog.accept();
	} );

	await test.step( 'It asks first, and No publishes nothing', async () => {
		await press( publishReady );
		await expect.poll( () => asked.length ).toBe( 1 );
		expect( asked[ 0 ] ).toBe( `Publish ${ ready } catches? Visitors will see them on your site.` );
		await expect( publishReady ).toHaveText( `Publish all ready (${ ready })` );
		await expect( rows ).toHaveCount( count );
	} );

	await test.step( 'Yes publishes them all, asking nothing more', async () => {
		await press( publishReady );
		await expect( app.getByText( `${ ready } catches published.` ) ).toBeVisible( { timeout: 60_000 } );
		expect( asked ).toHaveLength( 2 );
		await expect( rows ).toHaveCount( count - ready );
		await expect( list.locator( '.creel-import-finish-status.is-ready' ) ).toHaveCount( 0 );
		await expect( publishReady ).toHaveText( 'Publish all ready (0)' );
		await expect( publishReady ).toBeDisabled();
		for ( const species of Object.values( journal.finish.species ) ) {
			await expect( rows.filter( { hasText: species } ) ).toContainText( 'Needs a date' );
		}
		await expect( bubbles ).toHaveText( [ String( count - ready ), String( count - ready ) ] );

		for ( const day of Object.values( journal.finish.days ) ) {
			const readyOne = ( await catchesOn( requestUtils, day ) ).find( ( each ) =>
				each.local_time.startsWith( '07:00' ),
			);
			expect( readyOne.status, `${ day }'s ready draft is published.` ).toBe( 'publish' );
		}
	} );
} );
