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
 * WordPress's own public outputs see species only as Public_View gives them: a species exists
 * publicly once a catch of it is published. Until then its page and its feeds are "not found",
 * and lists of terms (Tag Cloud, Terms List, Terms Query and the like), sitemaps and the search
 * route leave it out. A merged species' page address redirects to the page of the species it was
 * merged into.
 *
 * It applies only to public outputs (Public_View::is_public_output()): wp-admin, WP-CLI, WP-Cron,
 * XML-RPC and creel's editor routes see every species as it is. A species photo is the exception:
 * its status is private everywhere unless a species the public sees has it, and editors can read
 * private files.
 */
final class Species_Visibility {

	/**
	 * Answers "not found" at any address that names a species the public can't see: its page, its
	 * feeds, and any list filtered by it, with no word of the species. A merged species' address is
	 * left for redirect_merged_addresses(). Hooked to request.
	 *
	 * @param array<string, mixed> $query_vars The request's query variables.
	 * @return array<string, mixed> The query variables, or a "not found" for one naming such a species.
	 */
	public static function refuse_unseen_addresses( array $query_vars ): array {
		if ( is_admin() ) {
			return $query_vars;
		}

		foreach ( self::named_slugs( $query_vars ) as $slug ) {
			$species = get_term_by( 'slug', sanitize_title_for_query( $slug ), Species::TAXONOMY );
			$seen    = $species instanceof \WP_Term
				? Public_View::species( $species->term_id )
				: self::moved_to( $slug );
			if ( ! $seen ) {
				return array( 'error' => '404' );
			}
		}

		return $query_vars;
	}

	/**
	 * Redirects the page address, or a feed's, of a species merged into another to the same address
	 * of the species it was merged into, once the public sees it. Hooked to template_redirect.
	 */
	public static function redirect_merged_addresses(): void {
		global $wp;

		$slugs = self::named_slugs( $wp->query_vars );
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
	 * Leaves the species the public can't see out of WordPress's term queries, whatever lists them:
	 * the Tag Cloud, Terms List and Terms Query blocks, sitemaps, the search route, and lookups by
	 * name. Hooked to terms_clauses.
	 *
	 * A record's own terms (object_ids) are read as they are, since WordPress caches them for every
	 * later reader, and a published catch's species is one the public sees. So are WordPress's
	 * lookups of one term or a few (get all), which saving a record depends on, and which list
	 * nothing.
	 *
	 * @param array<string, string> $clauses    The query's SQL clauses.
	 * @param string[]|null         $taxonomies The taxonomies asked for, or null for any.
	 * @param array<string, mixed>  $args       The query's arguments.
	 * @return array<string, string> The clauses.
	 */
	public static function leave_unseen_out_of_term_queries( array $clauses, ?array $taxonomies, array $args ): array {
		if ( ( $taxonomies && ! in_array( Species::TAXONOMY, $taxonomies, true ) )
			|| ! empty( $args['object_ids'] )
			|| 'all' === ( $args['get'] ?? '' )
			|| ! empty( $args[ Species::EVERY_SPECIES ] )
			|| ! Public_View::is_public_output() ) {
			return $clauses;
		}

		$every  = get_terms(
			array(
				'taxonomy'             => Species::TAXONOMY,
				'hide_empty'           => false,
				'fields'               => 'ids',
				Species::EVERY_SPECIES => true,
			)
		);
		$unseen = is_array( $every ) ? array_diff( array_map( 'intval', $every ), Public_View::shown_species_ids() ) : array();
		if ( $unseen ) {
			$clauses['where'] .= ' AND t.term_id NOT IN (' . implode( ',', array_map( 'intval', $unseen ) ) . ')';
		}

		return $clauses;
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

	/**
	 * The species slugs a request's query variables name: by the species' own variable, or by the
	 * taxonomy and term. A variable can name several, as a,b or a+b.
	 *
	 * @param array<string, mixed> $query_vars The query variables.
	 * @return string[]
	 */
	private static function named_slugs( array $query_vars ): array {
		$named = array();
		if ( isset( $query_vars[ Species::TAXONOMY ] ) ) {
			$named = array_merge( $named, (array) $query_vars[ Species::TAXONOMY ] );
		}
		if ( Species::TAXONOMY === ( $query_vars['taxonomy'] ?? '' ) && isset( $query_vars['term'] ) ) {
			$named = array_merge( $named, (array) $query_vars['term'] );
		}

		return preg_split( '/[,+\s]+/', implode( ',', array_map( 'strval', $named ) ), -1, PREG_SPLIT_NO_EMPTY );
	}
}
