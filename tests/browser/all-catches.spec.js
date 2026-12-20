/**
 * All Catches, as the angler reads it on a PC and a phone: each catch's cover just before its
 * title, and on a phone, when it was caught under the title with the rest behind WordPress's arrow.
 * A personal best's trophy follows its title, in the site's icon colour. Edit opens the editor:
 * there's no Quick Edit.
 *
 * License: GPL-2.0-or-later
 */
import { test, expect } from './fixtures';
import { isBeside } from './layout';

// Signed in as the site's admin, with the sign-in tests/browser/global-setup.js saved.
test.use( { storageState: process.env.STORAGE_STATE_PATH } );

/**
 * Opens All Catches at the sample journal's full catch.
 *
 * @param {Object} fixtures         The test's fixtures.
 * @param {Object} fixtures.page    The page.
 * @param {Object} fixtures.admin   wp-admin's helpers.
 * @param {Object} fixtures.journal The sample journal.
 * @return {Promise<Object>} The catch's row, and its cover, title, Caught and Species.
 */
async function openFullCatch( { page, admin, journal } ) {
	const { title } = journal.catches.full;
	await admin.visitAdminPage(
		'edit.php',
		`post_type=creel_catch&s=${ encodeURIComponent( title ) }`,
	);
	const row = page
		.locator( '#the-list tr' )
		.filter( { has: page.getByRole( 'link', { name: title, exact: true } ) } );

	return {
		row,
		cover: row.locator( 'td.column-creel_cover img' ),
		title: row.locator( 'a.row-title' ),
		caught: row.locator( 'td.column-creel_caught' ),
		species: row.locator( 'td.column-taxonomy-creel_species' ),
	};
}

test( 'on a PC, each row shows the cover just before the title, then the columns @pc', async ( {
	page,
	admin,
	journal,
} ) => {
	const { row, cover, title, caught, species } = await openFullCatch( {
		page,
		admin,
		journal,
	} );

	await expect( cover ).toBeVisible();
	expect( isBeside( await cover.boundingBox(), await title.boundingBox() ) ).toBe( true );

	// The full catch is its species' personal best.
	const trophy = row.getByRole( 'img', { name: 'Personal best' } );
	await expect( trophy ).toBeVisible();
	const { colour, iconColour, box, lastLine } = await trophy.evaluate( ( svg ) => {
		const probe = document.createElement( 'span' );
		probe.style.color = 'var(--creel-icon-colour)';
		document.body.append( probe );
		// The title can wrap, so the trophy follows its last line.
		const lines = svg.previousElementSibling.getClientRects();
		const drawn = {
			colour: window.getComputedStyle( svg ).color,
			iconColour: window.getComputedStyle( probe ).color,
			box: svg.getBoundingClientRect().toJSON(),
			lastLine: lines[ lines.length - 1 ].toJSON(),
		};
		probe.remove();
		return drawn;
	} );
	expect( box.left, 'The trophy comes after the title.' ).toBeGreaterThanOrEqual( lastLine.right );
	expect( ( box.top + box.bottom ) / 2, 'On its last line.' ).toBeGreaterThan( lastLine.top );
	expect( ( box.top + box.bottom ) / 2 ).toBeLessThan( lastLine.bottom );
	expect( colour, 'It takes the site\'s icon colour.' ).toBe( iconColour );

	await expect( species ).toBeVisible();
	await expect( caught ).toBeVisible();
	await expect( row.locator( 'button.editinline' ) ).toHaveCount( 0 );
} );

test( 'on a phone, each row shows the cover beside the title and Caught under it, the rest behind the arrow @phone', async ( {
	page,
	admin,
	journal,
	press,
} ) => {
	const { row, cover, title, caught, species } = await openFullCatch( {
		page,
		admin,
		journal,
	} );

	await expect( cover ).toBeVisible();
	expect( isBeside( await cover.boundingBox(), await title.boundingBox() ) ).toBe( true );
	await expect( caught ).toBeVisible();
	expect( ( await caught.boundingBox() ).y ).toBeGreaterThan(
		( await title.boundingBox() ).y,
	);
	await expect( species ).toBeHidden();

	await press( row.getByRole( 'button', { name: 'Show more details' } ) );
	await expect( species ).toBeVisible();
	expect( isBeside( await cover.boundingBox(), await title.boundingBox() ) ).toBe( true );
} );
