<?php
/**
 * Species_Routes class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * creel's species routes, which the species picker uses (/wp-json/creel/v1/species): the
 * angler's species, and adding one from a fish on the species list or a typed name. The picker
 * searches the list and the angler's species itself, in the browser, so there's no search route.
 *
 * They answer only creel's editors of species. They're never public.
 */
final class Species_Routes {

	/**
	 * Whether its routes answer only creel's editors (see Output_Context).
	 */
	public const EDITORS_ONLY = true;

	/**
	 * Registers the routes. Hooked to rest_api_init.
	 */
	public static function register(): void {
		register_rest_route(
			Upload_Routes::REST_NAMESPACE,
			'/species/mine',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'mine' ),
				'permission_callback' => array( self::class, 'may_ask' ),
			)
		);

		register_rest_route(
			Upload_Routes::REST_NAMESPACE,
			'/species',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'add' ),
				'permission_callback' => array( self::class, 'may_ask' ),
				'args'                => array(
					'list_fish' => array(
						'description' => __( 'The list ID of a fish on the species list, such as itis:550562, to add as a species with its names filled in. Give this or a name.', 'creel' ),
						'type'        => 'string',
					),
					'name'      => array(
						'description' => __( 'The name of a new species, as the angler typed it. Give this or a fish on the species list.', 'creel' ),
						'type'        => 'string',
					),
				),
			)
		);
	}

	/**
	 * Whether the signed-in user may ask: one of creel's editors of species.
	 */
	public static function may_ask(): bool|\WP_Error {
		if ( Permissions::is_editor_of( Species::TAXONOMY ) ) {
			return true;
		}

		return new \WP_Error(
			'rest_forbidden',
			__( 'Only the journal\'s editors can look after its species.', 'creel' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}

	/**
	 * Answers with every species, by name, with when the signed-in user last gave each to a catch
	 * (see Species::described()).
	 */
	public static function mine(): \WP_REST_Response {
		return new \WP_REST_Response( array_map( array( Species::class, 'described' ), Species::all() ) );
	}

	/**
	 * Adds a species, and answers with it as mine() gives it. A name another species uses is
	 * refused (HTTP status 409), naming that species.
	 *
	 * @param \WP_REST_Request $request The request.
	 */
	public static function add( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$species_id = isset( $request['list_fish'] )
			? Species::create_from_list( (string) $request['list_fish'] )
			: Species::create( array( 'name' => (string) $request['name'] ) );
		if ( is_wp_error( $species_id ) ) {
			return $species_id;
		}

		return new \WP_REST_Response( Species::described( Species::get( $species_id ) ), 201 );
	}
}
