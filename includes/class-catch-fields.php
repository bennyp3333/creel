<?php
/**
 * Catch_Fields class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * What creel has stored about one catch, as Catches::get() reads it for its editors. Its position
 * and private note are read on their own (Catches::position() and Catches::private_note()), and
 * public pages read catches only through Public_View.
 */
final class Catch_Fields {

	/**
	 * Holds a catch's stored fields.
	 *
	 * @param \WP_Term|null $species          The catch's species, or null if it has none yet.
	 * @param string        $local_date       The date where the fish was caught, as YYYY-MM-DD, or '' if it
	 *                                        isn't known yet.
	 * @param string        $local_time       The time of day by the clock where the fish was caught, as HH:MM
	 *                                        or HH:MM:SS, or '' if it isn't known.
	 * @param string        $utc_offset       That clock's offset from UTC when the fish was caught, such as
	 *                                        -05:00, or '' for a catch with no date. It's the offset given for
	 *                                        the catch, or else its time zone's offset on that date.
	 * @param bool          $utc_offset_given Whether the offset was given for the catch, rather than taken
	 *                                        from its time zone.
	 * @param string        $time_zone        The time zone a catch's offset comes from when none is given: the
	 *                                        site's time zone when the catch was first dated, such as
	 *                                        America/Chicago, kept if the site's time zone changes later.
	 * @param float|null    $length_cm        The fish's length in centimetres, or null if it wasn't measured.
	 * @param float|null    $weight_kg        The fish's weight in kilograms, or null if it wasn't weighed.
	 * @param string        $kept_or_released Whether the fish was released or kept, as a key of
	 *                                        Catches::kept_or_released_choices(), or '' if it wasn't recorded.
	 * @param string        $title            The catch's title.
	 * @param bool          $title_given      Whether the title was given for the catch, rather than made
	 *                                        from its species and size.
	 * @param string        $notes            The catch's public notes, as plain text.
	 * @param bool          $featured         Whether the angler features the catch, such as on their home page.
	 * @param bool          $hand_picked      Whether the angler picked the catch by hand as its species'
	 *                                        personal best, which counts once it's published.
	 * @param string        $privacy_level    The catch's own privacy level, one of Catches::OWN_PRIVACY_LEVELS,
	 *                                        or '' if it goes by its location's or the site's default.
	 * @param int[]         $media            The catch's photos and videos, as attachment IDs, in the
	 *                                        angler's order. Record_Files::cover() gives its cover.
	 * @param \WP_Term|null $location         The catch's location, or null if it has none.
	 * @param int           $session          The fishing session the catch belongs to, by its ID, or 0
	 *                                        for none.
	 * @param Catch_Gear    $gear             The gear the fish was caught with.
	 */
	public function __construct(
		public readonly ?\WP_Term $species,
		public readonly string $local_date,
		public readonly string $local_time,
		public readonly string $utc_offset,
		public readonly bool $utc_offset_given,
		public readonly string $time_zone,
		public readonly ?float $length_cm,
		public readonly ?float $weight_kg,
		public readonly string $kept_or_released,
		public readonly string $title,
		public readonly bool $title_given,
		public readonly string $notes,
		public readonly bool $featured,
		public readonly bool $hand_picked,
		public readonly string $privacy_level,
		public readonly array $media,
		public readonly ?\WP_Term $location,
		public readonly int $session,
		public readonly Catch_Gear $gear,
	) {}
}
