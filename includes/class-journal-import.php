<?php
/**
 * Journal_Import class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * Moving a journal in: what creel adds to the WordPress Importer, which Tools › Import and
 * `wp import` both run, so that a journal exported from another site (see Journal_Export) arrives
 * whole. creel must be active before the import starts.
 *
 * The importer writes each record as the file holds it, with a new ID, and leaves every ID it
 * doesn't know of pointing at the old site's records. Once it's done, creel points each record it
 * wrote at the records it was linked to, by their new IDs.
 */
final class Journal_Import {

	/**
	 * Whether an import is underway in this request.
	 */
	private static bool $underway = false;

	/**
	 * Where the import put each post: its ID here, by its ID on the old site.
	 *
	 * @var array<int, int>
	 */
	private static array $posts = array();

	/**
	 * The posts the import wrote, by post type.
	 *
	 * @var array<string, int[]>
	 */
	private static array $written = array();

	/**
	 * The featured image the file gave each post the import wrote: its ID on the old site, by the
	 * post's ID here.
	 *
	 * @var array<int, int>
	 */
	private static array $thumbnails = array();

	/**
	 * Notes that an import has started. Hooked to import_start.
	 */
	public static function start(): void {
		self::$underway = true;
		self::forget();
	}

	/**
	 * Notes where the importer put a post, as it's about to add the post's meta. Hooked to
	 * wp_import_post_meta, which the importer applies to every post it writes.
	 *
	 * @param mixed                $postmeta The post's meta from the file.
	 * @param mixed                $post_id  The post's ID here.
	 * @param array<string, mixed> $post     The post as the file holds it.
	 * @return mixed The meta, as it was.
	 */
	public static function note_post( mixed $postmeta, mixed $post_id, array $post ): mixed {
		$post_id = (int) $post_id;
		$old     = (int) ( $post['post_id'] ?? 0 );
		if ( $old ) {
			self::$posts[ $old ] = $post_id;
		}
		self::$written[ (string) ( $post['post_type'] ?? '' ) ][] = $post_id;

		foreach ( is_array( $postmeta ) ? $postmeta : array() as $meta ) {
			if ( '_thumbnail_id' === ( $meta['key'] ?? '' ) ) {
				self::$thumbnails[ $post_id ] = (int) $meta['value'];
			}
		}

		return $postmeta;
	}

	/**
	 * Fixes what the importer left once it's done: each record it wrote is linked again to the
	 * records it was linked to on the old site. Hooked to import_end.
	 */
	public static function finish(): void {
		$ids = new Imported_Ids( self::$posts, array(), self::$thumbnails );
		foreach ( self::written( Catches::POST_TYPE ) as $catch_id ) {
			Catches::after_import( $catch_id, $ids );
		}
		foreach ( self::written( Sessions::POST_TYPE ) as $session_id ) {
			Sessions::after_import( $session_id, $ids );
		}
		foreach ( self::written( Gear::POST_TYPE ) as $gear_id ) {
			Gear::after_import( $gear_id, $ids );
		}

		self::$underway = false;
		self::forget();
	}

	/**
	 * The posts of a type the import wrote.
	 *
	 * @param string $post_type The post type.
	 * @return int[] Their IDs.
	 */
	private static function written( string $post_type ): array {
		return self::$written[ $post_type ] ?? array();
	}

	/**
	 * Forgets what an import did, for the next.
	 */
	private static function forget(): void {
		self::$posts      = array();
		self::$written    = array();
		self::$thumbnails = array();
	}

	/**
	 * Whether an import is writing records in this request. A record it writes arrives as it was
	 * exported, its post fields already worked out from its own, so they're left as they are.
	 */
	public static function is_underway(): bool {
		return self::$underway;
	}
}
