<?php
/**
 * Session_Rest class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * creel's fields on WordPress's own REST route for fishing sessions (/wp/v2/sessions), and the
 * publish rule there.
 *
 * WordPress's route writes the session's post (its story is the content, its picked cover the
 * featured image) and its location. creel adds the session's other fields, its location by name,
 * and what the session editor shows read-only, declares them to the data layer before WordPress
 * saves, and refuses to publish a session without a date.
 */
final class Session_Rest {

	/**
	 * Registers creel's fields on the sessions route. Hooked to rest_api_init.
	 */
	public static function register_fields(): void {
		register_rest_field(
			Sessions::POST_TYPE,
			'location_name',
			array(
				'get_callback' => static function ( array $item ): string {
					$location = Sessions::get( (int) $item['id'] )->location;

					return $location ? Locations::plain_name( $location ) : '';
				},
				'schema'       => array(
					'description' => __( 'The session\'s location by its name, as typed: one of the locations, or a new name, which adds a location. Empty for none.', 'creel' ),
					'type'        => 'string',
					// A Hidden location's name too, so only for those who edit the session.
					'context'     => array( 'edit' ),
					'arg_options' => array(
						// The type first, then the name, once the value is text.
						'validate_callback' => static function ( mixed $value, \WP_REST_Request $request, string $param ): true|\WP_Error {
							$valid = rest_validate_request_arg( $value, $request, $param );

							return is_wp_error( $valid ) ? $valid : Sessions::validate( array( 'location' => $value ) );
						},
					),
				),
			)
		);

		foreach ( self::read_only_fields() as $field => $field_info ) {
			register_rest_field(
				Sessions::POST_TYPE,
				$field,
				array(
					'get_callback' => $field_info['get'],
					'schema'       => $field_info['schema'] + array(
						'context'  => array( 'edit' ),
						'readonly' => true,
					),
				)
			);
		}

		foreach ( self::fields() as $field => $schema ) {
			register_rest_field(
				Sessions::POST_TYPE,
				$field,
				array(
					'get_callback' => static fn( array $item ): string => 'private_note' === $field
						? Sessions::private_note( (int) $item['id'] )
						: Sessions::get( (int) $item['id'] )->{$field},
					'schema'       => $schema + array(
						'context'     => array( 'view', 'edit' ),
						'arg_options' => array(
							'validate_callback' => static fn( mixed $value ): true|\WP_Error => Sessions::validate( array( $field => $value ) ),
						),
					),
				)
			);
		}
	}

	/**
	 * creel's fields on the route, with their schemas.
	 *
	 * @return array<string, array<string, mixed>> Schemas by field.
	 */
	private static function fields(): array {
		return array(
			'local_date'   => array(
				'description' => __( 'The date the session started, by the clock where the angler fished, as YYYY-MM-DD. A session needs one to be published.', 'creel' ),
				'type'        => 'string',
			),
			'start_time'   => array(
				'description' => __( 'When the session started by that clock, as HH:MM, or empty if it isn\'t known.', 'creel' ),
				'type'        => 'string',
			),
			'end_time'     => array(
				'description' => __( 'When the session ended by that clock, as HH:MM, or empty if it isn\'t known. An end before the start is on the next day.', 'creel' ),
				'type'        => 'string',
			),
			'utc_offset'   => array(
				'description' => __( 'That clock\'s offset from UTC, such as -05:00. Set it empty to take it from the site\'s time zone on the session\'s date.', 'creel' ),
				'type'        => 'string',
			),
			'private_note' => array(
				'description' => __( 'The angler\'s private note, never shown on the site. Only in the edit context.', 'creel' ),
				'type'        => 'string',
				'context'     => array( 'edit' ),
			),
		);
	}

	/**
	 * What the session editor reads of a session besides its fields, with how each is read, and its
	 * schema.
	 *
	 * @return array<string, array{get: callable(array<string, mixed>): mixed, schema: array<string, mixed>}> By field.
	 */
	private static function read_only_fields(): array {
		return array(
			'title_given'      => array(
				'get'    => static fn( array $item ): bool => Sessions::get( (int) $item['id'] )->title_given,
				'schema' => array(
					'description' => __( 'Whether the title is one the angler gave, rather than the one made from the location and date. Only in the edit context.', 'creel' ),
					'type'        => 'boolean',
				),
			),
			'utc_offset_given' => array(
				'get'    => static fn( array $item ): bool => Sessions::get( (int) $item['id'] )->utc_offset_given,
				'schema' => array(
					'description' => __( 'Whether the offset from UTC was given for the session, rather than taken from its time zone. Only in the edit context.', 'creel' ),
					'type'        => 'boolean',
				),
			),
			'time_zone'        => array(
				'get'    => static fn( array $item ): string => Sessions::get( (int) $item['id'] )->time_zone,
				'schema' => array(
					'description' => __( 'The time zone the offset comes from when none is given, such as America/Chicago. Only in the edit context.', 'creel' ),
					'type'        => 'string',
				),
			),
			'catches'          => array(
				'get'    => static fn( array $item ): array => array_map( array( self::class, 'catch_shown' ), Sessions::get( (int) $item['id'] )->catches ),
				'schema' => array(
					'description' => __( 'The session\'s catches in the order they were caught, as the session editor lists them. Only in the edit context.', 'creel' ),
					'type'        => 'array',
					'items'       => array(
						'type'       => 'object',
						'properties' => array(
							'id'        => array( 'type' => 'integer' ),
							'title'     => array( 'type' => 'string' ),
							'edit_link' => array( 'type' => 'string' ),
							'cover'     => self::photo_schema( __( 'The catch\'s cover, or null for none.', 'creel' ) ),
							'time'      => array(
								'description' => __( 'When it was caught, in the site\'s time format, or empty if it isn\'t known.', 'creel' ),
								'type'        => 'string',
							),
							'draft'     => array(
								'description' => __( 'Whether it\'s a draft, which visitors don\'t see.', 'creel' ),
								'type'        => 'boolean',
							),
							'outside'   => array(
								'description' => __( 'Whether it was made outside the session\'s times.', 'creel' ),
								'type'        => 'boolean',
							),
						),
					),
				),
			),
			'cover_choices'    => array(
				'get'    => static fn( array $item ): array => self::cover_choices( (int) $item['id'] ),
				'schema' => array(
					'description' => __( 'What the session editor\'s Cover box shows. Only in the edit context.', 'creel' ),
					'type'        => 'object',
					'properties'  => array(
						'photos'   => array(
							'description' => __( 'The photos it can name: the session\'s own, its catches\', those its story places and the cover picked.', 'creel' ),
							'type'        => 'array',
							'items'       => self::photo_schema( '' ),
						),
						'fallback' => self::photo_schema( __( 'What the cover is when none is picked and the story places no photo, with where it\'s from (from: catch or video), or null for nothing.', 'creel' ) ),
					),
				),
			),
		);
	}

	/**
	 * One of a session's catches, as the session editor's Catches box lists it.
	 *
	 * @param int $catch_id The catch's ID.
	 * @return array{id: int, title: string, edit_link: string, cover: array<string, mixed>|null, time: string, draft: bool, outside: bool}
	 */
	private static function catch_shown( int $catch_id ): array {
		$fields = Catches::get( $catch_id );

		return array(
			'id'        => $catch_id,
			'title'     => '' !== $fields->title ? $fields->title : __( '(no title)', 'creel' ),
			'edit_link' => (string) get_edit_post_link( $catch_id, 'raw' ),
			'cover'     => self::photo_shown( Record_Files::cover( $catch_id ) ),
			'time'      => '' !== $fields->local_time ? Local_Time::time_label( $fields->local_time ) : '',
			'draft'     => in_array( get_post_status( $catch_id ), Catches::UNPUBLISHED, true ),
			'outside'   => Sessions::is_outside_times( $catch_id ),
		);
	}

	/**
	 * What the session editor's Cover box needs: the photos it can name, as it follows the story
	 * being written, and what the cover falls back to past the story's photos.
	 *
	 * @param int $session_id The session's ID.
	 * @return array{photos: array<int, array<string, mixed>>, fallback: array<string, mixed>|null}
	 */
	private static function cover_choices( int $session_id ): array {
		$fields   = Sessions::get( $session_id );
		$photos   = array_unique( array( ...Sessions::files_to_place( $session_id ), ...Story_Files::photos( $fields->story ), $fields->cover ) );
		$fallback = Public_View::session_cover_past_story( $session_id );
		// A picture to show for it, which an attachment that's no image doesn't have.
		$fallback_photo = $fallback['id'] ? self::photo_shown( $fallback['id'] ) : null;

		return array(
			'photos'   => array_values( array_filter( array_map( array( self::class, 'photo_shown' ), $photos ) ) ),
			'fallback' => $fallback_photo ? array( 'from' => $fallback['from'] ) + $fallback_photo : null,
		);
	}

	/**
	 * A photo as the session editor shows it, small in a strip and wider in a box.
	 *
	 * @param int $attachment_id The photo's attachment ID, or 0.
	 * @return array{id: int, thumb: string, url: string}|null The photo, or null for none or a file
	 *                                                         that isn't a photo.
	 */
	private static function photo_shown( int $attachment_id ): ?array {
		if ( ! $attachment_id || ! wp_attachment_is_image( $attachment_id ) ) {
			return null;
		}

		return array(
			'id'    => $attachment_id,
			'thumb' => (string) wp_get_attachment_image_url( $attachment_id, 'thumbnail' ),
			'url'   => (string) wp_get_attachment_image_url( $attachment_id, 'medium_large' ),
		);
	}

	/**
	 * The schema of a photo as the session editor shows it (see photo_shown()).
	 *
	 * @param string $description What it is.
	 * @return array<string, mixed> The schema.
	 */
	private static function photo_schema( string $description ): array {
		return array(
			'description' => $description,
			'type'        => array( 'object', 'null' ),
			'properties'  => array(
				'id'    => array( 'type' => 'integer' ),
				'thumb' => array( 'type' => 'string' ),
				'url'   => array( 'type' => 'string' ),
			),
		);
	}

	/**
	 * Checks a session the route is about to save, and declares its fields to the data layer.
	 * Hooked to rest_pre_insert_creel_session.
	 *
	 * @param \stdClass        $prepared_post The post WordPress is about to save.
	 * @param \WP_REST_Request $request       The request.
	 * @return \stdClass|\WP_Error The post to save, or why it can't be saved or published.
	 */
	public static function check_and_declare_save( \stdClass $prepared_post, \WP_REST_Request $request ): \stdClass|\WP_Error {
		$refused = Record_Visibility::rest_refusal( $request, Sessions::POST_TYPE );
		if ( $refused ) {
			return $refused;
		}

		$session_id = (int) ( $prepared_post->ID ?? 0 );
		$changes    = array();

		foreach ( array_keys( self::fields() ) as $field ) {
			if ( $request->has_param( $field ) ) {
				$changes[ $field ] = $request[ $field ];
			}
		}

		// A title given is the session's own. An empty one brings back the title made from its location and date.
		if ( $request->has_param( 'title' ) ) {
			$title            = $request['title'];
			$changes['title'] = (string) ( is_array( $title ) ? ( $title['raw'] ?? '' ) : $title );
		}

		// The route takes a list of locations. A session has one.
		$param = get_taxonomy( Locations::TAXONOMY )->rest_base;
		if ( isset( $request[ $param ] ) ) {
			$changes['location'] = Catches::last_term_given( array_map( 'intval', (array) $request[ $param ] ) );
		}

		// A location by name, as the session editor's field takes it: the one using it, or a new one.
		if ( $request->has_param( 'location_name' ) ) {
			$name                = trim( (string) $request['location_name'] );
			$changes['location'] = '' === $name ? null : $name;
		}

		$status = $prepared_post->post_status ?? ( $session_id ? get_post_status( $session_id ) : 'draft' );
		if ( in_array( $status, array( 'publish', 'future' ), true ) ) {
			$missing = Sessions::missing_to_publish( $session_id, $changes );
			if ( $missing ) {
				return Sessions::publish_refusal( $missing );
			}
		}

		Sessions::declare_changes( $session_id, $changes );

		return $prepared_post;
	}
}
