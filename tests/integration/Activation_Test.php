<?php
/**
 * Tests for activating creel.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

/**
 * creel is one journal per site, so multisite's network activation is refused.
 */
final class Activation_Test extends WP_UnitTestCase {

	public function test_network_activation_is_refused_because_creel_is_one_journal_per_site(): void {
		$this->expectException( WPDieException::class );
		$this->expectExceptionMessage( 'one journal per site' );

		$this->activate_creel( true );
	}

	public function test_activation_on_one_site_goes_ahead(): void {
		// Activation does nothing else yet, so going ahead means not being refused.
		$this->expectNotToPerformAssertions();

		$this->activate_creel( false );
	}

	/**
	 * Fires the hook WordPress runs when creel is activated.
	 *
	 * @param bool $network_wide Whether it's being activated for a whole multisite network.
	 */
	private function activate_creel( bool $network_wide ): void {
		do_action( 'activate_' . plugin_basename( CREEL_FILE ), $network_wide );
	}
}
