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
 * Fishing sessions in the site's feeds. They join its main feed with its posts, each placed and
 * dated when it was first published (see First_Published), so a newsletter tool sending what's new
 * since its last email never skips one fished days before. Posts keep their dates. A back-filled
 * session, first published more than 30 days after it was fished, stays out. WordPress's own date
 * for a session stays when it was fished, so the site's lists sort by that. Catches stay out of
 * the feed: each has its session, or a page of its own.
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
	 * How many days after it was fished a session may be first published and still go out. One
	 * published later is back-filled.
	 */
	private const BACK_FILLED_AFTER_DAYS = 30;

	/**
	 * The query var that marks the main feed's query, once creel has added its records to it.
	 */
	private const MAIN_FEED_VAR = 'creel_main_feed';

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
		$query->set( self::MAIN_FEED_VAR, true );
	}

	/**
	 * Places the main feed's sessions by when each was first published, among its posts by their
	 * dates, the latest first, and leaves out those back-filled or never published. Hooked to
	 * posts_clauses.
	 *
	 * @param array<string, string> $clauses The query's clauses.
	 * @param \WP_Query             $query   The query.
	 * @return array<string, string> The clauses.
	 */
	public static function place_items( array $clauses, \WP_Query $query ): array {
		return $query->get( self::MAIN_FEED_VAR ) ? First_Published::place_in_query( $clauses, self::BACK_FILLED_AFTER_DAYS ) : $clauses;
	}

	/**
	 * Dates the main feed's sessions when each was first published, in every format: their items
	 * read the date of the loop's post. WordPress's own date for a session is when it was fished,
	 * and stays so: each item gets a copy of its post. Hooked to the_posts.
	 *
	 * @param \WP_Post[] $posts The posts the query found.
	 * @param \WP_Query  $query The query.
	 * @return \WP_Post[] The posts.
	 */
	public static function date_items( array $posts, \WP_Query $query ): array {
		if ( ! $query->get( self::MAIN_FEED_VAR ) ) {
			return $posts;
		}

		return array_map(
			static function ( \WP_Post $post ): \WP_Post {
				$first_published = Public_View::first_published( $post->ID );
				if ( ! $first_published ) {
					return $post;
				}
				$dated                = clone $post;
				$dated->post_date_gmt = $first_published->format( 'Y-m-d H:i:s' );
				$dated->post_date     = $first_published->setTimezone( wp_timezone() )->format( 'Y-m-d H:i:s' );

				return $dated;
			},
			$posts
		);
	}

	/**
	 * Leads a fishing session's story, in its item of a feed, with its cover linking to the session,
	 * unless the story shows that photo already, and follows it with how many catches the public
	 * sees in it, the first few of them, each linking to its page, and a link to the session. Hooked
	 * to the_content_feed.
	 *
	 * @param string $content The item's content: the story, as WordPress filters any post's.
	 * @return string The content.
	 */
	public static function session_item( string $content ): string {
		$session = self::session_in_loop();
		if ( ! $session ) {
			return $content;
		}

		if ( $session->cover && ! Public_View::story_shows_cover( $session ) ) {
			$content = '<p><a href="' . esc_url( (string) get_permalink( $session->id ) ) . '">' . wp_get_attachment_image( $session->cover, 'large' ) . '</a></p>' . $content;
		}

		$catches = Public_View::catches_of_session( $session->id, false, 0 );
		$count   = count( $catches );
		if ( ! $catches ) {
			$content .= '<p>' . esc_html__( 'No catches', 'creel' ) . '</p>';
		} else {
			$content .= '<p>' . esc_html( self::how_many_catches( $count ) ) . '</p>';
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
	 * Follows the start of a fishing session's story, in its item's summary in a feed, with how many
	 * catches the public sees in it and the first few of them, so the item reads well under Settings
	 * › Reading's Excerpt, where it's all a feed gives. Hooked to the_excerpt_rss.
	 *
	 * @param string $excerpt The item's summary: the start of the story, as WordPress trims any post's.
	 * @return string The summary, as text.
	 */
	public static function session_summary( string $excerpt ): string {
		$session = self::session_in_loop();
		if ( ! $session ) {
			return $excerpt;
		}

		$catches = Public_View::catches_of_session( $session->id, false, 0 );
		$count   = count( $catches );
		if ( ! $catches ) {
			$catches_line = __( 'No catches.', 'creel' );
		} else {
			$listed = array_map( static fn( Public_Catch $item ): string => $item->title, array_slice( $catches, 0, self::MAX_LISTED_CATCHES ) );
			if ( $count > self::MAX_LISTED_CATCHES ) {
				/* translators: %s: how many more catches a session has than its summary in a feed lists, such as 4. */
				$listed[] = sprintf( __( '%s more', 'creel' ), number_format_i18n( $count - self::MAX_LISTED_CATCHES ) );
			}
			$catches_line = sprintf(
				/* translators: 1: how many catches, such as "3 catches". 2: the first few of them, listed, such as "Walleye, Yellow Perch, and 1 more". */
				__( '%1$s: %2$s.', 'creel' ),
				self::how_many_catches( $count ),
				wp_sprintf( '%l', $listed )
			);
		}

		return trim( $excerpt . ' ' . esc_html( $catches_line ) );
	}

	/**
	 * How many catches a fishing session's item says the public sees in it.
	 *
	 * @param int $count How many.
	 * @return string Such as "3 catches", as text.
	 */
	private static function how_many_catches( int $count ): string {
		/* translators: %s: how many catches, such as 3. */
		return sprintf( _n( '%s catch', '%s catches', $count, 'creel' ), number_format_i18n( $count ) );
	}

	/**
	 * The fishing session that a feed's loop is at, as the public may see it in a list.
	 *
	 * @return Public_Session|null The session, or null if the loop's post isn't a published session.
	 */
	private static function session_in_loop(): ?Public_Session {
		return Sessions::POST_TYPE === get_post_type() ? Public_View::listed_session( (int) get_the_ID() ) : null;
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
