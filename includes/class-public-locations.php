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
 * What WordPress's own public outputs show of records' locations: the terms a catch or session
 * shows (the Post Terms block, post classes) and the catches listed by location. The location of a
 * catch that hides where it was made appears in neither. Public_Terms keeps the locations the
 * public can't see out of every output.
 *
 * It applies only to public outputs: pages, feeds and sitemaps, and REST routes other than those
 * that answer only creel's editors. wp-admin, WP-CLI, WP-Cron, XML-RPC and creel's editor routes
 * see every location as it is, so nothing that edits a journal loses one.
 */
final class Public_Locations {

	/**
	 * Keeps WordPress's lists filtered by location, such as a location's page and feed or a Query
	 * Loop block, to catches that show where they were made: none that hides it, and none at a
	 * location the public can't see. Being listed there never tells where a catch was made. Hooked
	 * to pre_get_posts.
	 *
	 * @param \WP_Query $query The query, about to run.
	 */
	public static function leave_hidden_catches_out_of_lists( \WP_Query $query ): void {
		if ( $query->get( 'suppress_filters' ) || ! Public_View::is_public_output() || ! $query->tax_query instanceof \WP_Tax_Query || ! self::names_a_location( $query->tax_query->queries ) ) {
			return;
		}

		$meta_query = $query->get( 'meta_query' );
		$query->set( 'meta_query', array( ...( $meta_query ? array( $meta_query ) : array() ), Catches::not_hidden_by_own_level() ) );

		$unseen = Public_Terms::locations()->unseen_ids();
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
		if ( Locations::TAXONOMY !== $taxonomy || ! is_array( $terms ) || ! Public_View::is_public_output() ) {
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
}
