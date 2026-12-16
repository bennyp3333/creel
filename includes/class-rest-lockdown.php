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
	 * For each REST request being answered, innermost last, whether it answers only creel's editors.
	 * A response embeds other requests, each answered in turn.
	 *
	 * @var bool[]
	 */
	private static array $answering = array();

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
	 * Leaves the files of creel's records, such as catches' photos and their videos' posters, and
	 * species' photos out of WordPress's media route, for everyone: they're seen on their records'
	 * pages, and edited on their records' screens. Hooked to rest_attachment_query.
	 *
	 * @param array<string, mixed> $query_args The media route's query.
	 * @return array<string, mixed> The query.
	 */
	public static function leave_out_of_media_list( array $query_args ): array {
		$records = get_posts(
			array(
				'post_type'      => self::post_types(),
				'post_status'    => array_values( get_post_stati() ),
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		if ( $records ) {
			// A video's poster is the video's own file.
			$videos                            = get_posts(
				array(
					'post_type'       => 'attachment',
					'post_mime_type'  => 'video',
					'post_status'     => 'any',
					'post_parent__in' => $records,
					'posts_per_page'  => -1,
					'fields'          => 'ids',
					'no_found_rows'   => true,
				)
			);
			$query_args['post_parent__not_in'] = array( ...(array) ( $query_args['post_parent__not_in'] ?? array() ), ...$records, ...$videos );
		}
		$species_photos = Species::photo_ids();
		if ( $species_photos ) {
			$query_args['post__not_in'] = array( ...(array) ( $query_args['post__not_in'] ?? array() ), ...$species_photos );
		}

		return $query_args;
	}

	/**
	 * Leaves comments on creel's records, such as catches and fishing sessions, out of WordPress's
	 * comments route, for everyone: they're seen on their records' pages, and moderated on
	 * wp-admin's Comments screen. Hooked to rest_comment_query.
	 *
	 * @param array<string, mixed> $query_args The comments route's query.
	 * @return array<string, mixed> The query.
	 */
	public static function leave_out_of_comment_list( array $query_args ): array {
		// WordPress's comment query takes only the post types to keep.
		$query_args['post_type'] = array_values( array_diff( empty( $query_args['post_type'] ) ? get_post_types() : (array) $query_args['post_type'], self::post_types() ) );

		return $query_args;
	}

	/**
	 * Lets only the editors of a creel record read its files through WordPress's media route,
	 * where WordPress would let anyone read the files of a published record, and so a species'
	 * photo. Hooked to
	 * rest_request_before_callbacks.
	 *
	 * @param mixed            $response The response so far, passed through.
	 * @param array            $handler  The route's handler.
	 * @param \WP_REST_Request $request  The request.
	 * @return mixed The response, or why the request is refused.
	 */
	public static function refuse_media_to_non_editors( mixed $response, array $handler, \WP_REST_Request $request ): mixed {
		$callback = $handler['callback'] ?? null;
		if ( is_wp_error( $response ) || ! is_array( $callback ) || ! $callback[0] instanceof \WP_REST_Attachments_Controller || 'get_item' !== $callback[1] ) {
			return $response;
		}

		$parent = (int) wp_get_post_parent_id( (int) $request['id'] );
		// A video's poster is the video's own file. A file with no record (get_post_type( 0 ) would
		// be the global post's) may be a species' photo.
		$owner  = $parent && 'attachment' === get_post_type( $parent ) ? (int) wp_get_post_parent_id( $parent ) : $parent;
		$record = $owner ? (string) get_post_type( $owner ) : '';
		if ( ! $owner && in_array( (int) $request['id'], Species::photo_ids(), true ) ) {
			$record = Species::TAXONOMY;
		}
		if ( ! $record || ! self::is_creel_type( $record ) || Permissions::is_editor_of( $record ) ) {
			return $response;
		}

		return new \WP_Error(
			'rest_forbidden',
			__( 'Only the journal\'s editors can see this.', 'creel' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}

	/**
	 * Notes when WordPress starts answering a REST request, and whether the route answers only
	 * creel's editors: creel's own routes but the public likes routes, and the routes of creel's
	 * types. Hooked to rest_request_before_callbacks.
	 *
	 * @param mixed            $response The response so far, passed through.
	 * @param array            $handler  The route's handler.
	 * @param \WP_REST_Request $request  The request.
	 * @return mixed The response, unchanged.
	 */
	public static function note_answer_start( mixed $response, array $handler, \WP_REST_Request $request ): mixed {
		$controller        = is_array( $handler['callback'] ?? null ) ? $handler['callback'][0] : null;
		self::$answering[] = $controller instanceof Editors_Only_Posts_Controller
			|| $controller instanceof Editors_Only_Terms_Controller
			|| ( str_starts_with( $request->get_route(), '/' . Upload_Routes::REST_NAMESPACE . '/' ) && ! Like_Routes::is_route( $request->get_route() ) );

		return $response;
	}

	/**
	 * Notes when WordPress has answered a REST request. Hooked to rest_request_after_callbacks.
	 *
	 * @param mixed $response The response, passed through.
	 * @return mixed The response, unchanged.
	 */
	public static function note_answer_end( mixed $response ): mixed {
		array_pop( self::$answering );

		return $response;
	}

	/**
	 * Whether the REST request being answered is to a route that answers only creel's editors, which
	 * read and write records as they are, rather than as the public sees them.
	 */
	public static function is_answering_editors(): bool {
		return (bool) end( self::$answering );
	}

	/**
	 * Whether a REST request is being answered, by any route: what's drawn now is data for a
	 * program, not a page for a reader.
	 */
	public static function is_answering_rest(): bool {
		return (bool) self::$answering || wp_is_serving_rest_request();
	}

	/**
	 * creel's post types.
	 *
	 * @return string[]
	 */
	private static function post_types(): array {
		return array_values( array_filter( get_post_types(), static fn( string $type ): bool => self::is_creel_type( $type ) ) );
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
