<?php
/**
 * Tests for menu icons picked on a menu's items: each item's icon before its words, wherever the
 * menu shows, in the site's icon style, with creel's look loaded on the page for it.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

/**
 * In the Site Editor the angler picks one of creel's icons for each item of the site's menu, and
 * it shows in front of the item's words wherever that menu shows (decided in #183).
 */
final class Menu_Icons_Picked_Test extends Journal_Test_Case {

	use Menu_Reading;

	public function test_a_picked_icon_shows_before_its_items_words_hidden_from_screen_readers(): void {
		$menu = $this->menu(
			'<!-- wp:navigation-link {"label":"Catches","url":"/catches/","kind":"post-type","creelIcon":"fish"} /-->'
			. '<!-- wp:navigation-link {"label":"About","url":"/about/","kind":"post-type"} /-->'
		);

		$this->assertSame(
			array(
				'Catches' => 'fish',
				'About'   => '',
			),
			$this->menu_items( $this->page_holding( $this->navigation( $menu ) ) ),
			'An item has no icon until one is picked.'
		);
	}

	public function test_home_link_custom_link_and_submenu_items_show_theirs(): void {
		$menu = $this->menu(
			'<!-- wp:home-link {"label":"Home","creelIcon":"house"} /-->'
			. '<!-- wp:navigation-link {"label":"Shop","url":"https://shop.example/","kind":"custom","creelIcon":"price-tag"} /-->'
			. '<!-- wp:navigation-submenu {"label":"Fishing","url":"/catches/","kind":"post-type","creelIcon":"rod"} -->'
			. '<!-- wp:navigation-link {"label":"Map","url":"/map/","kind":"post-type","creelIcon":"pin"} /-->'
			. '<!-- wp:navigation-link {"label":"Gear","url":"/gear/","kind":"post-type"} /-->'
			. '<!-- /wp:navigation-submenu -->'
		);

		$expected = array(
			'Home'    => 'house',
			'Shop'    => 'price-tag',
			'Fishing' => 'rod',
			'Map'     => 'pin',
			'Gear'    => '',
		);
		$this->assertSame( $expected, $this->menu_items( $this->page_holding( $this->navigation( $menu ) ) ) );
		$this->assertSame( $expected, $this->menu_items( $this->page_holding( $this->navigation( $menu, array( 'openSubmenusOnClick' => true ) ) ) ), 'A submenu opened by a click is a button, with its icon too.' );
	}

	public function test_an_icon_creel_doesnt_draw_shows_nothing(): void {
		$menu = $this->menu(
			'<!-- wp:navigation-link {"label":"Catches","url":"/catches/","kind":"post-type","creelIcon":"kraken"} /-->'
			// As the editor saves it, with <, > and " escaped.
			. '<!-- wp:navigation-link {"label":"About","url":"/about/","kind":"post-type","creelIcon":"\u0022\u003e\u003cscript\u003ealert(1)\u003c/script\u003e"} /-->'
		);

		$html = $this->page_holding( $this->navigation( $menu ) );
		$this->assertSame(
			array(
				'Catches' => '',
				'About'   => '',
			),
			$this->menu_items( $html )
		);
		$this->assertStringNotContainsString( '<script>alert(1)', $html );
	}

	public function test_a_menu_showing_icons_loads_creels_look_in_the_icon_style_on_any_page(): void {
		$this->theme_json( $this->palette_of( 'base', 'contrast', 'accent-1' ) );
		$menu = $this->menu( '<!-- wp:navigation-link {"label":"Catches","url":"/catches/","kind":"post-type","creelIcon":"fish"} /-->' );

		$fill = array(
			'line'     => 'none',
			'two-tone' => 'color-mix(in srgb,currentColor 24%,transparent)',
			'colour'   => 'initial',
		);
		foreach ( $fill as $style => $its_fill ) {
			update_option( Creel\Settings::OPTION, array( 'icon_style' => $style ) );
			foreach ( array(
				'a menu'                              => array(),
				'a menu with a background of its own' => array(
					'backgroundColor' => 'contrast',
					'textColor'       => 'base',
				),
			) as $which => $attributes ) {
				// A page with no creel block: only the menu's icon needs creel's look.
				$html = $this->page_holding( '<!-- wp:paragraph --><p>Hello.</p><!-- /wp:paragraph -->' . $this->navigation( $menu, $attributes ) );

				$this->assertSame( array( 'Catches' => 'fish' ), $this->menu_items( $html ), "{$style}, {$which}." );
				$this->assertSame( 1, preg_match_all( '#<link[^>]*\bid=[\'"]' . Creel\Look::STYLE . '-css[\'"]#', $html ), "{$style}, {$which}: creel's look should load once." );
				$look = $this->look_properties( $html );
				$this->assertSame( array( 'var(--wp--preset--color--accent-1)', $its_fill ), array( $look['--creel-icon-colour'], $look['--creel-icon-fill'] ), "{$style}, {$which}: in the icon style, in the icon colour." );
			}
		}
	}

	public function test_the_newspaper_picked_for_a_posts_item_is_drawn_in_each_icon_style_as_its_menu_block_sets(): void {
		$this->theme_json( $this->palette_of( 'base', 'contrast', 'accent-1' ) );
		$menu     = $this->menu(
			'<!-- wp:navigation-link {"label":"Reviews and recaps","url":"/reviews-and-recaps/","kind":"post-type","creelIcon":"newspaper"} /-->'
			. '<!-- wp:navigation-link {"label":"Posts","url":"/posts/","kind":"post-type"} /-->'
		);
		$settings = array(
			'creelIconSize'     => 150,
			'creelIconGap'      => 20,
			'creelIconPosition' => 'above',
		);

		// Each style's fill, and its lines' and dots' ink: Colour's dark, or the icon colour's.
		$looks = array(
			'line'     => array( 'none', 'initial' ),
			'two-tone' => array( 'color-mix(in srgb,currentColor 24%,transparent)', 'initial' ),
			'colour'   => array( 'initial', '#263238' ),
		);
		$pages = array();
		foreach ( $looks as $style => list( $fill, $ink ) ) {
			update_option( Creel\Settings::OPTION, array( 'icon_style' => $style ) );
			$html            = $this->page_holding( $this->navigation( $menu, $settings ) );
			$pages[ $style ] = $html;

			$this->assertSame(
				array(
					'Reviews and recaps' => array(
						'icon'     => 'newspaper',
						'size'     => '1.5em',
						'gap'      => '0.2em',
						'position' => 'above',
					),
					'Posts'              => null,
				),
				$this->menu_icons( $html ),
				"{$style}: picked by hand, as the menu block sets it; nothing picks it for a posts item."
			);
			$look = $this->look_properties( $html );
			$this->assertSame(
				array( 'var(--wp--preset--color--accent-1)', $fill, $ink ),
				array( $look['--creel-icon-colour'], $look['--creel-icon-fill'], $look['--creel-icon-ink'] ),
				"{$style}: in the icon style, in the icon colour."
			);
		}

		// The drawing is the same in each style, which the look's properties above colour: lines,
		// with the newsprint and the headline as fill regions, which Two-tone tints and Colour fills
		// in the newspaper's own colours.
		$this->assertSame( 1, preg_match( '#<svg\b[^>]*\bcreel-icon-newspaper\b[^>]*>.*?</svg>#s', $pages['colour'], $drawn ), 'The newspaper should be drawn.' );
		$this->assertStringContainsString( '<path class="f" ', $drawn[0], 'The newsprint should be a fill region.' );
		$this->assertStringContainsString( '<rect class="f2" ', $drawn[0], 'The headline should be the second fill region.' );
		$this->assertStringContainsString( '--creel-icon-c1:#eceff1;--creel-icon-c2:#546e7a', $drawn[0], 'Grey newsprint and a dark slate headline, for Colour.' );
	}

	public function test_the_page_a_visitor_is_on_is_left_to_the_theme_to_mark(): void {
		$about_id = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'About',
			)
		);
		$item     = '<!-- wp:navigation-link ' . wp_json_encode(
			array(
				'label'     => 'About',
				'type'      => 'page',
				'id'        => $about_id,
				'url'       => get_permalink( $about_id ),
				'kind'      => 'post-type',
				'creelIcon' => 'person',
			)
		) . ' /-->';
		$menu     = $this->menu( $item );
		wp_update_post(
			array(
				'ID'           => $about_id,
				'post_content' => $this->navigation( $menu ),
			)
		);

		$on_it     = $this->page_as_visitor( $about_id );
		$elsewhere = $this->page_holding( $this->navigation( $menu ) );
		$this->assertStringContainsString( 'aria-current="page"', $on_it, 'WordPress marks it as the page the visitor is on.' );
		$this->assertSame( $this->item_html( $elsewhere ), str_replace( ' current-menu-item', '', str_replace( ' aria-current="page"', '', $this->item_html( $on_it ) ) ), 'creel marks nothing more.' );
	}

	public function test_a_page_list_and_a_menu_with_no_icon_picked_are_left_as_they_are(): void {
		self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'About the angler',
			)
		);
		$page_list = $this->menu( '<!-- wp:page-list /-->' );
		$no_picks  = $this->menu( '<!-- wp:navigation-link {"label":"Catches","url":"/catches/","kind":"post-type"} /-->' );

		foreach ( array(
			'a Page List'        => $page_list,
			'a menu of no picks' => $no_picks,
		) as $which => $menu ) {
			$html  = $this->page_holding( $this->navigation( $menu ) );
			$items = $this->menu_items( $html );
			$this->assertNotEmpty( $items, "{$which} should show its items." );
			$this->assertSame( array_fill_keys( array_keys( $items ), '' ), $items, "{$which}: no icons." );
			$this->assertStringNotContainsString( Creel\Look::STYLE . '-css', $html, "{$which}: creel's look isn't needed." );
		}
		$this->assertArrayHasKey( 'About the angler', $this->menu_items( $this->page_holding( $this->navigation( $page_list ) ) ), 'A Page List lists the pages.' );
	}

	/**
	 * The first menu item on a page, as HTML.
	 *
	 * @param string $html The page.
	 */
	private function item_html( string $html ): string {
		$this->assertSame( 1, preg_match( '#<li\b[^>]*\bwp-block-navigation-item\b.*?</li>#s', $html, $item ), 'The page should show a menu item.' );

		return $item[0];
	}
}
