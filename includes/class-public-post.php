<?php
/**
 * Public_Post class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * What the public sees of a post that mentions a catch or fishing session, as
 * Public_View::posts_mentioning() gives it.
 */
final class Public_Post {

	/**
	 * Holds what the public sees of a post.
	 *
	 * @param int    $id         The post's ID.
	 * @param string $title      Its title, as WordPress shows it.
	 * @param string $local_date Its date in the site's time zone, as YYYY-MM-DD.
	 */
	public function __construct(
		public readonly int $id,
		public readonly string $title,
		public readonly string $local_date,
	) {}
}
