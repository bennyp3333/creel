/**
 * The Catches page: its filters, chips, sorts and Load more, with JavaScript and without, at a
 * PC's size and a phone's. Its tests look at the sample journal's catches of one year, which no
 * other test's catches share, so they hold however many catches the other tests publish.
 *
 * License: GPL-2.0-or-later
 */
import { test, expect } from './fixtures';
import { loadWholePage, spillingSideways } from './layout';

/**
 * The Catches page's cards.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @return {import('@playwright/test').Locator} Its cards.
 */
function cardsOf( page ) {
	return page.locator(
		'.wp-block-creel-catch-list.has-filters .creel-catch-card',
	);
}

/**
 * Opens the filters: on a phone, the sheet the Filters button opens. On a PC they're in view.
 *
 * @param {import('@playwright/test').Page}                               page     The page.
 * @param {boolean}                                                       isMobile Whether it's a phone.
 * @param {(target: import('@playwright/test').Locator) => Promise<void>} press    Clicks, or taps on a touch screen.
 */
async function openFilters( page, isMobile, press ) {
	if ( isMobile ) {
		await press( page.getByRole( 'link', { name: /^Filters/ } ) );
	}
}

/**
 * Ticks a value in one of the filters, opening its dropdown.
 *
 * @param {import('@playwright/test').Page}                               page   The page.
 * @param {(target: import('@playwright/test').Locator) => Promise<void>} press  Clicks, or taps on a touch screen.
 * @param {string}                                                        filter The filter: Species, Location or Year.
 * @param {string}                                                        value  The value's label.
 */
async function pick( page, press, filter, value ) {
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
 * Closes the filters once a change shows its catches: the phone's sheet, or the PC's dropdown.
 *
 * @param {import('@playwright/test').Page}                               page     The page.
 * @param {boolean}                                                       isMobile Whether it's a phone.
 * @param {(target: import('@playwright/test').Locator) => Promise<void>} press    Clicks, or taps on a touch screen.
 */
async function closeFilters( page, isMobile, press ) {
	if ( isMobile ) {
		const show = page.getByRole( 'button', { name: /^Show \d+ catch/ } );
		await press( show );
		await expect( show ).toBeHidden();
	} else {
		await page.keyboard.press( 'Escape' );
		await expect( page.locator( 'details.creel-catch-filter[open]' ) ).toHaveCount( 0 );
	}
}

test.describe( 'The Catches page', () => {
	test.beforeEach( async ( { page, journal } ) => {
		const { url, year } = journal.catchesPage;
		await page.goto( `${ url }?year=${ year }` );
	} );

	test( 'filters by species, with a chip that takes the filter away', async ( {
		page,
		journal,
		isMobile,
		press,
	} ) => {
		const { year, perPage, pike } = journal.catchesPage;
		const cards = cardsOf( page );
		await expect( cards ).toHaveCount( perPage );

		await openFilters( page, isMobile, press );
		await pick( page, press, 'Species', 'Northern Pike' );
		await expect( page ).toHaveURL(
			new RegExp( `\\?species=northern-pike&year=${ year }$` ),
		);
		await expect( cards ).toHaveCount( pike );
		await closeFilters( page, isMobile, press );

		await press( page.getByRole( 'link', { name: 'Remove filter: Northern Pike' } ) );
		await expect( page ).toHaveURL( new RegExp( `\\?year=${ year }$` ) );
		await expect( cards ).toHaveCount( perPage );

		// Back returns to the catches before.
		await page.goBack();
		await expect( page ).toHaveURL( /species=northern-pike/ );
		await expect( cards ).toHaveCount( pike );
	} );

	test( 'filters by location and year, and Clear all takes every filter away', async ( {
		page,
		journal,
		isMobile,
		press,
	} ) => {
		const { url, year, perPage, pike, location } = journal.catchesPage;
		const cards = cardsOf( page );

		await openFilters( page, isMobile, press );
		await pick( page, press, 'Location', location );
		await expect( page ).toHaveURL(
			new RegExp( `\\?location=sample-pike-point&year=${ year }$` ),
		);
		await expect( cards ).toHaveCount( pike );
		await closeFilters( page, isMobile, press );

		await press( page.getByRole( 'link', { name: 'Clear all' } ) );
		await expect( page ).toHaveURL( url );
		await expect( page.locator( '.creel-catch-chip' ) ).toHaveCount( 0 );

		await openFilters( page, isMobile, press );
		await pick( page, press, 'Year', String( year ) );
		await expect( page ).toHaveURL( new RegExp( `\\?year=${ year }$` ) );
		await expect( cards ).toHaveCount( perPage );
		await closeFilters( page, isMobile, press );
		await expect(
			page.getByRole( 'link', { name: `Remove filter: ${ year }` } ),
		).toBeVisible();
	} );

	test( 'offers only the locations the public sees', async ( {
		page,
		journal,
		isMobile,
		press,
	} ) => {
		const { location, hidden } = journal.catchesPage;
		await openFilters( page, isMobile, press );
		await press(
			page.locator( 'details.creel-catch-filter summary', {
				hasText: 'Location',
			} ),
		);

		await expect(
			page.getByRole( 'checkbox', { name: new RegExp( `^${ location }` ) } ),
		).toBeVisible();
		await expect( page.getByText( hidden ) ).toHaveCount( 0 );
	} );

	test( 'sorts the heaviest first, then the unweighed newest first', async ( {
		page,
		journal,
		isMobile,
		press,
	} ) => {
		const { heaviest, weighed, firstUnweighed } = journal.catchesPage;
		await openFilters( page, isMobile, press );
		await page.getByLabel( 'Sort' ).selectOption( { label: 'Heaviest' } );
		await expect( page ).toHaveURL( /sort=heaviest/ );
		await closeFilters( page, isMobile, press );

		const cards = cardsOf( page );
		for ( const [ index, title ] of heaviest.entries() ) {
			await expect(
				cards.nth( index ).getByRole( 'link', { name: title } ),
			).toBeVisible();
		}
		await expect(
			cards.nth( weighed - 1 ).locator( '.creel-catch-card-size' ),
		).toBeVisible();
		await expect(
			cards.nth( weighed ).locator( '.creel-catch-card-size' ),
		).toHaveCount( 0 );
		await expect( cards.nth( weighed ).getByRole( 'link' ) ).toHaveAttribute(
			'href',
			firstUnweighed,
		);
	} );

	test( 'sorts the oldest first', async ( {
		page,
		journal,
		isMobile,
		press,
	} ) => {
		const { oldest } = journal.catchesPage;
		await openFilters( page, isMobile, press );
		await page.getByLabel( 'Sort' ).selectOption( { label: 'Oldest first' } );
		await expect( page ).toHaveURL( /sort=oldest/ );
		await closeFilters( page, isMobile, press );

		await expect( cardsOf( page ).first().getByRole( 'link' ) ).toHaveAttribute(
			'href',
			oldest,
		);
	} );

	test( 'loads more, and Back returns to the same place', async ( {
		page,
		journal,
		press,
	} ) => {
		const { count, perPage } = journal.catchesPage;
		const cards = cardsOf( page );
		const more = page.getByRole( 'link', { name: 'Load more' } );

		await press( more );
		await expect( cards ).toHaveCount( count );
		await expect( page ).toHaveURL( /pages=2/ );
		await expect( more ).toHaveCount( 0 );
		const added = cards.nth( perPage ).getByRole( 'link' );
		await expect( added ).toBeFocused();

		await press( added );
		await page.waitForURL( ( address ) => ! address.search.includes( 'year' ) );
		await page.goBack();
		await expect( page ).toHaveURL( /pages=2/ );
		await expect( cards ).toHaveCount( count );
		await expect( cards.nth( perPage ) ).toBeInViewport();
	} );

	test( 'opens these catches on the map', async ( {
		page,
		journal,
		isMobile,
		press,
	} ) => {
		const { year, mapUrl } = journal.catchesPage;
		await openFilters( page, isMobile, press );
		await pick( page, press, 'Species', 'Northern Pike' );
		await expect( page ).toHaveURL( /species=northern-pike/ );
		await closeFilters( page, isMobile, press );

		await press( page.getByRole( 'link', { name: 'See these on the map →' } ) );
		await expect( page ).toHaveURL(
			`${ mapUrl }?species=northern-pike&year=${ year }`,
		);
	} );

	test( 'on a phone, opens the filters as a full-screen sheet with “Show N catches”', {
		tag: '@phone',
	}, async ( { page, journal, press } ) => {
		const { pike } = journal.catchesPage;

		await press( page.getByRole( 'link', { name: /^Filters/ } ) );
		const sheet = page.getByRole( 'dialog', { name: 'Filters' } );
		await expect( sheet ).toBeVisible();
		const box = await sheet.boundingBox();
		const window = page.viewportSize();
		expect( box ).toEqual( {
			x: 0,
			y: 0,
			width: window.width,
			height: window.height,
		} );

		await pick( page, press, 'Species', 'Northern Pike' );
		// The new catches leave the sheet open, and still a dialog.
		await expect( sheet ).toBeVisible();
		const show = page.getByRole( 'button', { name: `Show ${ pike } catches` } );
		await press( show );
		await expect( sheet ).toBeHidden();

		// Two columns of cards.
		const cards = cardsOf( page );
		const [ first, second, third ] = await Promise.all(
			[ 0, 1, 2 ].map( ( index ) => cards.nth( index ).boundingBox() ),
		);
		expect( second.y ).toBeCloseTo( first.y, 0 );
		expect( second.x ).toBeGreaterThan( first.x + first.width );
		expect( third.x ).toBeCloseTo( first.x, 0 );
	} );

	test( 'on a PC, shows the filters as a row of dropdowns above the cards', {
		tag: '@pc',
	}, async ( { page } ) => {
		await expect( page.getByRole( 'link', { name: /^Filters/ } ) ).toBeHidden();
		for ( const filter of [ 'Species', 'Location', 'Year' ] ) {
			await expect(
				page.locator( 'details.creel-catch-filter summary', { hasText: filter } ),
			).toBeVisible();
		}
		await expect( page.getByLabel( 'Sort' ) ).toBeVisible();
		// Each change shows its catches at once, so there's no button to send the form.
		await expect( page.getByRole( 'button', { name: /^Show/ } ) ).toBeHidden();
	} );

	test( 'spills nothing sideways', async ( { page } ) => {
		await loadWholePage( page );
		expect( await spillingSideways( page ) ).toEqual( [] );
	} );
} );

test.describe( 'The Catches page without JavaScript', () => {
	test.use( { javaScriptEnabled: false } );

	test( 'filters with a form, and its chips and Load more are links', async ( {
		page,
		journal,
		isMobile,
		press,
	} ) => {
		const { url, year, count, perPage, pike } = journal.catchesPage;
		const cards = cardsOf( page );
		await page.goto( `${ url }?year=${ year }` );

		await openFilters( page, isMobile, press );
		await pick( page, press, 'Species', 'Northern Pike' );
		await press( page.getByRole( 'button', { name: 'Show catches' } ) );
		await expect( page ).toHaveURL( /species=northern-pike/ );
		await expect( page ).toHaveURL( new RegExp( `year=${ year }` ) );
		await expect( cards ).toHaveCount( pike );

		await press( page.getByRole( 'link', { name: 'Remove filter: Northern Pike' } ) );
		await expect( page ).toHaveURL( new RegExp( `\\?year=${ year }$` ) );
		await expect( cards ).toHaveCount( perPage );

		await press( page.getByRole( 'link', { name: 'Load more' } ) );
		await expect( page ).toHaveURL( /pages=2#creel-catch-\d+$/ );
		await expect( cards ).toHaveCount( count );
		await expect( cards.nth( perPage ) ).toBeInViewport();

		// Back returns to the first page of catches.
		await page.goBack();
		await expect( page ).toHaveURL( new RegExp( `\\?year=${ year }$` ) );
		await expect( cards ).toHaveCount( perPage );
	} );

	test( 'picks a year and sorts with the form', async ( {
		page,
		journal,
		isMobile,
		press,
	} ) => {
		const { url, year, heaviest } = journal.catchesPage;
		await page.goto( url );

		await openFilters( page, isMobile, press );
		await pick( page, press, 'Year', String( year ) );
		await page.getByLabel( 'Sort' ).selectOption( { label: 'Heaviest' } );
		await press( page.getByRole( 'button', { name: 'Show catches' } ) );
		await expect( page ).toHaveURL(
			new RegExp( `\\?year=${ year }&sort=heaviest$` ),
		);
		await expect(
			cardsOf( page ).first().getByRole( 'link', { name: heaviest[ 0 ] } ),
		).toBeVisible();
	} );
} );
