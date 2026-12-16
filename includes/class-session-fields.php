<?php
/**
 * Session_Fields class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * What creel has stored about one fishing session, as Sessions::get() reads it for its editors.
 * Its private note is read on its own (Sessions::private_note()), and public pages read sessions
 * only through Public_View.
 */
final class Session_Fields {

	/**
	 * Holds a session's stored fields.
	 *
	 * @param string        $local_date       The date the session started, by the clock where the angler
	 *                                        fished, as YYYY-MM-DD, or '' if it isn't known yet.
	 * @param string        $start_time       When it started by that clock, as HH:MM, or '' if it isn't known.
	 * @param string        $end_time         When it ended by that clock, as HH:MM, or '' if it isn't known.
	 *                                        An end before the start fell on the next day.
	 * @param string        $utc_offset       That clock's offset from UTC as the session started, such as
	 *                                        -05:00, or '' for a session with no date. It's the offset given
	 *                                        for the session, or else its time zone's on that date.
	 * @param bool          $utc_offset_given Whether the offset was given for the session, rather than taken
	 *                                        from its time zone.
	 * @param string        $time_zone        The time zone the offset comes from when none is given: the
	 *                                        site's when the session was first dated.
	 * @param string        $title            The session's title.
	 * @param bool          $title_given      Whether the title was given for the session, rather than made
	 *                                        from its location and date.
	 * @param string        $story            The session's story, as the classic editor keeps it.
	 * @param \WP_Term|null $location         The session's location, or null if it has none.
	 * @param int[]         $catches          The session's catches, except those in the Trash, in the order
	 *                                        they were caught.
	 * @param int[]         $media            The session's own files, as attachment IDs, in the order
	 *                                        they arrived.
	 * @param int           $cover            The photo the angler picked as its cover, as an attachment
	 *                                        ID, or 0 to fall back (see Public_View::session_cover()).
	 */
	public function __construct(
		public readonly string $local_date,
		public readonly string $start_time,
		public readonly string $end_time,
		public readonly string $utc_offset,
		public readonly bool $utc_offset_given,
		public readonly string $time_zone,
		public readonly string $title,
		public readonly bool $title_given,
		public readonly string $story,
		public readonly ?\WP_Term $location,
		public readonly array $catches,
		public readonly array $media,
		public readonly int $cover,
	) {}
}
