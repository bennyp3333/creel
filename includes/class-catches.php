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
 * A catch is a post of the creel_catch type, its species a creel_species term, its location a
 * creel_location term (see Locations), and its other fields post meta. WordPress itself writes a
 * catch's post when it's saved on the edit screen or through REST, so those screens and routes
 * declare the fields they're changing first. Whoever
 * writes the post, the hooks here then work out what follows from the fields: WordPress's date
 * (the catch moment in the site's time zone, so catches sort by when the fish was caught) and the address.
 */
final class Catches {

	/**
	 * The catch post type.
	 */
	public const POST_TYPE = 'creel_catch';

	/**
	 * The species taxonomy (see Species). A catch has one species.
	 */
	public const SPECIES = Species::TAXONOMY;

	/**
	 * Where each field is stored: post meta keys, hidden from WordPress's Custom Fields box.
	 */
	private const META_KEYS = array(
		'local_date'       => '_creel_local_date',
		'local_time'       => '_creel_local_time',
		'utc_offset'       => '_creel_utc_offset',
		'length_cm'        => '_creel_length_cm',
		'weight_kg'        => '_creel_weight_kg',
		'kept_or_released' => '_creel_kept_or_released',
		'private_note'     => '_creel_private_note',
		'featured'         => '_creel_featured',
		'privacy_level'    => '_creel_privacy_level',
		'session'          => '_creel_session',
	);

	/**
	 * Where a catch's position is stored: its latitude and longitude, as decimal degrees.
	 */
	private const POSITION_KEYS = array(
		'latitude'  => '_creel_latitude',
		'longitude' => '_creel_longitude',
	);

	/**
	 * Where a catch keeps the cell its position falls in, at the site's cell size, by the cell's ID.
	 */
	private const CELL_KEY = '_creel_cell';

	/**
	 * The privacy levels a catch can take as its own: those that can make it more private than
	 * its location or the site's default. Exact never can.
	 */
	public const OWN_PRIVACY_LEVELS = array( Privacy_Rules::APPROXIMATE, Privacy_Rules::LOCATION_NAME, Privacy_Rules::HIDDEN );

	/**
	 * The statuses of an unpublished catch, which Finish catches lists: a draft, or a catch pending
	 * review. A Private catch isn't waiting to be published.
	 */
	public const UNPUBLISHED = array( 'draft', 'pending' );

	/**
	 * The statuses of every catch outside the Trash, as wp-admin's All counts them: published,
	 * scheduled, unpublished and Private.
	 */
	private const OUTSIDE_THE_TRASH = array( 'publish', 'future', 'draft', 'pending', 'private' );

	/**
	 * The background job that makes catches' cells again at the site's cell size.
	 */
	public const REMAKE_CELLS = 'creel_remake_cells';

	/**
	 * How many catches' cells are made again at a time.
	 */
	private const CELLS_PER_BATCH = 100;

	/**
	 * Where a catch's time zone is stored: the site's, taken when the catch is first dated.
	 */
	private const TIME_ZONE_KEY = '_creel_time_zone';

	/**
	 * Where a catch notes that its title was given, rather than made from its species and size.
	 */
	private const TITLE_GIVEN_KEY = '_creel_title_given';

	/**
	 * Where a catch notes that the angler picked it by hand as its species' personal best: '1', or
	 * none. A species has one at most, whatever their statuses, and it counts once it's published.
	 */
	private const HAND_PICK_KEY = '_creel_personal_best';

	/**
	 * Where a catch keeps the order of its photos: their attachment IDs, separated by commas. The
	 * photos themselves are attachments whose parent is the catch.
	 */
	private const MEDIA_KEY = '_creel_media';

	/**
	 * A catch's gear fields, and the kind of gear each is picked from (see Gear::KINDS). The combo's
	 * parts are copied onto the catch when it's picked, so each catch keeps the parts it was caught
	 * with however the combo changes later.
	 */
	public const GEAR_FIELDS = array(
		'combo'     => 'combo',
		'rod'       => 'rod',
		'reel'      => 'reel',
		'main_line' => 'line',
		'leader'    => 'line',
		'bait'      => 'bait',
		'tackle'    => 'tackle',
	);

	/**
	 * Where a catch keeps its gear: one gear item's ID per field, and one row per tackle item, in order.
	 */
	private const GEAR_KEYS = array(
		'combo'     => '_creel_combo',
		'rod'       => '_creel_rod',
		'reel'      => '_creel_reel',
		'main_line' => '_creel_main_line',
		'leader'    => '_creel_leader',
		'bait'      => '_creel_bait',
		'tackle'    => '_creel_tackle',
	);

	/**
	 * Lets the Discussion setting that closes comments on posts older than so many days close them
	 * on old catches too, as WordPress does only for posts. Hooked to close_comments_for_post_types.
	 *
	 * @param string[] $post_types The post types whose old posts take no more comments.
	 * @return string[]
	 */
	public static function close_old_comments( array $post_types ): array {
		$post_types[] = self::POST_TYPE;

		return $post_types;
	}

	/**
	 * Registers the catch post type and the catch meta. Hooked to init.
	 */
	public static function register(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'           => array(
					'name'          => __( 'Catches', 'creel' ),
					'singular_name' => __( 'Catch', 'creel' ),
					'all_items'     => __( 'All Catches', 'creel' ),
					'add_new_item'  => __( 'Add New Catch', 'creel' ),
					'edit_item'     => __( 'Edit Catch', 'creel' ),
				),
				'menu_icon'        => Menu_Icons::catches(),
				'public'           => true,
				'show_in_rest'     => true,
				// Its REST route answers only creel's editors (Rest_Lockdown).
				'rest_base'        => 'catches',
				// Visitors comment with WordPress's own comments, under the Discussion settings.
				'supports'         => array( 'title', 'comments' ),
				// No list of its own: the Catches page is an ordinary Page (see Journal_Pages), and a
				// catch's address stays /catches/<name>/ whatever that page's is.
				'has_archive'      => false,
				'rewrite'          => array(
					'slug'       => 'catches',
					'with_front' => false,
					'feeds'      => false,
				),
				// One permission covers everything done to catches.
				'capability_type'  => array( 'creel_catch', 'creel_catches' ),
				'capabilities'     => array_fill_keys(
					array( 'edit_posts', 'edit_others_posts', 'edit_private_posts', 'edit_published_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'delete_private_posts', 'delete_published_posts', 'delete_others_posts', 'create_posts' ),
					Permissions::EDIT_CATCHES
				),
				'map_meta_cap'     => true,
				'delete_with_user' => false,
			)
		);

		// The meta is registered so WordPress knows the catch's facts (ADR 0001), and kept out of its
		// REST meta: only this class reads and writes it, and Catch_Rest's fields carry it, the
		// private note and the position only for editing. WordPress refuses direct writes to these
		// protected keys (XML-RPC's custom fields, for one), so every change goes through this class.
		foreach ( array( ...array_values( self::META_KEYS ), ...array_values( self::POSITION_KEYS ), self::CELL_KEY, self::TIME_ZONE_KEY, self::TITLE_GIVEN_KEY, self::HAND_PICK_KEY, self::MEDIA_KEY, ...array_values( self::GEAR_KEYS ) ) as $meta_key ) {
			register_post_meta(
				self::POST_TYPE,
				$meta_key,
				array(
					'type'         => 'string',
					// A catch has many tackle items, one row each.
					'single'       => self::GEAR_KEYS['tackle'] !== $meta_key,
					'show_in_rest' => false,
				)
			);
		}
	}

	/**
	 * Adds a draft catch.
	 *
	 * @param array<string, mixed> $fields The catch's fields: species and location (each a term ID
	 *                                     or a name, found or added, or null for none), local_date
	 *                                     (left out or '' to start on its session's date, if it has
	 *                                     one), local_time and utc_offset (left out
	 *                                     or '' to take it from the site's time zone), position (a
	 *                                     Position, or null for none), privacy_level (one of
	 *                                     OWN_PRIVACY_LEVELS, or '' for none), session (a fishing
	 *                                     session's ID, or 0 for none), the gear (see GEAR_FIELDS:
	 *                                     each a gear item's ID, a name, found or added as an item of
	 *                                     that field's kind, or 0 for none; tackle a list of them)
	 *                                     and the rest of what validate() checks.
	 * @return int|\WP_Error The new catch's ID, or why it couldn't be added.
	 */
	public static function create( array $fields ): int|\WP_Error {
		$valid = self::validate( $fields );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		self::declare_changes( 0, self::starting_fields( $fields ) );

		return wp_insert_post(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => 'draft',
			),
			true
		);
	}

	/**
	 * The fields a new catch starts with, wherever it's made: one made in a fishing session starts
	 * on the session's date unless it's given its own, and, given no gear, with the gear of the
	 * session's previous catch (see carried_over_gear()). A stand-alone catch starts with no gear.
	 *
	 * @param array<string, mixed> $fields The fields given, as create() takes them, already valid.
	 * @return array<string, mixed> The fields to make it with.
	 */
	public static function starting_fields( array $fields ): array {
		$session_id = empty( $fields['session'] ) ? 0 : (int) $fields['session'];
		$session    = $session_id ? Sessions::get( $session_id ) : null;
		if ( $session && '' === (string) ( $fields['local_date'] ?? '' ) ) {
			$fields['local_date'] = $session->local_date;
		}
		if ( $session && ! array_intersect_key( $fields, self::GEAR_FIELDS ) ) {
			$fields += self::carried_over_gear( $session_id )->fields();
		}

		return $fields;
	}

	/**
	 * Whether any catch uses a gear item, in any of its gear fields: catches of every status count,
	 * trashed ones included, since one may come back with its gear.
	 *
	 * @param int $gear_id The item's ID.
	 */
	public static function gear_in_use( int $gear_id ): bool {
		return (bool) get_posts( self::using_gear( $gear_id ) + array( 'no_found_rows' => true ) );
	}

	/**
	 * How many catches use a gear item, counted as gear_in_use() asks: catches of every status,
	 * trashed ones included.
	 *
	 * @param int $gear_id The item's ID.
	 */
	public static function count_using_gear( int $gear_id ): int {
		return (int) ( new \WP_Query( self::using_gear( $gear_id ) ) )->found_posts;
	}

	/**
	 * The query for the catches that use a gear item, in any of their gear fields, one at a time.
	 *
	 * @param int $gear_id The item's ID.
	 * @return array<string, mixed> The query, as WP_Query takes it.
	 */
	private static function using_gear( int $gear_id ): array {
		$fields = array( 'relation' => 'OR' );
		foreach ( self::GEAR_KEYS as $meta_key ) {
			$fields[] = array(
				'key'   => $meta_key,
				'value' => (string) $gear_id,
			);
		}

		return array(
			'post_type'      => self::POST_TYPE,
			'post_status'    => array_values( get_post_stati() ),
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_query'     => $fields, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Asked when gear is about to be deleted, as wp-admin checks a Trash link, and as the gear editor opens.
		);
	}

	/**
	 * How many catches were made with each gear item, in any of its gear fields, all counted in one
	 * query: published catches, or drafts too. A catch keeps a copy of its combo's parts, so a rod,
	 * reel or line counts the catches its combos made while it was in them. Catches in the Trash
	 * aren't counted.
	 *
	 * @param bool $with_drafts Whether drafts count too, as on the Gear list.
	 * @return array<int, int> Each item's count, by the item's ID, for the items those catches used.
	 */
	public static function counts_by_gear( bool $with_drafts = false ): array {
		global $wpdb;

		$meta_keys = array_values( self::GEAR_KEYS );
		$statuses  = $with_drafts ? self::OUTSIDE_THE_TRASH : array( 'publish' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One query for every item's count, once a Gear page, Gear card or Gear list.
		$counts = $wpdb->get_results(
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- A placeholder for each status and meta key, as many as there are.
			$wpdb->prepare(
				"SELECT meta.meta_value AS gear_id, COUNT( DISTINCT meta.post_id ) AS catches
				FROM {$wpdb->postmeta} AS meta
				INNER JOIN {$wpdb->posts} AS catches ON catches.ID = meta.post_id
				WHERE catches.post_type = %s
				AND catches.post_status IN (" . implode( ',', array_fill( 0, count( $statuses ), '%s' ) ) . ')
				AND meta.meta_key IN (' . implode( ',', array_fill( 0, count( $meta_keys ), '%s' ) ) . ')
				GROUP BY meta.meta_value',
				array( self::POST_TYPE, ...$statuses, ...$meta_keys )
			)
		);

		return array_column( array_map( static fn( object $row ): array => array( (int) $row->gear_id, (int) $row->catches ), $counts ), 1, 0 );
	}

	/**
	 * How many catches each of some fishing sessions holds, how many of them are drafts, and how
	 * many of each species, drafts included, all counted in one query. Catches in the Trash aren't
	 * counted, and a catch with no species counts only among the catches.
	 *
	 * @param int[] $session_ids The sessions' IDs.
	 * @return array<int, array{catches: int, drafts: int, species: array<int, int>}> Each session's
	 *         counts, by its ID, its species' counts by their term IDs; for each session asked about.
	 */
	public static function tally_by_session( array $session_ids ): array {
		global $wpdb;

		$session_ids = array_values( array_unique( array_filter( array_map( 'intval', $session_ids ) ) ) );
		$tallies     = array_fill_keys(
			$session_ids,
			array(
				'catches' => 0,
				'drafts'  => 0,
				'species' => array(),
			)
		);
		if ( ! $session_ids ) {
			return $tallies;
		}

		$statuses = self::OUTSIDE_THE_TRASH;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One query for every row of All Sessions.
		$catches = $wpdb->get_results(
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- A placeholder for each session and status, as many as there are.
			$wpdb->prepare(
				"SELECT session.meta_value AS session_id, catches.ID AS catch_id, catches.post_status AS status, species.term_id AS species_id
				FROM {$wpdb->postmeta} AS session
				INNER JOIN {$wpdb->posts} AS catches ON catches.ID = session.post_id
				LEFT JOIN ( {$wpdb->term_relationships} AS relationships
					INNER JOIN {$wpdb->term_taxonomy} AS species ON species.term_taxonomy_id = relationships.term_taxonomy_id AND species.taxonomy = %s )
					ON relationships.object_id = catches.ID
				WHERE session.meta_key = %s
				AND session.meta_value IN (" . implode( ',', array_fill( 0, count( $session_ids ), '%s' ) ) . ')
				AND catches.post_type = %s
				AND catches.post_status IN (' . implode( ',', array_fill( 0, count( $statuses ), '%s' ) ) . ')',
				array( Species::TAXONOMY, self::META_KEYS['session'], ...array_map( 'strval', $session_ids ), self::POST_TYPE, ...$statuses )
			)
		);

		$counted = array();
		foreach ( $catches as $catch ) {
			$session_id = (int) $catch->session_id;
			if ( ! isset( $counted[ $catch->catch_id ] ) ) {
				$counted[ $catch->catch_id ] = true;
				++$tallies[ $session_id ]['catches'];
				if ( in_array( $catch->status, self::UNPUBLISHED, true ) ) {
					++$tallies[ $session_id ]['drafts'];
				}
			}
			if ( null !== $catch->species_id ) {
				$species_id                                       = (int) $catch->species_id;
				$tallies[ $session_id ]['species'][ $species_id ] = ( $tallies[ $session_id ]['species'][ $species_id ] ?? 0 ) + 1;
			}
		}

		return $tallies;
	}

	/**
	 * The gear a new catch in a fishing session starts with: its previous catch's, with the parts as
	 * they were on it, so a part swapped there carries on (see caught_before()).
	 *
	 * @param int $session_id The session's ID.
	 * @param int $catch_id   The catch, or 0 for one not made yet.
	 * @return Catch_Gear The gear, empty if no catch in the session comes before it.
	 */
	public static function carried_over_gear( int $session_id, int $catch_id = 0 ): Catch_Gear {
		$before = self::caught_before( $session_id, $catch_id );

		return $before ? self::stored_gear( end( $before ) ) : new Catch_Gear();
	}

	/**
	 * The catches of a fishing session caught before a catch, in the order they were caught: all of
	 * them for a catch not in the session yet, such as one being added, which comes last.
	 *
	 * @param int $session_id The session's ID.
	 * @param int $catch_id   The catch, or 0 for one not made yet.
	 * @return int[] Their IDs.
	 */
	private static function caught_before( int $session_id, int $catch_id ): array {
		$caught = self::in_session( $session_id );
		$place  = array_search( $catch_id, $caught, true );

		return false === $place ? $caught : array_slice( $caught, 0, $place );
	}

	/**
	 * The gear each combo used earlier in a fishing session comes back with when a catch there
	 * switches to it: that of the combo's latest catch before it in the session, its parts, bait
	 * and tackle as they were on it, so two or three rigged combos each keep their own gear.
	 *
	 * @param int $session_id The session's ID.
	 * @param int $catch_id   The catch switching combos, or 0 for one not made yet.
	 * @return array<int, Catch_Gear> The gear by combo, for each combo a catch before it used.
	 */
	public static function recalled_gear_by_combo( int $session_id, int $catch_id = 0 ): array {
		$by_combo = array();
		// In the order they were caught, so each combo's latest catch is the one kept.
		foreach ( self::caught_before( $session_id, $catch_id ) as $other_id ) {
			$gear = self::stored_gear( $other_id );
			if ( $gear->combo ) {
				$by_combo[ $gear->combo ] = $gear;
			}
		}

		return $by_combo;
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
			return self::no_such_catch();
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
	 * Moves a catch to another location, as merging locations does, whatever its status, trashed
	 * included. Unlike update(), it doesn't save the catch's post, which a trashed catch can't be.
	 * Its water is looked up again, from the other location's gauge.
	 *
	 * @param int         $catch_id      The catch's ID.
	 * @param int         $location_id   The location's term ID.
	 * @param string|null $privacy_level Its own privacy level from now on, one of
	 *                                   OWN_PRIVACY_LEVELS, or null to keep the one it has.
	 */
	public static function move_to_location( int $catch_id, int $location_id, ?string $privacy_level ): void {
		// The level first, so the new location counts the catch by it.
		if ( null !== $privacy_level ) {
			update_post_meta( $catch_id, self::META_KEYS['privacy_level'], $privacy_level );
		}
		wp_set_object_terms( $catch_id, array( $location_id ), Locations::TAXONOMY );
		Conditions_Queue::queue_if_changed( $catch_id );
	}

	/**
	 * Moves a catch to another species, as merging species does, whatever its status, trashed
	 * included. A catch that isn't trashed is saved again, so its made title and its address follow
	 * the new species, and WordPress redirects a published one's old address; a trashed one follows
	 * once it's restored. Unlike update(), it isn't the user giving the species to a catch, so the
	 * user's recent species stay as they were.
	 *
	 * @param int $catch_id   The catch's ID.
	 * @param int $species_id The species' term ID.
	 */
	public static function move_to_species( int $catch_id, int $species_id ): void {
		wp_set_object_terms( $catch_id, array( $species_id ), self::SPECIES );
		if ( 'trash' !== get_post_status( $catch_id ) ) {
			wp_update_post( array( 'ID' => $catch_id ) );
		}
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
	 * How many catches are unpublished: drafts and catches pending review, which Finish catches
	 * lists. A new catch that Add New hasn't saved yet isn't one.
	 *
	 * @return int The number.
	 */
	public static function count_unpublished(): int {
		$counts = wp_count_posts( self::POST_TYPE );

		return array_sum( array_map( static fn( string $status ): int => (int) ( $counts->{$status} ?? 0 ), self::UNPUBLISHED ) );
	}

	/**
	 * How many catches the journal holds, whatever their status, the Trash included. A new catch
	 * that Add New hasn't saved yet isn't one.
	 *
	 * @return int The number.
	 */
	public static function count_all(): int {
		$counts = (array) wp_count_posts( self::POST_TYPE );
		unset( $counts['auto-draft'] );

		return (int) array_sum( $counts );
	}

	/**
	 * Whether a catch is a draft, as photo import makes them, rather than published or scheduled.
	 *
	 * @param int $catch_id The catch's ID.
	 * @return bool Whether it is a catch, and a draft.
	 */
	public static function is_draft( int $catch_id ): bool {
		return self::POST_TYPE === get_post_type( $catch_id ) && 'draft' === get_post_status( $catch_id );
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
			$utc_offset = Local_Time::zone_offset( $time_zone, $local_date, $local_time );
		}

		return new Catch_Fields(
			species: is_array( $species ) ? reset( $species ) : null,
			local_date: $local_date,
			local_time: $local_time,
			utc_offset: $utc_offset,
			utc_offset_given: '' !== $given,
			time_zone: $time_zone,
			length_cm: self::stored_size( $catch_id, 'length_cm' ),
			weight_kg: self::stored_size( $catch_id, 'weight_kg' ),
			kept_or_released: (string) get_post_meta( $catch_id, self::META_KEYS['kept_or_released'], true ),
			title: (string) get_post_field( 'post_title', $catch_id, 'raw' ),
			title_given: '1' === get_post_meta( $catch_id, self::TITLE_GIVEN_KEY, true ),
			notes: (string) get_post_field( 'post_content', $catch_id, 'raw' ),
			featured: '1' === get_post_meta( $catch_id, self::META_KEYS['featured'], true ),
			hand_picked: '1' === get_post_meta( $catch_id, self::HAND_PICK_KEY, true ),
			privacy_level: (string) get_post_meta( $catch_id, self::META_KEYS['privacy_level'], true ),
			media: self::stored_media( $catch_id ),
			location: self::stored_location( $catch_id ),
			session: self::stored_session( $catch_id ),
			gear: self::stored_gear( $catch_id ),
		);
	}

	/**
	 * A catch's gear as stored. An item counts while it's gear of its field's kind outside the
	 * Trash, as a combo's parts do (see Gear::get()), so one changed to another kind leaves the catch.
	 *
	 * @param int $catch_id The catch's ID.
	 */
	private static function stored_gear( int $catch_id ): Catch_Gear {
		$one    = static function ( string $field ) use ( $catch_id ): int {
			$gear_id = (int) get_post_meta( $catch_id, self::GEAR_KEYS[ $field ], true );

			return $gear_id && Gear::is_in_catalog( $gear_id, self::GEAR_FIELDS[ $field ] ) ? $gear_id : 0;
		};
		$tackle = array_map( 'intval', (array) get_post_meta( $catch_id, self::GEAR_KEYS['tackle'], false ) );

		return new Catch_Gear(
			combo: $one( 'combo' ),
			rod: $one( 'rod' ),
			reel: $one( 'reel' ),
			main_line: $one( 'main_line' ),
			leader: $one( 'leader' ),
			bait: $one( 'bait' ),
			tackle: array_values( array_filter( $tackle, static fn( int $gear_id ): bool => Gear::is_in_catalog( $gear_id, self::GEAR_FIELDS['tackle'] ) ) ),
		);
	}

	/**
	 * A catch's fishing session as stored, while it's a session outside the Trash.
	 *
	 * @param int $catch_id The catch's ID.
	 * @return int The session's ID, or 0 for none.
	 */
	private static function stored_session( int $catch_id ): int {
		$session_id = (int) get_post_meta( $catch_id, self::META_KEYS['session'], true );

		return self::is_session( $session_id ) ? $session_id : 0;
	}

	/**
	 * A catch's location as stored. It's read past get_the_terms(), which public outputs see only as
	 * Public_View allows (see Public_Locations).
	 *
	 * @param int $catch_id The catch's ID.
	 */
	private static function stored_location( int $catch_id ): ?\WP_Term {
		$locations = wp_get_object_terms( $catch_id, Locations::TAXONOMY );

		return is_array( $locations ) && $locations ? reset( $locations ) : null;
	}

	/**
	 * The term ID of a catch's species as stored, or 0 for none.
	 *
	 * @param int $catch_id The catch's ID.
	 */
	private static function stored_species_id( int $catch_id ): int {
		$species = get_the_terms( $catch_id, self::SPECIES );

		return is_array( $species ) && $species ? reset( $species )->term_id : 0;
	}

	/**
	 * A catch's exact position, for its editors. It's kept out of get(), and public pages read a
	 * catch only through Public_View, which gives it only while the catch may show it.
	 *
	 * @param int $catch_id The catch's ID.
	 * @return Position|null Its position, or null if it has none.
	 */
	public static function position( int $catch_id ): ?Position {
		if ( self::POST_TYPE !== get_post_type( $catch_id ) ) {
			return null;
		}

		$latitude  = (string) get_post_meta( $catch_id, self::POSITION_KEYS['latitude'], true );
		$longitude = (string) get_post_meta( $catch_id, self::POSITION_KEYS['longitude'], true );

		return '' === $latitude || '' === $longitude ? null : new Position( (float) $latitude, (float) $longitude );
	}

	/**
	 * Every catch with a position, for its editors, published or not but none in the Trash, newest
	 * first. Their positions are read with them, so position() takes no more queries.
	 *
	 * @return int[] Their IDs.
	 */
	public static function with_position(): array {
		$catch_ids = array_map(
			'intval',
			get_posts(
				array(
					'post_type'      => self::POST_TYPE,
					'post_status'    => self::OUTSIDE_THE_TRASH,
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
					'orderby'        => array(
						'date' => 'DESC',
						'ID'   => 'DESC',
					),
					'meta_key'       => self::POSITION_KEYS['latitude'], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- The angler's own map, in wp-admin.
				)
			)
		);
		self::read_ahead( $catch_ids );

		return $catch_ids;
	}

	/**
	 * The cell a catch's position falls in, as it was saved with the catch.
	 *
	 * @param int $catch_id The catch's ID.
	 * @return Cell|null Its cell, or null if it has no position.
	 */
	public static function cell( int $catch_id ): ?Cell {
		return self::POST_TYPE === get_post_type( $catch_id ) ? Cell::from_id( (string) get_post_meta( $catch_id, self::CELL_KEY, true ) ) : null;
	}

	/**
	 * How much visitors see today of where a catch was made: the most private of its own level,
	 * its location's level (or else the site's default) and the fade-to level once its exact
	 * period is over.
	 *
	 * @param int $catch_id The catch's ID.
	 * @return string One of Privacy_Rules::LEVELS.
	 */
	public static function effective_level( int $catch_id ): string {
		$fields = self::get( $catch_id );

		return self::level_in_effect( $fields ? $fields->privacy_level : '', $fields?->location, $fields ? $fields->local_date : '' );
	}

	/**
	 * What gives a catch the level effective_level() gives it: its own level, its location's, or
	 * the site's (its default level, or the fade-to level once the catch's exact period is over).
	 * When more than one gives it, the catch's own counts first, then its location's.
	 *
	 * @param int $catch_id The catch's ID.
	 * @return string 'catch', 'location' or 'site'.
	 */
	public static function level_set_by( int $catch_id ): string {
		$fields = self::get( $catch_id );
		$level  = self::effective_level( $catch_id );
		if ( $fields && $fields->privacy_level === $level ) {
			return 'catch';
		}

		return $fields?->location && Locations::level( $fields->location->term_id ) === $level ? 'location' : 'site';
	}

	/**
	 * How much the public sees of where a catch was made, as effective_level() gives it, from what a
	 * summary holds.
	 *
	 * @param Catch_Summary $summary The catch's summary.
	 * @return string One of Privacy_Rules::LEVELS.
	 */
	public static function effective_level_of( Catch_Summary $summary ): string {
		return self::level_in_effect( $summary->privacy_level, $summary->location, $summary->local_date );
	}

	/**
	 * How much the public sees of where a catch was made (see effective_level()).
	 *
	 * @param string        $own_level  The catch's own level, or '' for none.
	 * @param \WP_Term|null $location   Its location, or null for none.
	 * @param string        $local_date Its date, as YYYY-MM-DD, or ''.
	 * @return string One of Privacy_Rules::LEVELS.
	 */
	private static function level_in_effect( string $own_level, ?\WP_Term $location, string $local_date ): string {
		return Privacy_Rules::effective_level( Settings::privacy(), $own_level, $location ? Locations::level( $location->term_id ) : '', $local_date, wp_date( 'Y-m-d' ) );
	}

	/**
	 * Reads many catches' posts, terms and meta at once, and their species' meta, which their size
	 * estimates read, each in one query but for those already read, so reading each of them after
	 * takes no more.
	 *
	 * @param int[] $catch_ids The catches' IDs.
	 */
	public static function read_ahead( array $catch_ids ): void {
		_prime_post_caches( $catch_ids, false, false );
		update_meta_cache( 'post', $catch_ids );
		update_object_term_cache( $catch_ids, self::POST_TYPE );

		$species_ids = array();
		foreach ( $catch_ids as $catch_id ) {
			$species = get_object_term_cache( $catch_id, self::SPECIES );
			foreach ( is_array( $species ) ? $species : array() as $term ) {
				$species_ids[ $term->term_id ] = $term->term_id;
			}
		}
		update_termmeta_cache( array_values( $species_ids ) );
	}

	/**
	 * What lists filter and sort catches by, for many catches at once: it reads them all in a few
	 * queries, where get() would take several for each. A fish with a length but no weight has
	 * its weight estimated, and one with a weight but no length its length (see
	 * Species::estimated_sizes()).
	 *
	 * @param int[] $catch_ids The catches' IDs.
	 * @return Catch_Summary[] Their summaries, in the same order, leaving out what isn't a catch.
	 */
	public static function summaries( array $catch_ids ): array {
		self::read_ahead( $catch_ids );

		$first     = static fn( mixed $terms ): ?\WP_Term => is_array( $terms ) && $terms ? reset( $terms ) : null;
		$summaries = array();
		foreach ( $catch_ids as $catch_id ) {
			if ( self::POST_TYPE !== get_post_type( $catch_id ) ) {
				continue;
			}

			// The cache holds terms as stored, past the get_the_terms filter that public outputs see
			// locations through (see stored_location()).
			$species     = get_object_term_cache( $catch_id, self::SPECIES );
			$location    = get_object_term_cache( $catch_id, Locations::TAXONOMY );
			$found       = Conditions::found( $catch_id );
			$its_species = $first( false === $species ? get_the_terms( $catch_id, self::SPECIES ) : $species );
			$length      = self::stored_size( $catch_id, 'length_cm' );
			$weight      = self::stored_size( $catch_id, 'weight_kg' );
			$hand_picked = '1' === get_post_meta( $catch_id, self::HAND_PICK_KEY, true );
			// Only a fish with one of its sizes has the other estimated.
			$estimates = ( null === $length ) !== ( null === $weight ) ? Species::estimated_sizes( $its_species, $length, $weight ) : array(
				'length_cm' => null,
				'weight_kg' => null,
			);

			$summaries[] = new Catch_Summary(
				id: $catch_id,
				species: $its_species,
				location: false === $location ? self::stored_location( $catch_id ) : $first( $location ),
				privacy_level: (string) get_post_meta( $catch_id, self::META_KEYS['privacy_level'], true ),
				local_date: (string) get_post_meta( $catch_id, self::META_KEYS['local_date'], true ),
				length_cm: $length,
				weight_kg: $weight,
				estimated_length_cm: $estimates['length_cm'],
				estimated_weight_kg: $estimates['weight_kg'],
				cell: Cell::from_id( (string) get_post_meta( $catch_id, self::CELL_KEY, true ) ),
				sun_stage: $found[ Conditions::SUN_STAGE ] ?? '',
				moon_phase: $found[ Conditions::MOON_PHASE ] ?? '',
				hand_picked: $hand_picked,
			);
		}

		return $summaries;
	}

	/**
	 * The picks for a catch's species' personal best, as its editor shows them beside the catch:
	 * the angler's, which stands once its catch is published, and creel's, the first in the
	 * Biggest sort of the species' published catches and this one, whatever its status, so a fish
	 * being filled in is weighed against the rest. creel's pick ignores the angler's.
	 *
	 * @param int $catch_id The catch's ID.
	 * @return array{hand_pick: int, hand_pick_measured: bool, creels_pick: int} The angler's pick's
	 *         catch ID, whether its fish was measured or weighed, and creel's pick's catch ID; 0 for
	 *         none, as for a catch with no species.
	 */
	public static function personal_best_picks( int $catch_id ): array {
		$species_id = self::stored_species_id( $catch_id );
		$catch_ids  = $species_id ? get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => array_unique( array( 'publish', (string) get_post_status( $catch_id ) ) ),
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'orderby'        => array(
					'date' => 'DESC',
					'ID'   => 'DESC',
				),
				'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- One species' catches.
					array(
						'taxonomy' => self::SPECIES,
						'terms'    => array( $species_id ),
					),
				),
			)
		) : array();

		$published = array();
		$ranked    = array();
		foreach ( self::summaries( array_map( 'intval', $catch_ids ) ) as $summary ) {
			if ( 'publish' === get_post_status( $summary->id ) ) {
				$published[ $summary->id ] = $summary;
			}
			if ( isset( $published[ $summary->id ] ) || $summary->id === $catch_id ) {
				$ranked[] = $summary->ranked_by();
			}
		}
		$hand_pick = Catch_Filters::hand_picks( array_map( static fn( Catch_Summary $summary ): array => $summary->ranked_by(), $published ) )[ $species_id ] ?? 0;

		return array(
			'hand_pick'          => $hand_pick,
			'hand_pick_measured' => $hand_pick && ( null !== $published[ $hand_pick ]->length_cm || null !== $published[ $hand_pick ]->weight_kg ),
			'creels_pick'        => Catch_Filters::creels_picks( $ranked )[ $species_id ] ?? 0,
		);
	}

	/**
	 * A meta query for catches whose own privacy level isn't Hidden: those that may show where they
	 * were made, as far as their location and the site allow.
	 *
	 * @return array<int|string, mixed> The meta query, as WP_Query takes it.
	 */
	public static function not_hidden_by_own_level(): array {
		return array(
			'relation' => 'OR',
			array(
				'key'     => self::META_KEYS['privacy_level'],
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'     => self::META_KEYS['privacy_level'],
				'value'   => Privacy_Rules::HIDDEN,
				'compare' => '!=',
			),
		);
	}

	/**
	 * A meta query for the catches the angler features.
	 *
	 * @return array<int|string, mixed> The meta query, as WP_Query takes it.
	 */
	public static function featured_only(): array {
		return array(
			array(
				'key'   => self::META_KEYS['featured'],
				'value' => '1',
			),
		);
	}

	/**
	 * How many catches the angler features, drafts included, but not those in the Trash.
	 *
	 * @return int The number.
	 */
	public static function count_featured(): int {
		$featured = new \WP_Query(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => self::OUTSIDE_THE_TRASH,
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_query'     => self::featured_only(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- One count, for the catch list's Featured view.
			)
		);

		return (int) $featured->found_posts;
	}

	/**
	 * A meta query for the catches of one fishing session.
	 *
	 * @param int $session_id The session's ID.
	 * @return array<int|string, mixed> The meta query, as WP_Query takes it.
	 */
	public static function in_session_only( int $session_id ): array {
		return array(
			array(
				'key'   => self::META_KEYS['session'],
				'value' => (string) $session_id,
			),
		);
	}

	/**
	 * Leaves out of a query of posts the catches in a fishing session, so the only catches it finds
	 * are lone ones, in no session (see the feed, Feeds). A catch whose session is still a draft is
	 * in it, and waits to go out with it. The query's other posts are left as they are.
	 *
	 * @param array<string, string> $clauses The query's clauses, as posts_clauses gives them.
	 * @return array<string, string> The clauses.
	 */
	public static function leave_out_session_catches( array $clauses ): array {
		global $wpdb;

		// Its session is one outside the Trash, as stored_session() reads it.
		$clauses['where'] .= $wpdb->prepare(
			" AND ( {$wpdb->posts}.post_type <> %s OR NOT EXISTS (
				SELECT 1 FROM {$wpdb->postmeta} AS creel_in_session
				INNER JOIN {$wpdb->posts} AS creel_session ON creel_session.ID = CAST( creel_in_session.meta_value AS UNSIGNED )
				WHERE creel_in_session.post_id = {$wpdb->posts}.ID AND creel_in_session.meta_key = %s
				AND creel_session.post_type = %s AND creel_session.post_status <> 'trash'
			) )",
			self::POST_TYPE,
			self::META_KEYS['session'],
			Sessions::POST_TYPE
		);

		return $clauses;
	}

	/**
	 * Takes every catch out of a fishing session, in any status and trashed ones included, so each
	 * stands on its own, as the session is deleted.
	 *
	 * @param int $session_id The session's ID.
	 */
	public static function leave_session( int $session_id ): void {
		// Deleted from every catch at once, each one's meta cache cleared.
		delete_metadata( 'post', 0, self::META_KEYS['session'], (string) $session_id, true );
	}

	/**
	 * The catches of a fishing session, except those in the Trash, in the order they were caught.
	 *
	 * @param int $session_id The session's ID.
	 * @return int[] Their IDs.
	 */
	public static function in_session( int $session_id ): array {
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'      => self::POST_TYPE,
					'post_status'    => self::OUTSIDE_THE_TRASH,
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
					'orderby'        => array(
						'date' => 'ASC',
						'ID'   => 'ASC',
					),
					'meta_key'       => self::META_KEYS['session'], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One session's catches.
					'meta_value'     => (string) $session_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- As above.
				)
			)
		);
	}

	/**
	 * A catch's private note: the angler's own, seen only in wp-admin. It's kept out of get(), which
	 * public pages read, so no page can show it by mistake.
	 *
	 * @param int $catch_id The catch's ID.
	 * @return string The note, or '' if there's none.
	 */
	public static function private_note( int $catch_id ): string {
		return self::POST_TYPE === get_post_type( $catch_id ) ? (string) get_post_meta( $catch_id, self::META_KEYS['private_note'], true ) : '';
	}

	/**
	 * What became of a fish, as a catch records it: its stored value, and how it's shown.
	 *
	 * @return array<string, string> Labels by value. A catch with neither wasn't recorded.
	 */
	public static function kept_or_released_choices(): array {
		return array(
			'released' => __( 'Released', 'creel' ),
			'kept'     => __( 'Kept', 'creel' ),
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
				'location'   => self::is_location( $value ) ? '' : __( 'A catch\'s location must be one of the locations, a name for a new one, or empty for none.', 'creel' ),
				'local_date' => Local_Time::is_date( $value ) ? '' : __( 'A catch\'s date must be a real date written as YYYY-MM-DD, or empty.', 'creel' ),
				'local_time' => Local_Time::is_time( $value ) ? '' : __( 'A catch\'s time of day must be written as HH:MM on a 24-hour clock, or empty.', 'creel' ),
				'utc_offset' => Local_Time::is_offset( $value ) ? '' : __( 'A catch\'s UTC offset must be written as +HH:MM or -HH:MM, from -12:00 to +14:00, or empty.', 'creel' ),
				'length_cm'  => self::is_size( $value ) ? '' : __( 'A catch\'s length must be a number of centimetres above 0 and up to 1000, or empty.', 'creel' ),
				'weight_kg'  => self::is_size( $value ) ? '' : __( 'A catch\'s weight must be a number of kilograms above 0 and up to 1000, or empty.', 'creel' ),
				'kept_or_released' => '' === $value || isset( self::kept_or_released_choices()[ $value ] ) ? '' : __( 'Whether a catch was kept or released must be kept, released, or empty if it wasn\'t recorded.', 'creel' ),
				'title'      => is_string( $value ) ? '' : __( 'A catch\'s title must be text, or empty to make it from the species and size.', 'creel' ),
				'notes'      => is_string( $value ) ? '' : __( 'A catch\'s notes must be text.', 'creel' ),
				'private_note' => is_string( $value ) ? '' : __( 'A catch\'s private note must be text.', 'creel' ),
				'featured'   => is_bool( $value ) ? '' : __( 'Whether a catch is featured must be true or false.', 'creel' ),
				'hand_picked' => is_bool( $value ) ? '' : __( 'Whether a catch is the angler\'s pick for its species\' personal best must be true or false.', 'creel' ),
				'position'   => self::is_position( $value ) ? '' : __( 'A catch\'s position must have a latitude from -90 to 90 and a longitude from -180 to 180, or be empty.', 'creel' ),
				'media'      => self::is_media_order( $value ) ? '' : __( 'A catch\'s media must be a list of its photos\' attachment IDs, in order.', 'creel' ),
				'session'    => null === $value || 0 === $value || ( is_int( $value ) && self::is_session( $value ) ) ? '' : __( 'A catch\'s fishing session must be one of the sessions, by its ID, or 0 for none.', 'creel' ),
				'privacy_level' => '' === $value || in_array( $value, self::OWN_PRIVACY_LEVELS, true ) ? '' : __( 'A catch\'s own privacy level can only make it more private: approximate, location_name or hidden, or empty to go by its location or the site\'s default.', 'creel' ),
				'combo', 'rod', 'reel', 'main_line', 'leader', 'bait' => self::gear_problem( $field, $value ),
				'tackle'     => self::is_gear_list( $value ) ? '' : __( 'A catch\'s terminal tackle must be a list of terminal tackle items in your gear, each by its ID or a name to find or add.', 'creel' ),
				'corrections' => Conditions::correction_problem( $value ),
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
		Declared_Changes::declare( self::POST_TYPE, $catch_id, $changes );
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
		$changes = Declared_Changes::take( self::POST_TYPE, $data, $postarr );
		if ( null === $changes ) {
			return $data;
		}
		$catch_id = (int) ( $postarr['ID'] ?? 0 );

		// WordPress's own saves, such as WP-CLI's, give it the species to save, by name. A name another
		// species uses is that species, which WordPress wouldn't find (see Species::named()).
		if ( ! array_key_exists( 'species', $changes ) && isset( $postarr['tax_input'][ self::SPECIES ] ) ) {
			$given       = self::last_term_given( $postarr['tax_input'][ self::SPECIES ] );
			$given_slug  = self::species_given( $given )['slug'];
			$stored_slug = self::fields_after( $catch_id, array() )['species_slug'];
			if ( $given_slug !== $stored_slug ) {
				$changes = Declared_Changes::add( self::POST_TYPE, array( 'species' => $given ) );
			}
		}

		$fields = self::fields_after( $catch_id, $changes );

		// A catch's date is when the fish was caught, so it's never scheduled to publish later.
		if ( 'future' === $data['post_status'] ) {
			$data['post_status'] = 'publish';
		}
		if ( 'publish' === $data['post_status'] && self::missing_to_publish( $catch_id, $changes ) ) {
			$data['post_status'] = 'draft';
		}

		$data['post_title'] = wp_slash( $fields['title_given'] ? $fields['title'] : self::made_title( $fields ) );

		// The public notes are the post's content, as plain text, so WordPress search finds them.
		if ( array_key_exists( 'notes', $changes ) ) {
			$data['post_content'] = wp_slash( Plain_Text::as_kept( $changes['notes'] ) );
		}

		if ( '' !== $fields['local_date'] ) {
			$moment                = Local_Time::moment( $fields['local_date'], $fields['local_time'], $fields['utc_offset'], $fields['time_zone'] );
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
		$changes = Declared_Changes::hand_over( self::POST_TYPE );
		if ( null === $changes ) {
			return;
		}

		foreach ( self::META_KEYS as $field => $meta_key ) {
			if ( ! array_key_exists( $field, $changes ) ) {
				continue;
			}
			$value = self::meta_value( $field, $changes[ $field ] );
			if ( '' === $value ) {
				delete_post_meta( $catch_id, $meta_key );
			} else {
				update_post_meta( $catch_id, $meta_key, wp_slash( $value ) );
			}
		}

		if ( array_key_exists( 'title', $changes ) ) {
			if ( '' !== trim( $changes['title'] ) ) {
				update_post_meta( $catch_id, self::TITLE_GIVEN_KEY, '1' );
			} else {
				delete_post_meta( $catch_id, self::TITLE_GIVEN_KEY );
			}
		}

		if ( array_key_exists( 'species', $changes ) ) {
			self::write_species( $catch_id, $changes['species'] );
		}
		// After the species, which a new one clears it for (see drop_hand_pick()).
		if ( array_key_exists( 'hand_picked', $changes ) ) {
			self::write_hand_pick( $catch_id, $changes['hand_picked'] );
		}

		if ( array_key_exists( 'location', $changes ) ) {
			$location = is_string( $changes['location'] ) ? trim( $changes['location'] ) : $changes['location'];
			wp_set_object_terms( $catch_id, $location ? array( $location ) : array(), Locations::TAXONOMY );
		}
		// A location doesn't count catches Hidden by their own level.
		if ( array_key_exists( 'privacy_level', $changes ) ) {
			Locations::count_again_for( $catch_id );
		}

		if ( array_key_exists( 'position', $changes ) ) {
			self::write_position( $catch_id, $changes['position'] );
		}

		if ( array_intersect_key( $changes, self::GEAR_FIELDS ) ) {
			self::write_gear( $catch_id, $changes );
		}

		if ( array_key_exists( 'media', $changes ) ) {
			self::write_media( $catch_id, $changes['media'] );
		}

		if ( array_key_exists( 'corrections', $changes ) ) {
			Conditions::correct( $catch_id, $changes['corrections'] );
		}

		// A dated catch keeps the site's time zone as it was, so it stays put if that changes later.
		if ( '' !== (string) get_post_meta( $catch_id, self::META_KEYS['local_date'], true )
			&& '' === (string) get_post_meta( $catch_id, self::TIME_ZONE_KEY, true ) ) {
			update_post_meta( $catch_id, self::TIME_ZONE_KEY, wp_timezone_string() );
		}

		// Its sun and moon follow its date, time, offset and position, and its weather and water are
		// looked up again in the background.
		Conditions::work_out_sun_and_moon( $catch_id );
		Conditions_Queue::queue_if_changed( $catch_id );

		// A session with no location takes its first catch's, however the catch joins it.
		$session_id = self::stored_session( $catch_id );
		if ( $session_id && ( array_key_exists( 'session', $changes ) || array_key_exists( 'location', $changes ) || array_key_exists( 'privacy_level', $changes ) ) ) {
			Sessions::fill_in_location( $session_id );
		}
	}

	/**
	 * Gives a catch its species, or takes it away. A name finds the species using it (see
	 * Species::named()), or else adds a new species of that name, so no two species share a name.
	 *
	 * @param int             $catch_id The catch's ID.
	 * @param int|string|null $species  A species' term ID or a name, already validated, or null for none.
	 */
	private static function write_species( int $catch_id, int|string|null $species ): void {
		if ( is_string( $species ) ) {
			// A name named() doesn't find is one the duplicate rule takes, so adding the species
			// fails only if WordPress can't add a term at all; the catch then keeps its species.
			$species = Species::named( $species ) ?? Species::create( array( 'name' => $species ) );
			if ( is_wp_error( $species ) ) {
				return;
			}
		}

		wp_set_object_terms( $catch_id, $species ? array( $species ) : array(), self::SPECIES );

		// The angler's recent species are those they last gave to a catch.
		if ( $species && get_current_user_id() ) {
			Species::note_used( get_current_user_id(), $species );
		}
	}

	/**
	 * Ticks or unticks a catch as the angler's pick for its species' personal best. Ticking it
	 * unticks the species' other pick, whatever its status, so a species has one at most. A catch
	 * with no species can't be one.
	 *
	 * @param int  $catch_id    The catch's ID.
	 * @param bool $hand_picked Whether it's ticked.
	 */
	private static function write_hand_pick( int $catch_id, bool $hand_picked ): void {
		$species_id = self::stored_species_id( $catch_id );
		if ( ! $hand_picked || ! $species_id ) {
			delete_post_meta( $catch_id, self::HAND_PICK_KEY );
			return;
		}

		$others = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => array( ...self::OUTSIDE_THE_TRASH, 'trash' ),
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'post__not_in'   => array( $catch_id ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- A species' picks are one or two.
				'meta_key'       => self::HAND_PICK_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Only picked catches have it.
				'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- One species' picks.
					array(
						'taxonomy' => self::SPECIES,
						'terms'    => array( $species_id ),
					),
				),
			)
		);
		foreach ( $others as $other_id ) {
			delete_post_meta( (int) $other_id, self::HAND_PICK_KEY );
		}
		update_post_meta( $catch_id, self::HAND_PICK_KEY, '1' );
	}

	/**
	 * Unticks a catch as the angler's pick when its species changes, however it's changed: saved,
	 * merged into another, or given by WordPress itself. The old species goes back to creel's pick,
	 * and the new one keeps its own. Hooked to set_object_terms, after keep_one_term().
	 *
	 * @param int    $object_id  The ID of the post whose terms were set.
	 * @param array  $terms      The terms given (unused).
	 * @param int[]  $tt_ids     The term taxonomy IDs set (unused).
	 * @param string $taxonomy   The taxonomy.
	 * @param bool   $append     Whether they were added to its terms (unused).
	 * @param int[]  $old_tt_ids The term taxonomy IDs it had before.
	 */
	public static function drop_hand_pick( int $object_id, array $terms, array $tt_ids, string $taxonomy, bool $append, array $old_tt_ids ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- The hook passes them in this order.
		// keep_one_term() trims a catch given more than one species, setting its terms again from
		// those: the first setting says whether the species changed.
		if ( self::SPECIES !== $taxonomy || count( $old_tt_ids ) > 1 ) {
			return;
		}

		$now = wp_get_object_terms( $object_id, $taxonomy, array( 'fields' => 'tt_ids' ) );
		if ( is_array( $now ) && array_map( 'intval', $now ) !== array_map( 'intval', $old_tt_ids ) ) {
			delete_post_meta( $object_id, self::HAND_PICK_KEY );
		}
	}

	/**
	 * Saves the gear a catch is given. A name finds the item of the field's kind that goes by it, or
	 * adds one (see gear_given()). A combo picked brings its parts, copied onto the catch, and a
	 * combo taken away takes its parts with it; a part given with the combo wins.
	 *
	 * @param int                  $catch_id The catch's ID.
	 * @param array<string, mixed> $changes  The fields that change, already validated.
	 */
	private static function write_gear( int $catch_id, array $changes ): void {
		$stored = self::stored_gear( $catch_id );
		$given  = array();
		foreach ( array_intersect_key( $changes, self::GEAR_FIELDS ) as $field => $value ) {
			$kind            = self::GEAR_FIELDS[ $field ];
			$given[ $field ] = 'tackle' === $field
				? array_values( array_unique( array_filter( array_map( static fn( int|string $item ): int => self::gear_given( $item, $kind ), $value ) ) ) )
				: self::gear_given( $value, $kind );
		}

		if ( isset( $given['combo'] ) && $given['combo'] !== $stored->combo ) {
			$given += $given['combo'] ? Gear::get( $given['combo'] )->parts() : array_fill_keys( array_keys( Gear::PARTS ), 0 );
		}

		foreach ( $given as $field => $value ) {
			$meta_key = self::GEAR_KEYS[ $field ];
			delete_post_meta( $catch_id, $meta_key );
			foreach ( (array) $value as $gear_id ) {
				if ( $gear_id ) {
					add_post_meta( $catch_id, $meta_key, (string) $gear_id );
				}
			}
		}
	}

	/**
	 * The gear item a catch's gear field is given, by its ID. A name finds the item of the field's
	 * kind going by it (see Gear::named()), or else adds one of that kind, whose photo and shop links
	 * the angler adds later.
	 *
	 * @param int|string|null $value An item's ID, a name, or 0, null or '' for none, already validated.
	 * @param string          $kind  The field's kind of gear.
	 * @return int The item's ID, or 0 for none (or if it couldn't be added).
	 */
	private static function gear_given( int|string|null $value, string $kind ): int {
		if ( ! is_string( $value ) ) {
			return (int) $value;
		}
		$name = trim( $value );
		if ( '' === $name ) {
			return 0;
		}

		$gear_id = Gear::named( $name, $kind );
		if ( ! $gear_id ) {
			$added   = Gear::create(
				array(
					'name' => $name,
					'kind' => $kind,
				)
			);
			$gear_id = is_wp_error( $added ) ? 0 : $added;
		}

		return $gear_id;
	}

	/**
	 * Saves a catch's position and the cell it falls in, or removes both.
	 *
	 * @param int           $catch_id The catch's ID.
	 * @param Position|null $position The position, already validated, or null for none.
	 */
	private static function write_position( int $catch_id, ?Position $position ): void {
		if ( ! $position ) {
			foreach ( array( ...array_values( self::POSITION_KEYS ), self::CELL_KEY ) as $meta_key ) {
				delete_post_meta( $catch_id, $meta_key );
			}
			return;
		}

		update_post_meta( $catch_id, self::POSITION_KEYS['latitude'], Position::degrees( $position->latitude ) );
		update_post_meta( $catch_id, self::POSITION_KEYS['longitude'], Position::degrees( $position->longitude ) );
		update_post_meta( $catch_id, self::CELL_KEY, Privacy_Rules::cell( $position, Settings::privacy()->cell_size )->id() );
	}

	/**
	 * Adds a file that has arrived to a catch's media, after its others, and fills in what the
	 * catch lacks from what creel read from the file (see fill_from()). The file must be an
	 * attachment whose parent is the catch, or has no parent yet, when the catch becomes it.
	 *
	 * A file photo import sends takes its place among the others in the order taken instead, as
	 * a group fix may have sent it to a catch that holds later files, and the catch keeps its
	 * date, time and position its files' (see retake_from_files()).
	 *
	 * @param int  $catch_id      The catch's ID.
	 * @param int  $attachment_id The file's attachment ID.
	 * @param bool $as_taken      Whether photo import sends it.
	 * @return array<string, mixed>|\WP_Error The fields the file filled in, as create() takes them,
	 *                                        or why it couldn't be added.
	 */
	public static function add_file( int $catch_id, int $attachment_id, bool $as_taken = false ): array|\WP_Error {
		$fields = self::get( $catch_id );
		if ( ! $fields ) {
			return self::no_such_catch();
		}

		// The catch wp-admin makes as Add New opens becomes a draft once it holds a photo, as
		// WordPress keeps a new post as a draft once something's typed into it.
		if ( 'auto-draft' === get_post_status( $catch_id ) ) {
			$drafted = wp_update_post(
				array(
					'ID'          => $catch_id,
					'post_status' => 'draft',
				),
				true
			);
			if ( is_wp_error( $drafted ) ) {
				return $drafted;
			}
		}

		if ( 0 === wp_get_post_parent_id( $attachment_id ) ) {
			wp_update_post(
				array(
					'ID'          => $attachment_id,
					'post_parent' => $catch_id,
				)
			);
		}

		$before = $as_taken ? self::taken_from_files( $fields->media ) : array();
		$media  = $as_taken ? self::in_order_taken( $fields->media, array( $attachment_id ) ) : array( ...$fields->media, $attachment_id );
		$filled = self::fill_from( $catch_id, $fields, Media_Pipeline::facts( $attachment_id ) );
		$saved  = self::update( $catch_id, $filled + array( 'media' => $media ) );
		if ( $as_taken && ! is_wp_error( $saved ) ) {
			$saved = self::retake_from_files( $catch_id, $before );
		}

		return is_wp_error( $saved ) ? $saved : $filled;
	}

	/**
	 * Fills in what a catch lacks from what creel read from a file it isn't keeping, such as a copy
	 * of a photo the catch already has (see fill_from()).
	 *
	 * @param int        $catch_id The catch's ID.
	 * @param File_Facts $facts    What creel read from the file.
	 * @return array<string, mixed>|\WP_Error The fields the file filled in, as create() takes them,
	 *                                        or why they couldn't be saved.
	 */
	public static function fill_in( int $catch_id, File_Facts $facts ): array|\WP_Error {
		$fields = self::get( $catch_id );
		if ( ! $fields ) {
			return self::no_such_catch();
		}

		$filled = self::fill_from( $catch_id, $fields, $facts );
		$saved  = $filled ? self::update( $catch_id, $filled ) : true;

		return is_wp_error( $saved ) ? $saved : $filled;
	}

	/**
	 * What a file fills in of a catch: only what the catch lacks, so nothing typed or pinned is
	 * ever overwritten. Its date fills an empty date. Its time of day and UTC offset fill an empty
	 * time and an offset not given, when the file was taken on the catch's date. Its position fills
	 * an empty position.
	 *
	 * @param int             $catch_id The catch's ID.
	 * @param Catch_Fields    $fields   The catch's fields, as stored.
	 * @param File_Facts|null $facts    What creel read from the file, or null if it read nothing.
	 * @return array<string, mixed> The fields to fill in, as create() takes them.
	 */
	private static function fill_from( int $catch_id, Catch_Fields $fields, ?File_Facts $facts ): array {
		if ( ! $facts ) {
			return array();
		}

		$fill = array();
		if ( '' !== $facts->capture_moment ) {
			$date = substr( $facts->capture_moment, 0, 10 );
			if ( '' === $fields->local_date ) {
				$fill['local_date'] = $date;
			}
			if ( ( $fill['local_date'] ?? $fields->local_date ) === $date ) {
				if ( '' === $fields->local_time ) {
					$fill['local_time'] = substr( $facts->capture_moment, 11, 5 );
				}
				if ( ! $fields->utc_offset_given && '' !== $facts->utc_offset ) {
					$fill['utc_offset'] = $facts->utc_offset;
				}
			}
		}
		if ( $facts->position && ! self::position( $catch_id ) ) {
			$fill['position'] = $facts->position;
		}

		return self::only_valid( $fill );
	}

	/**
	 * Moves files from their catches into another, as photo import's Groups fixes a group. Each
	 * goes among the catch's files in the order taken (see in_order_taken()), a video's poster with
	 * it. Every catch involved keeps its date, time and position its files' (see
	 * retake_from_files()), and one left with no files is deleted: a draft for good, any other to
	 * the Trash.
	 *
	 * @param int[] $attachment_ids The files, each a file of a catch outside the Trash.
	 * @param int   $catch_id       The catch they join, outside the Trash.
	 * @return int[]|\WP_Error The catches deleted, or why the files couldn't be moved.
	 */
	public static function move_files( array $attachment_ids, int $catch_id ): array|\WP_Error {
		$refused = self::refuse_unless_movable( $attachment_ids, $catch_id );
		if ( $refused ) {
			return $refused;
		}

		$moving  = array_values( array_unique( $attachment_ids ) );
		$catches = array_values( array_unique( array( $catch_id, ...array_map( array( self::class, 'catch_of_file' ), $moving ) ) ) );
		$before  = self::taken_from_files_of( $catches );
		$joining = array_diff( $moving, self::stored_media( $catch_id ) );
		foreach ( $joining as $attachment_id ) {
			wp_update_post(
				array(
					'ID'          => $attachment_id,
					'post_parent' => $catch_id,
				)
			);
		}
		self::save_media( $catch_id, self::in_order_taken( array_diff( self::stored_media( $catch_id ), $joining ), $joining ) );

		return self::after_files_changed( $before, $catch_id );
	}

	/**
	 * Deletes files for good from their catches, as deleting one on photo import's Groups does.
	 * Their catches keep their date, time and position their files' (see retake_from_files()), and
	 * one left with no files is deleted: a draft for good, any other to the Trash.
	 *
	 * @param int[] $attachment_ids The files, each a file of a catch outside the Trash.
	 * @return int[]|\WP_Error The catches deleted, or why the files couldn't be.
	 */
	public static function remove_files( array $attachment_ids ): array|\WP_Error {
		$refused = self::refuse_unless_movable( $attachment_ids, 0 );
		if ( $refused ) {
			return $refused;
		}

		$before = self::taken_from_files_of( array_values( array_unique( array_map( array( self::class, 'catch_of_file' ), $attachment_ids ) ) ) );
		foreach ( array_unique( $attachment_ids ) as $attachment_id ) {
			wp_delete_attachment( $attachment_id, true );
		}

		return self::after_files_changed( $before );
	}

	/**
	 * Settles catches whose files changed: one left with no files is deleted, a draft for good and
	 * any other to the Trash; the rest keep their media order, cover, date, time and position
	 * (see retake_from_files()).
	 *
	 * @param array<int, array<string, mixed>> $before What each catch's files gave it before they
	 *                                                 changed (see taken_from_files()), by its ID.
	 * @param int                              $kept   A catch kept even with no files, or 0.
	 * @return int[]|\WP_Error The catches deleted, or why one couldn't be saved.
	 */
	private static function after_files_changed( array $before, int $kept = 0 ): array|\WP_Error {
		$deleted = array();
		foreach ( $before as $catch_id => $taken_before ) {
			$media = self::stored_media( $catch_id );
			if ( ! $media && $catch_id !== $kept ) {
				self::delete_emptied( $catch_id );
				$deleted[] = $catch_id;
				continue;
			}
			self::save_media( $catch_id, $media );
			$retaken = self::retake_from_files( $catch_id, $taken_before );
			if ( is_wp_error( $retaken ) ) {
				return $retaken;
			}
		}

		return $deleted;
	}

	/**
	 * Moves files from their catches into a new draft catch (see move_files()), as splitting a
	 * group does.
	 *
	 * @param int[] $attachment_ids The files, each a file of a catch outside the Trash.
	 * @return array{catch: int, deleted: int[]}|\WP_Error The new catch and the catches deleted, or
	 *                                                     why the files couldn't be split off.
	 */
	public static function split_off( array $attachment_ids ): array|\WP_Error {
		$refused = self::refuse_unless_movable( $attachment_ids, 0 );
		if ( $refused ) {
			return $refused;
		}

		$catch_id = self::create( array() );
		if ( is_wp_error( $catch_id ) ) {
			return $catch_id;
		}
		$deleted = self::move_files( $attachment_ids, $catch_id );

		return is_wp_error( $deleted ) ? $deleted : array(
			'catch'   => $catch_id,
			'deleted' => $deleted,
		);
	}

	/**
	 * Merges a catch into another, as joining two groups does: its files move into the other (see
	 * move_files()), and it's deleted, a draft for good and any other to the Trash.
	 *
	 * @param int $catch_id The catch that stays, outside the Trash.
	 * @param int $other_id The catch merged into it, outside the Trash.
	 * @return int[]|\WP_Error The catches deleted, or why they couldn't be merged.
	 */
	public static function merge( int $catch_id, int $other_id ): array|\WP_Error {
		$refused = self::refuse_unless_movable( array(), $catch_id ) ?? self::refuse_unless_movable( array(), $other_id );
		if ( $refused ) {
			return $refused;
		}
		if ( $catch_id === $other_id ) {
			return new \WP_Error( 'creel_merge_itself', __( 'A catch can\'t be merged into itself.', 'creel' ), array( 'status' => 400 ) );
		}

		$media   = self::stored_media( $other_id );
		$deleted = $media ? self::move_files( $media, $catch_id ) : array();
		if ( is_wp_error( $deleted ) || in_array( $other_id, $deleted, true ) ) {
			return $deleted;
		}
		self::delete_emptied( $other_id );

		return array( ...$deleted, $other_id );
	}

	/**
	 * Why files can't be moved into a catch: one isn't a file of a catch outside the Trash, or
	 * the catch isn't one.
	 *
	 * @param int[] $attachment_ids The files.
	 * @param int   $catch_id       The catch, or 0 for a new one.
	 * @return \WP_Error|null Why, or null if they can be.
	 */
	private static function refuse_unless_movable( array $attachment_ids, int $catch_id ): ?\WP_Error {
		if ( $catch_id && ( self::POST_TYPE !== get_post_type( $catch_id ) || 'trash' === get_post_status( $catch_id ) ) ) {
			return self::no_such_catch();
		}
		foreach ( $attachment_ids as $attachment_id ) {
			$file_catch = is_int( $attachment_id ) ? self::catch_of_file( $attachment_id ) : 0;
			if ( ! $file_catch || 'trash' === get_post_status( $file_catch ) ) {
				return new \WP_Error( 'creel_not_catch_files', __( 'Only the files of catches outside the Trash can be moved.', 'creel' ), array( 'status' => 400 ) );
			}
		}

		return null;
	}

	/**
	 * Deletes a catch that group fixes left with no files: a draft for good, as no one has seen it,
	 * and any other to the Trash.
	 *
	 * @param int $catch_id The catch's ID.
	 */
	private static function delete_emptied( int $catch_id ): void {
		if ( in_array( get_post_status( $catch_id ), array( 'draft', 'auto-draft' ), true ) ) {
			wp_delete_post( $catch_id, true );
		} else {
			wp_trash_post( $catch_id );
		}
	}

	/**
	 * A catch's files with others added among them in the order taken: each goes before the first
	 * of them taken after it, or last when none was or it has no capture moment.
	 *
	 * @param int[] $media The catch's files, in order.
	 * @param int[] $added The files added, in order.
	 * @return int[] The files, in order.
	 */
	private static function in_order_taken( array $media, array $added ): array {
		$order = array_values( $media );
		foreach ( $added as $attachment_id ) {
			$moment = Media_Pipeline::facts( $attachment_id )->capture_moment ?? '';
			$at     = count( $order );
			foreach ( $order as $i => $other_id ) {
				$other = Media_Pipeline::facts( $other_id )->capture_moment ?? '';
				if ( '' !== $moment && '' !== $other && $other > $moment ) {
					$at = $i;
					break;
				}
			}
			array_splice( $order, $at, 0, array( $attachment_id ) );
		}

		return $order;
	}

	/**
	 * Keeps a catch's date, time, offset and position its files' as files join or leave it: what
	 * its files gave it before becomes what they give it now. A date, time or position typed or
	 * pinned by hand stays, and a published catch keeps its date when no file gives one.
	 *
	 * @param int                  $catch_id The catch's ID.
	 * @param array<string, mixed> $before   What its files gave it before they changed (see
	 *                                       taken_from_files()).
	 * @return true|\WP_Error True once it's saved, or why it couldn't be.
	 */
	private static function retake_from_files( int $catch_id, array $before ): true|\WP_Error {
		$fields = self::get( $catch_id );
		$after  = self::taken_from_files( $fields->media );
		$when   = array(
			'local_date' => $fields->local_date,
			'local_time' => $fields->local_time,
			'utc_offset' => $fields->utc_offset_given ? $fields->utc_offset : '',
		);

		$changes = array();
		$from    = array_intersect_key( $before, $when );
		$to      = array_intersect_key( $after, $when );
		if ( $when === $from && $to !== $when && ( '' !== $to['local_date'] || 'publish' !== get_post_status( $catch_id ) ) ) {
			$changes = $to;
		}
		$position = self::position( $catch_id );
		if ( self::same_position( $position, $before['position'] ) && ! self::same_position( $position, $after['position'] ) ) {
			$changes['position'] = $after['position'];
		}
		$changes = self::only_valid( $changes );

		return $changes ? self::update( $catch_id, $changes ) : true;
	}

	/**
	 * What each of some catches takes from its files now (see taken_from_files()).
	 *
	 * @param int[] $catch_ids The catches' IDs.
	 * @return array<int, array<string, mixed>> What each takes, by its ID.
	 */
	private static function taken_from_files_of( array $catch_ids ): array {
		return array_combine( $catch_ids, array_map( static fn( int $catch_id ): array => self::taken_from_files( self::stored_media( $catch_id ) ), $catch_ids ) );
	}

	/**
	 * What a catch takes from its files: the date, time and offset of the earliest one with a
	 * capture moment, and the position of the first one with a position, in the order taken.
	 *
	 * @param int[] $media The files.
	 * @return array{local_date: string, local_time: string, utc_offset: string, position: Position|null}
	 */
	private static function taken_from_files( array $media ): array {
		$facts = array_values( array_filter( array_map( array( Media_Pipeline::class, 'facts' ), $media ) ) );
		usort(
			$facts,
			static function ( File_Facts $a, File_Facts $b ): int {
				$untimed = ( '' === $a->capture_moment ) <=> ( '' === $b->capture_moment );

				return 0 !== $untimed ? $untimed : strcmp( $a->capture_moment, $b->capture_moment );
			}
		);
		$taken  = current( array_filter( $facts, static fn( File_Facts $each ): bool => '' !== $each->capture_moment ) );
		$placed = current( array_filter( $facts, static fn( File_Facts $each ): bool => null !== $each->position ) );

		return array(
			'local_date' => $taken ? substr( $taken->capture_moment, 0, 10 ) : '',
			'local_time' => $taken ? substr( $taken->capture_moment, 11, 5 ) : '',
			'utc_offset' => $taken ? $taken->utc_offset : '',
			'position'   => $placed ? $placed->position : null,
		);
	}

	/**
	 * Whether two positions are the same as a catch stores them.
	 *
	 * @param Position|null $a One position, or null for none.
	 * @param Position|null $b The other, or null for none.
	 */
	private static function same_position( ?Position $a, ?Position $b ): bool {
		if ( ! $a || ! $b ) {
			return $a === $b;
		}

		return Position::degrees( $a->latitude ) === Position::degrees( $b->latitude )
			&& Position::degrees( $a->longitude ) === Position::degrees( $b->longitude );
	}

	/**
	 * The fields a catch can take, leaving out a value it can't, such as a file's offset beyond
	 * +14:00.
	 *
	 * @param array<string, mixed> $fields The fields, as create() takes them.
	 * @return array<string, mixed> Those it can take.
	 */
	private static function only_valid( array $fields ): array {
		return array_filter(
			$fields,
			static fn( mixed $value, string $field ): bool => true === self::validate( array( $field => $value ) ),
			ARRAY_FILTER_USE_BOTH
		);
	}

	/**
	 * Takes a file out of its catch's media as the file is deleted, wherever it's deleted from, and
	 * makes the next photo the cover if it was. Hooked to delete_attachment.
	 *
	 * @param int $attachment_id The file's attachment ID.
	 */
	public static function let_go_of_file( int $attachment_id ): void {
		$catch_id = self::catch_of_file( $attachment_id );
		if ( ! $catch_id ) {
			return;
		}

		self::save_media( $catch_id, array_values( array_diff( self::stored_media( $catch_id ), array( $attachment_id ) ) ) );
	}

	/**
	 * Deletes a catch's or fishing session's files as it's deleted for good (not when it goes to
	 * the Trash), so no stray file of it stays reachable. A file is its record's own, so it goes
	 * with it. Hooked to before_delete_post.
	 *
	 * @param int $post_id The post being deleted.
	 */
	public static function delete_files( int $post_id ): void {
		if ( ! in_array( get_post_type( $post_id ), array( self::POST_TYPE, Sessions::POST_TYPE ), true ) ) {
			return;
		}

		$files = get_children(
			array(
				'post_parent' => $post_id,
				'post_type'   => 'attachment',
				'fields'      => 'ids',
			)
		);
		foreach ( $files as $attachment_id ) {
			wp_delete_attachment( $attachment_id, true );
		}
	}

	/**
	 * Lets go of a catch's or fishing session's files, so each stays in the Media Library, attached
	 * to nothing, rather than going with it when it's deleted (delete_files()). As WordPress lets
	 * go of a deleted post's files, without the hooks of a save, which creel's would refuse.
	 *
	 * @param int $post_id The catch or session.
	 */
	public static function let_go_of_files( int $post_id ): void {
		global $wpdb;

		$files = get_children(
			array(
				'post_parent' => $post_id,
				'post_type'   => 'attachment',
				'fields'      => 'ids',
			)
		);
		foreach ( $files as $attachment_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Only the parent changes; the cache is cleared next.
			$wpdb->update( $wpdb->posts, array( 'post_parent' => 0 ), array( 'ID' => $attachment_id ) );
			clean_post_cache( $attachment_id );
		}
	}

	/**
	 * Deletes every catch for good, whatever its status, the Trash included, with its comments and
	 * likes, as creel is deleted with its data. Its files stay in the Media Library.
	 */
	public static function delete_all(): void {
		$catch_ids = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => array_values( get_post_stati() ),
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		foreach ( $catch_ids as $catch_id ) {
			self::let_go_of_files( $catch_id );
			wp_delete_post( $catch_id, true );
		}
	}

	/**
	 * Treats a trashed catch's or fishing session's files as trashed too. WordPress gives a trashed
	 * post's file the status the post had before it was trashed, so a published catch's photos
	 * would stay public on their own pages after the catch went to the Trash.
	 *
	 * A video, and its posters, are private until its web version is ready, wherever it was
	 * uploaded, so visitors never get a clip that won't play. A catch's or session's video is
	 * always private: it plays only on its record's own page, which shows it once its web version
	 * is ready (Public_View). Hooked to get_post_status.
	 *
	 * @param string   $status The status WordPress gives the post.
	 * @param \WP_Post $post   The post.
	 * @return string The status to give it.
	 */
	public static function status_of_file( string $status, \WP_Post $post ): string {
		if ( 'attachment' !== $post->post_type || 'inherit' !== $post->post_status ) {
			return $status;
		}

		$record    = $post->post_parent ? get_post( $post->post_parent ) : null;
		$on_record = $record && in_array( $record->post_type, array( self::POST_TYPE, Sessions::POST_TYPE ), true );
		if ( $on_record && 'trash' === $record->post_status ) {
			return 'trash';
		}
		if ( str_starts_with( $post->post_mime_type, 'video/' ) && ( $on_record || Web_Versions::holds_back( $post->ID ) ) ) {
			return 'private';
		}
		// A video's poster has the video's status, which WordPress would take for published once
		// the video's catch is in the Trash.
		if ( $record && 'attachment' === $record->post_type ) {
			return get_post_status( $record );
		}

		return $status;
	}

	/**
	 * Saves a catch's media in a new order. Its own photos come in the order given, then any left
	 * out, in their old order. Files that aren't its own are ignored.
	 *
	 * @param int   $catch_id The catch's ID.
	 * @param int[] $order    Attachment IDs, already validated.
	 */
	private static function write_media( int $catch_id, array $order ): void {
		$listed = array_filter( $order, static fn( int $attachment_id ): bool => self::is_own_file( $catch_id, $attachment_id ) );

		self::save_media( $catch_id, array_values( array_unique( array( ...$listed, ...self::stored_media( $catch_id ) ) ) ) );
	}

	/**
	 * Stores a catch's media order, and keeps its cover, WordPress's featured image, as its first
	 * photo, skipping videos, or its first video's poster when it has no photo.
	 *
	 * @param int   $catch_id The catch's ID.
	 * @param int[] $media    Its files' attachment IDs, in order.
	 */
	private static function save_media( int $catch_id, array $media ): void {
		if ( $media ) {
			update_post_meta( $catch_id, self::MEDIA_KEY, implode( ',', $media ) );
		} else {
			delete_post_meta( $catch_id, self::MEDIA_KEY );
		}

		$photos  = array_filter( $media, 'wp_attachment_is_image' );
		$posters = array_filter( array_map( array( Videos::class, 'poster_of' ), $media ) );
		$cover   = $photos ? reset( $photos ) : reset( $posters );
		if ( $cover ) {
			set_post_thumbnail( $catch_id, $cover );
		} else {
			delete_post_thumbnail( $catch_id );
		}
	}

	/**
	 * A catch's cover: its first photo, or its first video's poster when it has no photo.
	 *
	 * @param int $catch_id The catch's ID.
	 * @return int The cover's attachment ID, or 0 if it has none.
	 */
	public static function cover( int $catch_id ): int {
		return (int) get_post_thumbnail_id( $catch_id );
	}

	/**
	 * Links a catch an import has just written to the records it was linked to on the old site, by
	 * their IDs here: its fishing session, gear and files, in their order, with its cover made from
	 * them. One that didn't come across is let go.
	 *
	 * @param int          $catch_id The catch's ID.
	 * @param Imported_Ids $ids      Where the import put the old site's records.
	 */
	public static function after_import( int $catch_id, Imported_Ids $ids ): void {
		foreach ( array( self::META_KEYS['session'], ...array_values( self::GEAR_KEYS ) ) as $meta_key ) {
			$linked = $ids->posts( array_map( 'intval', get_post_meta( $catch_id, $meta_key, false ) ) );
			delete_post_meta( $catch_id, $meta_key );
			foreach ( $linked as $record_id ) {
				add_post_meta( $catch_id, $meta_key, (string) $record_id );
			}
		}

		$media = $ids->posts( array_map( 'intval', explode( ',', (string) get_post_meta( $catch_id, self::MEDIA_KEY, true ) ) ) );
		self::save_media( $catch_id, array_values( array_filter( $media, static fn( int $attachment_id ): bool => self::is_own_file( $catch_id, $attachment_id ) ) ) );
	}

	/**
	 * Makes a catch's cover again, such as after its video's poster changed.
	 *
	 * @param int $catch_id The catch's ID.
	 */
	public static function remake_cover( int $catch_id ): void {
		self::save_media( $catch_id, self::stored_media( $catch_id ) );
	}

	/**
	 * A catch's media in order: its own files, as stored.
	 *
	 * @param int $catch_id The catch's ID.
	 * @return int[] Attachment IDs.
	 */
	private static function stored_media( int $catch_id ): array {
		$stored = array_map( 'intval', explode( ',', (string) get_post_meta( $catch_id, self::MEDIA_KEY, true ) ) );

		return array_values( array_filter( $stored, static fn( int $attachment_id ): bool => self::is_own_file( $catch_id, $attachment_id ) ) );
	}

	/**
	 * The catch a file belongs to: its parent, if that's a catch.
	 *
	 * @param int $attachment_id The file's attachment ID.
	 * @return int The catch's ID, or 0 if the file isn't a catch's.
	 */
	public static function catch_of_file( int $attachment_id ): int {
		$parent = (int) wp_get_post_parent_id( $attachment_id );

		return $parent && self::POST_TYPE === get_post_type( $parent ) ? $parent : 0;
	}

	/**
	 * Whether a file belongs to a catch: an attachment whose parent is the catch.
	 *
	 * @param int $catch_id      The catch's ID.
	 * @param int $attachment_id The file's attachment ID.
	 */
	private static function is_own_file( int $catch_id, int $attachment_id ): bool {
		return $attachment_id > 0 && 'attachment' === get_post_type( $attachment_id ) && wp_get_post_parent_id( $attachment_id ) === $catch_id;
	}

	/**
	 * Why a catch can't be read or changed when there's no such catch.
	 */
	public static function no_such_catch(): \WP_Error {
		return new \WP_Error( 'creel_no_such_catch', __( 'There is no such catch.', 'creel' ), array( 'status' => 404 ) );
	}

	/**
	 * Makes again the titles that were made from species and size, such as after the site's unit
	 * system changes. Given titles stay. Only the titles change, so the catches' modified dates and
	 * save hooks are left alone.
	 */
	public static function remake_titles(): void {
		global $wpdb;

		$catch_ids = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Run only when the unit system changes.
				'meta_query'     => array(
					array(
						'key'     => self::TITLE_GIVEN_KEY,
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);

		foreach ( $catch_ids as $catch_id ) {
			$title = self::made_title( self::fields_after( $catch_id, array() ) );
			if ( get_post_field( 'post_title', $catch_id, 'raw' ) !== $title ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Only the title changes; the cache is cleared next.
				$wpdb->update( $wpdb->posts, array( 'post_title' => $title ), array( 'ID' => $catch_id ) );
				clean_post_cache( $catch_id );
			}
		}
	}

	/**
	 * Makes one batch of catches' cells again at the site's cell size, such as after it changes, and
	 * leaves a background job to carry on if there may be more. Catches of every status are
	 * included, and so are those in the Trash. Hooked to creel_remake_cells.
	 */
	public static function remake_cells(): void {
		$size      = Settings::privacy()->cell_size;
		$catch_ids = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => array_values( get_post_stati() ),
				'posts_per_page' => self::CELLS_PER_BATCH,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'fields'         => 'ids',
				'no_found_rows'  => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Run only when the cell size changes, in batches.
				'meta_query'     => array(
					array(
						'key'     => self::POSITION_KEYS['latitude'],
						'compare' => 'EXISTS',
					),
					array(
						'relation' => 'OR',
						array(
							'key'     => self::CELL_KEY,
							'compare' => 'NOT EXISTS',
						),
						array(
							'key'     => self::CELL_KEY,
							'value'   => $size . '-',
							'compare' => 'NOT LIKE',
						),
					),
				),
			)
		);

		foreach ( $catch_ids as $catch_id ) {
			$position = self::position( $catch_id );
			if ( $position ) {
				update_post_meta( $catch_id, self::CELL_KEY, Privacy_Rules::cell( $position, $size )->id() );
			}
		}

		if ( count( $catch_ids ) === self::CELLS_PER_BATCH && ! wp_next_scheduled( self::REMAKE_CELLS ) ) {
			wp_schedule_single_event( time(), self::REMAKE_CELLS );
		}
	}

	/**
	 * Keeps one species and one location on a catch: when it's given more, the last one given stays.
	 * Hooked to set_object_terms.
	 *
	 * @param int    $object_id The ID of the post whose terms were set.
	 * @param array  $terms     The terms given (unused).
	 * @param int[]  $tt_ids    The term taxonomy IDs set, in the order given.
	 * @param string $taxonomy  The taxonomy.
	 */
	public static function keep_one_term( int $object_id, array $terms, array $tt_ids, string $taxonomy ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- The hook passes them in this order.
		if ( ! in_array( $taxonomy, array( self::SPECIES, Locations::TAXONOMY ), true ) || ! $tt_ids ) {
			return;
		}

		$set = wp_get_object_terms( $object_id, $taxonomy, array( 'fields' => 'tt_ids' ) );
		if ( is_array( $set ) && count( $set ) > 1 ) {
			$last = get_term_by( 'term_taxonomy_id', (int) end( $tt_ids ), $taxonomy );
			wp_set_object_terms( $object_id, array( $last->term_id ), $taxonomy );
		}
	}

	/**
	 * The term that will stay on a catch given a list of species or locations: the last one given.
	 *
	 * @param int[]|string[]|string $given Term IDs and names, or names separated by commas, as
	 *                                     WordPress's tax_input and the REST route hold them.
	 * @return int|string|null The last one given, or null for none.
	 */
	public static function last_term_given( array|string $given ): int|string|null {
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
	 * @return array{species_slug: string, species_name: string, local_date: string, local_time: string, utc_offset: string, time_zone: string, length_cm: float|null, weight_kg: float|null, title: string, title_given: bool}
	 *         The offset is the one given for the catch, or '' to take it from the time zone. The
	 *         title is the one given, if title_given says it was.
	 */
	private static function fields_after( int $catch_id, array $changes ): array {
		$stored = $catch_id ? self::get( $catch_id ) : null;

		$species = array(
			'slug' => $stored?->species ? $stored->species->slug : '',
			'name' => $stored?->species ? $stored->species->name : '',
		);
		if ( array_key_exists( 'species', $changes ) ) {
			$species = self::species_given( $changes['species'] );
		}

		return array(
			'species_slug' => $species['slug'],
			'species_name' => $species['name'],
			'local_date'   => (string) ( $changes['local_date'] ?? $stored?->local_date ?? '' ),
			'local_time'   => (string) ( $changes['local_time'] ?? $stored?->local_time ?? '' ),
			'utc_offset'   => (string) ( $changes['utc_offset'] ?? ( $stored?->utc_offset_given ? $stored->utc_offset : '' ) ),
			'time_zone'    => $stored ? $stored->time_zone : wp_timezone_string(),
			'length_cm'    => array_key_exists( 'length_cm', $changes ) ? self::size_or_none( $changes['length_cm'] ) : $stored?->length_cm,
			'weight_kg'    => array_key_exists( 'weight_kg', $changes ) ? self::size_or_none( $changes['weight_kg'] ) : $stored?->weight_kg,
			'title'        => array_key_exists( 'title', $changes ) ? trim( $changes['title'] ) : (string) $stored?->title,
			'title_given'  => array_key_exists( 'title', $changes ) ? '' !== trim( $changes['title'] ) : (bool) $stored?->title_given,
		);
	}

	/**
	 * A length or weight as it's given, or null for none.
	 *
	 * @param mixed $size The size given, already validated.
	 */
	private static function size_or_none( mixed $size ): ?float {
		return null === $size || '' === $size ? null : (float) $size;
	}

	/**
	 * The title made from a catch's species and size, such as "Smallmouth Bass · 17.25 in". The size
	 * is its length, or its weight if it wasn't measured, in the site's unit system.
	 *
	 * @param array{species_name: string, length_cm: float|null, weight_kg: float|null} $fields The catch's fields.
	 */
	private static function made_title( array $fields ): string {
		$units = Settings::units();
		$size  = '';
		if ( null !== $fields['length_cm'] ) {
			$size = Units::length( $fields['length_cm'], $units );
		} elseif ( null !== $fields['weight_kg'] ) {
			$size = Units::weight( $fields['weight_kg'], $units );
		}

		if ( '' === $fields['species_name'] || '' === $size ) {
			return '' !== $fields['species_name'] ? $fields['species_name'] : $size;
		}

		/* translators: 1: a species, such as Smallmouth Bass. 2: the fish's size, such as 17.25 in. */
		return sprintf( __( '%1$s · %2$s', 'creel' ), $fields['species_name'], $size );
	}

	/**
	 * A field's value as it's stored in meta: text, or '' to remove it.
	 *
	 * @param string $field The field.
	 * @param mixed  $value The value it's given, already validated.
	 */
	private static function meta_value( string $field, mixed $value ): string {
		if ( in_array( $field, array( 'length_cm', 'weight_kg' ), true ) ) {
			// Sizes keep four decimals: enough for a length or weight typed in either system to come back as typed.
			return null === $value || '' === $value ? '' : rtrim( rtrim( number_format( (float) $value, 4, '.', '' ), '0' ), '.' );
		}

		if ( 'private_note' === $field ) {
			return Plain_Text::as_kept( $value );
		}
		if ( 'featured' === $field ) {
			return $value ? '1' : '';
		}
		if ( 'session' === $field ) {
			return $value ? (string) $value : '';
		}

		return (string) $value;
	}

	/**
	 * A stored length or weight.
	 *
	 * @param int    $catch_id The catch's ID.
	 * @param string $field    length_cm or weight_kg.
	 * @return float|null The size, or null if there's none.
	 */
	private static function stored_size( int $catch_id, string $field ): ?float {
		$stored = (string) get_post_meta( $catch_id, self::META_KEYS[ $field ], true );

		return '' === $stored ? null : (float) $stored;
	}

	/**
	 * Why a value isn't one a gear field takes, but tackle (see is_gear()).
	 *
	 * @param string $field One of GEAR_FIELDS, but tackle.
	 * @param mixed  $value The value.
	 * @return string Why, or '' if the field takes it.
	 */
	private static function gear_problem( string $field, mixed $value ): string {
		if ( self::is_gear( $value, self::GEAR_FIELDS[ $field ] ) ) {
			return '';
		}

		return sprintf(
			/* translators: %s: a kind of gear, such as Rod. */
			__( 'A catch\'s gear must be an item of the field\'s kind (%s) in your gear, by its ID, or a name to find or add, or 0 for none.', 'creel' ),
			Gear::kind_labels()[ self::GEAR_FIELDS[ $field ] ]
		);
	}

	/**
	 * Whether a value can be a length in centimetres or a weight in kilograms: a number above 0 and up
	 * to 1000, or '' or null for none.
	 *
	 * @param mixed $value The value.
	 */
	private static function is_size( mixed $value ): bool {
		if ( null === $value || '' === $value ) {
			return true;
		}

		return ( is_int( $value ) || is_float( $value ) || ( is_string( $value ) && is_numeric( $value ) ) )
			&& (float) $value > 0 && (float) $value <= 1000;
	}

	/**
	 * Whether a value can be a catch's media: a list of attachment IDs, in order.
	 *
	 * @param mixed $value The value.
	 */
	private static function is_media_order( mixed $value ): bool {
		return is_array( $value ) && array_is_list( $value )
			&& ! array_filter( $value, static fn( mixed $id ): bool => ! is_int( $id ) || $id < 1 );
	}

	/**
	 * Whether a value can be a catch's position: a Position on the globe, or null for none.
	 *
	 * @param mixed $value The value.
	 */
	private static function is_position( mixed $value ): bool {
		return null === $value
			|| ( $value instanceof Position
				&& is_finite( $value->latitude ) && $value->latitude >= -90 && $value->latitude <= 90
				&& is_finite( $value->longitude ) && $value->longitude >= -180 && $value->longitude <= 180 );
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
	 * Whether a value can be one of a catch's gear fields: an item of the field's kind in the
	 * catalog (retired gear included), a name to find or add, or 0, null or '' for none.
	 *
	 * @param mixed  $value The value.
	 * @param string $kind  The field's kind of gear.
	 */
	private static function is_gear( mixed $value, string $kind ): bool {
		if ( is_int( $value ) ) {
			return 0 === $value || Gear::is_in_catalog( $value, $kind );
		}

		return null === $value || is_string( $value );
	}

	/**
	 * Whether a value can be a catch's terminal tackle: a list of tackle items, each an item in the
	 * catalog or a name to find or add.
	 *
	 * @param mixed $value The value.
	 */
	private static function is_gear_list( mixed $value ): bool {
		if ( ! is_array( $value ) || ! array_is_list( $value ) ) {
			return false;
		}
		foreach ( $value as $item ) {
			if ( ! ( is_int( $item ) && Gear::is_in_catalog( $item, self::GEAR_FIELDS['tackle'] ) ) && ! ( is_string( $item ) && '' !== trim( $item ) ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Whether a post is a fishing session outside the Trash, which catches can belong to.
	 *
	 * @param int $session_id The post's ID.
	 */
	private static function is_session( int $session_id ): bool {
		return $session_id > 0 && Sessions::POST_TYPE === get_post_type( $session_id ) && 'trash' !== get_post_status( $session_id );
	}

	/**
	 * Whether a value can be a catch's location: an existing location's term ID, a name, or null or
	 * '' for none.
	 *
	 * @param mixed $value The value.
	 */
	private static function is_location( mixed $value ): bool {
		if ( is_int( $value ) ) {
			return (bool) term_exists( $value, Locations::TAXONOMY );
		}

		return null === $value || is_string( $value );
	}

	/**
	 * The species a catch is given, by its address slug and name: an existing species' (by its term
	 * ID, or the one using a name), or those a new species of that name will get.
	 *
	 * @param int|string|null $species A species' term ID or name, or null for none.
	 * @return array{slug: string, name: string} Both '' for none.
	 */
	private static function species_given( int|string|null $species ): array {
		$none = array(
			'slug' => '',
			'name' => '',
		);
		if ( ! $species ) {
			return $none;
		}

		$existing = is_string( $species ) ? Species::named( $species ) : $species;
		$term     = $existing ? get_term( $existing, self::SPECIES ) : null;
		if ( $term instanceof \WP_Term ) {
			return array(
				'slug' => $term->slug,
				'name' => $term->name,
			);
		}

		return is_string( $species )
			? array(
				'slug' => sanitize_title( $species ),
				'name' => trim( $species ),
			)
			: $none;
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
