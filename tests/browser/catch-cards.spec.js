/**
 * The Catch list's Photo cards at each number of columns, at a PC's size and a phone's: the cards
 * step down to fewer columns only where the list is too narrow for the number set, so none is
 * under about 150px wide and never fewer than two, each row's cards line up, and nothing spills.
 * A personal best's card carries the trophy on a ribbon hanging from its top edge, in the corner
 * across from the date, in each icon style's colours and each ribbon colour.
 *
 * An icon style and a ribbon colour are the custom properties Settings › creel's prints on the page
 * (Look): they're put on the page in the browser, so the site's settings stay as they are for other
 * tests.
 *
 * License: GPL-2.0-or-later
 */
import { test, expect } from './fixtures';
import {
	COLOUR_INK,
	RIBBON_COLOURS,
	cardRows,
	cardsOutOfLine,
	fittingColumns,
	loadWholePage,
	ribbonIn,
	ribbonShape,
	spillingSideways,
} from './layout';

// Each icon style's custom properties, as Look::icon_properties() prints them, but the colour.
const ICON_STYLES = {
	line: { '--creel-icon-ink': 'initial', '--creel-icon-fill': 'none', '--creel-ribbon': 'initial' },
	'two-tone': {
		'--creel-icon-ink': 'initial',
		'--creel-icon-fill': 'color-mix(in srgb,currentColor 24%,transparent)',
		'--creel-ribbon': 'initial',
	},
	colour: { '--creel-icon-ink': '#263238', '--creel-icon-fill': 'initial', '--creel-ribbon': '#1e63c4' },
};

test.describe( 'Catch cards', () => {
	test.beforeEach( async ( { page, journal } ) => {
		await page.goto( journal.catchCards.url );
	} );

	test( 'step down to fit each number of columns, in rows that line up', async ( {
		page,
		journal,
	} ) => {
		const lists = page.locator( '.creel-catch-cards' );
		await expect( lists ).toHaveCount( journal.catchCards.columns.length );

		for ( const [ index, set ] of journal.catchCards.columns.entries() ) {
			const { width, gap, rows } = await cardRows(
				lists.nth( index ),
				'creel-catch-card',
			);
			const at = `The list set to ${ set } columns, ${ Math.round(
				width,
			) } px wide`;
			const columns = fittingColumns( width, gap, set );

			expect( rows[ 0 ], at ).toHaveLength( columns );
			expect(
				rows.slice( 0, -1 ).map( ( row ) => row.length ),
				`${ at }: every row but the last is full`,
			).toEqual( Array( rows.length - 1 ).fill( columns ) );
			expect( cardsOutOfLine( rows ), at ).toEqual( [] );
		}
	} );

	test( 'spill nothing sideways', async ( { page } ) => {
		await loadWholePage( page );
		expect( await spillingSideways( page ) ).toEqual( [] );
	} );

	test( 'hang a personal best\'s ribbon from the top edge, across from the date, in each icon style and ribbon colour', async ( {
		page,
		journal,
	} ) => {
		// The walleye's personal best, in each list.
		const cards = page.locator( '.creel-catch-card' ).filter( { has: page.locator( '.creel-ribbon' ) } );
		await expect( cards ).toHaveCount( journal.catchCards.columns.length );
		await expect( cards.first().getByRole( 'img', { name: 'Personal best' } ) ).toHaveCount( 1 );

		for ( const [ iconStyle, properties ] of Object.entries( ICON_STYLES ) ) {
			for ( const [ ribbonColour, ribbonProperties ] of Object.entries( RIBBON_COLOURS ) ) {
				await test.step( `${ iconStyle }, ribbon ${ ribbonColour }`, async () => {
					await page.evaluate( ( set ) => {
						document.documentElement.removeAttribute( 'style' );
						for ( const [ name, value ] of Object.entries( set ) ) {
							document.documentElement.style.setProperty( name, value );
						}
					}, { ...properties, ...ribbonProperties } );

					for ( const [ index, set ] of journal.catchCards.columns.entries() ) {
						const at = `The list set to ${ set } columns`;
						const { box, ribbon, clearOf: date, shape, lines, look } = await ribbonIn( cards.nth( index ), '.creel-catch-card-date' );
						expect( Math.abs( ribbon.top - box.top ), `${ at }: it hangs from the card's top edge.` ).toBeLessThanOrEqual( 1 );
						expect( ribbon.right, `${ at }: it stays on the card.` ).toBeLessThanOrEqual( box.right );
						expect( box.right - ribbon.right, `${ at }: it's in the right-hand corner.` ).toBeLessThan( ( ribbon.right - ribbon.left ) );
						expect( date.right, `${ at }: the date keeps clear of it.` ).toBeLessThanOrEqual( ribbon.left );
						expect( shape, `${ at }: the ribbon colour.` ).toBe( ribbonShape( iconStyle, ribbonColour, look ) );
						expect( lines, `${ at }: its trophy, whatever the ribbon colour.` ).toBe( iconStyle === 'colour' ? COLOUR_INK : look.page );
					}
				} );
			}
		}

		// Its icons take the text colour, white over the photo.
		await test.step( 'a theme with no accent', async () => {
			await page.evaluate( ( set ) => {
				document.documentElement.removeAttribute( 'style' );
				for ( const [ name, value ] of Object.entries( set ) ) {
					document.documentElement.style.setProperty( name, value );
				}
			}, { ...ICON_STYLES.line, '--creel-icon-colour': 'currentColor', '--creel-accent': 'initial', '--creel-on-accent': 'initial' } );

			const { shape, lines } = await ribbonIn( cards.first(), '.creel-catch-card-date' );
			expect( shape, 'The ribbon isn\'t the white over the photo.' ).not.toBe( 'rgb(255, 255, 255)' );
			expect( lines, 'Its trophy shows on it.' ).not.toBe( shape );
		} );
	} );
} );
