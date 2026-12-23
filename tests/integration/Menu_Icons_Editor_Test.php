<?php
/**
 * Tests for picking menu icons in the Site Editor: the setting WordPress's menu items gain, and
 * the list of creel's icons the Icon panel offers.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Assets;

/**
 * Each menu item in the Site Editor has an Icon panel listing all of creel's icons, in groups, so
 * the angler picks which items get one (decided in #183).
 */
final class Menu_Icons_Editor_Test extends Journal_Test_Case {

	public function test_each_kind_of_menu_item_has_an_icon_setting_none_at_first(): void {
		$this->sign_in_as( 'administrator' );

		$settings = array();
		foreach ( array( 'core/navigation-link', 'core/navigation-submenu', 'core/home-link' ) as $block ) {
			$block_type = $this->rest( 'GET', '/wp/v2/block-types/' . $block );
			$this->assertSame( 200, $block_type->get_status() );
			$setting            = $block_type->get_data()['attributes']['creelIcon'] ?? array();
			$settings[ $block ] = array( $setting['type'] ?? null, $setting['default'] ?? null );
		}

		$this->assertSame(
			array(
				'core/navigation-link'    => array( 'string', '' ),
				'core/navigation-submenu' => array( 'string', '' ),
				'core/home-link'          => array( 'string', '' ),
			),
			$settings
		);
	}

	public function test_each_menu_block_has_the_icons_panels_settings_icons_shown_as_big_as_the_words_before_them_at_first(): void {
		$this->sign_in_as( 'administrator' );

		$block_type = $this->rest( 'GET', '/wp/v2/block-types/core/navigation' );
		$this->assertSame( 200, $block_type->get_status() );
		$attributes = $block_type->get_data()['attributes'];

		$this->assertSame(
			array(
				'creelShowIcons'    => array(
					'type'    => 'boolean',
					'default' => true,
				),
				'creelIconSize'     => array(
					'type'    => 'number',
					'minimum' => 75,
					'maximum' => 200,
					'default' => 100,
				),
				'creelIconGap'      => array(
					'type'    => 'number',
					'minimum' => 0,
					'maximum' => 100,
					'default' => 45,
				),
				'creelIconPosition' => array(
					'type'    => 'string',
					'enum'    => array( 'before', 'above' ),
					'default' => 'before',
				),
			),
			array_intersect_key( $attributes, array_flip( array( 'creelShowIcons', 'creelIconSize', 'creelIconGap', 'creelIconPosition' ) ) )
		);
	}

	public function test_the_icon_panel_lists_all_of_creels_icons_in_groups_creels_pages_first(): void {
		$this->sign_in_as( 'administrator' );
		$list = $this->icon_list();

		$this->assertSame(
			array(
				'creel\'s pages'  => array(
					'fish'      => 'Fish',
					'calendar'  => 'Calendar',
					'pin'       => 'Pin',
					'other'     => 'Tackle box',
					'bar-graph' => 'Bar graph',
				),
				'Other pages'     => array(
					'house'     => 'House',
					'page'      => 'Page',
					'newspaper' => 'Newspaper',
					'envelope'  => 'Envelope',
					'person'    => 'Person',
				),
				'Catches'         => array(
					'species'  => 'Species',
					'ruler'    => 'Ruler',
					'weight'   => 'Scale',
					'released' => 'Released',
					'kept'     => 'Kept',
					'trophy'   => 'Trophy',
					'new'      => 'New',
					'heart'    => 'Heart',
				),
				'Gear'            => array(
					'combo'     => 'Rod and reel',
					'rod'       => 'Rod',
					'reel'      => 'Reel',
					'line'      => 'Line',
					'bait'      => 'Bait',
					'tackle'    => 'Hook and sinker',
					'price-tag' => 'Price tag',
				),
				'Sun and weather' => array(
					'dawn'          => 'Dawn',
					'day'           => 'Day',
					'dusk'          => 'Dusk',
					'night'         => 'Night',
					'sunny'         => 'Sunny',
					'clear'         => 'Clear night',
					'partly-cloudy' => 'Partly cloudy',
					'overcast'      => 'Overcast',
					'fog'           => 'Fog',
					'rain'          => 'Rain',
					'snow'          => 'Snow',
					'thunderstorm'  => 'Thunderstorm',
					'wind'          => 'Wind',
				),
				'Water and air'   => array(
					'pressure'          => 'Air pressure',
					'flow'              => 'Flow',
					'level'             => 'Water level',
					'water-temperature' => 'Water temperature',
					'clock'             => 'Clock',
				),
				'Moon'            => array(
					'new-moon'        => 'New moon',
					'waxing-crescent' => 'Waxing crescent',
					'first-quarter'   => 'First quarter',
					'waxing-gibbous'  => 'Waxing gibbous',
					'full-moon'       => 'Full moon',
					'waning-gibbous'  => 'Waning gibbous',
					'last-quarter'    => 'Last quarter',
					'waning-crescent' => 'Waning crescent',
				),
			),
			array_map( static fn( array $icons ): array => array_column( $icons, 'label', 'name' ), array_column( $list, 'icons', 'label' ) )
		);
	}

	public function test_each_icon_listed_comes_drawn_in_the_icon_style(): void {
		$this->sign_in_as( 'administrator' );

		foreach ( array_merge( ...array_column( $this->icon_list(), 'icons' ) ) as $icon ) {
			$this->assertSame( 1, preg_match( '#^<svg class="creel-icon creel-icon-' . $icon['name'] . '"[^>]*\baria-hidden="true"[^>]*>.+</svg>$#', $icon['svg'] ), "{$icon['name']} should come as creel draws it." );
		}
		$this->assertTrue( wp_style_is( Creel\Look::STYLE ), 'The sidebar draws them in creel\'s look.' );
	}

	public function test_the_icons_listed_come_in_the_icon_style_saved_in_settings(): void {
		$this->sign_in_as( 'administrator' );

		// The browser test puts an icon style on the Site Editor's page, as the phone's tests may
		// be saving another meanwhile, so the saved one reaching the page is checked here.
		$fill = array(
			'line'     => 'none',
			'two-tone' => 'color-mix(in srgb,currentColor 24%,transparent)',
			'colour'   => 'initial',
		);
		foreach ( $fill as $style => $its_fill ) {
			update_option( Creel\Settings::OPTION, array( 'icon_style' => $style ) );
			$this->icon_list();

			$this->assertStringContainsString(
				"--creel-icon-fill:{$its_fill};",
				implode( '', (array) wp_styles()->get_data( Creel\Look::STYLE, 'after' ) ),
				"{$style}: the Site Editor's page should carry the icon style saved in Settings › creel."
			);
		}
	}

	public function test_the_drawings_for_other_pages_take_each_icon_style(): void {
		$this->sign_in_as( 'administrator' );
		$drawn = array_column( array_merge( ...array_column( $this->icon_list(), 'icons' ) ), 'svg', 'name' );

		$colours = array(
			'house'     => '--creel-icon-c1:#ffe0b2;--creel-icon-c2:#8d6e63',
			'page'      => '--creel-icon-c1:#ffffff;--creel-icon-c2:#cfd8dc',
			'newspaper' => '--creel-icon-c1:#eceff1;--creel-icon-c2:#546e7a',
			'envelope'  => '--creel-icon-c1:#ffffff;--creel-icon-c2:#90caf9',
			'person'    => '--creel-icon-c1:#4fb3bf;--creel-icon-c2:#b0bec5',
		);
		foreach ( $colours as $name => $own ) {
			// Lines, with two fill regions: Two-tone tints them, Colour fills them in its own colours.
			$this->assertStringContainsString( 'class="f"', $drawn[ $name ], "{$name} should have a fill region." );
			$this->assertStringContainsString( 'class="f2"', $drawn[ $name ], "{$name} should have a second fill region." );
			$this->assertStringContainsString( 'style="' . $own . '"', $drawn[ $name ], "{$name}'s own colours, for Colour." );
		}
	}

	/**
	 * The icon list the Site Editor's script gets, as the block editors load it.
	 *
	 * @return array<int, array{label: string, icons: array<int, array{name: string, label: string, svg: string}>}>
	 */
	private function icon_list(): array {
		do_action( 'enqueue_block_editor_assets' );
		$this->assertTrue( wp_script_is( Assets::MENU_ICONS ), 'The block editors should load the menu icons script.' );

		$before = implode( "\n", (array) wp_scripts()->get_data( Assets::MENU_ICONS, 'before' ) );
		$this->assertSame( 1, preg_match( '#^window\.creelMenuIcons = (.+);$#m', $before, $list ), 'The script should be given the icon list.' );

		return json_decode( $list[1], true )['groups'];
	}
}
