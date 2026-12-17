<?php
/**
 * Record_Visibility class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * A catch's or fishing session's visibility: a draft or published, never WordPress's Password
 * protected or Private. A privacy level is how a catch keeps where it was made to itself, and a
 * draft is how a record stays off the site.
 *
 * WordPress offers both on its edit screens and REST routes, and creel's blocks would show a
 * password-protected record to anyone. So creel doesn't offer them, refuses them through REST, and
 * keeps a record given either a draft with no password however else it's saved. A site can still
 * hold a locked one (a password or Private) from before, until its upgrade makes it a draft
 * (Record_Visibility_Upgrade_Step): meanwhile public outputs show nothing of it, whoever is
 * signed in.
 */
final class Record_Visibility {

	/**
	 * The post types that are a draft or published only.
	 */
	public const POST_TYPES = array( Catches::POST_TYPE, Sessions::POST_TYPE );

	/**
	 * The query var that has leave_locked_out_of_sql() leave locked records out of a list.
	 */
	private const LEAVE_LOCKED_OUT = 'creel_leave_locked_out';

	/**
	 * What a public query lists (what_it_lists()): catches or sessions only, them among other
	 * posts, or neither.
	 */
	private const ONLY_RECORDS     = 'only records';
	private const RECORDS_AND_MORE = 'records and more';
	private const NO_RECORDS       = 'no records';

	/**
	 * Keeps a catch or session given a password or Private a draft with no password, however it's
	 * saved: its edit screen, Quick Edit, bulk edit, REST, WP-CLI or an import. Hooked to
	 * wp_insert_post_data, before the data layers work out the post fields, so they see the draft.
	 *
	 * @param array<string, mixed> $data The post fields WordPress is about to save (slashed).
	 * @return array<string, mixed> The post fields to save.
	 */
	public static function keep_a_draft( array $data ): array {
		if ( ! in_array( $data['post_type'], self::POST_TYPES, true ) || ! self::is_locked( (string) $data['post_status'], (string) $data['post_password'] ) ) {
			return $data;
		}

		$data['post_status']   = self::unlocked_status( (string) $data['post_status'] );
		$data['post_password'] = '';

		return $data;
	}

	/**
	 * Refuses a REST save that gives a catch or session a password or Private, rather than keeping
	 * it a draft, so the caller learns why. The routes' save checks (Catch_Rest, Session_Rest) ask
	 * first, before they declare any change.
	 *
	 * @param \WP_REST_Request $request   The request.
	 * @param string           $post_type The record's post type.
	 * @return \WP_Error|null Why it's refused, or null if it isn't.
	 */
	public static function rest_refusal( \WP_REST_Request $request, string $post_type ): ?\WP_Error {
		if ( ! self::is_locked( (string) $request['status'], (string) $request['password'] ) ) {
			return null;
		}

		return new \WP_Error(
			'creel_draft_or_published',
			Catches::POST_TYPE === $post_type
				? __( 'A catch is a draft or published, with no password. Its privacy level keeps where it was made to itself.', 'creel' )
				: __( 'A fishing session is a draft or published, with no password.', 'creel' ),
			array( 'status' => 400 )
		);
	}

	/**
	 * Hides the Publish box's Visibility on a catch's or session's edit screen, and Quick Edit's
	 * Password and Private on their lists, which WordPress draws with no filter to leave them out.
	 * Hooked to admin_enqueue_scripts.
	 *
	 * @param string $hook_suffix The wp-admin screen being loaded, such as post.php.
	 */
	public static function hide_choices( string $hook_suffix ): void {
		$screen = get_current_screen();
		if ( ! in_array( $hook_suffix, array( 'post.php', 'post-new.php', 'edit.php' ), true ) || ! $screen || ! in_array( $screen->post_type, self::POST_TYPES, true ) ) {
			return;
		}

		wp_add_inline_style( 'common', '#visibility, .inline-edit-row .inline-edit-group:has(.inline-edit-private) { display: none; }' );
	}

	/**
	 * Leaves Private out of the statuses Bulk Edit offers catches and sessions. Hooked to
	 * quick_edit_statuses.
	 *
	 * @param array<string, string> $statuses  The statuses offered, their labels by value.
	 * @param string                $post_type The post type listed.
	 * @return array<string, string> The statuses to offer.
	 */
	public static function leave_out_private( array $statuses, string $post_type ): array {
		if ( in_array( $post_type, self::POST_TYPES, true ) ) {
			unset( $statuses['private'] );
		}

		return $statuses;
	}

	/**
	 * Gives a published catch or session that has a password the status of a draft wherever a
	 * public output asks. WordPress then shows its page only to its editors, creel's blocks show
	 * nothing of it, and its files' pages, which take its status, are hidden too. A Private one is
	 * already. Hooked to get_post_status.
	 *
	 * @param string   $status The status WordPress gives the post.
	 * @param \WP_Post $post   The post.
	 * @return string The status to give it.
	 */
	public static function status_in_public( string $status, \WP_Post $post ): string {
		if ( 'publish' !== $status || '' === $post->post_password || ! in_array( $post->post_type, self::POST_TYPES, true ) || ! Public_View::is_public_output() ) {
			return $status;
		}

		return 'draft';
	}

	/**
	 * Leaves locked catches and sessions out of a public output's lists of them (see
	 * status_in_public()), whoever is signed in: the Catches and Sessions pages, Query Loops,
	 * sitemaps and creel's own lists. A record's own page shows as a draft's does. Hooked to
	 * pre_get_posts, after creel's main feed adds sessions (Feeds).
	 *
	 * @param \WP_Query $query The query, about to run.
	 */
	public static function leave_locked_out_of_lists( \WP_Query $query ): void {
		if ( $query->is_singular() || ! Public_View::is_public_output() ) {
			return;
		}

		$lists = self::what_it_lists( $query );
		if ( self::ONLY_RECORDS === $lists ) {
			$query->set( 'has_password', false );
			if ( ! $query->get( 'post_status' ) ) {
				$query->set( 'post_status', 'publish' );
			}
		} elseif ( self::RECORDS_AND_MORE === $lists ) {
			// The rest, such as posts, keep WordPress's own Visibility: see leave_locked_out_of_sql().
			$query->set( self::LEAVE_LOCKED_OUT, true );
		}
	}

	/**
	 * Leaves locked catches and sessions out of a public list that holds other posts too, such as
	 * the main feed or a search, and leaves the others as they are. Hooked to posts_where.
	 *
	 * @param string    $where The query's WHERE clause.
	 * @param \WP_Query $query The query.
	 * @return string The WHERE clause.
	 */
	public static function leave_locked_out_of_sql( string $where, \WP_Query $query ): string {
		return $query->get( self::LEAVE_LOCKED_OUT ) ? $where . self::unlocked_records_where() : $where;
	}

	/**
	 * Leaves the comments on locked catches and sessions out of a comments feed of many posts, such
	 * as the site's, which lists every published post's comments. A record's own comments feed is
	 * hidden with it (see status_in_public()). Hooked to comment_feed_where.
	 *
	 * @param string    $where The feed's WHERE clause.
	 * @param \WP_Query $query The feed's query.
	 * @return string The WHERE clause.
	 */
	public static function leave_locked_out_of_comment_feed( string $where, \WP_Query $query ): string {
		return ! $query->is_singular() && Public_View::is_public_output() ? $where . self::unlocked_records_where() : $where;
	}

	/**
	 * How many catches and sessions are locked, whatever their status, the Trash included.
	 */
	public static function count_locked(): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Counted once as the upgrade starts; the condition is self::locked_sql()'s.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type IN (%s, %s) AND " . self::locked_sql(), Catches::POST_TYPE, Sessions::POST_TYPE ) );
	}

	/**
	 * The next locked catches and sessions, by ID, whatever their status.
	 *
	 * @param int $after The last one's ID, or 0 to start.
	 * @param int $limit The most to give.
	 * @return int[] Their IDs, lowest first.
	 */
	public static function locked_after( int $after, int $limit ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Batches after the last one done, which WP_Query can't; the condition is self::locked_sql()'s.
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type IN (%s, %s) AND " . self::locked_sql() . ' AND ID > %d ORDER BY ID LIMIT %d', Catches::POST_TYPE, Sessions::POST_TYPE, $after, $limit ) );

		return array_map( 'intval', $ids );
	}

	/**
	 * Makes a locked catch or session a draft with no password, as creel keeps them now; one in the
	 * Trash stays there. Only its status and password are written: saving the whole record with
	 * no one signed in, as an upgrade runs, would pass its story and title through WordPress's HTML
	 * filter. WordPress's status hooks then run as on any save, so its species and location are
	 * counted again. A record that isn't locked is left as it is.
	 *
	 * @param int $record_id The record's ID.
	 * @throws \RuntimeException When it can't be saved.
	 */
	public static function make_draft( int $record_id ): void {
		global $wpdb;

		$record = get_post( $record_id );
		if ( ! $record || ! in_array( $record->post_type, self::POST_TYPES, true ) || ! self::is_locked( $record->post_status, $record->post_password ) ) {
			return;
		}

		$status   = self::unlocked_status( $record->post_status );
		$unlocked = array(
			'post_status'   => $status,
			'post_password' => '',
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Cleared from the cache next.
		if ( false === $wpdb->update( $wpdb->posts, $unlocked, array( 'ID' => $record_id ) ) ) {
			throw new \RuntimeException( esc_html__( 'It couldn\'t be saved as a draft.', 'creel' ) );
		}
		clean_post_cache( $record_id );
		if ( $status !== $record->post_status ) {
			wp_transition_post_status( $status, $record->post_status, get_post( $record_id ) );
		}
	}

	/**
	 * What a public query lists: catches or sessions only, as it names only their post types or a
	 * taxonomy only they have; them among other posts; or neither (see the constants).
	 *
	 * @param \WP_Query $query The query.
	 */
	private static function what_it_lists( \WP_Query $query ): string {
		$post_types = array_filter( (array) $query->get( 'post_type' ) );
		// A search names none until it runs, then searches every type.
		if ( in_array( 'any', $post_types, true ) || ( ! $post_types && $query->is_search() ) ) {
			return self::RECORDS_AND_MORE;
		}
		if ( $post_types ) {
			return match ( true ) {
				! array_diff( $post_types, self::POST_TYPES ) => self::ONLY_RECORDS,
				(bool) array_intersect( $post_types, self::POST_TYPES ) => self::RECORDS_AND_MORE,
				default => self::NO_RECORDS,
			};
		}

		$taxonomies = $query->tax_query instanceof \WP_Tax_Query ? array_keys( $query->tax_query->queried_terms ) : array();

		return $taxonomies && ! array_diff( $taxonomies, array( Species::TAXONOMY, Locations::TAXONOMY ) ) ? self::ONLY_RECORDS : self::NO_RECORDS;
	}

	/**
	 * The SQL that keeps only the posts that aren't locked catches or sessions.
	 */
	private static function unlocked_records_where(): string {
		global $wpdb;

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The condition is self::locked_sql()'s.
		return $wpdb->prepare( " AND ( {$wpdb->posts}.post_type NOT IN (%s, %s) OR NOT " . self::locked_sql( $wpdb->posts ) . ' )', Catches::POST_TYPE, Sessions::POST_TYPE );
	}

	/**
	 * The SQL condition is_locked() is: a password, or Private.
	 *
	 * @param string $table The posts table's name, when the query has others, or '' for none.
	 */
	private static function locked_sql( string $table = '' ): string {
		$column = '' === $table ? '' : "{$table}.";

		return "( {$column}post_password <> '' OR {$column}post_status = 'private' )";
	}

	/**
	 * Whether a post is locked, as WordPress's own Visibility locks it: Private, or a password.
	 *
	 * @param string $status   The post's status.
	 * @param string $password Its password, or '' for none.
	 */
	private static function is_locked( string $status, string $password ): bool {
		return 'private' === $status || '' !== $password;
	}

	/**
	 * The status a locked record keeps once it's unlocked: a draft if it was published, scheduled or
	 * Private, else its own, such as the Trash.
	 *
	 * @param string $status Its status.
	 */
	private static function unlocked_status( string $status ): string {
		return in_array( $status, array( 'publish', 'future', 'private' ), true ) ? 'draft' : $status;
	}
}
