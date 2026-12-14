<?php
/**
 * Public_Locations class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * WordPress's own public outputs see locations only as Public_View gives them: a location's page,
 * its feeds, the terms a catch shows (the Post Terms block, post classes), lists of terms (Tag
 * Cloud, Terms List, Terms Query and the like) and sitemaps. A Hidden location's name, and the
 * location of a catch that hides where it was made, appear in none of them.
 *
 * It applies only to public outputs: pages, feeds and sitemaps, and REST routes other than those
 * that answer only creel's editors. wp-admin, WP-CLI, WP-Cron, XML-RPC and creel's editor routes
 * see every location as it is, so nothing that edits a journal loses one.
 */
final class Public_Locations {

	/**
	 * Answers "not found" at any address that names a location the public can't see: its page, its
	 * feeds, and any list filtered by it, with no word of the location. Hooked to request.
	 *
	 * @param array<string, mixed> $query_vars The request's query variables.
	 * @return array<string, mixed> The query variables, or a "not found" for one naming such a location.
	 */
	public static function refuse_unseen_addresses( array $query_vars ): array {
		if ( is_admin() ) {
			return $query_vars;
		}

		$named = array();
		if ( isset( $query_vars[ Locations::TAXONOMY ] ) ) {
			$named = array_merge( $named, (array) $query_vars[ Locations::TAXONOMY ] );
		}
		if ( Locations::TAXONOMY === ( $query_vars['taxonomy'] ?? '' ) && isset( $query_vars['term'] ) ) {
			$named = array_merge( $named, (array) $query_vars['term'] );
		}

		// A query variable can name several locations, as a,b or a+b.
		$slugs = preg_split( '/[,+\s]+/', implode( ',', array_map( 'strval', $named ) ), -1, PREG_SPLIT_NO_EMPTY );
		foreach ( $slugs as $slug ) {
			$location = get_term_by( 'slug', sanitize_title_for_query( $slug ), Locations::TAXONOMY );
			if ( ! $location instanceof \WP_Term || ! Public_View::location( $location->term_id ) ) {
				return array( 'error' => '404' );
			}
		}

		return $query_vars;
	}

	/**
	 * Keeps WordPress's lists filtered by location, such as a location's page and feed or a Query
	 * Loop block, to catches that show where they were made: none that hides it, and none at a
	 * location the public can't see. Being listed there never tells where a catch was made. Hooked
	 * to pre_get_posts.
	 *
	 * @param \WP_Query $query The query, about to run.
	 */
	public static function leave_hidden_catches_out_of_lists( \WP_Query $query ): void {
		if ( $query->get( 'suppress_filters' ) || ! self::is_public_output() || ! $query->tax_query instanceof \WP_Tax_Query || ! self::names_a_location( $query->tax_query->queries ) ) {
			return;
		}

		$meta_query = $query->get( 'meta_query' );
		$query->set( 'meta_query', array( ...( $meta_query ? array( $meta_query ) : array() ), Catches::not_hidden_by_own_level() ) );

		$unseen = self::unseen_location_ids();
		if ( $unseen ) {
			$tax_query = $query->get( 'tax_query' );
			$query->set(
				'tax_query',
				array(
					...( $tax_query ? array( $tax_query ) : array() ),
					array(
						'taxonomy' => Locations::TAXONOMY,
						'terms'    => $unseen,
						'operator' => 'NOT IN',
					),
				)
			);
		}
	}

	/**
	 * Gives a record's location as Public_View gives it, wherever WordPress shows a record's terms,
	 * such as the Post Terms block and the classes of a post in a list. Hooked to get_the_terms.
	 *
	 * @param \WP_Term[]|false|\WP_Error $terms    The terms WordPress found.
	 * @param int                        $post_id  The record's ID.
	 * @param string                     $taxonomy The taxonomy.
	 * @return \WP_Term[]|false|\WP_Error The terms to show.
	 */
	public static function show_records_locations( array|false|\WP_Error $terms, int $post_id, string $taxonomy ): array|false|\WP_Error {
		if ( Locations::TAXONOMY !== $taxonomy || ! is_array( $terms ) || ! self::is_public_output() ) {
			return $terms;
		}

		$location = match ( get_post_type( $post_id ) ) {
			Catches::POST_TYPE  => Public_View::catch( $post_id )?->location,
			Sessions::POST_TYPE => Public_View::session( $post_id )?->location,
			default             => null,
		};

		return $location ? array( $location ) : false;
	}

	/**
	 * Leaves the locations the public can't see out of WordPress's term queries, whatever lists them:
	 * the Tag Cloud, Terms List and Terms Query blocks, sitemaps, the search route, and lookups by
	 * name. Hooked to terms_clauses.
	 *
	 * A record's own terms (object_ids) are read as they are, since WordPress caches them for every
	 * later reader; showing them goes through show_records_locations(). So are WordPress's lookups
	 * of one term or a few (get all): term_exists(), get_term_by() and tax queries' own lookups,
	 * which saving a record depends on, and which list nothing.
	 *
	 * @param array<string, string> $clauses    The query's SQL clauses.
	 * @param string[]|null         $taxonomies The taxonomies asked for, or null for any.
	 * @param array<string, mixed>  $args       The query's arguments.
	 * @return array<string, string> The clauses.
	 */
	public static function leave_unseen_out_of_term_queries( array $clauses, ?array $taxonomies, array $args ): array {
		if ( ( $taxonomies && ! in_array( Locations::TAXONOMY, $taxonomies, true ) )
			|| ! empty( $args['object_ids'] )
			|| 'all' === ( $args['get'] ?? '' )
			|| ! empty( $args[ Locations::EVERY_LOCATION ] )
			|| ! self::is_public_output() ) {
			return $clauses;
		}

		$unseen = self::unseen_location_ids();
		if ( $unseen ) {
			$clauses['where'] .= ' AND t.term_id NOT IN (' . implode( ',', array_map( 'intval', $unseen ) ) . ')';
		}

		return $clauses;
	}

	/**
	 * Whether what's being made is a public output, which shows locations only as Public_View gives
	 * them: not wp-admin, WP-CLI, WP-Cron, XML-RPC or a REST route that answers only creel's editors.
	 */
	private static function is_public_output(): bool {
		return ! is_admin()
			&& ! wp_doing_cron()
			&& ! ( defined( 'WP_CLI' ) && WP_CLI )
			&& ! ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST )
			&& ! Rest_Lockdown::is_answering_editors();
	}

	/**
	 * Whether a tax query, or any query nested in it, asks about locations.
	 *
	 * @param array<int|string, mixed> $queries The tax query's clauses, as WP_Tax_Query holds them.
	 */
	private static function names_a_location( array $queries ): bool {
		foreach ( $queries as $clause ) {
			if ( ! is_array( $clause ) ) {
				continue;
			}
			if ( Locations::TAXONOMY === ( $clause['taxonomy'] ?? '' ) || ( ! isset( $clause['taxonomy'] ) && self::names_a_location( $clause ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The locations the public can't see.
	 *
	 * @return int[] Their term IDs.
	 */
	private static function unseen_location_ids(): array {
		$every = get_terms(
			array(
				'taxonomy'                => Locations::TAXONOMY,
				'hide_empty'              => false,
				'fields'                  => 'ids',
				Locations::EVERY_LOCATION => true,
			)
		);

		return is_array( $every ) ? array_values( array_diff( array_map( 'intval', $every ), Public_View::shown_location_ids() ) ) : array();
	}
}
