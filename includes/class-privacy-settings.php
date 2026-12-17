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

	/**
	 * The more private of each of these settings and some others': the more private level, the
	 * bigger cell and the shorter exact period, where catches that fade show less than catches that
	 * never do. The suggestion distance shows the public nothing, so it stays these settings' own.
	 *
	 * @param self $others The other settings.
	 */
	public function or_more_private( self $others ): self {
		$periods = array_filter( array( $this->exact_period_days, $others->exact_period_days ) );

		return new self(
			default_level: Privacy_Rules::most_private( $this->default_level, $others->default_level ),
			cell_size: Privacy_Rules::CELL_SIZES[ max( (int) array_search( $this->cell_size, Privacy_Rules::CELL_SIZES, true ), (int) array_search( $others->cell_size, Privacy_Rules::CELL_SIZES, true ) ) ],
			exact_period_days: $periods ? min( $periods ) : 0,
			fade_to: Privacy_Rules::most_private( $this->fade_to, $others->fade_to ),
			suggestion_distance_km: $this->suggestion_distance_km,
		);
	}
}
