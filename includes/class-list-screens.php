<?php
/**
 * List_Screens class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * What wp-admin's lists of creel's records share: All Catches, All Sessions and the Gear list.
 * Edit always opens a record's editor, so there's no Quick Edit or Bulk Edit: changes to many
 * records come from each list's own bulk actions. All Catches and All Sessions share Allow
 * comments and Turn off comments. Each row's picture is a small square just before its title, and
 * at phone width one key line stays under the title.
 */
final class List_Screens {

	/**
	 * The post types whose lists these are.
	 */
	private const LISTED = array( Catches::POST_TYPE, Sessions::POST_TYPE, Gear::POST_TYPE );

	/**
	 * The post types whose lists allow comments in bulk or turn them off, with the permission to
	 * edit them.
	 */
	private const COMMENTED = array(
		Catches::POST_TYPE  => Permissions::EDIT_CATCHES,
		Sessions::POST_TYPE => Permissions::EDIT_SESSIONS,
	);

	/**
	 * The bulk action that allows comments on the records ticked.
	 */
	public const ALLOW_COMMENTS = 'creel_allow_comments';

	/**
	 * The bulk action that turns off comments on the records ticked.
	 */
	public const TURN_OFF_COMMENTS = 'creel_turn_off_comments';

	/**
	 * The query arguments that bring a list back after allowing comments or turning them off: the
	 * comment status set, open or closed, and on how many records.
	 */
	private const COMMENTS_SET = array(
		'status' => 'creel_comments_set',
		'count'  => 'creel_comments_count',
	);

	/**
	 * Takes Quick Edit off the lists, so Edit always opens the record's editor. Hooked to
	 * quick_edit_enabled_for_post_type.
	 *
	 * @param bool   $enabled   Whether the list offers Quick Edit.
	 * @param string $post_type The list's post type.
	 */
	public static function turn_off_quick_edit( bool $enabled, string $post_type ): bool {
		return in_array( $post_type, self::LISTED, true ) ? false : $enabled;
	}

	/**
	 * Refuses a Quick Edit save sent for a record anyway: a record changes in its editor. Hooked to
	 * wp_ajax_inline-save at priority 0, before WordPress's own handler.
	 */
	public static function refuse_quick_edit(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Refusing changes nothing.
		$post_id   = isset( $_POST['post_ID'] ) ? absint( $_POST['post_ID'] ) : 0;
		$post_type = $post_id ? (string) get_post_type( $post_id ) : '';
		if ( in_array( $post_type, self::LISTED, true ) ) {
			wp_die( esc_html( self::refusals()[ $post_type ]['quick_edit'] ), 403 );
		}
	}

	/**
	 * Refuses a list's Bulk Edit form, sent anyway: records change in bulk through the list's own
	 * bulk actions. Hooked to load-edit.php, before wp-admin/edit.php saves.
	 */
	public static function refuse_bulk_edit(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Refusing changes nothing.
		if ( $screen && in_array( $screen->post_type, self::LISTED, true ) && 'edit-' . $screen->post_type === $screen->id && isset( $_REQUEST['bulk_edit'] ) ) {
			wp_die( esc_html( self::refusals()[ $screen->post_type ]['bulk_edit'] ), 403 );
		}
	}

	/**
	 * Allow comments and Turn off comments, as All Catches and All Sessions offer them.
	 *
	 * @return array<string, string> Their names, by value.
	 */
	public static function comment_actions(): array {
		return array(
			self::ALLOW_COMMENTS    => __( 'Allow comments', 'creel' ),
			self::TURN_OFF_COMMENTS => __( 'Turn off comments', 'creel' ),
		);
	}

	/**
	 * Allows comments on the catches or fishing sessions ticked, or turns them off, as the Allow
	 * comments tick in each one's editor does, then goes back to the list saying on how many. Only
	 * the records the user may edit change, and a published one that lacks what publishing needs
	 * stays as it is. wp-admin/edit.php has checked the form's nonce. Hooked to
	 * handle_bulk_actions-edit-creel_catch and handle_bulk_actions-edit-creel_session.
	 *
	 * @param string $back_to  Where the list goes back to.
	 * @param string $action   The bulk action.
	 * @param int[]  $post_ids The posts ticked.
	 * @return string Where the list goes back to.
	 */
	public static function set_comments( string $back_to, string $action, array $post_ids ): string {
		$post_type = self::commented_list();
		if ( '' === $post_type || ! array_key_exists( $action, self::comment_actions() ) ) {
			return $back_to;
		}
		if ( ! current_user_can( self::COMMENTED[ $post_type ] ) ) {
			wp_die( esc_html( self::refusals()[ $post_type ]['comments'] ), 403 );
		}

		$allowed = self::ALLOW_COMMENTS === $action;
		$count   = 0;
		foreach ( self::ticked( $post_type, $post_ids ) as $record_id ) {
			$saved = Catches::POST_TYPE === $post_type ? Catches::allow_comments( $record_id, $allowed ) : Sessions::allow_comments( $record_id, $allowed );
			if ( true === $saved ) {
				++$count;
			}
		}

		return add_query_arg(
			array(
				self::COMMENTS_SET['status'] => $allowed ? 'open' : 'closed',
				self::COMMENTS_SET['count']  => $count,
			),
			remove_query_arg( array_values( self::COMMENTS_SET ), $back_to )
		);
	}

	/**
	 * Says what allowing comments or turning them off did, at the top of All Catches or All
	 * Sessions. Hooked to admin_notices.
	 */
	public static function render_comments_notice(): void {
		$post_type = self::commented_list();
		$status    = self::sent( self::COMMENTS_SET['status'] );
		if ( '' === $post_type || ! in_array( $status, array( 'open', 'closed' ), true ) ) {
			return;
		}

		$count    = absint( self::sent( self::COMMENTS_SET['count'] ) );
		$messages = array(
			Catches::POST_TYPE  => array(
				/* translators: %d: how many catches, such as 3. */
				'open'   => _n( 'Comments allowed on %d catch.', 'Comments allowed on %d catches.', $count, 'creel' ),
				/* translators: %d: how many catches, such as 3. */
				'closed' => _n( 'Comments turned off on %d catch.', 'Comments turned off on %d catches.', $count, 'creel' ),
			),
			Sessions::POST_TYPE => array(
				/* translators: %d: how many fishing sessions, such as 3. */
				'open'   => _n( 'Comments allowed on %d fishing session.', 'Comments allowed on %d fishing sessions.', $count, 'creel' ),
				/* translators: %d: how many fishing sessions, such as 3. */
				'closed' => _n( 'Comments turned off on %d fishing session.', 'Comments turned off on %d fishing sessions.', $count, 'creel' ),
			),
		);

		wp_admin_notice(
			esc_html( sprintf( $messages[ $post_type ][ $status ], $count ) ),
			array(
				'type'        => 'success',
				'dismissible' => true,
			)
		);
	}

	/**
	 * Takes the comments notice out of All Catches' or All Sessions' own address once it's read, as
	 * each list does with its own notices, so the next bulk action doesn't bring it back. Hooked to
	 * load-edit.php.
	 */
	public static function forget_notices(): void {
		if ( '' !== self::commented_list() ) {
			$_SERVER['REQUEST_URI'] = remove_query_arg( array_values( self::COMMENTS_SET ) );
		}
	}

	/**
	 * The records ticked in a list that the signed-in user may change: those of the list's type
	 * outside the Trash that they may edit.
	 *
	 * @param string $post_type The list's post type.
	 * @param int[]  $post_ids  The posts ticked.
	 * @return int[] Their IDs.
	 */
	public static function ticked( string $post_type, array $post_ids ): array {
		return array_values(
			array_filter(
				array_map( 'intval', $post_ids ),
				static fn( int $post_id ): bool => get_post_type( $post_id ) === $post_type && 'trash' !== get_post_status( $post_id ) && current_user_can( 'edit_post', $post_id )
			)
		);
	}

	/**
	 * The post type of the list wp-admin shows, if it's All Catches or All Sessions.
	 *
	 * @return string The post type, or '' on any other screen, as off wp-admin.
	 */
	private static function commented_list(): string {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		return $screen && isset( self::COMMENTED[ $screen->post_type ] ) && 'edit-' . $screen->post_type === $screen->id ? $screen->post_type : '';
	}

	/**
	 * A value as the list's address sent it, or ''.
	 *
	 * @param string $field The query argument.
	 */
	private static function sent( string $field ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A notice changes nothing.
		return isset( $_GET[ $field ] ) && is_string( $_GET[ $field ] ) ? sanitize_text_field( wp_unslash( $_GET[ $field ] ) ) : '';
	}

	/**
	 * Lays out a list's rows: each record's picture a small square just before its title, which
	 * reads as part of the title cell. At phone width the picture stays beside the title, with the
	 * key line under it, and the rest behind WordPress's arrow. For the list's
	 * admin_enqueue_scripts.
	 *
	 * @param string $picture  The picture's column, such as creel_cover.
	 * @param string $key_line The column that stays under the title at phone width, such as creel_caught.
	 */
	public static function lay_out_rows( string $picture, string $key_line ): void {
		$picture  = '.column-' . $picture;
		$key_line = '.column-' . $key_line;
		// WordPress hides the cells after the title at phone width and stacks them when a row is
		// opened. The list's ID outranks its rules; a column hidden under Screen Options stays hidden.
		$row = '#the-list tr:not(.inline-edit-row):not(.no-items)';
		wp_add_inline_style(
			'list-tables',
			".wp-list-table {$picture} { width: 40px; }"
			. " .wp-list-table td{$picture} { padding-right: 0; }"
			. " .wp-list-table {$picture} img { display: block; width: 40px; height: 40px; object-fit: cover; border-radius: 4px; }"
			. ' @media screen and (max-width: 782px) {'
			. " {$row} td{$picture}:not(.hidden) { display: table-cell !important; width: 40px !important; padding: 10px 0 8px 10px; }"
			. " {$row} td{$picture}::before { content: none; }"
			. " {$row} td.column-title, {$row} td{$key_line}:not(.hidden) { display: block; }"
			. ' }'
		);
	}

	/**
	 * A record's picture, such as a catch's cover or a gear item's photo, small, beside its title,
	 * opening the editor as the title does.
	 *
	 * @param int $attachment_id The picture, or 0 for none.
	 * @param int $post_id       The record's ID.
	 * @return string The cell's HTML, '' for no picture.
	 */
	public static function picture_cell( int $attachment_id, int $post_id ): string {
		if ( ! $attachment_id ) {
			return '';
		}

		$image = wp_get_attachment_image( $attachment_id, array( 48, 48 ), false, array( 'alt' => '' ) );
		$link  = current_user_can( 'edit_post', $post_id ) && 'trash' !== get_post_status( $post_id ) ? get_edit_post_link( $post_id, 'url' ) : '';

		// Screen readers and the keyboard take the title's link instead.
		return $link ? sprintf( '<a href="%s" tabindex="-1" aria-hidden="true">%s</a>', esc_url( $link ), $image ) : $image;
	}

	/**
	 * What each list says when Quick Edit or Bulk Edit is sent anyway, and All Catches and All
	 * Sessions when someone who may not edit them sends Allow comments or Turn off comments.
	 *
	 * @return array<string, array{quick_edit: string, bulk_edit: string, comments?: string}> By post type.
	 */
	private static function refusals(): array {
		return array(
			Catches::POST_TYPE  => array(
				'quick_edit' => __( 'Catches have no Quick Edit: open the catch with Edit.', 'creel' ),
				'bulk_edit'  => __( 'Catches have no Bulk Edit: use the list\'s own bulk actions.', 'creel' ),
				'comments'   => __( 'You can\'t change catches.', 'creel' ),
			),
			Sessions::POST_TYPE => array(
				'quick_edit' => __( 'Fishing sessions have no Quick Edit: open the session with Edit.', 'creel' ),
				'bulk_edit'  => __( 'Fishing sessions have no Bulk Edit: use the list\'s own bulk actions.', 'creel' ),
				'comments'   => __( 'You can\'t change fishing sessions.', 'creel' ),
			),
			Gear::POST_TYPE     => array(
				'quick_edit' => __( 'Gear has no Quick Edit: open the item with Edit.', 'creel' ),
				'bulk_edit'  => __( 'Gear has no Bulk Edit: use the list\'s own bulk actions.', 'creel' ),
			),
		);
	}
}
