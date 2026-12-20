<?php
/**
 * Tests for Settings › creel › Maps.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Position;
use Creel\Settings;

/**
 * Settings › creel › Maps holds how creel's maps look across the site, with a live preview: the base
 * map (OpenStreetMap by default, OpenTopoMap, USGS Topo, USGS Imagery or a custom tile address),
 * its colours, its water, a visitors' switch to a second base map, and the legend.
 */
final class Settings_Maps_Test extends Journal_Test_Case {

	public function test_a_fresh_site_shows_openstreetmap_in_full_colour_with_water_as_drawn_no_switch_and_the_legend(): void {
		$this->sign_in_as( 'administrator' );

		$screen = $this->settings_screen();
		$fields = $this->form_fields( $screen );

		$this->assertMatchesRegularExpression( '#<h2[^>]*>Maps</h2>#', $screen );
		$this->assertSame( 'openstreetmap', $fields['creel_settings[base_map]'] );
		$this->assertSame( 'full', $fields['creel_settings[map_colours]'] );
		$this->assertSame( 'as-drawn', $fields['creel_settings[map_water]'] );
		$this->assertSame( '', $fields['creel_settings[second_base_map]'], 'No visitors\' switch.' );
		$this->assertSame( '1', $fields['creel_settings[map_legend]'] );
		$this->assertSame( '', $fields['creel_settings[map_legend_text]'], 'creel\'s own wording.' );
		$this->assertSame( '19', $fields['creel_settings[custom_max_zoom]'] );
	}

	public function test_the_base_maps_offered_are_the_four_presets_and_a_custom_tile_address(): void {
		$this->sign_in_as( 'administrator' );

		$screen = $this->settings_screen();

		$this->assertSame( array( 'openstreetmap', 'opentopomap', 'usgs-topo', 'usgs-imagery', 'custom' ), $this->offered( $screen, 'creel_settings[base_map]' ) );
		$this->assertSame( array( 'full', 'muted', 'grey' ), $this->offered( $screen, 'creel_settings[map_colours]' ) );
		$this->assertSame( array( 'as-drawn', 'bolder', 'outlined' ), $this->offered( $screen, 'creel_settings[map_water]' ) );
		$this->assertSame( array( '', 'openstreetmap', 'opentopomap', 'usgs-topo', 'usgs-imagery' ), $this->offered( $screen, 'creel_settings[second_base_map]' ), 'A custom address is offered once saved.' );
	}

	public function test_the_preview_is_drawn_from_every_base_map_and_the_journals_catches(): void {
		$this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
				'position'   => new Position( 12.3456, -45.6789 ),
			)
		);
		$this->sign_in_as( 'administrator' );

		$screen  = $this->settings_screen();
		$preview = $this->preview_data( $screen );

		$this->assertSame( array( 'openstreetmap', 'opentopomap', 'usgs-topo', 'usgs-imagery' ), array_keys( $preview['baseMaps'] ) );
		$this->assertSame( 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', $preview['baseMaps']['openstreetmap']['url'] );
		$this->assertSame( 'usgs-hydro', $preview['outline']['id'] );
		$this->assertArrayHasKey( 'creel-water-aad3df-grey', $preview['waterFilters']['openstreetmap']['grey'] );
		$this->assertArrayNotHasKey( 'usgs-imagery', $preview['waterFilters'], 'No one colour of water in aerial photos.' );
		$this->assertSame( 1, array_sum( array_column( $preview['map']['cells'], 'count' ) ), 'The journal\'s catch, as its cell.' );
		$this->assertTrue( wp_script_is( 'creel-map-settings' ), 'The preview\'s script is loaded.' );
	}

	public function test_saving_keeps_only_map_settings_creel_knows(): void {
		$this->sign_in_as( 'administrator' );
		$this->settings_screen();

		update_option(
			'creel_settings',
			array(
				'base_map'        => 'usgs-topo',
				'map_colours'     => 'muted',
				'map_water'       => 'bolder',
				'second_base_map' => 'usgs-imagery',
			)
		);
		update_option(
			'creel_settings',
			array(
				'base_map'        => 'google',
				'map_colours'     => 'sepia',
				'map_water'       => 'glowing',
				'second_base_map' => 'bing',
			)
		);

		$maps = Settings::maps();
		$this->assertSame( 'usgs-topo', $maps->base_map );
		$this->assertSame( 'muted', $maps->colours );
		$this->assertSame( 'bolder', $maps->water );
		$this->assertSame( 'usgs-imagery', $maps->second_base_map );

		update_option( 'creel_settings', array( 'second_base_map' => '' ) );
		$this->assertNull( Settings::maps()->second(), 'The switch turns off.' );
	}

	public function test_bolder_blue_is_saved_only_with_a_base_map_whose_water_colour_creel_knows(): void {
		$this->sign_in_as( 'administrator' );
		$this->settings_screen();

		update_option(
			'creel_settings',
			array(
				'base_map'  => 'usgs-imagery',
				'map_water' => 'bolder',
			)
		);
		$this->assertSame( 'as-drawn', Settings::maps()->water );

		update_option(
			'creel_settings',
			array(
				'base_map'  => 'opentopomap',
				'map_water' => 'bolder',
			)
		);
		$this->assertSame( 'bolder', Settings::maps()->water );

		update_option( 'creel_settings', array( 'base_map' => 'usgs-imagery' ) );
		$this->assertSame( 'as-drawn', Settings::maps()->water, 'A base map without one drops it.' );
	}

	public function test_a_custom_tile_address_is_saved_with_its_credit_and_highest_zoom(): void {
		$this->sign_in_as( 'administrator' );
		$this->settings_screen();

		update_option(
			'creel_settings',
			array(
				'base_map'           => 'custom',
				'custom_tile_url'    => ' https://tiles.example.com/{z}/{x}/{y}.png ',
				'custom_attribution' => 'Tiles &copy; <a href="https://example.com/" onclick="steal()">Example</a><script>steal()</script>',
				'custom_max_zoom'    => '17',
			)
		);

		$base = Settings::maps()->base();
		$this->assertSame( 'custom', $base->id );
		$this->assertSame( 'https://tiles.example.com/{z}/{x}/{y}.png', $base->url );
		// Newer WordPress drops a script element's text too.
		$this->assertStringStartsWith( 'Tiles &copy; <a href="https://example.com/">Example</a>', $base->attribution );
		$this->assertStringNotContainsString( '<script', $base->attribution, 'Links only.' );
		$this->assertStringNotContainsString( 'onclick', $base->attribution );
		$this->assertSame( 17, $base->max_zoom );

		$screen = $this->settings_screen();
		$this->assertContains( 'custom', $this->offered( $screen, 'creel_settings[second_base_map]' ), 'Now the switch can offer it.' );
		$this->assertSame( 'https://tiles.example.com/{z}/{x}/{y}.png', $this->form_fields( $screen )['creel_settings[custom_tile_url]'] );
	}

	public function test_a_custom_tile_address_without_its_place_holders_or_a_credit_keeps_the_base_map_saved_before(): void {
		$this->sign_in_as( 'administrator' );
		$this->settings_screen();
		update_option( 'creel_settings', array( 'base_map' => 'opentopomap' ) );

		foreach ( array(
			'no place holders' => array( 'https://tiles.example.com/tile.png', 'Example' ),
			'not https'        => array( 'http://tiles.example.com/{z}/{x}/{y}.png', 'Example' ),
			'no credit'        => array( 'https://tiles.example.com/{z}/{x}/{y}.png', '  ' ),
		) as $what => list( $address, $credit ) ) {
			update_option(
				'creel_settings',
				array(
					'base_map'           => 'custom',
					'custom_tile_url'    => $address,
					'custom_attribution' => $credit,
				)
			);
			$this->assertSame( 'opentopomap', Settings::maps()->base()->id, "A custom address with {$what} isn't used." );
		}
		$this->assertStringContainsString( 'A custom tile address needs', implode( ' ', array_column( get_settings_errors( 'creel_settings' ), 'message' ) ) );
	}

	public function test_the_legend_can_be_turned_off_or_reworded(): void {
		$this->sign_in_as( 'administrator' );
		$this->settings_screen();

		update_option(
			'creel_settings',
			array(
				'map_legend'      => '0',
				'map_legend_text' => ' Squares are {size} wide. <b>No</b> exact spots. ',
			)
		);
		$this->assertFalse( Settings::maps()->legend );
		$this->assertSame( 'Squares are {size} wide. No exact spots.', Settings::maps()->legend_text );

		update_option(
			'creel_settings',
			array(
				'map_legend'      => '1',
				'map_legend_text' => '',
			)
		);
		$this->assertTrue( Settings::maps()->legend );
		$this->assertSame( '', Settings::maps()->legend_text, 'Empty is creel\'s own wording.' );
	}

	/**
	 * The values a field offers: its radio buttons' or its select's options.
	 *
	 * @param string $html The form's HTML.
	 * @param string $name The field's name.
	 * @return string[]
	 */
	private function offered( string $html, string $name ): array {
		$form    = new WP_HTML_Tag_Processor( $html );
		$offered = array();
		$select  = false;
		while ( $form->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
			if ( 'SELECT' === $form->get_tag() ) {
				$select = ! $form->is_tag_closer() && $name === $form->get_attribute( 'name' );
			} elseif ( 'OPTION' === $form->get_tag() && $select && ! $form->is_tag_closer() ) {
				$offered[] = (string) $form->get_attribute( 'value' );
			} elseif ( 'INPUT' === $form->get_tag() && $name === $form->get_attribute( 'name' ) && 'radio' === $form->get_attribute( 'type' ) ) {
				$offered[] = (string) $form->get_attribute( 'value' );
			}
		}

		return $offered;
	}

	public function test_the_previews_legend_sits_behind_the_same_i_button_closed_at_first(): void {
		$this->sign_in_as( 'administrator' );

		$screen = new WP_HTML_Tag_Processor( $this->settings_screen() );
		$this->assertTrue( $screen->next_tag( array( 'class_name' => 'creel-map-preview' ) ) );
		$this->assertLegendBehindClosedButton( $screen, 'The preview\'s legend' );
	}

	/**
	 * What the preview is drawn from, as the screen holds it.
	 *
	 * @param string $html The screen.
	 * @return array<string, mixed>
	 */
	private function preview_data( string $html ): array {
		$screen = new WP_HTML_Tag_Processor( $html );
		$this->assertTrue( $screen->next_tag( array( 'class_name' => 'creel-map-preview' ) ), 'The section has a preview.' );

		return json_decode( (string) $screen->get_attribute( 'data-creel-preview' ), true );
	}
}
