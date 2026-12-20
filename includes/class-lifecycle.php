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
 * What creel does when it's activated, and on the first request after it's updated.
 */
final class Lifecycle {

	/**
	 * The option that records the release of creel whose addresses WordPress last built.
	 */
	public const RELEASE_OPTION = 'creel_release';

	/**
	 * creel's post types: catches, fishing sessions and gear.
	 */
	public const POST_TYPES = array( Catches::POST_TYPE, Sessions::POST_TYPE, Gear::POST_TYPE );

	/**
	 * creel's taxonomies: species, locations, and bait and tackle types.
	 */
	public const TAXONOMIES = array( Species::TAXONOMY, Locations::TAXONOMY, Gear::BAIT_TYPE, Gear::TACKLE_TYPE );

	/**
	 * creel's background jobs: the hooks it schedules on WP-Cron.
	 */
	private const JOBS = array( Upgrades::JOB, Web_Versions::JOB, Uploads::CLEAN_UP, Catches::REMAKE_CELLS, Conditions_Queue::JOB );

	/**
	 * Runs when creel is activated. Refuses multisite's network activation, because creel is
	 * one journal per site. Otherwise gives Administrators and Editors creel's permissions, gives a
	 * fresh install its starting settings and the newest data version, registers creel's addresses,
	 * makes the gear types and whichever of the Catches, Sessions, Map, Gear and Stats pages it hasn't made
	 * before, and starts any upgrade the journal's data is missing.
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
		$fresh = Settings::seed();
		if ( $fresh ) {
			Upgrades::mark_fresh_journal();
		}

		// WordPress activates a plugin after init has run, so creel's types aren't registered yet.
		self::register_types();
		self::rebuild_addresses();

		// The gear types and the pages, each made once only.
		Starting_Content::make();

		// A journal left by an older creel is upgraded, as on the first page load after an update,
		// and an upgrade underway when creel was deactivated carries on.
		Upgrades::check();
		self::resume_jobs();
	}

	/**
	 * Runs when creel is deactivated. Hides the journal and keeps all of it: the site's addresses
	 * are rebuilt without creel's, so its pages are "Page not found", and its background jobs stop
	 * until it's activated again.
	 */
	public static function deactivate(): void {
		// WordPress builds the addresses again on the next request, which loads without creel. Not
		// now: a build earlier in this request leaves creel's in WordPress's rules until it ends.
		delete_option( 'rewrite_rules' );
		// And creel's types leave this request, so a build later in it, such as another plugin's
		// on being deactivated with creel, makes none of their addresses.
		foreach ( self::POST_TYPES as $post_type ) {
			unregister_post_type( $post_type );
		}
		foreach ( self::TAXONOMIES as $taxonomy ) {
			unregister_taxonomy( $taxonomy );
		}
		// The addresses are no longer built on any release of creel, so should creel ever run again
		// without being activated, its first request builds them.
		delete_option( self::RELEASE_OPTION );

		self::stop_jobs();
	}

	/**
	 * Runs when creel is deleted, from uninstall.php, once it's deactivated. Keeps the journal,
	 * unless the angler ticked "Delete all creel data when creel is deleted" (see Journal_Deletion):
	 * otherwise it removes only what's of no use without creel's code.
	 */
	public static function uninstall(): void {
		self::stop_jobs();
		Uploads::delete_all();
		delete_option( self::RELEASE_OPTION );

		if ( Settings::deletes_data() ) {
			Journal_Deletion::run();
		}
	}

	/**
	 * Registers creel's types where they aren't registered yet: on activation and when creel is
	 * deleted, which both run after init, or (deleting) without creel loaded at all.
	 */
	public static function register_types(): void {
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
	}

	/**
	 * Rebuilds creel's addresses on the first request after its release changes. An update doesn't
	 * activate creel again, so without this an address the new release adds would be "Page not
	 * found" until the angler saved Settings › Permalinks. Hooked to wp_loaded, after creel's types
	 * are registered: an updater's own hooks run while the old copy's code is still loaded.
	 */
	public static function rebuild_addresses_after_update(): void {
		if ( get_option( self::RELEASE_OPTION ) !== Plugin::release() ) {
			self::rebuild_addresses();
		}
	}

	/**
	 * Takes creel's background jobs off WP-Cron's schedule. What each was doing waits in the data,
	 * so activating creel carries it on.
	 */
	private static function stop_jobs(): void {
		foreach ( self::JOBS as $job ) {
			wp_unschedule_hook( $job );
		}
	}

	/**
	 * Carries on what creel's other background jobs were doing when it was deactivated: videos
	 * waiting for their web versions, catches' cells at an old cell size, unfinished uploads to
	 * delete once they're too old to resume, and catches waiting for their weather.
	 */
	private static function resume_jobs(): void {
		Web_Versions::resume();
		Conditions_Queue::resume();
		Catches::remake_cells();
		Uploads::clean_up();
	}

	/**
	 * Rebuilds the site's addresses from what registers them, creel's included, and records this
	 * release as the one they were built on. Leaves .htaccess alone.
	 */
	private static function rebuild_addresses(): void {
		flush_rewrite_rules( false );
		update_option( self::RELEASE_OPTION, Plugin::release(), true );
	}
}
