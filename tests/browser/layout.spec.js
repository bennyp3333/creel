/**
 * The layout checks themselves (layout.js), on pages made up here, so a check that could never
 * fail doesn't pass for one that found nothing.
 *
 * License: GPL-2.0-or-later
 */
import { test, expect } from './fixtures';
import { HEART, LIKED_HEART, PRICE_TAG, iconsOutOfStyle, spillingSideways } from './layout';

// A page laid out at the device's width, as WordPress's themes lay theirs out.
const laidOut = ( body ) =>
	`<meta name="viewport" content="width=device-width, initial-scale=1"><body style="margin: 0">${ body }</body>`;

test.describe( 'The sideways spill check', () => {
	test( 'finds what pokes past the window', async ( { page } ) => {
		await page.setContent(
			laidOut( '<main><p class="wide" style="width: 2000px">Wide</p></main>' ),
		);
		expect( await spillingSideways( page ) ).toContainEqual(
			expect.stringMatching( /^p\.wide: \d+ px past the right edge$/ ),
		);
	} );

	test( 'says when the page scrolls sideways', async ( { page } ) => {
		await page.setContent(
			laidOut( '<main><p style="width: 2000px">Wide</p></main>' ),
		);
		expect( await spillingSideways( page ) ).toContainEqual(
			expect.stringMatching(
				/^the page: it scrolls sideways, 2000 px wide in a \d+ px window$/,
			),
		);
	} );

	// As a map clips its base map.
	test( 'leaves out what a box clips', async ( { page } ) => {
		await page.setContent(
			laidOut(
				'<main><div style="overflow: hidden"><p style="width: 2000px">Base map</p></div></main>',
			),
		);
		expect( await spillingSideways( page ) ).toEqual( [] );
	} );
} );

test.describe( 'The icon style check', () => {
	// An icon as creel draws it, its lines and fill painted as given, the icon colour blue, and its
	// lines unfilled unless given a fill.
	const icon = ( lines, fill, lineFill = 'none' ) =>
		laidOut(
			`<div class="box" style="--creel-icon-colour: rgb(0, 0, 255)"><svg class="creel-icon" viewBox="0 0 24 24" width="24" height="24" fill="none" style="stroke: ${ lines }; fill: ${ lineFill }"><path class="f" d="M3 3h18v18H3z" style="fill: ${ fill }"/></svg></div>`,
		);

	test( 'finds lines out of the icon colour', async ( { page } ) => {
		await page.setContent( icon( 'rgb(255, 0, 0)', 'none' ) );
		expect( await iconsOutOfStyle( page.locator( '.box' ), '.creel-icon', 'line', PRICE_TAG ) ).toEqual( [
			'icon 1: its lines are rgba(255,0,0,1), not the icon colour, rgba(0,0,255,1)',
		] );
	} );

	test( 'finds lines filled, as WordPress\'s buttons fill their icons', async ( { page } ) => {
		await page.setContent( icon( 'rgb(0, 0, 255)', 'none', 'rgb(0, 0, 255)' ) );
		expect( await iconsOutOfStyle( page.locator( '.box' ), '.creel-icon', 'line', PRICE_TAG ) ).toEqual( [
			'icon 1: its lines are filled with rgb(0, 0, 255)',
		] );
	} );

	test( 'finds a Two-tone icon with no tint, and a Colour one out of its own colour', async ( { page } ) => {
		await page.setContent( icon( 'rgb(0, 0, 255)', 'none' ) );
		expect( await iconsOutOfStyle( page.locator( '.box' ), '.creel-icon', 'two-tone', PRICE_TAG ) ).toEqual( [
			'icon 1: it\'s filled with nothing, not a faint tint of its lines\' colour',
		] );
		expect( await iconsOutOfStyle( page.locator( '.box' ), '.creel-icon', 'colour', PRICE_TAG ) ).toEqual( [
			'icon 1: its lines are rgba(0,0,255,1), not Colour\'s ink',
			'icon 1: it\'s filled with nothing, not its own colour',
		] );
	} );

	test( 'finds a liked heart that isn\'t solid', async ( { page } ) => {
		await page.setContent( icon( 'rgb(0, 0, 255)', 'rgba(0, 0, 255, 0.24)' ) );
		expect( await iconsOutOfStyle( page.locator( '.box' ), '.creel-icon', 'two-tone', LIKED_HEART, false, true ) ).toEqual( [
			'icon 1: it\'s filled with rgba(0,0,255,0.24), not solid in its lines\' colour',
		] );
		await page.setContent( icon( 'rgb(38, 50, 56)', HEART ) );
		expect( await iconsOutOfStyle( page.locator( '.box' ), '.creel-icon', 'colour', LIKED_HEART, false, true ) ).toEqual( [
			'icon 1: it\'s filled with rgba(255,225,225,1), not its own colour',
		] );
	} );

	test( 'passes solid icons in their style', async ( { page } ) => {
		await page.setContent( icon( 'rgb(0, 0, 255)', 'rgb(0, 0, 255)' ) );
		expect( await iconsOutOfStyle( page.locator( '.box' ), '.creel-icon', 'line', LIKED_HEART, false, true ) ).toEqual( [] );
		await page.setContent( icon( 'rgb(38, 50, 56)', LIKED_HEART ) );
		expect( await iconsOutOfStyle( page.locator( '.box' ), '.creel-icon', 'colour', LIKED_HEART, false, true ) ).toEqual( [] );
	} );

	test( 'passes icons in their style', async ( { page } ) => {
		await page.setContent( icon( 'rgb(0, 0, 255)', 'rgba(0, 0, 255, 0.24)' ) );
		expect( await iconsOutOfStyle( page.locator( '.box' ), '.creel-icon', 'two-tone', PRICE_TAG ) ).toEqual( [] );
		await page.setContent( icon( 'rgb(38, 50, 56)', PRICE_TAG ) );
		expect( await iconsOutOfStyle( page.locator( '.box' ), '.creel-icon', 'colour', PRICE_TAG ) ).toEqual( [] );
	} );
} );
