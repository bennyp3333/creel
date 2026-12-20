<?php
/**
 * Sessions class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * creel's data layer for fishing sessions: every read and write of a session goes through here.
 *
 * A session is a post of the creel_session type: one continuous stretch of fishing. It needs only
 * a date to be published, and holds its start and end, its location (a creel_location term, see
 * Locations), the story of the day (the post's content, in WordPress's classic editor) and a
 * private note. Its catches each name it (see Catches). As with catches, WordPress itself writes a
 * session's post when it's saved on the edit screen or through REST, so those screens and routes
 * declare the fields they're changing first, and the hooks here work out what follows from them:
 * WordPress's date (the session's start), the title and the address.
 */
final class Sessions {

	/**
	 * The session post type.
	 */
	public const POST_TYPE = 'creel_session';

	/**
	 * The statuses of an unpublished session: a draft, or a session pending review. A Private
	 * session isn't waiting to be published (see Record_Visibility).
	 */
	public const UNPUBLISHED = array( 'draft', 'pending' );

	/**
	 * Where each field is stored: post meta keys, hidden from WordPress's Custom Fields box.
	 */
	private const META_KEYS = array(
		'local_date'   => '_creel_local_date',
		'start_time'   => '_creel_start_time',
		'end_time'     => '_creel_end_time',
		'utc_offset'   => '_creel_utc_offset',
		'private_note' => '_creel_private_note',
	);

	/**
	 * Where a session's time zone is stored: the site's, taken when the session is first dated.
	 */
	private const TIME_ZONE_KEY = '_creel_time_zone';

	/**
	 * Where a session notes that its title was given, rather than made from its location and date.
	 */
	private const TITLE_GIVEN_KEY = '_creel_title_given';

	/**
	 * The meta key of a session's files: their attachment IDs, comma-separated, in the order they
	 * arrived. Only files whose parent is the session count.
	 */
	private const MEDIA_KEY = '_creel_media';

	/**
	 * Lets the Discussion setting that closes comments on posts older than so many days close them
	 * on old sessions too, as WordPress does only for posts. Hooked to close_comments_for_post_types.
	 *
	 * @param string[] $post_types The post types whose old posts take no more comments.
	 * @return string[]
	 */
	public static function close_old_comments( array $post_types ): array {
		$post_types[] = self::POST_TYPE;

		return $post_types;
	}

	/**
	 * Registers the session post type and its meta. Hooked to init.
	 */
	public static function register(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'           => array(
					'name'                   => __( 'Fishing sessions', 'creel' ),
					'singular_name'          => __( 'Fishing session', 'creel' ),
					'menu_name'              => __( 'Sessions', 'creel' ),
					'all_items'              => __( 'All Sessions', 'creel' ),
					'add_new_item'           => __( 'Add Fishing Session', 'creel' ),
					'edit_item'              => __( 'Edit Fishing Session', 'creel' ),
					'new_item'               => __( 'New Fishing Session', 'creel' ),
					'view_item'              => __( 'View Fishing Session', 'creel' ),
					'view_items'             => __( 'View Fishing Sessions', 'creel' ),
					'search_items'           => __( 'Search Fishing Sessions', 'creel' ),
					'not_found'              => __( 'No fishing sessions found.', 'creel' ),
					'not_found_in_trash'     => __( 'No fishing sessions found in Trash.', 'creel' ),
					'item_published'         => __( 'Fishing session published.', 'creel' ),
					'item_updated'           => __( 'Fishing session updated.', 'creel' ),
					'item_reverted_to_draft' => __( 'Fishing session reverted to draft.', 'creel' ),
					'featured_image'         => __( 'Cover', 'creel' ),
					'set_featured_image'     => __( 'Set cover', 'creel' ),
					'remove_featured_image'  => __( 'Remove cover', 'creel' ),
					'use_featured_image'     => __( 'Use as cover', 'creel' ),
				),
				'menu_icon'        => Menu_Icons::sessions(),
				'public'           => true,
				'show_in_rest'     => true,
				// Its REST route answers only creel's editors (Rest_Lockdown).
				'rest_base'        => 'sessions',
				// The story is the post's content, written in WordPress's classic editor, and the cover
				// the angler picks WordPress's featured image (see Public_View::session_cover()). Visitors
				// comment with WordPress's own comments, under the Discussion settings.
				'supports'         => array( 'title', 'editor', 'thumbnail', 'comments' ),
				// No list of its own: the Sessions page is an ordinary Page (see Journal_Pages), and a
				// session's address stays /sessions/<date>/ whatever that page's is.
				'has_archive'      => false,
				'rewrite'          => array(
					'slug'       => 'sessions',
					'with_front' => false,
					'feeds'      => false,
				),
				// One permission covers everything done to sessions.
				'capability_type'  => array( 'creel_session', 'creel_sessions' ),
				'capabilities'     => array_fill_keys(
					array( 'edit_posts', 'edit_others_posts', 'edit_private_posts', 'edit_published_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'delete_private_posts', 'delete_published_posts', 'delete_others_posts', 'create_posts' ),
					Permissions::EDIT_SESSIONS
				),
				'map_meta_cap'     => true,
				'delete_with_user' => false,
			)
		);

		// Registered to declare it (ADR 0001), and kept out of REST meta: only this class reads and
		// writes it, and Session_Rest's fields carry it, the private note only for editing.
		foreach ( array( ...array_values( self::META_KEYS ), self::TIME_ZONE_KEY, self::TITLE_GIVEN_KEY ) as $meta_key ) {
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
	 * Adds a draft session.
	 *
	 * @param array<string, mixed> $fields The session's fields: local_date, start_time, end_time and
	 *                                     utc_offset (left out or '' to take it from the site's time
	 *                                     zone), location (a term ID or a name, found or added, or
	 *                                     null for none), title, story, private_note, cover (a
	 *                                     photo's attachment ID, or 0 to fall back, see
	 *                                     Public_View::session_cover()).
	 * @return int|\WP_Error The new session's ID, or why it couldn't be added.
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
			) + self::story_given( $fields ),
			true
		);
	}

	/**
	 * Changes a session's fields.
	 *
	 * @param int                  $session_id The session's ID.
	 * @param array<string, mixed> $changes    The fields that change, as create() takes them.
	 * @return true|\WP_Error True once they're saved, or why they couldn't be.
	 */
	public static function update( int $session_id, array $changes ): true|\WP_Error {
		if ( self::POST_TYPE !== get_post_type( $session_id ) ) {
			return self::no_such_session();
		}

		$valid = self::validate( $changes );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		$missing = 'publish' === get_post_status( $session_id ) ? self::missing_to_publish( $session_id, $changes ) : array();
		if ( $missing ) {
			return self::publish_refusal( $missing );
		}

		self::declare_changes( $session_id, $changes );
		$result = wp_update_post( array( 'ID' => $session_id ) + self::story_given( $changes ), true );

		return is_wp_error( $result ) ? $result : true;
	}

	/**
	 * Publishes a session.
	 *
	 * @param int $session_id The session's ID.
	 * @return true|\WP_Error True once it's published, or why it can't be.
	 */
	public static function publish( int $session_id ): true|\WP_Error {
		$missing = self::missing_to_publish( $session_id );
		if ( $missing ) {
			return self::publish_refusal( $missing );
		}

		$result = wp_update_post(
			array(
				'ID'          => $session_id,
				'post_status' => 'publish',
			),
			true
		);

		return is_wp_error( $result ) ? $result : true;
	}

	/**
	 * Whether a session is unpublished, waiting to be published: a draft or pending review. A
	 * session in the Trash has let go of its catches (see let_go_of_catches()).
	 *
	 * @param int $session_id The session's ID, or 0 for none.
	 * @return bool Whether it's a session, and unpublished.
	 */
	public static function is_unpublished( int $session_id ): bool {
		// get_post_type( 0 ) would read the global post.
		return $session_id && self::POST_TYPE === get_post_type( $session_id ) && in_array( get_post_status( $session_id ), self::UNPUBLISHED, true );
	}

	/**
	 * Groups catches into a new draft session, which takes its date, times, offset and location from
	 * them (see add_catches()). A catch already in another session moves to the new one.
	 *
	 * @param int[] $catch_ids The catches' IDs.
	 * @return int|\WP_Error The new session's ID, or why the catches couldn't be grouped.
	 */
	public static function group( array $catch_ids ): int|\WP_Error {
		$refused = self::refuse_unless_catches( $catch_ids );
		if ( $refused ) {
			return $refused;
		}

		$session_id = self::create( array() );
		if ( is_wp_error( $session_id ) ) {
			return $session_id;
		}
		$added = self::add_catches( $session_id, $catch_ids );

		return is_wp_error( $added ) ? $added : $session_id;
	}

	/**
	 * Adds catches to a session. The session takes its date and times from its catches: a session
	 * with no date takes the first catch's, and its start and end widen to cover the catches made on
	 * its date or, for its end, up to a day after its start. A session with no offset given or no
	 * location takes those of its first catch that has them. A catch on another day joins it all the
	 * same, and is warned about (see is_outside_times()).
	 *
	 * @param int   $session_id The session's ID.
	 * @param int[] $catch_ids  The catches' IDs.
	 * @return true|\WP_Error True once they're added, or why they couldn't be.
	 */
	public static function add_catches( int $session_id, array $catch_ids ): true|\WP_Error {
		if ( self::POST_TYPE !== get_post_type( $session_id ) || 'trash' === get_post_status( $session_id ) ) {
			return self::no_such_session();
		}
		$refused = self::refuse_unless_catches( $catch_ids );
		if ( $refused ) {
			return $refused;
		}

		foreach ( $catch_ids as $catch_id ) {
			$joined = Catches::update( $catch_id, array( 'session' => $session_id ) );
			if ( is_wp_error( $joined ) ) {
				return $joined;
			}
		}

		$taken = self::taken_from_catches( self::get( $session_id ) );

		return $taken ? self::update( $session_id, $taken ) : true;
	}

	/**
	 * Why a list of catches can't be grouped: it's empty, or holds something that isn't a catch
	 * outside the Trash.
	 *
	 * @param int[] $catch_ids The catches' IDs.
	 * @return \WP_Error|null Why, or null if they can be.
	 */
	private static function refuse_unless_catches( array $catch_ids ): ?\WP_Error {
		$not_catches = array_filter( $catch_ids, static fn( mixed $id ): bool => ! is_int( $id ) || Catches::POST_TYPE !== get_post_type( $id ) || 'trash' === get_post_status( $id ) );
		if ( $catch_ids && ! $not_catches ) {
			return null;
		}

		return new \WP_Error( 'creel_not_catches', __( 'Only catches outside the Trash can be grouped into a fishing session.', 'creel' ), array( 'status' => 400 ) );
	}

	/**
	 * What a session takes from its catches (see add_catches()).
	 *
	 * @param Session_Fields $session The session's fields.
	 * @return array<string, mixed> The fields that change, as update() takes them.
	 */
	private static function taken_from_catches( Session_Fields $session ): array {
		$catches = array_filter( array_map( array( Catches::class, 'get' ), $session->catches ) );
		$dated   = array_values( array_filter( $catches, static fn( Catch_Fields $fields ): bool => '' !== $fields->local_date ) );
		$changes = array();

		$first_location = $session->location ? null : self::first_catch_location( $session );
		if ( $first_location ) {
			$changes['location'] = $first_location->term_id;
		}
		if ( ! $dated ) {
			return $changes;
		}

		$date = $session->local_date;
		if ( '' === $date ) {
			$date                  = $dated[0]->local_date;
			$changes['local_date'] = $date;
		}
		if ( ! $session->utc_offset_given ) {
			foreach ( $dated as $catch ) {
				if ( $catch->utc_offset_given ) {
					$changes['utc_offset'] = $catch->utc_offset;
					break;
				}
			}
		}

		// Times as minutes after midnight on the session's date: one on the next day is 1440 more.
		$caught = array();
		foreach ( $dated as $catch ) {
			if ( '' !== $catch->local_time && in_array( $catch->local_date, array( $date, self::next_day( $date ) ), true ) ) {
				$caught[] = self::minutes( $catch->local_time ) + ( $catch->local_date === $date ? 0 : 1440 );
			}
		}

		$start = '' !== $session->start_time ? self::minutes( $session->start_time ) : null;
		foreach ( $caught as $minutes ) {
			if ( $minutes < 1440 ) {
				$start = min( $start ?? $minutes, $minutes );
			}
		}
		$end = null;
		if ( '' !== $session->end_time ) {
			$end = self::minutes( $session->end_time ) + ( null !== $start && $session->end_time < $session->start_time ? 1440 : 0 );
		}
		foreach ( $caught as $minutes ) {
			// An end can fall on the next day only before the start comes round again.
			if ( $minutes < 1440 || ( null !== $start && $minutes < $start + 1440 ) ) {
				$end = max( $end ?? $minutes, $minutes );
			}
		}

		foreach ( array(
			'start_time' => $start,
			'end_time'   => $end,
		) as $field => $minutes ) {
			$time = null === $minutes ? '' : sprintf( '%02d:%02d', intdiv( $minutes % 1440, 60 ), $minutes % 60 );
			if ( $time !== $session->{$field} ) {
				$changes[ $field ] = $time;
			}
		}

		return $changes;
	}

	/**
	 * A time of day as minutes after midnight.
	 *
	 * @param string $time The time, as HH:MM or HH:MM:SS.
	 */
	private static function minutes( string $time ): int {
		return (int) substr( $time, 0, 2 ) * 60 + (int) substr( $time, 3, 2 );
	}

	/**
	 * Reads a session's stored fields.
	 *
	 * @param int $session_id The session's ID.
	 * @return Session_Fields|null Its fields, or null if there's no such session.
	 */
	public static function get( int $session_id ): ?Session_Fields {
		if ( self::POST_TYPE !== get_post_type( $session_id ) ) {
			return null;
		}

		$local_date = (string) get_post_meta( $session_id, self::META_KEYS['local_date'], true );
		$start_time = (string) get_post_meta( $session_id, self::META_KEYS['start_time'], true );
		$given      = (string) get_post_meta( $session_id, self::META_KEYS['utc_offset'], true );
		$time_zone  = (string) get_post_meta( $session_id, self::TIME_ZONE_KEY, true );
		$time_zone  = '' !== $time_zone ? $time_zone : wp_timezone_string();

		$utc_offset = $given;
		if ( '' === $utc_offset && '' !== $local_date ) {
			$utc_offset = Local_Time::zone_offset( $time_zone, $local_date, $start_time );
		}

		$locations = wp_get_object_terms( $session_id, Locations::TAXONOMY );

		return new Session_Fields(
			local_date: $local_date,
			start_time: $start_time,
			end_time: (string) get_post_meta( $session_id, self::META_KEYS['end_time'], true ),
			utc_offset: $utc_offset,
			utc_offset_given: '' !== $given,
			time_zone: $time_zone,
			title: (string) get_post_field( 'post_title', $session_id, 'raw' ),
			title_given: '1' === get_post_meta( $session_id, self::TITLE_GIVEN_KEY, true ),
			story: (string) get_post_field( 'post_content', $session_id, 'raw' ),
			location: is_array( $locations ) && $locations ? reset( $locations ) : null,
			catches: Catches::in_session( $session_id ),
			media: self::stored_media( $session_id ),
			// As picked: get_post_thumbnail_id() gives the cover it falls back to.
			cover: (int) get_post_meta( $session_id, '_thumbnail_id', true ),
		);
	}

	/**
	 * Adds a file that has arrived to a session's media, after its others. The file must be an
	 * attachment whose parent is the session, or has no parent yet, when the session becomes it. A
	 * file fills in nothing on a session.
	 *
	 * @param int $session_id    The session's ID.
	 * @param int $attachment_id The file's attachment ID.
	 * @return array<string, mixed>|\WP_Error The fields the file filled in (none), or why it
	 *                                        couldn't be added.
	 */
	public static function add_file( int $session_id, int $attachment_id ): array|\WP_Error {
		$fields = self::get( $session_id );
		if ( ! $fields ) {
			return self::no_such_session();
		}

		// The session wp-admin makes as Add New opens becomes a draft once it holds a file, as
		// WordPress keeps a new post as a draft once something's typed into it.
		if ( 'auto-draft' === get_post_status( $session_id ) ) {
			$drafted = wp_update_post(
				array(
					'ID'          => $session_id,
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
					'post_parent' => $session_id,
				)
			);
		}
		update_post_meta( $session_id, self::MEDIA_KEY, implode( ',', array( ...$fields->media, $attachment_id ) ) );

		return array();
	}

	/**
	 * Links a session an import has just written to the files it was linked to on the old site, by
	 * their IDs here: its files, in the order they arrived, the cover picked and the photos placed
	 * in its story. One that didn't come across is let go.
	 *
	 * @param int          $session_id The session's ID.
	 * @param Imported_Ids $ids        Where the import put the old site's records.
	 */
	public static function after_import( int $session_id, Imported_Ids $ids ): void {
		global $wpdb;

		$story = (string) get_post_field( 'post_content', $session_id, 'raw' );
		$fixed = Story_Files::after_import( $story, $ids );
		if ( $fixed !== $story ) {
			// Straight to the database, as the importer's own fixes are: the session isn't edited.
			$wpdb->update( $wpdb->posts, array( 'post_content' => $fixed ), array( 'ID' => $session_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Cleared from the cache next.
			clean_post_cache( $session_id );
		}

		$media = $ids->posts( array_map( 'intval', explode( ',', (string) get_post_meta( $session_id, self::MEDIA_KEY, true ) ) ) );
		if ( $media ) {
			update_post_meta( $session_id, self::MEDIA_KEY, implode( ',', $media ) );
		} else {
			delete_post_meta( $session_id, self::MEDIA_KEY );
		}

		$cover = $ids->featured_image( $session_id );
		if ( $cover ) {
			set_post_thumbnail( $session_id, $cover );
		} else {
			delete_post_thumbnail( $session_id );
		}
	}

	/**
	 * The session a file belongs to.
	 *
	 * @param int $attachment_id The file's attachment ID.
	 * @return int The session's ID, or 0 if the file isn't a session's.
	 */
	public static function session_of_file( int $attachment_id ): int {
		$parent = (int) wp_get_post_parent_id( $attachment_id );

		return $parent && self::POST_TYPE === get_post_type( $parent ) ? $parent : 0;
	}

	/**
	 * A session's files as stored, leaving out any that are no longer its own.
	 *
	 * @param int $session_id The session's ID.
	 * @return int[] Their attachment IDs.
	 */
	private static function stored_media( int $session_id ): array {
		$stored = array_map( 'intval', explode( ',', (string) get_post_meta( $session_id, self::MEDIA_KEY, true ) ) );

		return array_values(
			array_unique(
				array_filter(
					$stored,
					static fn( int $attachment_id ): bool => $attachment_id > 0 && 'attachment' === get_post_type( $attachment_id ) && wp_get_post_parent_id( $attachment_id ) === $session_id
				)
			)
		);
	}

	/**
	 * The files the angler most likely places in a session's story: the session's own, however they
	 * were uploaded, newest first, then its catches' photos and videos, in the order the catches
	 * were caught and each catch's own order. A catch's file stays its catch's when it's placed.
	 *
	 * @param int $session_id The session's ID.
	 * @return int[] Their attachment IDs, or none if there's no such session.
	 */
	public static function files_to_place( int $session_id ): array {
		$fields = self::get( $session_id );
		if ( ! $fields ) {
			return array();
		}

		$own        = get_children(
			array(
				'post_parent' => $session_id,
				'post_type'   => 'attachment',
				'post_status' => 'any',
				'fields'      => 'ids',
				'orderby'     => array(
					'date' => 'DESC',
					'ID'   => 'DESC',
				),
			)
		);
		$of_catches = array_map( static fn( int $catch_id ): array => Catches::get( $catch_id )->media, $fields->catches );

		return array_values( array_map( 'intval', array_merge( $own, ...$of_catches ) ) );
	}

	/**
	 * Deletes every fishing session for good, whatever its status, the Trash included, with its
	 * comments and likes, as creel is deleted with its data. Its files stay in the Media Library.
	 * Its catches are deleted first (Catches::delete_all()).
	 */
	public static function delete_all(): void {
		$session_ids = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => array_values( get_post_stati() ),
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		foreach ( $session_ids as $session_id ) {
			Catches::let_go_of_files( $session_id );
			wp_delete_post( $session_id, true );
		}
	}

	/**
	 * How many fishing sessions the journal holds, whatever their status, the Trash included. A
	 * new session that Add New hasn't saved yet isn't one.
	 *
	 * @return int The number.
	 */
	public static function count_all(): int {
		$counts = (array) wp_count_posts( self::POST_TYPE );
		unset( $counts['auto-draft'] );

		return (int) array_sum( $counts );
	}

	/**
	 * Sessions' dates, their start dates, read at once.
	 *
	 * @param int[] $session_ids The sessions' IDs.
	 * @return array<int, string> Each one's date, as YYYY-MM-DD, or '' for none, by its ID.
	 */
	public static function local_dates( array $session_ids ): array {
		update_meta_cache( 'post', $session_ids );
		$dates = array();
		foreach ( $session_ids as $session_id ) {
			$dates[ $session_id ] = (string) get_post_meta( $session_id, self::META_KEYS['local_date'], true );
		}

		return $dates;
	}

	/**
	 * Every session but those in the Trash, newest first, each read at once with its meta.
	 *
	 * @return int[] Their IDs.
	 */
	public static function newest_first(): array {
		return array_map(
			static fn( \WP_Post $session ): int => $session->ID,
			get_posts(
				array(
					'post_type'      => self::POST_TYPE,
					'post_status'    => array( 'publish', 'future', 'draft', 'pending', 'private' ),
					'posts_per_page' => -1,
					'no_found_rows'  => true,
					'orderby'        => array(
						'date' => 'DESC',
						'ID'   => 'DESC',
					),
				)
			)
		);
	}

	/**
	 * The sessions dated between two dates, newest first, but for those in the Trash.
	 *
	 * @param string $from The first date, as YYYY-MM-DD.
	 * @param string $to   The last date, as YYYY-MM-DD.
	 * @return int[] Their IDs.
	 */
	public static function dated_between( string $from, string $to ): array {
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'      => self::POST_TYPE,
					'post_status'    => array( 'publish', 'future', 'draft', 'pending', 'private' ),
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
					'orderby'        => array(
						'date' => 'DESC',
						'ID'   => 'DESC',
					),
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- The few sessions around one page of the catch list.
					'meta_query'     => array(
						array(
							'key'     => self::META_KEYS['local_date'],
							'value'   => array( $from, $to ),
							'compare' => 'BETWEEN',
							'type'    => 'DATE',
						),
					),
				)
			)
		);
	}

	/**
	 * When a session ran: from its start, or the start of its date, to its end, or the end of its
	 * date. An end before the start is on the next day.
	 *
	 * @param Session_Fields $fields The session's fields.
	 * @return array{0: \DateTimeImmutable, 1: \DateTimeImmutable}|null From and to, or null for a
	 *                                                                   session with no date.
	 */
	public static function times( Session_Fields $fields ): ?array {
		if ( '' === $fields->local_date ) {
			return null;
		}

		$from = Local_Time::moment( $fields->local_date, '' !== $fields->start_time ? $fields->start_time : '00:00', $fields->utc_offset, $fields->time_zone );
		if ( '' === $fields->end_time ) {
			return array( $from, Local_Time::moment( self::next_day( $fields->local_date ), '00:00', $fields->utc_offset, $fields->time_zone ) );
		}

		$overnight = '' !== $fields->start_time && $fields->end_time < $fields->start_time;

		return array( $from, Local_Time::moment( $overnight ? self::next_day( $fields->local_date ) : $fields->local_date, $fields->end_time, $fields->utc_offset, $fields->time_zone ) );
	}

	/**
	 * Whether a catch was made outside its session's times (see times()). A catch with no time of
	 * day is outside only if none of its date falls within them. The angler is warned, never stopped.
	 *
	 * @param int $catch_id The catch's ID.
	 * @return bool False also for a catch with no session or no date, or a session with no date.
	 */
	public static function is_outside_times( int $catch_id ): bool {
		$catch   = Catches::get( $catch_id );
		$session = $catch && $catch->session ? self::get( $catch->session ) : null;
		$times   = $session ? self::times( $session ) : null;
		if ( ! $times || '' === $catch->local_date ) {
			return false;
		}

		list( $from, $to ) = $times;
		if ( '' !== $catch->local_time ) {
			$caught = Local_Time::moment( $catch->local_date, $catch->local_time, $catch->utc_offset, $catch->time_zone );

			return $caught < $from || $caught > $to;
		}

		$day_starts = Local_Time::moment( $catch->local_date, '00:00', $catch->utc_offset, $catch->time_zone );
		$day_ends   = Local_Time::moment( self::next_day( $catch->local_date ), '00:00', $catch->utc_offset, $catch->time_zone );

		return $day_ends <= $from || $day_starts >= $to;
	}

	/**
	 * Gives a session with no location its first catch's (see first_catch_location()), as a catch
	 * joins it or its catches' locations change. A session that has a location keeps it.
	 *
	 * @param int $session_id The session's ID.
	 */
	public static function fill_in_location( int $session_id ): void {
		$fields   = self::get( $session_id );
		$location = $fields && ! $fields->location ? self::first_catch_location( $fields ) : null;
		if ( $location ) {
			self::update( $session_id, array( 'location' => $location->term_id ) );
		}
	}

	/**
	 * The location of a session's first catch that has one: what a session with no location of its
	 * own is filled in with. A catch Hidden by its own level is passed over, so the session never
	 * names where it was made.
	 *
	 * @param Session_Fields $session The session's fields.
	 * @return \WP_Term|null The location, or null if none of its catches has one.
	 */
	public static function first_catch_location( Session_Fields $session ): ?\WP_Term {
		foreach ( $session->catches as $catch_id ) {
			$catch = Catches::get( $catch_id );
			if ( $catch?->location && Privacy_Rules::HIDDEN !== $catch->privacy_level ) {
				return $catch->location;
			}
		}

		return null;
	}

	/**
	 * A session's private note: the angler's own, seen only in wp-admin. It's kept out of get(), so
	 * no page can show it by mistake.
	 *
	 * @param int $session_id The session's ID.
	 * @return string The note, or '' if there's none.
	 */
	public static function private_note( int $session_id ): string {
		return self::POST_TYPE === get_post_type( $session_id ) ? (string) get_post_meta( $session_id, self::META_KEYS['private_note'], true ) : '';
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
				'local_date'   => Local_Time::is_date( $value ) ? '' : __( 'A session\'s date must be a real date written as YYYY-MM-DD, or empty.', 'creel' ),
				'start_time'   => Local_Time::is_time( $value ) ? '' : __( 'A session\'s start must be a time of day written as HH:MM on a 24-hour clock, or empty.', 'creel' ),
				'end_time'     => Local_Time::is_time( $value ) ? '' : __( 'A session\'s end must be a time of day written as HH:MM on a 24-hour clock, or empty. An end before the start falls on the next day.', 'creel' ),
				'utc_offset'   => Local_Time::is_offset( $value ) ? '' : __( 'A session\'s UTC offset must be written as +HH:MM or -HH:MM, from -12:00 to +14:00, or empty.', 'creel' ),
				'location'     => self::is_location( $value ) ? '' : __( 'A session\'s location must be one of the locations, a name for a new one, or empty for none.', 'creel' ),
				'title'        => is_string( $value ) ? '' : __( 'A session\'s title must be text, or empty to make it from the location and date.', 'creel' ),
				'story'        => is_string( $value ) ? '' : __( 'A session\'s story must be text.', 'creel' ),
				'private_note' => is_string( $value ) ? '' : __( 'A session\'s private note must be text.', 'creel' ),
				'cover'        => 0 === $value || ( is_int( $value ) && wp_attachment_is_image( $value ) ) ? '' : __( 'A session\'s cover must be a photo in the Media Library, or 0 to fall back to the story\'s and the catches\' photos.', 'creel' ),
				/* translators: %s: the name of a field that doesn't exist. */
				default        => sprintf( __( 'Sessions have no field called %s.', 'creel' ), $field ),
			};

			if ( '' !== $message ) {
				return new \WP_Error(
					'creel_invalid_session_field',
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
	 * What a session lacks before it can be published: a date.
	 *
	 * @param int                  $session_id The session's ID, or 0 for a new session.
	 * @param array<string, mixed> $changes    Fields about to change, to check the session as it will be.
	 * @return string[] The missing fields: 'local_date' or none.
	 */
	public static function missing_to_publish( int $session_id, array $changes = array() ): array {
		return '' === self::fields_after( $session_id, $changes )['local_date'] ? array( 'local_date' ) : array();
	}

	/**
	 * Why a session can't be published, saying what it lacks.
	 *
	 * @param string[] $missing The missing fields, as missing_to_publish() gives them.
	 * @return \WP_Error An error whose data holds the missing fields and HTTP status 400.
	 */
	public static function publish_refusal( array $missing ): \WP_Error {
		return new \WP_Error(
			'creel_cannot_publish',
			__( 'A fishing session needs a date to be published.', 'creel' ),
			array(
				'status'  => 400,
				'missing' => $missing,
			)
		);
	}

	/**
	 * Declares the fields a screen or route is about to change, just before WordPress saves the session.
	 *
	 * @param int                  $session_id The session's ID, or 0 for a session WordPress is about to add.
	 * @param array<string, mixed> $changes    The fields that change, as create() takes them. The story
	 *                                         is the post's content, which WordPress writes itself.
	 */
	public static function declare_changes( int $session_id, array $changes ): void {
		unset( $changes['story'] );
		Declared_Changes::declare( self::POST_TYPE, $session_id, $changes );
	}

	/**
	 * Works out the post fields that follow from a session's fields, as WordPress saves it.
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
		$session_id = (int) ( $postarr['ID'] ?? 0 );

		$fields = self::fields_after( $session_id, $changes );

		// A session's date is when it was fished, so it's never scheduled to publish later.
		if ( 'future' === $data['post_status'] ) {
			$data['post_status'] = 'publish';
		}
		if ( 'publish' === $data['post_status'] && self::missing_to_publish( $session_id, $changes ) ) {
			$data['post_status'] = 'draft';
		}

		$data['post_title'] = wp_slash( $fields['title_given'] ? $fields['title'] : self::made_title( $fields ) );

		if ( '' !== $fields['local_date'] ) {
			// WordPress's date is the session's start, so sessions sort by when they were fished.
			$start                 = Local_Time::moment( $fields['local_date'], $fields['start_time'], $fields['utc_offset'], $fields['time_zone'] );
			$data['post_date']     = $start->setTimezone( wp_timezone() )->format( 'Y-m-d H:i:s' );
			$data['post_date_gmt'] = $start->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
			$data['post_name']     = self::address_slug( $fields['local_date'], $data['post_name'], $session_id, $data['post_status'] );
		} else {
			// WordPress makes a slug from the title when asked to publish. A session without its date
			// keeps the address it had instead, so a title never becomes an old address.
			$data['post_name'] = $session_id ? get_post_field( 'post_name', $session_id, 'raw' ) : '';
		}

		return $data;
	}

	/**
	 * Writes the declared fields once WordPress has saved the session's post. Hooked to
	 * save_post_creel_session.
	 *
	 * @param int $session_id The session's ID.
	 */
	public static function write_declared_changes( int $session_id ): void {
		$changes = Declared_Changes::hand_over( self::POST_TYPE );
		if ( null === $changes ) {
			return;
		}

		foreach ( self::META_KEYS as $field => $meta_key ) {
			if ( ! array_key_exists( $field, $changes ) ) {
				continue;
			}
			$value = 'private_note' === $field ? Plain_Text::as_kept( $changes[ $field ] ) : (string) $changes[ $field ];
			if ( '' === $value ) {
				delete_post_meta( $session_id, $meta_key );
			} else {
				update_post_meta( $session_id, $meta_key, wp_slash( $value ) );
			}
		}

		if ( array_key_exists( 'title', $changes ) ) {
			if ( '' !== trim( $changes['title'] ) ) {
				update_post_meta( $session_id, self::TITLE_GIVEN_KEY, '1' );
			} else {
				delete_post_meta( $session_id, self::TITLE_GIVEN_KEY );
			}
		}

		if ( array_key_exists( 'location', $changes ) ) {
			$location = is_string( $changes['location'] ) ? trim( $changes['location'] ) : $changes['location'];
			wp_set_object_terms( $session_id, $location ? array( $location ) : array(), Locations::TAXONOMY );
		}

		if ( array_key_exists( 'cover', $changes ) ) {
			if ( $changes['cover'] ) {
				set_post_thumbnail( $session_id, $changes['cover'] );
			} else {
				delete_post_thumbnail( $session_id );
			}
		}

		// A dated session keeps the site's time zone as it was, so it stays put if that changes later.
		if ( '' !== (string) get_post_meta( $session_id, self::META_KEYS['local_date'], true )
			&& '' === (string) get_post_meta( $session_id, self::TIME_ZONE_KEY, true ) ) {
			update_post_meta( $session_id, self::TIME_ZONE_KEY, wp_timezone_string() );
		}
	}

	/**
	 * Makes again the titles made from location and date, such as after a location is renamed or
	 * becomes Hidden, or the site's default level changes. Given titles stay. Only the titles change,
	 * so the sessions' modified dates and save hooks are left alone. Sessions in the Trash get theirs
	 * as they're restored. Hooked to edited_creel_location, for a location renamed anywhere, such as
	 * on the Locations screen.
	 *
	 * @param int|null $location_id Only the sessions at this location, or null for every session.
	 */
	public static function remake_titles( ?int $location_id = null ): void {
		global $wpdb;

		$query = array(
			'post_type'      => self::POST_TYPE,
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Run only when a location or the site's default level changes.
			'meta_query'     => array(
				array(
					'key'     => self::TITLE_GIVEN_KEY,
					'compare' => 'NOT EXISTS',
				),
			),
		);
		if ( null !== $location_id ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- As above.
			$query['tax_query'] = array(
				array(
					'taxonomy' => Locations::TAXONOMY,
					'terms'    => $location_id,
				),
			);
		}

		foreach ( get_posts( $query ) as $session_id ) {
			$title = self::made_title( self::fields_after( $session_id, array() ) );
			if ( get_post_field( 'post_title', $session_id, 'raw' ) !== $title ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Only the title changes; the cache is cleared next.
				$wpdb->update( $wpdb->posts, array( 'post_title' => $title ), array( 'ID' => $session_id ) );
				clean_post_cache( $session_id );
			}
		}
	}

	/**
	 * Leaves a session's catches on their own as the session goes to the Trash or is deleted for
	 * good, so restoring it brings back no catches. Hooked to wp_trash_post and before_delete_post.
	 *
	 * @param int $post_id The post being trashed or deleted.
	 */
	public static function let_go_of_catches( int $post_id ): void {
		if ( self::POST_TYPE === get_post_type( $post_id ) ) {
			Catches::leave_session( $post_id );
		}
	}

	/**
	 * Takes a photo or video out of every session's story that places it, as its file is deleted
	 * for good, wherever that happens, such as with its catch (see Story_Files). A catch that's only
	 * unpublished or in the Trash leaves its files where they were placed. Only the stories change,
	 * so the sessions' modified dates and save hooks are left alone. Hooked to delete_attachment.
	 *
	 * @param int $attachment_id The file's attachment ID.
	 */
	public static function let_go_of_file( int $attachment_id ): void {
		global $wpdb;

		$is_photo = wp_attachment_is_image( $attachment_id );
		$address  = (string) wp_get_attachment_url( $attachment_id );
		if ( ! $is_photo && ( ! wp_attachment_is( 'video', $attachment_id ) || '' === $address ) ) {
			return;
		}

		// The stories that may place it, found as Story_Files reads them, before it looks closer.
		$named_as = $is_photo ? 'wp-image-' . $attachment_id : wp_basename( $address );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Once for each file deleted; no query takes a story's text.
		$session_ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_content LIKE %s", self::POST_TYPE, '%' . $wpdb->esc_like( $named_as ) . '%' ) );
		foreach ( array_map( 'intval', $session_ids ) as $session_id ) {
			$story   = (string) get_post_field( 'post_content', $session_id, 'raw' );
			$without = $is_photo ? Story_Files::without_photo( $story, $attachment_id ) : Story_Files::without_video( $story, $address );
			if ( $without !== $story ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Only the story changes; the cache is cleared next.
				$wpdb->update( $wpdb->posts, array( 'post_content' => $without ), array( 'ID' => $session_id ) );
				clean_post_cache( $session_id );
			}
		}
	}

	/**
	 * Moves a session to another location, as merging locations does, whatever its status, trashed
	 * included. Unlike update(), it doesn't save the session's post, so its title is made again
	 * after (see remake_titles()).
	 *
	 * @param int $session_id  The session's ID.
	 * @param int $location_id The location's term ID.
	 */
	public static function move_to_location( int $session_id, int $location_id ): void {
		wp_set_object_terms( $session_id, array( $location_id ), Locations::TAXONOMY );
		clean_post_cache( $session_id );
	}

	/**
	 * The story a create() or update() was given, as WordPress takes it with the post, so it's
	 * filtered as any post's content is.
	 *
	 * @param array<string, mixed> $fields The fields given.
	 * @return array<string, string> The post's content, or nothing.
	 */
	private static function story_given( array $fields ): array {
		return array_key_exists( 'story', $fields ) ? array( 'post_content' => $fields['story'] ) : array();
	}

	/**
	 * A session's fields as they'll be once the given changes are saved.
	 *
	 * @param int                  $session_id The session's ID, or 0 for a new session.
	 * @param array<string, mixed> $changes    The fields that change.
	 * @return array{local_date: string, start_time: string, utc_offset: string, time_zone: string, location: array{name: string, hidden: bool}|null, title: string, title_given: bool}
	 *         The offset is the one given for the session, or '' to take it from the time zone. The
	 *         title is the one given, if title_given says it was.
	 */
	private static function fields_after( int $session_id, array $changes ): array {
		$stored = $session_id ? self::get( $session_id ) : null;

		return array(
			'local_date'  => (string) ( $changes['local_date'] ?? $stored?->local_date ?? '' ),
			'start_time'  => (string) ( $changes['start_time'] ?? $stored?->start_time ?? '' ),
			'utc_offset'  => (string) ( $changes['utc_offset'] ?? ( $stored?->utc_offset_given ? $stored->utc_offset : '' ) ),
			'time_zone'   => $stored ? $stored->time_zone : wp_timezone_string(),
			'location'    => self::location_given( array_key_exists( 'location', $changes ) ? $changes['location'] : $stored?->location?->term_id ),
			'title'       => array_key_exists( 'title', $changes ) ? trim( $changes['title'] ) : (string) $stored?->title,
			'title_given' => array_key_exists( 'title', $changes ) ? '' !== trim( $changes['title'] ) : (bool) $stored?->title_given,
		);
	}

	/**
	 * The location a session is given, by its name and whether it's Hidden: an existing location's
	 * (by its term ID or name), or those a new location of that name will have.
	 *
	 * @param int|string|null $location A location's term ID or name, or null or '' for none.
	 * @return array{name: string, hidden: bool}|null The location, or null for none.
	 */
	private static function location_given( int|string|null $location ): ?array {
		if ( is_string( $location ) ) {
			$location = trim( $location );
		}
		if ( ! $location ) {
			return null;
		}

		$found = is_int( $location ) ? $location : term_exists( $location, Locations::TAXONOMY );
		$term  = $found ? get_term( is_array( $found ) ? (int) $found['term_id'] : (int) $found, Locations::TAXONOMY ) : null;
		if ( $term instanceof \WP_Term ) {
			return array(
				'name'   => Locations::plain_name( $term ),
				'hidden' => Privacy_Rules::HIDDEN === Locations::level_in_effect( $term->term_id ),
			);
		}

		return is_string( $location )
			? array(
				'name'   => $location,
				'hidden' => Privacy_Rules::HIDDEN === Settings::privacy()->default_level,
			)
			: null;
	}

	/**
	 * The title made from a session's location and date, such as "Milwaukee River · 11 Dec 2026".
	 * A Hidden location is never named.
	 *
	 * @param array{local_date: string, location: array{name: string, hidden: bool}|null} $fields The session's fields.
	 */
	private static function made_title( array $fields ): string {
		$date = '' !== $fields['local_date']
			/* translators: How a fishing session's date is written in the title made for it, such as 11 Dec 2026. See https://www.php.net/manual/datetime.format.php */
			? wp_date( _x( 'j M Y', 'session title date', 'creel' ), strtotime( $fields['local_date'] . ' 12:00 UTC' ), new \DateTimeZone( 'UTC' ) )
			: '';
		$place = $fields['location'] && ! $fields['location']['hidden'] ? $fields['location']['name'] : '';

		if ( '' === $place || '' === $date ) {
			return '' !== $place ? $place : $date;
		}

		/* translators: 1: a location, such as Milwaukee River. 2: the session's date, such as 11 Dec 2026. */
		return sprintf( __( '%1$s · %2$s', 'creel' ), $place, $date );
	}

	/**
	 * A session's address slug: its date, with -2, -3… for more sessions on the same day. A slug that
	 * already fits is kept, so a session's -2 never changes on its own. A draft that has none gets
	 * none until it's published: WordPress doesn't keep drafts' slugs apart, and a draft named like a
	 * published session would take that session's address.
	 *
	 * @param string $local_date The session's date, as YYYY-MM-DD.
	 * @param string $current    The slug WordPress would save.
	 * @param int    $session_id The session's ID, or 0 for a new session.
	 * @param string $status     The status WordPress is saving.
	 */
	private static function address_slug( string $local_date, string $current, int $session_id, string $status ): string {
		if ( preg_match( '/^' . preg_quote( $local_date, '/' ) . '(-[0-9]+)?$/', $current ) ) {
			return $current;
		}
		if ( in_array( $status, self::UNPUBLISHED, true ) ) {
			return '';
		}

		return wp_unique_post_slug( $local_date, $session_id, $status, self::POST_TYPE, 0 );
	}

	/**
	 * The date after a date.
	 *
	 * @param string $local_date The date, as YYYY-MM-DD.
	 */
	private static function next_day( string $local_date ): string {
		return ( new \DateTimeImmutable( $local_date ) )->modify( '+1 day' )->format( 'Y-m-d' );
	}

	/**
	 * Whether a value can be a session's location: an existing location's term ID, a name, or null
	 * or '' for none.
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
	 * Why a session can't be read or changed when there's no such session.
	 */
	private static function no_such_session(): \WP_Error {
		return new \WP_Error( 'creel_no_such_session', __( 'There is no such fishing session.', 'creel' ), array( 'status' => 404 ) );
	}
}
