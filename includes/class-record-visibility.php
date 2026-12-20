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
 * keeps a record given either a draft with no password however else it's saved.
 */
final class Record_Visibility {

	/**
	 * The post types that are a draft or published only.
	 */
	public const POST_TYPES = array( Catches::POST_TYPE, Sessions::POST_TYPE );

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
	 * A catch's or session's address slug: what it's named for, with -2, -3… for more records named
	 * alike. A slug that already fits is kept, so a record's -2 never changes on its own.
	 *
	 * WordPress keeps only published records' slugs apart, and a draft named like a published record
	 * would take that record's address. So a draft keeps a slug that fits only while no other record
	 * has it, such as one restored from the trash, and otherwise gets none until it's published.
	 *
	 * @param string $base      What the record is named for, such as walleye-2026-05-02 or 2026-05-02.
	 * @param string $current   The slug WordPress would save.
	 * @param int    $record_id The record's ID, or 0 for a new record.
	 * @param string $status    The status WordPress is saving.
	 * @param string $post_type The record's post type.
	 */
	public static function address_slug( string $base, string $current, int $record_id, string $status, string $post_type ): string {
		$fits = 1 === preg_match( '/^' . preg_quote( $base, '/' ) . '(-[0-9]+)?$/', $current );
		if ( ! in_array( $status, array( 'draft', 'pending' ), true ) ) {
			// WordPress has already kept a published record's slug apart from the rest.
			return $fits ? $current : wp_unique_post_slug( $base, $record_id, $status, $post_type, 0 );
		}

		// wp_unique_post_slug() checks a slug against the other records' only when it's to be published.
		return $fits && wp_unique_post_slug( $current, $record_id, 'publish', $post_type, 0 ) === $current ? $current : '';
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
