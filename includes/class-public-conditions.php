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
 * What the public may see of a catch's conditions, as Public_View gives them to the weather panel,
 * in metric. It holds no position: the sun stage was worked out from it when the catch was saved,
 * and the weather looked up from it rounded. Nor does it hold the gauge the water was read at.
 */
final class Public_Conditions {

	/**
	 * Holds a catch's conditions.
	 *
	 * @param string     $local_time      The time they were found for, by the clock where the fish
	 *                                    was caught, as HH:MM or HH:MM:SS, or '' if it isn't known.
	 * @param string     $sun_stage       The sun stage, one of Sun_Moon::SUN_STAGES, or '' if it
	 *                                    wasn't found.
	 * @param string     $moon_phase      The moon's phase, one of Sun_Moon::MOON_PHASES, or '' if it
	 *                                    wasn't found.
	 * @param string     $sky             The sky, one of Weather::SKIES, or ''.
	 * @param float|null $air_temperature The air temperature in °C, or null.
	 * @param float|null $wind_speed      The wind's speed in km/h, or null.
	 * @param float|null $wind_direction  The direction the wind comes from, in degrees clockwise
	 *                                    from north, or null.
	 * @param float|null $pressure        The air pressure at sea level in hPa, or null.
	 * @param string     $pressure_trend  Its trend over the 3 hours before, one of Weather::TRENDS,
	 *                                    or ''.
	 * @param float|null $flow              The river's flow at the location's gauge in m³/s, or null.
	 * @param float|null $level             Its level there in m, or null.
	 * @param float|null $water_temperature Its water temperature there in °C, or null.
	 */
	public function __construct(
		public readonly string $local_time,
		public readonly string $sun_stage,
		public readonly string $moon_phase,
		public readonly string $sky,
		public readonly ?float $air_temperature,
		public readonly ?float $wind_speed,
		public readonly ?float $wind_direction,
		public readonly ?float $pressure,
		public readonly string $pressure_trend,
		public readonly ?float $flow,
		public readonly ?float $level,
		public readonly ?float $water_temperature,
	) {}

	/**
	 * Whether no condition was found.
	 */
	public function is_empty(): bool {
		return '' === $this->sun_stage && '' === $this->moon_phase && ! $this->has_weather() && ! $this->has_water();
	}

	/**
	 * Whether any of the weather was found.
	 */
	public function has_weather(): bool {
		return '' !== $this->sky || '' !== $this->pressure_trend
			|| array() !== array_filter( array( $this->air_temperature, $this->wind_speed, $this->wind_direction, $this->pressure ), static fn( ?float $value ): bool => null !== $value );
	}

	/**
	 * Whether any of the water was found.
	 */
	public function has_water(): bool {
		return null !== $this->flow || null !== $this->level || null !== $this->water_temperature;
	}
}
