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
 * editors (Rest_Lockdown), for the Gear card's sidebar: each item's kind and a combo's parts, read
 * only, and a retired parameter that leaves retired gear out of a search, or finds only it.
 */
final class Gear_Rest {

	/**
	 * Registers creel's fields on the gear route. Hooked to rest_api_init.
	 */
	public static function register_fields(): void {
		register_rest_field(
			Gear::POST_TYPE,
			'kind',
			array(
				'get_callback' => static fn( array $item ): string => Gear::get( (int) $item['id'] )->kind,
				'schema'       => array(
					'description' => __( 'What kind of gear it is.', 'creel' ),
					'type'        => 'string',
					'enum'        => Gear::KINDS,
					'context'     => array( 'view', 'edit' ),
					'readonly'    => true,
				),
			)
		);

		register_rest_field(
			Gear::POST_TYPE,
			'parts',
			array(
				'get_callback' => static fn( array $item ): array => Gear::get( (int) $item['id'] )->parts(),
				'schema'       => array(
					'description' => __( 'A combo\'s parts by part (rod, reel, main_line, leader), each a gear item\'s ID, or 0 for none and for every other kind.', 'creel' ),
					'type'        => 'object',
					'properties'  => array_fill_keys( array_keys( Gear::PARTS ), array( 'type' => 'integer' ) ),
					'context'     => array( 'view', 'edit' ),
					'readonly'    => true,
				),
			)
		);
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
