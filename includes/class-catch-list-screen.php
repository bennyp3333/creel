<?php
/**
 * Catch_List_Screen class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * wp-admin's list of catches: a "Featured" label after a featured catch's title, a row action
 * that features a catch, or stops featuring it, in one click, the title typed in Quick Edit, each
 * catch's fishing session, bulk actions that group the catches ticked into a new session or add
 * them to one near their dates, and bulk actions that set their combo, bait or terminal tackle.
 */
final class Catch_List_Screen {

	/**
	 * The admin-post action that features a catch or stops featuring it, and its nonce's prefix.
	 */
	public const FEATURE = 'creel_feature_catch';

	/**
	 * The bulk action that groups the catches ticked into a new draft session.
	 */
	public const GROUP = 'creel_group_into_session';

	/**
	 * What the bulk actions that add the catches ticked to an existing session start with, before
	 * the session's ID.
	 */
	public const ADD_TO = 'creel_add_to_session-';

	/**
	 * What the bulk actions that set a gear field on the catches ticked start with, before the
	 * field and the item's ID, as in creel_set_combo-12.
	 */
	public const SET_GEAR = 'creel_set_';

	/**
	 * The gear fields set in bulk. A combo's parts come with it.
	 */
	private const BULK_GEAR_FIELDS = array( 'combo', 'bait', 'tackle' );

	/**
	 * The query arguments that bring the list back after setting gear: the item, its field, how
	 * many catches, and whether nothing was set.
	 */
	private const GEAR_SET = array(
		'gear'   => 'creel_gear_set',
		'field'  => 'creel_gear_set_field',
		'count'  => 'creel_gear_set_count',
		'failed' => 'creel_gear_not_set',
	);

	/**
	 * The query arguments that bring the list back after grouping: the session, how many catches,
	 * and whether it was new.
	 */
	private const GROUPED = array(
		'session' => 'creel_grouped',
		'count'   => 'creel_grouped_count',
		'new'     => 'creel_grouped_new',
		'failed'  => 'creel_not_grouped',
	);

	/**
	 * The list's Fishing session column.
	 */
	private const SESSION_COLUMN = 'creel_session';

	/**
	 * Adds Feature or Stop featuring to a catch's row actions. Hooked to post_row_actions.
	 *
	 * @param array<string, string> $actions The row's actions, as links.
	 * @param \WP_Post              $post    The row's post.
	 * @return array<string, string> The actions.
	 */
	public static function add_row_actions( array $actions, \WP_Post $post ): array {
		if ( Catches::POST_TYPE !== $post->post_type || ! current_user_can( 'edit_post', $post->ID ) ) {
			return $actions;
		}

		$featured = Catches::get( $post->ID )->featured;
		$url      = add_query_arg(
			array(
				'action'   => self::FEATURE,
				'catch'    => $post->ID,
				'featured' => $featured ? '0' : '1',
			),
			admin_url( 'admin-post.php' )
		);

		$actions['creel_featured'] = sprintf(
			'<a href="%s">%s</a>',
			esc_url( wp_nonce_url( $url, self::FEATURE . '_' . $post->ID ) ),
			esc_html( $featured ? __( 'Stop featuring', 'creel' ) : __( 'Feature', 'creel' ) )
		);

		return $actions;
	}

	/**
	 * Labels a featured catch "Featured" after its title, as WordPress labels drafts. Hooked to display_post_states.
	 *
	 * @param array<string, string> $states The labels.
	 * @param \WP_Post              $post   The post.
	 * @return array<string, string> The labels.
	 */
	public static function add_states( array $states, \WP_Post $post ): array {
		if ( Catches::POST_TYPE === $post->post_type && Catches::get( $post->ID )->featured ) {
			$states['creel_featured'] = __( 'Featured', 'creel' );
		}

		return $states;
	}

	/**
	 * Features a catch, or stops featuring it, then goes back to the list. Hooked to admin_post_creel_feature_catch.
	 */
	public static function set_featured(): void {
		$catch_id = isset( $_GET['catch'] ) ? absint( $_GET['catch'] ) : 0;
		check_admin_referer( self::FEATURE . '_' . $catch_id );
		if ( ! current_user_can( 'edit_post', $catch_id ) ) {
			wp_die( esc_html__( 'You can\'t change this catch.', 'creel' ), 403 );
		}

		Catches::update( $catch_id, array( 'featured' => isset( $_GET['featured'] ) && '1' === $_GET['featured'] ) );

		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'edit.php?post_type=' . Catches::POST_TYPE ) );
		exit;
	}

	/**
	 * Declares a title typed in Quick Edit to the data layer, as the edit screen does, before
	 * WordPress saves the catch. Hooked to wp_ajax_inline-save at priority 0, before WordPress's
	 * own handler.
	 */
	public static function declare_quick_edit(): void {
		if ( false === check_ajax_referer( 'inlineeditnonce', '_inline_edit', false ) ) {
			return;
		}

		$catch_id = isset( $_POST['post_ID'] ) ? absint( $_POST['post_ID'] ) : 0;
		if ( ! isset( $_POST['post_title'] )
			|| Catches::POST_TYPE !== get_post_type( $catch_id )
			|| ! current_user_can( 'edit_post', $catch_id ) ) {
			return;
		}

		Catches::declare_changes(
			$catch_id,
			self::title_change( sanitize_text_field( wp_unslash( $_POST['post_title'] ) ), Catches::get( $catch_id ) )
		);
	}

	/**
	 * Adds the bulk actions that group catches into sessions, for those who may edit sessions:
	 * "Group into new session", and "Add to session" for each session within a day of the catches
	 * the list shows. Hooked to bulk_actions-edit-creel_catch.
	 *
	 * @param array<string, string|array<string, string>> $actions The bulk actions, by value; an
	 *                                                             array is a group of them.
	 * @return array<string, string|array<string, string>> The actions.
	 */
	public static function add_bulk_actions( array $actions ): array {
		if ( ! current_user_can( Permissions::EDIT_SESSIONS ) ) {
			return $actions;
		}

		$actions[ self::GROUP ] = __( 'Group into new session', 'creel' );
		$near                   = array();
		foreach ( self::sessions_near_listed() as $session_id ) {
			$near[ self::ADD_TO . $session_id ] = self::session_label( $session_id );
		}
		if ( $near ) {
			$actions[ __( 'Add to session', 'creel' ) ] = $near;
		}

		return $actions;
	}

	/**
	 * The sessions dated within a day of the catches the list shows: where the catches ticked
	 * most likely belong.
	 *
	 * @return int[] Their IDs, newest first.
	 */
	private static function sessions_near_listed(): array {
		global $wp_query;

		$dates = array();
		foreach ( $wp_query instanceof \WP_Query ? $wp_query->posts : array() as $post ) {
			$fields = $post instanceof \WP_Post ? Catches::get( $post->ID ) : null;
			if ( $fields && '' !== $fields->local_date ) {
				$dates[] = $fields->local_date;
			}
		}
		if ( ! $dates ) {
			return array();
		}

		return Sessions::dated_between(
			( new \DateTimeImmutable( min( $dates ) ) )->modify( '-1 day' )->format( 'Y-m-d' ),
			( new \DateTimeImmutable( max( $dates ) ) )->modify( '+1 day' )->format( 'Y-m-d' )
		);
	}

	/**
	 * Groups the catches ticked into a new session, or adds them to one, then goes back to the list
	 * saying so. wp-admin/edit.php has checked the form's nonce. Hooked to
	 * handle_bulk_actions-edit-creel_catch.
	 *
	 * @param string $back_to  Where the list goes back to.
	 * @param string $action   The bulk action.
	 * @param int[]  $post_ids The posts ticked.
	 * @return string Where the list goes back to.
	 */
	public static function group_into_session( string $back_to, string $action, array $post_ids ): string {
		$adding_to = str_starts_with( $action, self::ADD_TO ) ? absint( substr( $action, strlen( self::ADD_TO ) ) ) : 0;
		if ( self::GROUP !== $action && ! $adding_to ) {
			return $back_to;
		}
		if ( ! current_user_can( Permissions::EDIT_SESSIONS ) || ( $adding_to && ! current_user_can( 'edit_post', $adding_to ) ) ) {
			wp_die( esc_html__( 'You can\'t group catches into fishing sessions.', 'creel' ), 403 );
		}

		$catch_ids = self::catches_ticked( $post_ids );
		$back_to   = remove_query_arg( array_values( self::GROUPED ), $back_to );
		$grouped   = $adding_to ? Sessions::add_catches( $adding_to, $catch_ids ) : Sessions::group( $catch_ids );
		if ( is_wp_error( $grouped ) ) {
			return add_query_arg( self::GROUPED['failed'], 1, $back_to );
		}

		return add_query_arg(
			array(
				self::GROUPED['session'] => $adding_to ? $adding_to : $grouped,
				self::GROUPED['count']   => count( $catch_ids ),
				self::GROUPED['new']     => $adding_to ? 0 : 1,
			),
			$back_to
		);
	}

	/**
	 * The catches ticked that the signed-in user may change: those outside the Trash they may edit.
	 *
	 * @param int[] $post_ids The posts ticked.
	 * @return int[] The catches' IDs.
	 */
	private static function catches_ticked( array $post_ids ): array {
		return array_values(
			array_filter(
				array_map( 'intval', $post_ids ),
				static fn( int $post_id ): bool => Catches::POST_TYPE === get_post_type( $post_id ) && 'trash' !== get_post_status( $post_id ) && current_user_can( 'edit_post', $post_id )
			)
		);
	}

	/**
	 * Adds the bulk actions that set gear on catches, for those who may edit catches: "Set combo",
	 * "Set bait" and "Set terminal tackle", each a group of the catalog's items of that kind,
	 * retired gear left out. Hooked to bulk_actions-edit-creel_catch.
	 *
	 * @param array<string, string|array<string, string>> $actions The bulk actions, by value; an
	 *                                                             array is a group of them.
	 * @return array<string, string|array<string, string>> The actions.
	 */
	public static function add_gear_bulk_actions( array $actions ): array {
		if ( ! current_user_can( Permissions::EDIT_CATCHES ) ) {
			return $actions;
		}

		$groups = array(
			'combo'  => __( 'Set combo', 'creel' ),
			'bait'   => __( 'Set bait', 'creel' ),
			'tackle' => __( 'Set terminal tackle', 'creel' ),
		);
		foreach ( self::BULK_GEAR_FIELDS as $field ) {
			$items = array();
			foreach ( Gear::of_kind( Catches::GEAR_FIELDS[ $field ] ) as $item ) {
				$items[ self::SET_GEAR . $field . '-' . $item->id ] = $item->name;
			}
			if ( $items ) {
				$actions[ $groups[ $field ] ] = $items;
			}
		}

		return $actions;
	}

	/**
	 * Sets a combo, bait or terminal tackle item on the catches ticked, then goes back to the list
	 * saying so. Only that field changes: a combo brings its parts, and tackle becomes the catches'
	 * only tackle. wp-admin/edit.php has checked the form's nonce. Hooked to
	 * handle_bulk_actions-edit-creel_catch.
	 *
	 * @param string $back_to  Where the list goes back to.
	 * @param string $action   The bulk action.
	 * @param int[]  $post_ids The posts ticked.
	 * @return string Where the list goes back to.
	 */
	public static function set_gear( string $back_to, string $action, array $post_ids ): string {
		$field = str_starts_with( $action, self::SET_GEAR ) ? strstr( substr( $action, strlen( self::SET_GEAR ) ), '-', true ) : false;
		if ( ! in_array( $field, self::BULK_GEAR_FIELDS, true ) ) {
			return $back_to;
		}
		if ( ! current_user_can( Permissions::EDIT_CATCHES ) ) {
			wp_die( esc_html__( 'You can\'t change the gear of catches.', 'creel' ), 403 );
		}

		$gear_id = absint( substr( $action, strlen( self::SET_GEAR . $field . '-' ) ) );
		$back_to = remove_query_arg( array_values( self::GEAR_SET ), $back_to );
		if ( ! Gear::is_in_catalog( $gear_id, Catches::GEAR_FIELDS[ $field ] ) ) {
			return add_query_arg( self::GEAR_SET['failed'], 1, $back_to );
		}

		$count = 0;
		foreach ( self::catches_ticked( $post_ids ) as $catch_id ) {
			if ( true === Catches::update( $catch_id, array( $field => 'tackle' === $field ? array( $gear_id ) : $gear_id ) ) ) {
				++$count;
			}
		}

		return add_query_arg(
			array(
				self::GEAR_SET['gear']  => $gear_id,
				self::GEAR_SET['field'] => $field,
				self::GEAR_SET['count'] => $count,
			),
			$back_to
		);
	}

	/**
	 * Says what setting gear did, at the top of the catch list. Hooked to admin_notices.
	 */
	public static function render_gear_set_notice(): void {
		$screen = get_current_screen();
		if ( ! $screen || 'edit-' . Catches::POST_TYPE !== $screen->id ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only says what happened.
		if ( ! empty( $_GET[ self::GEAR_SET['failed'] ] ) ) {
			wp_admin_notice( esc_html__( 'No gear was set: that item is no longer in your gear.', 'creel' ), array( 'type' => 'error' ) );
			return;
		}
		$item  = isset( $_GET[ self::GEAR_SET['gear'] ] ) ? Gear::get( absint( $_GET[ self::GEAR_SET['gear'] ] ) ) : null;
		$field = isset( $_GET[ self::GEAR_SET['field'] ] ) ? sanitize_key( $_GET[ self::GEAR_SET['field'] ] ) : '';
		$count = isset( $_GET[ self::GEAR_SET['count'] ] ) ? absint( $_GET[ self::GEAR_SET['count'] ] ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( ! $item ) {
			return;
		}

		$message = match ( $field ) {
			/* translators: 1: the combo's name, such as Combo 4. 2: how many catches, such as 3. */
			'combo'  => _n( '%1$s set as the combo of %2$d catch.', '%1$s set as the combo of %2$d catches.', $count, 'creel' ),
			/* translators: 1: the bait's name, such as Glow Grub. 2: how many catches, such as 3. */
			'bait'   => _n( '%1$s set as the bait of %2$d catch.', '%1$s set as the bait of %2$d catches.', $count, 'creel' ),
			/* translators: 1: the tackle item's name, such as Split Shot. 2: how many catches, such as 3. */
			'tackle' => _n( '%1$s set as the terminal tackle of %2$d catch.', '%1$s set as the terminal tackle of %2$d catches.', $count, 'creel' ),
			default  => '',
		};
		if ( '' === $message ) {
			return;
		}

		wp_admin_notice(
			esc_html( sprintf( $message, $item->name, $count ) ),
			array(
				'type'        => 'success',
				'dismissible' => true,
			)
		);
	}

	/**
	 * Says what grouping did, at the top of the catch list. Hooked to admin_notices.
	 */
	public static function render_grouped_notice(): void {
		$screen = get_current_screen();
		if ( ! $screen || 'edit-' . Catches::POST_TYPE !== $screen->id ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only says what happened.
		if ( ! empty( $_GET[ self::GROUPED['failed'] ] ) ) {
			wp_admin_notice( esc_html__( 'Nothing was grouped: tick catches that aren\'t in the Trash.', 'creel' ), array( 'type' => 'error' ) );
			return;
		}
		$session_id = isset( $_GET[ self::GROUPED['session'] ] ) ? absint( $_GET[ self::GROUPED['session'] ] ) : 0;
		$count      = isset( $_GET[ self::GROUPED['count'] ] ) ? absint( $_GET[ self::GROUPED['count'] ] ) : 0;
		$new        = ! empty( $_GET[ self::GROUPED['new'] ] );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( ! $session_id || Sessions::POST_TYPE !== get_post_type( $session_id ) ) {
			return;
		}

		$title   = Record_Editor_Screen::session_title( $session_id );
		$message = $new
			/* translators: 1: how many catches, such as 3. 2: the new session's title, such as Milwaukee River · 11 Dec 2026. */
			? sprintf( _n( '%1$d catch grouped into a new draft session, %2$s.', '%1$d catches grouped into a new draft session, %2$s.', $count, 'creel' ), $count, $title )
			/* translators: 1: how many catches, such as 3. 2: the session's title, such as Milwaukee River · 11 Dec 2026. */
			: sprintf( _n( '%1$d catch added to the session %2$s.', '%1$d catches added to the session %2$s.', $count, 'creel' ), $count, $title );

		wp_admin_notice(
			esc_html( $message ) . ' <a href="' . esc_url( (string) get_edit_post_link( $session_id, 'url' ) ) . '">' . esc_html__( 'Edit the session', 'creel' ) . '</a>',
			array(
				'type'        => 'success',
				'dismissible' => true,
			)
		);
	}

	/**
	 * Adds the Fishing session column to the catch list, before the date. Hooked to
	 * manage_creel_catch_posts_columns.
	 *
	 * @param array<string, string> $columns The columns, by name.
	 * @return array<string, string> The columns.
	 */
	public static function add_session_column( array $columns ): array {
		$added = array();
		foreach ( $columns as $name => $label ) {
			if ( 'date' === $name ) {
				$added[ self::SESSION_COLUMN ] = __( 'Fishing session', 'creel' );
			}
			$added[ $name ] = $label;
		}

		return $added + array( self::SESSION_COLUMN => __( 'Fishing session', 'creel' ) );
	}

	/**
	 * Prints a catch's fishing session in its row, linked to the session's edit screen. Hooked to
	 * manage_creel_catch_posts_custom_column.
	 *
	 * @param string $column  The column.
	 * @param int    $post_id The row's catch.
	 */
	public static function render_session_column( string $column, int $post_id ): void {
		$session_id = self::SESSION_COLUMN === $column ? Catches::get( $post_id )?->session : 0;
		if ( ! $session_id ) {
			return;
		}

		$link = current_user_can( 'edit_post', $session_id ) ? get_edit_post_link( $session_id, 'url' ) : '';
		if ( $link ) {
			printf( '<a href="%s">%s</a>', esc_url( $link ), esc_html( self::session_label( $session_id ) ) );
		} else {
			echo esc_html( self::session_label( $session_id ) );
		}
	}

	/**
	 * What Quick Edit's title box means for a catch's title. A title typed over the one shown is
	 * the angler's own, and emptying the box brings back the one made from the species and size. A
	 * title left as shown stays as it was, made or given.
	 *
	 * @param string       $typed  What the title box held.
	 * @param Catch_Fields $stored The catch as it was shown.
	 * @return array<string, string> The title to declare, or nothing.
	 */
	private static function title_change( string $typed, Catch_Fields $stored ): array {
		return $typed === $stored->title ? array() : array( 'title' => $typed );
	}

	/**
	 * A fishing session as the catch list offers it to pick: its title, and its status unless it's
	 * published.
	 *
	 * @param int $session_id The session's ID.
	 */
	private static function session_label( int $session_id ): string {
		$title  = Record_Editor_Screen::session_title( $session_id );
		$status = get_post_status( $session_id );
		if ( 'publish' === $status ) {
			return $title;
		}

		/* translators: 1: a fishing session's title. 2: its status, such as Draft. */
		return sprintf( __( '%1$s (%2$s)', 'creel' ), $title, get_post_status_object( $status )->label );
	}
}
