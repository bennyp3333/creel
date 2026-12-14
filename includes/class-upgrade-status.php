<?php
/**
 * Upgrade_Status class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * Where a journal's data stands, as Upgrades::status() gives it to wp-admin's notices, Heartbeat
 * and Site Health.
 */
final class Upgrade_Status {

	/**
	 * The journal's data is in the shape this creel expects.
	 */
	public const CURRENT = 'current';

	/**
	 * An upgrade is going on.
	 */
	public const UNDERWAY = 'underway';

	/**
	 * An upgrade stopped at a problem and waits for Try again.
	 */
	public const FAILED = 'failed';

	/**
	 * A newer creel has upgraded the journal's data beyond what this one expects.
	 */
	public const NEWER = 'newer';

	/**
	 * Sets up a status.
	 *
	 * @param string $state         One of the constants above.
	 * @param string $progress      How far the step underway has got, such as "120 of 312 catches", or ''.
	 * @param string $failed_at     The record a failed step stopped at, such as the catch "Walleye" (ID 42), or ''.
	 * @param string $error         Why it failed, or ''.
	 * @param string $newer_release The newer creel's release number, such as 0.6.0, or '' if it isn't known.
	 */
	public function __construct(
		public readonly string $state,
		public readonly string $progress = '',
		public readonly string $failed_at = '',
		public readonly string $error = '',
		public readonly string $newer_release = '',
	) {
	}
}
