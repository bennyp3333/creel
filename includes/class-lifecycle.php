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
	 * fresh install its starting settings, registers creel's addresses, makes the Gear page and the
	 * gear types the first time, and starts any upgrade the journal's data is missing.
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
		Settings::seed( Upgrades::code_version() );

		// WordPress activates a plugin after init has run, so creel's types aren't registered yet.
		if ( ! post_type_exists( Catches::POST_TYPE ) ) {
			Catches::register();
		}
		if ( ! post_type_exists( Sessions::POST_TYPE ) ) {
			Sessions::register();
		}
		if ( ! taxonomy_exists( Species::TAXONOMY ) ) {
			Species::register();
		}
		if ( ! taxonomy_exists( Locations::TAXONOMY ) ) {
			Locations::register();
		}
		if ( ! post_type_exists( Gear::POST_TYPE ) ) {
			Gear::register();
		}
		flush_rewrite_rules( false );

		// The gear types and the Gear page, made on the first activation only.
		Starting_Content::make();

		// A journal left by an older creel is upgraded, as on the first page load after an update.
		Upgrades::check();
	}
}
