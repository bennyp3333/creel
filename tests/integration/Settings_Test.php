<?php
/**
 * Tests for Settings › creel.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Assets;
use Creel\Catches;
use Creel\Gear;
use Creel\Sessions;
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

	public function test_with_ffmpeg_videos_offers_quality_size_limit_and_originals(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );

		$videos = $this->videos_section( $this->settings_screen() );

		$this->assertSame( array( 'Quality', 'Size limit', 'Originals' ), $this->row_labels( $videos ) );
		$this->assertStringNotContainsString( 'no ffmpeg', $videos );
		$this->assertSame( 'The biggest clip creel\'s uploader takes, checked before a clip is sent. A longer clip can be trimmed on the phone first.', $this->description( $videos, 'creel-video-size-limit-help' ) );
	}

	public function test_without_ffmpeg_videos_says_clips_play_as_uploaded_and_offers_only_the_size_limit(): void {
		$this->without_ffmpeg();
		$this->sign_in_as( 'administrator' );

		$videos = $this->videos_section( $this->settings_screen() );

		$this->assertStringContainsString( '<p>This server has no ffmpeg, so clips play as uploaded: creel removes where each was filmed, but makes no smaller web version.</p>', $videos, 'The section opens with it.' );
		$this->assertSame( array( 'Size limit' ), $this->row_labels( $videos ), 'Quality and Originals are left out.' );
		$this->assertSame( array( '500' ), $this->choices( $videos, 'creel_settings[video_size_limit]' )['picked'] );
		$this->assertSame( 'The biggest clip creel\'s uploader takes, checked before a clip is sent. A longer clip can be trimmed on the phone first. Clips play as uploaded here, so a clip\'s size is what visitors download.', $this->description( $videos, 'creel-video-size-limit-help' ) );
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

	public function test_videos_are_1080p_by_default_or_720p_and_keep_no_originals(): void {
		$this->needs_ffmpeg();
		$this->activate_fresh_install_in( 'en_US' );
		$this->sign_in_as( 'administrator' );

		$screen = $this->settings_screen();

		$this->assertSame(
			array(
				'offered' => array( '1080p', '720p' ),
				'picked'  => array( '1080p' ),
			),
			$this->choices( $screen, 'creel_settings[video_quality]' )
		);
		$this->assertStringContainsString( 'about 6 Mbit/s', $screen );
		$this->assertSame( '1080p', Settings::video_quality()->name );
		$this->assertStringContainsString( 'Keep uploaded video originals', $screen );
		$this->assertSame( array( '0' ), $this->choices( $screen, 'creel_settings[keep_video_originals]' )['picked'], 'Keeping originals is off.' );
		$this->assertFalse( Settings::keeps_video_originals() );
	}

	public function test_saving_settings_keeps_only_a_video_quality_creel_knows(): void {
		$this->sign_in_as( 'administrator' );
		$this->settings_screen();

		update_option( 'creel_settings', array( 'video_quality' => '720p' ) );
		$this->assertSame( '720p', Settings::video_quality()->name );

		foreach ( array( '4k', '1080', '' ) as $refused ) {
			update_option( 'creel_settings', array( 'video_quality' => $refused ) );
			$this->assertSame( '720p', Settings::video_quality()->name, "A quality of '{$refused}' keeps the one saved before." );
		}
	}

	public function test_keeping_video_originals_is_turned_on_and_off_by_its_tick(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$this->settings_screen();

		update_option( 'creel_settings', array( 'keep_video_originals' => '1' ) );
		$this->assertTrue( Settings::keeps_video_originals() );
		$this->assertSame( array( '0', '1' ), $this->choices( $this->settings_screen(), 'creel_settings[keep_video_originals]' )['picked'], 'The tick shows.' );

		update_option( 'creel_settings', array( 'units' => 'metric' ) );
		$this->assertTrue( Settings::keeps_video_originals(), 'Saving without the tick\'s field, as creel does, keeps it.' );

		// The form sends 0 before the tick, so an unticked box sends 0 alone.
		update_option( 'creel_settings', array( 'keep_video_originals' => '0' ) );
		$this->assertFalse( Settings::keeps_video_originals() );
	}

	public function test_settings_creel_offers_to_look_up_the_weather_off_by_default_beside_open_meteos_terms(): void {
		$this->activate_fresh_install_in( 'en_US' );
		$this->sign_in_as( 'administrator' );

		$screen = $this->settings_screen();

		$this->assertFalse( Settings::looks_up_weather() );
		$this->assertStringContainsString( 'Look up the weather', $screen );
		$this->assertSame(
			array(
				'offered' => array( '0', '1' ),
				'picked'  => array( '0' ),
			),
			$this->choices( $screen, 'creel_settings[look_up_weather]' ),
			'It\'s a tick, off.'
		);
		$this->assertMatchesRegularExpression( '@non-commercial use only.*<a href="https://open-meteo\.com/en/terms"@s', $screen, 'Open-Meteo\'s terms are beside it.' );

		update_option( 'creel_settings', array( 'look_up_weather' => '1' ) );

		$this->assertTrue( Settings::looks_up_weather() );
		$this->assertSame( array( '0', '1' ), $this->choices( $this->settings_screen(), 'creel_settings[look_up_weather]' )['picked'], 'The tick shows.' );

		update_option( 'creel_settings', array( 'units' => 'metric' ) );
		$this->assertTrue( Settings::looks_up_weather(), 'Saving without the tick\'s field, as creel does, keeps it.' );

		update_option( 'creel_settings', array( 'look_up_weather' => '0' ) );
		$this->assertFalse( Settings::looks_up_weather() );
	}

	public function test_settings_creel_offers_to_look_up_river_gauges_off_by_default_with_a_field_for_an_api_data_gov_key(): void {
		$this->activate_fresh_install_in( 'en_US' );
		$this->sign_in_as( 'administrator' );

		$screen = $this->settings_screen();

		$this->assertFalse( Settings::looks_up_gauges() );
		$this->assertSame( '', Settings::api_data_gov_key() );
		$this->assertStringContainsString( 'Look up river gauges', $screen );
		$this->assertSame(
			array(
				'offered' => array( '0', '1' ),
				'picked'  => array( '0' ),
			),
			$this->choices( $screen, 'creel_settings[look_up_gauges]' ),
			'It\'s a tick, off.'
		);
		$this->assertSame( array( '' ), $this->choices( $screen, 'creel_settings[api_data_gov_key]' )['picked'], 'The key\'s field is empty.' );
		$this->assertStringContainsString( 'href="https://api.waterdata.usgs.gov/signup/"', $screen, 'It says where to get a key.' );
		$this->assertStringContainsString( 'href="https://www.usgs.gov/policies-and-notices"', $screen, 'The USGS\'s policies are beside it.' );

		update_option(
			'creel_settings',
			array(
				'look_up_gauges'   => '1',
				'api_data_gov_key' => "  0aB1cD2eF3gH4iJ5kL6mN7oP8qR9sT0uV1wX2yZ3\n",
			)
		);

		$this->assertTrue( Settings::looks_up_gauges() );
		$this->assertSame( '0aB1cD2eF3gH4iJ5kL6mN7oP8qR9sT0uV1wX2yZ3', Settings::api_data_gov_key(), 'Kept without the spaces around it.' );
		$screen = $this->settings_screen();
		$this->assertSame( array( '0', '1' ), $this->choices( $screen, 'creel_settings[look_up_gauges]' )['picked'], 'The tick shows.' );
		$this->assertSame( array( '0aB1cD2eF3gH4iJ5kL6mN7oP8qR9sT0uV1wX2yZ3' ), $this->choices( $screen, 'creel_settings[api_data_gov_key]' )['picked'] );

		update_option( 'creel_settings', array( 'units' => 'metric' ) );
		$this->assertTrue( Settings::looks_up_gauges(), 'Saving without the tick\'s field, as creel does, keeps it.' );
		$this->assertSame( '0aB1cD2eF3gH4iJ5kL6mN7oP8qR9sT0uV1wX2yZ3', Settings::api_data_gov_key(), 'And the key.' );

		update_option(
			'creel_settings',
			array(
				'look_up_gauges'   => '0',
				'api_data_gov_key' => '',
			)
		);
		$this->assertFalse( Settings::looks_up_gauges() );
		$this->assertSame( '', Settings::api_data_gov_key(), 'An emptied field forgets the key.' );
	}

	public function test_deleting_creel_keeps_its_data_unless_the_data_sections_tick_says_otherwise(): void {
		$this->activate_fresh_install_in( 'en_US' );
		$this->sign_in_as( 'administrator' );

		$screen = $this->settings_screen();

		$this->assertMatchesRegularExpression( '#<h2[^>]*>Data</h2>#', $screen );
		$this->assertStringContainsString( 'Delete all creel data when creel is deleted', $screen );
		$this->assertSame( array( '0' ), $this->choices( $screen, 'creel_settings[delete_data]' )['picked'], 'It\'s off.' );
		$this->assertFalse( Settings::deletes_data() );

		update_option( 'creel_settings', array( 'delete_data' => '1' ) );
		$this->assertTrue( Settings::deletes_data() );
		$this->assertSame( array( '0', '1' ), $this->choices( $this->settings_screen(), 'creel_settings[delete_data]' )['picked'], 'The tick shows.' );

		update_option( 'creel_settings', array( 'units' => 'metric' ) );
		$this->assertTrue( Settings::deletes_data(), 'Saving without the tick\'s field, as creel does, keeps it.' );

		// The form sends 0 before the tick, so an unticked box sends 0 alone.
		update_option( 'creel_settings', array( 'delete_data' => '0' ) );
		$this->assertFalse( Settings::deletes_data() );
	}

	public function test_ticking_delete_all_creel_data_asks_to_confirm_with_how_much_it_deletes(): void {
		$this->sign_in_as( 'administrator' );
		$catch = array(
			'species'    => 'Walleye',
			'local_date' => '2026-06-14',
		);
		$this->publish_catch( $catch );
		Catches::create( $catch );
		wp_trash_post( $this->publish_catch( $catch ) );
		$this->publish_session( array( 'local_date' => '2026-06-14' ) );
		Sessions::create( array( 'local_date' => '2026-06-15' ) );
		Gear::create( array( 'name' => 'Made-up Ultralight Rod' ) );

		$screen = $this->settings_screen();

		$this->assertSame(
			'When creel is deleted, this also deletes 3 catches, 2 sessions, 1 gear item and creel\'s settings. This can\'t be undone.',
			$this->confirmation( $screen, 'creel_settings[delete_data]' ),
			'The Trash and drafts count too.'
		);
		$this->assertTrue( wp_script_is( Assets::DATA_SETTINGS, 'enqueued' ), 'The screen loads the script that asks.' );
	}

	/**
	 * What ticking a box asks to confirm.
	 *
	 * @param string $html The form's HTML.
	 * @param string $name The box's name.
	 * @return string|null The question, or null if ticking it asks none.
	 */
	private function confirmation( string $html, string $name ): ?string {
		$form = new WP_HTML_Tag_Processor( $html );
		while ( $form->next_tag( array( 'tag_name' => 'input' ) ) ) {
			if ( $name === $form->get_attribute( 'name' ) && 'checkbox' === $form->get_attribute( 'type' ) ) {
				$question = $form->get_attribute( 'data-confirm' );

				return is_string( $question ) ? $question : null;
			}
		}

		return null;
	}

	/**
	 * The choices a form field offers and which are picked: its radio buttons or ticks, or a text field's value.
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
			if ( ! in_array( $form->get_attribute( 'type' ), array( 'radio', 'checkbox' ), true ) || null !== $form->get_attribute( 'checked' ) ) {
				$choices['picked'][] = $form->get_attribute( 'value' );
			}
		}

		return $choices;
	}

	/**
	 * Settings › creel's Videos section: from its heading to the next.
	 *
	 * @param string $screen The screen's HTML.
	 * @return string The section's HTML.
	 */
	private function videos_section( string $screen ): string {
		$found = preg_match( '#<h2[^>]*>Videos</h2>(.*?)(?=<h2|$)#s', $screen, $section );
		$this->assertSame( 1, $found, 'Settings › creel should have a Videos section.' );

		return $section[1];
	}

	/**
	 * The labels of a settings section's rows, in order.
	 *
	 * @param string $section The section's HTML.
	 * @return string[]
	 */
	private function row_labels( string $section ): array {
		preg_match_all( '#<th\b[^>]*>(.*?)</th>#s', $section, $labels );

		return array_map( static fn( string $label ): string => trim( wp_strip_all_tags( $label ) ), $labels[1] );
	}

	/**
	 * A field's description, as a person reads it.
	 *
	 * @param string $html The form's HTML.
	 * @param string $id   The description's ID.
	 * @return string Its text, or '' if there's none.
	 */
	private function description( string $html, string $id ): string {
		$found = preg_match( '#<p[^>]*\bid="' . preg_quote( $id, '#' ) . '"[^>]*>(.*?)</p>#s', $html, $description );

		return $found ? trim( html_entity_decode( wp_strip_all_tags( $description[1] ), ENT_QUOTES ) ) : '';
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
}
