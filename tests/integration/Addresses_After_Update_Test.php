<?php
/**
 * Tests for creel's addresses after an update.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Lifecycle;
use Creel\Plugin;

/**
 * WordPress keeps a site's addresses (its rewrite rules) until something rebuilds them, and an
 * update doesn't activate creel again. So the first request after creel's release changes
 * rebuilds them once, and an address a new release adds answers straight away.
 */
final class Addresses_After_Update_Test extends Journal_Test_Case {

	/**
	 * How many times WordPress has built the site's addresses since count_rebuilds().
	 *
	 * @var int
	 */
	private int $rebuilds = 0;

	public function test_the_first_load_after_an_update_rebuilds_the_addresses_so_new_ones_answer(): void {
		$this->sign_in_as( 'administrator' );
		$session = get_permalink( $this->publish_session( array( 'local_date' => '2026-06-14' ) ) );
		// A site on an older release, whose stored addresses don't have sessions' yet.
		flush_rewrite_rules( false );
		update_option( Lifecycle::RELEASE_OPTION, '0.0.1' );
		$this->leave_out_of_stored_addresses( 'sessions/([^/]+)(?:/([0-9]+))?/?$' );
		$this->assertSame( 404, $this->request_page( $session )['status'] );

		$this->start_a_request();

		$this->assertSame( 200, $this->request_page( $session )['status'] );
	}

	public function test_a_load_on_the_release_that_built_the_addresses_leaves_them_alone(): void {
		update_option( Lifecycle::RELEASE_OPTION, Plugin::release() );
		$this->count_rebuilds();

		$this->start_a_request();

		$this->assertSame( 0, $this->rebuilds );
	}

	public function test_with_no_release_recorded_the_addresses_are_rebuilt_once(): void {
		delete_option( Lifecycle::RELEASE_OPTION );
		$this->count_rebuilds();

		$this->start_a_request();
		$this->start_a_request();

		$this->assertSame( 1, $this->rebuilds );
	}

	public function test_activating_records_the_release_so_the_first_load_after_does_not_rebuild_again(): void {
		delete_option( Lifecycle::RELEASE_OPTION );
		$this->count_rebuilds();

		do_action( 'activate_' . plugin_basename( CREEL_FILE ), false );
		$this->start_a_request();

		$this->assertSame( 1, $this->rebuilds );
	}

	/**
	 * Counts each time WordPress builds the site's addresses from what registers them.
	 */
	private function count_rebuilds(): void {
		add_filter(
			'rewrite_rules_array',
			function ( array $rules ): array {
				++$this->rebuilds;
				return $rules;
			}
		);
	}

	/**
	 * Takes one rule out of the addresses WordPress has stored, as a site that last built them on
	 * a release without it.
	 *
	 * @param string $pattern The rule's address pattern, such as sessions/([^/]+)/?$.
	 */
	private function leave_out_of_stored_addresses( string $pattern ): void {
		$rules = get_option( 'rewrite_rules' );
		$this->assertArrayHasKey( $pattern, $rules );
		unset( $rules[ $pattern ] );
		update_option( 'rewrite_rules', $rules );
	}
}
