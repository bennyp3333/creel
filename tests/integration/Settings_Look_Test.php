<?php
/**
 * Tests for Settings › creel › Look.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Settings;

/**
 * Settings › creel › Look holds the icon style of every creel block on the site (Line, Two-tone by
 * default, or Colour) and the icon colour Line and Two-tone take, picked from the theme's palette.
 * It starts as the theme's accent: the palette's accent-1, accent or primary, the first it has, else
 * the text colour. A page holding a creel card prints both once, as CSS custom properties.
 */
final class Settings_Look_Test extends Journal_Test_Case {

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
				'--creel-ribbon'      => 'initial',
			),
			$this->icon_properties( $this->page_as_visitor( $this->a_catch() ) )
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
				'--creel-ribbon'      => 'initial',
			),
			$this->icon_properties( $this->page_as_visitor( $catch_id ) ),
			'Line: lines in the colour picked, with nothing filled, and ribbons in that colour.'
		);

		update_option( Settings::OPTION, array( 'icon_style' => 'colour' ) + get_option( Settings::OPTION ) );
		$this->assertSame(
			array(
				'--creel-icon-colour' => 'var(--wp--preset--color--contrast)',
				'--creel-icon-ink'    => '#263238',
				'--creel-icon-fill'   => 'initial',
				'--creel-ribbon'      => '#1e63c4',
			),
			$this->icon_properties( $this->page_as_visitor( $catch_id ) ),
			'Colour: dark lines over each icon\'s own colours, and a first prize\'s blue ribbon on every site.'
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
	 *                               --creel-icon-fill and --creel-ribbon.
	 */
	private function icon_properties( string $html ): array {
		return array_intersect_key( $this->look_properties( $html ), array_flip( array( '--creel-icon-colour', '--creel-icon-ink', '--creel-icon-fill', '--creel-ribbon' ) ) );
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
}
