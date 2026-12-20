<?php
/**
 * Public_Catch class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * What the public may see of one catch, as Public_View gives it to public pages. It never holds
 * the private note, it holds a position only on the catch's own page while the catch is Exact, and
 * it holds no location or session while the catch is Hidden.
 */
final class Public_Catch {

	/**
	 * Holds what the public may see of a catch.
	 *
	 * @param int           $id               The catch's ID.
	 * @param \WP_Term|null $species          Its species, or null if it has none yet.
	 * @param string        $local_date       Its date where the fish was caught, as YYYY-MM-DD, or ''.
	 * @param string        $local_time       Its time of day by the clock there, as HH:MM or HH:MM:SS, or ''.
	 * @param float|null    $length_cm        The fish's length in centimetres, or null if it wasn't measured.
	 * @param float|null    $weight_kg        The fish's weight in kilograms, or null if it wasn't weighed.
	 * @param float|null    $estimated_length_cm Its length estimated from its weight by its species'
	 *                                           formula, unrounded, or null for none (see
	 *                                           Size_Formula::estimates()).
	 * @param float|null    $estimated_weight_kg Its weight estimated from its length, or null for none.
	 * @param string        $kept_or_released released, kept, or '' if it wasn't recorded.
	 * @param string        $title            Its title.
	 * @param string        $notes            Its public notes, as plain text.
	 * @param bool          $featured         Whether the angler features it.
	 * @param string        $privacy_level    How much the public sees of where it was made today: one of
	 *                                        Privacy_Rules::LEVELS.
	 * @param Cell|null     $cell             The cell its position falls in, at the site's cell size or
	 *                                        bigger, while it's Exact or Approximate; otherwise null.
	 * @param Position|null $position         Its exact position, only on its own page while it's Exact;
	 *                                        otherwise null.
	 * @param int[]         $media            Its photos, and on its own page its videos with web
	 *                                        versions, as attachment IDs, in the angler's order.
	 * @param int[]         $posters          Its videos' posters, as attachment IDs by video.
	 * @param int           $cover            Its cover, as an attachment ID: its first photo, or its
	 *                                        first video's poster once the video's web version is
	 *                                        ready; or 0 for none.
	 * @param \WP_Term|null $location         Its location, unless it's Hidden; otherwise null.
	 * @param int           $session          Its published fishing session's ID, unless it's Hidden;
	 *                                        otherwise 0.
	 * @param bool          $published        Whether it's published. One that isn't is seen only on
	 *                                        its own page, or in the editor's preview of a Catch list.
	 */
	public function __construct(
		public readonly int $id,
		public readonly ?\WP_Term $species,
		public readonly string $local_date,
		public readonly string $local_time,
		public readonly ?float $length_cm,
		public readonly ?float $weight_kg,
		public readonly ?float $estimated_length_cm,
		public readonly ?float $estimated_weight_kg,
		public readonly string $kept_or_released,
		public readonly string $title,
		public readonly string $notes,
		public readonly bool $featured,
		public readonly string $privacy_level,
		public readonly ?Cell $cell,
		public readonly ?Position $position,
		public readonly array $media,
		public readonly array $posters,
		public readonly int $cover,
		public readonly ?\WP_Term $location,
		public readonly int $session,
		public readonly bool $published,
	) {}
}
