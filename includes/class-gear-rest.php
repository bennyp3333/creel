<?php
/**
 * Gear_Rest class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * creel's fields on WordPress's own REST route for gear (/wp/v2/gear), which answers only creel's
 * editors (Rest_Lockdown): the gear editor's, and the Gear card's sidebar's. A retired parameter
 * leaves retired gear out of a search, or finds only it.
 *
 * WordPress's route writes the item's post: its name is the title, its photo the featured image.
 * creel adds the item's kind, type, parts, note, shop links and whether it's retired, declares them
 * to the data layer before WordPress saves, and refuses to publish an item without a name. Read
 * only, in the edit context, it adds the item's label, the photo as the editor shows it, and how
 * many catches use the item, which keep it out of the Trash.
 */
final class Gear_Rest {

	/**
	 * Registers creel's fields on the gear route. Hooked to rest_api_init.
	 */
	public static function register_fields(): void {
		foreach ( self::fields() as $field => $field_info ) {
			register_rest_field(
				Gear::POST_TYPE,
				$field,
				array(
					'get_callback' => $field_info['get'],
					'schema'       => $field_info['schema'] + array( 'context' => array( 'edit' ) ),
				)
			);
		}
	}

	/**
	 * creel's fields on the route, with how each is read, and its schema. Those that aren't read
	 * only are checked by the data layer as the item is saved (check_and_declare_save()).
	 *
	 * @return array<string, array{get: callable(array<string, mixed>): mixed, schema: array<string, mixed>}> By field.
	 */
	private static function fields(): array {
		return array(
			'kind'          => array(
				'get'    => static fn( array $item ): string => Gear::get( (int) $item['id'] )->kind,
				'schema' => array(
					'description' => __( 'What kind of gear it is.', 'creel' ),
					'type'        => 'string',
					'enum'        => Gear::KINDS,
					'context'     => array( 'view', 'edit' ),
				),
			),
			'type'          => array(
				'get'    => static fn( array $item ): string => (string) Gear::get( (int) $item['id'] )->type?->name,
				'schema' => array(
					'description' => __( 'A bait\'s or terminal tackle\'s type by its name: one of its kind\'s types, or a new name, which adds one. Empty for none, and for the other kinds.', 'creel' ),
					'type'        => 'string',
				),
			),
			'parts'         => array(
				'get'    => static fn( array $item ): array => Gear::get( (int) $item['id'] )->parts(),
				'schema' => array(
					'description'          => __( 'A combo\'s parts by part (rod, reel, main_line, leader), each a gear item\'s ID, or 0 for none and for every other kind. A part left out of a save keeps what it was.', 'creel' ),
					'type'                 => 'object',
					'properties'           => array_fill_keys( array_keys( Gear::PARTS ), array( 'type' => 'integer' ) ),
					'additionalProperties' => false,
					'context'              => array( 'view', 'edit' ),
				),
			),
			'note'          => array(
				'get'    => static fn( array $item ): string => Gear::get( (int) $item['id'] )->note,
				'schema' => array(
					'description' => __( 'The note shown with it on the Gear page, as plain text.', 'creel' ),
					'type'        => 'string',
				),
			),
			'label'         => array(
				'get'    => static fn( array $item ): string => Gear::get( (int) $item['id'] )->label(),
				'schema' => array(
					'description' => __( 'What a catch\'s gear fields call it: its name, with a bait\'s or terminal tackle\'s note on the same line. Only in the edit context.', 'creel' ),
					'type'        => 'string',
					'readonly'    => true,
				),
			),
			'retired'       => array(
				'get'    => static fn( array $item ): bool => Gear::get( (int) $item['id'] )->retired,
				'schema' => array(
					'description' => __( 'Whether the angler no longer uses it: retired gear leaves the Gear page and the pick lists.', 'creel' ),
					'type'        => 'boolean',
				),
			),
			'shop_links'    => array(
				'get'    => static fn( array $item ): array => array_map(
					static fn( Shop_Link $link ): array => array(
						'shop'      => $link->shop,
						'address'   => $link->address,
						'affiliate' => $link->affiliate,
					),
					Gear::get( (int) $item['id'] )->shop_links
				),
				'schema' => array(
					'description' => __( 'Where it can be bought, in order: each a shop\'s name (named after the address\'s site when empty), a full web address, kept exactly as given, and whether it\'s an affiliate link.', 'creel' ),
					'type'        => 'array',
					'items'       => array(
						'type'                 => 'object',
						'properties'           => array(
							'shop'      => array( 'type' => 'string' ),
							'address'   => array( 'type' => 'string' ),
							'affiliate' => array( 'type' => 'boolean' ),
						),
						'required'             => array( 'address' ),
						'additionalProperties' => false,
					),
				),
			),
			'photo'         => array(
				'get'    => static fn( array $item ): ?array => self::photo_shown( Gear::get( (int) $item['id'] )->photo ),
				'schema' => array(
					'description' => __( 'The photo as the gear editor shows it, or null for none. Picked through featured_media. Only in the edit context.', 'creel' ),
					'type'        => array( 'object', 'null' ),
					'properties'  => array(
						'id'  => array( 'type' => 'integer' ),
						'url' => array( 'type' => 'string' ),
					),
					'readonly'    => true,
				),
			),
			'catches_using' => array(
				'get'    => static fn( array $item ): int => Catches::count_using_gear( (int) $item['id'] ),
				'schema' => array(
					'description' => __( 'How many catches use it, of every status, the Trash included: while any does, it can\'t be moved to the Trash, only retired. Only in the edit context.', 'creel' ),
					'type'        => 'integer',
					'readonly'    => true,
				),
			),
		);
	}

	/**
	 * A photo as the gear editor shows it, in a small square.
	 *
	 * @param int $attachment_id The photo's attachment ID, or 0.
	 * @return array{id: int, url: string}|null The photo, or null for none.
	 */
	private static function photo_shown( int $attachment_id ): ?array {
		if ( ! $attachment_id || ! wp_attachment_is_image( $attachment_id ) ) {
			return null;
		}

		return array(
			'id'  => $attachment_id,
			'url' => (string) wp_get_attachment_image_url( $attachment_id, 'medium' ),
		);
	}

	/**
	 * Checks a gear item the route is about to save, and declares its fields to the data layer.
	 * Hooked to rest_pre_insert_creel_gear.
	 *
	 * @param \stdClass        $prepared_post The post WordPress is about to save.
	 * @param \WP_REST_Request $request       The request.
	 * @return \stdClass|\WP_Error The post to save, or why it can't be saved or published.
	 */
	public static function check_and_declare_save( \stdClass $prepared_post, \WP_REST_Request $request ): \stdClass|\WP_Error {
		$gear_id = (int) ( $prepared_post->ID ?? 0 );
		$changes = array();

		foreach ( array( 'kind', 'note', 'retired' ) as $field ) {
			if ( $request->has_param( $field ) ) {
				$changes[ $field ] = $request[ $field ];
			}
		}
		if ( $request->has_param( 'type' ) ) {
			$type            = trim( (string) $request['type'] );
			$changes['type'] = '' === $type ? null : $type;
		}
		if ( $request->has_param( 'parts' ) ) {
			foreach ( (array) $request['parts'] as $part => $gear_part ) {
				$changes[ $part ] = (int) $gear_part;
			}
		}
		if ( $request->has_param( 'shop_links' ) ) {
			$changes['shop_links'] = array_map(
				static fn( array $link ): array => array(
					'shop'      => sanitize_text_field( (string) ( $link['shop'] ?? '' ) ),
					// Kept exactly as given: sanitize_text_field() would drop its %-escapes.
					'address'   => trim( (string) $link['address'] ),
					'affiliate' => (bool) ( $link['affiliate'] ?? false ),
				),
				array_values( (array) $request['shop_links'] )
			);
		}

		// The name is the title, which WordPress writes: given, it's declared, trimmed; emptied, a
		// draft has none.
		$name = null;
		if ( $request->has_param( 'title' ) ) {
			$title = $request['title'];
			$name  = trim( (string) ( is_array( $title ) ? ( $title['raw'] ?? '' ) : $title ) );
			if ( '' !== $name ) {
				$changes['name'] = $name;
			}
		}

		$valid = Gear::validate( $changes, $gear_id );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		$status  = $prepared_post->post_status ?? ( $gear_id ? get_post_status( $gear_id ) : 'draft' );
		$refusal = in_array( $status, array( 'publish', 'future' ), true ) ? Gear::publish_refusal( $gear_id, $name ) : null;
		if ( $refusal ) {
			return $refusal;
		}

		Gear::declare_changes( $gear_id, $changes );

		return $prepared_post;
	}

	/**
	 * Adds the retired parameter to the gear list. Hooked to rest_creel_gear_collection_params.
	 *
	 * @param array<string, mixed> $params The list's parameters.
	 * @return array<string, mixed> The parameters.
	 */
	public static function add_retired_param( array $params ): array {
		$params['retired'] = array(
			'description' => __( 'Limit the list to retired gear (true) or gear that isn\'t retired (false).', 'creel' ),
			'type'        => 'boolean',
		);

		return $params;
	}

	/**
	 * Applies the retired parameter to the gear list's query. Hooked to rest_creel_gear_query.
	 *
	 * @param array<string, mixed> $args    The list's query, as WP_Query takes it.
	 * @param \WP_REST_Request     $request The request.
	 * @return array<string, mixed> The query.
	 */
	public static function apply_retired_param( array $args, \WP_REST_Request $request ): array {
		if ( null !== $request['retired'] ) {
			$args['meta_query']   = (array) ( $args['meta_query'] ?? array() ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- A catalog of tens of items.
			$args['meta_query'][] = Gear::retired_query( (bool) $request['retired'] );
		}

		return $args;
	}
}
