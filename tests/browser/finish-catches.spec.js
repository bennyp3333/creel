/**
 * Finish catches, signed in as the site's admin, on a PC and then on a phone, once every other
 * browser test is done (see playwright.config.mjs), as it lists every unpublished catch: the list,
 * oldest first, with what each catch is missing and the menu's count bubble; Go through all, which
 * steps down it on Fill in's screen; the way back to it from the keyboard; and a catch published
 * there, with its draft fishing session, leaving it. Each device has its own drafts, made up by tests/browser/sample-journal.php
 * and caught long before any other catch. Publish all ready is in finish-catches-publish.spec.js.
 *
 * License: GPL-2.0-or-later
 */

import { test, expect, catchesOn, dayOf, numberIn, openFinishCatches, whenOf } from './fixtures';
import { spillingSideways } from './layout';

// Signed in as the site's admin, as in photo-import.spec.js.
test.use( { storageState: process.env.STORAGE_STATE_PATH } );

test.describe( 'Finish catches', () => {
	let app, rows, goThrough, bubbles;

	test.beforeEach( async ( { admin, page } ) => {
		( { app, rows, goThrough, bubbles } = await openFinishCatches( page, admin ) );
	} );

	test( 'lists every unpublished catch, oldest first, with what each is missing', async ( {
		page,
		requestUtils,
		finishSamples,
	} ) => {
		const count = await numberIn( goThrough );
		const day = dayOf( finishSamples.day );
		const noSpecies = rows.filter( { hasText: `${ day }, 6:00 AM` } );
		const ready = rows.filter( { hasText: `${ day }, 7:00 AM` } );
		const noDate = rows.filter( { hasText: finishSamples.noDateSpecies } );

		await test.step( 'A row for each, and a count bubble on the menu', async () => {
			await expect( rows ).toHaveCount( count );
			await expect( bubbles ).toHaveText( [ String( count ), String( count ) ] );
			expect( await spillingSideways( page, '.creel-photo-import' ) ).toEqual( [] );
		} );

		await test.step( 'Each row: its cover, species, date and time, and Ready or what it needs', async () => {
			await expect( noSpecies ).toContainText( 'No species yet' );
			await expect( noSpecies.locator( '.creel-import-finish-status' ) ).toHaveText( 'Needs a species' );
			await expect( ready ).toContainText( 'Rock Bass' );
			await expect( ready.locator( '.creel-import-finish-status' ) ).toHaveText( 'Ready' );
			await expect( noDate ).toContainText( 'No date yet' );
			await expect( noDate.locator( '.creel-import-finish-status' ) ).toHaveText( 'Needs a date' );
			for ( const row of [ noSpecies, ready, noDate ] ) {
				await expect( row.locator( 'img' ) ).toHaveAttribute( 'src', /\.jpg$/ );
			}
		} );

		await test.step( 'Oldest first, as the catches route lists them', async () => {
			const texts = await rows.allTextContents();
			const at = ( text ) => texts.findIndex( ( each ) => each.includes( text ) );
			expect( at( `${ day }, 6:00 AM` ) ).toBeLessThan( at( `${ day }, 7:00 AM` ) );
			expect( at( `${ day }, 7:00 AM` ) ).toBeLessThan( at( finishSamples.noDateSpecies ) );

			expect( count, 'The route is read a page of 100 at a time.' ).toBeLessThan( 100 );
			const listed = await requestUtils.rest( {
				path: '/wp/v2/catches',
				params: {
					context: 'edit',
					status: 'draft,pending',
					orderby: 'date',
					order: 'asc',
					per_page: 100,
				},
			} );
			const covers = await rows.evaluateAll( ( buttons ) =>
				buttons.map( ( button ) => button.querySelector( 'img' )?.getAttribute( 'src' ) ?? '' ),
			);
			expect( covers ).toEqual( listed.map( ( each ) => each.cover ) );
		} );
	} );

	test( 'goes through the list on Fill in, where a catch published leaves it', async ( {
		page,
		press,
		requestUtils,
		finishSamples,
	} ) => {
		const count = await numberIn( goThrough );
		// The first two catches' when lines, from the catches route, which lists them as the list does.
		const whens = (
			await requestUtils.rest( {
				path: '/wp/v2/catches',
				params: {
					context: 'edit',
					status: 'draft,pending',
					orderby: 'date',
					order: 'asc',
					per_page: 2,
					_fields: 'local_date,local_time',
				},
			} )
		).map( ( each ) =>
			each.local_date ? whenOf( each.local_date, each.local_time.slice( 0, 5 ) ) : 'No date yet',
		);
		const day = dayOf( finishSamples.day );
		const top = app.getByRole( 'navigation', { name: 'Finish catches' } );
		const back = top.getByRole( 'button', { name: '‹ Finish catches' } );
		const when = app.locator( '.creel-import-when' );
		const next = app.getByRole( 'button', { name: 'Next ›' } );
		const species = app.getByRole( 'combobox', { name: 'Species' } );
		const publish = app.getByRole( 'button', { name: 'Publish', exact: true } );

		await test.step( 'Go through all opens the first catch, with its place in the list over it', async () => {
			await press( goThrough );
			await expect( top ).toContainText( `1 of ${ count }` );
			await expect( back ).toBeVisible();
			await expect( app.getByRole( 'navigation', { name: 'Photo import steps' } ) ).toHaveCount( 0 );
			await expect( when ).toContainText( whens[ 0 ] );
			expect( await spillingSideways( page, '.creel-photo-import' ) ).toEqual( [] );
		} );

		await test.step( 'Next goes down the list, and ‹ Finish catches goes back to it', async () => {
			await press( next );
			await expect( top ).toContainText( `2 of ${ count }` );
			await expect( when ).toContainText( whens[ 1 ] );
			await press( back );
			await expect( rows ).toHaveCount( count );
		} );

		await test.step( 'From the keyboard: back on the list, the catch shown last has the focus', async () => {
			await expect( rows.nth( 1 ) ).toBeFocused();
			await page.keyboard.press( 'Enter' );
			await expect( top ).toContainText( `2 of ${ count }` );
			await back.focus();
			await page.keyboard.press( 'Enter' );
			await expect( rows.nth( 1 ) ).toBeFocused();
		} );

		await test.step( 'A catch opened from the list and published there leaves it', async () => {
			const texts = await rows.allTextContents();
			const place = texts.findIndex( ( each ) => each.includes( `${ day }, 6:00 AM` ) ) + 1;
			await press( rows.filter( { hasText: `${ day }, 6:00 AM` } ) );
			await expect( top ).toContainText( `${ place } of ${ count }` );
			await expect( app.getByText( 'Needs a species', { exact: true } ) ).toBeVisible();
			await species.fill( 'Rock Bass' );
			await press( app.getByRole( 'option', { name: /^Rock Bass/ } ).first() );
			// Its fishing session is a draft, so Publish offers to publish it too.
			const withSession = app.getByRole( 'checkbox', { name: 'Also publish its fishing session' } );
			await expect( withSession ).toBeChecked();
			await press( publish );
			await expect( app.getByText( '✓ Published' ) ).toBeVisible();
			await expect( withSession ).toHaveCount( 0 );
			const [ published ] = await catchesOn( requestUtils, finishSamples.day );
			expect( published.status ).toBe( 'publish' );
			const session = await requestUtils.rest( {
				path: `/wp/v2/sessions/${ published.session }`,
				params: { context: 'edit', _fields: 'status' },
			} );
			expect( session.status, 'Its session is published with it.' ).toBe( 'publish' );

			await press( back );
			await expect( rows ).toHaveCount( count - 1 );
			await expect( rows.filter( { hasText: `${ day }, 6:00 AM` } ) ).toHaveCount( 0 );
			await expect( goThrough ).toHaveText( `Go through all ${ count - 1 }` );
			await expect( bubbles, 'The bubbles follow the list.' ).toHaveText( [
				String( count - 1 ),
				String( count - 1 ),
			] );
		} );

		await test.step( 'The last catch\'s Next goes back to the list', async () => {
			await press( rows.last() );
			await expect( top ).toContainText( `${ count - 1 } of ${ count - 1 }` );
			await press( next );
			await expect( rows ).toHaveCount( count - 1 );
		} );
	} );
} );
