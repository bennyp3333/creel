<?php
/**
 * Lock class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * A lock that lets one request at a time do some work, such as upgrading the journal or making a
 * video's web version, as WordPress's own upgrader does: adding the lock's row to the options table
 * fails while another request holds it. A lock older than its expiry was left by a request that
 * died, and is taken over.
 */
final class Lock {

	/**
	 * Takes a lock.
	 *
	 * @param string $name    The lock's option name.
	 * @param int    $expires How long a lock is kept before it's taken as left by a request that
	 *                        died, in seconds.
	 * @return bool Whether this request holds the lock.
	 */
	public static function take( string $name, int $expires ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Adding the row is the lock, so it can't go through the options cache.
		if ( $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} ( option_name, option_value, autoload ) VALUES ( %s, %s, 'off' )", $name, (string) time() ) ) ) {
			return true;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The lock is read where it was written.
		$since = (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
		if ( $since > time() - $expires ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Taken over only if it's still the old lock.
		return (bool) $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", (string) time(), $name, (string) $since ) );
	}

	/**
	 * Lets go of a lock.
	 *
	 * @param string $name The lock's option name.
	 */
	public static function release( string $name ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The lock never goes through the options cache.
		$wpdb->delete( $wpdb->options, array( 'option_name' => $name ) );
	}
}
