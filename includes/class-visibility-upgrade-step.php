<?php
/**
 * Visibility_Upgrade_Step class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * Data version 2: makes each catch or session that an older creel let WordPress save with a
 * password or as Private a draft with no password, as creel now keeps them (Visibility). One in
 * the Trash stays there, with no password.
 */
final class Visibility_Upgrade_Step implements Upgrade_Step {

	/**
	 * How many records have a password or are Private.
	 */
	public function count(): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Counted once as the step starts, and every status counts.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type IN (%s, %s) AND ( post_password <> '' OR post_status = 'private' )", Catches::POST_TYPE, Sessions::POST_TYPE ) );
	}

	/**
	 * The next records that have a password or are Private, by ID.
	 *
	 * @param int $after The last record upgraded, or 0 to start.
	 * @param int $limit The most to give.
	 * @return int[]
	 */
	public function records_after( int $after, int $limit ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Each batch asks for the records after the last one done, which WP_Query can't.
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type IN (%s, %s) AND ( post_password <> '' OR post_status = 'private' ) AND ID > %d ORDER BY ID LIMIT %d", Catches::POST_TYPE, Sessions::POST_TYPE, $after, $limit ) );

		return array_map( 'intval', $ids );
	}

	/**
	 * Saves a record again, which keeps it a draft with no password (Visibility::keep_a_draft()).
	 *
	 * @param int $record The record's ID.
	 * @throws \RuntimeException When WordPress can't save it.
	 */
	public function upgrade( int $record ): void {
		$saved = wp_update_post( array( 'ID' => $record ), true );
		if ( is_wp_error( $saved ) ) {
			throw new \RuntimeException( esc_html( $saved->get_error_message() ) );
		}
	}

	/**
	 * How far the step has got, such as "1 of 3 catches and sessions".
	 *
	 * @param int $done  How many records are done.
	 * @param int $total How many there are.
	 */
	public function progress( int $done, int $total ): string {
		return sprintf(
			/* translators: 1: how many catches and fishing sessions are done, 2: how many there are. */
			_n( '%1$s of %2$s catch or session', '%1$s of %2$s catches and sessions', $total, 'creel' ),
			number_format_i18n( $done ),
			number_format_i18n( $total )
		);
	}

	/**
	 * A record as the failure notice names it, such as the session "Mill Pond · June 14" (ID 42).
	 *
	 * @param int $record The record's ID.
	 */
	public function record_name( int $record ): string {
		$title = (string) get_post_field( 'post_title', $record, 'raw' );
		if ( Catches::POST_TYPE === get_post_type( $record ) ) {
			/* translators: 1: a catch's title, 2: its ID. */
			return sprintf( __( 'the catch “%1$s” (ID %2$d)', 'creel' ), $title, $record );
		}

		/* translators: 1: a fishing session's title, 2: its ID. */
		return sprintf( __( 'the session “%1$s” (ID %2$d)', 'creel' ), $title, $record );
	}
}
