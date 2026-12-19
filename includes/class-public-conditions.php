<?php
/**
 * Public_Conditions class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * What the public may see of a catch's conditions, as Public_View gives them to the weather panel.
 * It holds no position: the sun stage was worked out from it when the catch was saved.
 */
final class Public_Conditions {

	/**
	 * Holds a catch's conditions.
	 *
	 * @param string $local_time The time they were found for, by the clock where the fish was
	 *                           caught, as HH:MM or HH:MM:SS, or '' if it isn't known.
	 * @param string $sun_stage  The sun stage, one of Sun_Moon::SUN_STAGES, or '' if it wasn't found.
	 * @param string $moon_phase The moon's phase, one of Sun_Moon::MOON_PHASES, or '' if it wasn't found.
	 */
	public function __construct(
		public readonly string $local_time,
		public readonly string $sun_stage,
		public readonly string $moon_phase,
	) {}

	/**
	 * Whether no condition was found.
	 */
	public function is_empty(): bool {
		return '' === $this->sun_stage && '' === $this->moon_phase;
	}
}
