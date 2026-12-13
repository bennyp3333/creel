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
			'private_note'     => array(
				'description' => __( 'The angler\'s private note, never shown on the site. Only in the edit context.', 'creel' ),
				'type'        => 'string',
				'context'     => array( 'edit' ),
			),
		);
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

		foreach ( array_keys( self::fields() ) as $field ) {
			if ( $request->has_param( $field ) ) {
				$changes[ $field ] = $request[ $field ];
			}
		}

		// A title given is the catch's own. An empty one brings back the title made from its species and size.
		if ( $request->has_param( 'title' ) ) {
			$title            = $request['title'];
			$changes['title'] = (string) ( is_array( $title ) ? ( $title['raw'] ?? '' ) : $title );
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
