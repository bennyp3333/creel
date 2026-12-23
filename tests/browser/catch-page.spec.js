/**
 * A catch's page, as a visitor sees it on WordPress's default block theme, at a PC's size and a
 * phone's: every section shows, Gear used's combo folds its parts, its map leaves room around the
 * catch, nothing spills sideways, and its links work. On a computer its blocks sit in two columns,
 * the shorter staying in view; below 1024 px they fold into one, in today's order. The page is
 * measured, never compared with screenshots.
 *
 * License: GPL-2.0-or-later
 */
import { test, expect } from './fixtures';
import {
	factTileRows,
	loadWholePage,
	spillingSideways,
	squaresOutOfLine,
	stripRows,
	tilesOutOfShape,
} from './layout';

test.describe( 'A catch page', () => {
	test.beforeEach( async ( { page, journal } ) => {
		await page.goto( journal.catches.full.url );
	} );

	test( 'shows every section', async ( { page, journal, press } ) => {
		const full = journal.catches.full;
		const main = page.getByRole( 'main' );

		await test.step( 'Title', async () => {
			await expect(
				main.getByRole( 'heading', { level: 1 } ),
			).toHaveText( full.title );
		} );

		await test.step( 'Catch facts', async () => {
			const facts = main.locator( '.wp-block-creel-catch-facts' );
			await expect(
				facts.getByRole( 'definition' ).filter( { hasText: full.species } ),
			).toBeVisible();
			await expect(
				facts.getByRole( 'link', { name: full.location } ),
			).toBeVisible();
		} );

		await test.step( 'Notes', async () => {
			await expect(
				main.locator( '.wp-block-creel-notes' ).getByText( full.notes ),
			).toBeVisible();
		} );

		await test.step( 'Photos & videos', async () => {
			// The cover in the frame, then every photo and the video's poster in the strip.
			const media = main.locator( '.wp-block-creel-photos-and-videos' );
			const photos = media.locator(
				'.creel-media-item:not([aria-hidden="true"]) img, .creel-media-strip img',
			);
			await expect( photos ).toHaveCount( 1 + full.photos + full.videos );
			for ( const photo of await photos.all() ) {
				await photo.scrollIntoViewIfNeeded();
				await expect( photo ).toBeVisible();
				await expect
					.poll( () => photo.evaluate( ( image ) => image.naturalWidth ) )
					.toBeGreaterThan( 0 );
			}
			// The video waits in the frame for its square.
			await expect( media.locator( 'video' ) ).toHaveCount( full.videos );
		} );

		// At 06:32 UTC-5 there, 15 hours before June 15's new moon.
		await test.step( 'Conditions', async () => {
			const conditions = main.locator( '.wp-block-creel-conditions' );
			await conditions.scrollIntoViewIfNeeded();
			await expect(
				conditions.getByRole( 'heading', {
					name: 'Conditions at 6:32 am',
				} ),
			).toBeVisible();
			// Its weather, from Open-Meteo's recorded answer: overcast, 14.3 °C, wind 23.7 km/h
			// from 345° and 1018.8 hPa, steady.
			const weather = conditions.locator( '.creel-conditions-weather' );
			await expect(
				weather.locator( '.creel-conditions-temperature' ),
			).toHaveText( '58°F' );
			await expect( weather.locator( '.creel-conditions-sky' ) ).toHaveText(
				'Overcast',
			);
			await expect(
				weather.locator( '.creel-conditions-wind-and-pressure > span' ),
			).toHaveText( [ 'Wind 15 mph N', 'Pressure 30.09 inHg, steady' ] );
			await expect(
				conditions.getByRole( 'link', {
					name: 'Weather data by Open-Meteo.com',
				} ),
			).toHaveAttribute( 'href', 'https://open-meteo.com/' );
			// The sun and moon on one line, then the water from its location's gauge on the next:
			// 1,046 ft³/s, 2.46 ft and 19.6 °C.
			const tileLines = conditions.locator( '.creel-conditions-line' );
			await expect( tileLines.nth( 0 ).locator( '.creel-conditions-tile' ) ).toHaveText( [
				'Sun stage Day',
				'Moon New moon',
			] );
			await expect( tileLines.nth( 1 ).locator( '.creel-conditions-tile' ) ).toHaveText( [
				'Flow 1,046 ft³/s',
				'Level 2.46 ft',
				'Water temperature 67°F',
			] );
			await expect(
				conditions.getByRole( 'link', {
					name: 'Water data: U.S. Geological Survey',
				} ),
			).toHaveAttribute( 'href', 'https://www.usgs.gov/' );
			// No tile's text wraps: each label and value is on one line, and so is each part of
			// the big tile (the wind's beside its arrow).
			for ( const text of await conditions
				.locator(
					'.creel-conditions-tile dt span, .creel-conditions-tile dd, .creel-conditions-weather-text > p:not(.creel-conditions-wind-and-pressure), .creel-conditions-wind-and-pressure > span',
				)
				.all() ) {
				expect(
					await text.evaluate( ( element ) => {
						const walker = document.createTreeWalker(
							element,
							window.NodeFilter.SHOW_TEXT,
						);
						const lines = [];
						while ( walker.nextNode() ) {
							if ( walker.currentNode.textContent.trim() ) {
								const range = document.createRange();
								range.selectNodeContents( walker.currentNode );
								lines.push( range.getClientRects().length );
							}
						}
						return lines;
					} ),
				).toEqual( [ 1 ] );
			}
		} );

		await test.step( 'Map', async () => {
			const map = main.locator( '.wp-block-creel-map' );
			await map.scrollIntoViewIfNeeded();
			await expect( map.locator( '.creel-map.leaflet-container' ) ).toBeVisible();
			await expect(
				map.locator( '.creel-map-pin, .leaflet-overlay-pane path' ),
			).toBeVisible();
			await expect( map.locator( '.creel-map-caption' ) ).toBeVisible();
		} );

		await test.step( 'Gear used', async () => {
			const gear = main.locator( '.wp-block-creel-gear-used' );
			await expect(
				gear.getByRole( 'heading', { name: 'Gear used' } ),
			).toBeVisible();
			// The combo's parts, folded, are named in its summary.
			await expect( gear.locator( 'summary' ) ).toHaveText( 'Rod, Reel, Main line' );
			await press( gear.locator( 'summary' ) );
			for ( const name of full.gear ) {
				await expect( gear.getByText( name ).first() ).toBeVisible();
			}
		} );

		await test.step( 'Fishing session', async () => {
			const session = main.locator( '.wp-block-creel-fishing-session' );
			await expect(
				session.getByRole( 'link', { name: journal.session.title } ),
			).toBeVisible();
			await expect(
				session.getByRole( 'link', {
					name: journal.catches.other.title,
				} ),
			).toBeVisible();
		} );
	} );

	test( 'folds a combo\'s Gear used parts, opening and closing by tap, click or key', async ( {
		page,
		journal,
		press,
	} ) => {
		const gear = page.locator( '.wp-block-creel-gear-used' );
		const fold = gear.locator( '.creel-gear-parts-fold' );
		const summary = fold.locator( 'summary' );
		const { rod, reel, line, combo, bait, tackle } = journal.gear;

		await test.step( 'The parts start folded under the combo\'s row', async () => {
			for ( const name of [ combo, bait, tackle ] ) {
				await expect( gear.getByText( name ) ).toBeVisible();
			}
			await expect( summary ).toHaveText( 'Rod, Reel, Main line' );
			for ( const name of [ rod, reel, line ] ) {
				await expect( gear.getByText( name ) ).toBeHidden();
			}
		} );

		await test.step( 'A tap or click opens them, and another closes them', async () => {
			await press( summary );
			for ( const name of [ rod, reel, line ] ) {
				await expect( gear.getByText( name ) ).toBeVisible();
			}
			await press( summary );
			await expect( gear.getByText( rod ) ).toBeHidden();
		} );

		await test.step( 'So do the keyboard\'s Enter and Space', async () => {
			await summary.focus();
			await page.keyboard.press( 'Enter' );
			await expect( fold ).toHaveAttribute( 'open' );
			await expect( gear.getByText( rod ) ).toBeVisible();
			await page.keyboard.press( 'Space' );
			await expect( fold ).not.toHaveAttribute( 'open' );
			await expect( gear.getByText( rod ) ).toBeHidden();
		} );
	} );

	// Two zoom levels out from the closest framing, so the map shows where the catch is.
	test( 'frames the catch with room around it', async ( { page, journal } ) => {
		await test.step( 'A pin starts at zoom level 13', async () => {
			const map = page.locator( '.wp-block-creel-map .creel-map' );
			await map.scrollIntoViewIfNeeded();
			await expect( map.locator( '.creel-map-pin' ) ).toBeVisible();
			await expect(
				map.locator( 'img.leaflet-tile[src*="/13/"]' ).first(),
			).toBeAttached();
			await expect(
				map.locator( 'img.leaflet-tile:not([src*="/13/"])' ),
			).toHaveCount( 0 );
		} );

		await test.step( 'A square takes up at most a quarter of the map', async () => {
			await page.goto( journal.map.newest[ 0 ].url );
			const map = page.locator( '.wp-block-creel-map .creel-map' );
			await map.scrollIntoViewIfNeeded();
			const square = map.locator( '.leaflet-overlay-pane path' );
			await expect( square ).toBeVisible();
			const frame = await map.boundingBox();
			const drawn = await square.boundingBox();
			expect( drawn.width / frame.width ).toBeLessThanOrEqual( 0.26 );
			expect( drawn.height / frame.height ).toBeLessThanOrEqual( 0.26 );
		} );
	} );

	// The map isn't the Map page's, so the mouse wheel scrolls the page past it, unless it's full
	// screen: there's no page to scroll.
	test( 'zooms with a plain scroll of the mouse wheel only in full screen @pc', async ( {
		page,
		press,
	} ) => {
		const map = page.locator( '.wp-block-creel-map .creel-map' );
		const hint = map.locator( '.creel-map-hint' );
		// A scroll zooms in by a level or two, as Leaflet rounds it.
		const zoomedIn = map.locator( 'img.leaflet-tile:not([src*="/13/"])' );
		// Scrolls up over the map's middle.
		const wheelOver = async () => {
			await map.hover();
			await page.mouse.wheel( 0, -100 );
		};
		await expect( map.locator( '.creel-map-pin' ) ).toBeVisible();

		await test.step( 'A plain scroll shows the hint and leaves the map at level 13', async () => {
			await wheelOver();
			await expect( hint ).toHaveText( 'Hold Ctrl and scroll to zoom the map' );
			await expect( hint ).toHaveCSS( 'opacity', '1' );
			// Once the hint has gone, the map has had time to zoom, if it was going to.
			await expect( hint ).toHaveCSS( 'opacity', '0' );
			await expect( zoomedIn ).toHaveCount( 0 );
		} );

		await test.step( 'In full screen, a plain scroll zooms in, with no hint', async () => {
			await press( map.getByRole( 'button', { name: 'Full screen', exact: true } ) );
			await expect(
				map.getByRole( 'button', { name: 'Exit full screen' } ),
			).toBeVisible();
			await wheelOver();
			await expect( zoomedIn.first() ).toBeAttached();
			// Read once, not waited for: a hint shown by the scroll would stay up well past the zoom.
			expect(
				await hint.evaluate( ( shown ) =>
					shown.classList.contains( 'is-shown' ),
				),
			).toBe( false );
		} );

		await test.step( 'Out of full screen, a plain scroll shows the hint again', async () => {
			await press( map.getByRole( 'button', { name: 'Exit full screen' } ) );
			await expect(
				map.getByRole( 'button', { name: 'Full screen', exact: true } ),
			).toBeVisible();
			await wheelOver();
			await expect( hint ).toHaveCSS( 'opacity', '1' );
		} );
	} );

	test( 'spills nothing sideways', async ( { page } ) => {
		await loadWholePage( page );
		expect( await spillingSideways( page ) ).toEqual( [] );
	} );

	// Links off the site, such as the sample gear's shops, are made up, so they aren't followed. Nor
	// are hidden ones, which a visitor can't press, such as the comment form's Cancel reply.
	test( 'has links that work', async ( { page, journal, press, baseURL } ) => {
		const links = page
			.getByRole( 'main' )
			.locator( 'a[href]:not([role="button"]):visible' );
		const addresses = await links.evaluateAll( ( found ) =>
			found.map( ( link ) => link.href ),
		);
		const site = new URL( baseURL ).origin;
		const onSite = addresses
			.map( ( address, index ) => ( { address, index } ) )
			.filter( ( { address } ) => new URL( address ).origin === site );
		// The location, the fishing session and its other catch. The photos open the photo viewer.
		expect( onSite.length ).toBeGreaterThanOrEqual( 3 );

		for ( const { address, index } of onSite ) {
			await test.step( address, async () => {
				await page.goto( journal.catches.full.url );
				const opened = page.waitForResponse(
					( response ) =>
						response.request().isNavigationRequest() &&
						response.frame() === page.mainFrame(),
				);
				await press( links.nth( index ) );
				expect( ( await opened ).status() ).toBe( 200 );
				await expect( page ).toHaveURL( address );
			} );
		}
	} );
} );

// Two columns on a computer, folding below 1024 px (decided in #184).
test.describe( 'A catch page\'s columns', () => {
	/**
	 * The page's blocks in today's order, the order they take in one column.
	 */
	const TODAYS_ORDER = [
		'h1.wp-block-post-title',
		'.wp-block-creel-catch-facts',
		'.wp-block-creel-notes',
		'.wp-block-creel-photos-and-videos',
		'.wp-block-creel-conditions',
		'.wp-block-creel-map',
		'.wp-block-creel-gear-used',
		'.wp-block-creel-fishing-session',
		'.wp-block-creel-like',
		'.wp-block-comments',
	];

	/**
	 * Where a part of the page is on it, scrolled or not.
	 *
	 * @param {import('@playwright/test').Locator} part The part.
	 * @return {Promise<{x: number, y: number, width: number, height: number}>} Its box, from the page's top.
	 */
	const onThePage = ( part ) =>
		part.evaluate( ( element ) => {
			const box = element.getBoundingClientRect();
			return { x: box.x, y: box.y + window.scrollY, width: box.width, height: box.height };
		} );

	test.describe( 'at a computer\'s width', () => {
		test.use( { viewport: { width: 1440, height: 900 } } );

		test( 'sit side by side across the wide width, the shorter staying in view @pc', async ( {
			page,
			journal,
		} ) => {
			await page.goto( journal.catches.full.url );
			await loadWholePage( page );
			const columns = page.locator( '.creel-page-columns' );
			const [ left, right ] = await columns.locator( '> .wp-block-column' ).all();

			await test.step( 'Two even halves, 48 px apart, across the wide width', async () => {
				const both = await columns.boundingBox();
				const wide = await columns.evaluate( ( element ) =>
					parseFloat( window.getComputedStyle( element ).maxWidth ),
				);
				const room = await page.getByRole( 'main' ).evaluate( ( element ) => {
					const style = window.getComputedStyle( element );
					return element.clientWidth - parseFloat( style.paddingLeft ) - parseFloat( style.paddingRight );
				} );
				expect( both.width ).toBeCloseTo( Math.min( wide, room ), 0 );
				const [ one, other ] = [ await left.boundingBox(), await right.boundingBox() ];
				expect( Math.abs( one.width - other.width ) ).toBeLessThanOrEqual( 1 );
				expect( other.x - ( one.x + one.width ) ).toBeCloseTo( 48, 0 );
				expect( one.y ).toBeCloseTo( other.y, 0 );
				await expect( left.locator( '.wp-block-creel-photos-and-videos' ) ).toBeVisible();
				await expect( right.getByRole( 'heading', { level: 1 } ) ).toBeVisible();
			} );

			await test.step( 'Like and the comments under both, at the content width in the middle', async () => {
				const both = await onThePage( columns );
				for ( const under of [ '.wp-block-creel-like', '.wp-block-comments' ] ) {
					const box = await onThePage( page.locator( under ) );
					expect( box.y ).toBeGreaterThan( both.y + both.height );
					expect( box.width ).toBeLessThan( ( both.width / 2 ) + 100 );
					expect( box.x + ( box.width / 2 ) ).toBeCloseTo( both.x + ( both.width / 2 ), 0 );
				}
			} );

			await test.step( 'The shorter column stays in view until the longer ends', async () => {
				const [ shorter, longer ] = (
					await Promise.all(
						[ left, right ].map( async ( column ) => ( { column, box: await onThePage( column ) } ) ),
					)
				).sort( ( one, other ) => one.box.height - other.box.height );
				expect( longer.box.height - shorter.box.height ).toBeGreaterThan( 200 );
				const view = page.viewportSize().height;
				const longerFoot = longer.box.y + longer.box.height;

				// Scrolled until the longer column's foot is just under the window's: the shorter
				// holds 24 px from the window's top, or, taller than the window, its foot 24 px above
				// the window's.
				const scrolled = longerFoot - view - 20;
				await page.evaluate( ( top ) => window.scrollTo( 0, top ), scrolled );
				const held = await shorter.column.boundingBox();
				expect( held.y + held.height ).toBeCloseTo( Math.min( 24 + held.height, view - 24 ), 0 );
				// Below where it would be, gone up with the page.
				expect( held.y ).toBeGreaterThan( shorter.box.y - scrolled + 100 );

				// Past the longer column's foot, it goes with the page, its foot at the columns'.
				await page.evaluate( ( top ) => window.scrollTo( 0, top ), longerFoot - view + 200 );
				const [ gone, end ] = [ await shorter.column.boundingBox(), await columns.boundingBox() ];
				expect( gone.y + gone.height ).toBeCloseTo( end.y + end.height, 0 );
			} );

			await test.step( 'Nothing spills sideways', async () => {
				expect( await spillingSideways( page ) ).toEqual( [] );
			} );
		} );
	} );

	// About 460 px each, where the blocks take round 3's narrow looks.
	test( 'at their narrowest, at 1024 px, sit side by side with nothing out of shape @pc', async ( {
		page,
		journal,
	} ) => {
		await page.setViewportSize( { width: 1024, height: 800 } );
		await page.goto( journal.catches.full.url );
		await loadWholePage( page );

		const [ left, right ] = await page.locator( '.creel-page-columns > .wp-block-column' ).all();
		const [ one, other ] = [ await left.boundingBox(), await right.boundingBox() ];
		expect( one.y ).toBeCloseTo( other.y, 0 );
		expect( other.x ).toBeGreaterThan( one.x + one.width );
		expect( one.width ).toBeLessThan( 480 );
		expect( tilesOutOfShape( await factTileRows( page.locator( '.wp-block-creel-catch-facts' ) ) ) ).toEqual( [] );
		expect( squaresOutOfLine( await stripRows( page.locator( '.creel-media-strip' ) ), 3 ) ).toEqual( [] );
		expect( await spillingSideways( page ) ).toEqual( [] );
	} );

	test( 'fold below 1024 px into today\'s order, at the content width', async ( {
		page,
		journal,
	} ) => {
		// A phone as it is, a PC's window narrowed.
		await page.setViewportSize( { ...page.viewportSize(), width: Math.min( page.viewportSize().width, 1000 ) } );
		await page.goto( journal.catches.full.url );
		await loadWholePage( page );

		const boxes = [];
		for ( const block of TODAYS_ORDER ) {
			boxes.push( await onThePage( page.locator( block ).first() ) );
		}
		for ( let index = 1; index < boxes.length; index++ ) {
			expect(
				boxes[ index ].y,
				`${ TODAYS_ORDER[ index ] } should be under ${ TODAYS_ORDER[ index - 1 ] }.`,
			).toBeGreaterThanOrEqual( boxes[ index - 1 ].y + boxes[ index - 1 ].height );
		}
		// The like button's width is the content width, as every block's is.
		const like = boxes.at( -2 );
		for ( const [ index, box ] of boxes.entries() ) {
			expect( box.x, `${ TODAYS_ORDER[ index ] } should start where Like does.` ).toBeCloseTo( like.x, 0 );
			expect( box.width, `${ TODAYS_ORDER[ index ] } should be as wide as Like.` ).toBeCloseTo( like.width, 0 );
		}
		expect( await spillingSideways( page ) ).toEqual( [] );
	} );
} );
