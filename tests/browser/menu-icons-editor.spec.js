/**
 * Menu icons, on a PC: in the Site Editor the angler selects an item of the site's menu, and its
 * Icon panel, from creel, lists all of creel's icons in groups, creel's pages first, None picked
 * at first. The icon picked shows in front of the item's words in the site's header, as big as
 * they are, a gap of 45% of their size before them, in the icon style: in the icon colour, or in
 * the menu's text colour on a menu with a background of its own.
 *
 * License: GPL-2.0-or-later
 */
import { test, expect } from './fixtures';
import {
	FISH,
	ICON_STYLE_PROPERTIES,
	iconsOutOfStyle,
	menuIconsOnBackgroundOutOfStyle,
	putInIconStyle,
} from './layout';

test.describe( 'Menu icons', () => {
	// Signed in as the site's admin, with the sign-in tests/browser/global-setup.js saved.
	test.use( { storageState: process.env.STORAGE_STATE_PATH } );

	// The menu as the sample journal made it, with no icon picked: before, whatever an earlier run
	// left, and after, for the tests that follow.
	const unpick = ( { requestUtils, journal } ) =>
		requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/navigation/${ journal.menu.id }`,
			data: { content: journal.menu.content },
		} );

	test.beforeEach( unpick );

	test.afterEach( unpick );

	test( 'are picked for a menu item in the Site Editor and show before its words in the site\'s header', async ( {
		admin,
		editor,
		page,
		journal,
	} ) => {
		await test.step( 'Pick the fish for Catches in the Site Editor', async () => {
			await admin.visitSiteEditor( {
				postId: journal.menu.id,
				postType: 'wp_navigation',
				canvas: 'edit',
			} );
			await editor.canvas
				.getByRole( 'document', { name: 'Block: Page Link' } )
				.filter( { hasText: 'Catches' } )
				.click();
			await editor.openDocumentSettingsSidebar();
			const sidebar = page.getByRole( 'region', { name: 'Editor settings' } );

			await expect(
				sidebar.getByRole( 'button', { name: 'Icon from creel' } ),
			).toHaveAttribute( 'aria-expanded', 'true' );
			const pick = sidebar.getByRole( 'button', { name: 'Icon: None' } );
			await pick.click();

			const choices = page.locator( '.creel-menu-icon-choices' );
			await expect(
				choices.getByRole( 'button', { name: 'None', exact: true } ),
			).toHaveAttribute( 'aria-pressed', 'true' );
			const groups = choices.getByRole( 'group' );
			await expect( groups ).toHaveText( [
				/^creel's pages/,
				/^Other pages/,
				/^Catches/,
				/^Gear/,
				/^Sun and weather/,
				/^Water and air/,
				/^Moon/,
			] );
			await expect( groups.first().getByRole( 'button' ) ).toHaveText( [
				'Fish',
				'Calendar',
				'Pin',
				'Tackle box',
				'Bar graph',
			] );
			await expect( groups.nth( 1 ).getByRole( 'button' ) ).toHaveText( [
				'House',
				'Page',
				'Envelope',
				'Person',
			] );
			// Each drawn by creel, in the site's icon style.
			expect(
				await iconsOutOfStyle(
					groups.first().getByRole( 'button', { name: 'Fish' } ),
					'.creel-icon',
					'two-tone',
					FISH,
				),
			).toEqual( [] );

			await groups.first().getByRole( 'button', { name: 'Fish' } ).click();
			await expect( choices ).toHaveCount( 0 );
			await expect(
				sidebar.getByRole( 'button', { name: 'Icon: Fish' } ),
			).toBeVisible();

			await editor.saveSiteEditorEntities( {
				isOnlyCurrentEntityDirty: true,
			} );
		} );

		await test.step( 'See it before Catches in the site\'s header', async () => {
			await page.goto( '/' );
			const menu = page
				.getByRole( 'banner' )
				.getByRole( 'navigation' )
				.filter( { has: page.getByRole( 'link', { name: 'Catches', exact: true } ) } );
			const catches = menu.getByRole( 'link', { name: 'Catches', exact: true } );
			await expect( catches ).toBeVisible();
			await expect( catches.locator( '> svg.creel-menu-icon' ) ).toHaveClass( /\bcreel-icon-fish\b/ );
			// Only Catches has one, here and in any phone menu the theme keeps in the header.
			await expect( menu.locator( '.creel-menu-icon:visible' ) ).toHaveCount( 1 );
			expect(
				new Set(
					await page
						.getByRole( 'banner' )
						.locator( '.creel-menu-icon' )
						.evaluateAll( ( icons ) =>
							icons.map( ( icon ) => icon.parentElement.textContent.trim() ),
						),
				),
			).toEqual( new Set( [ 'Catches' ] ) );

			// As big as the words, a gap of 45% of their size before them.
			const fit = await catches.evaluate( ( link ) => {
				const icon = link.querySelector( '.creel-menu-icon' ).getBoundingClientRect();
				const words = link.querySelector( '.wp-block-navigation-item__label' ).getBoundingClientRect();
				const size = parseFloat( window.getComputedStyle( link ).fontSize );
				return {
					size: icon.height / size,
					gap: ( words.left - icon.right ) / size,
					centred: Math.abs( ( icon.top + ( icon.height / 2 ) ) - ( words.top + ( words.height / 2 ) ) ) / size,
				};
			} );
			expect( fit.size ).toBeCloseTo( 1, 2 );
			expect( fit.gap ).toBeCloseTo( 0.45, 2 );
			expect( fit.centred, 'In line with the words.' ).toBeLessThan( 0.2 );

			for ( const iconStyle of Object.keys( ICON_STYLE_PROPERTIES ) ) {
				await putInIconStyle( page, iconStyle );
				expect( await iconsOutOfStyle( menu, '.creel-menu-icon', iconStyle, FISH ), `${ iconStyle }: in the icon colour` ).toEqual( [] );
			}
		} );

		await test.step( 'See it in the menu\'s text colour on a background of its own', async () => {
			// A menu block showing the same menu, with a background and text colour picked.
			await page.goto( journal.menu.onBackground );
			const menu = page.getByRole( 'navigation', {
				name: 'Menu on a background',
			} );
			await expect( menu.locator( '.creel-menu-icon.creel-icon-fish' ) ).toBeVisible();

			for ( const iconStyle of Object.keys( ICON_STYLE_PROPERTIES ) ) {
				await putInIconStyle( page, iconStyle );
				expect( await menuIconsOnBackgroundOutOfStyle( menu, iconStyle, FISH ), `${ iconStyle }: in the text colour` ).toEqual( [] );
			}
		} );
	} );
} );
