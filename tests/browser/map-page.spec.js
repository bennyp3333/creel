/**
 * The Map page and overview maps, as a visitor sees them at a PC's size and a phone's: the site's
 * header, then the map filling the rest of the window, soft shading of the squares catches fall
 * in, never their exact spots, a legend behind an (i) button, zooming that stops at level 15, and
 * a square's popup that opens its newest catches; without JavaScript, the legend shows open.
 * Settings › creel › Maps' preview has the same legend. The Map page's filters carry over to the
 * Catches page and back, and a popup lists its square's catches there. Its tests filter the
 * sample journal's map catches apart by their year, which no other test's catches share.
 *
 * License: GPL-2.0-or-later
 */
import {
	test,
	expect,
	catchesPageCards as cardsOf,
	openFilters,
	pickFilter,
} from './fixtures';
import {
	FISH,
	ICON_STYLE_PROPERTIES,
	chipInNarrowLine,
	controlsOutOfStyle,
	iconsOutOfStyle,
	putInIconStyle,
} from './layout';

/**
 * The squares on a page's map.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @return {import('@playwright/test').Locator} Its squares.
 */
function squaresOf( page ) {
	return page.locator( '.creel-map path.leaflet-interactive' );
}

/**
 * Checks that a map shows only its legend's (i) button at first, a button big enough to tap that
 * opens the legend over the map, by a press or from the keyboard, and closes it again.
 *
 * @param {import('@playwright/test').Page}                               page     The page.
 * @param {(target: import('@playwright/test').Locator) => Promise<void>} press    Clicks, or taps on a touch screen.
 * @param {boolean}                                                       isMobile Whether it's a phone.
 * @return {Promise<import('@playwright/test').Locator>} The legend's words, open.
 */
async function expectLegendBehindButton( page, press, isMobile ) {
	const button = page.getByRole( 'button', { name: 'Map legend' } );
	const words = page.locator(
		`[id="${ await button.getAttribute( 'aria-controls' ) }"]`,
	);
	await expect( button ).toBeVisible();
	await expect( button ).toHaveAttribute( 'aria-expanded', 'false' );
	await expect( words ).toBeHidden();
	const tap = await button.boundingBox();
	expect( Math.min( tap.width, tap.height ) ).toBeGreaterThanOrEqual(
		isMobile ? 44 : 24,
	);

	// The keys go before the presses: after a tap, Chromium keeps the button :active for a moment
	// (up to 150 ms), then clears it, and Space clicks on its key up only while it's :active.
	await button.focus();
	await page.keyboard.press( 'Enter' );
	await expect( words ).toBeVisible();
	await page.keyboard.press( 'Space' );
	await expect( words ).toBeHidden();

	await press( button );
	await expect( button ).toHaveAttribute( 'aria-expanded', 'true' );
	await expect( words ).toBeVisible();
	const open = await words.boundingBox();
	const map = await page.locator( '.creel-map' ).boundingBox();
	expect( open.x + open.width ).toBeLessThanOrEqual( map.x + map.width );
	await press( button );
	await expect( button ).toHaveAttribute( 'aria-expanded', 'false' );
	await expect( words ).toBeHidden();
	await press( button );

	return words;
}

/**
 * Checks that the page shows the site's header, then its map down to the window's foot, with no
 * "Map" heading or footer, so the page doesn't scroll.
 *
 * @param {import('@playwright/test').Page} page The Map page.
 */
async function expectHeaderThenMapFillingWindow( page ) {
	const header = await page.locator( 'header.wp-block-template-part' ).boundingBox();
	const map = await page.locator( '.wp-block-creel-map .creel-map' ).boundingBox();
	const viewport = page.viewportSize();

	expect( map.y ).toBeCloseTo( header.y + header.height, 0 );
	expect( map.y + map.height ).toBeCloseTo( viewport.height, 0 );
	expect( map.width ).toBeCloseTo( viewport.width, 0 );
	await expect( page.getByRole( 'heading', { name: 'Map', exact: true } ) ).toHaveCount( 0 );
	await expect( page.locator( 'footer' ) ).toHaveCount( 0 );
	expect(
		await page.evaluate( () => document.documentElement.scrollHeight ),
	).toBe( viewport.height );
}

test.describe( 'The Map page', () => {
	test( 'fills the window below the site header with shading and a legend behind its (i) button, and stops zooming in at level 15', async ( {
		page,
		journal,
		press,
		isMobile,
	} ) => {
		await page.goto( journal.map.url );
		const map = page.locator( '.wp-block-creel-map .creel-map' );

		await expect( map ).toHaveClass( /leaflet-container/ );
		await expect( map.locator( 'canvas.leaflet-heatmap-layer' ) ).toBeAttached();
		await expect(
			map.locator( 'path.leaflet-interactive' ).first(),
		).toBeAttached();
		await expectHeaderThenMapFillingWindow( page );
		await expect(
			await expectLegendBehindButton( page, press, isMobile ),
		).toHaveText(
			'Fewer More · Each square is about 1 km. Catches are never shown at their exact spot.',
		);

		// Zoom in until the button turns off: the map starts at level 13 at most.
		const zoomIn = map.getByRole( 'button', { name: 'Zoom in' } );
		await expect( async () => {
			await press( zoomIn );
			await expect( zoomIn ).toHaveAttribute( 'aria-disabled', 'true', {
				timeout: 1000,
			} );
		} ).toPass( { timeout: 30000 } );
		await expect(
			map.locator( 'img.leaflet-tile[src*="/15/"]' ).first(),
		).toBeAttached();
		await expect( map.locator( 'img.leaflet-tile[src*="/16/"]' ) ).toHaveCount(
			0,
		);
	} );

	test( 'a square shows how many catches it holds, and its popup opens the newest', async ( {
		page,
		journal,
		press,
	} ) => {
		const { oneSquare, count, newest } = journal.map;
		await page.goto( oneSquare );
		const square = page.locator( '.creel-map path.leaflet-interactive' );
		await expect( square ).toHaveCount( 1 );

		await square.hover();
		await expect( page.locator( '.leaflet-tooltip' ) ).toHaveText(
			`${ count } catches`,
		);

		await press( square );
		const popup = page.locator( '.creel-map-popup' );
		await expect( popup.locator( '.creel-map-popup-count' ) ).toHaveText(
			`${ count } catches in this square`,
		);
		await expect( popup.locator( 'li strong' ) ).toHaveText(
			newest.map( ( { title } ) => title ),
		);
		await expect( popup.locator( 'li img' ) ).toHaveCount( 4 );
		await expect( popup.locator( '.creel-map-popup-more' ) ).toHaveText(
			`and ${ count - newest.length } more`,
		);

		await press( popup.getByRole( 'link' ).first() );
		await expect( page ).toHaveURL( newest[ 0 ].url );
	} );

	test( 'filters the map, and lists the catches it filters on the Catches page', async ( {
		page,
		journal,
		isMobile,
		press,
	} ) => {
		const { url, year, count } = journal.map;
		await page.goto( url );
		await page.evaluate( () => ( window.creelSamePage = true ) );
		await openFilters( page, isMobile, press );

		await pickFilter( page, press, 'Year', String( year ) );
		await expect( page ).toHaveURL( `${ url }?year=${ year }` );
		// The new map data was swapped in: the page wasn't loaded again.
		expect( await page.evaluate( () => window.creelSamePage ) ).toBe( true );
		await expect( page.locator( '.creel-catch-total-count' ) ).toHaveText(
			`${ count } catches on the map`,
		);
		await expect( squaresOf( page ) ).toHaveCount( 1 );

		await press( page.getByRole( 'link', { name: 'List them' } ) );
		await expect( page ).toHaveURL(
			`${ journal.catchesPage.url }?year=${ year }`,
		);
		await expect( cardsOf( page ) ).toHaveCount( count );
	} );

	test( 'draws “List them” as a chip in Tint, its focus outline showing, the fish in each icon style, wrapping under its count where there’s no room', async ( {
		page,
		journal,
		isMobile,
		press,
	} ) => {
		await page.goto( journal.map.url );
		await openFilters( page, isMobile, press );
		// On a phone a tap opened the sheet: a key puts the page back to showing focus as from the keyboard.
		await page.keyboard.press( 'Tab' );
		const filters = page.locator( '.wp-block-creel-map .creel-catch-filters' );
		expect(
			await controlsOutOfStyle( filters, '.creel-map-list-link', '.creel-map-list-link', 'tint' ),
		).toEqual( [] );
		for ( const iconStyle of Object.keys( ICON_STYLE_PROPERTIES ) ) {
			await putInIconStyle( page, iconStyle );
			expect(
				await iconsOutOfStyle( filters, '.creel-map-list-link .creel-icon', iconStyle, FISH ),
				iconStyle,
			).toEqual( [] );
		}
		expect(
			await chipInNarrowLine( filters.locator( '.creel-catch-total' ), '.creel-map-list-link', '7em' ),
		).toEqual( { under: true, wrapped: true, spills: false } );
	} );

	test( 'takes the Catches page’s filters', async ( {
		page,
		journal,
		isMobile,
		press,
	} ) => {
		const { year, species, count } = journal.map;
		await page.goto(
			`${ journal.catchesPage.url }?species=lake-trout&year=${ year }`,
		);

		await press( page.getByRole( 'link', { name: 'See these on the map' } ) );
		await expect( page ).toHaveURL(
			`${ journal.map.url }?species=lake-trout&year=${ year }`,
		);
		await expect( squaresOf( page ) ).toHaveCount( 1 );
		await expect( page.locator( '.creel-catch-total-count' ) ).toHaveText(
			`${ count } catches on the map`,
		);
		await openFilters( page, isMobile, press );
		await press(
			page.locator( 'details.creel-catch-filter summary', {
				hasText: 'Species',
			} ),
		);
		await expect(
			page.getByRole( 'checkbox', { name: new RegExp( `^${ species }` ) } ),
		).toBeChecked();
	} );

	test( 'a popup lists its square’s catches on the Catches page, with a chip that takes the square away', async ( {
		page,
		journal,
		press,
	} ) => {
		const { url, year, count } = journal.map;
		await page.goto( `${ url }?year=${ year }` );

		await press( squaresOf( page ) );
		await press(
			page
				.locator( '.creel-map-popup' )
				.getByRole( 'link', { name: `See all ${ count } in the list →` } ),
		);
		await expect( page ).toHaveURL(
			new RegExp( `/catches/\\?year=${ year }&square=\\d+k?m-\\d+-\\d+(-\\d+)?$` ),
		);
		await expect( cardsOf( page ) ).toHaveCount( count );
		const chip = page.getByRole( 'link', {
			name: 'Remove filter: In one map square',
		} );
		await expect( chip ).toHaveText( /^In one map square/ );

		await press( chip );
		await expect( page ).toHaveURL(
			`${ journal.catchesPage.url }?year=${ year }`,
		);
		await expect( chip ).toHaveCount( 0 );
		await expect( cardsOf( page ) ).toHaveCount( count );
	} );

	test( 'a species’ map lists a square’s catches of that species', async ( {
		page,
		journal,
		press,
	} ) => {
		const { speciesUrl, count } = journal.map;
		await page.goto( speciesUrl );

		await press( squaresOf( page ) );
		await press(
			page.getByRole( 'link', { name: `See all ${ count } in the list →` } ),
		);
		await expect( page ).toHaveURL(
			/\/catches\/\?species=lake-trout&square=\d+k?m-\d+-\d+(-\d+)?$/,
		);
		await expect( cardsOf( page ) ).toHaveCount( count );
	} );

	test( 'on a phone, opens the filters as a full-screen sheet with “Show N catches”', {
		tag: '@phone',
	}, async ( { page, journal, press } ) => {
		const { url, year, count } = journal.map;
		await page.goto( url );

		await press( page.getByRole( 'link', { name: /^Filters/ } ) );
		const sheet = page.getByRole( 'dialog', { name: 'Filter the map' } );
		await expect( sheet ).toBeVisible();
		expect( await sheet.boundingBox() ).toEqual( {
			x: 0,
			y: 0,
			width: page.viewportSize().width,
			height: page.viewportSize().height,
		} );

		await pickFilter( page, press, 'Year', String( year ) );
		// The new map leaves the sheet open, and still a dialog.
		await expect( sheet ).toBeVisible();
		const show = page.getByRole( 'button', { name: `Show ${ count } catches` } );
		await press( show );
		await expect( sheet ).toBeHidden();
		await expect( squaresOf( page ) ).toHaveCount( 1 );
	} );

	test( 'on a PC, shows the filters over the map, which Hide puts behind a Filters button', {
		tag: '@pc',
	}, async ( { page, journal, press } ) => {
		await page.goto( journal.map.url );
		const filters = page.locator( '.wp-block-creel-map .creel-catch-filters-sheet' );
		const button = page.getByRole( 'link', { name: /^Filters/ } );
		await expect( filters ).toBeVisible();
		await expect( button ).toBeHidden();
		const box = await filters.boundingBox();
		const mapBox = await page.locator( '.wp-block-creel-map .creel-map' ).boundingBox();
		expect( box.x - mapBox.x ).toBeLessThan( 20 );
		expect( box.y - mapBox.y ).toBeLessThan( 20 );
		// Each change redraws the map at once, so there's no button to send the form.
		await expect( page.getByRole( 'button', { name: /^Show/ } ) ).toBeHidden();

		await press( filters.getByRole( 'link', { name: 'Hide' } ) );
		await expect( filters ).toBeHidden();
		await press( button );
		await expect( filters ).toBeVisible();
	} );
} );

test.describe( 'The Map page, without JavaScript', () => {
	test.use( { javaScriptEnabled: false } );

	test( 'shows the legend open, with no (i) button', async ( {
		page,
		journal,
	} ) => {
		await page.goto( journal.map.url );

		await expect( page.locator( '.creel-map-legend-text' ) ).toBeVisible();
		await expect( page.locator( '.creel-map-legend-text' ) ).toHaveText(
			'Fewer More · Each square is about 1 km. Catches are never shown at their exact spot.',
		);
		await expect(
			page.getByRole( 'button', { name: 'Map legend' } ),
		).toBeHidden();
	} );
} );

test.describe( 'The Map page, to the signed-in owner', () => {
	test.use( { storageState: process.env.STORAGE_STATE_PATH } );

	test( 'fills the window below the admin bar and the site header', async ( {
		page,
		journal,
	} ) => {
		await page.goto( journal.map.url );
		await expect( page.locator( '#wpadminbar' ) ).toBeVisible();
		await expect( page.locator( '.wp-block-creel-map .creel-map' ) ).toHaveClass(
			/leaflet-container/,
		);

		await expectHeaderThenMapFillingWindow( page );
	} );
} );

test.describe( 'Settings › creel › Maps', () => {
	test.use( { storageState: process.env.STORAGE_STATE_PATH } );

	test( 'previews the map with its legend behind the same (i) button', async ( {
		page,
		admin,
		press,
		isMobile,
	} ) => {
		await admin.visitAdminPage( 'options-general.php', 'page=creel' );
		const preview = page.getByRole( 'region', { name: 'Preview of your maps' } );
		await preview.scrollIntoViewIfNeeded();
		await expect( preview.locator( '.creel-map' ) ).toHaveClass(
			/leaflet-container/,
		);

		await expect(
			await expectLegendBehindButton( page, press, isMobile ),
		).toHaveText(
			'Fewer More · Each square is about 1 km. Catches are never shown at their exact spot.',
		);
	} );
} );
