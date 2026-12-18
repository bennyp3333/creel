<?php
/**
 * Public_Terms class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * WordPress's own public outputs see the terms of a public taxonomy, locations or species, only as
 * Public_View gives them. A term the public can't see is "not found" at every address that names
 * it (its page, its feeds, and any list filtered by it), and lists of terms (Tag Cloud, Terms List,
 * Terms Query and the like), sitemaps and the search route leave it out. The taxonomy decides
 * which of its terms the public sees; what happens to the others is the same for each. Plugin::boot()
 * hooks one for each public taxonomy.
 *
 * It applies only to public outputs (Public_View::is_public_output()): wp-admin, WP-CLI, WP-Cron,
 * XML-RPC and creel's editor routes see every term as it is, so nothing that edits a journal loses
 * one.
 */
final class Public_Terms {

	/**
	 * The terms of a taxonomy and the rule for which the public sees.
	 *
	 * @param string        $taxonomy       The taxonomy.
	 * @param string        $every_term_arg The argument that has get_terms() list every term, seen
	 *                                      or not.
	 * @param \Closure      $shown_ids      The terms the public sees: given some terms' IDs, or null
	 *                                      for every term, gives those it sees (int[]).
	 * @param \Closure|null $moved_to       Where an address naming no term leads now, if anywhere:
	 *                                      given the address's slug, gives a term's ID or null.
	 */
	public function __construct(
		private readonly string $taxonomy,
		private readonly string $every_term_arg,
		private readonly \Closure $shown_ids,
		private readonly ?\Closure $moved_to = null,
	) {}

	/**
	 * Locations: the public sees one once it shows where one of its published catches or sessions
	 * was made (Public_View::location()).
	 */
	public static function locations(): self {
		return new self(
			Locations::TAXONOMY,
			Locations::EVERY_LOCATION,
			static fn( ?array $among ): array => Public_View::shown_location_ids( $among ),
		);
	}

	/**
	 * Species: the public sees one once one of its catches is published (Public_View::species()). A
	 * merged species' address leads to the species it was merged into, which
	 * Species_Visibility::redirect_merged_addresses() redirects to.
	 */
	public static function species(): self {
		return new self(
			Species::TAXONOMY,
			Species::EVERY_SPECIES,
			static fn( ?array $among ): array => Public_View::shown_species_ids( $among ),
			static fn( string $slug ): ?int => Species::moved_to( $slug ),
		);
	}

	/**
	 * Answers "not found" at any address that names a term the public can't see, with no word of
	 * the term. An address naming no term is refused too, unless it leads to a term the public
	 * sees. Hooked to request.
	 *
	 * @param array<string, mixed> $query_vars The request's query variables.
	 * @return array<string, mixed> The query variables, or a "not found" for one naming such a term.
	 */
	public function refuse_unseen_addresses( array $query_vars ): array {
		if ( is_admin() ) {
			return $query_vars;
		}

		$term_ids = array();
		foreach ( $this->named_slugs( $query_vars ) as $slug ) {
			$slug    = sanitize_title_for_query( $slug );
			$term    = get_term_by( 'slug', $slug, $this->taxonomy );
			$term_id = $term instanceof \WP_Term ? $term->term_id : ( $this->moved_to ? ( $this->moved_to )( $slug ) : null );
			if ( ! $term_id ) {
				return array( 'error' => '404' );
			}
			$term_ids[] = $term_id;
		}

		if ( $term_ids && array_diff( $term_ids, ( $this->shown_ids )( $term_ids ) ) ) {
			return array( 'error' => '404' );
		}

		return $query_vars;
	}

	/**
	 * Leaves the terms the public can't see out of WordPress's term queries, whatever lists them:
	 * the Tag Cloud, Terms List and Terms Query blocks, sitemaps, the search route, and lookups by
	 * name. Hooked to terms_clauses.
	 *
	 * A record's own terms (object_ids) are read as they are, since WordPress caches them for every
	 * later reader: what a record shows of them is the taxonomy's own concern. So are WordPress's
	 * lookups of one term or a few (get all): term_exists(), get_term_by() and tax queries' own
	 * lookups, which saving a record depends on, and which list nothing.
	 *
	 * @param array<string, string> $clauses    The query's SQL clauses.
	 * @param string[]|null         $taxonomies The taxonomies asked for, or null for any.
	 * @param array<string, mixed>  $args       The query's arguments.
	 * @return array<string, string> The clauses.
	 */
	public function leave_unseen_out_of_term_queries( array $clauses, ?array $taxonomies, array $args ): array {
		if ( ( $taxonomies && ! in_array( $this->taxonomy, $taxonomies, true ) )
			|| ! empty( $args['object_ids'] )
			|| 'all' === ( $args['get'] ?? '' )
			|| ! empty( $args[ $this->every_term_arg ] )
			|| ! Public_View::is_public_output() ) {
			return $clauses;
		}

		$unseen = $this->unseen_ids();
		if ( $unseen ) {
			$clauses['where'] .= ' AND t.term_id NOT IN (' . implode( ',', array_map( 'intval', $unseen ) ) . ')';
		}

		return $clauses;
	}

	/**
	 * The terms the public can't see.
	 *
	 * @return int[] Their term IDs.
	 */
	public function unseen_ids(): array {
		$term_ids = get_terms(
			array(
				'taxonomy'            => $this->taxonomy,
				'hide_empty'          => false,
				'fields'              => 'ids',
				$this->every_term_arg => true,
			)
		);

		return is_array( $term_ids ) ? array_values( array_diff( array_map( 'intval', $term_ids ), ( $this->shown_ids )( null ) ) ) : array();
	}

	/**
	 * The slugs a request's query variables name: by the taxonomy's own variable, or by the
	 * taxonomy and term. A variable can name several, as a,b or a+b.
	 *
	 * @param array<string, mixed> $query_vars The query variables.
	 * @return string[]
	 */
	public function named_slugs( array $query_vars ): array {
		$named = array();
		if ( isset( $query_vars[ $this->taxonomy ] ) ) {
			$named = array_merge( $named, (array) $query_vars[ $this->taxonomy ] );
		}
		if ( isset( $query_vars['taxonomy'], $query_vars['term'] ) && $this->taxonomy === $query_vars['taxonomy'] ) {
			$named = array_merge( $named, (array) $query_vars['term'] );
		}

		return preg_split( '/[,+\s]+/', implode( ',', array_map( 'strval', $named ) ), -1, PREG_SPLIT_NO_EMPTY );
	}
}
