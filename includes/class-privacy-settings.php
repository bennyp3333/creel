<?php
/**
 * Privacy_Settings class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * The site's privacy settings, as Settings › creel › Privacy holds them.
 */
final class Privacy_Settings {

	/**
	 * Holds the site's privacy settings.
	 *
	 * @param string $default_level          The level of a catch whose location doesn't set one: one
	 *                                       of Privacy_Rules::LEVELS.
	 * @param string $cell_size              The size of the cells Approximate catches are shown as:
	 *                                       one of Privacy_Rules::CELL_SIZES.
	 * @param int    $exact_period_days      How many days from its date a catch may show its exact
	 *                                       position, or 0 if catches never fade.
	 * @param string $fade_to                The level a catch shows no more than once its exact period
	 *                                       is over: Privacy_Rules::APPROXIMATE or
	 *                                       Privacy_Rules::LOCATION_NAME.
	 * @param float  $suggestion_distance_km How near a location's nearest catch must be, in
	 *                                       kilometres, for the location to be suggested for a
	 *                                       position.
	 */
	public function __construct(
		public readonly string $default_level,
		public readonly string $cell_size,
		public readonly int $exact_period_days,
		public readonly string $fade_to,
		public readonly float $suggestion_distance_km = 2.0,
	) {}
}
