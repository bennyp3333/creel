<?php
/**
 * Tests for upgrading a journal's stored data after creel is updated.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Upgrade_Notices;
use Creel\Upgrade_Status;
use Creel\Upgrades;

/**
 * creel keeps a data version, a whole number in an option of its own. After any update, the first page
 * load runs the numbered steps the journal is missing, in order, by themselves; steps touching
 * many records go on in background batches.
 *
 * These tests use made-up steps (Test_Upgrade_Step) that go through every catch.
 */
final class Data_Upgrades_Test extends Journal_Test_Case {

	/**
	 * The ID of creel's upgrade notice, which upgrade-notice.js swaps by. wp-admin can show other
	 * notices meanwhile, such as creel's own for a copy without its built files (CI's tests run without them).
	 */
	private const UPGRADE_NOTICE = 'id="creel-upgrade-notice"';

	/**
	 * Starts each test with no step having run.
	 */
	public function set_up(): void {
		parent::set_up();
		Test_Upgrade_Step::$log     = array();
		Test_Upgrade_Step::$started = array();
	}

	public function test_the_first_page_load_after_an_update_runs_the_new_step_on_a_small_journal(): void {
		$catch_ids = $this->catches( 3 );
		$step      = new Test_Upgrade_Step();
		$this->update_creel_with( $step );

		$this->start_a_request();

		$this->assertSame( array_fill_keys( $catch_ids, 1 ), $step->upgrades() );
		$this->assertSame( Upgrades::code_version(), Upgrades::data_version() );
	}

	public function test_a_big_journal_is_upgraded_in_background_batches_while_wp_admin_counts_up_and_the_site_keeps_working(): void {
		$published = $this->publish_catch(
			array(
				'species'    => 'Smallmouth Bass',
				'local_date' => '2026-06-14',
			)
		);
		$catch_ids = array( $published, ...$this->catches( 119 ) );
		$step      = new Test_Upgrade_Step();
		$this->update_creel_with( $step );
		$this->sign_in_as( 'administrator' );

		$this->start_a_request();

		$this->assertCount( 50, $step->upgrades(), 'The first page load should upgrade one batch, and leave the rest to the background.' );
		$this->assertSame( Upgrades::code_version() - 1, Upgrades::data_version(), 'The step should stay unfinished.' );
		$notices = $this->admin_notices();
		$this->assertStringContainsString( 'creel is updating your journal: 50 of 120 catches', $notices );
		$this->assertStringContainsString( self::UPGRADE_NOTICE, $notices, 'The notice should carry the ID upgrade-notice.js swaps it by.' );
		$this->assertStringContainsString( 'creel is updating your journal: 50 of 120 catches', $this->heartbeat()['notice'] );
		$this->assertTrue( $this->heartbeat()['underway'] );
		do_action( 'admin_enqueue_scripts', 'index.php' );
		$this->assertTrue( wp_script_is( 'creel-upgrade-notice', 'enqueued' ), 'An open screen should load the script that asks Heartbeat how the upgrade is going.' );
		$this->assertContains( 'heartbeat', wp_scripts()->registered['creel-upgrade-notice']->deps );
		$page = $this->request_page( get_permalink( $published ) );
		$this->assertSame( 200, $page['status'] );
		$this->assertStringContainsString( 'Smallmouth Bass', $page['html'] );

		$this->run_background_jobs();

		$this->assertSame( array_fill_keys( $catch_ids, 1 ), $step->upgrades() );
		$this->assertSame( Upgrades::code_version(), Upgrades::data_version() );
		$this->assertStringContainsString( 'creel has finished updating your journal.', $this->heartbeat()['notice'] );
		$this->assertFalse( $this->heartbeat()['underway'] );
		$this->assertStringNotContainsString( self::UPGRADE_NOTICE, $this->admin_notices(), 'The upgrade notice should go once the upgrade is done.' );
	}

	public function test_a_failed_step_names_the_catch_holds_later_steps_and_carries_on_from_that_catch_after_try_again(): void {
		list( $first, $failing, $last ) = $this->catches( 3 );
		Catches::update( $failing, array( 'title' => 'Made-up Walleye' ) );
		$step  = new Test_Upgrade_Step( 'first' );
		$later = new Test_Upgrade_Step( 'later' );
		$step->fail_on( $failing );
		$this->update_creel_with( $step, $later );
		$this->sign_in_as( 'administrator' );

		$this->start_a_request();
		$this->start_a_request();
		$this->run_background_jobs();

		$this->assertSame( array( $first => 1 ), $step->upgrades(), 'The step should stop at the catch it failed on, and not try again by itself.' );
		$this->assertSame( array(), $later->upgrades(), 'Later steps should wait.' );
		$this->assertSame( Upgrades::code_version() - 2, Upgrades::data_version(), 'The step should stay unfinished.' );
		$failure = "creel couldn't finish updating your journal. It stopped at the catch “Made-up Walleye” (ID {$failing}): Made-up problem with this catch";
		$notices = $this->admin_notices();
		$this->assertStringContainsString( $failure, $this->text( $notices ) );
		$this->assertStringContainsString( $failure, $this->text( $this->heartbeat()['notice'] ) );
		$health = $this->site_health( Upgrade_Notices::SITE_HEALTH_TEST );
		$this->assertSame( 'critical', $health['status'] );
		$this->assertStringContainsString( "It stopped at the catch “Made-up Walleye” (ID {$failing}): Made-up problem with this catch", $this->text( $health['description'] ) );
		$this->assertStringContainsString( 'Try again', $health['actions'] );

		$step->fix();
		$this->follow_admin_link( $this->try_again_link( $notices ) );

		$this->assertSame( array_fill_keys( array( $first, $failing, $last ), 1 ), $step->upgrades(), 'Try again should carry on from the catch the step stopped at.' );
		$this->assertSame( array_fill_keys( array( $first, $failing, $last ), 1 ), $later->upgrades() );
		$this->assertSame( array( "first:{$first}", "first:{$failing}", "first:{$last}", "later:{$first}", "later:{$failing}", "later:{$last}" ), Test_Upgrade_Step::$log, 'The steps should run in order.' );
		$this->assertSame( Upgrades::code_version(), Upgrades::data_version() );
		$this->assertStringNotContainsString( self::UPGRADE_NOTICE, $this->admin_notices(), 'The upgrade notice should go once the upgrade is done.' );
		$this->assertSame( 'good', $this->site_health( Upgrade_Notices::SITE_HEALTH_TEST )['status'] );
	}

	public function test_a_background_job_left_over_once_the_upgrade_has_finished_holds_nothing_up(): void {
		$catch_ids = $this->catches( 3 );
		$step      = new Test_Upgrade_Step( 'first' );
		$this->update_creel_with( $step );
		$this->start_a_request();
		// A request during a background run can schedule another run, which finds nothing left to do.
		wp_schedule_single_event( time(), Upgrades::JOB );

		$this->run_background_jobs();

		$this->assertSame( 'good', $this->site_health( Upgrade_Notices::SITE_HEALTH_TEST )['status'] );
		$next = new Test_Upgrade_Step( 'next' );
		$this->update_creel_with( $next );
		$this->start_a_request();
		$this->assertSame( array_fill_keys( $catch_ids, 1 ), $next->upgrades(), 'The next release\'s step should run by itself.' );
		$this->assertSame( Upgrades::code_version(), Upgrades::data_version() );
	}

	public function test_activating_creel_runs_the_steps_a_journal_left_by_an_older_creel_is_missing(): void {
		$this->journal_at_data_version( Upgrades::code_version() );
		$catch_ids = $this->catches( 2 );
		$step      = new Test_Upgrade_Step();
		$this->update_creel_with( $step );

		// As the Plugins screen activates creel.
		$this->in_wp_admin();
		do_action( 'activate_' . plugin_basename( CREEL_FILE ), false );

		$this->assertSame( array_fill_keys( $catch_ids, 1 ), $step->upgrades() );
		$this->assertSame( Upgrades::code_version(), Upgrades::data_version() );
	}

	public function test_a_fresh_install_starts_at_the_newest_data_version_with_nothing_to_upgrade(): void {
		$step = new Test_Upgrade_Step();
		$this->update_creel_with( $step );
		$this->forget_creel();

		// As the Plugins screen activates creel.
		$this->in_wp_admin();
		do_action( 'activate_' . plugin_basename( CREEL_FILE ), false );
		$this->start_a_request();

		$this->assertSame( Upgrades::code_version(), Upgrades::data_version() );
		$this->assertSame( $this->this_release(), get_option( 'creel_data_version' )['release'] );
		$this->assertSame( array(), Test_Upgrade_Step::$started, 'A fresh journal has nothing in an older shape, so no step should start.' );
	}

	public function test_before_creels_first_step_a_fresh_install_is_at_data_version_1_and_current(): void {
		// As creel's first release, with any later steps filtered away.
		add_filter( 'creel_upgrade_steps', '__return_empty_array', 99 );
		$this->forget_creel();

		$this->in_wp_admin();
		do_action( 'activate_' . plugin_basename( CREEL_FILE ), false );
		$this->start_a_request();

		$this->assertSame( 1, Upgrades::code_version() );
		$this->assertSame( 1, Upgrades::data_version() );
		$this->assertSame( Upgrade_Status::CURRENT, Upgrades::status()->state );
	}

	public function test_a_journal_with_settings_but_no_data_version_is_at_data_version_1_and_gets_every_step(): void {
		$catch_ids = $this->catches( 2 );
		// As a journal from before creel kept its data version apart from its settings.
		update_option( 'creel_settings', array( 'data_version' => 5 ) + (array) get_option( 'creel_settings', array() ) );
		delete_option( 'creel_data_version' );
		$step = new Test_Upgrade_Step();
		$this->update_creel_with( $step );

		$this->in_wp_admin();
		do_action( 'activate_' . plugin_basename( CREEL_FILE ), false );

		$this->assertSame( array_fill_keys( $catch_ids, 1 ), $step->upgrades() );
		$this->assertSame( Upgrades::code_version(), Upgrades::data_version() );
	}

	public function test_saving_settings_creel_leaves_the_data_version_alone(): void {
		$this->update_creel_with( new Test_Upgrade_Step() );
		$this->journal_at_data_version( Upgrades::code_version() - 1 );
		$this->sign_in_as( 'administrator' );
		$this->settings_screen();

		// The form as Settings › creel posts it.
		update_option( 'creel_settings', array( 'units' => 'metric' ) );

		$this->assertSame( Upgrades::code_version() - 1, Upgrades::data_version() );
		$this->assertSame( array( 'units' => 'metric' ), array_intersect_key( get_option( 'creel_settings' ), array_flip( array( 'units', 'data_version', 'data_version_release' ) ) ), 'The settings should hold no data version.' );
	}

	public function test_an_older_creel_keeps_working_on_data_a_newer_one_upgraded_and_warns_on_every_wp_admin_screen(): void {
		$published = $this->publish_catch(
			array(
				'species'    => 'Smallmouth Bass',
				'local_date' => '2026-06-14',
			)
		);
		$newer     = Upgrades::code_version() + 1;
		update_option(
			'creel_data_version',
			array(
				'version' => $newer,
				'release' => '0.6.0',
			)
		);
		$this->sign_in_as( 'administrator' );

		$this->start_a_request();
		do_action( 'activate_' . plugin_basename( CREEL_FILE ), false );

		$this->assertSame( $newer, Upgrades::data_version(), 'An older creel should never lower the data version.' );
		$this->assertSame( 200, $this->request_page( get_permalink( $published ) )['status'] );
		$warning = "This journal's data was updated by a newer creel (0.6.0). This version ({$this->this_release()}) may show some things wrongly, and changes you make now may be lost when you update again. Install 0.6.0 or later, or restore a backup from before the update.";
		$this->assertStringContainsString( $warning, $this->text( $this->admin_notices() ) );
		$health = $this->site_health( Upgrade_Notices::SITE_HEALTH_TEST );
		$this->assertSame( 'critical', $health['status'] );
		$this->assertStringContainsString( $warning, $this->text( $health['description'] ) );
	}

	public function test_site_health_says_how_far_an_upgrade_has_got(): void {
		$this->catches( 60 );
		$this->update_creel_with( new Test_Upgrade_Step() );
		$this->sign_in_as( 'administrator' );

		$this->start_a_request();

		$health = $this->site_health( Upgrade_Notices::SITE_HEALTH_TEST );
		$this->assertSame( 'recommended', $health['status'] );
		$this->assertStringContainsString( 'creel is updating your journal: 50 of 60 catches.', $this->text( $health['description'] ) );
	}

	public function test_try_again_is_refused_to_people_who_arent_creels_editors(): void {
		$failing = current( $this->catches( 1 ) );
		$step    = new Test_Upgrade_Step();
		$step->fail_on( $failing );
		$this->update_creel_with( $step );
		$this->sign_in_as( 'administrator' );
		$this->start_a_request();
		$link = $this->try_again_link( $this->admin_notices() );
		$step->fix();

		$this->sign_in_as( 'author' );
		$this->assertStringNotContainsString( self::UPGRADE_NOTICE, $this->admin_notices(), 'Only creel\'s editors should be told about the upgrade.' );
		$this->assertNull( $this->heartbeat() );
		try {
			// The author's own nonce, so only the permission check can refuse them.
			$this->follow_admin_link( add_query_arg( '_wpnonce', wp_create_nonce( Upgrade_Notices::TRY_AGAIN ), $link ) );
			$this->fail( 'Try again should be refused.' );
		} catch ( WPDieException $refused ) {
			$this->assertSame( 403, $refused->getCode() );
		}
		$this->assertSame( array(), $step->upgrades() );
	}

	/**
	 * Adds draft catches through creel's data layer.
	 *
	 * @param int $count How many.
	 * @return int[] Their IDs, oldest first.
	 */
	private function catches( int $count ): array {
		$catch_ids = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$catch_ids[] = Catches::create(
				array(
					'species'    => 'Walleye',
					'local_date' => '2026-06-14',
				)
			);
		}

		return $catch_ids;
	}

	/**
	 * This copy of creel's release number, as its plugin header says it.
	 */
	private function this_release(): string {
		return get_file_data( CREEL_FILE, array( 'version' => 'Version' ) )['version'];
	}

	/**
	 * Leaves the site as one creel has never run on: with no settings and no data version.
	 */
	private function forget_creel(): void {
		delete_option( 'creel_settings' );
		delete_option( 'creel_data_version' );
	}

	/**
	 * Some HTML's text as the reader sees it.
	 *
	 * @param string $html The HTML.
	 */
	private function text( string $html ): string {
		return html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES );
	}

	/**
	 * The Try again link in wp-admin's notices.
	 *
	 * @param string $notices The notices' HTML.
	 */
	private function try_again_link( string $notices ): string {
		$found = new WP_HTML_Tag_Processor( $notices );
		while ( $found->next_tag( 'a' ) ) {
			$href = (string) $found->get_attribute( 'href' );
			if ( str_contains( $href, 'admin-post.php' ) ) {
				return html_entity_decode( $href );
			}
		}

		$this->fail( 'The notices should offer Try again.' );
	}

	/**
	 * Sends one Heartbeat tick from an open wp-admin screen whose upgrade notice asks how the
	 * upgrade is going, as WordPress's Heartbeat script does through admin-ajax.php.
	 *
	 * @return array<string, mixed>|null creel's answer: the notice to show and whether the upgrade
	 *                                   is still underway, or null if creel didn't answer.
	 */
	private function heartbeat(): ?array {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		require_once ABSPATH . 'wp-admin/includes/ajax-actions.php';

		$_POST    = array(
			'_nonce'    => wp_create_nonce( 'heartbeat-nonce' ),
			'screen_id' => 'dashboard',
			'interval'  => '15',
			'data'      => array( 'creel_upgrade' => 'true' ),
		);
		$_REQUEST = $_POST;
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'wp_die_ajax_handler', array( $this, 'get_wp_die_handler' ) );
		ob_start();
		try {
			wp_ajax_heartbeat();
			$this->fail( 'Heartbeat should end the request.' );
		} catch ( WPDieException $end ) {
			$answer = json_decode( (string) ob_get_contents(), true );
		} finally {
			ob_end_clean();
			remove_filter( 'wp_doing_ajax', '__return_true' );
			remove_filter( 'wp_die_ajax_handler', array( $this, 'get_wp_die_handler' ) );
			$_POST    = array();
			$_REQUEST = array();
		}

		$this->assertIsArray( $answer, 'Heartbeat should answer.' );

		return $answer['creel_upgrade'] ?? null;
	}

	/**
	 * Updates creel to a version with more steps than the journal has been through, as an update
	 * leaves new code on the site. The steps take the data versions after creel's own.
	 *
	 * @param Test_Upgrade_Step ...$steps The new steps, in order.
	 */
	private function update_creel_with( Test_Upgrade_Step ...$steps ): void {
		$first = Upgrades::code_version() + 1;
		add_filter(
			'creel_upgrade_steps',
			static function ( array $known ) use ( $first, $steps ): array {
				foreach ( $steps as $i => $step ) {
					$known[ $first + $i ] = $step;
				}

				return $known;
			}
		);
	}
}
