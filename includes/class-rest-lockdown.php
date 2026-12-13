<?php
/**
 * Rest_Lockdown class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * Visitors get pages, not data. WordPress's REST routes for creel's records answer only creel's
 * editors, so the pages are the only public output the privacy rules have to get right.
 *
 * The types locked are creel's post types and taxonomies, whose names start with creel_. Each is
 * locked as it's registered, so a type added later gets the same treatment without asking for it,
 * and one registered without creel's permissions answers no one (Permissions::is_editor_of()).
 * They're also left out of WordPress's search route and of the REST links in page heads.
 */
final class Rest_Lockdown {

	/**
	 * What the names of creel's post types and taxonomies start with.
	 */
	private const PREFIX = 'creel_';

	/**
	 * Gives each of creel's post types a REST route that answers only its editors. Hooked to
	 * register_post_type_args.
	 *
	 * @param array<string, mixed> $args      The post type's settings.
	 * @param string               $post_type The post type's name.
	 * @return array<string, mixed> The settings.
	 */
	public static function lock_post_type( array $args, string $post_type ): array {
		if ( self::is_creel_type( $post_type ) ) {
			$args['rest_controller_class'] = Editors_Only_Posts_Controller::class;
		}

		return $args;
	}

	/**
	 * Gives each of creel's taxonomies a REST route that answers only its editors. Hooked to
	 * register_taxonomy_args.
	 *
	 * @param array<string, mixed> $args     The taxonomy's settings.
	 * @param string               $taxonomy The taxonomy's name.
	 * @return array<string, mixed> The settings.
	 */
	public static function lock_taxonomy( array $args, string $taxonomy ): array {
		if ( self::is_creel_type( $taxonomy ) ) {
			$args['rest_controller_class'] = Editors_Only_Terms_Controller::class;
		}

		return $args;
	}

	/**
	 * Leaves out the link to a record's REST route that WordPress puts in the head (and HTTP
	 * headers) of the record's page, when the record is one of creel's. Hooked to
	 * rest_queried_resource_route.
	 *
	 * @param string $route The route of the page's record, or ''.
	 * @return string The route, or '' for one of creel's records.
	 */
	public static function leave_out_of_head_links( string $route ): string {
		$shown = get_queried_object();
		if ( ( $shown instanceof \WP_Post && self::is_creel_type( $shown->post_type ) ) || ( $shown instanceof \WP_Term && self::is_creel_type( $shown->taxonomy ) ) ) {
			return '';
		}

		return $route;
	}

	/**
	 * Leaves creel's post types out of WordPress's search route, except for their editors, whose
	 * link picker finds records there. Hooked to rest_post_search_query.
	 *
	 * @param array<string, mixed> $query_args The search's query.
	 * @return array<string, mixed> The query.
	 */
	public static function leave_out_of_post_search( array $query_args ): array {
		$query_args['post_type'] = self::searchable( (array) $query_args['post_type'] );
		if ( ! $query_args['post_type'] ) {
			// With no post type left, WordPress would search posts, so the search finds nothing instead.
			$query_args['post__in'] = array( 0 );
		}

		return $query_args;
	}

	/**
	 * Leaves creel's taxonomies out of WordPress's search route, except for their editors. Hooked
	 * to rest_term_search_query.
	 *
	 * @param array<string, mixed> $query_args The search's query.
	 * @return array<string, mixed> The query. WordPress finds nothing when no taxonomy is left.
	 */
	public static function leave_out_of_term_search( array $query_args ): array {
		$query_args['taxonomy'] = self::searchable( (array) $query_args['taxonomy'] );

		return $query_args;
	}

	/**
	 * The post types or taxonomies the signed-in user may search: all but those of creel's they
	 * aren't an editor of.
	 *
	 * @param string[] $types The post types' or taxonomies' names.
	 * @return string[]
	 */
	private static function searchable( array $types ): array {
		return array_values( array_filter( $types, static fn( string $type ): bool => ! self::is_creel_type( $type ) || Permissions::is_editor_of( $type ) ) );
	}

	/**
	 * Whether a post type or taxonomy is one of creel's.
	 *
	 * @param string $name The post type's or taxonomy's name.
	 */
	private static function is_creel_type( string $name ): bool {
		return str_starts_with( $name, self::PREFIX );
	}
}
