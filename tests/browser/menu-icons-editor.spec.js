/**
 * Menu icons, on a PC: in the Site Editor the angler selects an item of the site's menu, and its
 * Icon panel, from creel, lists all of creel's icons in groups, creel's pages first, None picked
 * at first. The icon picked shows in front of the item's words in the site's header, as big as
 * they are, a gap of 45% of their size before them, in the icon style: in the icon colour, or in
 * the menu's text colour on a menu with a background of its own.
 *
 * Each menu block has an Icons panel of its own, so the header's bar and the theme's phone menu
 * (Ipsum's Navigation Overlay, a menu block of its own drawn inside the header's) show the same
 * menu's icons each as set. A menu that's a Page List gets a note on how to give its items icons.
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

	// The menu as the sample journal made it, with no icon picked, and the theme's header and phone
	// menu as it has them: before, whatever an earlier run left, and after, for the tests that
	// follow.
	const unpick = async ( { requestUtils, journal } ) => {
		await requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/navigation/${ journal.menu.id }`,
			data: { content: journal.menu.content },
		} );
		await requestUtils.deleteAllTemplates( 'wp_template_part' );
	};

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
				'Newspaper',
				'Envelope',
				'Person',
			] );
			// Each drawn by creel, in the icon style. Two-tone is put on the page rather than read from
			// Settings › creel, where the phone's catch page tests (catch-page-cards.spec.js) may have
			// saved another style meanwhile. Menu_Icons_Editor_Test checks the saved style reaches it.
			await putInIconStyle( page, 'two-tone' );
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

	test( 'say how to give a Page List\'s items icons, in the menu block\'s Icons panel', async ( {
		admin,
		editor,
		page,
		requestUtils,
	} ) => {
		// A draft, so the theme's menu blocks don't show it.
		const pageList = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/navigation',
			data: {
				title: 'A Page List',
				status: 'draft',
				content: '<!-- wp:page-list /-->',
			},
		} );
		try {
			await admin.visitSiteEditor( {
				postId: pageList.id,
				postType: 'wp_navigation',
				canvas: 'edit',
			} );
			const icons = await iconsPanel( page, editor );
			await expect( icons ).toContainText(
				'To give items icons, select the page list and press Edit, which turns it into a link per page.',
			);
		} finally {
			await requestUtils.rest( {
				method: 'DELETE',
				path: `/wp/v2/navigation/${ pageList.id }`,
				params: { force: true },
			} );
		}
	} );

	test( 'show in the header\'s bar and its phone menu each as its own Icons panel sets them', async ( {
		admin,
		editor,
		page,
		requestUtils,
		journal,
	} ) => {
		test.setTimeout( 120_000 );
		// Fish picked for Catches.
		await requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/navigation/${ journal.menu.id }`,
			data: {
				content: journal.menu.content.replace(
					'"label":"Catches",',
					'"label":"Catches","creelIcon":"fish",',
				),
			},
		} );
		const [ theme ] = await requestUtils.rest( {
			path: '/wp/v2/themes',
			params: { status: 'active' },
		} );

		await test.step( 'Set the header\'s menu block: 150%, a 20% gap, above the words', async () => {
			await admin.visitSiteEditor( {
				postId: `${ theme.stylesheet }//header`,
				postType: 'wp_template_part',
				canvas: 'edit',
			} );
			const icons = await iconsPanel( page, editor );
			await expect( icons.getByRole( 'checkbox', { name: 'Show icons' } ) ).toBeChecked();
			await expect( icons.getByRole( 'slider', { name: 'Icon size' } ) ).toHaveValue( '100' );
			await expect( icons.getByRole( 'slider', { name: 'Gap' } ) ).toHaveValue( '45' );
			await expect( icons.getByRole( 'radio', { name: 'Before the words' } ) ).toBeChecked();

			await icons.getByRole( 'slider', { name: 'Icon size' } ).fill( '150' );
			await icons.getByRole( 'slider', { name: 'Gap' } ).fill( '20' );
			await icons.getByRole( 'radio', { name: 'Above the words' } ).click();
			await saveEverything( page );
		} );

		await test.step( 'Set the phone menu\'s: 75%, a 30% gap, before the words', async () => {
			await admin.visitSiteEditor( {
				postId: `${ theme.stylesheet }//navigation-overlay`,
				postType: 'wp_template_part',
				canvas: 'edit',
			} );
			const icons = await iconsPanel( page, editor );
			await expect( icons.getByRole( 'slider', { name: 'Icon size' } ) ).toHaveValue( '100' );

			// Show icons off hides the panel's other settings.
			await icons.getByRole( 'checkbox', { name: 'Show icons' } ).uncheck();
			await expect( icons.getByRole( 'slider' ) ).toHaveCount( 0 );
			await icons.getByRole( 'checkbox', { name: 'Show icons' } ).check();

			await icons.getByRole( 'slider', { name: 'Icon size' } ).fill( '75' );
			await icons.getByRole( 'slider', { name: 'Gap' } ).fill( '30' );
			await saveEverything( page );
		} );

		await test.step( 'See the header\'s bar: the fish half as big again as the words, over them', async () => {
			await page.goto( '/' );
			const catches = page
				.getByRole( 'banner' )
				.getByRole( 'link', { name: 'Catches', exact: true } )
				.and( page.locator( ':visible' ) );
			const fit = await fitOf( catches );
			expect( fit.size ).toBeCloseTo( 1.5, 2 );
			expect( fit.below, 'Half the gap, as the line\'s own spacing parts them too.' ).toBeCloseTo( 0.1, 2 );
			expect( fit.across, 'Centred over the words.' ).toBeLessThan( 0.05 );
		} );

		await test.step( 'See the phone menu: the fish three-quarters as big as its words, before them', async () => {
			await page.setViewportSize( { width: 360, height: 780 } );
			await page.goto( '/' );
			await page.getByRole( 'banner' ).getByRole( 'button', { name: 'Open menu' } ).click();
			const catches = page
				.locator( '.wp-block-navigation__overlay-container' )
				.getByRole( 'link', { name: 'Catches', exact: true } );
			await expect( catches ).toBeVisible();
			const fit = await fitOf( catches );
			expect( fit.size ).toBeCloseTo( 0.75, 2 );
			expect( fit.gap ).toBeCloseTo( 0.3, 2 );
			expect( fit.down, 'In line with the words.' ).toBeLessThan( 0.2 );
		} );
	} );
} );

/**
 * Selects the menu block the Site Editor shows, and opens the Icons panel in its sidebar.
 *
 * @param {import('@playwright/test').Page} page   The Site Editor.
 * @param {Object}                          editor The editor's utilities.
 * @return {Promise<import('@playwright/test').Locator>} The panel.
 */
async function iconsPanel( page, editor ) {
	await page.waitForFunction(
		() =>
			window.wp?.data
				?.select( 'core/block-editor' )
				.getBlocksByName( 'core/navigation' ).length > 0,
	);
	await page.evaluate( () => {
		const [ menuBlock ] = window.wp.data
			.select( 'core/block-editor' )
			.getBlocksByName( 'core/navigation' );
		window.wp.data.dispatch( 'core/block-editor' ).selectBlock( menuBlock );
	} );
	await editor.openDocumentSettingsSidebar();
	const sidebar = page.getByRole( 'region', { name: 'Editor settings' } );
	// The menu block's sidebar opens on its list of items: the panel is under Settings.
	const settings = sidebar.getByRole( 'tab', { name: 'Settings' } );
	if ( await settings.isVisible() ) {
		await settings.click();
	}
	const toggle = sidebar.getByRole( 'button', { name: 'Icons from creel' } );
	await expect( toggle ).toHaveAttribute( 'aria-expanded', 'true' );
	return sidebar.locator( '.creel-menu-icons-panel' );
}

/**
 * Saves what the Site Editor changed: the template part, and the menu if the menu block picked one.
 *
 * @param {import('@playwright/test').Page} page The Site Editor.
 */
async function saveEverything( page ) {
	const topBar = page.getByRole( 'region', { name: 'Editor top bar' } );
	await topBar.getByRole( 'button', { name: 'Save', exact: true } ).click();
	// With more than one change to save, the save panel opens to list them.
	const saveAll = page
		.getByRole( 'region', { name: /(Editor publish|Save panel)/ } )
		.getByRole( 'button', { name: 'Save', exact: true } );
	const saved = page
		.getByRole( 'button', { name: 'Dismiss this notice' } )
		.getByText( /(updated|published)\./ )
		.first();
	await expect( saveAll.or( saved ).first() ).toBeVisible();
	if ( await saveAll.isVisible() ) {
		await saveAll.click();
	}
	await expect( saved ).toBeVisible();
}

/**
 * Where a menu item's icon sits by its words, in ems of the item's text.
 *
 * @param {import('@playwright/test').Locator} link The item's link.
 * @return {Promise<{size: number, gap: number, below: number, across: number, down: number}>} Its
 *         height; the gap after it, before the words, and below it, above them; and how far its
 *         middle is from theirs, across and down.
 */
function fitOf( link ) {
	return link.evaluate( ( item ) => {
		const icon = item.querySelector( '.creel-menu-icon' ).getBoundingClientRect();
		const words = item.querySelector( '.wp-block-navigation-item__label' ).getBoundingClientRect();
		const size = parseFloat( window.getComputedStyle( item ).fontSize );
		return {
			size: icon.height / size,
			gap: ( words.left - icon.right ) / size,
			below: ( words.top - icon.bottom ) / size,
			across: Math.abs( ( icon.left + ( icon.width / 2 ) ) - ( words.left + ( words.width / 2 ) ) ) / size,
			down: Math.abs( ( icon.top + ( icon.height / 2 ) ) - ( words.top + ( words.height / 2 ) ) ) / size,
		};
	} );
}
