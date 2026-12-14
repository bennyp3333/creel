<?php
/**
 * Location_Routes class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * creel's location route, which the location picker asks as a position is placed
 * (/wp-json/creel/v1/locations/suggest).
 *
 * It answers only creel's editors who may see exact positions: distances to each location's
 * nearest catch would tell anyone else where the catches are. It's never public.
 */
final class Location_Routes {

	/**
	 * Registers the route. Hooked to rest_api_init.
	 */
	public static function register(): void {
		$degrees = static fn( float $limit, string $description ): array => array(
			'description' => $description,
			'type'        => 'number',
			'required'    => true,
			'minimum'     => -$limit,
			'maximum'     => $limit,
		);

		register_rest_route(
			Upload_Routes::REST_NAMESPACE,
			'/locations/suggest',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'suggest' ),
				'permission_callback' => array( self::class, 'may_ask' ),
				'args'                => array(
					'latitude'  => $degrees( 90, __( 'The latitude of the position, in decimal degrees.', 'creel' ) ),
					'longitude' => $degrees( 180, __( 'The longitude of the position, in decimal degrees.', 'creel' ) ),
				),
			)
		);
	}

	/**
	 * Whether the signed-in user may ask: one of creel's editors who may see exact positions.
	 */
	public static function may_ask(): bool|\WP_Error {
		if ( Permissions::is_editor_of( Locations::TAXONOMY ) && current_user_can( Permissions::SEE_EXACT_POSITIONS ) ) {
			return true;
		}

		return new \WP_Error(
			'rest_forbidden',
			__( 'Only the journal\'s editors who may see exact positions can ask for a location.', 'creel' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}

	/**
	 * Answers with the location suggested for a position, or none, and every location by its
	 * distance to the position (see Locations::by_distance()).
	 *
	 * @param \WP_REST_Request $request The request.
	 */
	public static function suggest( \WP_REST_Request $request ): \WP_REST_Response {
		$from       = new Position( (float) $request['latitude'], (float) $request['longitude'] );
		$suggestion = Locations::suggestion( $from );

		return new \WP_REST_Response(
			array(
				'suggestion' => $suggestion ? Locations::described( $suggestion ) : null,
				'locations'  => array_map( array( Locations::class, 'described' ), Locations::by_distance( $from ) ),
			)
		);
	}
}
