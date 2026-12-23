/**
 * The catch page's cards in the public look, Catch facts and Gear used, on WordPress's default
 * block theme at a phone's width: in each card style and icon style, in the theme's light style
 * and each of its dark ones, nothing spills sideways, and Gear used's rows line up, its combo's
 * parts folded and open. Its shop links are chips in its card style, each price tag in the icon
 * style (on Accent's fill, the colour on the accent, on a picked background too). The Fishing
 * session block's link card is in its card style, but tinted in Accent, with its title in the
 * accent colour there, and its calendar in the icon style (on a picked background, the title
 * keeps the text colour). Catch facts' tiles keep their bands, there and at a PC's width, each
 * band's tiles sharing its width and no label wrapping. The full catch is its species' personal
 * best: its Catch facts' ribbon hangs from the card's top edge at the right, clear of the species,
 * in the icon style's colours, or the page's on an Accent header; in the theme's accent, but the
 * page's on an Accent header; or in a Custom ribbon colour, on every card. A catch with three facts
 * has them in one band, on a phone and a PC.
 *
 * The icon style is saved in Settings › creel, as is a ribbon colour picked there, so the tests
 * that save them run on the phone alone, one after the other. Each icon style's tests, one per card
 * style and one for picked backgrounds, save it before them and put Two-tone back after them, on a
 * page of their own, as the ribbon colour's test puts Same as icons back: a test that runs out of
 * time has its page closed, and still leaves the settings as it found them. Otherwise a ribbon
 * colour, like a card style, is put on the page in the browser. A card style is the class
 * WordPress prints for a style picked on the block, and a dark style is its palette, which is all a
 * colour style changes: both are put on the page in the browser, so the site's layouts and styles,
 * which other tests look at, stay as they are. Gear used's heading moves into its card in the Accent style, as its render does.
 *
 * License: GPL-2.0-or-later
 */
import { devices } from '@playwright/test';
import { test, expect } from './fixtures';
import {
	CALENDAR,
	COLOUR_INK,
	CUSTOM_RIBBON,
	CUSTOM_RIBBON_PICKED,
	PRICE_TAG,
	RIBBON_COLOURS,
	controlsOutOfStyle,
	darkStyles,
	factTileRows,
	iconsOutOfStyle,
	loadWholePage,
	putInPalette,
	ribbonIn,
	ribbonShape,
	spillingSideways,
	tilesOutOfShape,
} from './layout';

// Signed in as the site's admin, with the sign-in tests/browser/global-setup.js saved.
test.use( { storageState: process.env.STORAGE_STATE_PATH } );

const ICON_STYLES = { line: /^Line$/, 'two-tone': /^Two-tone/, colour: /^Colour/ };
const CARD_STYLES = [ 'tint', 'outline', 'accent' ];

// Custom's ribbon colour until one is picked: Colour's blue (Icons::COLOUR_RIBBON).
const UNPICKED_CUSTOM_RIBBON = '#1e63c4';

// Gear used's shop links.
const SHOP_CHIPS = '.creel-shop-links .creel-chip';

// The Fishing session block's link card.
const LINK_CARD = '.creel-session-link';

// A PC's window, as the PC's tests have it.
const PC_WINDOW = devices[ 'Desktop Chrome' ].viewport;

/*
 * The full catch's facts, row by row: the fish, then when and where, a band each; under 30rem, as
 * on a phone, two tiles across, a band of three wrapping its third across the card.
 */
const WIDE_ROWS = [
	[ 'Length', 'Weight', 'Kept or released' ],
	[ 'Date', 'Time', 'Location' ],
];
const NARROW_ROWS = [
	[ 'Length', 'Weight' ],
	[ 'Kept or released' ],
	[ 'Date', 'Time' ],
	[ 'Location' ],
];

/**
 * Saves an icon style in Settings › creel, and the ribbon colour as the sample journal has it: Same
 * as icons, Custom's colour unpicked. It does so on a page of its own, signed in as the admin, so it
 * works whatever the test's page is up to, even closed, as Playwright closes it once a test runs out
 * of time.
 *
 * @param {import('@playwright/test').Browser} browser     The browser.
 * @param {string}                             [iconStyle] The icon style: line, two-tone or colour;
 *                                                         Two-tone, as the sample journal has it, if
 *                                                         not given.
 */
async function saveIconsAndRibbon( browser, iconStyle = 'two-tone' ) {
	const context = await browser.newContext( {
		baseURL: process.env.WP_BASE_URL,
		storageState: process.env.STORAGE_STATE_PATH,
	} );
	try {
		const page = await context.newPage();
		await page.goto( '/wp-admin/options-general.php?page=creel' );
		await page.getByRole( 'radio', { name: ICON_STYLES[ iconStyle ] } ).check();
		// Picking Custom's colour picks Custom, so Same as icons after it.
		await page.getByLabel( 'Custom ribbon colour' ).fill( UNPICKED_CUSTOM_RIBBON );
		await page
			.getByRole( 'group', { name: 'Ribbon colour' } )
			.getByRole( 'radio', { name: 'Same as icons' } )
			.check();
		await page.getByRole( 'button', { name: 'Save Changes' } ).click();
		await expect( page.getByText( 'Settings saved.' ) ).toBeVisible();
	} finally {
		await context.close();
	}
}

/**
 * The theme's light style and each of its dark ones (see darkStyles()).
 *
 * @param {Object} requestUtils WordPress's request utilities.
 * @return {Promise<{title: string, palette: Object<string, string>}[]>} Each style's title and palette.
 */
async function lightAndDarkStyles( requestUtils ) {
	const dark = await darkStyles( requestUtils );
	expect( dark.length, 'The theme should have a dark style.' ).toBeGreaterThan( 0 );
	return [ { title: 'light', palette: {} }, ...dark ];
}

/**
 * Opens the full catch's page, its Catch facts' and Gear used's icons drawn, its personal best's
 * ribbon on Catch facts' header, and its combo's parts folded under their row.
 *
 * @param {import('@playwright/test').Page} page    The page.
 * @param {Object}                          journal The sample journal.
 * @return {Promise<{gear: import('@playwright/test').Locator, fold: import('@playwright/test').Locator}>}
 *     The Gear used block, and its combo's fold.
 */
async function openFullCatch( page, journal ) {
	await page.goto( journal.catches.full.url );
	await loadWholePage( page );
	await expect( page.locator( '.wp-block-creel-catch-facts .creel-icon' ).first() ).toBeVisible();
	await expect( page.locator( '.wp-block-creel-catch-facts .creel-card-head' ).getByText( 'Personal best' ) ).toBeVisible();
	const gear = page.locator( '.wp-block-creel-gear-used' );
	await expect( gear.locator( '.creel-gear-picture .creel-icon' ).first() ).toBeVisible();
	const fold = gear.locator( '.creel-gear-parts-fold' );
	await expect( fold.locator( 'summary' ) ).toBeVisible();
	await expect( fold.locator( '.creel-gear-parts' ) ).toBeHidden();
	return { gear, fold };
}

/**
 * Puts the catch page's cards in a card style, as WordPress prints a style picked on each block.
 *
 * @param {string} style The card style: tint, outline or accent.
 */
function putInCardStyle( style ) {
	const facts = document.querySelector( '.wp-block-creel-catch-facts' );
	const gear = document.querySelector( '.wp-block-creel-gear-used' );
	const gearCard = gear.querySelector( '.creel-card' );
	const session = document.querySelector( '.wp-block-creel-fishing-session' );
	for ( const element of [ facts, gear, gearCard, session ] ) {
		element.classList.remove( 'is-style-tint', 'is-style-outline', 'is-style-accent' );
	}
	gearCard.classList.add( `is-style-${ style }` );
	if ( style !== 'tint' ) {
		for ( const block of [ facts, gear, session ] ) {
			block.classList.add( `is-style-${ style }` );
		}
	}

	// Gear used's heading: above its card, or heading it in the Accent style.
	const heading = gear.querySelector( 'h2' );
	if ( style === 'accent' ) {
		heading.className = 'creel-card-head';
		gearCard.prepend( heading );
	} else {
		heading.removeAttribute( 'class' );
		gear.prepend( heading );
	}
}

/**
 * The colours a ribbon should be drawn in: its shape the ribbon colour (see ribbonShape()) and its
 * icon's lines the page's colour, or Colour's ink; on an Accent header, its shape the page's
 * colour, but for a Custom ribbon colour, and its icon's lines the accent colour, or Colour's ink.
 *
 * @param {string} iconStyle    The icon style.
 * @param {string} cardStyle    The card style.
 * @param {Object} look         The colours the page's look offers (see ribbonIn()).
 * @param {string} ribbonColour The ribbon colour (see RIBBON_COLOURS).
 * @return {{shape: string, lines: string}} The colours, as rgb().
 */
function ribbonColours( iconStyle, cardStyle, look, ribbonColour = 'same as icons' ) {
	const ink = iconStyle === 'colour' ? COLOUR_INK : null;
	if ( cardStyle === 'accent' ) {
		return {
			shape: ribbonColour === 'custom' ? CUSTOM_RIBBON : look.page,
			lines: ink ?? look.accent,
		};
	}
	return { shape: ribbonShape( iconStyle, ribbonColour, look ), lines: ink ?? look.page };
}

/**
 * The colours of the Fishing session link card's title, and the accent colour and the block's
 * text colour as the browser works them out, as rgb().
 *
 * @param {import('@playwright/test').Locator} block The Fishing session block.
 * @return {Promise<{title: string, accent: string, text: string}>} The colours.
 */
function linkCardColours( block ) {
	return block.evaluate( ( element, card ) => {
		const probe = document.createElement( 'span' );
		probe.style.color = 'var(--creel-accent, currentcolor)';
		element.append( probe );
		const accent = window.getComputedStyle( probe ).color;
		probe.remove();
		return {
			title: window.getComputedStyle( element.querySelector( `${ card } .creel-session-link-title` ) ).color,
			accent,
			text: window.getComputedStyle( element ).color,
		};
	}, LINK_CARD );
}

/**
 * The left edges of Gear used's rows' text that don't line up with the others at their level: the
 * card's rows, then a combo's parts, then the fold's summary with its parts' rows.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @return {Promise<string[]>} Each row out of line, by its text.
 */
function rowsOutOfLine( page ) {
	return page.evaluate( () => {
		const card = document.querySelector( '.wp-block-creel-gear-used .creel-card' );
		const levels = [
			card.querySelectorAll( ':scope > .creel-gear-items > li > .creel-gear-row .creel-gear-about' ),
			card.querySelectorAll( '.creel-gear-parts > li > .creel-gear-row .creel-gear-about' ),
			card.querySelectorAll( '.creel-gear-parts-fold > summary, .creel-gear-parts > li > .creel-gear-row' ),
		];
		// Where a row starts, or the summary's words, inside its line and padding.
		const leftOf = ( row ) => {
			const range = document.createRange();
			range.selectNodeContents( row );
			return ( row.matches( 'summary' ) ? range : row ).getBoundingClientRect().left;
		};
		return levels.flatMap( ( level ) => {
			// Folded parts aren't drawn.
			const rows = [ ...level ].filter( ( row ) => row.checkVisibility() );
			const lefts = rows.map( ( row ) => Math.round( leftOf( row ) ) );
			return rows
				.filter( ( row, at ) => lefts[ at ] !== lefts[ 0 ] )
				.map( ( row ) => row.textContent.trim() );
		} );
	} );
}

test.describe( 'The catch page\'s cards', () => {
	// In order, in one worker, as the tests that save settings take turns.
	test.describe.configure( { mode: 'default' } );

	for ( const iconStyle of Object.keys( ICON_STYLES ) ) {
		test.describe( `with ${ iconStyle } icons`, () => {
			// Saved before this icon style's tests, and Two-tone put back after them, even after one
			// that ran out of time.
			test.beforeAll( ( { browser } ) => saveIconsAndRibbon( browser, iconStyle ) );

			test.afterAll( ( { browser } ) => saveIconsAndRibbon( browser ) );

			for ( const cardStyle of CARD_STYLES ) {
				test( `spill nothing sideways in ${ cardStyle }, light or dark, gear rows line up, and fact tiles keep their bands @phone`, async ( {
					page,
					journal,
					requestUtils,
				} ) => {
					const phoneWindow = page.viewportSize();
					const styles = await lightAndDarkStyles( requestUtils );
					const { gear, fold } = await openFullCatch( page, journal );

					for ( const { title, palette } of styles ) {
						await test.step( `${ cardStyle } with ${ iconStyle } icons, in the ${ title } style`, async () => {
							await page.evaluate( putInCardStyle, cardStyle );
							await putInPalette( page, palette );
							// Folded, then open.
							for ( const open of [ false, true ] ) {
								await fold.evaluate( ( details, opening ) => ( details.open = opening ), open );
								await expect( fold.locator( '.creel-gear-parts .creel-gear-row' ).first() ).toBeVisible( { visible: open } );
								expect( await spillingSideways( page, 'main' ), open ? 'open' : 'folded' ).toEqual( [] );
								expect( await rowsOutOfLine( page ), open ? 'open' : 'folded' ).toEqual( [] );
								const gearCard = gear.locator( '.creel-card' );
								expect( await controlsOutOfStyle( gearCard, SHOP_CHIPS, SHOP_CHIPS, cardStyle ), 'shop chips' ).toEqual( [] );
								expect(
									await iconsOutOfStyle( gearCard, `${ SHOP_CHIPS } .creel-icon`, iconStyle, PRICE_TAG, cardStyle === 'accent' ),
									'the price tags',
								).toEqual( [] );
							}
							await fold.evaluate( ( details ) => ( details.open = false ) );

							// The Fishing session's link card: in Accent it stays tinted, its title the accent colour.
							const session = page.locator( '.wp-block-creel-fishing-session' );
							expect(
								await controlsOutOfStyle( session, LINK_CARD, LINK_CARD, cardStyle === 'accent' ? 'tint' : cardStyle ),
								'the link card',
							).toEqual( [] );
							expect( await iconsOutOfStyle( session, `${ LINK_CARD } .creel-icon`, iconStyle, CALENDAR ), 'the calendar' ).toEqual( [] );
							const { title: cardTitle, accent, text } = await linkCardColours( session );
							expect( accent, 'The theme should have an accent colour.' ).not.toBe( text );
							expect( cardTitle, 'the link card\'s title' ).toBe( cardStyle === 'accent' ? accent : text );

							// Catch facts' tiles, on the phone and on a PC.
							for ( const [ viewport, rows ] of [ [ phoneWindow, NARROW_ROWS ], [ PC_WINDOW, WIDE_ROWS ] ] ) {
								await page.setViewportSize( viewport );
								const where = `${ viewport.width } px wide`;
								const tiles = await factTileRows( page.locator( '.wp-block-creel-catch-facts' ) );
								expect( tiles.rows.map( ( row ) => row.map( ( tile ) => tile.label ) ), where ).toEqual( rows );
								expect( tilesOutOfShape( tiles ), where ).toEqual( [] );
								expect( await spillingSideways( page, 'main' ), where ).toEqual( [] );
							}
							await page.setViewportSize( phoneWindow );

							const { box, ribbon, clearOf: species, shape, lines, look } = await ribbonIn(
								page.locator( '.wp-block-creel-catch-facts' ),
								'.creel-card-head dd',
							);
							// Inside the Outline style's hairline.
							expect( Math.abs( ribbon.top - box.top ), 'The ribbon hangs from the card\'s top edge.' ).toBeLessThanOrEqual( 1.5 );
							expect( ribbon.right, 'It stays on the card.' ).toBeLessThanOrEqual( box.right );
							expect( box.right - ribbon.right, 'It hangs at the right.' ).toBeLessThan( ribbon.right - ribbon.left );
							expect( species.right, 'The species and its words keep clear of it.' ).toBeLessThanOrEqual( ribbon.left );
							expect( { shape, lines } ).toEqual( ribbonColours( iconStyle, cardStyle, look ) );

							// The other ribbon colours, over the saved Same as icons.
							for ( const ribbonColour of [ 'theme accent', 'custom' ] ) {
								const properties = RIBBON_COLOURS[ ribbonColour ];
								await page.evaluate( ( set ) => {
									for ( const [ name, value ] of Object.entries( set ) ) {
										document.documentElement.style.setProperty( name, value );
									}
								}, properties );
								const { shape: inShape, lines: inLines, look: inLook } = await ribbonIn(
									page.locator( '.wp-block-creel-catch-facts' ),
									'.creel-card-head dd',
								);
								expect( { shape: inShape, lines: inLines }, `ribbon ${ ribbonColour }` ).toEqual(
									ribbonColours( iconStyle, cardStyle, inLook, ribbonColour ),
								);
								await page.evaluate( ( names ) => {
									for ( const name of names ) {
										document.documentElement.style.removeProperty( name );
									}
								}, Object.keys( properties ) );
							}
						} );
					}
				} );
			}

			// Where its other icons take the text colour.
			test( 'keep the ribbon\'s, the price tags\' and the link card title\'s colours on a picked background @phone', async ( {
				page,
				journal,
			} ) => {
				const { gear } = await openFullCatch( page, journal );
				await page.evaluate( putInCardStyle, 'tint' );
				await page.evaluate( () => {
					const card = document.querySelector( '.wp-block-creel-catch-facts' );
					card.classList.add( 'has-background' );
					card.style.backgroundColor = '#fde7d4';
				} );
				const { shape, lines, look } = await ribbonIn( page.locator( '.wp-block-creel-catch-facts' ), '.creel-card-head dd' );
				expect( { shape, lines }, 'The ribbon keeps its colours.' ).toEqual( ribbonColours( iconStyle, 'tint', look ) );

				// Gear used's shop chips, in Accent: the price tags still on the accent's fill.
				await page.evaluate( putInCardStyle, 'accent' );
				const gearCard = gear.locator( '.creel-card' );
				await gearCard.evaluate( ( card ) => {
					card.classList.add( 'has-background' );
					card.style.backgroundColor = '#fde7d4';
				} );
				expect( await controlsOutOfStyle( gearCard, SHOP_CHIPS, SHOP_CHIPS, 'accent' ), 'shop chips' ).toEqual( [] );
				expect( await iconsOutOfStyle( gearCard, `${ SHOP_CHIPS } .creel-icon`, iconStyle, PRICE_TAG, true ), 'the price tags' ).toEqual( [] );
				await gearCard.evaluate( ( card ) => {
					card.classList.remove( 'has-background' );
					card.style.removeProperty( 'background-color' );
				} );

				// The link card's title keeps the text colour on the block's own background.
				const session = page.locator( '.wp-block-creel-fishing-session' );
				await session.evaluate( ( block ) => {
					block.classList.add( 'has-background' );
					block.style.backgroundColor = '#fde7d4';
				} );
				const { title, text } = await linkCardColours( session );
				expect( title, 'the link card\'s title' ).toBe( text );
				expect( await spillingSideways( page, 'main' ), 'a picked background' ).toEqual( [] );
			} );
		} );
	}

	test.describe( () => {
		// Same as icons put back after, even after a test that ran out of time.
		test.afterEach( ( { browser } ) => saveIconsAndRibbon( browser ) );

		// With the Two-tone icons the sample journal has, which the tests before put back.
		test( 'hang Catch facts\' ribbon in a colour picked in Settings › creel, on an Accent header too @phone', async ( {
			page,
			admin,
			press,
			journal,
		} ) => {
			const ribbonColour = page.getByRole( 'group', { name: 'Ribbon colour' } );
			const custom = ribbonColour.getByRole( 'radio', { name: 'Custom' } );

			await admin.visitAdminPage( 'options-general.php', 'page=creel' );
			await expect( ribbonColour.getByRole( 'radio', { name: 'Same as icons' } ) ).toBeChecked();

			// Picking a colour picks Custom, whose ribbon takes it before it's saved.
			const picker = page.getByLabel( 'Custom ribbon colour' );
			await picker.fill( CUSTOM_RIBBON_PICKED );
			await expect( custom ).toBeChecked();
			const customSample = ribbonColour
				.locator( 'label' )
				.filter( { has: page.getByRole( 'radio', { name: 'Custom' } ) } )
				.locator( '.creel-ribbon-shape' );
			await expect( customSample ).toHaveCSS( 'background-color', CUSTOM_RIBBON );

			await press( page.getByRole( 'button', { name: 'Save Changes' } ) );
			await expect( page.getByText( 'Settings saved.' ) ).toBeVisible();
			await expect( custom ).toBeChecked();
			await expect( picker ).toHaveValue( CUSTOM_RIBBON_PICKED );

			await page.goto( journal.catches.full.url );
			await expect( page.locator( '.wp-block-creel-catch-facts .creel-ribbon' ) ).toBeVisible();
			for ( const cardStyle of CARD_STYLES ) {
				await page.evaluate( putInCardStyle, cardStyle );
				const { shape, lines, look } = await ribbonIn( page.locator( '.wp-block-creel-catch-facts' ), '.creel-card-head dd' );
				expect( { shape, lines }, cardStyle ).toEqual( ribbonColours( 'two-tone', cardStyle, look, 'custom' ) );
			}
		} );
	} );

	// The other catch has a date, a time and a location: three facts, one band.
	test( 'lay three facts or fewer in one band, two across on a phone', async ( {
		page,
		journal,
		isMobile,
	} ) => {
		await page.goto( journal.catches.other.url );
		const tiles = await factTileRows( page.locator( '.wp-block-creel-catch-facts' ) );

		expect( tiles.rows.map( ( row ) => row.map( ( tile ) => tile.label ) ) ).toEqual(
			isMobile ? [ [ 'Date', 'Time' ], [ 'Location' ] ] : [ [ 'Date', 'Time', 'Location' ] ],
		);
		expect( tilesOutOfShape( tiles ) ).toEqual( [] );
	} );
} );
