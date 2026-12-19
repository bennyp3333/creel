<?php
/**
 * First_Published class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * When each catch and fishing session was first published: the moment it takes its place in the
 * feed (see Feeds). WordPress's own date for a record is when it was fished, so the site's lists
 * sort by that.
 *
 * The moment is set once, however the record is first published, and never changes or goes after:
 * unpublishing and publishing again keeps it, so nothing goes out twice. A moved journal carries it,
 * as WordPress's export holds a record's meta and the import writes it back.
 */
final class First_Published {

	/**
	 * The post types whose first publishing is kept.
	 */
	public const POST_TYPES = array( Catches::POST_TYPE, Sessions::POST_TYPE );

	/**
	 * The meta key of a record's first-published moment, in UTC as MySQL writes a date
	 * (YYYY-MM-DD HH:MM:SS), as WordPress keeps a post's post_date_gmt.
	 */
	private const KEY = '_creel_first_published';

	/**
	 * Registers the moment's meta, to declare it (ADR 0001), kept out of REST meta: only this class
	 * reads and writes it. Hooked to init.
	 */
	public static function register(): void {
		foreach ( self::POST_TYPES as $post_type ) {
			register_post_meta(
				$post_type,
				self::KEY,
				array(
					'type'         => 'string',
					'single'       => true,
					'show_in_rest' => false,
				)
			);
		}
	}

	/**
	 * Notes the moment a catch or session is first published, however it is: its editor, a list's
	 * Publish, Quick Edit, REST or WP-CLI. One published before keeps the moment it has. An import
	 * writes the moment the file holds, so it notes none. Hooked to transition_post_status.
	 *
	 * @param string   $new_status The post's status now.
	 * @param string   $old_status Its status before.
	 * @param \WP_Post $post       The post.
	 */
	public static function note( string $new_status, string $old_status, \WP_Post $post ): void {
		if ( 'publish' !== $new_status || 'publish' === $old_status || ! in_array( $post->post_type, self::POST_TYPES, true ) || Journal_Import::is_underway() ) {
			return;
		}

		add_post_meta( $post->ID, self::KEY, gmdate( 'Y-m-d H:i:s' ), true );
	}

	/**
	 * Places the catches and sessions a query of posts finds by when each was first published,
	 * among its other posts by their dates, the latest first. A catch or session never published, or
	 * first published more than so many days after its own date (when it was fished), is left out.
	 *
	 * @param array<string, string> $clauses The query's clauses, as posts_clauses gives them.
	 * @param int                   $days    How many days after it was fished a record may be first
	 *                                       published and still be found.
	 * @return array<string, string> The clauses.
	 */
	public static function place_in_query( array $clauses, int $days ): array {
		global $wpdb;

		$clauses['join'] .= $wpdb->prepare( " LEFT JOIN {$wpdb->postmeta} AS creel_first_published ON ( creel_first_published.post_id = {$wpdb->posts}.ID AND creel_first_published.meta_key = %s )", self::KEY );
		// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- A placeholder for each post type, as many as there are, and the days.
		$clauses['where'] .= $wpdb->prepare(
			" AND ( {$wpdb->posts}.post_type NOT IN (" . implode( ',', array_fill( 0, count( self::POST_TYPES ), '%s' ) ) . ") OR creel_first_published.meta_value <= DATE_ADD( {$wpdb->posts}.post_date_gmt, INTERVAL %d DAY ) )",
			array( ...self::POST_TYPES, $days )
		);
		// Both are UTC dates as MySQL writes them, so they sort as text.
		$clauses['orderby'] = "COALESCE( creel_first_published.meta_value, {$wpdb->posts}.post_date_gmt ) DESC, {$wpdb->posts}.ID DESC";

		return $clauses;
	}

	/**
	 * When a catch or session was first published.
	 *
	 * @param int $record_id The record's ID.
	 * @return \DateTimeImmutable|null The moment, in UTC, or null if it has never been published or
	 *                                 isn't a catch or session.
	 */
	public static function of( int $record_id ): ?\DateTimeImmutable {
		// get_post_type( 0 ) would read the global post.
		if ( ! $record_id || ! in_array( get_post_type( $record_id ), self::POST_TYPES, true ) ) {
			return null;
		}
		$moment = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', (string) get_post_meta( $record_id, self::KEY, true ), new \DateTimeZone( 'UTC' ) );

		return $moment ? $moment : null;
	}
}
