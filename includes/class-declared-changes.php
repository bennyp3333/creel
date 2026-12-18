<?php
/**
 * Declared_Changes class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * The hand-off in a post type's three-step save, for every type that saves in three steps. A
 * screen or route declares the fields it's about to change and lets WordPress save the post. As
 * WordPress works out the post's own fields (wp_insert_post_data), the type's data layer takes up
 * the changes declared for that post and derives its title, date and address from them. Once
 * WordPress has saved the post (save_post_<type>), the same changes are handed over, once, for the
 * data layer to write its fields.
 */
final class Declared_Changes {

	/**
	 * Changes declared for saves that WordPress is about to make, by post type, then by post ID (0
	 * for a new post).
	 *
	 * @var array<string, array<int, array<string, mixed>>>
	 */
	private static array $declared = array();

	/**
	 * The changes of each type's save in progress, by post type, until they're handed over.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private static array $saving = array();

	/**
	 * Declares the fields a screen or route is about to change, just before WordPress saves the post.
	 *
	 * @param string               $post_type The post's type.
	 * @param int                  $post_id   The post's ID, or 0 for a post WordPress is about to add.
	 * @param array<string, mixed> $changes   The fields that change, as the type's data layer takes them.
	 */
	public static function declare( string $post_type, int $post_id, array $changes ): void {
		self::$declared[ $post_type ][ $post_id ] = $changes;
	}

	/**
	 * Starts the save WordPress is about to make of one of the post type's posts, as the data layer
	 * derives its post fields: takes up the changes declared for the post, and keeps them for the
	 * save to write.
	 *
	 * A save the data layer leaves to WordPress starts nothing: another type's post, a post going
	 * to the trash or made as an auto-draft, or any post while a journal is imported (see
	 * Journal_Import::is_underway()). The changes declared for that post stay declared.
	 *
	 * @param string               $post_type The data layer's post type.
	 * @param array<string, mixed> $data      The post fields WordPress is about to save, as
	 *                                        wp_insert_post_data passes them.
	 * @param array<string, mixed> $postarr   What WordPress was asked to save.
	 * @return array<string, mixed>|null The changes declared (none: an empty array), or null for a
	 *                                   save left to WordPress.
	 */
	public static function take( string $post_type, array $data, array $postarr ): ?array {
		if ( $post_type !== $data['post_type'] || in_array( $data['post_status'], array( 'trash', 'auto-draft' ), true ) || Journal_Import::is_underway() ) {
			return null;
		}

		$post_id = (int) ( $postarr['ID'] ?? 0 );
		$changes = self::$declared[ $post_type ][ $post_id ] ?? array();
		unset( self::$declared[ $post_type ][ $post_id ] );
		self::$saving[ $post_type ] = $changes;

		return $changes;
	}

	/**
	 * Adds changes to the post type's save in progress: ones WordPress was given to save rather
	 * than declared, found as the data layer derives the post's fields.
	 *
	 * @param string               $post_type The data layer's post type.
	 * @param array<string, mixed> $changes   The fields that change.
	 * @return array<string, mixed> All the changes the save writes.
	 */
	public static function add( string $post_type, array $changes ): array {
		self::$saving[ $post_type ] = array_replace( self::$saving[ $post_type ] ?? array(), $changes );

		return self::$saving[ $post_type ];
	}

	/**
	 * Hands over the changes of the post type's save in progress, once WordPress has saved its
	 * post, for the data layer to write. They're handed over once.
	 *
	 * @param string $post_type The data layer's post type.
	 * @return array<string, mixed>|null The changes to write, or null when no save is in progress.
	 */
	public static function hand_over( string $post_type ): ?array {
		$changes = self::$saving[ $post_type ] ?? null;
		unset( self::$saving[ $post_type ] );

		return $changes;
	}
}
