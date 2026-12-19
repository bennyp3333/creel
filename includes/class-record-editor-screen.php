<?php
/**
 * Record_Editor_Screen class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * creel's editor for a catch, in place of WordPress's edit screen on Add New and Edit: photo
 * import's Fill in screen under a bar holding the catch's title and its Save draft, Publish,
 * Feature and ⋯ actions. It's a React app (src/record-editor.js) that reads and saves the catch
 * through its REST route, and adds files through creel's uploader; this prints where it goes and
 * what it needs to know.
 *
 * WordPress's own addresses stay (post-new.php and post.php), so every Edit link keeps working, but
 * none of its boxes show: no Publish box, featured image, Discussion or slug, and no post locking
 * or autosave, as creel has one angler.
 */
final class Record_Editor_Screen {

	/**
	 * The argument a fishing session's Add a catch link opens Add New with
	 * (post-new.php?creel_session=): the session's ID. The new catch starts in it.
	 */
	public const SESSION_FIELD = 'creel_session';

	/**
	 * Keeps catches off the block editor, wherever WordPress asks before it asks whether the editor
	 * is replaced. Hooked to use_block_editor_for_post_type.
	 *
	 * @param bool   $use_block_editor Whether WordPress would use the block editor.
	 * @param string $post_type        The post type being edited.
	 */
	public static function use_block_editor( bool $use_block_editor, string $post_type ): bool {
		return Catches::POST_TYPE === $post_type ? false : $use_block_editor;
	}

	/**
	 * Draws the catch editor in place of WordPress's edit screen for a catch, on Add New and Edit.
	 * WordPress has drawn nothing yet, and draws the page's foot after. Hooked to replace_editor.
	 *
	 * @param bool     $replace Whether another plugin replaces the editor.
	 * @param \WP_Post $post    The post being edited.
	 * @return bool Whether the editor is replaced.
	 */
	public static function replace_editor( bool $replace, \WP_Post $post ): bool {
		if ( $replace || Catches::POST_TYPE !== $post->post_type ) {
			return $replace;
		}

		// WordPress asks first while it works out the screen, before the page starts (WP_Screen
		// wants to know whether it's the block editor): the answer, then, and nothing drawn.
		if ( ! did_action( 'current_screen' ) ) {
			return true;
		}

		wp_enqueue_script( Assets::RECORD_EDITOR );
		wp_enqueue_style( Assets::RECORD_EDITOR );

		require_once ABSPATH . 'wp-admin/admin-header.php';
		self::print_editor( $post );

		return true;
	}

	/**
	 * Prints where the editor goes, with what it needs to know of the catch and the site.
	 *
	 * @param \WP_Post $post The catch.
	 */
	public static function print_editor( \WP_Post $post ): void {
		?>
		<div class="wrap creel-editor-wrap">
			<?php // wp-admin puts its notices here, above the editor, not after the first heading. ?>
			<hr class="wp-header-end">
			<div class="creel-record-editor" data-record="catch" data-settings="<?php echo esc_attr( (string) wp_json_encode( self::catch_settings( $post ) ) ); ?>">
				<h1><?php echo esc_html( self::heading( $post ) ); ?></h1>
				<p class="hide-if-js"><?php esc_html_e( 'The catch editor needs JavaScript.', 'creel' ); ?></p>
			</div>
		</div>
		<?php
	}

	/**
	 * What the catch editor needs to know: what Fill in does (see Photo_Import_Screen::settings()),
	 * and the catch, the heading over its title, where All Catches and Add New are, and the fishing
	 * session a new catch was opened from, which it starts in.
	 *
	 * @param \WP_Post $post The catch.
	 * @return array<string, mixed> The settings: catch (its ID), isNew (whether it's the catch Add
	 *                              New made, not yet saved), heading, editHeading (the heading
	 *                              once it's saved), listUrl, addNewUrl, and session: the
	 *                              session's id, title, whether it's a draft, and its date, or
	 *                              null.
	 */
	private static function catch_settings( \WP_Post $post ): array {
		$session_id = self::session_asked_for( $post );
		$session    = $session_id ? Sessions::get( $session_id ) : null;

		return Photo_Import_Screen::settings() + array(
			'catch'       => $post->ID,
			'isNew'       => 'auto-draft' === $post->post_status,
			'heading'     => self::heading( $post ),
			'editHeading' => get_post_type_object( Catches::POST_TYPE )->labels->edit_item,
			'listUrl'     => admin_url( 'edit.php?post_type=' . Catches::POST_TYPE ),
			'addNewUrl'   => admin_url( 'post-new.php?post_type=' . Catches::POST_TYPE ),
			'session'     => $session ? array(
				'id'    => $session_id,
				'title' => self::session_title( $session_id ),
				'draft' => Sessions::is_unpublished( $session_id ),
				'date'  => $session->local_date,
			) : null,
		);
	}

	/**
	 * A fishing session's title as wp-admin writes it, or "(no title)".
	 *
	 * @param int $session_id The session's ID.
	 */
	public static function session_title( int $session_id ): string {
		$title = (string) Sessions::get( $session_id )?->title;

		return '' !== $title ? $title : __( '(no title)', 'creel' );
	}

	/**
	 * Warns over the catch editor when the catch was made outside its fishing session's times. It's
	 * saved as it is. Hooked to admin_notices.
	 */
	public static function render_session_warning(): void {
		$screen = get_current_screen();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only decides whether to show a notice.
		$catch_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		if ( ! $screen || 'post' !== $screen->base || Catches::POST_TYPE !== $screen->post_type || ! Sessions::is_outside_times( $catch_id ) ) {
			return;
		}

		wp_admin_notice(
			esc_html(
				sprintf(
					/* translators: %s: when the catch's fishing session ran, such as "December 11, 2026, 6:00 am to 11:30 am". */
					__( 'This catch\'s time is outside its fishing session\'s times (%s). It\'s saved as it is: check the time, or the session\'s times.', 'creel' ),
					Session_Edit_Screen::times_label( Sessions::get( Catches::get( $catch_id )->session ) )
				)
			),
			array( 'type' => 'warning' )
		);
	}

	/**
	 * The fishing session a new catch was opened from, by the session's Add a catch link.
	 *
	 * @param \WP_Post $post The catch being edited.
	 * @return int The session's ID, or 0 for none or a catch that isn't new.
	 */
	private static function session_asked_for( \WP_Post $post ): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only starts the editor in a session, which saving it checks.
		$session_id = isset( $_GET[ self::SESSION_FIELD ] ) ? absint( $_GET[ self::SESSION_FIELD ] ) : 0;

		return 'auto-draft' === $post->post_status && true === Catches::validate( array( 'session' => $session_id ) ) && current_user_can( 'edit_post', $session_id ) ? $session_id : 0;
	}

	/**
	 * The heading over the catch's title: Add New Catch for the catch Add New made, else Edit Catch.
	 *
	 * @param \WP_Post $post The catch.
	 */
	private static function heading( \WP_Post $post ): string {
		$labels = get_post_type_object( $post->post_type )->labels;

		return 'auto-draft' === $post->post_status ? $labels->add_new_item : $labels->edit_item;
	}
}
