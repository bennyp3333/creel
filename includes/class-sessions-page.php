<?php
/**
 * Sessions_Page class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * The Sessions page: a Session list of the latest sessions with Load more, as creel's layout for
 * /sessions/ has it. Load more is a real link to the same address with one more page of sessions
 * (pages=2, then 3…), as the Catches page's is, so it works without JavaScript; with it,
 * src/catch-filters.js fetches that address and swaps the list in. Here are how many pages the
 * address asks for, and the address Load more links to.
 */
final class Sessions_Page {

	/**
	 * How many pages of sessions the address of the page being drawn asks for, as the Catches
	 * page's Load more counts them (see Catch_Filters).
	 *
	 * @return int The pages, from 1, or 1 in an editor's preview.
	 */
	public static function pages_of_request(): int {
		return Catches_Page::filters_of_request()->pages;
	}

	/**
	 * The address Load more links to on the page being drawn: the page's own, or else the Sessions
	 * page's, asking for one more page of sessions.
	 *
	 * @param int $pages How many pages of sessions it shows, from 2.
	 */
	public static function more_address( int $pages ): string {
		$base = is_singular() ? (string) get_permalink( get_queried_object_id() ) : self::address();

		return $base . ( str_contains( $base, '?' ) ? '&' : '?' ) . 'pages=' . $pages;
	}

	/**
	 * The Sessions page's own address.
	 */
	public static function address(): string {
		return (string) get_post_type_archive_link( Sessions::POST_TYPE );
	}
}
