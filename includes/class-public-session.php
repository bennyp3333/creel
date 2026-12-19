<?php
/**
 * Public_Session class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * What the public may see of one fishing session, as Public_View gives it to public pages. It never
 * holds the private note, it holds no location while its location is Hidden, and it lists only the
 * catches the public may see that don't hide where they were made.
 */
final class Public_Session {

	/**
	 * Holds what the public may see of a session.
	 *
	 * @param int           $id          The session's ID.
	 * @param string        $local_date  Its date where it was fished, as YYYY-MM-DD, or ''.
	 * @param string        $start_time  When it started by the clock there, as HH:MM or HH:MM:SS, or ''.
	 * @param string        $end_time    When it ended, as HH:MM or HH:MM:SS, or ''. An end before the
	 *                                   start is on the next day.
	 * @param string        $title       Its title.
	 * @param bool          $title_given Whether the angler gave the title, rather than it being made
	 *                                   from the location and date.
	 * @param string        $story       Its story, as the angler wrote it in the classic editor, or ''
	 *                                   while it has a password.
	 * @param \WP_Term|null $location    Its location, unless it's Hidden; otherwise null.
	 * @param int[]         $catches     Its published catches that aren't Hidden, in the order they
	 *                                   were caught.
	 * @param int           $cover       Its cover, as an attachment ID (see Public_View::session_cover()),
	 *                                   or 0 if it has none.
	 * @param bool          $published   Whether it's published. One that isn't is seen only on its
	 *                                   own page, or in the editor's preview of a Session list.
	 */
	public function __construct(
		public readonly int $id,
		public readonly string $local_date,
		public readonly string $start_time,
		public readonly string $end_time,
		public readonly string $title,
		public readonly bool $title_given,
		public readonly string $story,
		public readonly ?\WP_Term $location,
		public readonly array $catches,
		public readonly int $cover,
		public readonly bool $published,
	) {}
}
