<?php
/**
 * Catch_Edit_Screen class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * A catch's edit screen: WordPress's classic edit screen, with creel's boxes.
 *
 * WordPress saves the form itself (title, status and the Species box). creel's fields are declared
 * to the data layer just before, and the data layer keeps a catch that lacks a species or a date
 * from being published. The screen then says what's missing.
 */
final class Catch_Edit_Screen {

	/**
	 * The name and action of the nonce that proves the When box's fields came from this screen.
	 */
	private const NONCE = 'creel_catch_nonce';

	/**
	 * The fields of the When box: form field names by catch field.
	 */
	private const FIELDS = array(
		'local_date' => 'creel_local_date',
		'local_time' => 'creel_local_time',
		'utc_offset' => 'creel_utc_offset',
	);

	/**
	 * The query argument that brings the edit screen back after a refused publish.
	 */
	private const NOT_PUBLISHED = 'creel_not_published';

	/**
	 * Keeps catches on the classic edit screen, never the block editor. Hooked to use_block_editor_for_post_type.
	 *
	 * @param bool   $use_block_editor Whether WordPress would use the block editor.
	 * @param string $post_type        The post type being edited.
	 */
	public static function use_block_editor( bool $use_block_editor, string $post_type ): bool {
		return Catches::POST_TYPE === $post_type ? false : $use_block_editor;
	}

	/**
	 * Adds creel's boxes to a catch's edit screen. Hooked to add_meta_boxes_creel_catch.
	 */
	public static function add_meta_boxes(): void {
		add_meta_box( 'creel-catch-when', __( 'When', 'creel' ), array( self::class, 'render_when_box' ), Catches::POST_TYPE, 'normal', 'high' );
	}

	/**
	 * Prints the When box: the date, time of day and UTC offset by the clock where the fish was caught.
	 *
	 * @param \WP_Post $post The catch.
	 */
	public static function render_when_box( \WP_Post $post ): void {
		$fields = Catches::get( $post->ID );
		wp_nonce_field( self::NONCE, self::NONCE );
		?>
		<p class="description"><?php esc_html_e( 'As the clock read where the fish was caught.', 'creel' ); ?></p>
		<p>
			<label for="creel-local-date"><?php esc_html_e( 'Date', 'creel' ); ?></label><br>
			<input type="date" id="creel-local-date" name="<?php echo esc_attr( self::FIELDS['local_date'] ); ?>" value="<?php echo esc_attr( $fields->local_date ); ?>" aria-describedby="creel-local-date-help">
			<span id="creel-local-date-help" class="description"><?php esc_html_e( 'Needed to publish.', 'creel' ); ?></span>
		</p>
		<p>
			<label for="creel-local-time"><?php esc_html_e( 'Time of day', 'creel' ); ?></label><br>
			<input type="time" id="creel-local-time" name="<?php echo esc_attr( self::FIELDS['local_time'] ); ?>" value="<?php echo esc_attr( $fields->local_time ); ?>" aria-describedby="creel-local-time-help">
			<span id="creel-local-time-help" class="description"><?php esc_html_e( 'Leave it empty if you don\'t know.', 'creel' ); ?></span>
		</p>
		<p>
			<label for="creel-utc-offset"><?php esc_html_e( 'UTC offset', 'creel' ); ?></label><br>
			<select id="creel-utc-offset" name="<?php echo esc_attr( self::FIELDS['utc_offset'] ); ?>">
				<option value="">
					<?php
					/* translators: %s: a time zone, such as America/Chicago. */
					echo esc_html( sprintf( __( '%s time on that date', 'creel' ), $fields->time_zone ) );
					?>
				</option>
				<?php foreach ( self::offsets() as $offset ) : ?>
					<option value="<?php echo esc_attr( $offset ); ?>" <?php selected( $fields->utc_offset_given ? $fields->utc_offset : '', $offset ); ?>>
						<?php
						/* translators: %s: an offset from UTC, such as -05:00. */
						echo esc_html( sprintf( __( 'UTC%s', 'creel' ), $offset ) );
						?>
					</option>
				<?php endforeach; ?>
			</select>
		</p>
		<?php
	}

	/**
	 * Declares the When box's fields to the data layer as the form is sent, before WordPress saves
	 * the catch. Hooked to load-post.php, which runs before wp-admin/post.php handles the form.
	 */
	public static function declare_form_changes(): void {
		if ( ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE ) ) {
			return;
		}

		$catch_id = isset( $_POST['post_ID'] ) ? absint( $_POST['post_ID'] ) : 0;
		if ( ! isset( $_POST['action'] ) || 'editpost' !== $_POST['action']
			|| Catches::POST_TYPE !== get_post_type( $catch_id )
			|| ! current_user_can( 'edit_post', $catch_id ) ) {
			return;
		}

		$changes = array();
		foreach ( self::FIELDS as $field => $form_field ) {
			if ( ! isset( $_POST[ $form_field ] ) ) {
				continue;
			}
			$value = sanitize_text_field( wp_unslash( $_POST[ $form_field ] ) );
			// A field the browser sent malformed keeps its stored value.
			if ( true === Catches::validate( array( $field => $value ) ) ) {
				$changes[ $field ] = $value;
			}
		}

		Catches::declare_changes( $catch_id, $changes );
	}

	/**
	 * When the form asked for a catch to be published but it was saved as a draft, brings the edit
	 * screen back saying so, instead of WordPress's "published" or "updated". The form asks for it
	 * when Publish is pressed, or when Update is pressed with the status left at Published.
	 * Hooked to redirect_post_location.
	 *
	 * @param string $location The edit screen's address.
	 * @param int    $post_id  The saved post's ID.
	 */
	public static function flag_refused_publish( string $location, int $post_id ): string {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- wp-admin/post.php checked the form's nonce.
		$asked_to_publish = isset( $_POST['publish'] )
			|| ( isset( $_POST['post_status'] ) && 'publish' === $_POST['post_status'] );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( ! $asked_to_publish || Catches::POST_TYPE !== get_post_type( $post_id ) || 'publish' === get_post_status( $post_id ) ) {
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
	 * Says why a catch wasn't published, on its edit screen. Hooked to admin_notices.
	 */
	public static function render_notices(): void {
		$screen = get_current_screen();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only decides whether to show a notice.
		if ( ! $screen || 'post' !== $screen->base || Catches::POST_TYPE !== $screen->post_type || empty( $_GET[ self::NOT_PUBLISHED ] ) || empty( $_GET['post'] ) ) {
			return;
		}

		$missing = Catches::missing_to_publish( (int) $_GET['post'] );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( ! $missing ) {
			return;
		}

		wp_admin_notice(
			esc_html(
				sprintf(
					/* translators: %s: why the catch can't be published, such as "A catch needs a species to be published." */
					__( 'Saved as a draft. %s', 'creel' ),
					Catches::publish_refusal( $missing )->get_error_message()
				)
			),
			array( 'type' => 'error' )
		);
	}

	/**
	 * Every offset from UTC in quarter hours, from -12:00 to +14:00.
	 *
	 * @return string[]
	 */
	private static function offsets(): array {
		$offsets = array();
		for ( $minutes = -12 * 60; $minutes <= 14 * 60; $minutes += 15 ) {
			$offsets[] = sprintf( '%s%02d:%02d', $minutes < 0 ? '-' : '+', intdiv( abs( $minutes ), 60 ), abs( $minutes ) % 60 );
		}

		return $offsets;
	}
}
