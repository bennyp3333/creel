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
 * creel's location route, which the location picker asks as a position is placed or a catch's
 * fishing session is picked (/wp-json/creel/v1/locations/suggest).
 *
 * It answers only creel's editors who may see exact positions: distances to each location's
 * nearest catch would tell anyone else where the catches are. It's never public.
 */
final class Location_Routes {

	/**
	 * Whether its routes answer only creel's editors (see Output_Context).
	 */
	public const EDITORS_ONLY = true;

	/**
	 * Registers the route. Hooked to rest_api_init.
	 */
	public static function register(): void {
		$degrees = static fn( float $limit, string $description ): array => array(
			'description' => $description,
			'type'        => 'number',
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
					'latitude'  => $degrees( 90, __( 'The latitude of the catch\'s position, in decimal degrees, with its longitude, or neither if it has none.', 'creel' ) ),
					'longitude' => $degrees( 180, __( 'The longitude of the catch\'s position, in decimal degrees, with its latitude, or neither if it has none.', 'creel' ) ),
					'session'   => array(
						'description' => __( 'The catch\'s fishing session, whose location is suggested when no catch is close enough, or 0 for none.', 'creel' ),
						'type'        => 'integer',
						'minimum'     => 0,
						'default'     => 0,
					),
				),
			)
		);
	}

	/**
	 * Whether the signed-in user may ask: one of creel's editors who may see exact positions, about
	 * a fishing session they may edit, if any.
	 *
	 * @param \WP_REST_Request $request The request.
	 */
	public static function may_ask( \WP_REST_Request $request ): bool|\WP_Error {
		$session_id = (int) $request['session'];
		if ( $session_id && ( Sessions::POST_TYPE !== get_post_type( $session_id ) || ! current_user_can( 'edit_post', $session_id ) ) ) {
			return new \WP_Error( 'rest_forbidden', __( 'You can\'t see this fishing session.', 'creel' ), array( 'status' => rest_authorization_required_code() ) );
		}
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
	 * Answers with the location suggested for a catch at a position and in a fishing session, or
	 * none, and every location by its distance to the position (see Locations::by_distance()), or
	 * by name with no position.
	 *
	 * @param \WP_REST_Request $request The request.
	 */
	public static function suggest( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		if ( $request->has_param( 'latitude' ) !== $request->has_param( 'longitude' ) ) {
			return new \WP_Error( 'rest_invalid_param', __( 'A position needs both a latitude and a longitude, or neither.', 'creel' ), array( 'status' => 400 ) );
		}

		$from       = $request->has_param( 'latitude' ) ? new Position( (float) $request['latitude'], (float) $request['longitude'] ) : null;
		$suggestion = Locations::suggestion( $from, (int) $request['session'] );

		return new \WP_REST_Response(
			array(
				'suggestion' => $suggestion ? Locations::described( $suggestion ) : null,
				'locations'  => array_map( array( Locations::class, 'described' ), Locations::by_distance( $from ) ),
			)
		);
	}
}
