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
 * Fishing sessions and lone catches in the site's feeds. They join its main feed with its posts,
 * each placed and dated when it was first published (see First_Published), so a newsletter tool
 * sending what's new since its last email never skips one fished days before. Posts keep their
 * dates. A back-filled session or catch, first published more than 30 days after it was fished,
 * stays out. WordPress's own date for them stays when they were fished, so the site's lists sort by
 * that. A catch in a session goes out only inside its session's item, so one whose session is
 * still a draft waits for it.
 *
 * A session's item carries its story, a short list of the catches the public sees and a link to
 * the session, in every feed it's in, and its story's videos show as their posters. A lone catch's
 * item, in the main feed, carries its cover, a line of its facts, its notes and a link to it.
 * Neither holds conditions or shop links.
 */
final class Feeds {

	/**
	 * How many catches a session's item lists at most.
	 */
	private const MAX_LISTED_CATCHES = 5;

	/**
	 * How many days after it was fished a session or catch may be first published and still go out.
	 * One published later is back-filled.
	 */
	private const BACK_FILLED_AFTER_DAYS = 30;

	/**
	 * The query var that marks the main feed's query, once creel has added its records to it.
	 */
	private const MAIN_FEED_VAR = 'creel_main_feed';

	/**
	 * Adds fishing sessions and catches to the site's main feed, the one of its posts (/feed/), in
	 * each of its formats. Feeds of anything else, such as a category's, a search's or the
	 * comments', are left as they are. Hooked to pre_get_posts.
	 *
	 * @param \WP_Query $query The query, about to run.
	 */
	public static function add_records_to_main_feed( \WP_Query $query ): void {
		if ( ! $query->is_main_query() || ! $query->is_feed() || $query->is_comment_feed() || $query->is_archive() || $query->is_search() || $query->is_singular() || '' !== $query->get( 'post_type' ) ) {
			return;
		}

		$query->set( 'post_type', array( 'post', Sessions::POST_TYPE, Catches::POST_TYPE ) );
		$query->set( self::MAIN_FEED_VAR, true );
	}

	/**
	 * Places the main feed's sessions and catches by when each was first published, among its posts
	 * by their dates, the latest first, and leaves out those back-filled or never published, and
	 * catches in a session. Hooked to posts_clauses.
	 *
	 * @param array<string, string> $clauses The query's clauses.
	 * @param \WP_Query             $query   The query.
	 * @return array<string, string> The clauses.
	 */
	public static function place_items( array $clauses, \WP_Query $query ): array {
		return $query->get( self::MAIN_FEED_VAR ) ? Catches::leave_out_session_catches( First_Published::place_in_query( $clauses, self::BACK_FILLED_AFTER_DAYS ) ) : $clauses;
	}

	/**
	 * Dates the main feed's sessions and catches when each was first published, in every format:
	 * their items read the date of the loop's post. WordPress's own date for them is when they were
	 * fished, and stays so: each item gets a copy of its post. Hooked to the_posts.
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
			$content = self::cover_linking_to( $session->id, $session->cover ) . $content;
		}

		$catches = Public_View::catches_of_session( $session->id, 'oldest', 0 );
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

		return $content . self::link_to( $session->id, __( 'See the session →', 'creel' ) );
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

		$catches = Public_View::catches_of_session( $session->id, 'oldest', 0 );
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
	 * Leads a lone catch's notes, in its item of the main feed, with its cover linking to the catch
	 * and a line of its facts, and follows them with a link to the catch. Its other photos stay on
	 * its page. Hooked to the_content_feed.
	 *
	 * @param string $content The item's content: the notes, as WordPress filters a catch's.
	 * @return string The content.
	 */
	public static function lone_catch_item( string $content ): string {
		$item = self::lone_catch_in_loop();
		if ( ! $item ) {
			return $content;
		}

		$lead  = $item->cover ? self::cover_linking_to( $item->id, $item->cover ) : '';
		$facts = self::catch_facts( $item );
		if ( '' !== $facts ) {
			$lead .= '<p>' . esc_html( $facts ) . '</p>';
		}

		return $lead . $content . self::link_to( $item->id, __( 'See the catch →', 'creel' ) );
	}

	/**
	 * Leads the start of a lone catch's notes, in its item's summary in the main feed, with the line
	 * of its facts, so the item reads well under Settings › Reading's Excerpt, where it's all a feed
	 * gives. Hooked to the_excerpt_rss.
	 *
	 * @param string $excerpt The item's summary: the start of the notes, as WordPress trims any post's.
	 * @return string The summary, as text.
	 */
	public static function lone_catch_summary( string $excerpt ): string {
		$item = self::lone_catch_in_loop();
		if ( ! $item ) {
			return $excerpt;
		}

		$facts = self::catch_facts( $item );
		if ( '' === $facts ) {
			return $excerpt;
		}

		/* translators: %s: a catch's facts on one line, such as "Walleye · 24 in · Released · June 14, 2026", ended as a sentence. */
		return trim( esc_html( sprintf( __( '%s.', 'creel' ), $facts ) ) . ' ' . $excerpt );
	}

	/**
	 * A lone catch's facts, on the one line its item gives them: its species, size, whether it was
	 * kept or released, its bait, where it was made as far as the public sees (no place while it's
	 * Hidden), and when it was caught. Never its conditions, and its bait with no shop link.
	 *
	 * @param Public_Catch $item The catch, as the public sees it in a list.
	 * @return string The line, as text, or '' if it has none of them.
	 */
	private static function catch_facts( Public_Catch $item ): string {
		$units = Settings::units();
		$facts = array(
			$item->species?->name,
			null !== $item->length_cm ? Units::length( $item->length_cm, $units ) : null,
			null !== $item->weight_kg ? Units::weight( $item->weight_kg, $units ) : null,
			Catches::kept_or_released_choices()[ $item->kept_or_released ] ?? null,
			Public_View::gear_used( $item->id )?->bait?->name,
			$item->location?->name,
			'' !== $item->local_date ? Local_Time::caught_label( $item->local_date, $item->local_time ) : null,
		);

		return implode( ' · ', array_filter( $facts, static fn( ?string $fact ): bool => null !== $fact && '' !== $fact ) );
	}

	/**
	 * The lone catch that the main feed's loop is at, as the public may see it in a list. Feeds
	 * WordPress gives of catches, such as a species', are left as they are.
	 *
	 * @return Public_Catch|null The catch, or null if the loop's post isn't a published catch in the
	 *                           main feed, which finds only lone catches.
	 */
	private static function lone_catch_in_loop(): ?Public_Catch {
		return Catches::POST_TYPE === get_post_type() && get_query_var( self::MAIN_FEED_VAR ) ? Public_View::listed_catch( (int) get_the_ID() ) : null;
	}

	/**
	 * A session's or catch's cover, leading its item, as a paragraph linking to its page.
	 *
	 * @param int $record_id The session's or catch's ID.
	 * @param int $cover     The cover's attachment ID.
	 * @return string The paragraph, as HTML.
	 */
	private static function cover_linking_to( int $record_id, int $cover ): string {
		return '<p><a href="' . esc_url( (string) get_permalink( $record_id ) ) . '">' . wp_get_attachment_image( $cover, 'large' ) . '</a></p>';
	}

	/**
	 * A paragraph of one link to a session's or catch's page, which ends its item.
	 *
	 * @param int    $record_id The session's or catch's ID.
	 * @param string $text      The link's text, such as "See the catch →".
	 * @return string The paragraph, as HTML.
	 */
	private static function link_to( int $record_id, string $text ): string {
		return '<p><a href="' . esc_url( (string) get_permalink( $record_id ) ) . '">' . esc_html( $text ) . '</a></p>';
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
