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
	 * The meta key that marks a post the importer wrote until creel has fixed it. A post the
	 * importer finds already, as an import started again does, is fixed only if it's marked: the
	 * import that wrote it stopped before its end.
	 */
	private const UNFIXED_KEY = '_creel_import_unfixed';

	/**
	 * Whether an import is underway in this request.
	 *
	 * @var bool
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
	private static array $featured_images = array();

	/**
	 * The file's terms of creel's taxonomies, by their IDs on the old site: each one's taxonomy
	 * and slug, which find it here once the importer has added it or found it already here.
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	private static array $terms = array();

	/**
	 * The kept originals the file holds (see Journal_Export): each one's address on the old site,
	 * by the ID its video had there. creel fetches them itself, into its private folder, so an
	 * original is never a file of the Media Library, even while the import is underway.
	 *
	 * @var array<int, string>
	 */
	private static array $originals = array();

	/**
	 * Whether the import downloads files from the old site, as Tools › Import's "Download and
	 * import file attachments" and `wp import` without --skip=attachment do.
	 *
	 * @var bool
	 */
	private static bool $fetches_files = true;

	/**
	 * The records the importer found here already, by their IDs, as an import started again after
	 * it stopped partway finds those it added.
	 *
	 * @var array<int, true>
	 */
	private static array $existing = array();

	/**
	 * The file's journal item (see Journal_Export), once read: its data version, the release of
	 * creel that made it and its settings. Null before it's read or when the file has none.
	 *
	 * @var array<string, mixed>|null
	 */
	private static ?array $journal = null;

	/**
	 * Whether the file's journal item has been looked for.
	 *
	 * @var bool
	 */
	private static bool $journal_read = false;

	/**
	 * Starts an import: its file, parsed, is checked before the importer adds anything. A file from
	 * a newer creel's data is refused. Hooked to import_start.
	 */
	public static function start(): void {
		self::$underway = true;
		self::forget();

		$importer = self::running_importer();
		if ( $importer ) {
			self::$fetches_files = (bool) $importer->fetch_attachments;
			self::read_journal( (array) $importer->posts );
		}
	}

	/**
	 * Takes creel's own items out of the posts the importer is about to add: the journal item,
	 * having read it if it couldn't be read as the import started, and the kept originals, which
	 * creel fetches itself. Hooked to wp_import_posts.
	 *
	 * @param mixed $posts The file's posts.
	 * @return mixed Its posts but creel's items.
	 */
	public static function leave_out_creels_items( mixed $posts ): mixed {
		if ( ! is_array( $posts ) ) {
			return $posts;
		}
		if ( ! self::$journal_read ) {
			self::read_journal( $posts );
		}

		$kept = array();
		foreach ( $posts as $post ) {
			$type        = $post['post_type'] ?? '';
			$original_of = 'attachment' === $type ? (int) ( array_column( (array) ( $post['postmeta'] ?? array() ), 'value', 'key' )[ Journal_Export::ORIGINAL_OF_KEY ] ?? 0 ) : 0;
			if ( $original_of ) {
				self::$originals[ $original_of ] = (string) ( $post['attachment_url'] ?? '' );
			} elseif ( Journal_Export::POST_TYPE !== $type ) {
				$kept[] = $post;
			}
		}

		return $kept;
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
	 * wp_import_post_meta, which the importer applies to every post it writes or finds already.
	 *
	 * A post it finds already is left as it is, unless it's marked as unfixed: its meta is there
	 * already, as the file holds it, and it's fixed with the rest.
	 *
	 * @param mixed                $postmeta The post's meta from the file.
	 * @param mixed                $post_id  The post's ID here.
	 * @param array<string, mixed> $post     The post as the file holds it.
	 * @return mixed The meta to add: the file's, marked as unfixed, or none for a post found already.
	 */
	public static function note_post( mixed $postmeta, mixed $post_id, array $post ): mixed {
		$post_id  = (int) $post_id;
		$postmeta = is_array( $postmeta ) ? $postmeta : array();
		$old      = (int) ( $post['post_id'] ?? 0 );
		if ( $old ) {
			self::$posts[ $old ] = $post_id;
		}
		$found = isset( self::$existing[ $post_id ] );
		if ( $found && '' === get_post_meta( $post_id, self::UNFIXED_KEY, true ) ) {
			return array();
		}

		self::$written[ (string) ( $post['post_type'] ?? '' ) ][] = $post_id;
		foreach ( $postmeta as $meta ) {
			if ( '_thumbnail_id' === ( $meta['key'] ?? '' ) ) {
				self::$featured_images[ $post_id ] = (int) $meta['value'];
			}
		}

		return $found ? array() : array(
			...$postmeta,
			array(
				'key'   => self::UNFIXED_KEY,
				'value' => '1',
			),
		);
	}

	/**
	 * Notes a record of the file that the importer found here already. Hooked to
	 * wp_import_existing_post.
	 *
	 * @param mixed $post_id The record's ID here, or 0 if the importer didn't find it.
	 * @return mixed The ID, as it was.
	 */
	public static function note_existing( mixed $post_id ): mixed {
		if ( is_numeric( $post_id ) && (int) $post_id > 0 ) {
			self::$existing[ (int) $post_id ] = true;
		}

		return $post_id;
	}

	/**
	 * Fixes what the importer left once it's done: each record it wrote is linked again to the
	 * records it was linked to on the old site. Hooked to import_end.
	 */
	public static function finish(): void {
		$ids = new Imported_Ids( self::$posts, self::terms_here(), self::$featured_images );
		foreach ( self::written( Catches::POST_TYPE ) as $catch_id ) {
			Catches::after_import( $catch_id, $ids );
			Record_Files::after_import( $catch_id, $ids );
		}
		foreach ( self::written( Sessions::POST_TYPE ) as $session_id ) {
			Sessions::after_import( $session_id, $ids );
			Record_Files::after_import( $session_id, $ids );
		}
		foreach ( self::written( Gear::POST_TYPE ) as $gear_id ) {
			Gear::after_import( $gear_id, $ids );
		}
		self::fix_blocks( $ids );
		foreach ( self::written( 'attachment' ) as $attachment_id ) {
			Videos::after_import( $attachment_id, $ids );
		}
		if ( self::$fetches_files ) {
			foreach ( self::$originals as $old_video_id => $address ) {
				Web_Versions::fetch_moved_original( $ids->post( $old_video_id ), $address );
			}
		}
		// Web versions the old site hadn't made yet are made here.
		Web_Versions::resume();
		foreach ( self::$written as $post_ids ) {
			foreach ( $post_ids as $post_id ) {
				delete_post_meta( $post_id, self::UNFIXED_KEY );
			}
		}

		$journal        = self::$journal;
		$pages          = array_map( array( $ids, 'post' ), array_map( 'intval', (array) ( $journal['pages'] ?? array() ) ) );
		$journal_here   = Catches::count_all() > count( self::written( Catches::POST_TYPE ) )
			|| Sessions::count_all() > count( self::written( Sessions::POST_TYPE ) )
			|| Gear::count_all() > count( self::written( Gear::POST_TYPE ) );
		self::$underway = false;
		self::forget();

		// The records are as they came now, and as creel saves them from here on.
		if ( null !== $journal ) {
			Settings::take_imported( $journal['settings'] ?? array(), $journal_here );
			Starting_Content::take_moved_pages( $pages );
			Upgrades::take_older_records( (int) ( $journal['data_version'] ?? 1 ) );
		}
	}

	/**
	 * Reads the journal item from the file's posts, and refuses the file if its data is in a newer
	 * shape than this creel knows.
	 *
	 * @param array<int, mixed> $posts The file's posts.
	 */
	private static function read_journal( array $posts ): void {
		self::$journal_read = true;
		foreach ( $posts as $post ) {
			if ( Journal_Export::POST_TYPE === ( $post['post_type'] ?? '' ) ) {
				$journal       = json_decode( (string) ( $post['post_content'] ?? '' ), true );
				self::$journal = is_array( $journal ) ? $journal : null;
				break;
			}
		}

		if ( (int) ( self::$journal['data_version'] ?? 0 ) > Upgrades::code_version() ) {
			$release = (string) ( self::$journal['release'] ?? '' );
			// The uploaded file goes, as the importer's own end would delete it (Tools › Import's).
			$importer = self::running_importer();
			if ( $importer && ! empty( $importer->id ) && function_exists( 'wp_import_cleanup' ) ) {
				wp_import_cleanup( $importer->id );
			}
			self::$underway = false;
			self::forget();
			wp_die(
				esc_html(
					sprintf(
						/* translators: %s: the release of creel that made the export file, such as 0.6.0. */
						__( 'This file comes from creel %1$s. Update creel here to %1$s or later first.', 'creel' ),
						$release
					)
				)
			);
		}
	}

	/**
	 * The WordPress Importer's import underway. import_start passes nothing, and `wp import` makes
	 * an importer of its own rather than Tools › Import's ($GLOBALS['wp_import']), so it's found as
	 * WP_Import::import() hooked its own check of meta keys before it started. An importer that has
	 * added its posts already has let go of them.
	 *
	 * @return \WP_Import|null The importer, or null if none is found.
	 */
	private static function running_importer(): ?\WP_Import {
		global $wp_filter;

		if ( ! class_exists( 'WP_Import' ) || ! isset( $wp_filter['import_post_meta_key'] ) ) {
			return null;
		}
		$running = null;
		foreach ( $wp_filter['import_post_meta_key']->callbacks as $callbacks ) {
			foreach ( $callbacks as $callback ) {
				$importer = is_array( $callback['function'] ) ? $callback['function'][0] : null;
				if ( $importer instanceof \WP_Import && isset( $importer->posts ) ) {
					$running = $importer;
				}
			}
		}

		return $running;
	}

	/**
	 * Has the blocks in each post, page, layout or pattern the import wrote choose their records by
	 * their IDs here, and works out again which catches and sessions each post mentions.
	 *
	 * @param Imported_Ids $ids Where the import put the old site's records.
	 */
	private static function fix_blocks( Imported_Ids $ids ): void {
		global $wpdb;

		$fixed_already = array( ...Lifecycle::POST_TYPES, 'attachment' );
		foreach ( array_diff_key( self::$written, array_flip( $fixed_already ) ) as $post_type => $post_ids ) {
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
		self::$posts           = array();
		self::$written         = array();
		self::$featured_images = array();
		self::$originals       = array();
		self::$fetches_files   = true;
		self::$existing        = array();
		self::$terms           = array();
		self::$journal         = null;
		self::$journal_read    = false;
	}

	/**
	 * Whether an import is writing records in this request. A record it writes arrives as it was
	 * exported, its post fields already worked out from its own, so they're left as they are.
	 */
	public static function is_underway(): bool {
		return self::$underway;
	}
}
