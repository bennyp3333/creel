<?php
/**
 * Species class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * creel's data layer for species: every read and write of a species goes through here.
 *
 * A species is a term of the flat creel_species taxonomy: a kind of fish the angler has caught,
 * usually picked from the species list but under any name the angler gives it. It holds a name, a
 * scientific name, other names and, out of sight, the list fish it came from. Once made, it's the
 * angler's alone: later species lists never change it.
 */
final class Species {

	/**
	 * The species taxonomy. A catch has one species.
	 */
	public const TAXONOMY = 'creel_species';

	/**
	 * Where a species keeps its scientific name, as term meta.
	 */
	private const SCIENTIFIC_NAME_KEY = '_creel_scientific_name';

	/**
	 * Where a species keeps its other names, as term meta: one row per name, in the angler's order.
	 */
	private const OTHER_NAME_KEY = '_creel_other_name';

	/**
	 * Where a species remembers the species list's fish it came from, by its list ID, as term meta.
	 */
	private const LIST_FISH_KEY = '_creel_list_fish';

	/**
	 * Where a species keeps its description, as term meta: plain text, as typed. WordPress's own
	 * term description is HTML, which its outputs print as it is.
	 */
	private const DESCRIPTION_KEY = '_creel_description';

	/**
	 * Where a species keeps its photo, as term meta: an image's attachment ID.
	 */
	private const PHOTO_KEY = '_creel_photo';

	/**
	 * Where a species keeps the formula its size estimates use, as term meta: a formula's ID, or
	 * Size_Estimates::OFF. None means Size_Estimates::AUTOMATIC.
	 */
	private const SIZE_ESTIMATES_KEY = '_creel_size_estimates';

	/**
	 * The post meta that marks a file as a species photo, kept once no species has it (see
	 * mark_as_photo()).
	 */
	private const PHOTO_FILE_KEY = '_creel_species_photo';

	/**
	 * Where a species keeps the page addresses of the species merged into it, as term meta: one
	 * row per slug. Each redirects to its page (see moved_to()).
	 */
	private const OLD_SLUG_KEY = '_creel_old_slug';

	/**
	 * The term query argument that asks for every species as it is, wherever the query runs.
	 * Public outputs otherwise list only the species the public can see (Public_Terms).
	 */
	public const EVERY_SPECIES = 'creel_every_species';

	/**
	 * Letters that don't come apart into a letter and an accent, as plain letters. The picker's
	 * search folds the same ones (FOLDED in src/species-picker/search.js).
	 */
	private const FOLDED = array(
		'æ' => 'ae',
		'ð' => 'd',
		'đ' => 'd',
		'ħ' => 'h',
		'ı' => 'i',
		'ĳ' => 'ij',
		'ĸ' => 'k',
		'ŀ' => 'l',
		'ł' => 'l',
		'ŉ' => 'n',
		'ŋ' => 'n',
		'ø' => 'o',
		'œ' => 'oe',
		'ß' => 'ss',
		'ſ' => 's',
		'þ' => 'th',
		'ŧ' => 't',
		'ə' => 'e',
		'ǝ' => 'e',
	);

	/**
	 * Where each user keeps when they last gave each species to a catch, as user meta: Unix times by
	 * species term ID. It's a per-user preference: the picker's recent-species chips.
	 */
	private const LAST_USED_KEY = '_creel_species_last_used';

	/**
	 * Registers the species taxonomy and its meta. Hooked to init.
	 */
	public static function register(): void {
		register_taxonomy(
			self::TAXONOMY,
			Catches::POST_TYPE,
			array(
				'labels'            => array(
					'name'                       => __( 'Species', 'creel' ),
					'singular_name'              => __( 'Species', 'creel' ),
					'menu_name'                  => __( 'Species', 'creel' ),
					'all_items'                  => __( 'All Species', 'creel' ),
					'edit_item'                  => __( 'Edit Species', 'creel' ),
					'view_item'                  => __( 'View Species', 'creel' ),
					'update_item'                => __( 'Update Species', 'creel' ),
					'add_new_item'               => __( 'Add species', 'creel' ),
					'new_item_name'              => __( 'New Species Name', 'creel' ),
					'search_items'               => __( 'Search Species', 'creel' ),
					'not_found'                  => __( 'No species found.', 'creel' ),
					'no_terms'                   => __( 'No species', 'creel' ),
					'back_to_items'              => __( '&larr; Go to Species', 'creel' ),
					'item_link'                  => __( 'Species Link', 'creel' ),
					'item_link_description'      => __( 'A link to a species.', 'creel' ),
					// The Species screen needs no cloud of the most used.
					'popular_items'              => null,
					'separate_items_with_commas' => null,
				),
				'description'       => __( 'The kinds of fish the angler has caught.', 'creel' ),
				// A species is seen publicly only once a catch of it is published (Public_Terms).
				'public'            => true,
				'show_ui'           => true,
				'show_admin_column' => true,
				// The catch editor's Species field picks the species.
				'meta_box_cb'       => false,
				'show_in_rest'      => true,
				// Its REST route answers only creel's editors (Rest_Lockdown).
				'rest_base'         => 'species',
				'hierarchical'      => false,
				'rewrite'           => array(
					'slug'       => 'species',
					'with_front' => false,
				),
				'capabilities'      => array_fill_keys( array( 'manage_terms', 'edit_terms', 'delete_terms', 'assign_terms' ), Permissions::EDIT_CATCHES ),
			)
		);

		// Registered to declare it (ADR 0001), and kept out of REST: only this class reads and writes it.
		foreach ( array(
			self::SCIENTIFIC_NAME_KEY => true,
			self::OTHER_NAME_KEY      => false,
			self::LIST_FISH_KEY       => true,
			self::DESCRIPTION_KEY     => true,
			self::PHOTO_KEY           => true,
			self::SIZE_ESTIMATES_KEY  => true,
			self::OLD_SLUG_KEY        => false,
		) as $meta_key => $single ) {
			register_term_meta(
				self::TAXONOMY,
				$meta_key,
				array(
					'type'         => 'string',
					'single'       => $single,
					'show_in_rest' => false,
				)
			);
		}
	}

	/**
	 * Adds a species. A name or scientific name another species uses is refused, and so is a list
	 * fish another species came from (see already_used()).
	 *
	 * @param array<string, mixed> $fields Its fields: name (required), scientific_name, other_names,
	 *                                     description, photo (as update() takes them) and list_fish
	 *                                     (the list ID of the fish it comes from).
	 * @return int|\WP_Error The new species' term ID, or why it couldn't be added.
	 */
	public static function create( array $fields ): int|\WP_Error {
		$valid = self::validate( $fields + array( 'name' => null ) );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}
		$used = self::already_used( $fields, 0 );
		if ( $used ) {
			return $used;
		}

		// WordPress takes the name slashed, as from a form.
		$added = wp_insert_term( wp_slash( trim( $fields['name'] ) ), self::TAXONOMY );
		if ( is_wp_error( $added ) ) {
			return $added;
		}

		$species_id = (int) $added['term_id'];
		self::write_meta( $species_id, $fields );

		return $species_id;
	}

	/**
	 * Changes a species' fields. A name or scientific name another species uses is refused.
	 *
	 * @param int                  $species_id The species' term ID.
	 * @param array<string, mixed> $changes    The fields that change: name, scientific_name ('' for
	 *                                         none), other_names (a list of names, in order),
	 *                                         description (plain text, '' for none) and photo (an
	 *                                         image's attachment ID, 0 for none) and size_estimates
	 *                                         (Size_Estimates::AUTOMATIC, Size_Estimates::OFF or a
	 *                                         formula's ID). The list fish it came from never changes.
	 * @return true|\WP_Error True once they're saved, or why they couldn't be.
	 */
	public static function update( int $species_id, array $changes ): true|\WP_Error {
		if ( ! self::get( $species_id ) ) {
			return self::no_such_species();
		}

		$valid = self::validate( $changes );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}
		unset( $changes['list_fish'] );
		$used = self::already_used( $changes, $species_id );
		if ( $used ) {
			return $used;
		}

		if ( array_key_exists( 'name', $changes ) ) {
			$updated = wp_update_term( $species_id, self::TAXONOMY, array( 'name' => wp_slash( trim( $changes['name'] ) ) ) );
			if ( is_wp_error( $updated ) ) {
				return $updated;
			}
		}
		self::write_meta( $species_id, $changes );

		return true;
	}

	/**
	 * Merges a species into another, to tidy a duplicate away: its catches, in any status and
	 * trashed ones included, move to the other species (see Catches::move_to_species()), its name
	 * and other names become the other's other names, and it's deleted. Its scientific name, and
	 * the list fish it came from, go with it. Its page's address redirects to the other's page
	 * (see moved_to()).
	 *
	 * @param int $species_id The species merged, which is deleted.
	 * @param int $into_id    The species it's merged into, which is kept.
	 * @return true|\WP_Error True once it's merged, or why it couldn't be.
	 */
	public static function merge( int $species_id, int $into_id ): true|\WP_Error {
		$species = self::get( $species_id );
		$into    = self::get( $into_id );
		if ( ! $species || ! $into ) {
			return self::no_such_species();
		}
		if ( $species_id === $into_id ) {
			return new \WP_Error( 'creel_merge_into_itself', __( 'A species can\'t be merged into itself.', 'creel' ), array( 'status' => 400 ) );
		}

		// Its page's address, if the public saw it, and the addresses merged into it before lead to
		// the kept species' page from now on. One that never had a page stays "not found".
		$old_slugs = array_map( 'strval', get_term_meta( $species_id, self::OLD_SLUG_KEY, false ) );
		if ( Public_View::species( $species_id ) ) {
			$old_slugs[] = get_term( $species_id, self::TAXONOMY )->slug;
		}

		foreach ( self::catch_ids( $species_id ) as $catch_id ) {
			Catches::move_to_species( $catch_id, $into_id );
		}

		$deleted = wp_delete_term( $species_id, self::TAXONOMY );
		if ( is_wp_error( $deleted ) ) {
			return $deleted;
		}

		$kept_slugs = get_term_meta( $into_id, self::OLD_SLUG_KEY, false );
		foreach ( array_diff( $old_slugs, $kept_slugs ) as $slug ) {
			add_term_meta( $into_id, self::OLD_SLUG_KEY, $slug );
		}

		// Its names are free now, so they can be the kept species' own: each one it hasn't got.
		$other_names = $into->other_names;
		$keys        = self::own_name_keys( $into );
		foreach ( array( $species->name, ...$species->other_names ) as $name ) {
			if ( ! in_array( self::name_key( $name ), $keys, true ) ) {
				$other_names[] = $name;
				$keys[]        = self::name_key( $name );
			}
		}
		self::write_meta( $into_id, array( 'other_names' => $other_names ) );

		return true;
	}

	/**
	 * The species a merged species' page address moved to: the one it was merged into, or the one
	 * that was merged into later. Only addresses the public saw are kept (see merge()).
	 *
	 * @param string $slug The merged species' slug.
	 * @return int|null The species' term ID, or null if no species was merged from that address.
	 */
	public static function moved_to( string $slug ): ?int {
		$species_ids = get_terms(
			array(
				'taxonomy'          => self::TAXONOMY,
				'hide_empty'        => false,
				'fields'            => 'ids',
				'number'            => 1,
				'meta_key'          => self::OLD_SLUG_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Only for an address no species has.
				'meta_value'        => $slug, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- As above.
				self::EVERY_SPECIES => true,
			)
		);

		return is_array( $species_ids ) && $species_ids ? (int) reset( $species_ids ) : null;
	}

	/**
	 * Marks a file as a species photo: one a species has had, or one uploaded for a species, even if
	 * the species was never saved with it. The mark stays once no species has the file (after a
	 * merge, Remove photo or another photo), so Species_Visibility keeps it private.
	 *
	 * @param int $attachment_id The file's attachment ID.
	 */
	public static function mark_as_photo( int $attachment_id ): void {
		update_post_meta( $attachment_id, self::PHOTO_FILE_KEY, '1' );
	}

	/**
	 * Every species photo: each species' photo and each file marked as one (see mark_as_photo()).
	 *
	 * @return int[] Their attachment IDs.
	 */
	public static function photo_ids(): array {
		$photo_ids = get_posts(
			array(
				'post_type'     => 'attachment',
				'post_status'   => 'any',
				'fields'        => 'ids',
				'numberposts'   => -1,
				'no_found_rows' => true,
				'meta_key'      => self::PHOTO_FILE_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- A few files, asked for by REST media requests only.
			)
		);
		foreach ( self::all() as $species ) {
			if ( $species->photo ) {
				$photo_ids[] = $species->photo;
			}
		}

		return array_values( array_unique( array_map( 'intval', $photo_ids ) ) );
	}

	/**
	 * The species whose photo a file is, if it's a species photo (see mark_as_photo()).
	 *
	 * @param int $attachment_id The file's attachment ID.
	 * @return int[]|null Their term IDs, none for a file no species has now. Null for a file that
	 *                    has never been a species photo.
	 */
	public static function with_photo( int $attachment_id ): ?array {
		$species_ids = get_terms(
			array(
				'taxonomy'          => self::TAXONOMY,
				'hide_empty'        => false,
				'fields'            => 'ids',
				'meta_key'          => self::PHOTO_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- WordPress caches the answer until a species changes.
				'meta_value'        => (string) $attachment_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- As above.
				self::EVERY_SPECIES => true,
			)
		);

		$species_ids = is_array( $species_ids ) ? array_map( 'intval', $species_ids ) : array();

		return $species_ids || get_post_meta( $attachment_id, self::PHOTO_FILE_KEY, true ) ? $species_ids : null;
	}

	/**
	 * Deletes every species, with its notes, as creel is deleted with its data. A species' photo
	 * stays in the Media Library. The catches of each are deleted first (Catches::delete_all()).
	 */
	public static function delete_all(): void {
		$species_ids = get_terms(
			array(
				'taxonomy'   => self::TAXONOMY,
				'hide_empty' => false,
				'fields'     => 'ids',
			)
		);
		foreach ( is_array( $species_ids ) ? $species_ids : array() as $species_id ) {
			wp_delete_term( (int) $species_id, self::TAXONOMY );
		}
	}

	/**
	 * Whether catches use a species, in any status and trashed ones included. A species in use is
	 * never deleted (see refuse_deleting()), only merged into another or renamed, so a catch never
	 * loses its species.
	 *
	 * @param int $species_id The species' term ID.
	 */
	public static function in_use( int $species_id ): bool {
		return (bool) self::catch_ids( $species_id );
	}

	/**
	 * Takes away the right to delete a species in use (see in_use()): its row on the Species screen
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
	 * Stops a species in use (see in_use()) from being deleted where WordPress doesn't ask about each
	 * species, as the Species screen's bulk Delete does. Hooked to pre_delete_term.
	 *
	 * @param int    $term_id  The term's ID.
	 * @param string $taxonomy The term's taxonomy.
	 */
	public static function refuse_deleting( int $term_id, string $taxonomy ): void {
		if ( self::TAXONOMY !== $taxonomy || ! self::in_use( $term_id ) ) {
			return;
		}

		$species = get_term( $term_id, self::TAXONOMY );
		wp_die(
			esc_html(
				sprintf(
					/* translators: %s: a species' name. */
					__( 'Catches use %s, so it can\'t be deleted. Merge it into another species instead, on its edit screen, or rename it.', 'creel' ),
					$species instanceof \WP_Term ? self::plain_name( $species ) : ''
				)
			),
			esc_html__( 'The species is in use', 'creel' ),
			array(
				'response'  => 409,
				'back_link' => true,
			)
		);
	}

	/**
	 * Checks fields before they're saved.
	 *
	 * @param array<string, mixed> $changes The fields, as create() and update() take them.
	 * @return true|\WP_Error True if every field is valid, or the first that isn't (HTTP status 400).
	 */
	public static function validate( array $changes ): true|\WP_Error {
		foreach ( $changes as $field => $value ) {
			$message = match ( $field ) {
				'name'            => self::is_name( $value ) ? '' : __( 'A species needs a name.', 'creel' ),
				'scientific_name' => is_string( $value ) ? '' : __( 'A species\' scientific name must be text, or empty for none.', 'creel' ),
				'other_names'     => self::is_list_of_names( $value ) ? '' : __( 'A species\' other names must be a list of names.', 'creel' ),
				'list_fish'       => is_string( $value ) && '' !== $value ? '' : __( 'The fish a species came from must be a list ID, such as itis:550562.', 'creel' ),
				'description'     => is_string( $value ) ? '' : __( 'A species\' description must be text, or empty for none.', 'creel' ),
				'photo'           => 0 === $value || ( is_int( $value ) && wp_attachment_is_image( $value ) ) ? '' : __( 'A species\' photo must be an image in the Media Library, or 0 for none.', 'creel' ),
				'size_estimates'  => is_string( $value ) && ( in_array( $value, array( Size_Estimates::AUTOMATIC, Size_Estimates::OFF ), true ) || isset( Size_Estimates::shipped()->formulas()[ $value ] ) ) ? '' : __( 'A species\' size estimates must use one of creel\'s formulas, automatic or off.', 'creel' ),
				/* translators: %s: the name of a field that doesn't exist. */
				default           => sprintf( __( 'Species have no field called %s.', 'creel' ), $field ),
			};

			if ( '' !== $message ) {
				return new \WP_Error(
					'creel_invalid_species_field',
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
	 * Why fields can't be given to a species when another species already has them: a name or
	 * scientific name another uses as any of its names or is found by (see names_found_by()), or
	 * the list fish another came from. Two species never share a name, so the picker never offers
	 * a second Smallmouth Bass.
	 *
	 * @param array<string, mixed> $fields     The fields, already validated.
	 * @param int                  $species_id The species they're for, or 0 for a new one.
	 * @return \WP_Error|null Why (HTTP status 409, with the species that has them), or null if
	 *                        nothing's taken.
	 */
	private static function already_used( array $fields, int $species_id ): ?\WP_Error {
		$names        = array_filter(
			array_map(
				array( self::class, 'name_key' ),
				array( $fields['name'] ?? '', $fields['scientific_name'] ?? '', ...( $fields['other_names'] ?? array() ) )
			)
		);
		$species_list = Species_List::shipped();

		foreach ( self::all() as $other ) {
			if ( $other->id === $species_id ) {
				continue;
			}

			if ( isset( $fields['list_fish'] ) && $other->list_fish === $fields['list_fish'] ) {
				/* translators: %s: the name of the angler's species that came from the same fish. */
				return self::refusal( 'creel_species_list_fish_used', __( '%s already came from this fish on the species list.', 'creel' ), $other );
			}

			if ( array_intersect( $names, array( ...self::own_name_keys( $other ), ...self::list_fish_name_keys( $other, $species_list ) ) ) ) {
				/* translators: %s: the name of the angler's species that already uses the name. */
				return self::refusal( 'creel_species_name_used', __( '%s already uses this name.', 'creel' ), $other );
			}
		}

		return null;
	}

	/**
	 * Why a species can't be added or changed, naming the species in the way.
	 *
	 * @param string         $code    The error's code.
	 * @param string         $message The message, with %s for the species' name.
	 * @param Species_Fields $species The species in the way.
	 */
	private static function refusal( string $code, string $message, Species_Fields $species ): \WP_Error {
		return new \WP_Error(
			$code,
			sprintf( $message, $species->name ),
			array(
				'status'  => 409,
				'species' => array(
					'id'   => $species->id,
					'name' => $species->name,
					'link' => get_edit_term_link( $species->id, self::TAXONOMY ),
				),
			)
		);
	}

	/**
	 * Refuses a species WordPress is about to add under a name another species uses, wherever it's
	 * added from: the Species screen, WordPress's species route, or a name given to WordPress's own
	 * save of a catch, such as WP-CLI's (which Catches then finds the species of). Hooked to
	 * pre_insert_term.
	 *
	 * @param string|\WP_Error $term     The name about to be added (slashed), or an error already.
	 * @param string           $taxonomy The taxonomy.
	 * @return string|\WP_Error The name, or why it's refused (HTTP status 409).
	 */
	public static function refuse_names_in_use( string|\WP_Error $term, string $taxonomy ): string|\WP_Error {
		if ( self::TAXONOMY !== $taxonomy || is_wp_error( $term ) ) {
			return $term;
		}

		$used = self::already_used( array( 'name' => wp_unslash( $term ) ), 0 );

		return $used ?? $term;
	}

	/**
	 * The species a name finds, as the picker's search finds it: the one using it as its name,
	 * scientific name or one of its other names, or else the one that came from a list fish of
	 * that name (see names_found_by()). Names are told apart as the duplicate rule tells them (see
	 * name_key()), so there's at most one.
	 *
	 * @param string $name The name.
	 * @return int|null The species' term ID, or null if the name finds none.
	 */
	public static function named( string $name ): ?int {
		$key = self::name_key( $name );
		if ( '' === $key ) {
			return null;
		}

		$all = self::all();
		foreach ( $all as $species ) {
			if ( in_array( $key, self::own_name_keys( $species ), true ) ) {
				return $species->id;
			}
		}
		$species_list = Species_List::shipped();
		foreach ( $all as $species ) {
			if ( in_array( $key, self::list_fish_name_keys( $species, $species_list ), true ) ) {
				return $species->id;
			}
		}

		return null;
	}

	/**
	 * A species' own names, as name_key() makes them.
	 *
	 * @param Species_Fields $species The species.
	 * @return string[]
	 */
	private static function own_name_keys( Species_Fields $species ): array {
		return array_map( array( self::class, 'name_key' ), $species->names() );
	}

	/**
	 * The names of the list fish a species came from, as name_key() makes them: its shown and
	 * scientific names, as the list now has them. The picker finds the species by them, since the
	 * fish gives way to it, even once the angler renames it ("Smallie"). The fish's extra names
	 * don't count, as the angler may give one to another fish.
	 *
	 * @param Species_Fields $species      The species.
	 * @param Species_List   $species_list The species list.
	 * @return string[] None if it was typed, or its fish is no longer on the list.
	 */
	private static function list_fish_name_keys( Species_Fields $species, Species_List $species_list ): array {
		$fish = null === $species->list_fish ? null : $species_list->fish( $species->list_fish );

		return $fish ? array_map( array( self::class, 'name_key' ), array( $fish['name'], $fish['scientific_name'] ) ) : array();
	}

	/**
	 * Every species, by name.
	 *
	 * @return Species_Fields[]
	 */
	public static function all(): array {
		$terms = get_terms(
			array(
				'taxonomy'          => self::TAXONOMY,
				'hide_empty'        => false,
				'orderby'           => 'name',
				'fields'            => 'ids',
				self::EVERY_SPECIES => true,
			)
		);

		if ( ! is_array( $terms ) ) {
			return array();
		}
		$terms = array_map( 'intval', $terms );
		update_termmeta_cache( $terms );

		return array_map( array( self::class, 'get' ), $terms );
	}

	/**
	 * Notes that a user has just given a species to a catch.
	 *
	 * @param int $user_id    The user's ID.
	 * @param int $species_id The species' term ID.
	 */
	public static function note_used( int $user_id, int $species_id ): void {
		$used                = self::last_used( $user_id );
		$used[ $species_id ] = time();
		update_user_meta( $user_id, self::LAST_USED_KEY, $used );
	}

	/**
	 * When a user last gave each species to a catch.
	 *
	 * @param int $user_id The user's ID.
	 * @return array<int, int> Unix times by species term ID, for the species they've used.
	 */
	public static function last_used( int $user_id ): array {
		$used = get_user_meta( $user_id, self::LAST_USED_KEY, true );

		return is_array( $used ) ? array_map( 'intval', $used ) : array();
	}

	/**
	 * A species as creel's routes give it to the picker: its fields, when the signed-in user last
	 * gave it to a catch, and the formula the catch editor works its size estimates out by.
	 *
	 * @param Species_Fields $species The species.
	 * @return array{id: int, name: string, scientific_name: string, other_names: string[], list_fish: string|null, last_used: string|null, size_formula: array{a: float, b: float, q: float, min: int, max: int|null}|null}
	 *         The time as ISO 8601 in UTC, or null if they never have; the formula as
	 *         Size_Formula::numbers() gives it, or null for none.
	 */
	public static function described( Species_Fields $species ): array {
		$used = self::last_used( get_current_user_id() )[ $species->id ] ?? null;

		return array(
			'id'              => $species->id,
			'name'            => $species->name,
			'scientific_name' => $species->scientific_name,
			'other_names'     => $species->other_names,
			'list_fish'       => $species->list_fish,
			'last_used'       => null === $used ? null : gmdate( 'c', $used ),
			'size_formula'    => self::size_formula( $species )?->numbers(),
		);
	}

	/**
	 * The formula a species' size estimates use (see Size_Estimates::for_species()).
	 *
	 * @param Species_Fields $species The species.
	 * @param string|null    $choice  A choice to use in place of the species' own, such as
	 *                                Size_Estimates::AUTOMATIC for the one it takes automatically, or
	 *                                null for its own.
	 * @return Size_Formula|null The formula, or null for none.
	 */
	public static function size_formula( Species_Fields $species, ?string $choice = null ): ?Size_Formula {
		return Size_Estimates::shipped()->for_species( $choice ?? $species->size_estimates, $species->list_fish, array( $species->name, ...$species->other_names ) );
	}

	/**
	 * The size estimates of a fish of a species with only one of its length and weight (see
	 * Size_Formula::estimates()).
	 *
	 * @param \WP_Term|null $species   The fish's species, or null for none.
	 * @param float|null    $length_cm Its length in cm, or null if it wasn't measured.
	 * @param float|null    $weight_kg Its weight in kg, or null if it wasn't weighed.
	 * @return array{length_cm: float|null, weight_kg: float|null} The estimated length and weight,
	 *                                                             each null for none.
	 */
	public static function estimated_sizes( ?\WP_Term $species, ?float $length_cm, ?float $weight_kg ): array {
		$fields  = $species ? self::get( $species->term_id ) : null;
		$formula = $fields ? self::size_formula( $fields ) : null;

		return $formula ? $formula->estimates( $length_cm, $weight_kg ) : array(
			'length_cm' => null,
			'weight_kg' => null,
		);
	}

	/**
	 * Saves a species' meta fields that are given.
	 *
	 * @param int                  $species_id The species' term ID.
	 * @param array<string, mixed> $fields     Its fields, already validated.
	 */
	private static function write_meta( int $species_id, array $fields ): void {
		if ( array_key_exists( 'scientific_name', $fields ) ) {
			$scientific_name = trim( $fields['scientific_name'] );
			if ( '' === $scientific_name ) {
				delete_term_meta( $species_id, self::SCIENTIFIC_NAME_KEY );
			} else {
				update_term_meta( $species_id, self::SCIENTIFIC_NAME_KEY, wp_slash( $scientific_name ) );
			}
		}

		if ( array_key_exists( 'other_names', $fields ) ) {
			delete_term_meta( $species_id, self::OTHER_NAME_KEY );
			foreach ( array_unique( array_map( 'trim', $fields['other_names'] ) ) as $name ) {
				add_term_meta( $species_id, self::OTHER_NAME_KEY, wp_slash( $name ) );
			}
		}

		if ( isset( $fields['list_fish'] ) ) {
			update_term_meta( $species_id, self::LIST_FISH_KEY, wp_slash( $fields['list_fish'] ) );
		}

		if ( array_key_exists( 'description', $fields ) ) {
			if ( '' === trim( $fields['description'] ) ) {
				delete_term_meta( $species_id, self::DESCRIPTION_KEY );
			} else {
				update_term_meta( $species_id, self::DESCRIPTION_KEY, wp_slash( $fields['description'] ) );
			}
		}

		if ( array_key_exists( 'size_estimates', $fields ) ) {
			if ( Size_Estimates::AUTOMATIC === $fields['size_estimates'] ) {
				delete_term_meta( $species_id, self::SIZE_ESTIMATES_KEY );
			} else {
				update_term_meta( $species_id, self::SIZE_ESTIMATES_KEY, $fields['size_estimates'] );
			}
		}

		if ( array_key_exists( 'photo', $fields ) ) {
			if ( $fields['photo'] ) {
				self::mark_as_photo( $fields['photo'] );
				update_term_meta( $species_id, self::PHOTO_KEY, (string) $fields['photo'] );
			} else {
				delete_term_meta( $species_id, self::PHOTO_KEY );
			}
		}
	}

	/**
	 * Whether a value can be a species' name: text with something in it.
	 *
	 * @param mixed $value The value.
	 */
	private static function is_name( mixed $value ): bool {
		return is_string( $value ) && '' !== trim( $value );
	}

	/**
	 * Whether a value can be a species' other names: a list of names.
	 *
	 * @param mixed $value The value.
	 */
	private static function is_list_of_names( mixed $value ): bool {
		return is_array( $value ) && array_is_list( $value ) && count( array_filter( $value, array( self::class, 'is_name' ) ) ) === count( $value );
	}

	/**
	 * A name as species are told apart by it: in lower case, without accents or apostrophes, and
	 * with one space between words, any other punctuation counting as a space. The picker's search
	 * compares names the same way (key() in src/species-picker/search.js).
	 *
	 * @param string $name The name.
	 */
	private static function name_key( string $name ): string {
		$name = wp_specialchars_decode( $name, ENT_QUOTES );
		// Accents come off as the browser takes them off: split from their letters, then dropped.
		// Without PHP's intl extension, WordPress's own list of accented letters does nearly as well.
		$apart = class_exists( 'Normalizer' ) ? \Normalizer::normalize( $name, \Normalizer::FORM_D ) : false;
		$name  = false === $apart ? remove_accents( $name ) : (string) preg_replace( '/\p{M}/u', '', $apart );
		$name  = strtr( mb_strtolower( $name ), self::FOLDED );
		$name  = (string) preg_replace( "/['‘’ʼ`]/u", '', $name );

		return trim( (string) preg_replace( '/[^\p{L}\p{N}]+/u', ' ', $name ) );
	}

	/**
	 * Adds a species from a fish on the species list, with the fish's shown name and scientific
	 * name, and remembers the fish. Its extra names are searched by the picker, but not copied.
	 *
	 * @param string $list_fish The fish's list ID, such as itis:550562.
	 * @return int|\WP_Error The new species' term ID, or why it couldn't be added.
	 */
	public static function create_from_list( string $list_fish ): int|\WP_Error {
		$fish = Species_List::shipped()->fish( $list_fish );
		if ( ! $fish ) {
			return new \WP_Error( 'creel_no_such_list_fish', __( 'There is no such fish on the species list.', 'creel' ), array( 'status' => 404 ) );
		}

		return self::create(
			array(
				'name'            => $fish['name'],
				'scientific_name' => $fish['scientific_name'],
				'list_fish'       => $fish['id'],
			)
		);
	}

	/**
	 * Reads a species' stored fields.
	 *
	 * @param int $species_id The species' term ID.
	 * @return Species_Fields|null Its fields, or null if there's no such species.
	 */
	public static function get( int $species_id ): ?Species_Fields {
		$term = get_term( $species_id, self::TAXONOMY );
		if ( ! $term instanceof \WP_Term ) {
			return null;
		}

		$list_fish = (string) get_term_meta( $species_id, self::LIST_FISH_KEY, true );

		return new Species_Fields(
			id: $term->term_id,
			name: self::plain_name( $term ),
			scientific_name: (string) get_term_meta( $species_id, self::SCIENTIFIC_NAME_KEY, true ),
			other_names: array_map( 'strval', get_term_meta( $species_id, self::OTHER_NAME_KEY, false ) ),
			list_fish: '' === $list_fish ? null : $list_fish,
			description: (string) get_term_meta( $species_id, self::DESCRIPTION_KEY, true ),
			photo: (int) get_term_meta( $species_id, self::PHOTO_KEY, true ),
			size_estimates: (string) get_term_meta( $species_id, self::SIZE_ESTIMATES_KEY, true ),
		);
	}

	/**
	 * The catches of a species, in any status and trashed ones included.
	 *
	 * @param int $species_id The species' term ID.
	 * @return int[] Their IDs.
	 */
	private static function catch_ids( int $species_id ): array {
		$catch_ids = get_objects_in_term( $species_id, self::TAXONOMY );

		return is_array( $catch_ids ) ? array_map( 'intval', $catch_ids ) : array();
	}

	/**
	 * Why a species can't be read or changed when there's no such species.
	 */
	private static function no_such_species(): \WP_Error {
		return new \WP_Error( 'creel_no_such_species', __( 'There is no such species.', 'creel' ), array( 'status' => 404 ) );
	}

	/**
	 * A species' name as plain text, as it was typed: WordPress keeps names with & and < escaped.
	 *
	 * @param \WP_Term $species The species.
	 */
	public static function plain_name( \WP_Term $species ): string {
		return wp_specialchars_decode( $species->name, ENT_QUOTES );
	}
}
