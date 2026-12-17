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
	 * The file's terms of creel's taxonomies, by their IDs on the old site: each one's taxonomy
	 * and slug, which find it here once the importer has added it or found it already here.
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	private static array $terms = array();

	/**
	 * Notes that an import has started. Hooked to import_start.
	 */
	public static function start(): void {
		self::$underway = true;
		self::forget();
	}

	/**
	 * Notes the file's species and locations, which blocks may choose by ID, before the importer
	 * adds them. Hooked to wp_import_terms.
	 *
	 * @param mixed $terms The file's terms of taxonomies other than categories and tags.
	 * @return mixed The terms, as they were.
	 */
	public static function note_terms( mixed $terms ): mixed {
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$taxonomy = (string) ( $term['term_taxonomy'] ?? '' );
			if ( in_array( $taxonomy, array( Species::TAXONOMY, Locations::TAXONOMY ), true ) && ! empty( $term['term_id'] ) ) {
				self::$terms[ (int) $term['term_id'] ] = array( $taxonomy, (string) ( $term['slug'] ?? '' ) );
			}
		}

		return $terms;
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
		$ids = new Imported_Ids( self::$posts, self::terms_here(), self::$thumbnails );
		foreach ( self::written( Catches::POST_TYPE ) as $catch_id ) {
			Catches::after_import( $catch_id, $ids );
		}
		foreach ( self::written( Sessions::POST_TYPE ) as $session_id ) {
			Sessions::after_import( $session_id, $ids );
		}
		foreach ( self::written( Gear::POST_TYPE ) as $gear_id ) {
			Gear::after_import( $gear_id, $ids );
		}
		self::fix_blocks( $ids );

		self::$underway = false;
		self::forget();
	}

	/**
	 * Has the blocks in each post, page, layout or pattern the import wrote choose their records by
	 * their IDs here, and works out again which catches and sessions each post mentions.
	 *
	 * @param Imported_Ids $ids Where the import put the old site's records.
	 */
	private static function fix_blocks( Imported_Ids $ids ): void {
		global $wpdb;

		$records = array( Catches::POST_TYPE, Sessions::POST_TYPE, Gear::POST_TYPE, 'attachment' );
		foreach ( array_diff_key( self::$written, array_flip( $records ) ) as $post_type => $post_ids ) {
			foreach ( $post_ids as $post_id ) {
				$content = (string) get_post_field( 'post_content', $post_id, 'raw' );
				$fixed   = Block_Choices::after_import( $content, $ids );
				if ( $fixed !== $content ) {
					// Straight to the database, as the importer's own fixes are: the post isn't edited.
					$wpdb->update( $wpdb->posts, array( 'post_content' => $fixed ), array( 'ID' => $post_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Cleared from the cache next.
					clean_post_cache( $post_id );
				}
				if ( Mentions::POST_TYPE === $post_type ) {
					Mentions::work_out( $post_id, get_post( $post_id ) );
				}
			}
		}
	}

	/**
	 * The file's species and locations' IDs here, by their IDs on the old site.
	 *
	 * @return array<int, int>
	 */
	private static function terms_here(): array {
		$here = array();
		foreach ( self::$terms as $old => list( $taxonomy, $slug ) ) {
			$term = get_term_by( 'slug', $slug, $taxonomy );
			if ( $term instanceof \WP_Term ) {
				$here[ $old ] = $term->term_id;
			}
		}

		return $here;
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
		self::$terms      = array();
	}

	/**
	 * Whether an import is writing records in this request. A record it writes arrives as it was
	 * exported, its post fields already worked out from its own, so they're left as they are.
	 */
	public static function is_underway(): bool {
		return self::$underway;
	}
}
