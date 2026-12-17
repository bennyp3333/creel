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
 * WordPress's route writes the session's post (its story is the content) and its location. creel
 * adds the session's other fields, declares them to the data layer before WordPress saves, and
 * refuses to publish a session without a date.
 */
final class Session_Rest {

	/**
	 * Registers creel's fields on the sessions route. Hooked to rest_api_init.
	 */
	public static function register_fields(): void {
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
