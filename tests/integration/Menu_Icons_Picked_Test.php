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
	 * A published menu, as the Site Editor saves one: a wp_navigation post of its items.
	 *
	 * @param string $items The items' block markup.
	 * @return int The menu's ID.
	 */
	private function menu( string $items ): int {
		return self::factory()->post->create(
			array(
				'post_type'    => 'wp_navigation',
				'post_title'   => 'Header menu',
				'post_content' => $items,
			)
		);
	}

	/**
	 * A menu block (WordPress's Navigation block) showing a menu.
	 *
	 * @param int                  $menu_id    The menu.
	 * @param array<string, mixed> $attributes The block's other settings, such as a background colour.
	 * @return string Its block markup.
	 */
	private function navigation( int $menu_id, array $attributes = array() ): string {
		return '<!-- wp:navigation ' . wp_json_encode( array( 'ref' => $menu_id ) + $attributes ) . ' /-->';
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

	/**
	 * The items menu blocks on a page show, by their words, each with its icon's name, or '' for
	 * none, checking each icon is the first thing in its link, hidden from screen readers.
	 *
	 * @param string $html The page.
	 * @return array<string, string>
	 */
	private function menu_items( string $html ): array {
		$document = new DOMDocument();
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING );

		$items = array();
		foreach ( $this->find( $document->documentElement, '//*[' . $this->has_class( 'wp-block-navigation-item__content' ) . ']' ) as $link ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
			$words = $this->text_of( $link );
			$icons = $this->find( $link, './/*[local-name()="svg"][' . $this->has_class( 'creel-icon' ) . ']' );
			if ( ! $icons ) {
				$items[ $words ] = '';
				continue;
			}

			$this->assertCount( 1, $icons, "{$words} should have one icon." );
			$this->assertSame( $icons[0], $link->firstElementChild, "{$words}'s icon should come before its words." ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
			$this->assertSame( 'true', $icons[0]->getAttribute( 'aria-hidden' ), "{$words}'s icon should be hidden from screen readers, as the words name the link." );
			$this->assertContains( 'creel-menu-icon', $this->classes( $icons[0] ), "{$words}'s icon should be a menu icon." );
			$this->assertSame( 1, preg_match( '/(?:^|\s)creel-icon-([a-z-]+)(?:\s|$)/', $icons[0]->getAttribute( 'class' ), $name ) );
			$items[ $words ] = $name[1];
		}

		return $items;
	}
}
