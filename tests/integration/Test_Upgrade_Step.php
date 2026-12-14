<?php
/**
 * Test_Upgrade_Step: an upgrade step that exists only in creel's tests.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catch_Upgrade_Step;

/**
 * A step that goes through every catch, as a real step does, and remembers which catches it
 * upgraded and in what order. It can be told to fail on a catch, as a real step fails on a record
 * it can't upgrade, until the problem is fixed.
 */
final class Test_Upgrade_Step extends Catch_Upgrade_Step {

	/**
	 * Everything the test steps upgraded, in order, across steps: "<step name>:<catch ID>".
	 *
	 * @var string[]
	 */
	public static array $log = array();

	/**
	 * The names of the test steps that started, in order.
	 *
	 * @var string[]
	 */
	public static array $started = array();

	/**
	 * The catches this step fails on, until fix() is called.
	 *
	 * @var int[]
	 */
	private array $failing = array();

	/**
	 * Sets up a step.
	 *
	 * @param string $name What the log calls it.
	 */
	public function __construct( private string $name = 'step' ) {
	}

	/**
	 * Makes the step fail on a catch, as a real step fails on a record it can't upgrade.
	 *
	 * @param int $catch_id The catch's ID.
	 */
	public function fail_on( int $catch_id ): void {
		$this->failing[] = $catch_id;
	}

	/**
	 * Fixes whatever made the step fail.
	 */
	public function fix(): void {
		$this->failing = array();
	}

	/**
	 * How many times this step upgraded each catch.
	 *
	 * @return array<int, int> Counts by catch ID, for the catches it upgraded.
	 */
	public function upgrades(): array {
		$counts = array();
		foreach ( self::$log as $entry ) {
			list( $name, $catch_id ) = explode( ':', $entry );
			if ( $name === $this->name ) {
				$counts[ (int) $catch_id ] = ( $counts[ (int) $catch_id ] ?? 0 ) + 1;
			}
		}

		return $counts;
	}

	/**
	 * Counts the catches as the step starts, and notes that it started.
	 */
	public function count(): int {
		self::$started[] = $this->name;

		return parent::count();
	}

	/**
	 * Upgrades one catch, or fails on it.
	 *
	 * @param int $record The catch's ID.
	 * @throws RuntimeException When the step was told to fail on the catch.
	 */
	public function upgrade( int $record ): void {
		if ( in_array( $record, $this->failing, true ) ) {
			throw new RuntimeException( 'Made-up problem with this catch' );
		}

		self::$log[] = $this->name . ':' . $record;
	}
}
