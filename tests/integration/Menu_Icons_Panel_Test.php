<?php
/**
 * Tests for each menu block's Icons panel: whether its items' icons show, how big they are, the
 * gap after them, and whether they sit before the words or above them.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

/**
 * Each menu block (WordPress's Navigation block) has an Icons panel of its own, so the header's
 * bar and the phone menu can show the same menu's icons differently (decided in #183).
 */
final class Menu_Icons_Panel_Test extends Journal_Test_Case {

	use Menu_Reading;

	/**
	 * A menu of every kind of item, each with an icon picked: by its words, the icon.
	 */
	private const PICKED = array(
		'Catches' => 'fish',
		'Fishing' => 'calendar',
		'Map'     => 'pin',
		'Home'    => 'house',
	);

	/**
	 * Those items' block markup.
	 */
	private const EVERY_KIND = '<!-- wp:navigation-link {"label":"Catches","url":"/catches/","kind":"post-type","creelIcon":"fish"} /-->'
		. '<!-- wp:navigation-submenu {"label":"Fishing","url":"/sessions/","kind":"post-type","creelIcon":"calendar"} -->'
		. '<!-- wp:navigation-link {"label":"Map","url":"/map/","kind":"post-type","creelIcon":"pin"} /-->'
		. '<!-- /wp:navigation-submenu -->'
		. '<!-- wp:home-link {"label":"Home","creelIcon":"house"} /-->';

	public function test_show_icons_off_hides_the_icons_picked_in_that_menu_block_only(): void {
		$menu = $this->menu_of_every_kind();

		$off = $this->page_holding( '<!-- wp:paragraph --><p>Hello.</p><!-- /wp:paragraph -->' . $this->navigation( $menu, array( 'creelShowIcons' => false ) ) );
		$this->assertSame( self::none(), $this->menu_items( $off ) );
		$this->assertStringNotContainsString( Creel\Look::STYLE . '-css', $off, 'With no icon to show, creel\'s look isn\'t needed.' );

		$both = $this->page_holding(
			$this->navigation(
				$menu,
				array(
					'ariaLabel'      => 'Off',
					'creelShowIcons' => false,
				)
			)
			. $this->navigation( $menu, array( 'ariaLabel' => 'On' ) )
		);
		$this->assertSame( self::none(), $this->menu_items( $both, 'Off' ) );
		$this->assertSame( self::PICKED, $this->menu_items( $both, 'On' ), 'Another menu block showing the same menu, on at first, shows them.' );
	}

	public function test_icons_are_as_big_as_the_words_with_a_gap_of_45_percent_before_them_at_first(): void {
		$this->assertSame(
			self::drawn( '1em', '0.45em', 'before' ),
			$this->menu_icons( $this->page_holding( $this->navigation( $this->menu_of_every_kind() ) ) ),
			'In ems, so both scale with the menu\'s text size.'
		);
	}

	public function test_each_items_icon_takes_its_menu_blocks_size_gap_and_position(): void {
		$menu = $this->menu_of_every_kind();

		foreach ( array(
			'the smallest, no gap, above'     => array( array( 75, 0, 'above' ), array( '0.75em', '0em', 'above' ) ),
			'the biggest, the widest gap'     => array( array( 200, 100, 'before' ), array( '2em', '1em', 'before' ) ),
			'between, in steps of the slider' => array( array( 135, 20, 'above' ), array( '1.35em', '0.2em', 'above' ) ),
		) as $which => list( list( $size, $gap, $position ), $drawn ) ) {
			$html = $this->page_holding(
				$this->navigation(
					$menu,
					array(
						'creelIconSize'     => $size,
						'creelIconGap'      => $gap,
						'creelIconPosition' => $position,
					)
				)
			);

			$this->assertSame(
				self::drawn( ...$drawn ),
				$this->menu_icons( $html ),
				$which
			);
		}
	}

	public function test_the_headers_bar_and_its_phone_menu_show_the_same_menus_icons_each_as_set(): void {
		$menu     = $this->menu_of_every_kind();
		$settings = array(
			'ariaLabel'         => 'Phone menu',
			'creelIconSize'     => 150,
			'creelIconPosition' => 'above',
		);
		$phone    = self::drawn( '1.5em', '0.45em', 'above' );

		// A phone menu of its own (a Navigation Overlay template part), as Ipsum's is: a menu block
		// drawn inside the header's when it's opened, showing the site's menu or holding its items.
		foreach ( array(
			'showing the site\'s menu' => $this->navigation( $menu, $settings ),
			'holding its items'        => '<!-- wp:navigation ' . wp_json_encode( $settings ) . ' -->' . self::EVERY_KIND . '<!-- /wp:navigation -->',
		) as $which => $phone_menu ) {
			$slug = sanitize_title( "phone menu {$which}" );
			$part = self::factory()->post->create(
				array(
					'post_type'    => 'wp_template_part',
					'post_name'    => $slug,
					'post_title'   => 'Phone menu',
					'post_content' => '<!-- wp:group --><div class="wp-block-group">' . $phone_menu . '</div><!-- /wp:group -->',
				)
			);
			wp_set_post_terms( $part, get_stylesheet(), 'wp_theme' );
			wp_set_post_terms( $part, 'navigation-overlay', 'wp_template_part_area' );

			$header = fn( array $header_settings ): string => $this->page_holding(
				$this->navigation(
					$menu,
					array(
						'ariaLabel' => 'Header',
						'overlay'   => $slug,
					) + $header_settings
				)
			);

			$html = $header( array() );
			$this->assertSame( self::drawn( '1em', '0.45em', 'before' ), $this->menu_icons( $html, 'Header' ), "The header's bar, as at first, its phone menu {$which}." );
			$this->assertSame( $phone, $this->menu_icons( $html, 'Phone menu' ), "The phone menu {$which}, as set, inside it." );

			$html = $header(
				array(
					'creelShowIcons' => false,
					'creelIconSize'  => 75,
					'creelIconGap'   => 0,
				)
			);
			$this->assertSame( self::none(), $this->menu_items( $html, 'Header' ), "The header's bar, with Show icons off, its phone menu {$which}." );
			$this->assertSame( $phone, $this->menu_icons( $html, 'Phone menu' ), "The phone menu {$which} still shows its icons, as set." );
		}
	}

	public function test_an_icon_keeps_its_own_colours_beside_its_size_and_gap(): void {
		$html = $this->page_holding( $this->navigation( $this->menu_of_every_kind(), array( 'creelIconSize' => 150 ) ) );

		$this->assertSame( 1, preg_match( '#<svg\b[^>]*\bcreel-icon-fish\b[^>]*\bstyle="([^"]*)"#', $html, $drawn ) );
		$this->assertSame( 1, preg_match( '#\bstyle="([^"]*)"#', Creel\Icons::svg( 'fish' ), $own ) );
		$this->assertNotSame( '', $own[1], 'The fish has colours of its own, for Colour.' );
		$this->assertStringContainsString( $own[1], $drawn[1] );
		$this->assertStringContainsString( '--creel-menu-icon-size:1.5em', $drawn[1] );
	}

	public function test_a_setting_out_of_its_range_gives_way_to_its_default(): void {
		$html = $this->page_holding(
			$this->navigation(
				$this->menu_of_every_kind(),
				array(
					'creelIconSize'     => 250,
					'creelIconGap'      => -5,
					'creelIconPosition' => 'below',
				)
			)
		);

		$this->assertSame(
			self::drawn( '1em', '0.45em', 'before' ),
			$this->menu_icons( $html )
		);
	}

	/**
	 * Every item of the menu of every kind (see PICKED) with its icon drawn, as
	 * Menu_Reading::menu_icons() reads them.
	 *
	 * @param string $size     Each icon's size.
	 * @param string $gap      The gap after it.
	 * @param string $position Before the words or above them.
	 * @return array<string, array{icon: string, size: string, gap: string, position: string}>
	 */
	private static function drawn( string $size, string $gap, string $position ): array {
		return array_map(
			static fn( string $icon ): array => array(
				'icon'     => $icon,
				'size'     => $size,
				'gap'      => $gap,
				'position' => $position,
			),
			self::PICKED
		);
	}

	/**
	 * Every item of the menu of every kind with no icon, as Menu_Reading::menu_items() reads them.
	 *
	 * @return array<string, string>
	 */
	private static function none(): array {
		return array_fill_keys( array_keys( self::PICKED ), '' );
	}

	/**
	 * A menu of every kind of item that can have an icon, each with one picked (see PICKED).
	 *
	 * @return int The menu's ID.
	 */
	private function menu_of_every_kind(): int {
		return $this->menu( self::EVERY_KIND );
	}
}
