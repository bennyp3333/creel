<?php
/**
 * Catches class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * creel's data layer for catches: every read and write of a catch goes through here.
 *
 * A catch is a post of the creel_catch type, its species a creel_species term, and its other
 * fields post meta. WordPress itself writes a catch's post when it's saved on the edit screen or
 * through REST, so those screens and routes declare the fields they're changing first. Whoever
 * writes the post, the hooks here then work out what follows from the fields: WordPress's date
 * (the catch moment in the site's time zone, so catches sort by when the fish was caught) and the address.
 */
final class Catches {

	/**
	 * The catch post type.
	 */
	public const POST_TYPE = 'creel_catch';

	/**
	 * The species taxonomy. A catch has one species.
	 */
	public const SPECIES = 'creel_species';

	/**
	 * Where each field is stored: post meta keys, hidden from WordPress's Custom Fields box.
	 */
	private const META_KEYS = array(
		'local_date' => '_creel_local_date',
		'local_time' => '_creel_local_time',
		'utc_offset' => '_creel_utc_offset',
	);

	/**
	 * Where a catch's time zone is stored: the site's, taken when the catch is first dated.
	 */
	private const TIME_ZONE_KEY = '_creel_time_zone';

	/**
	 * Changes declared for saves that WordPress is about to make, by catch ID (0 for a new catch).
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private static array $declared = array();

	/**
	 * The changes of the save in progress, written once WordPress has saved the post.
	 *
	 * @var array<string, mixed>|null
	 */
	private static ?array $saving = null;

	/**
	 * Registers the catch post type, the species taxonomy and the catch meta. Hooked to init.
	 */
	public static function register(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'                => array(
					'name'          => __( 'Catches', 'creel' ),
					'singular_name' => __( 'Catch', 'creel' ),
				),
				'public'                => true,
				'show_in_rest'          => true,
				'rest_base'             => 'catches',
				'rest_controller_class' => Editors_Only_Posts_Controller::class,
				'supports'              => array( 'title' ),
				'has_archive'           => false,
				'rewrite'               => array(
					'slug'       => 'catches',
					'with_front' => false,
					'feeds'      => false,
				),
				// One permission covers everything done to catches.
				'capability_type'       => array( 'creel_catch', 'creel_catches' ),
				'capabilities'          => array_fill_keys(
					array( 'edit_posts', 'edit_others_posts', 'edit_private_posts', 'edit_published_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'delete_private_posts', 'delete_published_posts', 'delete_others_posts', 'create_posts' ),
					Permissions::EDIT_CATCHES
				),
				'map_meta_cap'          => true,
				'delete_with_user'      => false,
			)
		);

		register_taxonomy(
			self::SPECIES,
			self::POST_TYPE,
			array(
				'labels'                => array(
					'name'          => __( 'Species', 'creel' ),
					'singular_name' => __( 'Species', 'creel' ),
				),
				// Species pages come later, so for now species are seen only in wp-admin.
				'public'                => false,
				'show_ui'               => true,
				'show_admin_column'     => true,
				'show_in_rest'          => true,
				'rest_base'             => 'species',
				'rest_controller_class' => Editors_Only_Terms_Controller::class,
				'hierarchical'          => false,
				'rewrite'               => false,
				'query_var'             => false,
				'capabilities'          => array_fill_keys( array( 'manage_terms', 'edit_terms', 'delete_terms', 'assign_terms' ), Permissions::EDIT_CATCHES ),
			)
		);

		// The meta is registered so WordPress knows the catch's facts (ADR 0001), and kept out of its
		// REST meta: only this class reads and writes it, and Catch_Rest's fields carry it.
		foreach ( array( ...array_values( self::META_KEYS ), self::TIME_ZONE_KEY ) as $meta_key ) {
			register_post_meta(
				self::POST_TYPE,
				$meta_key,
				array(
					'type'         => 'string',
					'single'       => true,
					'show_in_rest' => false,
				)
			);
		}
	}

	/**
	 * Adds a draft catch.
	 *
	 * @param array<string, mixed> $fields The catch's fields: species (a term ID or a name, found or
	 *                                     added), local_date, local_time and utc_offset (left out
	 *                                     or '' to take it from the site's time zone).
	 * @return int|\WP_Error The new catch's ID, or why it couldn't be added.
	 */
	public static function create( array $fields ): int|\WP_Error {
		$valid = self::validate( $fields );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		self::declare_changes( 0, $fields );

		return wp_insert_post(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => 'draft',
			),
			true
		);
	}

	/**
	 * Changes a catch's fields.
	 *
	 * @param int                  $catch_id The catch's ID.
	 * @param array<string, mixed> $changes  The fields that change, as create() takes them.
	 * @return true|\WP_Error True once they're saved, or why they couldn't be.
	 */
	public static function update( int $catch_id, array $changes ): true|\WP_Error {
		if ( self::POST_TYPE !== get_post_type( $catch_id ) ) {
			return new \WP_Error( 'creel_no_such_catch', __( 'There is no such catch.', 'creel' ), array( 'status' => 404 ) );
		}

		$valid = self::validate( $changes );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		$missing = 'publish' === get_post_status( $catch_id ) ? self::missing_to_publish( $catch_id, $changes ) : array();
		if ( $missing ) {
			return self::publish_refusal( $missing );
		}

		self::declare_changes( $catch_id, $changes );
		$result = wp_update_post( array( 'ID' => $catch_id ), true );

		return is_wp_error( $result ) ? $result : true;
	}

	/**
	 * Publishes a catch.
	 *
	 * @param int $catch_id The catch's ID.
	 * @return true|\WP_Error True once it's published, or why it can't be.
	 */
	public static function publish( int $catch_id ): true|\WP_Error {
		$missing = self::missing_to_publish( $catch_id );
		if ( $missing ) {
			return self::publish_refusal( $missing );
		}

		$result = wp_update_post(
			array(
				'ID'          => $catch_id,
				'post_status' => 'publish',
			),
			true
		);

		return is_wp_error( $result ) ? $result : true;
	}

	/**
	 * Reads a catch's stored fields.
	 *
	 * @param int $catch_id The catch's ID.
	 * @return Catch_Fields|null Its fields, or null if there's no such catch.
	 */
	public static function get( int $catch_id ): ?Catch_Fields {
		if ( self::POST_TYPE !== get_post_type( $catch_id ) ) {
			return null;
		}

		$species    = get_the_terms( $catch_id, self::SPECIES );
		$local_date = (string) get_post_meta( $catch_id, self::META_KEYS['local_date'], true );
		$local_time = (string) get_post_meta( $catch_id, self::META_KEYS['local_time'], true );
		$given      = (string) get_post_meta( $catch_id, self::META_KEYS['utc_offset'], true );
		$time_zone  = (string) get_post_meta( $catch_id, self::TIME_ZONE_KEY, true );
		$time_zone  = '' !== $time_zone ? $time_zone : wp_timezone_string();

		$utc_offset = $given;
		if ( '' === $utc_offset && '' !== $local_date ) {
			$utc_offset = self::zone_offset( $time_zone, $local_date, $local_time );
		}

		return new Catch_Fields(
			is_array( $species ) ? reset( $species ) : null,
			$local_date,
			$local_time,
			$utc_offset,
			'' !== $given,
			$time_zone
		);
	}

	/**
	 * Checks fields before they're saved. Each must be well formed, or empty to clear it.
	 *
	 * @param array<string, mixed> $changes The fields, as create() takes them.
	 * @return true|\WP_Error True if every field is valid, or the first that isn't (HTTP status 400).
	 */
	public static function validate( array $changes ): true|\WP_Error {
		foreach ( $changes as $field => $value ) {
			$message = match ( $field ) {
				'species'    => self::is_species( $value ) ? '' : __( 'A catch\'s species must be one of the species, or a name for a new one.', 'creel' ),
				'local_date' => self::is_date( $value ) ? '' : __( 'A catch\'s date must be a real date written as YYYY-MM-DD, or empty.', 'creel' ),
				'local_time' => self::is_time( $value ) ? '' : __( 'A catch\'s time of day must be written as HH:MM on a 24-hour clock, or empty.', 'creel' ),
				'utc_offset' => self::is_offset( $value ) ? '' : __( 'A catch\'s UTC offset must be written as +HH:MM or -HH:MM, from -12:00 to +14:00, or empty.', 'creel' ),
				/* translators: %s: the name of a field that doesn't exist. */
				default      => sprintf( __( 'Catches have no field called %s.', 'creel' ), $field ),
			};

			if ( '' !== $message ) {
				return new \WP_Error(
					'creel_invalid_catch_field',
					$message,
					array(
						'status' => 400,
						'field'  => $field,
					)
				);
			}
		}

		return true;
	}

	/**
	 * What a catch lacks before it can be published: a species and a date.
	 *
	 * @param int                  $catch_id The catch's ID, or 0 for a new catch.
	 * @param array<string, mixed> $changes  Fields about to change, to check the catch as it will be.
	 * @return string[] The missing fields: 'species', 'local_date', both or none.
	 */
	public static function missing_to_publish( int $catch_id, array $changes = array() ): array {
		$fields  = self::fields_after( $catch_id, $changes );
		$missing = array();
		if ( '' === $fields['species_slug'] ) {
			$missing[] = 'species';
		}
		if ( '' === $fields['local_date'] ) {
			$missing[] = 'local_date';
		}

		return $missing;
	}

	/**
	 * Why a catch can't be published, saying what it lacks.
	 *
	 * @param string[] $missing The missing fields, as missing_to_publish() gives them.
	 * @return \WP_Error An error whose data holds the missing fields and HTTP status 400.
	 */
	public static function publish_refusal( array $missing ): \WP_Error {
		if ( count( $missing ) > 1 ) {
			$message = __( 'A catch needs a species and a date to be published.', 'creel' );
		} elseif ( 'species' === reset( $missing ) ) {
			$message = __( 'A catch needs a species to be published.', 'creel' );
		} else {
			$message = __( 'A catch needs a date to be published.', 'creel' );
		}

		return new \WP_Error(
			'creel_cannot_publish',
			$message,
			array(
				'status'  => 400,
				'missing' => $missing,
			)
		);
	}

	/**
	 * Declares the fields a screen or route is about to change, just before WordPress saves the catch.
	 *
	 * @param int                  $catch_id The catch's ID, or 0 for a catch WordPress is about to add.
	 * @param array<string, mixed> $changes  The fields that change, as create() takes them.
	 */
	public static function declare_changes( int $catch_id, array $changes ): void {
		self::$declared[ $catch_id ] = $changes;
	}

	/**
	 * Works out the post fields that follow from a catch's fields, as WordPress saves it.
	 * Hooked to wp_insert_post_data.
	 *
	 * @param array<string, mixed> $data    The post fields WordPress is about to save (slashed).
	 * @param array<string, mixed> $postarr What WordPress was asked to save.
	 * @return array<string, mixed> The post fields to save.
	 */
	public static function derive_post_fields( array $data, array $postarr ): array {
		if ( self::POST_TYPE !== $data['post_type'] || in_array( $data['post_status'], array( 'trash', 'auto-draft' ), true ) ) {
			return $data;
		}

		$catch_id     = (int) ( $postarr['ID'] ?? 0 );
		$changes      = self::$declared[ $catch_id ] ?? array();
		self::$saving = $changes;
		unset( self::$declared[ $catch_id ] );

		// The edit screen's Species box, Quick Edit and bulk edit give WordPress the species to save.
		if ( ! array_key_exists( 'species', $changes ) && isset( $postarr['tax_input'][ self::SPECIES ] ) ) {
			$changes['species'] = self::last_species_given( $postarr['tax_input'][ self::SPECIES ] );
		}

		$fields = self::fields_after( $catch_id, $changes );

		// A catch's date is when the fish was caught, so it's never scheduled to publish later.
		if ( 'future' === $data['post_status'] ) {
			$data['post_status'] = 'publish';
		}
		if ( 'publish' === $data['post_status'] && self::missing_to_publish( $catch_id, $changes ) ) {
			$data['post_status'] = 'draft';
		}

		if ( '' !== $fields['local_date'] ) {
			$moment                = self::moment( $fields );
			$data['post_date']     = $moment->setTimezone( wp_timezone() )->format( 'Y-m-d H:i:s' );
			$data['post_date_gmt'] = $moment->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		}

		if ( '' !== $fields['species_slug'] && '' !== $fields['local_date'] ) {
			$data['post_name'] = self::address_slug( $fields, $data['post_name'], $catch_id, $data['post_status'] );
		} else {
			// WordPress makes a slug from the title when asked to publish. A catch without its species
			// and date keeps the address it had instead, so a title never becomes an old address.
			$data['post_name'] = $catch_id ? get_post_field( 'post_name', $catch_id, 'raw' ) : '';
		}

		return $data;
	}

	/**
	 * Writes the declared fields once WordPress has saved the catch's post. Hooked to save_post_creel_catch.
	 *
	 * @param int $catch_id The catch's ID.
	 */
	public static function write_declared_changes( int $catch_id ): void {
		if ( null === self::$saving ) {
			return;
		}

		$changes      = self::$saving;
		self::$saving = null;

		foreach ( self::META_KEYS as $field => $meta_key ) {
			if ( ! array_key_exists( $field, $changes ) ) {
				continue;
			}
			if ( '' === $changes[ $field ] ) {
				delete_post_meta( $catch_id, $meta_key );
			} else {
				update_post_meta( $catch_id, $meta_key, $changes[ $field ] );
			}
		}

		if ( array_key_exists( 'species', $changes ) ) {
			wp_set_object_terms( $catch_id, $changes['species'] ? array( $changes['species'] ) : array(), self::SPECIES );
		}

		// A dated catch keeps the site's time zone as it was, so it stays put if that changes later.
		if ( '' !== (string) get_post_meta( $catch_id, self::META_KEYS['local_date'], true )
			&& '' === (string) get_post_meta( $catch_id, self::TIME_ZONE_KEY, true ) ) {
			update_post_meta( $catch_id, self::TIME_ZONE_KEY, wp_timezone_string() );
		}
	}

	/**
	 * Keeps one species on a catch: when it's given more, the last one given stays. Hooked to set_object_terms.
	 *
	 * @param int    $object_id The ID of the post whose terms were set.
	 * @param array  $terms     The terms given (unused).
	 * @param int[]  $tt_ids    The term taxonomy IDs set, in the order given.
	 * @param string $taxonomy  The taxonomy.
	 */
	public static function keep_one_species( int $object_id, array $terms, array $tt_ids, string $taxonomy ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- The hook passes them in this order.
		if ( self::SPECIES !== $taxonomy || ! $tt_ids ) {
			return;
		}

		$species = wp_get_object_terms( $object_id, self::SPECIES, array( 'fields' => 'tt_ids' ) );
		if ( is_array( $species ) && count( $species ) > 1 ) {
			$last = get_term_by( 'term_taxonomy_id', (int) end( $tt_ids ), self::SPECIES );
			wp_set_object_terms( $object_id, array( $last->term_id ), self::SPECIES );
		}
	}

	/**
	 * The species that will stay on a catch given a list of species: the last one given.
	 *
	 * @param int[]|string[]|string $given Term IDs and names, or names separated by commas, as
	 *                                     WordPress's tax_input and the REST route hold them.
	 * @return int|string|null The last one given, or null for none.
	 */
	public static function last_species_given( array|string $given ): int|string|null {
		if ( is_string( $given ) ) {
			$given = explode( ',', $given );
		}
		$given = array_filter( array_map( static fn( int|string $one ): int|string => is_string( $one ) ? trim( $one ) : $one, $given ) );

		return $given ? end( $given ) : null;
	}

	/**
	 * A catch's fields as they'll be once the given changes are saved.
	 *
	 * @param int                  $catch_id The catch's ID, or 0 for a new catch.
	 * @param array<string, mixed> $changes  The fields that change.
	 * @return array{species_slug: string, local_date: string, local_time: string, utc_offset: string, time_zone: string}
	 *         The offset is the one given for the catch, or '' to take it from the time zone.
	 */
	private static function fields_after( int $catch_id, array $changes ): array {
		$stored = $catch_id ? self::get( $catch_id ) : null;

		$species_slug = $stored && $stored->species ? $stored->species->slug : '';
		if ( array_key_exists( 'species', $changes ) ) {
			$species_slug = self::species_slug( $changes['species'] );
		}

		return array(
			'species_slug' => $species_slug,
			'local_date'   => (string) ( $changes['local_date'] ?? $stored?->local_date ?? '' ),
			'local_time'   => (string) ( $changes['local_time'] ?? $stored?->local_time ?? '' ),
			'utc_offset'   => (string) ( $changes['utc_offset'] ?? ( $stored?->utc_offset_given ? $stored->utc_offset : '' ) ),
			'time_zone'    => $stored ? $stored->time_zone : wp_timezone_string(),
		);
	}

	/**
	 * Whether a value can be a catch's species: an existing species' term ID, a name, or null for none.
	 *
	 * @param mixed $value The value.
	 */
	private static function is_species( mixed $value ): bool {
		if ( is_int( $value ) ) {
			return (bool) term_exists( $value, self::SPECIES );
		}

		return null === $value || ( is_string( $value ) && '' !== trim( $value ) );
	}

	/**
	 * Whether a value is a real date written as YYYY-MM-DD, or ''.
	 *
	 * @param mixed $value The value.
	 */
	private static function is_date( mixed $value ): bool {
		return '' === $value
			|| ( is_string( $value ) && preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts ) && checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] ) );
	}

	/**
	 * Whether a value is a time of day written as HH:MM or HH:MM:SS on a 24-hour clock, or ''.
	 *
	 * @param mixed $value The value.
	 */
	private static function is_time( mixed $value ): bool {
		return '' === $value || ( is_string( $value ) && 1 === preg_match( '/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $value ) );
	}

	/**
	 * Whether a value is an offset from UTC written as +HH:MM or -HH:MM, from -12:00 to +14:00, or ''.
	 *
	 * @param mixed $value The value.
	 */
	private static function is_offset( mixed $value ): bool {
		if ( '' === $value ) {
			return true;
		}
		if ( ! is_string( $value ) || ! preg_match( '/^([+-])(\d{2}):([0-5]\d)$/', $value, $parts ) ) {
			return false;
		}

		$minutes = ( '-' === $parts[1] ? -1 : 1 ) * ( (int) $parts[2] * 60 + (int) $parts[3] );

		return $minutes >= -12 * 60 && $minutes <= 14 * 60;
	}

	/**
	 * The moment a dated catch was made.
	 *
	 * A catch with no time of day counts as caught at noon by the clock where it was caught, which
	 * keeps WordPress's date on the same day for any site within 12 hours of that place.
	 *
	 * @param array{local_date: string, local_time: string, utc_offset: string, time_zone: string} $fields The catch's fields.
	 */
	private static function moment( array $fields ): \DateTimeImmutable {
		$offset = '' !== $fields['utc_offset'] ? $fields['utc_offset'] : self::zone_offset( $fields['time_zone'], $fields['local_date'], $fields['local_time'] );

		return new \DateTimeImmutable( $fields['local_date'] . ' ' . self::time_or_noon( $fields['local_time'] ), new \DateTimeZone( $offset ) );
	}

	/**
	 * A time zone's offset from UTC at a date and time, such as -05:00 in a Chicago summer.
	 *
	 * @param string $time_zone  The time zone, as wp_timezone_string() gives it.
	 * @param string $local_date The date, as YYYY-MM-DD.
	 * @param string $local_time The time of day, as HH:MM or HH:MM:SS, or '' if it isn't known.
	 */
	private static function zone_offset( string $time_zone, string $local_date, string $local_time ): string {
		return ( new \DateTimeImmutable( $local_date . ' ' . self::time_or_noon( $local_time ), new \DateTimeZone( $time_zone ) ) )->format( 'P' );
	}

	/**
	 * A catch's time of day, or noon when it isn't known.
	 *
	 * @param string $local_time The time of day, or ''.
	 */
	private static function time_or_noon( string $local_time ): string {
		return '' !== $local_time ? $local_time : '12:00';
	}

	/**
	 * The address slug of the species a catch is given: an existing species' slug, or the slug a new
	 * species of that name will get.
	 *
	 * @param int|string|null $species A species' term ID or name, or null for none.
	 */
	private static function species_slug( int|string|null $species ): string {
		if ( ! $species ) {
			return '';
		}

		$existing = term_exists( $species, self::SPECIES );
		if ( is_array( $existing ) ) {
			return get_term( (int) $existing['term_id'], self::SPECIES )->slug;
		}

		return is_string( $species ) ? sanitize_title( $species ) : '';
	}

	/**
	 * A catch's address slug: its species and date, with -2, -3… for more catches on the same day.
	 * A slug that already fits is kept, so a catch's -2 never changes on its own.
	 *
	 * @param array{species_slug: string, local_date: string} $fields   The catch's fields.
	 * @param string                                          $current  The slug WordPress would save.
	 * @param int                                             $catch_id The catch's ID, or 0 for a new catch.
	 * @param string                                          $status   The status WordPress is saving.
	 */
	private static function address_slug( array $fields, string $current, int $catch_id, string $status ): string {
		$base = $fields['species_slug'] . '-' . $fields['local_date'];
		if ( preg_match( '/^' . preg_quote( $base, '/' ) . '(-[0-9]+)?$/', $current ) ) {
			return $current;
		}

		return wp_unique_post_slug( $base, $catch_id, $status, self::POST_TYPE, 0 );
	}
}
