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
 * What creel has stored about one catch, as Catches::get() reads it.
 */
final class Catch_Fields {

	/**
	 * The catch's species, or null if it has none yet.
	 *
	 * @var \WP_Term|null
	 */
	public readonly ?\WP_Term $species;

	/**
	 * The date where the fish was caught, as YYYY-MM-DD, or '' if it isn't known yet.
	 *
	 * @var string
	 */
	public readonly string $local_date;

	/**
	 * The time of day by the clock where the fish was caught, as HH:MM or HH:MM:SS, or '' if it isn't known.
	 *
	 * @var string
	 */
	public readonly string $local_time;

	/**
	 * That clock's offset from UTC when the fish was caught, such as -05:00, or '' for a catch with no date.
	 * It's the offset given for the catch, or else its time zone's offset on that date.
	 *
	 * @var string
	 */
	public readonly string $utc_offset;

	/**
	 * Whether the offset was given for the catch, rather than taken from its time zone.
	 *
	 * @var bool
	 */
	public readonly bool $utc_offset_given;

	/**
	 * The time zone a catch's offset comes from when none is given: the site's time zone when the
	 * catch was first dated, such as America/Chicago, kept if the site's time zone changes later.
	 *
	 * @var string
	 */
	public readonly string $time_zone;

	/**
	 * Holds a catch's stored fields.
	 *
	 * @param \WP_Term|null $species          The catch's species, or null.
	 * @param string        $local_date       The date where it was caught, or ''.
	 * @param string        $local_time       The time of day where it was caught, or ''.
	 * @param string        $utc_offset       The offset from UTC when it was caught, or ''.
	 * @param bool          $utc_offset_given Whether the offset was given for the catch.
	 * @param string        $time_zone        The time zone its offset comes from when none is given.
	 */
	public function __construct( ?\WP_Term $species, string $local_date, string $local_time, string $utc_offset, bool $utc_offset_given, string $time_zone ) {
		$this->species          = $species;
		$this->local_date       = $local_date;
		$this->local_time       = $local_time;
		$this->utc_offset       = $utc_offset;
		$this->utc_offset_given = $utc_offset_given;
		$this->time_zone        = $time_zone;
	}
}
