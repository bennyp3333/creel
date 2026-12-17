<?php
/**
 * Tests for the more private of two sets of privacy settings.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Privacy_Settings;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Until the angler chooses between a site's settings and a moved journal's, each privacy setting
 * is whichever of the two shows the public less.
 */
final class Privacy_Settings_Test extends TestCase {

	public function test_the_more_private_default_level_wins_whichever_side_it_is_on(): void {
		$this->assertSame( 'hidden', $this->settings( default_level: 'exact' )->or_more_private( $this->settings( default_level: 'hidden' ) )->default_level );
		$this->assertSame( 'location_name', $this->settings( default_level: 'location_name' )->or_more_private( $this->settings( default_level: 'approximate' ) )->default_level );
	}

	public function test_the_bigger_cell_wins(): void {
		$this->assertSame( '5km', $this->settings( cell_size: '250m' )->or_more_private( $this->settings( cell_size: '5km' ) )->cell_size );
		$this->assertSame( '1km', $this->settings( cell_size: '1km' )->or_more_private( $this->settings( cell_size: '250m' ) )->cell_size );
	}

	public function test_the_shorter_exact_period_wins(): void {
		$this->assertSame( 7, $this->settings( exact_period_days: 30 )->or_more_private( $this->settings( exact_period_days: 7 ) )->exact_period_days );
	}

	public function test_catches_that_fade_are_more_private_than_catches_that_never_do(): void {
		$this->assertSame( 30, $this->settings( exact_period_days: 0 )->or_more_private( $this->settings( exact_period_days: 30 ) )->exact_period_days );
		$this->assertSame( 30, $this->settings( exact_period_days: 30 )->or_more_private( $this->settings( exact_period_days: 0 ) )->exact_period_days );
		$this->assertSame( 0, $this->settings( exact_period_days: 0 )->or_more_private( $this->settings( exact_period_days: 0 ) )->exact_period_days );
	}

	public function test_the_more_private_fade_to_level_wins(): void {
		$this->assertSame( 'location_name', $this->settings( fade_to: 'location_name' )->or_more_private( $this->settings( fade_to: 'approximate' ) )->fade_to );
	}

	public function test_the_suggestion_distance_shows_the_public_nothing_so_the_sites_own_stays(): void {
		$this->assertSame( 5.0, $this->settings( suggestion_distance_km: 5.0 )->or_more_private( $this->settings( suggestion_distance_km: 1.0 ) )->suggestion_distance_km );
	}

	/**
	 * Privacy settings: a fresh install's, but those given.
	 *
	 * @param string $default_level          The default level.
	 * @param string $cell_size              The cell size.
	 * @param int    $exact_period_days      The exact period, or 0 for none.
	 * @param string $fade_to                The level catches fade to.
	 * @param float  $suggestion_distance_km The suggestion distance.
	 */
	private function settings( string $default_level = 'approximate', string $cell_size = '1km', int $exact_period_days = 0, string $fade_to = 'approximate', float $suggestion_distance_km = 2.0 ): Privacy_Settings {
		return new Privacy_Settings( $default_level, $cell_size, $exact_period_days, $fade_to, $suggestion_distance_km );
	}
}
