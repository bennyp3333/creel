<?php
/**
 * Session_Edit_Screen class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * A fishing session's edit screen: WordPress's classic edit screen, with the story in its
 * formatting box, WordPress's featured image box as the Cover box, and creel's When, Where,
 * Catches and Private note boxes.
 *
 * WordPress saves the form itself (title, story, status and the Cover box's photo). creel's fields
 * are declared to the data layer just before, and the data layer keeps a session without a date
 * from being published. The screen then says what's missing (Publish_Notice).
 */
final class Session_Edit_Screen {

	/**
	 * The name and action of the nonce that proves creel's fields came from this screen.
	 */
	private const NONCE = 'creel_session_nonce';

	/**
	 * The form's fields sent as typed or picked: form field names by session field.
	 */
	private const FIELDS = array(
		'local_date' => 'creel_local_date',
		'start_time' => 'creel_start_time',
		'end_time'   => 'creel_end_time',
		'utc_offset' => 'creel_utc_offset',
	);

	/**
	 * The Where box's location field: a location's name, picked or typed.
	 */
	private const LOCATION_FIELD = 'creel_location';

	/**
	 * The Private note box's field.
	 */
	private const PRIVATE_NOTE_FIELD = 'creel_private_note';

	/**
	 * Keeps sessions on the classic edit screen, never the block editor. Hooked to use_block_editor_for_post_type.
	 *
	 * @param bool   $use_block_editor Whether WordPress would use the block editor.
	 * @param string $post_type        The post type being edited.
	 */
	public static function use_block_editor( bool $use_block_editor, string $post_type ): bool {
		return Sessions::POST_TYPE === $post_type ? false : $use_block_editor;
	}

	/**
	 * Says what an empty title box means on a session's edit screen. Hooked to enter_title_here.
	 *
	 * @param string   $placeholder The title box's placeholder.
	 * @param \WP_Post $post        The post being edited.
	 */
	public static function title_placeholder( string $placeholder, \WP_Post $post ): string {
		return Sessions::POST_TYPE === $post->post_type ? __( 'Made from the location and date', 'creel' ) : $placeholder;
	}

	/**
	 * Says under the title box how a session's title is made, and what the box below is for.
	 * Hooked to edit_form_after_title.
	 *
	 * @param \WP_Post $post The post being edited.
	 */
	public static function render_title_help( \WP_Post $post ): void {
		if ( Sessions::POST_TYPE !== $post->post_type ) {
			return;
		}
		?>
		<p class="description"><?php esc_html_e( 'The title is made from the location and date, and follows them. It never names a Hidden location. Type your own to keep it, or empty the box to have it made again.', 'creel' ); ?></p>
		<h2 class="creel-story-heading"><?php esc_html_e( 'The story of the day', 'creel' ); ?></h2>
		<?php
	}

	/**
	 * Says in the Cover box (WordPress's featured image box) what a session's cover falls back to.
	 * Hooked to admin_post_thumbnail_html.
	 *
	 * @param string $html    The box's HTML.
	 * @param int    $post_id The post being edited.
	 */
	public static function render_cover_help( string $html, int $post_id ): string {
		if ( Sessions::POST_TYPE !== get_post_type( $post_id ) ) {
			return $html;
		}

		return $html . '<p class="description">' . esc_html__( 'Left empty, the cover is the first photo in the story, then the cover of the first catch visitors see, then the poster of the first video in the story. Lists, cards and link previews show it.', 'creel' ) . '</p>';
	}

	/**
	 * Adds creel's boxes to a session's edit screen. Hooked to add_meta_boxes_creel_session.
	 */
	public static function add_meta_boxes(): void {
		add_meta_box( 'creel-session-when', __( 'When', 'creel' ), array( self::class, 'render_when_box' ), Sessions::POST_TYPE, 'side', 'high' );
		add_meta_box( 'creel-session-where', __( 'Where', 'creel' ), array( self::class, 'render_where_box' ), Sessions::POST_TYPE, 'side', 'high' );
		add_meta_box( 'creel-session-catches', __( 'Catches', 'creel' ), array( self::class, 'render_catches_box' ), Sessions::POST_TYPE, 'normal', 'high' );
		add_meta_box( 'creel-session-private-note', __( 'Private note', 'creel' ), array( self::class, 'render_private_note_box' ), Sessions::POST_TYPE, 'normal' );
	}

	/**
	 * Prints the When box: the date, start, end and UTC offset by the clock where the angler fished.
	 *
	 * @param \WP_Post $post The session.
	 */
	public static function render_when_box( \WP_Post $post ): void {
		$fields = Sessions::get( $post->ID );
		wp_nonce_field( self::NONCE, self::NONCE );
		?>
		<p class="description"><?php esc_html_e( 'As the clock read where you fished.', 'creel' ); ?></p>
		<p>
			<label for="creel-local-date"><?php esc_html_e( 'Date', 'creel' ); ?></label><br>
			<input type="date" id="creel-local-date" name="<?php echo esc_attr( self::FIELDS['local_date'] ); ?>" value="<?php echo esc_attr( $fields->local_date ); ?>" aria-describedby="creel-local-date-help">
			<span id="creel-local-date-help" class="description"><?php esc_html_e( 'Needed to publish.', 'creel' ); ?></span>
		</p>
		<p>
			<label for="creel-start-time"><?php esc_html_e( 'Start', 'creel' ); ?></label><br>
			<input type="time" id="creel-start-time" name="<?php echo esc_attr( self::FIELDS['start_time'] ); ?>" value="<?php echo esc_attr( $fields->start_time ); ?>">
		</p>
		<p>
			<label for="creel-end-time"><?php esc_html_e( 'End', 'creel' ); ?></label><br>
			<input type="time" id="creel-end-time" name="<?php echo esc_attr( self::FIELDS['end_time'] ); ?>" value="<?php echo esc_attr( $fields->end_time ); ?>" aria-describedby="creel-end-time-help">
			<span id="creel-end-time-help" class="description"><?php esc_html_e( 'An end before the start is on the next day. Leave either empty if you don\'t know.', 'creel' ); ?></span>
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
				<?php foreach ( Local_Time::offsets() as $offset ) : ?>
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
	 * Prints the Where box: the session's location, picked from the locations as the angler types
	 * or typed as a new one. A session with no location is filled in with its first catch's, which
	 * saving the form keeps.
	 *
	 * @param \WP_Post $post The session.
	 */
	public static function render_where_box( \WP_Post $post ): void {
		$fields = Sessions::get( $post->ID );
		$filled = $fields->location ? null : Sessions::first_catch_location( $fields );
		$shown  = $fields->location ?? $filled;
		?>
		<p class="creel-location">
			<label for="creel-location"><?php esc_html_e( 'Location', 'creel' ); ?></label><br>
			<input type="text" id="creel-location" class="widefat" name="<?php echo esc_attr( self::LOCATION_FIELD ); ?>" value="<?php echo esc_attr( $shown ? Locations::plain_name( $shown ) : '' ); ?>" list="creel-location-list" autocomplete="off" aria-describedby="creel-location-help">
			<datalist id="creel-location-list">
				<?php foreach ( Locations::all() as $location ) : ?>
					<option value="<?php echo esc_attr( Locations::plain_name( $location ) ); ?>"></option>
				<?php endforeach; ?>
			</datalist>
			<span id="creel-location-help" class="description"><?php esc_html_e( 'Pick one as you type, or type a new name to add it. A Hidden location is never shown on the site.', 'creel' ); ?></span>
			<?php if ( $filled ) : ?>
				<span class="description"><?php esc_html_e( 'Filled in from its first catch.', 'creel' ); ?></span>
			<?php endif; ?>
		</p>
		<?php
	}

	/**
	 * Prints the Catches box: the session's catches in the order they were caught, each marked if
	 * it was made outside the session's times, and a link that adds a catch to the session, starting
	 * on its date.
	 *
	 * @param \WP_Post $post The session.
	 */
	public static function render_catches_box( \WP_Post $post ): void {
		$catches = Sessions::get( $post->ID )->catches;
		if ( ! $catches ) {
			?>
			<p><?php esc_html_e( 'No catches yet. Add one here, or group catches into this session from the catch list.', 'creel' ); ?></p>
			<?php
		} else {
			?>
			<ul class="creel-session-catches">
				<?php foreach ( $catches as $catch_id ) : ?>
					<li>
						<?php $fields = Catches::get( $catch_id ); ?>
						<a href="<?php echo esc_url( (string) get_edit_post_link( $catch_id, 'url' ) ); ?>"><?php echo esc_html( '' !== $fields->title ? $fields->title : __( '(no title)', 'creel' ) ); ?></a>
						<?php
						if ( '' !== $fields->local_time ) {
							echo ' · ' . esc_html( Local_Time::time_label( $fields->local_time ) );
						}
						if ( 'publish' !== get_post_status( $catch_id ) ) {
							echo ' · ' . esc_html( get_post_status_object( get_post_status( $catch_id ) )->label );
						}
						if ( Sessions::is_outside_times( $catch_id ) ) {
							echo ' · <strong>' . esc_html__( 'Outside the session\'s times', 'creel' ) . '</strong>';
						}
						?>
					</li>
				<?php endforeach; ?>
			</ul>
			<?php
		}

		if ( 'auto-draft' !== $post->post_status && current_user_can( get_post_type_object( Catches::POST_TYPE )->cap->create_posts ) ) {
			$add = add_query_arg(
				array(
					'post_type'                         => Catches::POST_TYPE,
					Record_Editor_Screen::SESSION_FIELD => $post->ID,
				),
				admin_url( 'post-new.php' )
			);
			?>
			<p><a class="button" href="<?php echo esc_url( $add ); ?>"><?php esc_html_e( 'Add a catch', 'creel' ); ?></a></p>
			<?php
		}
	}

	/**
	 * Prints the Private note box: the angler's own note, never shown on the site.
	 *
	 * @param \WP_Post $post The session.
	 */
	public static function render_private_note_box( \WP_Post $post ): void {
		?>
		<label for="creel-private-note" class="screen-reader-text"><?php esc_html_e( 'Private note', 'creel' ); ?></label>
		<textarea id="creel-private-note" name="<?php echo esc_attr( self::PRIVATE_NOTE_FIELD ); ?>" rows="3" class="large-text" aria-describedby="creel-private-note-help"><?php echo esc_textarea( Sessions::private_note( $post->ID ) ); ?></textarea>
		<p id="creel-private-note-help" class="description"><?php esc_html_e( 'Only for you: it\'s seen here and nowhere on the site.', 'creel' ); ?></p>
		<?php
	}

	/**
	 * When a session ran, as the edit screens write it: "December 11, 2026, 6:00 am to 11:30 am",
	 * with "the next day" for an end after midnight, in the site's date and time formats.
	 *
	 * @param Session_Fields $fields The session's fields.
	 */
	public static function times_label( Session_Fields $fields ): string {
		$date  = '' !== $fields->local_date ? Local_Time::date_label( $fields->local_date ) : '';
		$times = Local_Time::span_label( $fields->start_time, $fields->end_time );

		/* translators: 1: a fishing session's date, such as December 11, 2026. 2: its times, such as 6:00 am to 11:30 am. */
		return '' !== $times ? sprintf( __( '%1$s, %2$s', 'creel' ), $date, $times ) : $date;
	}

	/**
	 * Declares the form's fields to the data layer as it's sent, before WordPress saves the
	 * session. Hooked to load-post.php, which runs before wp-admin/post.php handles the form.
	 */
	public static function declare_form_changes(): void {
		if ( ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE ) ) {
			return;
		}

		$session_id = isset( $_POST['post_ID'] ) ? absint( $_POST['post_ID'] ) : 0;
		if ( ! isset( $_POST['action'] ) || 'editpost' !== $_POST['action']
			|| Sessions::POST_TYPE !== get_post_type( $session_id )
			|| ! current_user_can( 'edit_post', $session_id ) ) {
			return;
		}

		$stored  = Sessions::get( $session_id );
		$changes = array();
		foreach ( self::FIELDS as $field => $form_field ) {
			if ( isset( $_POST[ $form_field ] ) ) {
				$changes[ $field ] = sanitize_text_field( wp_unslash( $_POST[ $form_field ] ) );
			}
		}

		if ( isset( $_POST[ self::PRIVATE_NOTE_FIELD ] ) ) {
			$changes['private_note'] = wp_unslash( $_POST[ self::PRIVATE_NOTE_FIELD ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Plain text, escaped wherever it's shown.
		}

		// A title typed over the one shown is the angler's own; emptying the box brings back the made one.
		if ( isset( $_POST['post_title'] ) ) {
			$typed = sanitize_text_field( wp_unslash( $_POST['post_title'] ) );
			if ( $typed !== $stored->title ) {
				$changes['title'] = $typed;
			}
		}

		// A location's name typed over the one shown picks that location, or makes a new one.
		if ( isset( $_POST[ self::LOCATION_FIELD ] ) ) {
			$typed = trim( sanitize_text_field( wp_unslash( $_POST[ self::LOCATION_FIELD ] ) ) );
			$shown = $stored->location ? Locations::plain_name( $stored->location ) : '';
			if ( $shown !== $typed ) {
				$changes['location'] = '' === $typed ? null : $typed;
			}
		}

		// A field the browser sent malformed keeps its stored value.
		$changes = array_filter(
			$changes,
			static fn( mixed $value, string $field ): bool => true === Sessions::validate( array( $field => $value ) ),
			ARRAY_FILTER_USE_BOTH
		);

		Sessions::declare_changes( $session_id, $changes );
	}
}
