<?php
/**
 * Tests for Settings › creel.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Settings;

/**
 * creel's site-wide settings live on one screen, Settings › creel, made with WordPress's Settings API.
 */
final class Settings_Test extends Journal_Test_Case {

	public function test_a_fresh_install_in_us_english_measures_in_imperial_and_keeps_it(): void {
		$this->activate_fresh_install_in( 'en_US' );

		add_filter( 'locale', static fn(): string => 'de_DE' );

		$this->assertSame( 'imperial', Settings::units() );
	}

	public function test_a_fresh_install_in_any_other_language_measures_in_metric_and_keeps_it(): void {
		$this->activate_fresh_install_in( 'en_GB' );

		add_filter( 'locale', static fn(): string => 'en_US' );

		$this->assertSame( 'metric', Settings::units() );
	}

	public function test_settings_creel_offers_imperial_or_metric(): void {
		update_option( 'creel_settings', array( 'units' => 'metric' ) );
		$this->sign_in_as( 'administrator' );

		$screen = $this->settings_screen();

		$form    = new WP_HTML_Tag_Processor( $screen );
		$offered = array();
		$checked = array();
		while ( $form->next_tag( array( 'tag_name' => 'input' ) ) ) {
			if ( 'creel_settings[units]' === $form->get_attribute( 'name' ) ) {
				$offered[] = $form->get_attribute( 'value' );
				if ( null !== $form->get_attribute( 'checked' ) ) {
					$checked[] = $form->get_attribute( 'value' );
				}
			}
		}
		$this->assertSame( array( 'imperial', 'metric' ), $offered );
		$this->assertSame( array( 'metric' ), $checked );
	}

	public function test_saving_settings_keeps_only_a_unit_system_creel_knows(): void {
		update_option( 'creel_settings', array( 'units' => 'imperial' ) );
		$this->sign_in_as( 'administrator' );
		$this->settings_screen();

		update_option( 'creel_settings', array( 'units' => 'furlongs' ) );

		$this->assertSame( 'imperial', Settings::units() );
	}

	public function test_saving_settings_keeps_the_journals_data_version(): void {
		update_option(
			'creel_settings',
			array(
				'units'                => 'imperial',
				'data_version'         => 7,
				'data_version_release' => '0.6.0',
			)
		);
		$this->sign_in_as( 'administrator' );
		$this->settings_screen();

		// The form as Settings › creel posts it: it has no data version.
		update_option( 'creel_settings', array( 'units' => 'metric' ) );

		$this->assertSame( 'metric', Settings::units() );
		$this->assertSame( 7, Settings::data_version() );
		$this->assertSame( '0.6.0', Settings::data_version_release() );
	}

	public function test_a_fresh_install_is_approximate_with_1_km_cells_and_no_fading(): void {
		$this->activate_fresh_install_in( 'en_US' );

		$privacy = Settings::privacy();

		$this->assertSame( 'approximate', $privacy->default_level );
		$this->assertSame( '1km', $privacy->cell_size );
		$this->assertSame( 0, $privacy->exact_period_days );
		$this->assertSame( 'approximate', $privacy->fade_to );
	}

	public function test_settings_creel_has_a_privacy_section(): void {
		update_option(
			'creel_settings',
			array(
				'units'             => 'metric',
				'default_level'     => 'exact',
				'cell_size'         => '5km',
				'exact_period_days' => 30,
				'fade_to'           => 'location_name',
			)
		);
		$this->sign_in_as( 'administrator' );

		$screen = $this->settings_screen();

		$this->assertMatchesRegularExpression( '#<h2[^>]*>Privacy</h2>#', $screen, 'WordPress after 7.0 gives section headings an id.' );
		$this->assertSame( array( 'exact', 'approximate', 'location_name', 'hidden' ), $this->choices( $screen, 'creel_settings[default_level]' )['offered'] );
		$this->assertSame( array( 'exact' ), $this->choices( $screen, 'creel_settings[default_level]' )['picked'] );
		$this->assertSame( array( '250m', '1km', '5km' ), $this->choices( $screen, 'creel_settings[cell_size]' )['offered'] );
		$this->assertSame( array( '5km' ), $this->choices( $screen, 'creel_settings[cell_size]' )['picked'] );
		$this->assertSame( array( 'approximate', 'location_name' ), $this->choices( $screen, 'creel_settings[fade_to]' )['offered'] );
		$this->assertSame( array( 'location_name' ), $this->choices( $screen, 'creel_settings[fade_to]' )['picked'] );
		$this->assertSame( array( '30' ), $this->choices( $screen, 'creel_settings[exact_period_days]' )['picked'] );
	}

	public function test_an_empty_exact_period_turns_fading_off(): void {
		update_option( 'creel_settings', array( 'exact_period_days' => 30 ) );
		$this->sign_in_as( 'administrator' );
		$this->settings_screen();

		update_option( 'creel_settings', array( 'exact_period_days' => '' ) );

		$this->assertSame( 0, Settings::privacy()->exact_period_days );
	}

	public function test_saving_settings_keeps_only_privacy_values_creel_knows(): void {
		update_option(
			'creel_settings',
			array(
				'default_level'     => 'hidden',
				'cell_size'         => '250m',
				'exact_period_days' => 30,
				'fade_to'           => 'location_name',
			)
		);
		$this->sign_in_as( 'administrator' );
		$this->settings_screen();

		update_option(
			'creel_settings',
			array(
				'default_level'     => 'secret',
				'cell_size'         => '3km',
				'exact_period_days' => '-4',
				// A catch never fades to Exact or Hidden.
				'fade_to'           => 'hidden',
			)
		);

		$privacy = Settings::privacy();
		$this->assertSame( 'hidden', $privacy->default_level );
		$this->assertSame( '250m', $privacy->cell_size );
		$this->assertSame( 30, $privacy->exact_period_days );
		$this->assertSame( 'location_name', $privacy->fade_to );
	}

	public function test_privacy_sets_how_near_a_location_is_suggested(): void {
		$this->activate_fresh_install_in( 'en_US' );
		$this->assertSame( 2.0, Settings::privacy()->suggestion_distance_km, 'A fresh install suggests locations within 2 km.' );
		$this->sign_in_as( 'administrator' );

		$this->assertSame( array( '2' ), $this->choices( $this->settings_screen(), 'creel_settings[suggestion_distance_km]' )['picked'] );

		update_option( 'creel_settings', array( 'suggestion_distance_km' => '0,5' ) + get_option( 'creel_settings' ) );
		$this->assertSame( 0.5, Settings::privacy()->suggestion_distance_km, 'A decimal comma should count.' );

		foreach ( array( '0', '-1', '101', 'far' ) as $refused ) {
			update_option( 'creel_settings', array( 'suggestion_distance_km' => $refused ) + get_option( 'creel_settings' ) );
			$this->assertSame( 0.5, Settings::privacy()->suggestion_distance_km, "{$refused} should keep the distance saved before." );
		}
	}

	public function test_settings_creel_has_a_gear_section_with_the_paid_link_label_and_the_disclosure(): void {
		$this->activate_fresh_install_in( 'en_US' );
		$this->sign_in_as( 'administrator' );

		$screen = $this->settings_screen();

		$this->assertMatchesRegularExpression( '#<h2[^>]*>Gear</h2>#', $screen );
		$this->assertSame( array( '(paid link)' ), $this->choices( $screen, 'creel_settings[paid_link_label]' )['picked'] );
		$this->assertMatchesRegularExpression( '#<textarea[^>]*name="creel_settings\[disclosure\]"[^>]*>I earn a commission on purchases made through paid links here\.</textarea>#', $screen );
		$this->assertStringContainsString( 'As an Amazon Associate I earn from qualifying purchases.', $screen, 'The help text offers Amazon\'s sentence.' );
	}

	public function test_the_paid_link_label_and_the_disclosure_can_be_changed_but_never_emptied(): void {
		$this->sign_in_as( 'administrator' );
		$this->settings_screen();

		update_option(
			'creel_settings',
			array(
				'paid_link_label' => '(affiliate link)',
				'disclosure'      => "As an Amazon Associate I earn from qualifying purchases.\nOther shops pay me too.",
			)
		);
		$this->assertSame( '(affiliate link)', Settings::paid_link_label() );
		$this->assertSame( "As an Amazon Associate I earn from qualifying purchases.\nOther shops pay me too.", Settings::disclosure() );

		foreach ( array( '', '   ' ) as $empty ) {
			update_option(
				'creel_settings',
				array(
					'paid_link_label' => $empty,
					'disclosure'      => $empty,
				)
			);
			$this->assertSame( '(affiliate link)', Settings::paid_link_label(), 'An empty label keeps the one saved before.' );
			$this->assertSame( "As an Amazon Associate I earn from qualifying purchases.\nOther shops pay me too.", Settings::disclosure(), 'An empty disclosure keeps the one saved before.' );
		}
	}

	public function test_settings_creel_has_a_videos_section_with_a_size_limit_of_500_mb(): void {
		$this->activate_fresh_install_in( 'en_US' );
		$this->sign_in_as( 'administrator' );

		$screen = $this->settings_screen();

		$this->assertMatchesRegularExpression( '#<h2[^>]*>Videos</h2>#', $screen );
		$this->assertSame( array( '500' ), $this->choices( $screen, 'creel_settings[video_size_limit]' )['picked'] );
		$this->assertSame( 500, Settings::video_size_limit() );
	}

	public function test_saving_settings_keeps_only_a_size_limit_creel_accepts(): void {
		$this->sign_in_as( 'administrator' );
		$this->settings_screen();

		update_option( 'creel_settings', array( 'video_size_limit' => '750' ) );
		$this->assertSame( 750, Settings::video_size_limit() );

		foreach ( array( '0', '-5', '1.5', 'lots', '' ) as $refused ) {
			update_option( 'creel_settings', array( 'video_size_limit' => $refused ) );
			$this->assertSame( 750, Settings::video_size_limit(), "A size limit of '{$refused}' keeps the one saved before." );
		}
	}

	/**
	 * The choices a form field offers and which are picked: its radio buttons, or a text field's value.
	 *
	 * @param string $html The form's HTML.
	 * @param string $name The field's name.
	 * @return array{offered: string[], picked: string[]}
	 */
	private function choices( string $html, string $name ): array {
		$form    = new WP_HTML_Tag_Processor( $html );
		$choices = array(
			'offered' => array(),
			'picked'  => array(),
		);
		while ( $form->next_tag( array( 'tag_name' => 'input' ) ) ) {
			if ( $name !== $form->get_attribute( 'name' ) ) {
				continue;
			}
			$choices['offered'][] = $form->get_attribute( 'value' );
			if ( 'radio' !== $form->get_attribute( 'type' ) || null !== $form->get_attribute( 'checked' ) ) {
				$choices['picked'][] = $form->get_attribute( 'value' );
			}
		}

		return $choices;
	}

	/**
	 * Activates creel on a site that has never had it, in the given language.
	 *
	 * @param string $locale The site's language, such as en_US.
	 */
	private function activate_fresh_install_in( string $locale ): void {
		delete_option( 'creel_settings' );
		$language = static fn(): string => $locale;
		add_filter( 'locale', $language );
		do_action( 'activate_' . plugin_basename( CREEL_FILE ), false );
		remove_filter( 'locale', $language );
	}

	/**
	 * Opens Settings › creel as the signed-in user, as wp-admin/options-general.php?page=creel does.
	 *
	 * @return string The screen's HTML.
	 */
	private function settings_screen(): string {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		$before = array(
			'pagenow'     => $GLOBALS['pagenow'] ?? null,
			'plugin_page' => $GLOBALS['plugin_page'] ?? null,
		);
		// What wp-admin/admin.php sets for a plugin's screen.
		$GLOBALS['pagenow']     = 'options-general.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- As wp-admin sets it.
		$GLOBALS['plugin_page'] = 'creel'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- As wp-admin sets it.
		set_current_screen( 'settings_page_creel' );
		// A test can't send HTTP headers, and these two do on every wp-admin screen.
		remove_action( 'admin_init', 'wp_admin_headers' );
		remove_action( 'admin_init', 'send_frame_options_header' );

		try {
			do_action( 'admin_menu' );
			do_action( 'admin_init' );

			$page_hook = get_plugin_page_hook( 'creel', 'options-general.php' );
			$this->assertNotNull( $page_hook, 'Settings › creel should exist.' );
			ob_start();
			do_action( $page_hook );

			return (string) ob_get_clean();
		} finally {
			foreach ( $before as $name => $value ) {
				$GLOBALS[ $name ] = $value; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Putting back what was there.
			}
		}
	}
}
