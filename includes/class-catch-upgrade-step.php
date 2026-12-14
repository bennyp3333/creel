<?php
/**
 * Catch_Upgrade_Step class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * An upgrade step that goes through every catch, whatever its status (drafts and the Trash
 * included). A step extends it and says only how to upgrade one catch.
 */
abstract class Catch_Upgrade_Step implements Upgrade_Step {

	/**
	 * How many catches there are.
	 */
	public function count(): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Counted once as the step starts, and every status counts.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s", Catches::POST_TYPE ) );
	}

	/**
	 * The next catches, by ID.
	 *
	 * @param int $after The last catch upgraded, or 0 to start.
	 * @param int $limit The most to give.
	 * @return int[]
	 */
	public function records_after( int $after, int $limit ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Each batch asks for the catches after the last one done, which WP_Query can't.
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND ID > %d ORDER BY ID LIMIT %d", Catches::POST_TYPE, $after, $limit ) );

		return array_map( 'intval', $ids );
	}

	/**
	 * How far the step has got, such as "120 of 312 catches".
	 *
	 * @param int $done  How many catches are done.
	 * @param int $total How many there are.
	 */
	public function progress( int $done, int $total ): string {
		return sprintf(
			/* translators: 1: how many catches are done, 2: how many there are. */
			_n( '%1$s of %2$s catch', '%1$s of %2$s catches', $total, 'creel' ),
			number_format_i18n( $done ),
			number_format_i18n( $total )
		);
	}

	/**
	 * A catch as the failure notice names it, such as the catch "Walleye · 20 in" (ID 42).
	 *
	 * @param int $record The catch's ID.
	 */
	public function record_name( int $record ): string {
		$title = (string) get_post_field( 'post_title', $record, 'raw' );
		if ( '' === $title ) {
			/* translators: %d: a catch's ID. */
			return sprintf( __( 'the catch with ID %d', 'creel' ), $record );
		}

		/* translators: 1: a catch's title, 2: its ID. */
		return sprintf( __( 'the catch “%1$s” (ID %2$d)', 'creel' ), $title, $record );
	}
}
