<?php
/**
 * Likes class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * The likes data layer: how many times visitors have liked each catch, fishing session and post.
 * Only the count is stored, with the record, never who liked it: each browser remembers what it
 * liked (see src/like.js), and the routes that change a count are public (see Like_Routes).
 */
final class Likes {

	/**
	 * The post types visitors like: catches, fishing sessions and WordPress's own posts.
	 */
	public const POST_TYPES = array( Catches::POST_TYPE, Sessions::POST_TYPE, Mentions::POST_TYPE );

	/**
	 * The meta key holding a record's like count.
	 */
	private const META_KEY = '_creel_likes';

	/**
	 * Registers the meta key holding like counts. Hooked to init.
	 */
	public static function register(): void {
		// Registered to declare it (ADR 0001), and kept out of REST meta: only this class reads and
		// writes it.
		foreach ( self::POST_TYPES as $post_type ) {
			register_post_meta(
				$post_type,
				self::META_KEY,
				array(
					'type'         => 'integer',
					'single'       => true,
					'default'      => 0,
					'show_in_rest' => false,
				)
			);
		}
	}

	/**
	 * How many times a record has been liked.
	 *
	 * @param int $record_id The catch's, session's or post's ID.
	 */
	public static function count( int $record_id ): int {
		return max( 0, (int) get_post_meta( $record_id, self::META_KEY, true ) );
	}

	/**
	 * Adds a like to a record.
	 *
	 * @param int $record_id The catch's, session's or post's ID.
	 * @return int The new count.
	 */
	public static function add( int $record_id ): int {
		return self::change( $record_id, 1 );
	}

	/**
	 * Takes a like from a record, never below none.
	 *
	 * @param int $record_id The catch's, session's or post's ID.
	 * @return int The new count.
	 */
	public static function remove( int $record_id ): int {
		return self::change( $record_id, -1 );
	}

	/**
	 * Changes a record's count in the database itself, so two visitors liking at once both count.
	 *
	 * @param int $record_id The record's ID.
	 * @param int $by        What to add: 1 or -1.
	 * @return int The new count.
	 */
	private static function change( int $record_id, int $by ): int {
		global $wpdb;

		if ( ! metadata_exists( 'post', $record_id, self::META_KEY ) ) {
			add_post_meta( $record_id, self::META_KEY, 0, true );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read, added to and written in one step; the cache is cleared next.
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->postmeta} SET meta_value = GREATEST( CAST( meta_value AS SIGNED ) + %d, 0 ) WHERE post_id = %d AND meta_key = %s",
				$by,
				$record_id,
				self::META_KEY
			)
		);
		wp_cache_delete( $record_id, 'post_meta' );

		return self::count( $record_id );
	}
}
