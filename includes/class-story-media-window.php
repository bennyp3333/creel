<?php
/**
 * Story_Media_Window class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * The Add Media window on a fishing session's edit screen, where the angler places photos and
 * videos in the story and picks its cover. It's WordPress's own window, listing the files the
 * angler most likely places (Sessions::files_to_place()) before the rest of the Media Library.
 * Placing a catch's file there neither uploads it again nor takes it from its catch. Files
 * uploaded there go through WordPress's own uploader onto the session, and through creel's media
 * pipeline as every upload does.
 *
 * The window asks admin-ajax.php for its files a page at a time, newest first, then sorts them
 * again in the browser by their dates. So the server puts the session's files first and gives
 * each its place in the window's data of it (ORDER), and src/story-media.js sorts by that.
 */
final class Story_Media_Window {

	/**
	 * The key of a file's place among those listed first, in the window's data of it: 0 for the
	 * first. Files listed after them have none.
	 */
	public const ORDER = 'creelStoryOrder';

	/**
	 * The query variable holding the files to list first, in order.
	 */
	private const FIRST = 'creel_first';

	/**
	 * The files listed first in the window being answered, by its session's ID.
	 *
	 * @var array<int, int[]>
	 */
	private static array $first = array();

	/**
	 * Lists the session's files first in its story's window, wherever the window lists files
	 * newest first: every file, or only images or videos. Hooked to ajax_query_attachments_args.
	 *
	 * @param array<string, mixed> $query The window's query, which WordPress has checked.
	 * @return array<string, mixed> The query.
	 */
	public static function put_session_files_first( array $query ): array {
		$session_id   = self::session_being_edited();
		$newest_first = 'date' === ( $query['orderby'] ?? 'date' ) && 'ASC' !== strtoupper( (string) ( $query['order'] ?? 'DESC' ) );
		if ( ! $session_id ) {
			return $query;
		}

		// Read once for the whole page, whatever its order: mark_place() marks each file from it.
		self::$first = array( $session_id => Sessions::files_to_place( $session_id ) );
		if ( $newest_first ) {
			$query[ self::FIRST ] = self::$first[ $session_id ];
		}

		return $query;
	}

	/**
	 * Orders a query that lists files first (see put_session_files_first()) by them, then as it
	 * was. Hooked to posts_orderby.
	 *
	 * @param string    $orderby The query's ORDER BY clause.
	 * @param \WP_Query $query   The query.
	 * @return string The clause.
	 */
	public static function order_first( string $orderby, \WP_Query $query ): string {
		global $wpdb;

		$first = $query->get( self::FIRST );
		if ( ! is_array( $first ) || ! $first ) {
			return $orderby;
		}

		// FIELD() gives a file its place counted from the end of the list, and 0 to the others.
		$listed = implode( ',', array_map( 'intval', array_reverse( $first ) ) );

		return "FIELD( {$wpdb->posts}.ID, {$listed} ) DESC" . ( '' !== $orderby ? ', ' . $orderby : '' );
	}

	/**
	 * Gives a file listed first its place, in the data the story's window gets of it, as it lists
	 * files or as one is uploaded. Hooked to wp_prepare_attachment_for_js.
	 *
	 * @param array<string, mixed> $response   The window's data of the file.
	 * @param \WP_Post             $attachment The file.
	 * @return array<string, mixed> The data.
	 */
	public static function mark_place( array $response, \WP_Post $attachment ): array {
		$session_id = self::session_being_edited();
		if ( ! $session_id ) {
			return $response;
		}

		// A window's page of files reads the session's once; an upload, for itself.
		$listing = 'query-attachments' === sanitize_key( wp_unslash( $_REQUEST['action'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only says which request this is.
		$first   = $listing && isset( self::$first[ $session_id ] ) ? self::$first[ $session_id ] : Sessions::files_to_place( $session_id );
		$place   = array_search( $attachment->ID, $first, true );
		if ( false !== $place ) {
			$response[ self::ORDER ] = $place;
		}

		return $response;
	}

	/**
	 * Loads the window's sorting on a session's edit screen. Hooked to admin_enqueue_scripts.
	 *
	 * @param string $hook_suffix The screen's file, such as post.php.
	 */
	public static function enqueue_script( string $hook_suffix ): void {
		$screen = get_current_screen();
		if ( in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) && $screen && Sessions::POST_TYPE === $screen->post_type ) {
			wp_enqueue_script( Assets::STORY_MEDIA );
		}
	}

	/**
	 * The session whose edit screen's window is asking, if its user may edit it: WordPress's
	 * window sends the ID of the record being edited with each of its requests.
	 *
	 * @return int The session's ID, or 0 if it isn't a session's window.
	 */
	private static function session_being_edited(): int {
		$session_id = wp_doing_ajax() && isset( $_REQUEST['post_id'] ) ? absint( $_REQUEST['post_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only orders what WordPress's own handler checks.

		return $session_id && Sessions::POST_TYPE === get_post_type( $session_id ) && current_user_can( 'edit_post', $session_id ) ? $session_id : 0;
	}
}
