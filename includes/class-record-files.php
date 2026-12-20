<?php
/**
 * Record_Files class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * A record's files: the photos and videos of a catch or fishing session, held alike for both.
 *
 * A file is an attachment whose parent is its record, and a video's poster an attachment whose
 * parent is the video, a level down (Videos::poster_of()). A record keeps its files in an order
 * of its own, the angler's, and a catch's cover, WordPress's featured image, is made from it. The
 * files take their record's status, go to the Trash with it and are deleted with it for good.
 * Every write of a record's files goes through here; the data layers read them for their fields.
 */
final class Record_Files {

	/**
	 * The meta key of a record's files in order: their attachment IDs, comma-separated.
	 */
	private const MEDIA_KEY = '_creel_media';

	/**
	 * The post types whose files these are.
	 */
	private const RECORD_TYPES = array( Catches::POST_TYPE, Sessions::POST_TYPE );

	/**
	 * Registers the files' order with each record type, so WordPress knows it (ADR 0001), kept
	 * out of REST meta: the records' own REST fields carry it. Hooked to init.
	 */
	public static function register(): void {
		foreach ( self::RECORD_TYPES as $post_type ) {
			register_post_meta(
				$post_type,
				self::MEDIA_KEY,
				array(
					'type'         => 'string',
					'single'       => true,
					'show_in_rest' => false,
				)
			);
		}
	}

	/**
	 * Adds a file that has arrived to a catch's or fishing session's files, after its others. The
	 * file must be an attachment whose parent is the record, or has no parent yet, when the record
	 * becomes it. A record wp-admin's Add New made becomes a draft.
	 *
	 * A catch also fills in what it lacks from what creel read from the file (Catches::file_joined()).
	 * A file photo import sends takes its place among the catch's others in the order taken
	 * instead, as a group fix may have sent it to a catch that holds later files.
	 *
	 * @param int  $record_id     The catch's or session's ID.
	 * @param int  $attachment_id The file's attachment ID.
	 * @param bool $as_taken      Whether photo import sends it to a catch.
	 * @return array<string, mixed>|\WP_Error The fields the file filled in, as the record's data
	 *                                        layer takes them (none on a session), or why it
	 *                                        couldn't be added.
	 */
	public static function add( int $record_id, int $attachment_id, bool $as_taken = false ): array|\WP_Error {
		$post_type = get_post_type( $record_id );
		if ( ! in_array( $post_type, self::RECORD_TYPES, true ) ) {
			return Catches::no_such_catch();
		}

		// The record wp-admin makes as Add New opens becomes a draft once it holds a file, as
		// WordPress keeps a new post as a draft once something's typed into it.
		if ( 'auto-draft' === get_post_status( $record_id ) ) {
			$drafted = wp_update_post(
				array(
					'ID'          => $record_id,
					'post_status' => 'draft',
				),
				true
			);
			if ( is_wp_error( $drafted ) ) {
				return $drafted;
			}
		}

		if ( 0 === wp_get_post_parent_id( $attachment_id ) ) {
			wp_update_post(
				array(
					'ID'          => $attachment_id,
					'post_parent' => $record_id,
				)
			);
		}

		$files = self::of( $record_id );
		if ( Catches::POST_TYPE === $post_type ) {
			$files = $as_taken ? self::in_order_taken( $files, array( $attachment_id ) ) : array( ...$files, $attachment_id );

			return Catches::file_joined( $record_id, $files, Media_Pipeline::facts( $attachment_id ), $as_taken );
		}

		self::store( $record_id, array( ...$files, $attachment_id ) );

		return array();
	}

	/**
	 * A catch's or fishing session's files in order: its own, as stored.
	 *
	 * @param int $record_id The catch's or session's ID.
	 * @return int[] Their attachment IDs.
	 */
	public static function of( int $record_id ): array {
		return array_values( array_unique( self::own_among( $record_id, self::stored( $record_id ) ) ) );
	}

	/**
	 * Puts a record's files in a new order: its own in the order given, then any left out, in
	 * their old order. Files that aren't its own are left out.
	 *
	 * @param int   $record_id The catch's or session's ID.
	 * @param int[] $order     Attachment IDs, already validated.
	 */
	public static function put_in_order( int $record_id, array $order ): void {
		self::store( $record_id, array_values( array_unique( array( ...self::own_among( $record_id, $order ), ...self::of( $record_id ) ) ) ) );
	}

	/**
	 * Moves files into a record from the records they belong to, as photo import's group fixes
	 * do. Each joins its files in the order taken (in_order_taken()), a video's poster with it.
	 * The records they left no longer hold them (of()), and remake_cover() makes their covers again.
	 *
	 * @param int[] $attachment_ids The files.
	 * @param int   $record_id      The catch or session they join.
	 */
	public static function move( array $attachment_ids, int $record_id ): void {
		$joining = array_values( array_diff( array_unique( $attachment_ids ), self::of( $record_id ) ) );
		foreach ( $joining as $attachment_id ) {
			wp_update_post(
				array(
					'ID'          => $attachment_id,
					'post_parent' => $record_id,
				)
			);
		}

		self::store( $record_id, self::in_order_taken( array_diff( self::of( $record_id ), $joining ), $joining ) );
	}

	/**
	 * Links a record an import has just written to its files, by their IDs here, in their order,
	 * with a catch's cover made from them. One that didn't come across is let go.
	 *
	 * @param int          $record_id The catch's or session's ID.
	 * @param Imported_Ids $ids       Where the import put the old site's records.
	 */
	public static function after_import( int $record_id, Imported_Ids $ids ): void {
		self::store( $record_id, self::own_among( $record_id, $ids->posts( self::stored( $record_id ) ) ) );
	}

	/**
	 * A catch's cover: its first photo, or its first video's poster when it has no photo. A
	 * fishing session's is the one the angler picks, with Public_View's fallbacks.
	 *
	 * @param int $record_id The catch's or session's ID.
	 * @return int The cover's attachment ID, or 0 if it has none.
	 */
	public static function cover( int $record_id ): int {
		return (int) get_post_thumbnail_id( $record_id );
	}

	/**
	 * Makes a record's cover again from its files, such as after its video's poster changed, with
	 * any that are no longer its own left out of its files.
	 *
	 * @param int $record_id The catch's or session's ID.
	 */
	public static function remake_cover( int $record_id ): void {
		self::store( $record_id, self::of( $record_id ) );
	}

	/**
	 * Treats a trashed catch's or fishing session's files as trashed too. WordPress gives a trashed
	 * post's file the status the post had before it was trashed, so a published catch's photos
	 * would stay public on their own pages after the catch went to the Trash.
	 *
	 * A video, and its posters, are private until its web version is ready, wherever it was
	 * uploaded, so visitors never get a clip that won't play. A catch's or session's video is
	 * always private: it plays only on its record's own page, which shows it once its web version
	 * is ready (Public_View). Hooked to get_post_status.
	 *
	 * @param string   $status The status WordPress gives the post.
	 * @param \WP_Post $post   The post.
	 * @return string The status to give it.
	 */
	public static function status_of_file( string $status, \WP_Post $post ): string {
		if ( 'attachment' !== $post->post_type || 'inherit' !== $post->post_status ) {
			return $status;
		}

		$record    = $post->post_parent ? get_post( $post->post_parent ) : null;
		$on_record = $record && in_array( $record->post_type, self::RECORD_TYPES, true );
		if ( $on_record && 'trash' === $record->post_status ) {
			return 'trash';
		}
		if ( str_starts_with( $post->post_mime_type, 'video/' ) && ( $on_record || Web_Versions::holds_back( $post->ID ) ) ) {
			return 'private';
		}
		// A video's poster has the video's status, which WordPress would take for published once
		// the video's catch is in the Trash.
		if ( $record && 'attachment' === $record->post_type ) {
			return get_post_status( $record );
		}

		return $status;
	}

	/**
	 * Takes a file out of its record's files as the file is deleted, wherever it's deleted from,
	 * and makes a catch's next photo its cover if it was. Hooked to delete_attachment.
	 *
	 * @param int $attachment_id The file's attachment ID.
	 */
	public static function let_go_of_file( int $attachment_id ): void {
		$record_id = self::record_of( $attachment_id );
		$files     = $record_id ? self::of( $record_id ) : array();
		if ( in_array( $attachment_id, $files, true ) ) {
			self::store( $record_id, array_values( array_diff( $files, array( $attachment_id ) ) ) );
		}
	}

	/**
	 * Deletes a catch's or fishing session's files as it's deleted for good (not when it goes to
	 * the Trash), so no stray file of it stays reachable. A file is its record's own, so it goes
	 * with it, and a video's poster with the video (Videos::delete_poster()). Hooked to
	 * before_delete_post.
	 *
	 * @param int $post_id The post being deleted.
	 */
	public static function delete_with_record( int $post_id ): void {
		if ( ! in_array( get_post_type( $post_id ), self::RECORD_TYPES, true ) ) {
			return;
		}

		foreach ( self::all_of( $post_id ) as $attachment_id ) {
			wp_delete_attachment( $attachment_id, true );
		}
	}

	/**
	 * Lets go of a catch's or fishing session's files, so each stays in the Media Library, attached
	 * to nothing, rather than going with it when it's deleted (delete_with_record()). As WordPress
	 * lets go of a deleted post's files, without the hooks of a save, which creel's would refuse.
	 *
	 * @param int $record_id The catch's or session's ID.
	 */
	public static function let_go_of_all( int $record_id ): void {
		global $wpdb;

		foreach ( self::all_of( $record_id ) as $attachment_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Only the parent changes; the cache is cleared next.
			$wpdb->update( $wpdb->posts, array( 'post_parent' => 0 ), array( 'ID' => $attachment_id ) );
			clean_post_cache( $attachment_id );
		}
	}

	/**
	 * Every file a catch or fishing session holds, however it was uploaded, among its files in
	 * order or not, such as a photo uploaded to a session's story: each attachment whose parent is
	 * the record. A video's poster is the video's (Videos::poster_of()).
	 *
	 * @param int $record_id The catch's or session's ID.
	 * @return int[] Their attachment IDs, newest first.
	 */
	public static function all_of( int $record_id ): array {
		$files = get_children(
			array(
				'post_parent' => $record_id,
				'post_type'   => 'attachment',
				'post_status' => 'any',
				'fields'      => 'ids',
				'orderby'     => array(
					'date' => 'DESC',
					'ID'   => 'DESC',
				),
			)
		);

		return array_values( array_map( 'intval', $files ) );
	}

	/**
	 * The catch or fishing session a file belongs to: its parent, or for a video's poster, its
	 * video's, a level up, as a poster is its video's own file (Videos::poster_of()).
	 *
	 * @param int    $attachment_id The file's attachment ID.
	 * @param string $post_type     The kind of record asked for, Catches::POST_TYPE or
	 *                              Sessions::POST_TYPE, or '' for either.
	 * @return int The record's ID, or 0 if the file belongs to none, or to none of that kind.
	 */
	public static function record_of( int $attachment_id, string $post_type = '' ): int {
		$parent_id = (int) wp_get_post_parent_id( $attachment_id );
		if ( $parent_id && 'attachment' === get_post_type( $parent_id ) ) {
			$parent_id = (int) wp_get_post_parent_id( $parent_id );
		}
		// get_post_type( 0 ) would be the global post's.
		$record_type = $parent_id ? get_post_type( $parent_id ) : false;

		return in_array( $record_type, self::RECORD_TYPES, true ) && ( '' === $post_type || $post_type === $record_type ) ? $parent_id : 0;
	}

	/**
	 * Stores a record's files in order, and keeps a catch's cover, WordPress's featured image, as
	 * its first photo, skipping videos, or its first video's poster when it has no photo. A
	 * session's cover is the one the angler picks (Sessions).
	 *
	 * @param int   $record_id The catch's or session's ID.
	 * @param int[] $files     Its files' attachment IDs, in order.
	 */
	private static function store( int $record_id, array $files ): void {
		if ( $files ) {
			update_post_meta( $record_id, self::MEDIA_KEY, implode( ',', $files ) );
		} else {
			delete_post_meta( $record_id, self::MEDIA_KEY );
		}
		if ( Catches::POST_TYPE !== get_post_type( $record_id ) ) {
			return;
		}

		$photos  = array_filter( $files, 'wp_attachment_is_image' );
		$posters = array_filter( array_map( array( Videos::class, 'poster_of' ), $files ) );
		$cover   = $photos ? reset( $photos ) : reset( $posters );
		if ( $cover ) {
			set_post_thumbnail( $record_id, $cover );
		} else {
			delete_post_thumbnail( $record_id );
		}
	}

	/**
	 * A record's files with others added among them in the order taken: each goes before the
	 * first of them taken after it, or last when none was or it has no capture moment.
	 *
	 * @param int[] $files The record's files, in order.
	 * @param int[] $added The files added, in order.
	 * @return int[] The files, in order.
	 */
	private static function in_order_taken( array $files, array $added ): array {
		$order = array_values( $files );
		foreach ( $added as $attachment_id ) {
			$moment = Media_Pipeline::facts( $attachment_id )->capture_moment ?? '';
			$at     = count( $order );
			foreach ( $order as $i => $other_id ) {
				$other = Media_Pipeline::facts( $other_id )->capture_moment ?? '';
				if ( '' !== $moment && '' !== $other && $other > $moment ) {
					$at = $i;
					break;
				}
			}
			array_splice( $order, $at, 0, array( $attachment_id ) );
		}

		return $order;
	}

	/**
	 * A record's files as stored, in order, those no longer its own included.
	 *
	 * @param int $record_id The catch's or session's ID.
	 * @return int[] Their attachment IDs.
	 */
	private static function stored( int $record_id ): array {
		return array_map( 'intval', explode( ',', (string) get_post_meta( $record_id, self::MEDIA_KEY, true ) ) );
	}

	/**
	 * A record's own files among some: attachments whose parent is the record, in the order given.
	 *
	 * @param int   $record_id      The catch's or session's ID.
	 * @param int[] $attachment_ids The files' attachment IDs.
	 * @return int[] The record's own.
	 */
	private static function own_among( int $record_id, array $attachment_ids ): array {
		return array_values(
			array_filter(
				$attachment_ids,
				static fn( int $attachment_id ): bool => $attachment_id > 0 && 'attachment' === get_post_type( $attachment_id ) && wp_get_post_parent_id( $attachment_id ) === $record_id
			)
		);
	}
}
