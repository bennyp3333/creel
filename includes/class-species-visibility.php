<?php
/**
 * Species_Visibility class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * What only species add to Public_Terms' rule: a merged species' page address redirects to the
 * page of the species it was merged into, and a species photo is private unless a species the
 * public sees has it. A photo's status is private everywhere, not only in public outputs, since
 * editors can read private files.
 */
final class Species_Visibility {

	/**
	 * Redirects the page address, or a feed's, of a species merged into another to the same address
	 * of the species it was merged into, once the public sees it. Hooked to template_redirect.
	 */
	public static function redirect_merged_addresses(): void {
		global $wp;

		$slugs = Public_Terms::species()->named_slugs( $wp->query_vars );
		if ( 1 !== count( $slugs ) || get_term_by( 'slug', sanitize_title_for_query( $slugs[0] ), Species::TAXONOMY ) ) {
			return;
		}
		$species = self::moved_to( $slugs[0] );
		if ( ! $species ) {
			return;
		}

		$feed = (string) get_query_var( 'feed' );
		wp_safe_redirect(
			is_feed()
				? get_term_feed_link( $species->id, Species::TAXONOMY, 'feed' === $feed ? '' : $feed )
				: get_term_link( $species->id, Species::TAXONOMY ),
			301
		);
		exit;
	}

	/**
	 * Keeps a species photo (Species::mark_as_photo()) private unless a species the public sees has
	 * it, wherever WordPress asks a file's status, such as for its attachment page: a file with no
	 * record of its own would be taken for published. One that no species has any more, or that was
	 * uploaded for a species never saved with it, stays private. Files of records, such as a
	 * catch's, are left alone. Hooked to get_post_status.
	 *
	 * @param string   $status The status WordPress gives the file.
	 * @param \WP_Post $post   The file, or another post.
	 * @return string The status.
	 */
	public static function status_of_photo( string $status, \WP_Post $post ): string {
		if ( 'attachment' !== $post->post_type || 'inherit' !== $post->post_status || $post->post_parent ) {
			return $status;
		}

		$species_ids = Species::with_photo( $post->ID );
		if ( null === $species_ids ) {
			return $status;
		}

		return $species_ids && Public_View::shown_species_ids( $species_ids ) ? $status : 'private';
	}

	/**
	 * The species a merged species' address now leads to, if the public sees it.
	 *
	 * @param string $slug The address's species slug.
	 */
	private static function moved_to( string $slug ): ?Public_Species {
		$species_id = Species::moved_to( sanitize_title_for_query( $slug ) );

		return $species_id ? Public_View::species( $species_id ) : null;
	}
}
