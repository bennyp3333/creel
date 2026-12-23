<?php
/**
 * Tests for Settings › creel › Look.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Settings;

/**
 * Settings › creel › Look holds the icon style of every creel block and menu icon on the site
 * (Line, Two-tone by default, or Colour) and the icon colour Line and Two-tone take, picked from the
 * theme's palette. It starts as the theme's accent: the palette's accent-1, accent or primary, the
 * first it has, else the text colour. A page holding a creel card prints both once, as CSS custom
 * properties.
 */
final class Settings_Look_Test extends Journal_Test_Case {

	/**
	 * The icon style's custom properties, with the ribbon's colour (Look::icon_properties()).
	 */
	private const ICON_PROPERTIES = array( '--creel-icon-colour', '--creel-icon-ink', '--creel-icon-fill', '--creel-icon-solid', '--creel-ribbon' );

	public function test_a_fresh_site_draws_two_tone_icons_in_the_themes_accent(): void {
		$this->theme_json( $this->palette_of( 'base', 'contrast', 'accent-1', 'accent-5' ) );
		$this->sign_in_as( 'administrator' );

		$screen = $this->settings_screen();
		$fields = $this->form_fields( $screen );

		$this->assertMatchesRegularExpression( '#<h2[^>]*>Look</h2>#', $screen );
		$this->assertSame( 'two-tone', $fields['creel_settings[icon_style]'] );
		$this->assertSame( '', $fields['creel_settings[icon_colour]'], 'The theme\'s accent.' );
		$this->assertSame(
			array(
				'--creel-icon-colour' => 'var(--wp--preset--color--accent-1)',
				'--creel-icon-ink'    => 'initial',
				'--creel-icon-fill'   => 'color-mix(in srgb,currentColor 24%,transparent)',
				'--creel-icon-solid'  => 'currentColor',
				'--creel-ribbon'      => 'initial',
			),
			$this->icon_properties( $this->page_as_visitor( $this->a_catch() ) )
		);
	}

	public function test_the_look_section_says_it_covers_the_icons_in_the_sites_menus_too(): void {
		$this->sign_in_as( 'administrator' );

		$this->assertSame( 1, preg_match( '#<h2[^>]*>Look</h2>\s*<p>(.*?)</p>#s', $this->settings_screen(), $intro ) );
		$this->assertSame(
			'How creel\'s icons look across the site, on its blocks and in the site\'s menus. Each block\'s card style (Tint, Outline or Accent) is picked on the block, in the editor.',
			html_entity_decode( $intro[1], ENT_QUOTES )
		);
	}

	public function test_the_icon_styles_are_offered_and_the_colour_is_picked_from_the_themes_palette(): void {
		$this->theme_json( $this->palette_of( 'base', 'contrast', 'accent-1', 'accent-5' ) );
		$this->sign_in_as( 'administrator' );

		$screen = $this->settings_screen();

		$this->assertSame( array( 'line', 'two-tone', 'colour' ), $this->offered( $screen, 'creel_settings[icon_style]' ) );
		$this->assertSame( array( '', 'base', 'contrast', 'accent-1', 'accent-5' ), $this->offered( $screen, 'creel_settings[icon_colour]' ) );
		$this->assertStringContainsString( 'The theme\'s accent: Accent-1 name', html_entity_decode( $screen, ENT_QUOTES ) );
	}

	public function test_the_ribbon_colour_starts_as_the_icons_with_a_colour_to_pick_for_custom(): void {
		$this->theme_json( $this->palette_of( 'base', 'contrast', 'accent-1' ) );
		$this->sign_in_as( 'administrator' );

		$screen = $this->settings_screen();
		$fields = $this->form_fields( $screen );

		$this->assertSame( array( 'icons', 'accent', 'custom' ), $this->offered( $screen, 'creel_settings[ribbon_colour]' ) );
		$this->assertSame( 'icons', $fields['creel_settings[ribbon_colour]'], 'Same as icons.' );
		foreach ( array( 'Same as icons', 'Theme accent', 'Custom' ) as $label ) {
			$this->assertStringContainsString( $label, $screen );
		}
		$this->assertSame( 'color', $this->type_of( $screen, 'creel_settings[custom_ribbon_colour]' ), 'Custom\'s colour picker.' );
		$this->assertSame( '#1e63c4', $fields['creel_settings[custom_ribbon_colour]'], 'It starts at Colour\'s blue.' );
		$this->assertSame( array( '--creel-ribbon' => 'initial' ), $this->ribbon_properties( $this->page_as_visitor( $this->a_catch() ) ), 'Two-tone\'s ribbon, in the icon colour.' );
	}

	public function test_the_ribbon_colour_saved_reaches_every_page_whatever_the_icon_style(): void {
		$this->theme_json( $this->palette_of( 'base', 'contrast', 'accent-1' ) );
		$catch_id = $this->a_catch();

		foreach ( array( 'line', 'two-tone', 'colour' ) as $style ) {
			$settings = array(
				'icon_style'           => $style,
				'icon_colour'          => 'contrast',
				'custom_ribbon_colour' => '#c0392b',
			);

			update_option( Settings::OPTION, array( 'ribbon_colour' => 'accent' ) + $settings );
			$this->assertSame(
				array( '--creel-ribbon' => 'var(--wp--preset--color--accent-1)' ),
				$this->ribbon_properties( $this->page_as_visitor( $catch_id ) ),
				"Theme accent with {$style} icons, though they're in another colour; an Accent header still hangs it in the page's colour."
			);

			update_option( Settings::OPTION, array( 'ribbon_colour' => 'custom' ) + $settings );
			$this->assertSame(
				array(
					'--creel-ribbon'           => '#c0392b',
					'--creel-ribbon-in-accent' => '#c0392b',
				),
				$this->ribbon_properties( $this->page_as_visitor( $catch_id ) ),
				"Custom with {$style} icons, which an Accent header keeps."
			);
		}

		$this->theme_json( $this->palette_of( 'base', 'contrast' ) );
		update_option( Settings::OPTION, array( 'ribbon_colour' => 'accent' ) );
		$this->assertSame( array( '--creel-ribbon' => 'currentColor' ), $this->ribbon_properties( $this->page_as_visitor( $catch_id ) ), 'On a theme with no accent, the text colour, as icons take.' );
	}

	public function test_settings_shows_each_ribbon_colour_on_a_ribbon_as_pages_hang_it(): void {
		$this->theme_json( $this->palette_of( 'base', 'contrast', 'accent-1' ) );
		$this->sign_in_as( 'administrator' );
		$catch_id = $this->a_catch();
		$this->settings_screen();

		update_option(
			Settings::OPTION,
			array(
				'icon_style'           => 'colour',
				'custom_ribbon_colour' => '#c0392b',
			)
		);
		$this->assertSame(
			array(
				'icons'  => '#1e63c4',
				'accent' => 'var(--wp--preset--color--accent-1)',
				'custom' => '#c0392b',
			),
			array_map( static fn( array $sample ): string => $sample['--creel-ribbon'], $this->ribbon_samples( $this->settings_screen() ) ),
			'Colour\'s blue, the theme\'s accent and the colour picked.'
		);

		foreach ( array( 'line', 'two-tone', 'colour' ) as $style ) {
			foreach ( array( 'icons', 'accent', 'custom' ) as $ribbon_colour ) {
				update_option(
					Settings::OPTION,
					array(
						'icon_style'           => $style,
						'ribbon_colour'        => $ribbon_colour,
						'custom_ribbon_colour' => '#c0392b',
					)
				);
				$this->assertSame(
					$this->icon_properties( $this->page_as_visitor( $catch_id ) ),
					$this->ribbon_samples( $this->settings_screen() )[ $ribbon_colour ],
					"{$ribbon_colour} with {$style} icons: its ribbon and trophy, as a page draws them."
				);
			}
		}
	}

	public function test_saving_keeps_only_a_ribbon_colour_creel_knows_and_custom_keeps_its_colour(): void {
		$this->theme_json( $this->palette_of( 'base', 'contrast', 'accent-1' ) );
		$this->sign_in_as( 'administrator' );
		$this->settings_screen();

		update_option(
			Settings::OPTION,
			array(
				'ribbon_colour'        => 'custom',
				'custom_ribbon_colour' => '#C0392B',
			)
		);
		update_option(
			Settings::OPTION,
			array(
				'ribbon_colour'        => 'gold',
				'custom_ribbon_colour' => 'red;}body{display:none',
			)
		);

		$this->assertSame( 'custom', Settings::ribbon_colour() );
		$this->assertSame( '#c0392b', Settings::custom_ribbon_colour() );

		update_option( Settings::OPTION, array( 'custom_ribbon_colour' => '#abc' ) + get_option( Settings::OPTION ) );
		$this->assertSame( '#c0392b', Settings::custom_ribbon_colour(), 'Only a colour the colour picker shows, as #rrggbb.' );

		update_option(
			Settings::OPTION,
			array(
				'ribbon_colour'        => 'icons',
				'custom_ribbon_colour' => '#c0392b',
			)
		);
		$this->assertSame( 'icons', Settings::ribbon_colour(), 'Same as icons again.' );
		$this->assertSame( '#c0392b', $this->form_fields( $this->settings_screen() )['creel_settings[custom_ribbon_colour]'], 'Custom keeps the colour picked, to pick again.' );
	}

	public function test_the_icon_style_and_colour_saved_reach_every_page(): void {
		$this->theme_json( $this->palette_of( 'base', 'contrast', 'accent-1' ) );
		$this->sign_in_as( 'administrator' );
		$this->settings_screen();
		$catch_id = $this->a_catch();

		update_option(
			Settings::OPTION,
			array(
				'icon_style'  => 'line',
				'icon_colour' => 'contrast',
			)
		);
		$this->assertSame(
			array(
				'--creel-icon-colour' => 'var(--wp--preset--color--contrast)',
				'--creel-icon-ink'    => 'initial',
				'--creel-icon-fill'   => 'none',
				'--creel-icon-solid'  => 'currentColor',
				'--creel-ribbon'      => 'initial',
			),
			$this->icon_properties( $this->page_as_visitor( $catch_id ) ),
			'Line: lines in the colour picked, with nothing filled but what\'s drawn solid, such as a liked heart, and ribbons in that colour.'
		);

		update_option( Settings::OPTION, array( 'icon_style' => 'colour' ) + get_option( Settings::OPTION ) );
		$this->assertSame(
			array(
				'--creel-icon-colour' => 'var(--wp--preset--color--contrast)',
				'--creel-icon-ink'    => '#263238',
				'--creel-icon-fill'   => 'initial',
				'--creel-icon-solid'  => 'initial',
				'--creel-ribbon'      => '#1e63c4',
			),
			$this->icon_properties( $this->page_as_visitor( $catch_id ) ),
			'Colour: dark lines over each icon\'s own colours, solid ones too, and a first prize\'s blue ribbon on every site.'
		);
	}

	public function test_on_a_theme_with_no_accent_icons_take_the_text_colour(): void {
		$catch_id = $this->a_catch();

		$this->theme_json( $this->palette_of( 'base', 'contrast' ) );
		$this->assertSame( 'currentColor', $this->icon_properties( $this->page_as_visitor( $catch_id ) )['--creel-icon-colour'] );

		$this->theme_json( $this->palette_of( 'base', 'contrast', 'secondary', 'primary' ) );
		$this->assertSame( 'var(--wp--preset--color--primary)', $this->icon_properties( $this->page_as_visitor( $catch_id ) )['--creel-icon-colour'], 'A primary colour is an accent too.' );
	}

	public function test_a_colour_the_theme_no_longer_has_gives_way_to_its_accent(): void {
		$this->theme_json( $this->palette_of( 'base', 'contrast', 'accent-1', 'tertiary' ) );
		$this->sign_in_as( 'administrator' );
		$this->settings_screen();
		update_option( Settings::OPTION, array( 'icon_colour' => 'tertiary' ) );

		$this->theme_json( $this->palette_of( 'base', 'contrast', 'accent' ) );

		$this->assertSame( 'var(--wp--preset--color--accent)', $this->icon_properties( $this->page_as_visitor( $this->a_catch() ) )['--creel-icon-colour'] );
	}

	public function test_saving_keeps_only_an_icon_style_and_colour_creel_knows(): void {
		$this->theme_json( $this->palette_of( 'base', 'contrast', 'accent-1' ) );
		$this->sign_in_as( 'administrator' );
		$this->settings_screen();

		update_option(
			Settings::OPTION,
			array(
				'icon_style'  => 'colour',
				'icon_colour' => 'contrast',
			)
		);
		update_option(
			Settings::OPTION,
			array(
				'icon_style'  => 'badge',
				'icon_colour' => 'red;}body{display:none',
			)
		);

		$this->assertSame( 'colour', Settings::icon_style() );
		$this->assertSame( 'contrast', Settings::icon_colour() );

		update_option( Settings::OPTION, array( 'icon_colour' => '' ) );
		$this->assertSame( '', Settings::icon_colour(), 'The theme\'s accent again.' );
	}

	/**
	 * A published catch, whose page holds Catch facts.
	 *
	 * @return int The catch's ID.
	 */
	private function a_catch(): int {
		return $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-10-12',
			)
		);
	}

	/**
	 * The icon style's custom properties a page prints, checking it prints them once.
	 *
	 * @param string $html The page.
	 * @return array<string, string> The values of --creel-icon-colour, --creel-icon-ink,
	 *                               --creel-icon-fill, --creel-icon-solid and --creel-ribbon.
	 */
	private function icon_properties( string $html ): array {
		return array_intersect_key( $this->look_properties( $html ), array_flip( self::ICON_PROPERTIES ) );
	}

	/**
	 * The ribbon colour's custom properties a page prints, checking it prints them once.
	 *
	 * @param string $html The page.
	 * @return array<string, string> The values of --creel-ribbon and --creel-ribbon-in-accent,
	 *                               each it prints.
	 */
	private function ribbon_properties( string $html ): array {
		return array_intersect_key( $this->look_properties( $html ), array_flip( array( '--creel-ribbon', '--creel-ribbon-in-accent' ) ) );
	}

	/**
	 * The ribbon Settings › creel shows beside each ribbon colour: the icon style's custom
	 * properties its sample is drawn in.
	 *
	 * @param string $html The screen.
	 * @return array<string, array<string, string>> The values of --creel-icon-colour,
	 *                                              --creel-icon-ink, --creel-icon-fill,
	 *                                              --creel-icon-solid and --creel-ribbon, by
	 *                                              ribbon colour.
	 */
	private function ribbon_samples( string $html ): array {
		$form    = new WP_HTML_Tag_Processor( $html );
		$samples = array();
		$choice  = null;
		while ( $form->next_tag() ) {
			if ( 'INPUT' === $form->get_tag() && 'radio' === $form->get_attribute( 'type' ) ) {
				$choice = 'creel_settings[ribbon_colour]' === $form->get_attribute( 'name' ) ? (string) $form->get_attribute( 'value' ) : null;
			} elseif ( null !== $choice && $form->has_class( 'creel-ribbon-sample' ) ) {
				$properties = array();
				foreach ( array_filter( array_map( 'trim', explode( ';', (string) $form->get_attribute( 'style' ) ) ) ) as $declaration ) {
					list( $name, $value ) = array_map( 'trim', explode( ':', $declaration, 2 ) );
					$properties[ $name ]  = $value;
				}
				$samples[ $choice ] = array_intersect_key( $properties, array_flip( self::ICON_PROPERTIES ) );
				$this->assertTrue( $form->next_tag() && $form->has_class( 'creel-ribbon' ), "{$choice}'s sample is a ribbon." );
				$choice = null;
			}
		}

		return $samples;
	}

	/**
	 * The values a group of radios offers, in order.
	 *
	 * @param string $html The form's HTML.
	 * @param string $name The field's name.
	 * @return string[]
	 */
	private function offered( string $html, string $name ): array {
		$form    = new WP_HTML_Tag_Processor( $html );
		$offered = array();
		while ( $form->next_tag( 'input' ) ) {
			if ( $name === $form->get_attribute( 'name' ) && 'radio' === $form->get_attribute( 'type' ) ) {
				$offered[] = (string) $form->get_attribute( 'value' );
			}
		}

		return $offered;
	}

	/**
	 * The type of a form's input.
	 *
	 * @param string $html The form's HTML.
	 * @param string $name The input's name.
	 * @return string|null Its type, or null for a form without it.
	 */
	private function type_of( string $html, string $name ): ?string {
		$form = new WP_HTML_Tag_Processor( $html );
		while ( $form->next_tag( 'input' ) ) {
			if ( $name === $form->get_attribute( 'name' ) ) {
				return (string) $form->get_attribute( 'type' );
			}
		}

		return null;
	}
}
