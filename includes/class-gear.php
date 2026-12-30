<?php
/**
 * Gear class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * creel's data layer for gear: every read and write of a gear item goes through here.
 *
 * Gear is the angler's catalog of products they fish with, a post of the private creel_gear type:
 * wp-admin's screens only, with no page of its own, and a REST route for creel's editors only. Each
 * item is of one fixed kind, has a name (the post's title), a photo (WordPress's featured image),
 * a note and shop links, and can be retired. A bait or terminal tackle has a type, from the bait
 * type and tackle type taxonomies. A combo holds a rod, a reel, a main line and a leader, each
 * optional and picked from gear of that kind. A draft may have no name yet, but a published item
 * needs one (publish_refusal()). As with catches, WordPress itself writes an item's
 * post when the gear editor saves it through the gear route, so the route declares creel's fields
 * first (Gear_Rest) and the hooks here write them once the post is saved.
 */
final class Gear {

	/**
	 * The gear post type.
	 */
	public const POST_TYPE = 'creel_gear';

	/**
	 * The bait type taxonomy, such as soft plastic: one type or none per bait.
	 */
	public const BAIT_TYPE = 'creel_bait_type';

	/**
	 * The tackle type taxonomy, such as jig head: one type or none per terminal tackle item.
	 */
	public const TACKLE_TYPE = 'creel_tackle_type';

	/**
	 * The kinds of gear, fixed: no kind is ever added or taken away.
	 */
	public const KINDS = array( 'combo', 'rod', 'reel', 'line', 'bait', 'tackle', 'other' );

	/**
	 * The kind an item has until it's given one.
	 */
	private const DEFAULT_KIND = 'other';

	/**
	 * The kinds that have types, and the taxonomy of each.
	 */
	private const TYPED_KINDS = array(
		'bait'   => self::BAIT_TYPE,
		'tackle' => self::TACKLE_TYPE,
	);

	/**
	 * A combo's parts, and the kind of gear each is picked from.
	 */
	public const PARTS = array(
		'rod'       => 'rod',
		'reel'      => 'reel',
		'main_line' => 'line',
		'leader'    => 'line',
	);

	/**
	 * Where each field is stored: post meta keys, hidden from WordPress's Custom Fields box.
	 */
	private const META_KEYS = array(
		'kind'        => '_creel_kind',
		'note'        => '_creel_note',
		'retired'     => '_creel_retired',
		'shop_links'  => '_creel_shop_links',
		// When the item's shop links last changed, in Unix seconds to the microsecond.
		'links_given' => '_creel_links_given',
		'rod'         => '_creel_rod',
		'reel'        => '_creel_reel',
		'main_line'   => '_creel_main_line',
		'leader'      => '_creel_leader',
	);

	/**
	 * The statuses of the gear that counts as being in the catalog: every item but those in the Trash.
	 */
	private const IN_CATALOG = array( 'publish', 'future', 'draft', 'pending', 'private' );

	/**
	 * Registers the gear post type, its types and its meta. Hooked to init.
	 */
	public static function register(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'           => array(
					'name'                  => __( 'Gear', 'creel' ),
					'singular_name'         => __( 'Gear item', 'creel' ),
					'menu_name'             => __( 'Gear', 'creel' ),
					'all_items'             => __( 'All Gear', 'creel' ),
					'add_new'               => __( 'Add Gear', 'creel' ),
					'add_new_item'          => __( 'Add Gear Item', 'creel' ),
					'edit_item'             => __( 'Edit Gear Item', 'creel' ),
					'new_item'              => __( 'New Gear Item', 'creel' ),
					'search_items'          => __( 'Search Gear', 'creel' ),
					'not_found'             => __( 'No gear found.', 'creel' ),
					'not_found_in_trash'    => __( 'No gear found in Trash.', 'creel' ),
					'item_published'        => __( 'Gear item published.', 'creel' ),
					'item_updated'          => __( 'Gear item updated.', 'creel' ),
					'featured_image'        => __( 'Photo', 'creel' ),
					'set_featured_image'    => __( 'Set photo', 'creel' ),
					'remove_featured_image' => __( 'Remove photo', 'creel' ),
					'use_featured_image'    => __( 'Use as photo', 'creel' ),
				),
				'description'      => __( 'The products the angler fishes with, shown on the Gear page.', 'creel' ),
				// Private: wp-admin's screens only, and no page per item. The Gear page lists it.
				'public'           => false,
				'show_ui'          => true,
				'show_in_menu'     => true,
				'menu_icon'        => Menu_Icons::gear(),
				'show_in_rest'     => true,
				// Its REST route answers only creel's editors (Rest_Lockdown).
				'rest_base'        => 'gear',
				// The name is the title, and the photo WordPress's featured image.
				'supports'         => array( 'title', 'thumbnail' ),
				'has_archive'      => false,
				'rewrite'          => false,
				'query_var'        => false,
				// One permission covers everything done to gear.
				'capability_type'  => array( 'creel_gear_item', 'creel_gear' ),
				'capabilities'     => array_fill_keys(
					array( 'edit_posts', 'edit_others_posts', 'edit_private_posts', 'edit_published_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'delete_private_posts', 'delete_published_posts', 'delete_others_posts', 'create_posts' ),
					Permissions::EDIT_GEAR
				),
				'map_meta_cap'     => true,
				'delete_with_user' => false,
			)
		);

		foreach ( array(
			self::BAIT_TYPE   => array(
				'name'          => __( 'Bait types', 'creel' ),
				'singular_name' => __( 'Bait type', 'creel' ),
				'all_items'     => __( 'All Bait Types', 'creel' ),
				'edit_item'     => __( 'Edit Bait Type', 'creel' ),
				'update_item'   => __( 'Update Bait Type', 'creel' ),
				'add_new_item'  => __( 'Add Bait Type', 'creel' ),
				'new_item_name' => __( 'New Bait Type Name', 'creel' ),
				'search_items'  => __( 'Search Bait Types', 'creel' ),
				'not_found'     => __( 'No bait types found.', 'creel' ),
				'no_terms'      => __( 'No bait types', 'creel' ),
				'back_to_items' => __( '&larr; Go to Bait Types', 'creel' ),
				'rest_base'     => 'bait-types',
			),
			self::TACKLE_TYPE => array(
				'name'          => __( 'Tackle types', 'creel' ),
				'singular_name' => __( 'Tackle type', 'creel' ),
				'all_items'     => __( 'All Tackle Types', 'creel' ),
				'edit_item'     => __( 'Edit Tackle Type', 'creel' ),
				'update_item'   => __( 'Update Tackle Type', 'creel' ),
				'add_new_item'  => __( 'Add Tackle Type', 'creel' ),
				'new_item_name' => __( 'New Tackle Type Name', 'creel' ),
				'search_items'  => __( 'Search Tackle Types', 'creel' ),
				'not_found'     => __( 'No tackle types found.', 'creel' ),
				'no_terms'      => __( 'No tackle types', 'creel' ),
				'back_to_items' => __( '&larr; Go to Tackle Types', 'creel' ),
				'rest_base'     => 'tackle-types',
			),
		) as $taxonomy => $labels ) {
			$rest_base = $labels['rest_base'];
			unset( $labels['rest_base'] );
			register_taxonomy(
				$taxonomy,
				self::POST_TYPE,
				array(
					'labels'             => $labels + array(
						// The type screens need no cloud of the most used.
						'popular_items'              => null,
						'separate_items_with_commas' => null,
					),
					'public'             => false,
					'show_ui'            => true,
					// The gear editor picks the type, and an item has one.
					'meta_box_cb'        => false,
					'show_in_quick_edit' => false,
					'show_in_rest'       => true,
					// Its REST route answers only creel's editors (Rest_Lockdown).
					'rest_base'          => $rest_base,
					'hierarchical'       => false,
					'rewrite'            => false,
					'capabilities'       => array_fill_keys( array( 'manage_terms', 'edit_terms', 'delete_terms', 'assign_terms' ), Permissions::EDIT_GEAR ),
				)
			);
		}

		// Registered to declare it (ADR 0001), and kept out of REST: only this class reads and writes it.
		foreach ( self::META_KEYS as $meta_key ) {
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
	 * Adds a gear item to the catalog, published.
	 *
	 * @param array<string, mixed> $fields The item's fields: name (needed), kind (one of KINDS; other
	 *                                     when left out), type (a bait's or tackle's type: a term ID
	 *                                     or a name, found or added, or null for none), note, photo
	 *                                     (an image's attachment ID, or 0), retired, shop_links (a
	 *                                     list of shop, address and affiliate), and a combo's rod,
	 *                                     reel, main_line and leader (gear IDs of those kinds, or 0).
	 * @return int|\WP_Error The new item's ID, or why it couldn't be added.
	 */
	public static function create( array $fields ): int|\WP_Error {
		$fields += array(
			'name' => '',
			'kind' => self::DEFAULT_KIND,
		);
		$valid   = self::validate( $fields );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		self::declare_changes( 0, $fields );

		return wp_insert_post(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => 'publish',
			),
			true
		);
	}

	/**
	 * Changes a gear item's fields.
	 *
	 * @param int                  $gear_id The item's ID.
	 * @param array<string, mixed> $changes The fields that change, as create() takes them.
	 * @return true|\WP_Error True once they're saved, or why they couldn't be.
	 */
	public static function update( int $gear_id, array $changes ): true|\WP_Error {
		if ( self::POST_TYPE !== get_post_type( $gear_id ) ) {
			return self::no_such_item();
		}

		$valid = self::validate( $changes, $gear_id );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		self::declare_changes( $gear_id, $changes );
		$result = wp_update_post( array( 'ID' => $gear_id ), true );

		return is_wp_error( $result ) ? $result : true;
	}

	/**
	 * A gear item's fields.
	 *
	 * @param int $gear_id The item's ID.
	 * @return Gear_Fields|null Its fields, or null if there's no such item.
	 */
	public static function get( int $gear_id ): ?Gear_Fields {
		$post = get_post( $gear_id );
		if ( ! $post || self::POST_TYPE !== $post->post_type ) {
			return null;
		}

		$kind     = self::stored_kind( $gear_id );
		$taxonomy = self::type_taxonomy( $kind );
		$types    = $taxonomy ? wp_get_object_terms( $gear_id, $taxonomy ) : array();
		$parts    = array();
		foreach ( self::PARTS as $part => $part_kind ) {
			$part_id = 'combo' === $kind ? (int) get_post_meta( $gear_id, self::META_KEYS[ $part ], true ) : 0;
			// A part is gear of its kind in the catalog: one changed to another kind, or trashed, isn't.
			$parts[ $part ] = $part_id && self::is_in_catalog( $part_id, $part_kind ) ? $part_id : 0;
		}

		return new Gear_Fields(
			id: $gear_id,
			name: $post->post_title,
			kind: $kind,
			type: is_array( $types ) && $types ? $types[0] : null,
			note: (string) get_post_meta( $gear_id, self::META_KEYS['note'], true ),
			photo: (int) get_post_thumbnail_id( $gear_id ),
			retired: '1' === get_post_meta( $gear_id, self::META_KEYS['retired'], true ),
			shop_links: self::stored_links( $gear_id ),
			rod: $parts['rod'],
			reel: $parts['reel'],
			main_line: $parts['main_line'],
			leader: $parts['leader'],
		);
	}

	/**
	 * Links a gear item an import has just written to the items it was linked to on the old site,
	 * by their IDs here: its photo and a combo's parts. One that didn't come across is let go.
	 *
	 * @param int          $gear_id The item's ID.
	 * @param Imported_Ids $ids     Where the import put the old site's records.
	 */
	public static function after_import( int $gear_id, Imported_Ids $ids ): void {
		$photo = $ids->featured_image( $gear_id );
		if ( $photo ) {
			set_post_thumbnail( $gear_id, $photo );
		} else {
			delete_post_thumbnail( $gear_id );
		}

		foreach ( array_keys( self::PARTS ) as $part ) {
			$part_id = $ids->post( (int) get_post_meta( $gear_id, self::META_KEYS[ $part ], true ) );
			if ( $part_id ) {
				update_post_meta( $gear_id, self::META_KEYS[ $part ], (string) $part_id );
			} else {
				delete_post_meta( $gear_id, self::META_KEYS[ $part ] );
			}
		}
	}

	/**
	 * Deletes every gear item for good, whatever its status, the Trash included, then the bait and
	 * tackle types, as creel is deleted with its data. An item's photo stays in the Media Library.
	 * The catches that use the gear are deleted first (Catches::delete_all()).
	 */
	public static function delete_all(): void {
		$gear_ids = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => array_values( get_post_stati() ),
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		foreach ( $gear_ids as $gear_id ) {
			wp_delete_post( $gear_id, true );
		}

		foreach ( self::TYPED_KINDS as $taxonomy ) {
			$type_ids = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'hide_empty' => false,
					'fields'     => 'ids',
				)
			);
			foreach ( is_array( $type_ids ) ? $type_ids : array() as $type_id ) {
				wp_delete_term( (int) $type_id, $taxonomy );
			}
		}
	}

	/**
	 * How many gear items the catalog holds, whatever their status, the Trash included. A new item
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
	 * How many items in the catalog are retired, or aren't: every status but the Trash.
	 *
	 * @param bool $retired Whether to count retired gear.
	 */
	public static function count_in_catalog( bool $retired ): int {
		$counted = new \WP_Query(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => self::IN_CATALOG,
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_query'     => array( self::retired_query( $retired ) ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- A catalog of tens of items.
			)
		);

		return (int) $counted->found_posts;
	}

	/**
	 * The gear the angler fishes with now: published, and not retired.
	 *
	 * @return Gear_Fields[] The items, A to Z by name, then by label.
	 */
	public static function current(): array {
		return self::not_retired( 'publish' );
	}

	/**
	 * The gear of a kind in the catalog, for a pick list: every item outside the Trash, retired
	 * gear left out.
	 *
	 * @param string $kind One of KINDS.
	 * @return Gear_Fields[] The items, A to Z by name, then by label.
	 */
	public static function of_kind( string $kind ): array {
		return self::not_retired( self::IN_CATALOG, self::of_kind_query( $kind ) );
	}

	/**
	 * The gear that isn't retired, of some statuses and matching a meta query clause if one's given.
	 *
	 * @param string|string[]      $statuses The statuses.
	 * @param array<string, mixed> $clause   A meta query clause, or none.
	 * @return Gear_Fields[] The items, A to Z by name, then by label.
	 */
	private static function not_retired( string|array $statuses, array $clause = array() ): array {
		$meta_query = array( self::retired_query( false ) );
		if ( $clause ) {
			$meta_query[] = $clause;
		}

		$items = array_filter(
			array_map(
				array( self::class, 'get' ),
				get_posts(
					array(
						'post_type'      => self::POST_TYPE,
						'post_status'    => $statuses,
						'posts_per_page' => -1,
						'fields'         => 'ids',
						'no_found_rows'  => true,
						'meta_query'     => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- A catalog of tens of items.
					)
				)
			)
		);
		usort(
			$items,
			static function ( Gear_Fields $a, Gear_Fields $b ): int {
				$by_name = strnatcasecmp( $a->name, $b->name );

				return 0 !== $by_name ? $by_name : strnatcasecmp( $a->label(), $b->label() );
			}
		);

		return $items;
	}

	/**
	 * The meta query clause that finds retired gear, or gear that isn't retired.
	 *
	 * @param bool $retired Whether to find retired gear.
	 * @return array<string, string>
	 */
	public static function retired_query( bool $retired ): array {
		return array(
			'key'     => self::META_KEYS['retired'],
			'compare' => $retired ? 'EXISTS' : 'NOT EXISTS',
		);
	}

	/**
	 * The meta query clause that finds gear of a kind. Other gear includes the items never given a
	 * kind, such as one added through WordPress's own REST route.
	 *
	 * @param string $kind One of KINDS.
	 * @return array<string|int, mixed>
	 */
	public static function of_kind_query( string $kind ): array {
		$is = array(
			'key'   => self::META_KEYS['kind'],
			'value' => $kind,
		);
		if ( self::DEFAULT_KIND !== $kind ) {
			return $is;
		}

		return array(
			'relation' => 'OR',
			$is,
			array(
				'key'     => self::META_KEYS['kind'],
				'compare' => 'NOT EXISTS',
			),
		);
	}

	/**
	 * The gear item of a kind that goes by a name, as one typed in a catch's gear field finds it:
	 * names are compared whatever their case and spacing. The gear the angler fishes with now
	 * (published and not retired) comes first, then any other in the catalog, oldest first.
	 *
	 * @param string $name The name.
	 * @param string $kind One of KINDS.
	 * @return int The item's ID, or 0 if no item of that kind goes by the name.
	 */
	public static function named( string $name, string $kind ): int {
		$key      = self::name_key( $name );
		$gear_ids = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => self::IN_CATALOG,
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'meta_query'     => array( self::of_kind_query( $kind ) ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- A catalog of tens of items.
			)
		);

		$found = 0;
		foreach ( $gear_ids as $gear_id ) {
			if ( self::name_key( get_post_field( 'post_title', $gear_id, 'raw' ) ) !== $key ) {
				continue;
			}
			if ( 'publish' === get_post_status( $gear_id ) && '1' !== get_post_meta( $gear_id, self::META_KEYS['retired'], true ) ) {
				return $gear_id;
			}
			$found = $found ? $found : $gear_id;
		}

		return $found;
	}

	/**
	 * A name as names are compared: in lower case, with its spacing made single.
	 *
	 * @param string $name The name.
	 */
	private static function name_key( string $name ): string {
		return mb_strtolower( (string) preg_replace( '/\s+/u', ' ', trim( $name ) ) );
	}

	/**
	 * The shops the angler has linked to, each with whether their last link to it was an
	 * affiliate link, so a new link to the same shop starts the same way. Names are compared
	 * whatever their case and spacing, and each is given as the last link spelled it. "Last" is the
	 * link of the item whose links changed most recently, and the later of an item's links:
	 * retiring an item or renaming it gives no link.
	 *
	 * @return array<int, array{shop: string, affiliate: bool}> Shop names, A to Z, with whether the
	 *                                                         last link to each was an affiliate link.
	 */
	public static function shops(): array {
		$gear_ids = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => self::IN_CATALOG,
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
		);
		$given    = array();
		foreach ( $gear_ids as $gear_id ) {
			$given[ $gear_id ] = (float) get_post_meta( $gear_id, self::META_KEYS['links_given'], true );
		}
		// Stable, so items given links at the same moment stay in the order they were added.
		uasort( $given, static fn( float $a, float $b ): int => $a <=> $b );

		$last = array();
		foreach ( array_keys( $given ) as $gear_id ) {
			foreach ( self::stored_links( $gear_id ) as $link ) {
				$last[ self::name_key( $link->shop ) ] = array(
					'shop'      => $link->shop,
					'affiliate' => $link->affiliate,
				);
			}
		}
		$shops = array_values( $last );
		usort( $shops, static fn( array $a, array $b ): int => strnatcasecmp( $a['shop'], $b['shop'] ) );

		return $shops;
	}

	/**
	 * Checks fields before they're saved.
	 *
	 * @param array<string, mixed> $changes The fields, as create() takes them.
	 * @param int                  $gear_id The item they're for, or 0 for a new one.
	 * @return true|\WP_Error True if they can be saved, or why not.
	 */
	public static function validate( array $changes, int $gear_id = 0 ): true|\WP_Error {
		if ( array_key_exists( 'name', $changes ) && ( ! is_string( $changes['name'] ) || '' === trim( $changes['name'] ) ) ) {
			return self::invalid( __( 'A gear item needs a name.', 'creel' ) );
		}
		if ( array_key_exists( 'kind', $changes ) && ! in_array( $changes['kind'], self::KINDS, true ) ) {
			return self::invalid( __( 'A gear item\'s kind must be combo, rod, reel, line, bait, terminal tackle or other.', 'creel' ) );
		}
		if ( array_key_exists( 'note', $changes ) && ! is_string( $changes['note'] ) ) {
			return self::invalid( __( 'A gear item\'s note must be text.', 'creel' ) );
		}
		if ( array_key_exists( 'retired', $changes ) && ! is_bool( $changes['retired'] ) ) {
			return self::invalid( __( 'Whether a gear item is retired must be true or false.', 'creel' ) );
		}
		if ( array_key_exists( 'photo', $changes ) && ! self::is_photo( $changes['photo'] ) ) {
			return self::invalid( __( 'A gear item\'s photo must be an image in the Media Library.', 'creel' ) );
		}
		if ( array_key_exists( 'shop_links', $changes ) && ! self::are_links( $changes['shop_links'] ) ) {
			return self::invalid( __( 'A shop link needs a full web address, starting with https:// or http://.', 'creel' ) );
		}

		$kind = $changes['kind'] ?? ( $gear_id ? self::stored_kind( $gear_id ) : self::DEFAULT_KIND );
		if ( array_key_exists( 'type', $changes ) && null !== $changes['type'] ) {
			$taxonomy = self::type_taxonomy( $kind );
			if ( ! $taxonomy ) {
				return self::invalid( __( 'Only baits and terminal tackle have a type.', 'creel' ) );
			}
			if ( ! self::is_type( $changes['type'], $taxonomy ) ) {
				return self::invalid( __( 'A gear item\'s type must be one of its kind\'s types, or a name.', 'creel' ) );
			}
		}
		foreach ( self::PARTS as $part => $part_kind ) {
			if ( ! array_key_exists( $part, $changes ) || 0 === $changes[ $part ] ) {
				continue;
			}
			if ( 'combo' !== $kind ) {
				return self::invalid( __( 'Only a combo has a rod, a reel, a main line and a leader.', 'creel' ) );
			}
			if ( ! is_int( $changes[ $part ] ) || ! self::is_in_catalog( $changes[ $part ], $part_kind ) ) {
				/* translators: %s: the kind of gear a combo's part is picked from, such as rod. */
				return self::invalid( sprintf( __( 'A combo\'s %s must be gear of that kind.', 'creel' ), self::kind_labels()[ $part_kind ] ) );
			}
		}

		return true;
	}

	/**
	 * Adds the generic bait and tackle types a fresh journal starts with, in the site's language.
	 * A type already there is kept as it is. Called once, on the first activation (Starting_Content).
	 */
	public static function add_starting_types(): void {
		$types = array(
			self::BAIT_TYPE   => array( __( 'Soft plastic', 'creel' ), __( 'Hard bait', 'creel' ), __( 'Natural bait', 'creel' ) ),
			self::TACKLE_TYPE => array( __( 'Jig head', 'creel' ), __( 'Hook', 'creel' ), __( 'Snap', 'creel' ), __( 'Sinker', 'creel' ), __( 'Swivel', 'creel' ) ),
		);
		foreach ( $types as $taxonomy => $names ) {
			foreach ( $names as $name ) {
				if ( ! term_exists( $name, $taxonomy ) ) {
					wp_insert_term( $name, $taxonomy );
				}
			}
		}
	}

	/**
	 * The kinds of gear as the angler reads them.
	 *
	 * @return array<string, string> Labels by kind, in KINDS' order.
	 */
	public static function kind_labels(): array {
		return array(
			'combo'  => __( 'Combo', 'creel' ),
			'rod'    => __( 'Rod', 'creel' ),
			'reel'   => __( 'Reel', 'creel' ),
			'line'   => __( 'Line', 'creel' ),
			'bait'   => __( 'Bait', 'creel' ),
			'tackle' => __( 'Terminal tackle', 'creel' ),
			'other'  => __( 'Other', 'creel' ),
		);
	}

	/**
	 * The taxonomy of a kind's types, or null for the kinds that have none.
	 *
	 * @param string $kind One of KINDS.
	 */
	public static function type_taxonomy( string $kind ): ?string {
		return self::TYPED_KINDS[ $kind ] ?? null;
	}

	/**
	 * The types of a taxonomy of types, whether or not any gear has them.
	 *
	 * @param string $taxonomy BAIT_TYPE or TACKLE_TYPE.
	 * @return \WP_Term[] The types, A to Z.
	 */
	public static function types( string $taxonomy ): array {
		$types = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'orderby'    => 'name',
			)
		);

		return is_array( $types ) ? $types : array();
	}

	/**
	 * A combo's parts as the angler and readers see them, by part.
	 *
	 * @return array<string, string>
	 */
	public static function part_labels(): array {
		return array(
			'rod'       => __( 'Rod', 'creel' ),
			'reel'      => __( 'Reel', 'creel' ),
			'main_line' => __( 'Main line', 'creel' ),
			'leader'    => __( 'Leader', 'creel' ),
		);
	}

	/**
	 * Whether a post is a gear item in use: one a catch uses (see Catches::gear_in_use()), which
	 * can't be deleted, only retired.
	 *
	 * @param int $post_id The post's ID.
	 */
	public static function is_in_use( int $post_id ): bool {
		return self::POST_TYPE === get_post_type( $post_id ) && Catches::gear_in_use( $post_id );
	}

	/**
	 * Takes away the right to delete a gear item in use, so the catches keep their history: its
	 * row on the Gear screen has no Trash link, and WordPress's routes refuse it. Retiring it
	 * takes it out of the pick lists and the Gear page instead. Hooked to map_meta_cap.
	 *
	 * @param string[] $caps    The capabilities the user needs.
	 * @param string   $cap     The capability asked for.
	 * @param int      $user_id The user's ID.
	 * @param mixed[]  $args    The capability's arguments: for delete_post, the post's ID.
	 * @return string[] The capabilities the user needs.
	 */
	public static function refuse_deleting_in_use( array $caps, string $cap, int $user_id, array $args ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- The hook passes them in this order.
		if ( 'delete_post' !== $cap || ! isset( $args[0] ) ) {
			return $caps;
		}

		return self::is_in_use( (int) $args[0] ) ? array( 'do_not_allow' ) : $caps;
	}

	/**
	 * Keeps a gear item a catch uses out of the Trash, and from being deleted for good, whatever
	 * asks, such as WP-CLI or another plugin. Hooked to pre_trash_post and pre_delete_post.
	 *
	 * @param mixed    $check What WordPress does: null to go ahead.
	 * @param \WP_Post $post  The post about to be trashed or deleted.
	 * @return mixed False to refuse, or what WordPress was going to do.
	 */
	public static function refuse_removing_in_use( mixed $check, \WP_Post $post ): mixed {
		return self::is_in_use( $post->ID ) ? false : $check;
	}

	/**
	 * Answers "not found" at any front-end address that names gear's post type. WordPress already
	 * drops it from a visitor's query string, since gear isn't publicly queryable; this also
	 * covers query variables that code passes to WordPress itself. Hooked to request.
	 *
	 * @param array<string, mixed> $query_vars The request's query variables.
	 * @return array<string, mixed> The query variables, or a "not found" for one naming gear.
	 */
	public static function refuse_front_end_addresses( array $query_vars ): array {
		if ( is_admin() || ! in_array( self::POST_TYPE, (array) ( $query_vars['post_type'] ?? array() ), true ) ) {
			return $query_vars;
		}

		return array( 'error' => '404' );
	}

	/**
	 * Notes the fields a save WordPress is about to make changes, so they're written with it.
	 * Screens that let WordPress save the post call it first.
	 *
	 * @param int                  $gear_id The item's ID, or 0 for a new one.
	 * @param array<string, mixed> $changes The fields that change, as create() takes them.
	 */
	public static function declare_changes( int $gear_id, array $changes ): void {
		Declared_Changes::declare( self::POST_TYPE, $gear_id, $changes );
	}

	/**
	 * Why a gear item can't be published, or null when it can: it needs a name.
	 *
	 * @param int         $gear_id The item's ID, or 0 for a new one.
	 * @param string|null $name    The name a save gives it, or null for the one it has. The item
	 *                             Add New made has none yet, whatever WordPress titled it.
	 * @return \WP_Error|null An error with HTTP status 400, or null.
	 */
	public static function publish_refusal( int $gear_id, ?string $name ): ?\WP_Error {
		if ( null === $name ) {
			$name = $gear_id && 'auto-draft' !== get_post_status( $gear_id ) ? get_post_field( 'post_title', $gear_id, 'raw' ) : '';
		}

		return '' === trim( (string) $name )
			? new \WP_Error( 'creel_cannot_publish', __( 'A gear item needs a name to be published.', 'creel' ), array( 'status' => 400 ) )
			: null;
	}

	/**
	 * Takes up the changes declared for a save, and gives the item the name declared as its
	 * title. The item Add New made, saved without a name, has none, not WordPress's "Auto Draft".
	 * Hooked to wp_insert_post_data.
	 *
	 * @param array<string, mixed> $data    The post's fields WordPress is about to save, slashed.
	 * @param array<string, mixed> $postarr What it was asked to save.
	 * @return array<string, mixed> The post's fields.
	 */
	public static function derive_post_fields( array $data, array $postarr ): array {
		$changes = Declared_Changes::take( self::POST_TYPE, $data, $postarr );
		if ( null === $changes ) {
			return $data;
		}

		if ( isset( $changes['name'] ) ) {
			$data['post_title'] = wp_slash( trim( $changes['name'] ) );
		} elseif ( 'auto-draft' === get_post_status( (int) ( $postarr['ID'] ?? 0 ) ) ) {
			$data['post_title'] = '';
		}

		return $data;
	}

	/**
	 * Writes the fields declared for a save once WordPress has saved the post. Hooked to
	 * save_post_creel_gear.
	 *
	 * @param int $gear_id The item's ID.
	 */
	public static function write_declared_changes( int $gear_id ): void {
		$changes = Declared_Changes::hand_over( self::POST_TYPE );
		if ( null === $changes ) {
			return;
		}

		if ( isset( $changes['kind'] ) ) {
			update_post_meta( $gear_id, self::META_KEYS['kind'], $changes['kind'] );
		}
		if ( array_key_exists( 'note', $changes ) ) {
			self::write_meta( $gear_id, 'note', Plain_Text::as_kept( $changes['note'] ) );
		}
		if ( array_key_exists( 'retired', $changes ) ) {
			self::write_meta( $gear_id, 'retired', $changes['retired'] ? '1' : '' );
		}
		if ( array_key_exists( 'shop_links', $changes ) ) {
			$links  = array_map( array( self::class, 'link_given' ), $changes['shop_links'] );
			$stored = $links ? (string) wp_json_encode( $links, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) : '';
			if ( get_post_meta( $gear_id, self::META_KEYS['shop_links'], true ) !== $stored ) {
				self::write_meta( $gear_id, 'shop_links', $stored );
				self::write_meta( $gear_id, 'links_given', sprintf( '%.6F', microtime( true ) ) );
			}
		}
		if ( array_key_exists( 'photo', $changes ) ) {
			if ( $changes['photo'] ) {
				set_post_thumbnail( $gear_id, $changes['photo'] );
			} else {
				delete_post_thumbnail( $gear_id );
			}
		}

		// Only a combo has parts, and only a bait or a tackle item a type: an item that changes
		// kind leaves behind what its old kind had.
		$kind = self::stored_kind( $gear_id );
		foreach ( array_keys( self::PARTS ) as $part ) {
			if ( 'combo' !== $kind ) {
				self::write_meta( $gear_id, $part, '' );
			} elseif ( array_key_exists( $part, $changes ) ) {
				self::write_meta( $gear_id, $part, $changes[ $part ] ? (string) $changes[ $part ] : '' );
			}
		}
		foreach ( self::TYPED_KINDS as $typed_kind => $taxonomy ) {
			if ( $typed_kind !== $kind ) {
				wp_set_object_terms( $gear_id, array(), $taxonomy );
			} elseif ( array_key_exists( 'type', $changes ) ) {
				$type = is_string( $changes['type'] ) ? trim( $changes['type'] ) : $changes['type'];
				wp_set_object_terms( $gear_id, $type ? array( $type ) : array(), $taxonomy );
			}
		}
	}

	/**
	 * Writes one of an item's meta fields, or deletes it when it's empty.
	 *
	 * @param int    $gear_id The item's ID.
	 * @param string $field   The field, a key of META_KEYS.
	 * @param string $value   Its value, or '' for none.
	 */
	private static function write_meta( int $gear_id, string $field, string $value ): void {
		if ( '' === $value ) {
			delete_post_meta( $gear_id, self::META_KEYS[ $field ] );
		} else {
			update_post_meta( $gear_id, self::META_KEYS[ $field ], wp_slash( $value ) );
		}
	}

	/**
	 * A shop link as it's stored, from one given to create() or update(). A link with no shop's
	 * name is named after its address's site, such as amazon.com.
	 *
	 * @param array<string, mixed> $link The link: shop, address and affiliate.
	 * @return array{shop: string, address: string, affiliate: bool}
	 */
	private static function link_given( array $link ): array {
		$address = trim( $link['address'] );
		$shop    = trim( (string) ( $link['shop'] ?? '' ) );
		if ( '' === $shop ) {
			$shop = preg_replace( '/^www\./i', '', (string) wp_parse_url( $address, PHP_URL_HOST ) );
		}

		return array(
			'shop'      => $shop,
			'address'   => $address,
			'affiliate' => ! empty( $link['affiliate'] ),
		);
	}

	/**
	 * An item's shop links as stored. A link that isn't a web address is left out.
	 *
	 * @param int $gear_id The item's ID.
	 * @return Shop_Link[]
	 */
	private static function stored_links( int $gear_id ): array {
		$stored = json_decode( (string) get_post_meta( $gear_id, self::META_KEYS['shop_links'], true ), true );
		$links  = array();
		foreach ( is_array( $stored ) ? $stored : array() as $link ) {
			if ( is_array( $link ) && is_string( $link['shop'] ?? null ) && self::is_address( $link['address'] ?? null ) ) {
				$links[] = new Shop_Link( $link['shop'], $link['address'], isset( $link['affiliate'] ) && true === $link['affiliate'] );
			}
		}

		return $links;
	}

	/**
	 * An item's kind as stored, or other for an item never given one (such as one added through
	 * WordPress's own REST route).
	 *
	 * @param int $gear_id The item's ID.
	 */
	private static function stored_kind( int $gear_id ): string {
		$kind = get_post_meta( $gear_id, self::META_KEYS['kind'], true );

		return in_array( $kind, self::KINDS, true ) ? $kind : self::DEFAULT_KIND;
	}

	/**
	 * Whether a value is a list of shop links create() takes: each an address and, optionally, a
	 * shop's name and whether it's an affiliate link.
	 *
	 * @param mixed $links The value.
	 */
	private static function are_links( mixed $links ): bool {
		if ( ! is_array( $links ) || ! array_is_list( $links ) ) {
			return false;
		}
		foreach ( $links as $link ) {
			if ( ! is_array( $link )
				|| ! self::is_address( is_string( $link['address'] ?? null ) ? trim( $link['address'] ) : null )
				|| ! ( is_string( $link['shop'] ?? '' ) )
				|| ! is_bool( $link['affiliate'] ?? false ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Whether a value is a web address a shop link can have: an http or https address with a site,
	 * and no spaces.
	 *
	 * @param mixed $address The value.
	 */
	private static function is_address( mixed $address ): bool {
		if ( ! is_string( $address ) || '' === $address || preg_match( '/[\s\x00-\x1f\x7f]/', $address ) ) {
			return false;
		}
		$parts = wp_parse_url( $address );

		return is_array( $parts ) && in_array( strtolower( $parts['scheme'] ?? '' ), array( 'http', 'https' ), true ) && '' !== ( $parts['host'] ?? '' );
	}

	/**
	 * Whether a value is an image in the Media Library, or 0 for no photo.
	 *
	 * @param mixed $photo The value.
	 */
	private static function is_photo( mixed $photo ): bool {
		return 0 === $photo || ( is_int( $photo ) && wp_attachment_is_image( $photo ) );
	}

	/**
	 * Whether a value names a type: a term ID of the taxonomy, or a name to find or add.
	 *
	 * @param mixed  $type     The value.
	 * @param string $taxonomy The kind's type taxonomy.
	 */
	private static function is_type( mixed $type, string $taxonomy ): bool {
		if ( is_int( $type ) ) {
			return get_term( $type, $taxonomy ) instanceof \WP_Term;
		}

		return is_string( $type );
	}

	/**
	 * Whether an ID is a gear item of a kind, outside the Trash.
	 *
	 * @param int    $gear_id The ID.
	 * @param string $kind    One of KINDS.
	 */
	public static function is_in_catalog( int $gear_id, string $kind ): bool {
		return self::POST_TYPE === get_post_type( $gear_id )
			&& in_array( get_post_status( $gear_id ), self::IN_CATALOG, true )
			&& self::stored_kind( $gear_id ) === $kind;
	}

	/**
	 * The refusal of a field that isn't valid.
	 *
	 * @param string $message Why.
	 */
	private static function invalid( string $message ): \WP_Error {
		return new \WP_Error( 'creel_invalid_gear', $message, array( 'status' => 400 ) );
	}

	/**
	 * The refusal of a change to something that isn't a gear item.
	 */
	private static function no_such_item(): \WP_Error {
		return new \WP_Error( 'creel_no_such_gear', __( 'There\'s no such gear item.', 'creel' ), array( 'status' => 404 ) );
	}
}
