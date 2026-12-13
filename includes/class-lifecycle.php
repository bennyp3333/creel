<?php
/**
 * Lifecycle class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * What creel does when it's activated.
 */
final class Lifecycle {

	/**
	 * Runs when creel is activated. Refuses multisite's network activation, because creel is
	 * one journal per site. Otherwise gives Administrators and Editors creel's permissions, gives a
	 * fresh install its starting settings and registers creel's addresses.
	 *
	 * @param bool $network_wide Whether creel is being activated for a whole multisite network.
	 */
	public static function activate( bool $network_wide = false ): void {
		if ( $network_wide ) {
			wp_die(
				esc_html__( 'creel is one journal per site, so it cannot be activated for a whole network. Activate it on a single site instead.', 'creel' ),
				esc_html__( 'creel cannot be network activated', 'creel' ),
				array( 'back_link' => true )
			);
		}

		Permissions::grant();
		Settings::seed();

		// WordPress activates a plugin after init has run, so creel's types aren't registered yet.
		if ( ! post_type_exists( Catches::POST_TYPE ) ) {
			Catches::register();
		}
		flush_rewrite_rules( false );
	}
}
