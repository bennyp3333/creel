/**
 * The Gear page as a visitor sees it, on WordPress's default block theme: on a phone, its combo
 * cards and compartments start folded to one line, each opening on a tap; on a PC they all start
 * open. Either way, nothing spills sideways. On a PC, its shop links are chips in the card style
 * picked on the block, which WordPress prints on each of its cards: it's put on the page in the
 * browser, so the page stays as it is for other tests.
 *
 * The sample journal's gear is one combo, a bait and a piece of terminal tackle, all on its full
 * catch: so Baits and Terminal tackle are a compartment each, and each shows its catch count.
 *
 * License: GPL-2.0-or-later
 */
import { test, expect } from './fixtures';
import {
	CARD_STYLES,
	controlsOutOfStyle,
	loadWholePage,
	pickCardStyle,
	spillingSideways,
} from './layout';

test.describe( 'The Gear page', () => {
	test( 'starts with its combo cards and compartments folded, each opening on a tap @phone', async ( {
		page,
		journal,
		press,
	} ) => {
		await page.goto( journal.gearPage.url );
		const list = page.locator( '.wp-block-creel-gear-list' );
		const combo = list.locator( 'details.creel-gear-combo' );
		const baits = list
			.locator( 'details.creel-gear-compartment' )
			.filter( { has: page.locator( 'summary', { hasText: 'Baits' } ) } );

		for ( const box of await list.locator( 'details' ).all() ) {
			await expect( box ).not.toHaveAttribute( 'open' );
		}
		await expect( combo.locator( 'summary' ) ).toContainText( journal.gear.combo );
		await expect( combo.getByText( journal.gear.rod ) ).toBeHidden();
		await expect( baits.locator( 'summary' ) ).toContainText( '1' );
		await expect( baits.getByText( journal.gear.bait ) ).toBeHidden();
		expect( await spillingSideways( page, 'main' ) ).toEqual( [] );

		await press( baits.locator( 'summary' ) );
		await expect( baits ).toHaveAttribute( 'open', '' );
		await expect( baits.getByText( journal.gear.bait ) ).toBeVisible();
		await expect( baits.getByText( /^\d+ catch(es)?$/ ) ).toBeVisible();

		await press( combo.locator( 'summary' ) );
		await expect( combo ).toHaveAttribute( 'open', '' );
		await expect( combo.getByText( journal.gear.rod ) ).toBeVisible();
		expect( await spillingSideways( page, 'main' ) ).toEqual( [] );

		// The combo folds again from the chevron left in its corner.
		await press( combo.locator( 'summary' ) );
		await expect( combo ).not.toHaveAttribute( 'open' );
	} );

	test( 'starts with everything open @pc', async ( { page, journal } ) => {
		await page.goto( journal.gearPage.url );
		await loadWholePage( page );
		const list = page.locator( '.wp-block-creel-gear-list' );

		await expect( list ).toHaveClass( /\balignwide\b/ );
		for ( const box of await list.locator( 'details' ).all() ) {
			await expect( box ).toHaveAttribute( 'open', '' );
		}
		for ( const name of [ journal.gear.rod, journal.gear.bait, journal.gear.tackle ] ) {
			await expect( list.getByText( name ) ).toBeVisible();
		}
		expect( await spillingSideways( page, 'main' ) ).toEqual( [] );
	} );

	test( 'draws its shop links as chips in the card style picked on the block @pc', async ( {
		page,
		journal,
	} ) => {
		await page.goto( journal.gearPage.url );
		await loadWholePage( page );
		const list = page.locator( '.wp-block-creel-gear-list' );
		// The combo's line and the bait have one each.
		const cards = list.locator( '.creel-card' ).filter( { has: page.locator( '.creel-chip' ) } );
		await expect( cards ).toHaveCount( 2 );

		for ( const style of CARD_STYLES ) {
			for ( const box of [ list, ...( await list.locator( '.creel-card' ).all() ) ] ) {
				await pickCardStyle( box, style );
			}
			for ( const card of await cards.all() ) {
				expect( await controlsOutOfStyle( card, '.creel-chip', '.creel-chip', style ), style ).toEqual( [] );
			}
			expect( await spillingSideways( page, 'main' ), style ).toEqual( [] );
		}
	} );
} );
