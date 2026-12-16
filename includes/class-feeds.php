<?php
/**
 * Feeds class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * Fishing sessions in the site's feeds. They join its main feed with its posts, at the dates they
 * were fished (see Sessions::derive_post_fields()), so sessions added for days long past don't
 * flood it. Catches stay out of it: each has its session, or a page of its own.
 *
 * A session's item carries its story, a short list of the catches the public sees and a link to
 * the session, in every feed it's in, and its story's videos show as their posters.
 */
final class Feeds {

	/**
	 * How many catches a session's item lists at most.
	 */
	private const MAX_LISTED_CATCHES = 5;

	/**
	 * Adds fishing sessions to the site's main feed, the one of its posts (/feed/), in each of its
	 * formats. Feeds of anything else, such as a category's, a search's or the comments', are left
	 * as they are. Hooked to pre_get_posts.
	 *
	 * @param \WP_Query $query The query, about to run.
	 */
	public static function add_sessions_to_main_feed( \WP_Query $query ): void {
		if ( ! $query->is_main_query() || ! $query->is_feed() || $query->is_comment_feed() || $query->is_archive() || $query->is_search() || $query->is_singular() || '' !== $query->get( 'post_type' ) ) {
			return;
		}

		$query->set( 'post_type', array( 'post', Sessions::POST_TYPE ) );
	}

	/**
	 * Follows a fishing session's story, in its item of a feed, with how many catches the public
	 * sees in it, the first few of them, each linking to its page, and a link to the session. Hooked
	 * to the_content_feed.
	 *
	 * @param string $content The item's content: the story, as WordPress filters any post's.
	 * @return string The content.
	 */
	public static function session_item( string $content ): string {
		$session = Sessions::POST_TYPE === get_post_type() ? Public_View::listed_session( (int) get_the_ID() ) : null;
		if ( ! $session ) {
			return $content;
		}

		$catches = Public_View::catches_of_session( $session->id, false, 0 );
		$count   = count( $catches );
		if ( ! $catches ) {
			$content .= '<p>' . esc_html__( 'No catches', 'creel' ) . '</p>';
		} else {
			/* translators: %s: how many catches, such as 3. */
			$content .= '<p>' . esc_html( sprintf( _n( '%s catch', '%s catches', $count, 'creel' ), number_format_i18n( $count ) ) ) . '</p>';
			$content .= '<ul>';
			foreach ( array_slice( $catches, 0, self::MAX_LISTED_CATCHES ) as $item ) {
				$content .= '<li><a href="' . esc_url( (string) get_permalink( $item->id ) ) . '">' . esc_html( $item->title ) . '</a></li>';
			}
			if ( $count > self::MAX_LISTED_CATCHES ) {
				/* translators: %s: how many more catches a session has than its feed item lists, such as 4. */
				$content .= '<li>' . esc_html( sprintf( __( 'and %s more', 'creel' ), number_format_i18n( $count - self::MAX_LISTED_CATCHES ) ) ) . '</li>';
			}
			$content .= '</ul>';
		}

		return $content . '<p><a href="' . esc_url( (string) get_permalink( $session->id ) ) . '">' . esc_html__( 'See the session →', 'creel' ) . '</a></p>';
	}

	/**
	 * Shows a video placed in a fishing session's story, in the session's item of a feed, as its
	 * poster linking to the session, where it plays: feed readers play no video. One with no poster
	 * creel made is a link alone, and one that's held back (see Web_Versions::hide_in_shortcode())
	 * stays out. Other posts' videos are left as WordPress gives them. Hooked to wp_video_shortcode,
	 * after Web_Versions.
	 *
	 * @param string               $html The player's HTML, or '' if it's held back.
	 * @param array<string, mixed> $atts The shortcode's attributes, its videos' addresses among them.
	 * @return string The HTML.
	 */
	public static function video_as_poster( string $html, array $atts ): string {
		if ( '' === $html || ! is_feed() || Sessions::POST_TYPE !== get_post_type() ) {
			return $html;
		}

		$watch     = __( 'Watch the video', 'creel' );
		$poster_id = Videos::poster_of( Videos::in_shortcode( $atts )[0] ?? 0 );
		$poster    = $poster_id ? wp_get_attachment_image( $poster_id, 'large', false, array( 'alt' => $watch ) ) : esc_html( $watch . ' →' );

		return '<p><a href="' . esc_url( (string) get_permalink() ) . '">' . $poster . '</a></p>';
	}
}
