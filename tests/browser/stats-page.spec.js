/**
 * The Stats page: its year drop-down, with JavaScript and without, its totals card, four
 * across on a PC and two by two on a phone, its graphs of catches by month and by moon phase, each
 * bar's tooltip shown to the pointer and the keyboard and each month or phase with catches opening
 * them on the Catches page, and its species table, whose bars go on a phone. Its tests look at the
 * sample journal's catches of the Catches page's year, which no other test's catches share: all in
 * May, in every moon phase.
 *
 * License: GPL-2.0-or-later
 */
import { test, expect } from './fixtures';
import {
	BAR_GRAPH,
	CARD_STYLES,
	ICON_STYLE_PROPERTIES,
	MOON,
	darkStyles,
	iconsOutOfStyle,
	loadWholePage,
	onThePage,
	outOfOneColumn,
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

	test( 'counting catches a day fished, pointing at a bar shows both numbers @pc', async ( {
		page,
		journal,
	} ) => {
		const { year, count } = journal.catchesPage;
		await page.goto( journal.statsPage.aDayFished );
		await expect( page.locator( '.wp-block-creel-stats .creel-stats-months-head' ) ).toHaveText(
			'Catches by month · a day fished',
		);
		const may = monthColumns( page ).nth( 4 );
		const tip = may.locator( '.creel-stats-tip' );
		// The Catches page's year has one catch a day, and no other fishing session.
		const words = [ '1.0 catches a day fished', `May ${ year } · ${ count } catches in ${ count } days` ];
		await expect( may.getByRole( 'link' ), 'Its link is named by its tooltip.' ).toHaveAccessibleName( words.join( ' ' ) );

		await may.hover();

		await expect.poll( () => isShown( tip ) ).toBe( true );
		await expect( tip.locator( '> *' ) ).toHaveText( words );
	} );

	test( 'counting catches a day fished, a bar\'s longer tooltip spills nothing sideways on a phone @phone', async ( {
		page,
		journal,
	} ) => {
		await page.goto( journal.statsPage.aDayFished );
		// May, the month with catches, in the middle of the graph, where its tooltip is centred.
		const may = monthColumns( page ).nth( 4 );

		await may.hover();

		await expect.poll( () => isShown( may.locator( '.creel-stats-tip' ) ) ).toBe( true );
		expect( await spillingSideways( page, 'main' ) ).toEqual( [] );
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

test.describe( 'The Stats page\'s graph of catches by moon phase', () => {
	test( 'pointing at a phase\'s bar shows its count, then its phase, and so does tabbing to it @pc', async ( {
		page,
		journal,
	} ) => {
		const { url, year, moonPhases } = journal.catchesPage;
		await page.goto( `${ journal.statsPage.url }?year=${ year }` );
		const columns = moonColumns( page );
		await expect( columns ).toHaveCount( 8 );
		const full = columns.nth( 4 );
		const tip = full.locator( '.creel-stats-tip' );
		const words = [ `${ moonPhases[ 'full-moon' ] } catches`, `Full moon, ${ year }` ];
		await expect(
			full,
			'Screen readers get each phase and its count as text.',
		).toHaveText( words.join( ' ' ) );
		await expect(
			full.getByRole( 'link' ),
			'The full moon has catches, so it links, named by its tooltip.',
		).toHaveAccessibleName( words.join( ' ' ) );
		await expect( full.getByRole( 'link' ) ).toHaveCSS( 'cursor', 'pointer' );
		expect( await isShown( tip ), 'No count shows on the bars.' ).toBe( false );

		await full.hover();
		await expect.poll( () => isShown( tip ) ).toBe( true );
		await expect( tip.locator( '> *' ) ).toHaveText( words );
		const [ shown, bar ] = await Promise.all( [
			tip.boundingBox(),
			full.locator( '.creel-stats-column-bar' ).boundingBox(),
		] );
		expect( shown.y + shown.height, 'It shows over the bar.' ).toBeLessThanOrEqual( bar.y );

		await page.mouse.move( 0, 0 );
		await expect.poll( () => isShown( tip ) ).toBe( false );

		// From the month graph's last month, December, the phases follow, New moon first.
		await monthColumns( page ).nth( 11 ).focus();
		await page.keyboard.press( 'Tab' );
		const newMoon = columns.nth( 0 );
		await expect( newMoon.getByRole( 'link' ), 'Each phase is a step for the keyboard.' ).toBeFocused();
		await expect.poll( () => isShown( newMoon.locator( '.creel-stats-tip' ) ) ).toBe( true );
		await expect( newMoon.locator( '.creel-stats-tip > *' ) ).toHaveText( [
			`${ moonPhases[ 'new-moon' ] } catches`,
			`New moon, ${ year }`,
		] );
		for ( let phase = 1; phase <= 4; phase++ ) {
			await page.keyboard.press( 'Tab' );
		}
		await expect( full.getByRole( 'link' ) ).toBeFocused();
		await expect.poll( () => isShown( tip ) ).toBe( true );
		expect( await isShown( newMoon.locator( '.creel-stats-tip' ) ) ).toBe( false );

		await page.keyboard.press( 'Enter' );
		await expect( page ).toHaveURL( `${ url }?year=${ year }&moon=full-moon` );
	} );

	test( 'following a phase with catches opens them on the Catches page, with the phase\'s chip', async ( {
		page,
		journal,
		press,
	} ) => {
		const { url, year, moonPhases } = journal.catchesPage;
		await page.goto( `${ journal.statsPage.url }?year=${ year }` );

		await press( moonColumns( page ).nth( 2 ).getByRole( 'link' ) );

		await expect( page ).toHaveURL( `${ url }?year=${ year }&moon=first-quarter` );
		await expect( page.locator( '.creel-catch-total-count' ) ).toHaveText(
			`${ moonPhases[ 'first-quarter' ] } catches`,
		);
		await expect(
			page.getByRole( 'link', { name: 'Remove filter: First quarter' } ),
		).toBeVisible();
		await expect(
			page.getByRole( 'link', { name: `Remove filter: ${ year }` } ),
		).toBeVisible();
	} );

	test( 'on a PC, each phase\'s moon sits over its name in two lines, under bars at most 36px wide and 8px apart @pc', async ( {
		page,
		journal,
	} ) => {
		await page.goto( `${ journal.statsPage.url }?year=${ journal.catchesPage.year }` );
		const graph = page.locator( '.wp-block-creel-stats .creel-stats-moon-phases' );

		await expect( graph.locator( '.creel-stats-moon-names > span' ) ).toHaveText( [
			'New moon',
			'Waxing crescent',
			'First quarter',
			'Waxing gibbous',
			'Full moon',
			'Waning gibbous',
			'Last quarter',
			'Waning crescent',
		] );
		await expect( graph.locator( '.creel-stats-moon-names .creel-icon' ) ).toHaveCount( 8 );
		expect( await namesOutOfTwoLines( graph ) ).toEqual( [] );
		const { widths, gaps } = await barsAndGaps( moonColumns( page ) );
		expect( Math.max( ...widths ) ).toBeLessThanOrEqual( 36 );
		expect( [ ...new Set( gaps ) ] ).toEqual( [ 8 ] );
	} );

	test( 'on a phone, the moons alone sit under the bars, 4px apart so the eight fit @phone', async ( {
		page,
		journal,
	} ) => {
		await page.goto( `${ journal.statsPage.url }?year=${ journal.catchesPage.year }` );
		const graph = page.locator( '.wp-block-creel-stats .creel-stats-moon-phases' );

		for ( const name of await graph.locator( '.creel-stats-moon-name' ).all() ) {
			await expect( name ).toBeHidden();
		}
		for ( const moon of await graph.locator( '.creel-stats-moon-names .creel-icon' ).all() ) {
			await expect( moon ).toBeVisible();
		}
		const { gaps } = await barsAndGaps( moonColumns( page ) );
		expect( [ ...new Set( gaps ) ] ).toEqual( [ 4 ] );
		expect( await spillingSideways( page, 'main' ) ).toEqual( [] );
	} );

	test( 'is drawn in each card style and icon style, light and dark, its bars in the theme\'s accent colour, spilling nothing sideways with a tooltip shown, its phases\' names in two lines', async ( {
		page,
		journal,
		requestUtils,
	} ) => {
		const dark = await darkStyles( requestUtils );
		expect( dark.length, 'The theme should have a dark style.' ).toBeGreaterThan( 0 );

		await page.goto( `${ journal.statsPage.url }?year=${ journal.catchesPage.year }` );
		const graph = page.locator( '.wp-block-creel-stats .creel-stats-moon-phases' );
		await graph.scrollIntoViewIfNeeded();
		const columns = moonColumns( page );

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
						await iconsOutOfStyle( graph, '.creel-stats-moon-phases-head .creel-icon', iconStyle, MOON, cardStyle === 'accent' ),
						where,
					).toEqual( [] );
					// The new moon is all dark side, with no lit side to colour.
					expect(
						await iconsOutOfStyle( graph, '.creel-stats-moon-names .creel-icon:not(.creel-icon-new-moon)', iconStyle, MOON ),
						`The moons under the bars, ${ where }`,
					).toEqual( [] );
					expect( await spillingSideways( page, 'main' ), where ).toEqual( [] );
					expect( await namesOutOfTwoLines( graph ), where ).toEqual( [] );
				}
				for ( const at of [ 0, 7 ] ) {
					await columns.nth( at ).hover();
					await expect.poll( () => isShown( columns.nth( at ).locator( '.creel-stats-tip' ) ) ).toBe( true );
					expect( await spillingSideways( page, 'main' ), `${ cardStyle }, phase ${ at + 1 }'s tooltip shown, in the ${ title } style` ).toEqual( [] );
				}
				await page.mouse.move( 0, 0 );
			}
		}
	} );
} );

// Two columns when the block is wide enough, one below that (decided in #226).
test.describe( 'The Stats page\'s columns', () => {
	/**
	 * The Stats block's cards in today's order, the order they take in one column.
	 */
	const TODAYS_ORDER = [
		'.wp-block-creel-stats .creel-stats-totals',
		'.wp-block-creel-stats .creel-stats-months',
		'.wp-block-creel-stats .creel-stats-moon-phases',
		'.wp-block-creel-stats .creel-stats-species-table',
	];

	test( 'on a PC, sit side by side across the wide width: the totals and graphs on the left, the species on the right @pc', async ( {
		page,
		journal,
	} ) => {
		await page.goto( journal.statsPage.url );
		const block = page.locator( '.wp-block-creel-stats' );
		const [ left, right ] = await block.locator( '.creel-stats-side' ).all();

		const both = await block.boundingBox();
		const wide = await block.evaluate( ( element ) =>
			parseFloat( window.getComputedStyle( element ).maxWidth ),
		);
		const room = await page.getByRole( 'main' ).evaluate( ( element ) => {
			const style = window.getComputedStyle( element );
			return element.clientWidth - parseFloat( style.paddingLeft ) - parseFloat( style.paddingRight );
		} );
		expect( both.width, 'Set to Wide, as creel makes it.' ).toBeCloseTo( Math.min( wide, room ), 0 );
		const [ one, other ] = [ await left.boundingBox(), await right.boundingBox() ];
		expect( Math.abs( one.width - other.width ), 'Even halves.' ).toBeLessThanOrEqual( 1 );
		expect( other.x - ( one.x + one.width ), 'As far apart as a catch page\'s columns.' ).toBeCloseTo( 48, 0 );
		expect( one.y ).toBeCloseTo( other.y, 0 );
		for ( const card of [ '.creel-stats-totals', '.creel-stats-months', '.creel-stats-moon-phases' ] ) {
			await expect( left.locator( card ) ).toBeVisible();
		}
		await expect( right.locator( '.creel-stats-species-table' ) ).toBeVisible();
		await expect( left.getByRole( 'combobox', { name: 'Year' } ), 'One year drop-down, top left.' ).toBeVisible();
		await expect( page.getByRole( 'combobox', { name: 'Year' } ) ).toHaveCount( 1 );
		expect( await spillingSideways( page ) ).toEqual( [] );
	} );

	test( 'on a PC, keep the shorter column in view while the longer scrolls: the species with few, the totals and graphs with a long species list @pc', async ( {
		page,
		journal,
	} ) => {
		await page.goto( `${ journal.statsPage.url }?year=${ journal.catchesPage.year }` );
		await loadWholePage( page );
		const block = page.locator( '.wp-block-creel-stats' );
		const [ left, right ] = await block.locator( '.creel-stats-side' ).all();

		await test.step( 'With the year\'s few species, the species stay in view', async () => {
			expect( await shorterOutOfHold( page, block, right, left ) ).toEqual( [] );
		} );

		await test.step( 'With a long species list, the totals and graphs stay in view', async () => {
			// The species list grows, as a bigger journal's would: its rows again until it's far
			// longer than the totals and graphs. The script works out where each holds again.
			await page.evaluate( () => window.scrollTo( 0, 0 ) );
			await block.evaluate( ( element ) => {
				const [ graphs, species ] = element.querySelectorAll( '.creel-stats-side' );
				const rows = species.querySelector( 'tbody' );
				const caught = [ ...rows.children ];
				while ( species.offsetHeight < graphs.offsetHeight + 600 ) {
					caught.forEach( ( row ) => rows.append( row.cloneNode( true ) ) );
				}
			} );
			await page.evaluate( () => new Promise( ( done ) => window.requestAnimationFrame( () => window.requestAnimationFrame( done ) ) ) );
			expect( await shorterOutOfHold( page, block, left, right ) ).toEqual( [] );
		} );
	} );

	// About 446px each, where the cards take their narrow looks, as a catch page's blocks do at
	// their narrowest.
	test( 'at their narrowest, with the block 940px wide, sit side by side with nothing out of shape @pc', async ( {
		page,
		journal,
	} ) => {
		await page.goto( journal.statsPage.url );
		await loadWholePage( page );
		const block = page.locator( '.wp-block-creel-stats' );
		await narrowTo( page, block, 940 );

		expect( ( await block.boundingBox() ).width ).toBeLessThan( 941 );
		const [ one, other ] = await Promise.all( ( await block.locator( '.creel-stats-side' ).all() ).map( ( side ) => side.boundingBox() ) );
		expect( one.y ).toBeCloseTo( other.y, 0 );
		expect( other.x ).toBeGreaterThan( one.x + one.width );
		expect( one.width ).toBeLessThan( 480 );
		expect( await rowsOfTotals( page ), 'The totals two by two, as on a phone.' ).toEqual( [ 2, 2 ] );
		expect( await cellsPastTheCard( page ) ).toEqual( [] );
		expect( await namesOutOfTwoLines( block.locator( '.creel-stats-moon-phases' ) ) ).toEqual( [] );
		expect( await spillingSideways( page ) ).toEqual( [] );
	} );

	test( 'below 940px wide, as on a phone or in a narrowed window, are one column in today\'s order', async ( {
		page,
		journal,
	} ) => {
		// A phone as it is, a PC's window narrowed until the block is under 940px.
		await page.setViewportSize( { ...page.viewportSize(), width: Math.min( page.viewportSize().width, 960 ) } );
		await page.goto( journal.statsPage.url );
		await loadWholePage( page );

		expect( ( await page.locator( '.wp-block-creel-stats' ).boundingBox() ).width ).toBeLessThan( 940 );
		expect( await outOfOneColumn( page, TODAYS_ORDER, '.wp-block-creel-stats' ) ).toEqual( [] );
		expect( await spillingSideways( page ) ).toEqual( [] );
	} );

	test( 'at the content width, as a season recap\'s, are one column @pc', async ( {
		page,
		journal,
	} ) => {
		await page.goto( journal.statsPage.aDayFished );
		await loadWholePage( page );

		expect( ( await page.locator( '.wp-block-creel-stats' ).boundingBox() ).width ).toBeCloseTo( await contentWidth( page ), 0 );
		expect( await outOfOneColumn( page, TODAYS_ORDER, '.wp-block-creel-stats' ) ).toEqual( [] );
	} );

	test( 'set to Wide with Species off, are one column at the content width @pc', async ( {
		page,
		journal,
	} ) => {
		await page.goto( journal.statsPage.withoutSpecies );
		await loadWholePage( page );

		const block = page.locator( '.wp-block-creel-stats' );
		await expect( block ).toHaveClass( /\balignwide\b/ );
		const box = await block.boundingBox();
		expect( box.width ).toBeCloseTo( await contentWidth( page ), 0 );
		expect( box.x + ( box.width / 2 ), 'In the middle.' ).toBeCloseTo( page.viewportSize().width / 2, 0 );
		expect( await outOfOneColumn( page, TODAYS_ORDER.slice( 0, 3 ), '.wp-block-creel-stats' ) ).toEqual( [] );
	} );

	test( 'are drawn in each card style and icon style, light and dark, spilling nothing sideways, the species\' cells in their card and the phases\' names in two lines', async ( {
		page,
		journal,
		requestUtils,
	} ) => {
		const dark = await darkStyles( requestUtils );
		expect( dark.length, 'The theme should have a dark style.' ).toBeGreaterThan( 0 );

		await page.goto( journal.statsPage.url );
		await loadWholePage( page );
		const block = page.locator( '.wp-block-creel-stats' );
		const cards = await block.locator( '.creel-card' ).all();

		for ( const { title, palette } of [ { title: 'light', palette: {} }, ...dark ] ) {
			await putInPalette( page, palette );
			for ( const cardStyle of CARD_STYLES ) {
				for ( const card of cards ) {
					await pickCardStyle( card, cardStyle );
				}
				for ( const iconStyle of Object.keys( ICON_STYLE_PROPERTIES ) ) {
					await putInIconStyle( page, iconStyle );
					const where = `${ cardStyle } with ${ iconStyle } icons, in the ${ title } style`;
					expect( await spillingSideways( page, 'main' ), where ).toEqual( [] );
					expect( await cellsPastTheCard( page ), where ).toEqual( [] );
					expect( await namesOutOfTwoLines( block.locator( '.creel-stats-moon-phases' ) ), where ).toEqual( [] );
				}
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
 * The moon phase graph's eight columns, New moon first.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @return {import('@playwright/test').Locator} The columns.
 */
function moonColumns( page ) {
	return page.locator( '.wp-block-creel-stats .creel-stats-moon-phases .creel-stats-column' );
}

/**
 * How wide a graph's bars are, and how far apart its columns are, each to the nearest pixel.
 *
 * @param {import('@playwright/test').Locator} columns The graph's columns.
 * @return {Promise<{widths: number[], gaps: number[]}>} Each bar's width, and each gap between
 *                                                       two columns, left to right.
 */
function barsAndGaps( columns ) {
	return columns.evaluateAll( ( all ) => {
		const boxes = all.map( ( column ) => column.getBoundingClientRect() );

		return {
			widths: all.map( ( column ) => Math.round( column.querySelector( '.creel-stats-column-bar' ).getBoundingClientRect().width ) ),
			gaps: boxes.slice( 1 ).map( ( box, at ) => Math.round( box.left - boxes[ at ].right ) ),
		};
	} );
}

/**
 * The moon phase graph's names shown that aren't two whole lines under their moons: a line that
 * wraps, or reaches past its phase's share of the row, where it would run into the next. A phone
 * shows none.
 *
 * @param {import('@playwright/test').Locator} graph The graph's card.
 * @return {Promise<string[]>} Each one's text, and what's wrong; none when every name fits.
 */
function namesOutOfTwoLines( graph ) {
	return graph.locator( '.creel-stats-moon-name' ).evaluateAll( ( names ) =>
		names.filter( ( name ) => name.checkVisibility() ).flatMap( ( name ) => {
			const slot = name.parentElement.getBoundingClientRect();
			const lines = [ ...name.children ];
			const wrong = lines.length === 2 ? [] : [ `${ name.textContent }: ${ lines.length } lines` ];
			for ( const line of lines ) {
				const box = line.getBoundingClientRect();
				const height = parseFloat( window.getComputedStyle( line ).lineHeight );
				if ( box.height > height * 1.5 ) {
					wrong.push( `${ line.textContent }: wraps` );
				}
				if ( box.left < slot.left - 0.5 || box.right > slot.right + 0.5 ) {
					wrong.push( `${ line.textContent }: past its phase's share of the row` );
				}
			}
			return wrong;
		} ),
	);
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

/**
 * What's wrong with the Stats block's shorter column staying in view: scrolled until the longer
 * column's foot is just under the window's, the shorter holds 24px from the window's top, or,
 * taller than the window, its foot 24px above the window's, while the longer goes up with the page;
 * scrolled on, the shorter goes with the page once the block's foot reaches its own.
 *
 * @param {import('@playwright/test').Page}    page    The page, scrolled to its top.
 * @param {import('@playwright/test').Locator} block   The Stats block.
 * @param {import('@playwright/test').Locator} shorter The column that should hold.
 * @param {import('@playwright/test').Locator} longer  The column that should scroll.
 * @return {Promise<string[]>} What's wrong; none when the shorter holds as it should.
 */
async function shorterOutOfHold( page, block, shorter, longer ) {
	const [ short, long ] = [ await onThePage( shorter ), await onThePage( longer ) ];
	if ( long.height - short.height < 200 ) {
		return [ `the columns are ${ Math.round( short.height ) } and ${ Math.round( long.height ) }px tall: too close to tell` ];
	}
	const view = page.viewportSize().height;
	const longerFoot = long.y + long.height;
	const wrong = [];

	const scrolled = longerFoot - view - 20;
	await page.evaluate( ( top ) => window.scrollTo( 0, top ), scrolled );
	const [ held, gone ] = [ await shorter.boundingBox(), await longer.boundingBox() ];
	const holdsAt = Math.min( 24 + held.height, view - 24 );
	if ( Math.abs( held.y + held.height - holdsAt ) >= 1 ) {
		wrong.push( `the shorter's foot is ${ Math.round( held.y + held.height ) }px from the window's top, not ${ Math.round( holdsAt ) }px` );
	}
	if ( Math.abs( gone.y - ( long.y - scrolled ) ) >= 1 ) {
		wrong.push( 'the longer didn\'t go up with the page' );
	}

	// Scrolled on past where the longer's foot passes the shorter's, as far as the page goes.
	await page.evaluate( ( top ) => window.scrollTo( 0, top ), longerFoot - holdsAt + 50 );
	const [ after, end ] = [ await shorter.boundingBox(), await block.boundingBox() ];
	const foot = Math.min( holdsAt, end.y + end.height );
	if ( Math.abs( after.y + after.height - foot ) >= 1 ) {
		wrong.push( `scrolled on, the shorter's foot is ${ Math.round( after.y + after.height ) }px from the window's top, not ${ Math.round( foot ) }px, held or at the block's foot` );
	}
	await page.evaluate( () => window.scrollTo( 0, 0 ) );

	return wrong;
}

/**
 * Narrows the window until a block is as narrow as it can be while still at least so wide, a
 * pixel at a time, as the theme's padding can change with the window's width.
 *
 * @param {import('@playwright/test').Page}    page  The page.
 * @param {import('@playwright/test').Locator} block The block.
 * @param {number}                             width The block's width, in px.
 */
async function narrowTo( page, block, width ) {
	const size = page.viewportSize();
	let across = Math.floor( size.width - ( await block.boundingBox() ).width + width );
	await page.setViewportSize( { ...size, width: across } );
	while ( ( await block.boundingBox() ).width >= width + 1 ) {
		across -= 1;
		await page.setViewportSize( { ...size, width: across } );
	}
	while ( ( await block.boundingBox() ).width < width ) {
		across += 1;
		await page.setViewportSize( { ...size, width: across } );
	}
}

/**
 * The theme's content width.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @return {Promise<number>} Its width, in px.
 */
function contentWidth( page ) {
	return page.evaluate( () => {
		const probe = document.createElement( 'div' );
		probe.style.width = 'var(--wp--style--global--content-size)';
		document.body.append( probe );
		const width = probe.getBoundingClientRect().width;
		probe.remove();

		return width;
	} );
}
