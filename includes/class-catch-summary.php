<?php
/**
 * Catch_Summary class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * What lists filter and sort a catch by, as the data layer stores it, read for many catches at
 * once (see Catches::summaries()). Its location, privacy level and cell are as stored: public
 * code gets them only through Public_View, which applies the privacy rules. Its sun stage and
 * moon phase are as Conditions found them, which show at every privacy level.
 */
final class Catch_Summary {

	/**
	 * Holds what lists filter and sort a catch by.
	 *
	 * @param int           $id            The catch's ID.
	 * @param \WP_Term|null $species       Its species, or null if it has none yet.
	 * @param \WP_Term|null $location      Its location, or null for none.
	 * @param string        $privacy_level Its own privacy level, or '' for none.
	 * @param string        $local_date    Its date where the fish was caught, as YYYY-MM-DD, or ''.
	 * @param float|null    $length_cm     The fish's length in centimetres, or null if it wasn't measured.
	 * @param float|null    $weight_kg     The fish's weight in kilograms, or null if it wasn't weighed.
	 * @param Cell|null     $cell          The cell its position falls in, or null if it has none.
	 * @param string        $sun_stage     Its sun stage, one of Sun_Moon::SUN_STAGES, or '' if it has none.
	 * @param string        $moon_phase    Its moon phase, one of Sun_Moon::MOON_PHASES, or '' if it has none.
	 */
	public function __construct(
		public readonly int $id,
		public readonly ?\WP_Term $species,
		public readonly ?\WP_Term $location,
		public readonly string $privacy_level,
		public readonly string $local_date,
		public readonly ?float $length_cm,
		public readonly ?float $weight_kg,
		public readonly ?Cell $cell,
		public readonly string $sun_stage,
		public readonly string $moon_phase,
	) {}
}
