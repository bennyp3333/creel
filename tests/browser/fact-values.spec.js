/**
 * Fact cards' values, Catch facts' and Session details', at a PC's size and a phone's: a value too
 * long for its tile shrinks, down to 70% of its size, then is cut with "…", its whole text its
 * tooltip. A cut location stays the link to its page, and values fit again when the window is
 * resized or a phone turned. Without JavaScript, CSS alone cuts a long value with "…". Nothing
 * wraps onto a second line.
 *
 * License: GPL-2.0-or-later
 */
import { test, expect } from './fixtures';
import { factValues, valuesOutOfFit } from './layout';

/** A PC's window, the size the PC tests start at. */
const PC = { width: 1280, height: 720 };

/** A phone's screen, the size the phone tests start at, and turned. */
const PHONE = { width: 360, height: 780 };
const PHONE_TURNED = { width: 780, height: 360 };

/**
 * How a fact card's Location fits, once its script has fitted it, with nothing else on the card
 * out of fit.
 *
 * @param {import('@playwright/test').Locator} card The card.
 * @return {Promise<{shrunk: boolean, percent: number, cut: boolean, title: string, outOfFit: string[]}>} How it fits.
 */
async function locationFit( card ) {
	const values = await factValues( card );
	const { percent, cut, title } = values.find( ( value ) => 'Location' === value.label );
	return { shrunk: percent < 100, percent, cut, title, outOfFit: valuesOutOfFit( values ) };
}

/** The long location, shrunk to 70% of its size and cut, with its whole name as its tooltip. */
const CUT = { shrunk: true, percent: 70, cut: true, outOfFit: [] };

/** The long location, shrunk to fit whole, with no tooltip. */
const WHOLE = { shrunk: true, cut: false, title: '', outOfFit: [] };

/**
 * Opens the long-located catch's page, then steps the window through sizes, checking at each how
 * its location fits, and that it's still the link to its page.
 *
 * The catch's three facts share one band, but in a window as narrow as a phone's its location goes
 * across the card under the other two: there it fits whole, shrunk. Where it shares the band, at a
 * PC's size and on a phone turned, it's cut.
 *
 * @param {import('@playwright/test').Page}                  page    The page.
 * @param {Object}                                           journal The sample journal.
 * @param {Array<[{width: number, height: number}, Object]>} steps   Each size, and how the location fits there.
 */
async function stepThrough( page, journal, steps ) {
	const { url, location, locationUrl } = journal.catches.longLocated;
	const card = page.locator( '.wp-block-creel-catch-facts' );
	await page.goto( url );
	for ( const [ size, fits ] of steps ) {
		await page.setViewportSize( size );
		await expect
			.poll( () => locationFit( card ), `At ${ size.width } by ${ size.height }` )
			.toMatchObject( { ...fits, ...( fits.cut ? { title: location } : {} ) } );
		await expect( card.getByRole( 'link', { name: location } ) ).toHaveAttribute( 'href', locationUrl );
	}
}

test.describe( 'A fact card’s long value', () => {
	test( 'shrinks to 70%, then is cut with its whole text as its tooltip, still its link, and fits again as the window’s resized @pc', async ( {
		page,
		journal,
	} ) => {
		await stepThrough( page, journal, [ [ PC, CUT ], [ PHONE, WHOLE ], [ PC, CUT ] ] );
	} );

	test( 'shrinks to fit a phone, is cut once the phone’s turned, still its link, and fits again turned back @phone', async ( {
		page,
		journal,
	} ) => {
		await stepThrough( page, journal, [ [ PHONE, WHOLE ], [ PHONE_TURNED, CUT ], [ PHONE, WHOLE ] ] );
	} );

	test( 'and every other value fits, a session’s times on a phone too', async ( {
		page,
		journal,
	} ) => {
		for ( const [ url, block ] of [
			[ journal.session.url, 'session-details' ],
			[ journal.catches.full.url, 'catch-facts' ],
			[ journal.catches.other.url, 'catch-facts' ],
		] ) {
			await page.goto( url );
			await expect
				.poll( async () => valuesOutOfFit( await factValues( page.locator( `.wp-block-creel-${ block }` ) ) ), url )
				.toEqual( [] );
		}
	} );

	// The session's times, "5:45 am to 9:30 am", are too long for a phone's tile at their size.
	test( 'shrinks a session’s times to fit a phone, whole @phone', async ( { page, journal } ) => {
		await page.goto( journal.session.url );
		const card = page.locator( '.wp-block-creel-session-details' );

		await expect
			.poll( async () => {
				const { percent, cut, title } = ( await factValues( card ) ).find(
					( value ) => 'Time' === value.label,
				);
				return { shrunk: percent < 100, cut, title };
			} )
			.toEqual( { shrunk: true, cut: false, title: '' } );
	} );
} );

test.describe( 'Without JavaScript, a fact card’s long value', () => {
	test.use( { javaScriptEnabled: false } );

	test( 'is cut with “…” by CSS alone, on one line', async ( { page, journal } ) => {
		const { url, location } = journal.catches.longLocated;
		await page.goto( url );
		const values = await factValues( page.locator( '.wp-block-creel-catch-facts' ) );

		expect( values.find( ( value ) => 'Location' === value.label ) ).toMatchObject( {
			text: location,
			percent: 100,
			cut: true,
			ellipsis: true,
			lines: 1,
		} );
	} );
} );
