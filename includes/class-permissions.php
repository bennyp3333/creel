<?php
/**
 * Permissions class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * creel's permissions, which make a user one of creel's editors.
 *
 * Activation gives them to Administrators and Editors. Other roles can't open creel's screens or
 * routes. A role editor plugin can give them to other roles, such as trusted readers later.
 */
final class Permissions {

	/**
	 * Add, edit, publish and delete catches, and look after species.
	 */
	public const EDIT_CATCHES = 'creel_edit_catches';

	/**
	 * Add, edit, publish and delete fishing sessions.
	 */
	public const EDIT_SESSIONS = 'creel_edit_sessions';

	/**
	 * Look after the gear catalog.
	 */
	public const EDIT_GEAR = 'creel_edit_gear';

	/**
	 * See exact positions and private notes.
	 */
	public const SEE_EXACT_POSITIONS = 'creel_see_exact_positions';

	/**
	 * The permissions creel's types are looked after with.
	 */
	private const EDITING = array( self::EDIT_CATCHES, self::EDIT_SESSIONS, self::EDIT_GEAR );

	/**
	 * The roles that get creel's permissions on activation.
	 */
	private const EDITOR_ROLES = array( 'administrator', 'editor' );

	/**
	 * Gives Administrators and Editors creel's permissions. Called on activation.
	 */
	public static function grant(): void {
		foreach ( self::EDITOR_ROLES as $role_name ) {
			$role = get_role( $role_name );
			if ( ! $role ) {
				continue;
			}
			foreach ( array( ...self::EDITING, self::SEE_EXACT_POSITIONS ) as $permission ) {
				$role->add_cap( $permission );
			}
		}
	}

	/**
	 * Takes creel's permissions back from every role that has them, as creel is deleted with its data.
	 */
	public static function revoke(): void {
		foreach ( wp_roles()->role_objects as $role ) {
			foreach ( array( ...self::EDITING, self::SEE_EXACT_POSITIONS ) as $permission ) {
				if ( isset( $role->capabilities[ $permission ] ) ) {
					$role->remove_cap( $permission );
				}
			}
		}
	}

	/**
	 * Whether the signed-in user is one of creel's editors: has any of the permissions creel's
	 * types are looked after with.
	 */
	public static function is_editor(): bool {
		foreach ( self::EDITING as $permission ) {
			if ( current_user_can( $permission ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether the signed-in user is one of the editors of a creel post type or taxonomy: has the
	 * creel permission it's looked after with. A type looked after with any other permission, such
	 * as WordPress's own, has no editors, so a type registered without creel's stays closed.
	 *
	 * @param string $type The post type's or taxonomy's name.
	 */
	public static function is_editor_of( string $type ): bool {
		$post_type = get_post_type_object( $type );
		$taxonomy  = get_taxonomy( $type );
		if ( $post_type ) {
			$permission = $post_type->cap->edit_posts;
		} elseif ( $taxonomy ) {
			$permission = $taxonomy->cap->assign_terms;
		} else {
			return false;
		}

		return in_array( $permission, self::EDITING, true ) && current_user_can( $permission );
	}
}
