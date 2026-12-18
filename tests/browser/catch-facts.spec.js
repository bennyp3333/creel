/**
 * Catch facts in the public look, on WordPress's default block theme at a phone's width: in each
 * card style and icon style, in the theme's light style and each of its dark ones, nothing spills
 * sideways.
 *
 * The icon style is saved in Settings › creel, so the test runs on the phone alone. A card style
 * is the class WordPress prints for a style picked on the block, and a dark style is its palette,
 * which is all a colour style changes: both are put on the page in the browser, so the site's
 * layouts and styles, which other tests look at, stay as they are.
 *
 * License: GPL-2.0-or-later
 */
import { test, expect } from './fixtures';
import { loadWholePage, spillingSideways } from './layout';

// Signed in as the site's admin, with the sign-in tests/browser/global-setup.js saved.
test.use( { storageState: process.env.STORAGE_STATE_PATH } );

const ICON_STYLES = { line: /^Line$/, 'two-tone': /^Two-tone/, colour: /^Colour/ };
const CARD_STYLES = [ 'tint', 'outline', 'accent' ];

/**
 * The theme's dark styles: its style variations whose base colour is dark.
 *
 * @param {Object} requestUtils WordPress's REST helpers, signed in.
 * @return {Promise<Array<{title: string, palette: Object<string, string>}>>} Each one's palette, by slug.
 */
async function darkStyles( requestUtils ) {
	const [ theme ] = await requestUtils.rest( {
		path: '/wp/v2/themes',
		params: { status: 'active' },
	} );
	const variations = await requestUtils.rest( {
		path: `/wp/v2/global-styles/themes/${ theme.stylesheet }/variations`,
	} );
	return variations
		.map( ( variation ) => ( {
			title: variation.title,
			palette: Object.fromEntries(
				( variation.settings?.color?.palette?.theme ??
					variation.settings?.color?.palette ??
					[] ).map( ( { slug, color } ) => [ slug, color ] ),
			),
		} ) )
		.filter( ( { palette } ) => palette.base && isDark( palette.base ) );
}

/**
 * Whether a colour, such as #310c25, is dark: its relative luminance is low.
 *
 * @param {string} colour A hex colour, of 3, 6 or 8 digits.
 * @return {boolean} Whether it's dark.
 */
function isDark( colour ) {
	let hex = colour.replace( '#', '' );
	if ( hex.length === 3 ) {
		hex = [ ...hex ].map( ( digit ) => digit + digit ).join( '' );
	}
	const [ red, green, blue ] = [ 0, 2, 4 ].map( ( at ) => {
		const channel = parseInt( hex.slice( at, at + 2 ), 16 ) / 255;
		return channel <= 0.03928
			? channel / 12.92
			: ( ( channel + 0.055 ) / 1.055 ) ** 2.4;
	} );
	return ( 0.2126 * red ) + ( 0.7152 * green ) + ( 0.0722 * blue ) < 0.2;
}

/**
 * Saves an icon style in Settings › creel.
 *
 * @param {import('@playwright/test').Page}                               page  The page.
 * @param {Object}                                                        admin WordPress's wp-admin helpers.
 * @param {(target: import('@playwright/test').Locator) => Promise<void>} press Taps on a touch screen, else clicks.
 * @param {string}                                                        style The icon style.
 */
async function saveIconStyle( page, admin, press, style ) {
	await admin.visitAdminPage( 'options-general.php', 'page=creel' );
	await press( page.getByRole( 'radio', { name: ICON_STYLES[ style ] } ) );
	await press( page.getByRole( 'button', { name: 'Save Changes' } ) );
	await expect( page.getByText( 'Settings saved.' ) ).toBeVisible();
}

test.describe( 'Catch facts', () => {
	test( 'spills nothing sideways in any card style or icon style, light or dark @phone', async ( {
		page,
		admin,
		press,
		journal,
		requestUtils,
	} ) => {
		const dark = await darkStyles( requestUtils );
		expect( dark.length, 'The theme should have a dark style.' ).toBeGreaterThan( 0 );
		const styles = [ { title: 'light', palette: {} }, ...dark ];

		try {
			for ( const iconStyle of Object.keys( ICON_STYLES ) ) {
				await saveIconStyle( page, admin, press, iconStyle );
				await page.goto( journal.catches.full.url );
				await loadWholePage( page );
				const facts = page.locator( '.wp-block-creel-catch-facts' );
				await expect( facts.locator( '.creel-icon' ).first() ).toBeVisible();

				for ( const { title, palette } of styles ) {
					for ( const cardStyle of CARD_STYLES ) {
						await test.step( `${ cardStyle } with ${ iconStyle } icons, in the ${ title } style`, async () => {
							await page.evaluate(
								( { style, colours } ) => {
									const card = document.querySelector( '.wp-block-creel-catch-facts' );
									card.classList.remove( 'is-style-outline', 'is-style-accent' );
									if ( style !== 'tint' ) {
										card.classList.add( `is-style-${ style }` );
									}
									document.documentElement.removeAttribute( 'style' );
									for ( const [ slug, colour ] of Object.entries( colours ) ) {
										document.documentElement.style.setProperty( `--wp--preset--color--${ slug }`, colour );
									}
								},
								{ style: cardStyle, colours: palette },
							);
							expect( await spillingSideways( page, 'main' ) ).toEqual( [] );
						} );
					}
				}
			}
		} finally {
			await saveIconStyle( page, admin, press, 'two-tone' );
		}
	} );
} );
