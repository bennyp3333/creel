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
 * them to one near their dates, bulk actions that set their species, location, whether they were
 * kept or released, or their combo, bait or terminal tackle, and Allow comments and Turn off
 * comments (List_Screens').
 */
final class Catch_List_Screen {

	/**
	 * The admin-post action that features a catch or stops featuring it, and its nonce's prefix.
	 */
	public const FEATURE = 'creel_feature_catch';

	/**
	 * The list's session filter's field: a fishing session's ID, such as All Sessions links to.
	 */
	public const SESSION_FILTER = 'creel_in_session';

	/**
	 * The field that shows the list's Featured view, when it's 1.
	 */
	private const FEATURED_VIEW = 'creel_featured';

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
	 * The bulk action that publishes the catches ticked.
	 */
	public const PUBLISH = 'creel_publish';

	/**
	 * The bulk action that publishes the catches ticked and their draft sessions.
	 */
	public const PUBLISH_WITH_SESSIONS = 'creel_publish_with_sessions';

	/**
	 * What the bulk actions that set a field on the catches ticked start with, before the field and
	 * what it's set to: the species', location's or gear item's ID, as in creel_set_combo-12, or
	 * whether the fish was kept or released, as in creel_set_kept_or_released-kept.
	 */
	public const SET = 'creel_set_';

	/**
	 * What Set kept or released sends for Not recorded, which clears it.
	 */
	private const NOT_RECORDED = 'none';

	/**
	 * The query arguments that bring the list back after setting a field: what it was set to, the
	 * field, how many catches, and the field that wasn't set, if none was.
	 */
	private const SET_DONE = array(
		'to'     => 'creel_set_to',
		'field'  => 'creel_set_field',
		'count'  => 'creel_set_count',
		'failed' => 'creel_not_set',
	);

	/**
	 * The query arguments that bring the list back after publishing: how many catches and sessions
	 * were published, and the catches and sessions that stayed drafts, as lists of IDs.
	 */
	private const PUBLISHED = array(
		'catches'         => 'creel_published',
		'sessions'        => 'creel_sessions_published',
		'catches_stayed'  => 'creel_not_published',
		'sessions_stayed' => 'creel_sessions_not_published',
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
	 * creel's columns in the list, by what they show.
	 */
	private const COLUMNS = array(
		'cover'   => 'creel_cover',
		'session' => 'creel_session',
		'caught'  => 'creel_caught',
		'size'    => 'creel_size',
		'kept'    => 'creel_kept',
		'bait'    => 'creel_bait',
		'privacy' => 'creel_privacy',
	);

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
	 * Flags a catch that's its species' personal best with the trophy, straight after its title and
	 * before its labels, as the public pages flag it. Hooked to post_states_html.
	 *
	 * @param string                $html   The labels' HTML, such as " — <span class='post-state'>Featured</span>".
	 * @param array<string, string> $states The labels.
	 * @param \WP_Post              $post   The post.
	 * @return string The HTML.
	 */
	public static function add_personal_best( string $html, array $states, \WP_Post $post ): string {
		if ( Catches::POST_TYPE !== $post->post_type || ! self::is_catch_list() || ! Public_View::stats()->is_personal_best( $post->ID ) ) {
			return $html;
		}

		return Icons::svg( 'trophy', __( 'Personal best', 'creel' ) ) . $html;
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
	 * Lays out the list's rows: each catch's cover just before its title, and at phone width
	 * Caught under it (see List_Screens::lay_out_rows()); greys size estimates; and draws the
	 * personal best's trophy in the site's icon style and colour. Hooked to admin_enqueue_scripts.
	 *
	 * @param string $hook_suffix The screen's file, such as edit.php.
	 */
	public static function enqueue_styles( string $hook_suffix ): void {
		if ( 'edit.php' === $hook_suffix && self::is_catch_list() ) {
			List_Screens::lay_out_rows( self::COLUMNS['cover'], self::COLUMNS['caught'] );
			// Size estimates greyed, as WordPress greys its descriptions.
			wp_add_inline_style( 'list-tables', '.wp-list-table .creel-estimate { color: #646970; } .wp-list-table .row-title + .creel-icon-trophy { margin-left: 0.35em; font-size: 1.15em; }' );
			Look::enqueue_in_admin();
		}
	}

	/**
	 * Takes the bulk actions' notices out of the list's own address once they're read, as
	 * wp-admin/edit.php does with its own, so the browser's address bar, the list's links and the
	 * address its form goes back to after the next bulk action don't keep them. The notices read
	 * them from $_GET. Hooked to load-edit.php.
	 */
	public static function forget_notices(): void {
		if ( self::is_catch_list() ) {
			$_SERVER['REQUEST_URI'] = remove_query_arg( array( ...array_values( self::GROUPED ), ...array_values( self::SET_DONE ), ...array_values( self::PUBLISHED ) ) );
		}
	}

	/**
	 * Whether wp-admin's screen is the catch list. Off wp-admin there's no screen.
	 */
	private static function is_catch_list(): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		return $screen && 'edit-' . Catches::POST_TYPE === $screen->id;
	}

	/**
	 * Puts the list's bulk actions in order: Publish and Publish with their sessions; Group into new
	 * session and Add to session (each session within a day of the catches the list shows); Set
	 * species, Set location, Set kept or released, Set combo, Set bait and Set terminal tackle (each
	 * a group of the journal's species, locations, Kept, Released and Not recorded, or active gear of
	 * that kind); Allow comments and Turn off comments; then WordPress's Move to Trash. Each is for
	 * those who may do it. There's no Bulk edit, as a catch changes in its editor, and the Trash
	 * keeps only WordPress's own. Hooked to bulk_actions-edit-creel_catch.
	 *
	 * @param array<string, string|array<string, string>> $actions The bulk actions, by value; an
	 *                                                             array is a group of them.
	 * @return array<string, string|array<string, string>> The actions.
	 */
	public static function add_bulk_actions( array $actions ): array {
		unset( $actions['edit'] );
		if ( 'trash' === self::filter_sent( 'post_status' ) ) {
			return $actions;
		}

		$may_edit_catches  = current_user_can( Permissions::EDIT_CATCHES );
		$may_edit_sessions = current_user_can( Permissions::EDIT_SESSIONS );
		$ours              = array();
		if ( $may_edit_catches ) {
			$ours[ self::PUBLISH ] = __( 'Publish', 'creel' );
		}
		if ( $may_edit_catches && $may_edit_sessions ) {
			$ours[ self::PUBLISH_WITH_SESSIONS ] = __( 'Publish with their sessions', 'creel' );
		}
		if ( $may_edit_sessions ) {
			$ours[ self::GROUP ] = __( 'Group into new session', 'creel' );
			$near                = array();
			foreach ( self::sessions_near_listed() as $session_id ) {
				$near[ self::ADD_TO . $session_id ] = self::session_label( $session_id );
			}
			if ( $near ) {
				$ours[ __( 'Add to session', 'creel' ) ] = $near;
			}
		}
		if ( $may_edit_catches ) {
			foreach ( self::set_groups() as $field => $group ) {
				$choices = array();
				foreach ( self::set_choices( $field ) as $id => $name ) {
					$choices[ self::SET . $field . '-' . $id ] = esc_html( $name ); // WordPress prints it as it is.
				}
				if ( $choices ) {
					$ours[ $group ] = $choices;
				}
			}
			$ours += List_Screens::comment_actions();
		}

		return $ours + $actions;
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
		return List_Screens::ticked( Catches::POST_TYPE, $post_ids );
	}

	/**
	 * Publishes the catches ticked that can be, then goes back to the list saying so. With their
	 * sessions, it then publishes each draft session of the catches ticked that are published, once,
	 * as Finish catches does; a catch that stays a draft leaves its session as it is. wp-admin/edit.php has
	 * checked the form's nonce. Hooked to handle_bulk_actions-edit-creel_catch.
	 *
	 * @param string $back_to  Where the list goes back to.
	 * @param string $action   The bulk action.
	 * @param int[]  $post_ids The posts ticked.
	 * @return string Where the list goes back to.
	 */
	public static function publish_ticked( string $back_to, string $action, array $post_ids ): string {
		if ( self::PUBLISH !== $action && self::PUBLISH_WITH_SESSIONS !== $action ) {
			return $back_to;
		}
		$with_sessions = self::PUBLISH_WITH_SESSIONS === $action;
		if ( ! current_user_can( Permissions::EDIT_CATCHES ) || ( $with_sessions && ! current_user_can( Permissions::EDIT_SESSIONS ) ) ) {
			wp_die( esc_html__( 'You can\'t publish catches.', 'creel' ), 403 );
		}

		$published = array();
		$stayed    = array();
		$now_out   = array();
		foreach ( self::catches_ticked( $post_ids ) as $catch_id ) {
			if ( 'publish' === get_post_status( $catch_id ) ) {
				$now_out[] = $catch_id;
			} elseif ( true === Catches::publish( $catch_id ) ) {
				$published[] = $catch_id;
				$now_out[]   = $catch_id;
			} else {
				$stayed[] = $catch_id;
			}
		}

		$sessions_published = array();
		$sessions_stayed    = array();
		$sessions           = $with_sessions ? array_unique( array_map( static fn( int $catch_id ): int => Catches::get( $catch_id )->session, $now_out ) ) : array();
		foreach ( $sessions as $session_id ) {
			if ( ! Sessions::is_unpublished( $session_id ) || ! current_user_can( 'edit_post', $session_id ) ) {
				continue;
			}
			if ( true === Sessions::publish( $session_id ) ) {
				$sessions_published[] = $session_id;
			} else {
				$sessions_stayed[] = $session_id;
			}
		}

		return add_query_arg(
			array(
				self::PUBLISHED['catches']         => count( $published ),
				self::PUBLISHED['sessions']        => count( $sessions_published ),
				self::PUBLISHED['catches_stayed']  => implode( ',', $stayed ),
				self::PUBLISHED['sessions_stayed'] => implode( ',', $sessions_stayed ),
			),
			remove_query_arg( array_values( self::PUBLISHED ), $back_to )
		);
	}

	/**
	 * Says what publishing did, at the top of the catch list: how many catches it published, and
	 * with them sessions, and why each catch or session that stayed a draft couldn't be published,
	 * linked to its editor. Hooked to admin_notices.
	 */
	public static function render_published_notice(): void {
		if ( ! self::is_catch_list() || '' === self::filter_sent( self::PUBLISHED['catches'] ) ) {
			return;
		}

		$catches  = absint( self::filter_sent( self::PUBLISHED['catches'] ) );
		$sessions = absint( self::filter_sent( self::PUBLISHED['sessions'] ) );
		$stayed   = array();
		foreach ( self::ids_in_list( self::filter_sent( self::PUBLISHED['catches_stayed'] ) ) as $catch_id ) {
			if ( Catches::POST_TYPE === get_post_type( $catch_id ) ) {
				$title    = get_the_title( $catch_id );
				$stayed[] = sprintf(
					/* translators: 1: a catch's title, linked to its editor. 2: what it lacks, such as "it needs a date". */
					esc_html__( '%1$s stayed a draft: %2$s.', 'creel' ),
					self::edit_link( $catch_id, '' !== $title ? $title : __( '(no title)', 'creel' ) ),
					esc_html( self::lacks( Catches::missing_to_publish( $catch_id ) ) )
				);
			}
		}
		foreach ( self::ids_in_list( self::filter_sent( self::PUBLISHED['sessions_stayed'] ) ) as $session_id ) {
			if ( Sessions::POST_TYPE === get_post_type( $session_id ) ) {
				$stayed[] = sprintf(
					/* translators: 1: a fishing session's title, linked to its editor. 2: what it lacks, such as "it needs a date". */
					esc_html__( 'The fishing session %1$s stayed a draft: %2$s.', 'creel' ),
					self::edit_link( $session_id, Record_Editor_Screen::session_title( $session_id ) ),
					esc_html( self::lacks( Sessions::missing_to_publish( $session_id ) ) )
				);
			}
		}

		$message = '';
		if ( $catches && $sessions ) {
			$message = sprintf(
				/* translators: 1: how many catches, such as 3. 2: how many fishing sessions, such as "1 fishing session". */
				_n( '%1$d catch published, and %2$s with it.', '%1$d catches published, and %2$s with them.', $catches, 'creel' ),
				$catches,
				/* translators: %d: how many fishing sessions, such as 1. */
				sprintf( _n( '%d fishing session', '%d fishing sessions', $sessions, 'creel' ), $sessions )
			);
		} elseif ( $catches ) {
			/* translators: %d: how many catches, such as 3. */
			$message = sprintf( _n( '%d catch published.', '%d catches published.', $catches, 'creel' ), $catches );
		} elseif ( $sessions ) {
			/* translators: %d: how many fishing sessions, such as 1. */
			$message = sprintf( _n( '%d fishing session published.', '%d fishing sessions published.', $sessions, 'creel' ), $sessions );
		}

		if ( '' !== $message ) {
			wp_admin_notice(
				esc_html( $message ),
				array(
					'type'        => 'success',
					'dismissible' => true,
				)
			);
		} elseif ( ! $stayed ) {
			wp_admin_notice( esc_html__( 'Nothing to publish: the catches ticked are published already.', 'creel' ), array( 'type' => 'info' ) );
		}

		if ( $stayed ) {
			wp_admin_notice(
				'<p>' . implode( '</p><p>', $stayed ) . '</p>',
				array(
					'type'           => 'warning',
					'dismissible'    => true,
					'paragraph_wrap' => false,
				)
			);
		}
	}

	/**
	 * What a catch or session lacks to be published, as the publish notice says it.
	 *
	 * @param string[] $missing The missing fields, as missing_to_publish() gives them.
	 */
	private static function lacks( array $missing ): string {
		if ( in_array( 'species', $missing, true ) && in_array( 'local_date', $missing, true ) ) {
			return __( 'it needs a species and a date', 'creel' );
		}
		if ( in_array( 'species', $missing, true ) ) {
			return __( 'it needs a species', 'creel' );
		}

		return in_array( 'local_date', $missing, true ) ? __( 'it needs a date', 'creel' ) : __( 'it couldn\'t be published', 'creel' );
	}

	/**
	 * A record's title, linked to its editor for those who may edit it.
	 *
	 * @param int    $post_id The record's ID.
	 * @param string $title   Its title.
	 * @return string The link's HTML, or the title's if there's no link.
	 */
	private static function edit_link( int $post_id, string $title ): string {
		$link = current_user_can( 'edit_post', $post_id ) ? get_edit_post_link( $post_id, 'url' ) : '';

		return $link ? sprintf( '<a href="%s">%s</a>', esc_url( $link ), esc_html( $title ) ) : esc_html( $title );
	}

	/**
	 * The IDs in a list such as 12,15, zeros and anything else left out.
	 *
	 * @param string $ids The list.
	 * @return int[] The IDs.
	 */
	private static function ids_in_list( string $ids ): array {
		return array_values( array_filter( array_map( 'absint', explode( ',', $ids ) ) ) );
	}

	/**
	 * The fields set in bulk, and their groups' names in the bulk actions.
	 *
	 * @return array<string, string> Group names, by field.
	 */
	private static function set_groups(): array {
		return array(
			'species'          => __( 'Set species', 'creel' ),
			'location'         => __( 'Set location', 'creel' ),
			'kept_or_released' => __( 'Set kept or released', 'creel' ),
			'combo'            => __( 'Set combo', 'creel' ),
			'bait'             => __( 'Set bait', 'creel' ),
			'tackle'           => __( 'Set terminal tackle', 'creel' ),
		);
	}

	/**
	 * What a field can be set to in bulk: each of the journal's species or locations, its active
	 * gear of the field's kind, or Kept, Released and Not recorded.
	 *
	 * @param string $field The field, one of set_groups()'s.
	 * @return array<int|string, string> Names (gear's labels), by term or gear item ID, or by what
	 *                                   Set kept or released sends.
	 */
	private static function set_choices( string $field ): array {
		$choices = array();
		if ( 'kept_or_released' === $field ) {
			$labels  = Catches::kept_or_released_choices();
			$choices = array(
				'kept'             => $labels['kept'],
				'released'         => $labels['released'],
				self::NOT_RECORDED => __( 'Not recorded', 'creel' ),
			);
		} elseif ( 'species' === $field ) {
			foreach ( Species::all() as $species ) {
				$choices[ $species->id ] = $species->name;
			}
		} elseif ( 'location' === $field ) {
			foreach ( Locations::all() as $location ) {
				$choices[ $location->term_id ] = Locations::plain_name( $location );
			}
		} else {
			foreach ( Gear::of_kind( Catches::GEAR_FIELDS[ $field ] ) as $item ) {
				$choices[ $item->id ] = $item->label();
			}
		}

		return $choices;
	}

	/**
	 * Sets a species, location, whether the fish was kept or released, a combo, bait or terminal
	 * tackle item on the catches ticked, then goes back to the list saying so. Only that field
	 * changes: a combo brings its parts, and tackle becomes the catches' only tackle. wp-admin/edit.php
	 * has checked the form's nonce. Hooked to handle_bulk_actions-edit-creel_catch.
	 *
	 * @param string $back_to  Where the list goes back to.
	 * @param string $action   The bulk action.
	 * @param int[]  $post_ids The posts ticked.
	 * @return string Where the list goes back to.
	 */
	public static function set_field( string $back_to, string $action, array $post_ids ): string {
		$field = str_starts_with( $action, self::SET ) ? strstr( substr( $action, strlen( self::SET ) ), '-', true ) : false;
		if ( ! is_string( $field ) || ! array_key_exists( $field, self::set_groups() ) ) {
			return $back_to;
		}
		if ( ! current_user_can( Permissions::EDIT_CATCHES ) ) {
			wp_die( esc_html__( 'You can\'t change catches.', 'creel' ), 403 );
		}

		$set_to  = substr( $action, strlen( self::SET . $field . '-' ) );
		$back_to = remove_query_arg( array_values( self::SET_DONE ), $back_to );
		// Only what the list offers: a species or location of the journal's, active gear of the
		// field's kind, or Kept, Released or Not recorded.
		if ( '' === self::name_of( $field, $set_to ) ) {
			return add_query_arg( self::SET_DONE['failed'], $field, $back_to );
		}

		$value = match ( $field ) {
			'kept_or_released' => self::NOT_RECORDED === $set_to ? '' : $set_to,
			'tackle'           => array( absint( $set_to ) ),
			default            => absint( $set_to ),
		};
		$count = 0;
		foreach ( self::catches_ticked( $post_ids ) as $catch_id ) {
			if ( true === Catches::update( $catch_id, array( $field => $value ) ) ) {
				++$count;
			}
		}

		return add_query_arg(
			array(
				self::SET_DONE['to']    => $set_to,
				self::SET_DONE['field'] => $field,
				self::SET_DONE['count'] => $count,
			),
			$back_to
		);
	}

	/**
	 * The name of what a field can be set to in bulk (see set_choices()).
	 *
	 * @param string $field  The field, one of set_groups()'s.
	 * @param string $choice The species', location's or gear item's ID, or what Set kept or
	 *                       released sends, as the action sent it.
	 * @return string The name, or '' if the field can't be set to it.
	 */
	private static function name_of( string $field, string $choice ): string {
		// An ID's digits find its key, as PHP keeps whole numbers' keys as integers.
		return self::set_choices( $field )[ $choice ] ?? '';
	}

	/**
	 * Says what setting a field in bulk did, at the top of the catch list. Hooked to admin_notices.
	 */
	public static function render_set_notice(): void {
		if ( ! self::is_catch_list() ) {
			return;
		}

		$failed = self::filter_sent( self::SET_DONE['failed'] );
		if ( '' !== $failed ) {
			$message = match ( $failed ) {
				'species'          => __( 'No species was set: that species is no longer in your journal.', 'creel' ),
				'location'         => __( 'No location was set: that location is no longer in your journal.', 'creel' ),
				'kept_or_released' => __( 'Nothing was set: a catch is kept, released or not recorded.', 'creel' ),
				default            => __( 'No gear was set: that item is no longer in your gear.', 'creel' ),
			};
			wp_admin_notice( esc_html( $message ), array( 'type' => 'error' ) );
			return;
		}

		$field = self::filter_sent( self::SET_DONE['field'] );
		$name  = array_key_exists( $field, self::set_groups() ) ? self::name_of( $field, self::filter_sent( self::SET_DONE['to'] ) ) : '';
		$count = absint( self::filter_sent( self::SET_DONE['count'] ) );
		if ( '' === $name ) {
			return;
		}

		$message = match ( $field ) {
			/* translators: 1: the species' name, such as Walleye. 2: how many catches, such as 3. */
			'species'          => _n( '%1$s set as the species of %2$d catch.', '%1$s set as the species of %2$d catches.', $count, 'creel' ),
			/* translators: 1: the location's name, such as Mill Pond. 2: how many catches, such as 3. */
			'location'         => _n( '%1$s set as the location of %2$d catch.', '%1$s set as the location of %2$d catches.', $count, 'creel' ),
			/* translators: 1: Kept, Released or Not recorded. 2: how many catches, such as 3. */
			'kept_or_released' => _n( 'Kept or released set to %1$s on %2$d catch.', 'Kept or released set to %1$s on %2$d catches.', $count, 'creel' ),
			/* translators: 1: the combo's name, such as Combo 4. 2: how many catches, such as 3. */
			'combo'            => _n( '%1$s set as the combo of %2$d catch.', '%1$s set as the combo of %2$d catches.', $count, 'creel' ),
			/* translators: 1: the bait's name, such as Glow Grub. 2: how many catches, such as 3. */
			'bait'             => _n( '%1$s set as the bait of %2$d catch.', '%1$s set as the bait of %2$d catches.', $count, 'creel' ),
			/* translators: 1: the tackle item's name, such as Split Shot. 2: how many catches, such as 3. */
			default            => _n( '%1$s set as the terminal tackle of %2$d catch.', '%1$s set as the terminal tackle of %2$d catches.', $count, 'creel' ),
		};

		wp_admin_notice(
			esc_html( sprintf( $message, $name, $count ) ),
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
	 * Puts the catch list's columns in order: Cover, Title, Species, Location, Session, Caught and
	 * Comments, with Size, Kept or released, Bait and Privacy level beside the columns they go
	 * with, off by default (see hide_columns()). No Date: a catch's is when it was caught, which
	 * Caught shows in the catch's own time. Hooked to manage_creel_catch_posts_columns.
	 *
	 * @param array<string, string> $columns The columns, by name, their headings as HTML.
	 * @return array<string, string> The columns.
	 */
	public static function change_columns( array $columns ): array {
		$ours = array(
			// Read as part of the title cell, so it has no heading of its own but for screen readers.
			self::COLUMNS['cover']   => '<span class="screen-reader-text">' . esc_html__( 'Cover', 'creel' ) . '</span>',
			self::COLUMNS['size']    => esc_html__( 'Size', 'creel' ),
			self::COLUMNS['kept']    => esc_html__( 'Kept or released', 'creel' ),
			self::COLUMNS['bait']    => esc_html__( 'Bait', 'creel' ),
			self::COLUMNS['privacy'] => esc_html__( 'Privacy level', 'creel' ),
			self::COLUMNS['session'] => esc_html__( 'Session', 'creel' ),
			self::COLUMNS['caught']  => esc_html__( 'Caught', 'creel' ),
		);
		$columns[ 'taxonomy-' . Locations::TAXONOMY ] = esc_html__( 'Location', 'creel' );
		unset( $columns['date'] );

		$in_order = array();
		foreach ( array( 'cb', self::COLUMNS['cover'], 'title', 'taxonomy-' . Species::TAXONOMY, self::COLUMNS['size'], self::COLUMNS['kept'], self::COLUMNS['bait'], 'taxonomy-' . Locations::TAXONOMY, self::COLUMNS['privacy'], self::COLUMNS['session'], self::COLUMNS['caught'] ) as $name ) {
			if ( isset( $ours[ $name ] ) || isset( $columns[ $name ] ) ) {
				$in_order[ $name ] = $ours[ $name ] ?? $columns[ $name ];
			}
		}

		// Comments last, after any column another plugin adds.
		return $in_order + array_diff_key( $columns, array( 'comments' => '' ) ) + array_intersect_key( $columns, array( 'comments' => '' ) );
	}

	/**
	 * Lets Caught sort the list, newest first on the first click, and marks the list as sorted by
	 * it when no other order is picked (see order_by_caught()). Hooked to
	 * manage_edit-creel_catch_sortable_columns.
	 *
	 * @param array<string, string|array<int, string|bool>> $sortable The sortable columns, as WP_List_Table takes them.
	 * @return array<string, string|array<int, string|bool>> The columns.
	 */
	public static function make_caught_sortable( array $sortable ): array {
		unset( $sortable['date'] );
		// A catch's post date is when it was caught (see Catches::derive_post_fields()).
		$sortable[ self::COLUMNS['caught'] ] = array( 'date', true, __( 'Caught', 'creel' ), __( 'Table ordered by when the catch was caught.', 'creel' ), 'desc' );

		return $sortable;
	}

	/**
	 * Adds the Featured view beside WordPress's All, Published and Drafts: the catches the angler
	 * features, drafts included. As with WordPress's own views, it's left out while there are none.
	 * Hooked to views_edit-creel_catch.
	 *
	 * @param array<string, string> $views The views' links, as HTML, by name.
	 * @return array<string, string> The views.
	 */
	public static function add_featured_view( array $views ): array {
		$count   = Catches::count_featured();
		$current = self::is_featured_view();
		if ( ! $count && ! $current ) {
			return $views;
		}

		$link = sprintf(
			'<a href="%s"%s>%s</a>',
			esc_url( add_query_arg( self::FEATURED_VIEW, '1', admin_url( 'edit.php?post_type=' . Catches::POST_TYPE ) ) ),
			$current ? ' class="current" aria-current="page"' : '',
			sprintf(
				/* translators: %s: how many catches are featured, such as 3. */
				_n( 'Featured <span class="count">(%s)</span>', 'Featured <span class="count">(%s)</span>', $count, 'creel' ),
				esc_html( number_format_i18n( $count ) )
			)
		);

		// Before the Trash, as WordPress puts its Sticky view among the statuses.
		$trash = array_intersect_key( $views, array( 'trash' => '' ) );

		return array_diff_key( $views, $trash ) + array( self::FEATURED_VIEW => $link ) + $trash;
	}

	/**
	 * Prints the list's species, location and session filters, after WordPress's month. Each lists
	 * the journal's species, locations or sessions; one with none to pick from isn't shown. Hooked
	 * to restrict_manage_posts.
	 *
	 * @param string $post_type The list's post type.
	 */
	public static function render_filters( string $post_type ): void {
		if ( Catches::POST_TYPE !== $post_type ) {
			return;
		}

		// By slug, as WordPress's own query vars and the Species and Location columns' links take them.
		$species = array();
		foreach ( Species::all() as $each ) {
			$species[ (string) get_term_field( 'slug', $each->id, Species::TAXONOMY ) ] = $each->name;
		}
		$locations = array();
		foreach ( Locations::all() as $each ) {
			$locations[ $each->slug ] = Locations::plain_name( $each );
		}
		$sessions = array();
		foreach ( Sessions::newest_first() as $session_id ) {
			$sessions[ $session_id ] = self::session_label( $session_id );
		}

		if ( self::is_featured_view() ) {
			// Filtering keeps to the view.
			printf( '<input type="hidden" name="%s" value="1" />', esc_attr( self::FEATURED_VIEW ) );
		}
		self::render_filter( Species::TAXONOMY, __( 'Filter by species', 'creel' ), __( 'All species', 'creel' ), $species );
		self::render_filter( Locations::TAXONOMY, __( 'Filter by location', 'creel' ), __( 'All locations', 'creel' ), $locations );
		self::render_filter( self::SESSION_FILTER, __( 'Filter by fishing session', 'creel' ), __( 'All sessions', 'creel' ), $sessions );
	}

	/**
	 * Prints one of the list's filters, unless it has nothing to pick from.
	 *
	 * @param string                    $field   The filter's field.
	 * @param string                    $label   What it filters by, for screen readers.
	 * @param string                    $all     Its first choice, which doesn't filter.
	 * @param array<int|string, string> $choices Its other choices, labels by value.
	 */
	private static function render_filter( string $field, string $label, string $all, array $choices ): void {
		if ( ! $choices ) {
			return;
		}

		$picked = self::filter_sent( $field );
		?>
		<label class="screen-reader-text" for="<?php echo esc_attr( 'creel-filter-' . $field ); ?>"><?php echo esc_html( $label ); ?></label>
		<select id="<?php echo esc_attr( 'creel-filter-' . $field ); ?>" name="<?php echo esc_attr( $field ); ?>">
			<option value=""><?php echo esc_html( $all ); ?></option>
			<?php foreach ( $choices as $value => $choice ) : ?>
				<option value="<?php echo esc_attr( (string) $value ); ?>" <?php selected( $picked, (string) $value ); ?>><?php echo esc_html( $choice ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php
	}

	/**
	 * Lists the catches the filters pick, newest caught first unless another order is picked, in
	 * every view: WordPress's Drafts view would put the draft edited last first. WordPress filters
	 * by month, species and location itself. Hooked to pre_get_posts.
	 *
	 * @param \WP_Query $query The query.
	 */
	public static function filter_and_order( \WP_Query $query ): void {
		if ( ! is_admin() || ! $query->is_main_query() || ! self::is_catch_list() ) {
			return;
		}

		$meta_query = array();
		if ( self::is_featured_view() ) {
			$meta_query[] = Catches::featured_only();
		}
		$session_id = absint( self::filter_sent( self::SESSION_FILTER ) );
		if ( $session_id ) {
			$meta_query[] = Catches::in_session_only( $session_id );
		}
		if ( $meta_query ) {
			$query->set( 'meta_query', $meta_query );
		}

		if ( '' === self::filter_sent( 'orderby' ) ) {
			$query->set(
				'orderby',
				array(
					'date' => 'DESC',
					'ID'   => 'DESC',
				)
			);
		}
	}

	/**
	 * A filter's value as the list's form or address sent it, or ''.
	 *
	 * @param string $field The filter's field.
	 */
	private static function filter_sent( string $field ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Filtering a list changes nothing.
		return isset( $_GET[ $field ] ) && is_string( $_GET[ $field ] ) ? sanitize_text_field( wp_unslash( $_GET[ $field ] ) ) : '';
	}

	/**
	 * Whether the list shows its Featured view.
	 */
	private static function is_featured_view(): bool {
		return '1' === self::filter_sent( self::FEATURED_VIEW );
	}

	/**
	 * Hides Size, Kept or released, Bait and Privacy level until they're ticked under Screen
	 * Options. Hooked to default_hidden_columns.
	 *
	 * @param string[]   $hidden The columns hidden by default.
	 * @param \WP_Screen $screen The screen.
	 * @return string[] The columns.
	 */
	public static function hide_columns( array $hidden, \WP_Screen $screen ): array {
		if ( 'edit-' . Catches::POST_TYPE !== $screen->id ) {
			return $hidden;
		}

		return array( ...$hidden, self::COLUMNS['size'], self::COLUMNS['kept'], self::COLUMNS['bait'], self::COLUMNS['privacy'] );
	}

	/**
	 * Prints a catch's cell in one of creel's columns. Hooked to manage_creel_catch_posts_custom_column.
	 *
	 * @param string $column   The column.
	 * @param int    $catch_id The row's catch.
	 */
	public static function render_column( string $column, int $catch_id ): void {
		$fields = in_array( $column, self::COLUMNS, true ) ? Catches::get( $catch_id ) : null;
		if ( ! $fields ) {
			return;
		}

		$cell = match ( $column ) {
			self::COLUMNS['cover']   => List_Screens::picture_cell( Record_Files::cover( $catch_id ), $catch_id ),
			self::COLUMNS['session'] => self::session_cell( $fields->session ),
			self::COLUMNS['caught']  => self::caught_cell( $fields ),
			self::COLUMNS['size']    => self::size_cell( $fields ),
			self::COLUMNS['kept']    => self::kept_cell( $fields->kept_or_released ),
			self::COLUMNS['bait']    => self::bait_cell( $fields->gear->bait ),
			default                  => self::privacy_cell( $catch_id ),
		};

		echo $cell; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Each cell's HTML is escaped as it's made.
	}

	/**
	 * Whether a fish was kept or released.
	 *
	 * @param string $kept_or_released A key of Catches::kept_or_released_choices(), or '' if it wasn't recorded.
	 * @return string The cell's HTML.
	 */
	private static function kept_cell( string $kept_or_released ): string {
		return '' !== $kept_or_released
			? esc_html( Catches::kept_or_released_choices()[ $kept_or_released ] )
			: self::empty_cell( __( 'Not recorded', 'creel' ) );
	}

	/**
	 * A catch's fishing session, linked to the session's editor.
	 *
	 * @param int $session_id The session's ID, or 0 for none.
	 * @return string The cell's HTML.
	 */
	private static function session_cell( int $session_id ): string {
		if ( ! $session_id ) {
			return self::empty_cell( __( 'No session', 'creel' ) );
		}

		return self::edit_link( $session_id, self::session_label( $session_id ) );
	}

	/**
	 * When a catch was caught, by the clock where it was caught: its date, and its time if it has one.
	 *
	 * @param Catch_Fields $fields The catch.
	 * @return string The cell's HTML.
	 */
	private static function caught_cell( Catch_Fields $fields ): string {
		if ( '' === $fields->local_date ) {
			return self::empty_cell( __( 'No date', 'creel' ) );
		}

		return esc_html( Local_Time::caught_label( $fields->local_date, $fields->local_time ) );
	}

	/**
	 * A catch's length and weight, in the site's units, and the estimate of one it lacks, greyed.
	 *
	 * @param Catch_Fields $fields The catch.
	 * @return string The cell's HTML.
	 */
	private static function size_cell( Catch_Fields $fields ): string {
		$units     = Settings::units();
		$estimates = Species::estimated_sizes( $fields->species, $fields->length_cm, $fields->weight_kg );
		$sizes     = array_filter(
			array(
				Units::length_html( $fields->length_cm, $estimates['length_cm'], $units ),
				Units::weight_html( $fields->weight_kg, $estimates['weight_kg'], $units ),
			)
		);

		return $sizes ? implode( ' · ', $sizes ) : self::empty_cell( __( 'Not measured', 'creel' ) );
	}

	/**
	 * The bait a catch was caught on.
	 *
	 * @param int $bait_id The bait's gear item, or 0 for none.
	 * @return string The cell's HTML.
	 */
	private static function bait_cell( int $bait_id ): string {
		$bait = $bait_id ? Gear::get( $bait_id ) : null;

		return $bait ? esc_html( $bait->label() ) : self::empty_cell( __( 'No bait', 'creel' ) );
	}

	/**
	 * The privacy level that applies to a catch today, with where it comes from when that isn't
	 * the catch's own: "(location)" or "(site)", whose default or fade-to level it is.
	 *
	 * @param int $catch_id The catch's ID.
	 * @return string The cell's HTML.
	 */
	private static function privacy_cell( int $catch_id ): string {
		$label  = Settings::level_labels()[ Catches::effective_level( $catch_id ) ];
		$set_by = Catches::level_set_by( $catch_id );
		if ( 'catch' === $set_by ) {
			return esc_html( $label );
		}

		return esc_html(
			'location' === $set_by
				/* translators: %s: a privacy level a catch takes from its location, such as Location name only. */
				? sprintf( __( '%s (location)', 'creel' ), $label )
				/* translators: %s: a privacy level a catch takes from the site's settings, such as Approximate. */
				: sprintf( __( '%s (site)', 'creel' ), $label )
		);
	}

	/**
	 * An empty cell, as WordPress's own columns draw one: a dash, and what it means for screen readers.
	 *
	 * @param string $meaning What the empty cell means, such as No date.
	 * @return string The cell's HTML.
	 */
	private static function empty_cell( string $meaning ): string {
		return '<span aria-hidden="true">&#8212;</span><span class="screen-reader-text">' . esc_html( $meaning ) . '</span>';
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
