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
	 * Registers creel's fields on the catches route. Hooked to rest_api_init.
	 */
	public static function register_fields(): void {
		$descriptions = array(
			'local_date' => __( 'The date where the fish was caught, as YYYY-MM-DD. A catch needs one to be published.', 'creel' ),
			'local_time' => __( 'The time of day by the clock where the fish was caught, as HH:MM, or empty if it isn\'t known.', 'creel' ),
			'utc_offset' => __( 'That clock\'s offset from UTC, such as -05:00. Set it empty to take it from the site\'s time zone on the catch\'s date.', 'creel' ),
		);

		foreach ( $descriptions as $field => $description ) {
			register_rest_field(
				Catches::POST_TYPE,
				$field,
				array(
					'get_callback' => static fn( array $item ): string => Catches::get( (int) $item['id'] )->{$field},
					'schema'       => array(
						'description' => $description,
						'type'        => 'string',
						'context'     => array( 'view', 'edit' ),
						'arg_options' => array(
							'validate_callback' => static fn( mixed $value ): true|\WP_Error => Catches::validate( array( $field => $value ) ),
						),
					),
				)
			);
		}
	}

	/**
	 * Checks a catch the route is about to save, and declares its fields to the data layer.
	 * Hooked to rest_pre_insert_creel_catch.
	 *
	 * @param \stdClass        $prepared_post The post WordPress is about to save.
	 * @param \WP_REST_Request $request       The request.
	 * @return \stdClass|\WP_Error The post to save, or why it can't be published.
	 */
	public static function check_and_declare_save( \stdClass $prepared_post, \WP_REST_Request $request ): \stdClass|\WP_Error {
		$catch_id = (int) ( $prepared_post->ID ?? 0 );
		$changes  = array();

		foreach ( array( 'local_date', 'local_time', 'utc_offset' ) as $field ) {
			if ( isset( $request[ $field ] ) ) {
				$changes[ $field ] = $request[ $field ];
			}
		}

		// The route takes a list of species. A catch has one.
		$species_param = get_taxonomy( Catches::SPECIES )->rest_base;
		if ( isset( $request[ $species_param ] ) ) {
			$changes['species'] = Catches::last_species_given( array_map( 'intval', (array) $request[ $species_param ] ) );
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
