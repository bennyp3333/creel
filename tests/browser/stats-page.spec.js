/**
 * The Stats page: its year drop-down, with JavaScript and without, its totals card, four
 * across on a PC and two by two on a phone, its graph of catches by month, each bar's tooltip
 * shown to the pointer and the keyboard and each month with catches opening them on the Catches
 * page, and its species table, whose bars go on a phone. Its tests look at the sample journal's
 * catches of the Catches page's year, which no other test's catches share: all in May.
 *
 * License: GPL-2.0-or-later
 */
import { test, expect } from './fixtures';
import {
	BAR_GRAPH,
	CARD_STYLES,
	ICON_STYLE_PROPERTIES,
	darkStyles,
	iconsOutOfStyle,
	pickCardStyle,
	putInIconStyle,
	putInPalette,
	spillingSideways,
} from './layout';

/**
 * The totals card's catches total.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @return {import('@playwright/test').Locator} The total.
 */
function catchesTotal( page ) {
	return page.locator( '.wp-block-creel-stats .creel-stats-catches dd' );
}

test.describe( 'The Stats page', () => {
	test( 'picking a year shows its totals at once, and All time takes the year away', async ( {
		page,
		journal,
	} ) => {
		const { url } = journal.statsPage;
		const { year, count } = journal.catchesPage;
		await page.goto( url );
		const years = page.getByRole( 'combobox', { name: 'Year' } );
		await expect( years ).toHaveValue( '' );
		await expect(
			page.getByRole( 'button', { name: 'Show' } ),
			'With JavaScript, no button is needed.',
		).toHaveCount( 0 );

		await years.selectOption( String( year ) );
		await expect( page ).toHaveURL( new RegExp( `\\?year=${ year }$` ) );
		await expect( years ).toHaveValue( String( year ) );
		await expect( catchesTotal( page ) ).toHaveText( String( count ) );
		await expect(
			catchesTotal( page ).getByRole( 'link' ),
			'The total opens the Catches page for the year.',
		).toHaveAttribute( 'href', `${ journal.catchesPage.url }?year=${ year }` );

		await years.selectOption( { label: 'All time' } );
		await expect( page ).toHaveURL( url );
		await expect( years ).toHaveValue( '' );
	} );

	test( 'on a PC, the four totals sit in one row @pc', async ( {
		page,
		journal,
	} ) => {
		await page.goto( journal.statsPage.url );

		expect( await rowsOfTotals( page ) ).toEqual( [ 4 ] );
	} );

	test( 'on a phone, the four totals sit two by two @phone', async ( {
		page,
		journal,
	} ) => {
		await page.goto( journal.statsPage.url );

		expect( await rowsOfTotals( page ) ).toEqual( [ 2, 2 ] );
	} );

	test( 'on a PC, the species table gives each count a bar @pc', async ( {
		page,
		journal,
	} ) => {
		await page.goto( journal.statsPage.url );
		const table = page.locator( '.wp-block-creel-stats .creel-stats-table' );

		await expect( table.locator( 'thead th' ) ).toHaveText( [
			'Species',
			'Caught',
			'Best',
		] );
		const rows = await table.locator( 'tbody tr' ).count();
		expect( rows ).toBeGreaterThan( 1 );
		for ( const bar of await table.locator( '.creel-stats-bar' ).all() ) {
			await expect( bar ).toBeVisible();
		}
		expect( await cellsPastTheCard( page ) ).toEqual( [] );

		const species = await table
			.locator( '.creel-stats-name' )
			.first()
			.getAttribute( 'href' );
		const pictureAt = table.locator( '.creel-stats-picture' ).first();
		await pictureAt.scrollIntoViewIfNeeded();
		const picture = await pictureAt.boundingBox();
		await page.mouse.click(
			picture.x + ( picture.width / 2 ),
			picture.y + ( picture.height / 2 ),
		);
		await expect(
			page,
			"The species' photo opens its page, as its name does.",
		).toHaveURL( species );
	} );

	test( 'on a phone, the species table keeps its headings and every cell, with smaller photos and no bars @phone', async ( {
		page,
		journal,
	} ) => {
		await page.goto( journal.statsPage.url );
		const table = page.locator( '.wp-block-creel-stats .creel-stats-table' );

		await expect( table.locator( 'thead th' ) ).toHaveText( [
			'Species',
			'Caught',
			'Best',
		] );
		for ( const bar of await table.locator( '.creel-stats-bar' ).all() ) {
			await expect( bar ).toBeHidden();
		}
		const picture = await table
			.locator( '.creel-stats-picture' )
			.first()
			.boundingBox();
		expect( Math.round( picture.width ), 'The photo shrinks.' ).toBe( 32 );
		expect( await cellsPastTheCard( page ) ).toEqual( [] );
	} );
} );

test.describe( 'The Stats page\'s graph of catches by month', () => {
	test( 'pointing at a bar shows its count, then its month, and so does tabbing to it @pc', async ( {
		page,
		journal,
	} ) => {
		const { year, count } = journal.catchesPage;
		await page.goto( `${ journal.statsPage.url }?year=${ year }` );
		const columns = monthColumns( page );
		await expect( columns ).toHaveCount( 12 );
		const may = columns.nth( 4 );
		const tip = may.locator( '.creel-stats-tip' );
		await expect(
			may,
			'Screen readers get each month and its count as text.',
		).toHaveText( `${ count } catches May ${ year }` );
		await expect(
			may.getByRole( 'link' ),
			'May has catches, so it links, named by its tooltip.',
		).toHaveAccessibleName( `${ count } catches May ${ year }` );
		await expect( may.getByRole( 'link' ) ).toHaveCSS( 'cursor', 'pointer' );
		expect( await isShown( tip ), 'No count shows on the bars.' ).toBe( false );

		await may.hover();
		await expect.poll( () => isShown( tip ) ).toBe( true );
		await expect( tip.locator( '> *' ) ).toHaveText( [
			`${ count } catches`,
			`May ${ year }`,
		] );
		const [ shown, bar ] = await Promise.all( [
			tip.boundingBox(),
			may.locator( '.creel-stats-column-bar' ).boundingBox(),
		] );
		expect( shown.y + shown.height, 'It shows over the bar.' ).toBeLessThanOrEqual( bar.y );

		await page.mouse.move( 0, 0 );
		await expect.poll( () => isShown( tip ) ).toBe( false );

		// From the catches total, the card's last link.
		await catchesTotal( page ).getByRole( 'link' ).focus();
		for ( let month = 1; month <= 5; month++ ) {
			await page.keyboard.press( 'Tab' );
		}
		await expect(
			may.getByRole( 'link' ),
			'Each month is a step for the keyboard: its link, when it has catches.',
		).toBeFocused();
		await expect.poll( () => isShown( tip ) ).toBe( true );

		await page.keyboard.press( 'Tab' );
		await expect( columns.nth( 5 ), 'A month with no catches is itself the step.' ).toBeFocused();
		await expect( columns.nth( 5 ).getByRole( 'link' ) ).toHaveCount( 0 );
		const june = columns.nth( 5 ).locator( '.creel-stats-tip' );
		await expect.poll( () => isShown( june ) ).toBe( true );
		await expect( june.locator( '> *' ) ).toHaveText( [
			'No catches',
			`June ${ year }`,
		] );
		expect( await isShown( tip ) ).toBe( false );

		// Back to May, whose link Enter follows.
		await page.keyboard.press( 'Shift+Tab' );
		await page.keyboard.press( 'Enter' );
		await expect( page ).toHaveURL(
			`${ journal.catchesPage.url }?year=${ year }&month=5`,
		);
	} );

	test( 'tapping a month with no catches shows its count, then its month @phone', async ( {
		page,
		journal,
	} ) => {
		const { year } = journal.catchesPage;
		await page.goto( `${ journal.statsPage.url }?year=${ year }` );
		const june = monthColumns( page ).nth( 5 );

		await june.tap();

		const tip = june.locator( '.creel-stats-tip' );
		await expect.poll( () => isShown( tip ) ).toBe( true );
		await expect( tip.locator( '> *' ) ).toHaveText( [
			'No catches',
			`June ${ year }`,
		] );
	} );

	test( 'following a month with catches opens them on the Catches page, with the month\'s chip', async ( {
		page,
		journal,
		press,
	} ) => {
		const { url, year, count } = journal.catchesPage;
		await page.goto( `${ journal.statsPage.url }?year=${ year }` );

		await press( monthColumns( page ).nth( 4 ).getByRole( 'link' ) );

		await expect( page ).toHaveURL( `${ url }?year=${ year }&month=5` );
		await expect( page.locator( '.creel-catch-total-count' ) ).toHaveText(
			`${ count } catches`,
		);
		await expect(
			page.getByRole( 'link', { name: 'Remove filter: May' } ),
		).toBeVisible();
		await expect(
			page.getByRole( 'link', { name: `Remove filter: ${ year }` } ),
		).toBeVisible();
	} );

	test( 'is drawn in each card style and icon style, light and dark, its bars in the theme\'s accent colour, spilling nothing sideways with a tooltip shown', async ( {
		page,
		journal,
		requestUtils,
	} ) => {
		const dark = await darkStyles( requestUtils );
		expect( dark.length, 'The theme should have a dark style.' ).toBeGreaterThan( 0 );

		await page.goto( `${ journal.statsPage.url }?year=${ journal.catchesPage.year }` );
		const graph = page.locator( '.wp-block-creel-stats .creel-stats-months' );
		await graph.scrollIntoViewIfNeeded();
		const columns = monthColumns( page );

		for ( const { title, palette } of [ { title: 'light', palette: {} }, ...dark ] ) {
			await putInPalette( page, palette );
			const [ bar, accent ] = await columns.nth( 4 ).evaluate( ( column ) => {
				const probe = document.createElement( 'span' );
				probe.style.color = 'var(--creel-accent)';
				column.append( probe );
				const colour = window.getComputedStyle( probe ).color;
				probe.remove();

				return [
					window.getComputedStyle( column.querySelector( '.creel-stats-column-bar' ) ).backgroundColor,
					colour,
				];
			} );
			expect( bar, `In the ${ title } style.` ).toBe( accent );

			for ( const cardStyle of CARD_STYLES ) {
				await pickCardStyle( graph, cardStyle );
				for ( const iconStyle of Object.keys( ICON_STYLE_PROPERTIES ) ) {
					await putInIconStyle( page, iconStyle );
					const where = `${ cardStyle } with ${ iconStyle } icons, in the ${ title } style`;
					expect(
						await iconsOutOfStyle( graph, '.creel-stats-months-head .creel-icon', iconStyle, BAR_GRAPH, cardStyle === 'accent' ),
						where,
					).toEqual( [] );
					expect( await spillingSideways( page, 'main' ), where ).toEqual( [] );
				}
				for ( const at of [ 0, 11 ] ) {
					await columns.nth( at ).hover();
					await expect.poll( () => isShown( columns.nth( at ).locator( '.creel-stats-tip' ) ) ).toBe( true );
					expect( await spillingSideways( page, 'main' ), `${ cardStyle }, month ${ at + 1 }'s tooltip shown, in the ${ title } style` ).toEqual( [] );
				}
				await page.mouse.move( 0, 0 );
			}
		}
	} );
} );

test.describe( 'The Stats page without JavaScript', () => {
	test.use( { javaScriptEnabled: false } );

	test( 'Show sends the year picked', async ( { page, journal, press } ) => {
		const { url } = journal.statsPage;
		const { year, count } = journal.catchesPage;
		await page.goto( url );

		await page
			.getByRole( 'combobox', { name: 'Year' } )
			.selectOption( String( year ) );
		await press( page.getByRole( 'button', { name: 'Show' } ) );

		await expect( page ).toHaveURL( new RegExp( `\\?year=${ year }$` ) );
		await expect( catchesTotal( page ) ).toHaveText( String( count ) );
	} );
} );

/**
 * The graph's twelve columns, January first.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @return {import('@playwright/test').Locator} The columns.
 */
function monthColumns( page ) {
	return page.locator( '.wp-block-creel-stats .creel-stats-months .creel-stats-column' );
}

/**
 * Whether a bar's tooltip shows. Hidden, it's a box of a pixel, as screen reader text is, so
 * screen readers still read it.
 *
 * @param {import('@playwright/test').Locator} tip The tooltip.
 * @return {Promise<boolean>} Whether it shows.
 */
async function isShown( tip ) {
	const box = await tip.boundingBox();
	return box !== null && box.width > 1 && box.height > 1;
}

/**
 * How many of the totals card's four totals sit in each of its rows, top to bottom.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @return {Promise<number[]>} Each row's count.
 */
async function rowsOfTotals( page ) {
	const tops = await page
		.locator( '.wp-block-creel-stats .creel-stats-figures > div' )
		.evaluateAll( ( totals ) =>
			totals.map( ( total ) =>
				Math.round( total.getBoundingClientRect().top ),
			),
		);
	const rows = new Map();
	for ( const top of tops ) {
		rows.set( top, ( rows.get( top ) ?? 0 ) + 1 );
	}

	return [ ...rows.values() ];
}

/**
 * The species table's cells that reach past its card's sides, which would be cut off.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @return {Promise<string[]>} Each one's text; none when every cell shows whole.
 */
function cellsPastTheCard( page ) {
	return page
		.locator( '.wp-block-creel-stats .creel-stats-species-table' )
		.evaluate( ( card ) => {
			const edges = card.getBoundingClientRect();

			return [ ...card.querySelectorAll( 'th, td' ) ]
				.filter( ( cell ) => {
					const box = cell.getBoundingClientRect();
					return (
						box.left < edges.left - 0.5 ||
						box.right > edges.right + 0.5
					);
				} )
				.map( ( cell ) => cell.textContent.trim() );
		} );
}
