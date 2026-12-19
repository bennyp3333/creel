<?php
/**
 * Moving_Export_Test: what Tools › Export's file holds of creel's journal.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Plugin;
use Creel\Settings;
use Creel\Upgrades;
use Creel\Web_Versions;

/**
 * Tools › Export's file ("All content") carries creel's journal: its records, exact positions and
 * private notes included, its settings and data version, and its kept video originals, as files
 * the importer fetches from the old site with a key the file holds.
 *
 * WordPress's export declares its functions as it runs, so it runs once in a PHP process: each
 * test runs in a process of its own.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class Moving_Export_Test extends Journal_Test_Case {

	public function test_the_file_carries_creels_settings_and_data_version_but_not_whether_deleting_creel_deletes_its_data_what_it_looks_up_or_its_api_data_gov_key(): void {
		$this->sign_in_as( 'administrator' );
		$this->set_privacy(
			array(
				'units'            => 'metric',
				'cell_size'        => '5km',
				'delete_data'      => true,
				'look_up_weather'  => true,
				'look_up_gauges'   => true,
				'api_data_gov_key' => 'MadeUpKeyForTheExport0123456789abcdefghi',
			)
		);

		$file    = $this->export_journal();
		$journal = $this->journal_item( $file );

		$this->assertSame( Upgrades::data_version(), $journal['data_version'] );
		$this->assertSame( Plugin::release(), $journal['release'] );
		$this->assertSame( 'metric', $journal['settings']['units'] );
		$this->assertSame( '5km', $journal['settings']['cell_size'] );
		$this->assertArrayNotHasKey( 'delete_data', $journal['settings'] );
		$this->assertArrayNotHasKey( 'look_up_weather', $journal['settings'], 'Each site sends nothing to Open-Meteo until its angler ticks it there.' );
		$this->assertArrayNotHasKey( 'look_up_gauges', $journal['settings'], 'Each site sends nothing to the USGS until its angler ticks it there.' );
		$this->assertArrayNotHasKey( 'api_data_gov_key', $journal['settings'] );
		$this->assertStringNotContainsString( 'MadeUpKeyForTheExport', $file, 'The key stays on the site it was given to.' );
		$this->assertArrayNotHasKey( 'data_version', $journal['settings'] );
	}

	public function test_a_kept_originals_address_in_the_file_sends_it_only_with_its_key_for_seven_days(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		update_option( Settings::OPTION, array( 'keep_video_originals' => true ) + (array) get_option( Settings::OPTION, array() ) );
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
			)
		);
		$this->add_file_to( Sample_Video::clip()->bytes(), 'clip.mp4', $catch_id );
		$this->run_background_jobs();
		$kept = Web_Versions::kept_original( Catches::get( $catch_id )->media[0] ?? 0 );

		$addresses = $this->originals_addresses( $this->export_journal() );

		$this->assertCount( 1, $addresses );
		$address = $addresses[0];
		$this->assertSame( file_get_contents( $kept ), $this->download_as_visitor( $address ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
		wp_parse_str( (string) wp_parse_url( $address, PHP_URL_QUERY ), $query );
		$this->assertEqualsWithDelta( time() + 7 * DAY_IN_SECONDS, (int) $query['expires'], 60, 'The address works for 7 days.' );
		foreach ( array(
			'without its key'      => remove_query_arg( 'key', $address ),
			'with a wrong key'     => add_query_arg( 'key', str_repeat( '0', strlen( $query['key'] ) ), $address ),
			'for another video'    => add_query_arg( 'video', (int) $query['video'] + 1, $address ),
			'for longer than made' => add_query_arg( 'expires', (int) $query['expires'] + DAY_IN_SECONDS, $address ),
			'once it has expired'  => add_query_arg( 'expires', time() - 1, $address ),
		) as $how => $wrong ) {
			try {
				$sent = $this->download_as_visitor( $wrong );
				$this->fail( "The original shouldn't be sent {$how}; " . strlen( $sent ) . ' bytes were.' );
			} catch ( WPDieException $refused ) {
				$this->assertSame( 403, $refused->getCode(), "Refused {$how}." );
			}
		}
	}

	public function test_the_export_screen_warns_that_the_file_holds_exact_positions_and_private_notes(): void {
		$this->sign_in_as( 'administrator' );
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		set_current_screen( 'export' );

		ob_start();
		do_action( 'admin_notices' );
		$notices = html_entity_decode( (string) ob_get_clean(), ENT_QUOTES );

		$this->assertStringContainsString( 'creel\'s records in this file include exact positions and private notes. Keep it private.', $notices );
	}

	public function test_only_administrators_can_export(): void {
		$this->assertTrue( user_can( $this->sign_in_as( 'administrator' ), 'export' ) );
		$this->assertFalse( user_can( $this->sign_in_as( 'editor' ), 'export' ) );
	}

	/**
	 * What the journal item of an export file holds.
	 *
	 * @param string $file The export file.
	 * @return array<string, mixed>
	 */
	private function journal_item( string $file ): array {
		$found = preg_match( '#<item>(?:(?!</item>).)*?<wp:post_type><!\[CDATA\[creel_journal\]\]></wp:post_type>.*?</item>#s', $file, $item );
		$this->assertSame( 1, $found, 'The file should have creel\'s journal item.' );
		preg_match( '#<content:encoded><!\[CDATA\[(.*?)\]\]></content:encoded>#s', $item[0], $content );

		return (array) json_decode( $content[1], true );
	}

	/**
	 * The addresses an export file gives the importer for kept originals.
	 *
	 * @param string $file The export file.
	 * @return string[]
	 */
	private function originals_addresses( string $file ): array {
		preg_match_all( '#<wp:attachment_url><!\[CDATA\[([^\]]*action=creel_original[^\]]*)\]\]></wp:attachment_url>#', $file, $addresses );

		return $addresses[1];
	}
}
