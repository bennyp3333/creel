<?php
/**
 * Catch_Rest class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * creel's fields on WordPress's own REST route for catches (/wp/v2/catches), and the publish rule there.
 *
 * WordPress's route writes the catch's post and its species. creel adds the catch's other fields,
 * declares them to the data layer before WordPress saves, and refuses to publish a catch that lacks
 * a species or a date.
 */
final class Catch_Rest {

	/**
	 * The fields that carry a catch's position, only in the edit context and only to those who may
	 * see exact positions.
	 */
	private const POSITION_FIELDS = array( 'latitude', 'longitude' );

	/**
	 * Registers creel's fields on the catches route. Hooked to rest_api_init.
	 */
	public static function register_fields(): void {
		foreach ( self::POSITION_FIELDS as $field ) {
			register_rest_field(
				Catches::POST_TYPE,
				$field,
				array(
					// Only those who may see exact positions read them.
					'get_callback' => static fn( array $item ): ?float => current_user_can( Permissions::SEE_EXACT_POSITIONS ) ? Catches::position( (int) $item['id'] )?->{$field} : null,
					'schema'       => self::position_schema( $field ),
				)
			);
		}

		foreach ( self::fields() as $field => $schema ) {
			register_rest_field(
				Catches::POST_TYPE,
				$field,
				array(
					'get_callback' => static fn( array $item ): mixed => 'private_note' === $field
						? Catches::private_note( (int) $item['id'] )
						: Catches::get( (int) $item['id'] )->{$field},
					'schema'       => $schema + array(
						'context'     => array( 'view', 'edit' ),
						'arg_options' => array(
							'validate_callback' => static fn( mixed $value ): true|\WP_Error => Catches::validate( array( $field => $value ) ),
						),
					),
				)
			);
		}

		foreach ( array_keys( Catches::GEAR_FIELDS ) as $field ) {
			register_rest_field(
				Catches::POST_TYPE,
				$field,
				array(
					'get_callback' => static fn( array $item ): int|array => Catches::get( (int) $item['id'] )->gear->{$field},
					'schema'       => self::gear_schema( $field ),
				)
			);
		}

		register_rest_field(
			Catches::POST_TYPE,
			'location_name',
			array(
				'get_callback' => static function ( array $item ): string {
					$location = Catches::get( (int) $item['id'] )->location;

					return $location ? Locations::plain_name( $location ) : '';
				},
				'schema'       => array(
					'description' => __( 'The catch\'s location by its name, as typed: one of the locations, or a new name, which adds a location. Empty for none.', 'creel' ),
					'type'        => 'string',
					'context'     => array( 'view', 'edit' ),
					'arg_options' => array(
						// The type first, then the name, once the value is text.
						'validate_callback' => static function ( mixed $value, \WP_REST_Request $request, string $param ): true|\WP_Error {
							$valid = rest_validate_request_arg( $value, $request, $param );

							return is_wp_error( $valid ) ? $valid : Catches::validate( array( 'location' => $value ) );
						},
					),
				),
			)
		);

		register_rest_field(
			Catches::POST_TYPE,
			'title_given',
			array(
				'get_callback' => static fn( array $item ): bool => Catches::get( (int) $item['id'] )->title_given,
				'schema'       => array(
					'description' => __( 'Whether the title is one the angler gave, rather than the one made from the species and size. Only in the edit context.', 'creel' ),
					'type'        => 'boolean',
					'context'     => array( 'edit' ),
					'readonly'    => true,
				),
			)
		);

		register_rest_field(
			Catches::POST_TYPE,
			'missing',
			array(
				'get_callback' => static fn( array $item ): array => Catches::missing_to_publish( (int) $item['id'] ),
				'schema'       => array(
					'description' => __( 'What the catch lacks before it can be published: its species, its date, both or neither. Only in the edit context.', 'creel' ),
					'type'        => 'array',
					'context'     => array( 'edit' ),
					'readonly'    => true,
					'items'       => array(
						'type' => 'string',
						'enum' => array( 'species', 'local_date' ),
					),
				),
			)
		);

		register_rest_field(
			Catches::POST_TYPE,
			'session_draft',
			array(
				'get_callback' => static fn( array $item ): bool => Sessions::is_unpublished( Catches::get( (int) $item['id'] )->session ),
				'schema'       => array(
					'description' => __( 'Whether the catch\'s fishing session is a draft or pending review, which publishing the catch may publish too. False for a catch in no session. Only in the edit context.', 'creel' ),
					'type'        => 'boolean',
					'context'     => array( 'edit' ),
					'readonly'    => true,
				),
			)
		);

		register_rest_field(
			Catches::POST_TYPE,
			'first_published',
			array(
				'get_callback' => static fn( array $item ): ?string => First_Published::of( (int) $item['id'] )?->format( DATE_ATOM ),
				'schema'       => array(
					'description' => __( 'When the catch was first published, which places it in the feed, in UTC; null if it never has been. Publishing it again keeps it. Only in the edit context.', 'creel' ),
					'type'        => array( 'string', 'null' ),
					'format'      => 'date-time',
					'context'     => array( 'edit' ),
					'readonly'    => true,
				),
			)
		);

		register_rest_field(
			Catches::POST_TYPE,
			'cover',
			array(
				'get_callback' => static function ( array $item ): string {
					$cover = Catches::cover( (int) $item['id'] );
					$url   = $cover ? wp_get_attachment_image_url( $cover, 'thumbnail' ) : false;

					return (string) $url;
				},
				'schema'       => array(
					'description' => __( 'The address of the catch\'s cover at a small size, as lists show it, or empty if it has none. Only in the edit context.', 'creel' ),
					'type'        => 'string',
					'context'     => array( 'edit' ),
					'readonly'    => true,
				),
			)
		);

		register_rest_field(
			Catches::POST_TYPE,
			'files',
			array(
				'get_callback' => static fn( array $item ): array => array_map( array( self::class, 'file_shown' ), Catches::get( (int) $item['id'] )->media ),
				'schema'       => self::files_schema(),
			)
		);
	}

	/**
	 * Breaks ties in a list of catches by date, by ID. Catches on the same minute would otherwise
	 * come in any order, so a list read in pages could give one twice and skip another. Hooked to
	 * rest_creel_catch_query.
	 *
	 * @param array<string, mixed> $args The list's query, as WP_Query takes it.
	 * @return array<string, mixed> The query.
	 */
	public static function order_ties_by_id( array $args ): array {
		if ( 'date' === ( $args['orderby'] ?? '' ) ) {
			$order           = $args['order'] ?? 'DESC';
			$args['orderby'] = array(
				'date' => $order,
				'ID'   => $order,
			);
		}

		return $args;
	}

	/**
	 * One of a catch's photos or videos as an editor's screen shows it.
	 *
	 * @param int $attachment_id The photo's or video's attachment ID.
	 * @return array{id: int, kind: string, url: string, poster: string, web_version: string}
	 */
	private static function file_shown( int $attachment_id ): array {
		$is_video = wp_attachment_is( 'video', $attachment_id );
		$url      = $is_video ? wp_get_attachment_url( $attachment_id ) : wp_get_attachment_image_url( $attachment_id, 'large' );

		return array(
			'id'          => $attachment_id,
			'kind'        => $is_video ? 'video' : 'photo',
			'url'         => (string) ( $url ? $url : wp_get_attachment_url( $attachment_id ) ),
			'poster'      => $is_video ? Videos::poster_url( $attachment_id ) : '',
			'web_version' => $is_video ? Web_Versions::status( $attachment_id ) : '',
		);
	}

	/**
	 * The schema of the catch's files as an editor's screen shows them.
	 *
	 * @return array<string, mixed>
	 */
	private static function files_schema(): array {
		return array(
			'description' => __( 'The catch\'s photos and videos in the order of media, as an editor\'s screen shows them. Only in the edit context.', 'creel' ),
			'type'        => 'array',
			'context'     => array( 'edit' ),
			'readonly'    => true,
			'items'       => array(
				'type'       => 'object',
				'properties' => array(
					'id'          => array(
						'description' => __( 'The photo\'s or video\'s attachment ID.', 'creel' ),
						'type'        => 'integer',
					),
					'kind'        => array(
						'description' => __( 'Whether it\'s a photo or a video.', 'creel' ),
						'type'        => 'string',
						'enum'        => array( 'photo', 'video' ),
					),
					'url'         => array(
						'description' => __( 'The address to show it from: a photo\'s large size, or the video\'s file.', 'creel' ),
						'type'        => 'string',
						'format'      => 'uri',
					),
					'poster'      => array(
						'description' => __( 'The address of a video\'s poster, or empty.', 'creel' ),
						'type'        => 'string',
					),
					'web_version' => array(
						'description' => __( 'Where a video\'s web version stands: waiting, ready or failed, or empty for a photo or a video creel didn\'t make one of.', 'creel' ),
						'type'        => 'string',
					),
				),
			),
		);
	}

	/**
	 * The schema of one of a catch's gear fields. The route takes gear by its ID only: the data
	 * layer would take a name as a new item, which a number sent as text must never become.
	 *
	 * @param string $field One of Catches::GEAR_FIELDS.
	 * @return array<string, mixed>
	 */
	private static function gear_schema( string $field ): array {
		$descriptions = array(
			'combo'     => __( 'The combo the fish was caught with, by its gear ID, or 0 for none. Picking one copies its rod, reel, main line and leader onto the catch, unless they\'re sent with it; 0 takes them away with it.', 'creel' ),
			'rod'       => __( 'The rod, by its gear ID, or 0 for none.', 'creel' ),
			'reel'      => __( 'The reel, by its gear ID, or 0 for none.', 'creel' ),
			'main_line' => __( 'The main line, by its gear ID, or 0 for none.', 'creel' ),
			'leader'    => __( 'The leader, by its gear ID, or 0 for none.', 'creel' ),
			'bait'      => __( 'The bait, by its gear ID, or 0 for none.', 'creel' ),
			'tackle'    => __( 'The terminal tackle, by gear ID, in order.', 'creel' ),
		);

		return array(
			'description' => $descriptions[ $field ],
			'type'        => 'tackle' === $field ? 'array' : 'integer',
			'context'     => array( 'view', 'edit' ),
			'arg_options' => array(
				// The type first, then the kind of gear, once the value is a number.
				'validate_callback' => static function ( mixed $value, \WP_REST_Request $request, string $param ) use ( $field ): true|\WP_Error {
					$valid = rest_validate_request_arg( $value, $request, $param );

					return is_wp_error( $valid ) ? $valid : Catches::validate( array( $field => rest_sanitize_request_arg( $value, $request, $param ) ) );
				},
			),
		) + ( 'tackle' === $field ? array( 'items' => array( 'type' => 'integer' ) ) : array() );
	}

	/**
	 * creel's fields on the route, with their schemas. Sizes are in metric, as creel stores them.
	 *
	 * @return array<string, array<string, mixed>> Schemas by field.
	 */
	private static function fields(): array {
		return array(
			'local_date'       => array(
				'description' => __( 'The date where the fish was caught, as YYYY-MM-DD. A catch needs one to be published.', 'creel' ),
				'type'        => 'string',
			),
			'local_time'       => array(
				'description' => __( 'The time of day by the clock where the fish was caught, as HH:MM, or empty if it isn\'t known.', 'creel' ),
				'type'        => 'string',
			),
			'utc_offset'       => array(
				'description' => __( 'That clock\'s offset from UTC, such as -05:00. Set it empty to take it from the site\'s time zone on the catch\'s date.', 'creel' ),
				'type'        => 'string',
			),
			'length_cm'        => array(
				'description' => __( 'The fish\'s length in centimetres, or null if it wasn\'t measured.', 'creel' ),
				'type'        => array( 'number', 'null' ),
			),
			'weight_kg'        => array(
				'description' => __( 'The fish\'s weight in kilograms, or null if it wasn\'t weighed.', 'creel' ),
				'type'        => array( 'number', 'null' ),
			),
			'kept_or_released' => array(
				'description' => __( 'Whether the fish was released or kept, or empty if it wasn\'t recorded.', 'creel' ),
				'type'        => 'string',
				'enum'        => array( ...array_keys( Catches::kept_or_released_choices() ), '' ),
			),
			'notes'            => array(
				'description' => __( 'The catch\'s public notes, as plain text: a blank line starts a paragraph, and a web address becomes a link.', 'creel' ),
				'type'        => 'string',
			),
			'featured'         => array(
				'description' => __( 'Whether the angler features the catch, such as on their home page.', 'creel' ),
				'type'        => 'boolean',
			),
			'privacy_level'    => array(
				'description' => __( 'The catch\'s own privacy level, which can only make it more private than its location or the site\'s default, or empty to go by them.', 'creel' ),
				'type'        => 'string',
				'enum'        => array( ...Catches::OWN_PRIVACY_LEVELS, '' ),
			),
			'media'            => array(
				'description' => __( 'The catch\'s photos, as attachment IDs, in order: the first photo is its cover. Send them in a new order to reorder them. Photos are added through creel\'s uploads route and removed by deleting them.', 'creel' ),
				'type'        => 'array',
				'items'       => array( 'type' => 'integer' ),
			),
			'session'          => array(
				'description' => __( 'The fishing session the catch belongs to, by its ID, or 0 for none.', 'creel' ),
				'type'        => 'integer',
			),
			'private_note'     => array(
				'description' => __( 'The angler\'s private note, never shown on the site. Only in the edit context.', 'creel' ),
				'type'        => 'string',
				'context'     => array( 'edit' ),
			),
		);
	}

	/**
	 * The schema of a field that carries a catch's position: shown only in the edit context.
	 *
	 * @param string $field latitude or longitude.
	 * @return array<string, mixed>
	 */
	private static function position_schema( string $field ): array {
		$limit = 'latitude' === $field ? 90 : 180;

		return array(
			'description' => 'latitude' === $field
				? __( 'The latitude of the catch\'s exact position, in decimal degrees, or null if it has none. Only in the edit context.', 'creel' )
				: __( 'The longitude of the catch\'s exact position, in decimal degrees, or null if it has none. Only in the edit context.', 'creel' ),
			'type'        => array( 'number', 'null' ),
			'minimum'     => -$limit,
			'maximum'     => $limit,
			'context'     => array( 'edit' ),
		);
	}

	/**
	 * The position a catch will have once a request's latitude and longitude are saved over its own.
	 *
	 * @param int              $catch_id The catch's ID, or 0 for a new catch.
	 * @param \WP_REST_Request $request  The request.
	 * @return Position|null|\WP_Error The position, null for none, or why there can't be one.
	 */
	private static function position_after( int $catch_id, \WP_REST_Request $request ): Position|null|\WP_Error {
		$stored    = $catch_id ? Catches::position( $catch_id ) : null;
		$latitude  = $request->has_param( 'latitude' ) ? $request['latitude'] : $stored?->latitude;
		$longitude = $request->has_param( 'longitude' ) ? $request['longitude'] : $stored?->longitude;

		if ( null === $latitude && null === $longitude ) {
			return null;
		}
		if ( null === $latitude || null === $longitude ) {
			return new \WP_Error(
				'creel_invalid_catch_field',
				__( 'A catch\'s position needs both a latitude and a longitude, or neither.', 'creel' ),
				array(
					'status' => 400,
					'field'  => 'position',
				)
			);
		}

		return new Position( (float) $latitude, (float) $longitude );
	}

	/**
	 * Checks a catch the route is about to save, and declares its fields to the data layer.
	 * Hooked to rest_pre_insert_creel_catch.
	 *
	 * @param \stdClass        $prepared_post The post WordPress is about to save.
	 * @param \WP_REST_Request $request       The request.
	 * @return \stdClass|\WP_Error The post to save, or why it can't be saved or published.
	 */
	public static function check_and_declare_save( \stdClass $prepared_post, \WP_REST_Request $request ): \stdClass|\WP_Error {
		$refused = Record_Visibility::rest_refusal( $request, Catches::POST_TYPE );
		if ( $refused ) {
			return $refused;
		}

		$catch_id = (int) ( $prepared_post->ID ?? 0 );
		$changes  = array();

		foreach ( array( ...array_keys( self::fields() ), ...array_keys( Catches::GEAR_FIELDS ) ) as $field ) {
			if ( $request->has_param( $field ) ) {
				$changes[ $field ] = $request[ $field ];
			}
		}

		// A title given is the catch's own. An empty one brings back the title made from its species and size.
		if ( $request->has_param( 'title' ) ) {
			$title            = $request['title'];
			$changes['title'] = (string) ( is_array( $title ) ? ( $title['raw'] ?? '' ) : $title );
		}

		if ( $request->has_param( 'latitude' ) || $request->has_param( 'longitude' ) ) {
			if ( ! current_user_can( Permissions::SEE_EXACT_POSITIONS ) ) {
				return new \WP_Error( 'creel_cannot_see_positions', __( 'Only those who may see exact positions can change a catch\'s position.', 'creel' ), array( 'status' => 403 ) );
			}
			$position = self::position_after( $catch_id, $request );
			$valid    = is_wp_error( $position ) ? $position : Catches::validate( array( 'position' => $position ) );
			if ( is_wp_error( $valid ) ) {
				return $valid;
			}
			$changes['position'] = $position;
		}

		// The route takes a list of species and of locations. A catch has one of each.
		foreach ( array(
			'species'  => Catches::SPECIES,
			'location' => Locations::TAXONOMY,
		) as $field => $taxonomy ) {
			$param = get_taxonomy( $taxonomy )->rest_base;
			if ( isset( $request[ $param ] ) ) {
				$changes[ $field ] = Catches::last_term_given( array_map( 'intval', (array) $request[ $param ] ) );
			}
		}

		// A location by name, as the edit screen's field takes it: the one using it, or a new one.
		if ( $request->has_param( 'location_name' ) ) {
			$name                = trim( (string) $request['location_name'] );
			$changes['location'] = '' === $name ? null : $name;
		}

		if ( ! $catch_id ) {
			$changes = Catches::starting_fields( $changes );
		}

		$status = $prepared_post->post_status ?? ( $catch_id ? get_post_status( $catch_id ) : 'draft' );
		if ( in_array( $status, array( 'publish', 'future' ), true ) ) {
			$missing = Catches::missing_to_publish( $catch_id, $changes );
			if ( $missing ) {
				return Catches::publish_refusal( $missing );
			}
		}

		Catches::declare_changes( $catch_id, $changes );

		return $prepared_post;
	}
}
