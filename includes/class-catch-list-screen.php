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
 * that features a catch, or stops featuring it, in one click, and the title typed in Quick Edit.
 */
final class Catch_List_Screen {

	/**
	 * The admin-post action that features a catch or stops featuring it, and its nonce's prefix.
	 */
	public const FEATURE = 'creel_feature_catch';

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
			Catch_Edit_Screen::title_change( sanitize_text_field( wp_unslash( $_POST['post_title'] ) ), Catches::get( $catch_id ) )
		);
	}
}
