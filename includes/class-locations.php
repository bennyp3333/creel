<?php
/**
 * Locations class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * creel's data layer for locations: every read and write of a location goes through here.
 *
 * A location is a term of the flat creel_location taxonomy: a name the angler fishes at, with an
 * optional description (WordPress's own), a privacy level of its own, or none to go by the site's
 * default, and on a river the USGS gauge its catches take their water conditions from, or none.
 * It has no boundary or position: it sits wherever its catches are.
 */
final class Locations {

	/**
	 * The location taxonomy. A catch has one location or none.
	 */
	public const TAXONOMY = 'creel_location';

	/**
	 * The term query argument that asks for every location as it is, wherever the query runs.
	 * Public outputs otherwise list only the locations the public can see (Public_Terms).
	 */
	public const EVERY_LOCATION = 'creel_every_location';

	/**
	 * Where a location keeps its own privacy level, as term meta.
	 */
	private const PRIVACY_LEVEL_KEY = '_creel_privacy_level';

	/**
	 * Where a location keeps its gauge, as term meta: the gauge's ID and name, as JSON. A gauge's
	 * name and ID show only in wp-admin.
	 */
	private const GAUGE_KEY = '_creel_gauge';

	/**
	 * What a gauge's ID looks like: its agency's code and its number, such as USGS-01646500.
	 */
	private const GAUGE_ID = '/^[A-Z]{1,10}-[0-9A-Za-z]{1,20}$/';

	/**
	 * The statuses of the catches a location's distance is measured to: every catch but those in
	 * the Trash, drafts included.
	 */
	private const PLACED_BY = array( 'publish', 'future', 'draft', 'pending', 'private' );

	/**
	 * Registers the location taxonomy and its meta. Hooked to init.
	 */
	public static function register(): void {
		// Catches and fishing sessions each have one location or none.
		register_taxonomy(
			self::TAXONOMY,
			array( Catches::POST_TYPE, Sessions::POST_TYPE ),
			array(
				'labels'                => array(
					'name'                       => __( 'Locations', 'creel' ),
					'singular_name'              => __( 'Location', 'creel' ),
					'menu_name'                  => __( 'Locations', 'creel' ),
					'all_items'                  => __( 'All Locations', 'creel' ),
					'edit_item'                  => __( 'Edit Location', 'creel' ),
					'view_item'                  => __( 'View Location', 'creel' ),
					'update_item'                => __( 'Update Location', 'creel' ),
					'add_new_item'               => __( 'Add Location', 'creel' ),
					'new_item_name'              => __( 'New Location Name', 'creel' ),
					'search_items'               => __( 'Search Locations', 'creel' ),
					'not_found'                  => __( 'No locations found.', 'creel' ),
					'no_terms'                   => __( 'No locations', 'creel' ),
					'back_to_items'              => __( '&larr; Go to Locations', 'creel' ),
					'item_link'                  => __( 'Location Link', 'creel' ),
					'item_link_description'      => __( 'A link to a location.', 'creel' ),
					// The Locations screen needs no cloud of the most used.
					'popular_items'              => null,
					'separate_items_with_commas' => null,
				),
				'description'           => __( 'Named places the angler fishes, such as a river or a marina.', 'creel' ),
				'public'                => true,
				'show_ui'               => true,
				'show_admin_column'     => true,
				// The catch editor's Location field picks the location, and a catch has one.
				'meta_box_cb'           => false,
				'show_in_quick_edit'    => false,
				'show_in_rest'          => true,
				// Its REST route answers only creel's editors (Rest_Lockdown).
				'rest_base'             => 'locations',
				'hierarchical'          => false,
				'rewrite'               => array(
					'slug'       => 'locations',
					'with_front' => false,
				),
				'capabilities'          => array_fill_keys( array( 'manage_terms', 'edit_terms', 'delete_terms', 'assign_terms' ), Permissions::EDIT_CATCHES ),
				'update_count_callback' => array( self::class, 'count_catches' ),
			)
		);

		// Registered to declare them (ADR 0001), and kept out of REST: only this class reads and
		// writes them.
		foreach ( array( self::PRIVACY_LEVEL_KEY, self::GAUGE_KEY ) as $meta_key ) {
			register_term_meta(
				self::TAXONOMY,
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
	 * Counts each location's catches as the public sees them: published, and not Hidden by their
	 * own level, so a count (the Tag Cloud's sizes, the Categories block's numbers) never says a
	 * Hidden catch was made there. WordPress calls it whenever a catch's location or status changes,
	 * and Catches whenever a catch's own level does. Hooked as the taxonomy's update_count_callback.
	 *
	 * @param int[]        $tt_ids   The locations' term taxonomy IDs.
	 * @param \WP_Taxonomy $taxonomy The location taxonomy.
	 */
	public static function count_catches( array $tt_ids, \WP_Taxonomy $taxonomy ): void {
		global $wpdb;

		foreach ( array_map( 'intval', $tt_ids ) as $tt_id ) {
			$count = count(
				get_posts(
					array(
						'post_type'      => Catches::POST_TYPE,
						'post_status'    => 'publish',
						'posts_per_page' => -1,
						'fields'         => 'ids',
						'no_found_rows'  => true,
						// Counted while WordPress is still writing the change, so never from a cached query.
						'cache_results'  => false,
						'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Only as a catch's location or status changes.
							array(
								'taxonomy' => self::TAXONOMY,
								'field'    => 'term_taxonomy_id',
								'terms'    => $tt_id,
							),
						),
						'meta_query'     => Catches::not_hidden_by_own_level(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- As above.
					)
				)
			);

			// As WordPress's own counts are written (_update_post_term_count()).
			do_action( 'edit_term_taxonomy', $tt_id, $taxonomy->name ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own hook.
			$wpdb->update( $wpdb->term_taxonomy, array( 'count' => $count ), array( 'term_taxonomy_id' => $tt_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- WordPress's own counts are written so, and the caller cleans the term cache.
			do_action( 'edited_term_taxonomy', $tt_id, $taxonomy->name ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own hook.
		}
	}

	/**
	 * Counts a catch's location again, as its own level changes (see count_catches()).
	 *
	 * @param int $catch_id The catch's ID.
	 */
	public static function count_again_for( int $catch_id ): void {
		$tt_ids = wp_get_object_terms( $catch_id, self::TAXONOMY, array( 'fields' => 'tt_ids' ) );
		if ( is_array( $tt_ids ) && $tt_ids ) {
			wp_update_term_count_now( $tt_ids, self::TAXONOMY );
		}
	}

	/**
	 * Adds a location.
	 *
	 * @param string               $name   Its name. A name already in use is refused.
	 * @param array<string, mixed> $fields Its other fields, as update() takes them.
	 * @return int|\WP_Error The new location's term ID, or why it couldn't be added.
	 */
	public static function create( string $name, array $fields = array() ): int|\WP_Error {
		$valid = self::validate( array( 'name' => $name ) + $fields );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		$added = wp_insert_term( trim( $name ), self::TAXONOMY, array( 'description' => (string) ( $fields['description'] ?? '' ) ) );
		if ( is_wp_error( $added ) ) {
			return $added;
		}
		if ( isset( $fields['privacy_level'] ) ) {
			self::write_level( (int) $added['term_id'], $fields['privacy_level'] );
		}

		return (int) $added['term_id'];
	}

	/**
	 * Changes a location's fields.
	 *
	 * @param int                  $location_id The location's term ID.
	 * @param array<string, mixed> $changes     The fields that change: name, description (kept as
	 *                                          WordPress keeps a term's description),
	 *                                          privacy_level (one of Privacy_Rules::LEVELS, or ''
	 *                                          for the site's default) and gauge (its id and name,
	 *                                          as gauge() gives them, or null for none). A new
	 *                                          gauge has the location's catches' water looked up
	 *                                          again.
	 * @return true|\WP_Error True once they're saved, or why they couldn't be.
	 */
	public static function update( int $location_id, array $changes ): true|\WP_Error {
		if ( ! self::exists( $location_id ) ) {
			return self::no_such_location();
		}

		$valid = self::validate( $changes );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		$term_fields = array_intersect_key( $changes, array_flip( array( 'name', 'description' ) ) );
		if ( $term_fields ) {
			$updated = wp_update_term( $location_id, self::TAXONOMY, $term_fields );
			if ( is_wp_error( $updated ) ) {
				return $updated;
			}
		}
		if ( array_key_exists( 'privacy_level', $changes ) ) {
			self::write_level( $location_id, $changes['privacy_level'] );
		}
		if ( array_key_exists( 'gauge', $changes ) && self::gauge( $location_id ) !== $changes['gauge'] ) {
			self::write_gauge( $location_id, $changes['gauge'] );
		}

		return true;
	}

	/**
	 * A location's gauge, which its catches take their water conditions from.
	 *
	 * @param int $location_id The location's term ID.
	 * @return array{id: string, name: string}|null The gauge's ID, such as USGS-01646500, and its
	 *                                              name as the USGS gives it; or null for none.
	 */
	public static function gauge( int $location_id ): ?array {
		$gauge = json_decode( (string) get_term_meta( $location_id, self::GAUGE_KEY, true ), true );

		return self::is_gauge( $gauge )
			? array(
				'id'   => $gauge['id'],
				'name' => $gauge['name'],
			)
			: null;
	}

	/**
	 * A location's own privacy level.
	 *
	 * @param int $location_id The location's term ID.
	 * @return string One of Privacy_Rules::LEVELS, or '' if it goes by the site's default.
	 */
	public static function level( int $location_id ): string {
		$level = (string) get_term_meta( $location_id, self::PRIVACY_LEVEL_KEY, true );

		return in_array( $level, Privacy_Rules::LEVELS, true ) ? $level : '';
	}

	/**
	 * Merges a location into another: its catches and fishing sessions, in any status and trashed
	 * ones included, move to the other location, and it's deleted. A catch that the old location
	 * kept more private than the other one would takes the old location's level as its own, so
	 * merging never shows more of a catch than before. A session has no level of its own: it names
	 * the other location unless that one is Hidden, its title made again.
	 *
	 * @param int $location_id The location merged, which is deleted.
	 * @param int $into_id     The location it's merged into.
	 * @return true|\WP_Error True once it's merged, or why it couldn't be.
	 */
	public static function merge( int $location_id, int $into_id ): true|\WP_Error {
		if ( ! self::exists( $location_id ) || ! self::exists( $into_id ) ) {
			return self::no_such_location();
		}
		if ( $location_id === $into_id ) {
			return new \WP_Error( 'creel_merge_into_itself', __( 'A location can\'t be merged into itself.', 'creel' ), array( 'status' => 400 ) );
		}

		$old_level  = self::level_in_effect( $location_id );
		$new_level  = self::level_in_effect( $into_id );
		$kept_level = Privacy_Rules::most_private( $old_level, $new_level ) === $new_level ? '' : $old_level;

		foreach ( self::record_ids( $location_id ) as $record_id ) {
			if ( Sessions::POST_TYPE === get_post_type( $record_id ) ) {
				Sessions::move_to_location( $record_id, $into_id );
				continue;
			}
			Catches::move_to_location(
				$record_id,
				$into_id,
				'' === $kept_level ? null : Privacy_Rules::most_private( Catches::get( $record_id )->privacy_level, $kept_level )
			);
		}

		$deleted = wp_delete_term( $location_id, self::TAXONOMY );
		Sessions::remake_titles( $into_id );

		return is_wp_error( $deleted ) ? $deleted : true;
	}

	/**
	 * Deletes every location, with its notes, as creel is deleted with its data. The catches and
	 * fishing sessions at each are deleted first (Catches::delete_all(), Sessions::delete_all()).
	 */
	public static function delete_all(): void {
		$location_ids = get_terms(
			array(
				'taxonomy'   => self::TAXONOMY,
				'hide_empty' => false,
				'fields'     => 'ids',
			)
		);
		foreach ( is_array( $location_ids ) ? $location_ids : array() as $location_id ) {
			wp_delete_term( (int) $location_id, self::TAXONOMY );
		}
	}

	/**
	 * Whether a location has catches or fishing sessions, in any status and trashed ones included.
	 * A location that has is never deleted (see refuse_deleting()), only merged into another.
	 *
	 * @param int $location_id The location's term ID.
	 */
	public static function in_use( int $location_id ): bool {
		return (bool) self::record_ids( $location_id );
	}

	/**
	 * Takes away the right to delete a location in use (see in_use()): its row on the Locations screen
	 * has no Delete link, and WordPress's routes refuse it. Hooked to map_meta_cap.
	 *
	 * @param string[] $caps    The capabilities the user needs.
	 * @param string   $cap     The capability asked for.
	 * @param int      $user_id The user's ID.
	 * @param mixed[]  $args    The capability's arguments: for delete_term, the term's ID.
	 * @return string[] The capabilities the user needs.
	 */
	public static function refuse_deleting_in_use( array $caps, string $cap, int $user_id, array $args ): array {
		if ( 'delete_term' !== $cap || ! isset( $args[0] ) ) {
			return $caps;
		}

		$term = get_term( (int) $args[0] );

		return $term instanceof \WP_Term && self::TAXONOMY === $term->taxonomy && self::in_use( $term->term_id ) ? array( 'do_not_allow' ) : $caps;
	}

	/**
	 * Stops a location in use (see in_use()) from being deleted where WordPress doesn't ask about each
	 * location, as the Locations screen's bulk Delete does. Hooked to pre_delete_term.
	 *
	 * @param int    $term_id  The term's ID.
	 * @param string $taxonomy The term's taxonomy.
	 */
	public static function refuse_deleting( int $term_id, string $taxonomy ): void {
		if ( self::TAXONOMY !== $taxonomy || ! self::in_use( $term_id ) ) {
			return;
		}

		$location = get_term( $term_id, self::TAXONOMY );
		wp_die(
			esc_html(
				sprintf(
					/* translators: %s: a location's name. */
					__( '%s has catches or fishing sessions, so it can\'t be deleted. Merge it into another location instead, on its edit screen.', 'creel' ),
					$location instanceof \WP_Term ? self::plain_name( $location ) : ''
				)
			),
			esc_html__( 'The location is in use', 'creel' ),
			array(
				'response'  => 409,
				'back_link' => true,
			)
		);
	}

	/**
	 * The level a location gives its catches: its own, or else the site's default.
	 *
	 * @param int $location_id The location's term ID.
	 * @return string One of Privacy_Rules::LEVELS.
	 */
	public static function level_in_effect( int $location_id ): string {
		$level = self::level( $location_id );

		return '' !== $level ? $level : Settings::privacy()->default_level;
	}

	/**
	 * Every location, by name.
	 *
	 * @return \WP_Term[]
	 */
	public static function all(): array {
		$locations = get_terms(
			array(
				'taxonomy'           => self::TAXONOMY,
				'hide_empty'         => false,
				'orderby'            => 'name',
				self::EVERY_LOCATION => true,
			)
		);

		return is_array( $locations ) ? $locations : array();
	}

	/**
	 * Every location, nearest first: by the distance from a position to the location's nearest
	 * catch with a position, drafts included. Locations with no such catch come last, by name, as
	 * every location does with no position.
	 *
	 * @param Position|null $from The position, or null for none.
	 * @return array<int, array{location: \WP_Term, distance: float|null}> Each location, with its
	 *                                                                     distance in metres, or
	 *                                                                     null if it has none.
	 */
	public static function by_distance( ?Position $from ): array {
		if ( ! $from ) {
			return array_map(
				static fn( \WP_Term $location ): array => array(
					'location' => $location,
					'distance' => null,
				),
				self::all()
			);
		}

		$catch_ids = get_posts(
			array(
				'post_type'      => Catches::POST_TYPE,
				'post_status'    => self::PLACED_BY,
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Asked for while placing one catch.
					array(
						'taxonomy' => self::TAXONOMY,
						'operator' => 'EXISTS',
					),
				),
			)
		);

		$nearest = array();
		if ( $catch_ids ) {
			update_meta_cache( 'post', $catch_ids );
			$located = wp_get_object_terms( $catch_ids, self::TAXONOMY, array( 'fields' => 'all_with_object_id' ) );
			foreach ( is_array( $located ) ? $located : array() as $location ) {
				$position = Catches::position( (int) $location->object_id );
				if ( $position ) {
					$distance                      = $from->distance_to( $position );
					$nearest[ $location->term_id ] = min( $distance, $nearest[ $location->term_id ] ?? INF );
				}
			}
		}

		$listed = array_map(
			static fn( \WP_Term $location ): array => array(
				'location' => $location,
				'distance' => $nearest[ $location->term_id ] ?? null,
			),
			self::all()
		);
		// Sorting is stable, so locations without a distance stay by name.
		usort( $listed, static fn( array $a, array $b ): int => ( $a['distance'] ?? INF ) <=> ( $b['distance'] ?? INF ) );

		return $listed;
	}

	/**
	 * The location suggested for a catch: the nearest to its position (see by_distance()), if that
	 * location's nearest catch is within the suggestion distance (Settings › creel › Privacy), or
	 * else its fishing session's location. Farther away, a new place never quietly gets an old name.
	 *
	 * @param Position|null $from       The catch's position, or null if it has none.
	 * @param int           $session_id The catch's fishing session, or 0 for none.
	 * @return array{location: \WP_Term, distance: float|null}|null The location with its distance
	 *                                                              in metres (null for the
	 *                                                              session's), or null for none.
	 */
	public static function suggestion( ?Position $from, int $session_id = 0 ): ?array {
		$nearest = self::by_distance( $from )[0] ?? null;
		if ( null !== $nearest && null !== $nearest['distance'] && $nearest['distance'] <= Settings::privacy()->suggestion_distance_km * 1000 ) {
			return $nearest;
		}

		$session = $session_id ? Sessions::get( $session_id ) : null;

		return $session?->location
			? array(
				'location' => $session->location,
				'distance' => null,
			)
			: null;
	}

	/**
	 * A location with its distance, as the routes that suggest a location give it.
	 *
	 * @param array{location: \WP_Term, distance: float|null} $located The location and its distance.
	 * @return array{id: int, name: string, distance: float|null} The name as plain text, and the
	 *                                                            distance in metres, to the nearest
	 *                                                            metre, or null for none.
	 */
	public static function described( array $located ): array {
		return array(
			'id'       => $located['location']->term_id,
			'name'     => self::plain_name( $located['location'] ),
			'distance' => null === $located['distance'] ? null : round( $located['distance'] ),
		);
	}

	/**
	 * A location's name as plain text, as it was typed: WordPress keeps names with & and < escaped.
	 *
	 * @param \WP_Term $location The location.
	 */
	public static function plain_name( \WP_Term $location ): string {
		return wp_specialchars_decode( $location->name, ENT_QUOTES );
	}

	/**
	 * Checks fields before they're saved.
	 *
	 * @param array<string, mixed> $changes The fields, as update() takes them.
	 * @return true|\WP_Error True if every field is valid, or the first that isn't (HTTP status 400).
	 */
	public static function validate( array $changes ): true|\WP_Error {
		foreach ( $changes as $field => $value ) {
			$message = match ( $field ) {
				'name'          => is_string( $value ) && '' !== trim( $value ) ? '' : __( 'A location needs a name.', 'creel' ),
				'description'   => is_string( $value ) ? '' : __( 'A location\'s description must be text.', 'creel' ),
				'privacy_level' => '' === $value || in_array( $value, Privacy_Rules::LEVELS, true ) ? '' : __( 'A location\'s privacy level must be exact, approximate, location_name or hidden, or empty to go by the site\'s default.', 'creel' ),
				'gauge'         => ( null === $value || self::is_gauge( $value ) ? '' : __( 'A location\'s gauge must be a gauge\'s ID, such as USGS-01646500, with its name, or none.', 'creel' ) ),
				/* translators: %s: the name of a field that doesn't exist. */
				default         => sprintf( __( 'Locations have no field called %s.', 'creel' ), $field ),
			};

			if ( '' !== $message ) {
				return new \WP_Error(
					'creel_invalid_location_field',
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
	 * Saves a location's own privacy level, or removes it to go by the site's default.
	 *
	 * @param int    $location_id The location's term ID.
	 * @param string $level       The level, already validated, or ''.
	 */
	private static function write_level( int $location_id, string $level ): void {
		if ( '' === $level ) {
			delete_term_meta( $location_id, self::PRIVACY_LEVEL_KEY );
		} else {
			update_term_meta( $location_id, self::PRIVACY_LEVEL_KEY, $level );
		}

		// A session's made title never names a Hidden location.
		Sessions::remake_titles( $location_id );
	}

	/**
	 * The catches at a location, drafts included and trashed ones left out.
	 *
	 * @param int $location_id The location's term ID.
	 * @return int[] Their IDs.
	 */
	public static function catch_ids( int $location_id ): array {
		return get_posts(
			array(
				'post_type'      => Catches::POST_TYPE,
				'post_status'    => self::PLACED_BY,
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Asked for only as a location's gauge is looked for or changed.
					array(
						'taxonomy' => self::TAXONOMY,
						'terms'    => $location_id,
					),
				),
			)
		);
	}

	/**
	 * Saves a location's gauge, or removes it, and has its catches' water looked up again.
	 *
	 * @param int                                  $location_id The location's term ID.
	 * @param array{id: string, name: string}|null $gauge       The gauge, already validated, or null.
	 */
	private static function write_gauge( int $location_id, ?array $gauge ): void {
		if ( null === $gauge ) {
			delete_term_meta( $location_id, self::GAUGE_KEY );
		} else {
			update_term_meta(
				$location_id,
				self::GAUGE_KEY,
				wp_slash(
					(string) wp_json_encode(
						array(
							'id'   => $gauge['id'],
							'name' => trim( $gauge['name'] ),
						)
					)
				)
			);
		}

		foreach ( self::catch_ids( $location_id ) as $catch_id ) {
			Conditions_Queue::queue_if_changed( $catch_id );
		}
	}

	/**
	 * Whether something is a gauge, as gauge() gives one: an ID such as USGS-01646500, and a name.
	 *
	 * @param mixed $gauge The thing.
	 */
	private static function is_gauge( mixed $gauge ): bool {
		return is_array( $gauge ) && 2 === count( $gauge )
			&& is_string( $gauge['id'] ?? null ) && 1 === preg_match( self::GAUGE_ID, $gauge['id'] )
			&& is_string( $gauge['name'] ?? null ) && '' !== trim( $gauge['name'] );
	}

	/**
	 * The catches and fishing sessions at a location, in any status and trashed ones included.
	 *
	 * @param int $location_id The location's term ID.
	 * @return int[] Their IDs.
	 */
	private static function record_ids( int $location_id ): array {
		$record_ids = get_objects_in_term( $location_id, self::TAXONOMY );

		return is_array( $record_ids ) ? array_map( 'intval', $record_ids ) : array();
	}

	/**
	 * Whether there's a location with a term ID.
	 *
	 * @param int $location_id The term ID.
	 */
	private static function exists( int $location_id ): bool {
		$term = get_term( $location_id, self::TAXONOMY );

		return $term instanceof \WP_Term;
	}

	/**
	 * Why a location can't be read or changed when there's no such location.
	 */
	public static function no_such_location(): \WP_Error {
		return new \WP_Error( 'creel_no_such_location', __( 'There is no such location.', 'creel' ), array( 'status' => 404 ) );
	}
}
