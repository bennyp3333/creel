<?php
/**
 * Journal_Deletion class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * What deleting creel deletes when the angler ticked "Delete all creel data when creel is
 * deleted": creel's own data, and nothing of the angler's files, posts or pages.
 *
 * It goes: catches and fishing sessions (the Trash included, with their comments and likes);
 * gear, species, locations, and bait and tackle types; creel's settings and per-user preferences;
 * the angler's own versions of creel's layouts; mentions; and creel's notes on each file. The
 * Catches, Sessions, Map, Gear and Stats pages creel made go to the Trash. Every photo and video,
 * poster and kept original stays in the Media Library, as an ordinary file attached to nothing.
 *
 * Each data layer deletes its records. What's left of creel's notes and settings goes last, by the
 * names creel gives all it stores (ADR 0001): `_creel_` meta, and `creel_` options and transients.
 */
final class Journal_Deletion {

	/**
	 * Deletes creel's data. Runs from uninstall.php, where creel isn't loaded, or from WP-CLI's
	 * `plugin uninstall --deactivate`, where it is.
	 */
	public static function run(): void {
		// Records are deleted through their types, which a request without creel hasn't registered.
		Lifecycle::register_types();

		// The files are let go of first, so none goes with its record.
		Web_Versions::release_originals();
		Videos::let_go_of_posters();
		// Catches first, then what they use, which can't be deleted while it's in use.
		Catches::delete_all();
		Sessions::delete_all();
		Gear::delete_all();
		Species::delete_all();
		Locations::delete_all();

		Layouts::delete_customised();
		Starting_Content::trash_pages();
		Permissions::revoke();
		self::delete_by_name();
	}

	/**
	 * How much of the journal deleting creel would delete, as Settings › creel asks to confirm it.
	 *
	 * @return array{catches: int, sessions: int, gear: int}
	 */
	public static function counts(): array {
		return array(
			'catches'  => Catches::count_all(),
			'sessions' => Sessions::count_all(),
			'gear'     => Gear::count_all(),
		);
	}

	/**
	 * Deletes what's left of creel's notes and settings, by creel's names: notes on files, posts
	 * (mentions, likes) and terms (`_creel_*`); per-user preferences, creel's own and those
	 * WordPress keeps for creel's screens (such as edit_creel_catch_per_page); and options and
	 * transients (`creel_*`).
	 */
	private static function delete_by_name(): void {
		global $wpdb;

		$notes   = array( $wpdb->esc_like( '_creel_' ) . '%' );
		$screens = array_map( static fn( string $type ): string => '%' . $wpdb->esc_like( $type ) . '%', array_merge( Lifecycle::POST_TYPES, Lifecycle::TAXONOMIES ) );
		$options = array_map(
			static fn( string $prefix ): string => $wpdb->esc_like( $prefix . 'creel_' ) . '%',
			array( '', '_transient_', '_transient_timeout_', '_site_transient_', '_site_transient_timeout_' )
		);

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Run once, as creel is deleted, with each query prepared; the names found are deleted through WordPress, which clears its caches.
		foreach ( array(
			'post' => array( $wpdb->postmeta, 'meta_key', $notes ),
			'term' => array( $wpdb->termmeta, 'meta_key', $notes ),
			'user' => array( $wpdb->usermeta, 'meta_key', array_merge( $notes, $screens ) ),
		) as $type => [ $table, $column, $names ] ) {
			foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT {$column} FROM {$table} WHERE " . self::any_like( $column, $names ), $names ) ) as $key ) {
				delete_metadata( $type, 0, $key, '', true );
			}
		}
		$found = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE " . self::any_like( 'option_name', $options ), $options ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		foreach ( $found as $option ) {
			delete_option( $option );
		}
	}

	/**
	 * A WHERE condition that a column is like any of the names, one placeholder each.
	 *
	 * @param string   $column The column.
	 * @param string[] $names  The names, escaped for LIKE.
	 * @return string The condition, to prepare with the names.
	 */
	private static function any_like( string $column, array $names ): string {
		return implode( ' OR ', array_fill( 0, count( $names ), "{$column} LIKE %s" ) );
	}
}
