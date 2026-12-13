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
