<?php
/**
 * Record_Visibility_Upgrade_Step class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * Data version 2: makes each catch or session an older creel let WordPress save with a password
 * or as Private a draft with no password, as creel keeps them now (Record_Visibility). One in the
 * Trash stays there, with no password.
 */
final class Record_Visibility_Upgrade_Step implements Upgrade_Step {

	/**
	 * How many catches and sessions have a password or are Private.
	 */
	public function count(): int {
		return Record_Visibility::count_locked();
	}

	/**
	 * The next of them, by ID.
	 *
	 * @param int $after The last record upgraded, or 0 to start.
	 * @param int $limit The most to give.
	 * @return int[]
	 */
	public function records_after( int $after, int $limit ): array {
		return Record_Visibility::locked_after( $after, $limit );
	}

	/**
	 * Makes one a draft with no password.
	 *
	 * @param int $record The record's ID.
	 */
	public function upgrade( int $record ): void {
		Record_Visibility::make_draft( $record );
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
