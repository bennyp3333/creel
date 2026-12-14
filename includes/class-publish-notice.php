<?php
/**
 * Publish_Notice class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * What the edit screens of catches and fishing sessions say when the angler asked to publish one
 * that lacks what it needs. Their data layers keep it a draft; this brings the edit screen back
 * saying what's missing, instead of WordPress's "published" or "updated".
 */
final class Publish_Notice {

	/**
	 * The query argument that brings the edit screen back after a refused publish.
	 */
	private const NOT_PUBLISHED = 'creel_not_published';

	/**
	 * When the form asked for a record to be published but it was saved as a draft, brings the edit
	 * screen back saying so. The form asks for it when Publish is pressed, or when Update is pressed
	 * with the status left at Published. Hooked to redirect_post_location.
	 *
	 * @param string $location The edit screen's address.
	 * @param int    $post_id  The saved post's ID.
	 */
	public static function flag_refused_publish( string $location, int $post_id ): string {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- wp-admin/post.php checked the form's nonce.
		$asked_to_publish = isset( $_POST['publish'] )
			|| ( isset( $_POST['post_status'] ) && 'publish' === $_POST['post_status'] );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( ! $asked_to_publish || ! self::data_layer( (string) get_post_type( $post_id ) ) || 'publish' === get_post_status( $post_id ) ) {
			return $location;
		}

		return add_query_arg(
			array(
				'message'           => 10, // WordPress's "draft updated".
				self::NOT_PUBLISHED => 1,
			),
			$location
		);
	}

	/**
	 * Says why a record wasn't published, on its edit screen. Hooked to admin_notices.
	 */
	public static function render(): void {
		$screen = get_current_screen();
		$layer  = $screen ? self::data_layer( $screen->post_type ) : null;
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only decides whether to show a notice.
		if ( ! $layer || 'post' !== $screen->base || empty( $_GET[ self::NOT_PUBLISHED ] ) || empty( $_GET['post'] ) ) {
			return;
		}

		$missing = $layer::missing_to_publish( (int) $_GET['post'] );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( ! $missing ) {
			return;
		}

		wp_admin_notice(
			esc_html(
				sprintf(
					/* translators: %s: why the record can't be published, such as "A catch needs a species to be published." */
					__( 'Saved as a draft. %s', 'creel' ),
					$layer::publish_refusal( $missing )->get_error_message()
				)
			),
			array( 'type' => 'error' )
		);
	}

	/**
	 * The data layer of a post type whose records need something to be published.
	 *
	 * @param string $post_type The post type.
	 * @return class-string<Catches|Sessions>|null The data layer's class, or null for another type.
	 */
	private static function data_layer( string $post_type ): ?string {
		return match ( $post_type ) {
			Catches::POST_TYPE  => Catches::class,
			Sessions::POST_TYPE => Sessions::class,
			default             => null,
		};
	}
}
