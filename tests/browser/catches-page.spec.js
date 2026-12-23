/**
 * The Catches page: its filters, chips, sorts and Load more, with JavaScript and without, at a
 * PC's size and a phone's, the filters and Load more in each card style. Its tests look at the
 * sample journal's catches of one year, which no other test's catches share, so they hold however
 * many catches the other tests publish. The Sun, Moon and Month filters' tests look at the map's
 * six trout, of another year, all caught in July: three at dawn, two by day and one at night; four
 * under a waning gibbous moon and two in its last quarter, the one at night among them.
 *
 * License: GPL-2.0-or-later
 */
import {
	test,
	expect,
	catchesPageCards as cardsOf,
	openFilters,
	pickFilter as pick,
} from './fixtures';
import {
	loadWholePage,
	spillingSideways,
	CARD_STYLES,
	ICON_STYLE_PROPERTIES,
	PIN,
	chipInNarrowLine,
	pickCardStyle,
	putInIconStyle,
	controlsOutOfStyle,
	iconsOutOfStyle,
} from './layout';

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

	test( 'sorts the biggest first, by weight weighed or estimated, then the rest newest first', async ( {
		page,
		journal,
		isMobile,
		press,
	} ) => {
		const { biggest, sized, firstUnsized } = journal.catchesPage;
		await openFilters( page, isMobile, press );
		await page.getByLabel( 'Sort' ).selectOption( { label: 'Biggest' } );
		await expect( page ).toHaveURL( /sort=biggest/ );
		await closeFilters( page, isMobile, press );

		const cards = cardsOf( page );
		for ( const [ index, title ] of biggest.entries() ) {
			await expect(
				cards.nth( index ).getByRole( 'link', { name: title } ),
			).toBeVisible();
		}
		await expect(
			cards.first().locator( '.creel-catch-card-size' ),
		).toContainText( '~' );
		await expect(
			cards.nth( sized - 1 ).locator( '.creel-catch-card-size' ),
		).toBeVisible();
		await expect(
			cards.nth( sized ).locator( '.creel-catch-card-size' ),
		).toHaveCount( 0 );
		await expect( cards.nth( sized ).getByRole( 'link' ) ).toHaveAttribute(
			'href',
			firstUnsized,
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

		await press( page.getByRole( 'link', { name: 'See these on the map' } ) );
		await expect( page ).toHaveURL(
			`${ mapUrl }?species=northern-pike&year=${ year }`,
		);
	} );

	test( 'filters by sun stage and moon phase, with chips, and carries them to the Map page and back', async ( {
		page,
		journal,
		isMobile,
		press,
	} ) => {
		const { url } = journal.catchesPage;
		const { year, url: mapUrl } = journal.map;
		const cards = cardsOf( page );
		await page.goto( `${ url }?year=${ year }` );

		await openFilters( page, isMobile, press );
		await pick( page, press, 'Sun', 'Dawn' );
		await expect( page ).toHaveURL( new RegExp( `\\?year=${ year }&sun=dawn$` ) );
		await expect( cards ).toHaveCount( 3 );
		await pick( page, press, 'Sun', 'Night' );
		await pick( page, press, 'Moon', 'Last quarter' );
		await expect( page ).toHaveURL(
			new RegExp( `\\?year=${ year }&sun=dawn&sun=night&moon=last-quarter$` ),
		);
		await expect( cards ).toHaveCount( 1 );
		await closeFilters( page, isMobile, press );

		await press( page.getByRole( 'link', { name: 'Remove filter: Last quarter' } ) );
		await expect( page ).toHaveURL(
			new RegExp( `\\?year=${ year }&sun=dawn&sun=night$` ),
		);
		await expect( cards ).toHaveCount( 4 );

		await press( page.getByRole( 'link', { name: 'See these on the map' } ) );
		await expect( page ).toHaveURL(
			`${ mapUrl }?year=${ year }&sun=dawn&sun=night`,
		);
		const total = page.locator( '.creel-catch-total-count' );
		await expect( total ).toHaveText( '4 catches on the map' );
		await openFilters( page, isMobile, press );
		await pick( page, press, 'Moon', 'Last quarter' );
		await expect( page ).toHaveURL(
			`${ mapUrl }?year=${ year }&sun=dawn&sun=night&moon=last-quarter`,
		);
		await expect( total ).toHaveText( '1 catch on the map' );

		await press( page.getByRole( 'link', { name: 'List them' } ) );
		await expect( page ).toHaveURL(
			`${ url }?year=${ year }&sun=dawn&sun=night&moon=last-quarter`,
		);
		await expect( cards ).toHaveCount( 1 );
	} );

	test( 'filters by month, with a chip of its own beside the years’, and carries it to the Map page and back', async ( {
		page,
		journal,
		isMobile,
		press,
	} ) => {
		const { url, year: may, perPage } = journal.catchesPage;
		const { year: july, url: mapUrl } = journal.map;
		const years = `year=${ may }&year=${ july }`;
		const cards = cardsOf( page );
		// The Catches page's catches, all from May, and the map's trout, all from July.
		await page.goto( `${ url }?${ years }` );
		await expect( cards ).toHaveCount( perPage );

		await openFilters( page, isMobile, press );
		await pick( page, press, 'Month', 'July' );
		await expect( page ).toHaveURL( new RegExp( `\\?${ years }&month=7$` ) );
		await expect( cards ).toHaveCount( 6 );
		await closeFilters( page, isMobile, press );
		await expect(
			page.getByRole( 'link', { name: `Remove filter: ${ july }` } ),
		).toBeVisible();
		await expect(
			page.getByRole( 'link', { name: 'Remove filter: July' } ),
		).toBeVisible();

		await press( page.getByRole( 'link', { name: 'See these on the map' } ) );
		await expect( page ).toHaveURL( `${ mapUrl }?${ years }&month=7` );
		await expect( page.locator( '.creel-catch-total-count' ) ).toHaveText(
			'6 catches on the map',
		);
		await openFilters( page, isMobile, press );
		const month = page
			.locator( 'details.creel-catch-filter' )
			.filter( { has: page.locator( 'summary', { hasText: 'Month' } ) } );
		await press( month.locator( 'summary' ) );
		await expect(
			month.getByRole( 'checkbox', { name: /^July/ } ),
		).toBeChecked();

		await press( page.getByRole( 'link', { name: 'List them' } ) );
		await expect( page ).toHaveURL( `${ url }?${ years }&month=7` );
		await expect( cards ).toHaveCount( 6 );

		await press( page.getByRole( 'link', { name: 'Remove filter: July' } ) );
		await expect( page ).toHaveURL( new RegExp( `\\?${ years }$` ) );
		await expect( cards ).toHaveCount( perPage );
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
		for ( const filter of [ 'Species', 'Location', 'Year', 'Month', 'Sun', 'Moon' ] ) {
			await expect(
				page.locator( 'details.creel-catch-filter summary', { hasText: filter } ),
			).toBeVisible();
		}
		await expect( page.getByLabel( 'Sort' ) ).toBeVisible();
		// Each change shows its catches at once, so there's no button to send the form.
		await expect( page.getByRole( 'button', { name: /^Show/ } ) ).toBeHidden();
	} );

	test( 'draws its filters, “See these on the map” and Load more in the card style picked on the block, their focus outlines showing in each, and the pin in each icon style', async ( {
		page,
	} ) => {
		const list = page.locator( '.wp-block-creel-catch-list.has-filters' );
		for ( const style of CARD_STYLES ) {
			await pickCardStyle( list, style );
			expect(
				await controlsOutOfStyle(
					list,
					'.creel-catch-filter summary, .creel-catch-filters-open, .creel-catch-sort select, .creel-catch-map-link, .creel-catch-more-link',
					'.creel-catch-map-link, .creel-catch-more-link',
					style,
				),
				style,
			).toEqual( [] );
			for ( const iconStyle of Object.keys( ICON_STYLE_PROPERTIES ) ) {
				await putInIconStyle( page, iconStyle );
				expect(
					await iconsOutOfStyle( list, '.creel-catch-map-link .creel-icon', iconStyle, PIN, style === 'accent' ),
					`${ style }, ${ iconStyle } icons`,
				).toEqual( [] );
			}
		}
	} );

	test( 'wraps “See these on the map” under its count where there’s no room beside it, its words inside it', async ( {
		page,
	} ) => {
		expect(
			await chipInNarrowLine(
				page.locator( '.wp-block-creel-catch-list.has-filters .creel-catch-total' ),
				'.creel-catch-map-link',
				'7em',
			),
		).toEqual( { under: true, wrapped: true, spills: false } );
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

	test( 'picks sun stages and a moon phase with the form, its chips are links, and the Map page takes them', async ( {
		page,
		journal,
		isMobile,
		press,
	} ) => {
		const { url } = journal.catchesPage;
		const { year, url: mapUrl } = journal.map;
		const cards = cardsOf( page );
		await page.goto( `${ url }?year=${ year }` );

		await openFilters( page, isMobile, press );
		await pick( page, press, 'Sun', 'Dawn' );
		await pick( page, press, 'Sun', 'Day' );
		await pick( page, press, 'Moon', 'Waning gibbous' );
		await press( page.getByRole( 'button', { name: 'Show catches' } ) );
		await expect( page ).toHaveURL(
			new RegExp( `\\?year=${ year }&sun=dawn&sun=day&moon=waning-gibbous&sort=newest$` ),
		);
		await expect( cards ).toHaveCount( 4 );

		await press( page.getByRole( 'link', { name: 'Remove filter: Day' } ) );
		await expect( page ).toHaveURL(
			new RegExp( `\\?year=${ year }&sun=dawn&moon=waning-gibbous$` ),
		);
		await expect( cards ).toHaveCount( 3 );

		await press( page.getByRole( 'link', { name: 'See these on the map' } ) );
		await expect( page ).toHaveURL(
			`${ mapUrl }?year=${ year }&sun=dawn&moon=waning-gibbous`,
		);
		await expect( page.locator( '.creel-catch-total-count' ) ).toHaveText(
			'3 catches on the map',
		);
		await openFilters( page, isMobile, press );
		for ( const [ filter, value ] of [
			[ 'Sun', 'Dawn' ],
			[ 'Moon', 'Waning gibbous' ],
		] ) {
			const dropdown = page
				.locator( 'details.creel-catch-filter' )
				.filter( { has: page.locator( 'summary', { hasText: filter } ) } );
			await press( dropdown.locator( 'summary' ) );
			await expect(
				dropdown.getByRole( 'checkbox', { name: new RegExp( `^${ value }` ) } ),
			).toBeChecked();
		}
	} );

	test( 'picks a year and sorts with the form', async ( {
		page,
		journal,
		isMobile,
		press,
	} ) => {
		const { url, year, biggest } = journal.catchesPage;
		await page.goto( url );

		await openFilters( page, isMobile, press );
		await pick( page, press, 'Year', String( year ) );
		await page.getByLabel( 'Sort' ).selectOption( { label: 'Biggest' } );
		await press( page.getByRole( 'button', { name: 'Show catches' } ) );
		await expect( page ).toHaveURL(
			new RegExp( `\\?year=${ year }&sort=biggest$` ),
		);
		await expect(
			cardsOf( page ).first().getByRole( 'link', { name: biggest[ 0 ] } ),
		).toBeVisible();
	} );
} );
