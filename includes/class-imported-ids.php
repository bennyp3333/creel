<?php
/**
 * Imported_Ids class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * Where an import put each record of the old site: its posts' and terms' IDs here, by their IDs
 * there. A record that didn't come across has none. Pure.
 */
final class Imported_Ids {

	/**
	 * Holds where the records went.
	 *
	 * @param array<int, int> $posts      Posts' IDs here, by their IDs on the old site.
	 * @param array<int, int> $terms      Terms' IDs here, by their IDs on the old site.
	 * @param array<int, int> $featured_images The featured image the file gave each post the import
	 *                                    wrote, by its ID on the old site, by the post's ID here.
	 */
	public function __construct(
		private readonly array $posts,
		private readonly array $terms = array(),
		private readonly array $featured_images = array(),
	) {}

	/**
	 * The featured image the file gave a post the import wrote, such as a record's cover or a
	 * video's poster. The importer leaves one that didn't come across pointing at the old site's.
	 *
	 * @param int $post_id The post's ID here.
	 * @return int The image's ID here, or 0 if it had none or it didn't come across.
	 */
	public function featured_image( int $post_id ): int {
		return $this->post( $this->featured_images[ $post_id ] ?? 0 );
	}

	/**
	 * A post's ID here.
	 *
	 * @param int $old Its ID on the old site.
	 * @return int Its ID here, or 0 if it didn't come across.
	 */
	public function post( int $old ): int {
		return $this->posts[ $old ] ?? 0;
	}

	/**
	 * Posts' IDs here, in the order given, leaving out those that didn't come across.
	 *
	 * @param int[] $old Their IDs on the old site.
	 * @return int[]
	 */
	public function posts( array $old ): array {
		return array_values( array_filter( array_map( array( $this, 'post' ), $old ) ) );
	}

	/**
	 * A term's ID here.
	 *
	 * @param int $old Its ID on the old site.
	 * @return int Its ID here, or 0 if it didn't come across.
	 */
	public function term( int $old ): int {
		return $this->terms[ $old ] ?? 0;
	}
}
