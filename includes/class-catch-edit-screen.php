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
 * WordPress saves the form itself (title and status). creel's fields, the species included, are declared
 * to the data layer just before, and the data layer keeps a catch that lacks a species or a date
 * from being published. The screen then says what's missing (Publish_Notice).
 */
final class Catch_Edit_Screen {

	/**
	 * The name and action of the nonce that proves the When box's fields came from this screen.
	 */
	private const NONCE = 'creel_catch_nonce';

	/**
	 * The form's fields sent as typed or picked: form field names by catch field.
	 */
	private const FIELDS = array(
		'local_date'       => 'creel_local_date',
		'local_time'       => 'creel_local_time',
		'utc_offset'       => 'creel_utc_offset',
		'kept_or_released' => 'creel_kept_or_released',
		'privacy_level'    => 'creel_privacy_level',
	);

	/**
	 * The Where box's position: form field names by part.
	 */
	private const POSITION_FIELDS = array(
		'latitude'  => 'creel_latitude',
		'longitude' => 'creel_longitude',
	);

	/**
	 * The Where box's location field: a location's name, picked or typed.
	 */
	private const LOCATION_FIELD = 'creel_location';

	/**
	 * The When box's fishing session field: a session's ID, or '' for none. A new catch's edit
	 * screen opened from a session (post-new.php?creel_session=) starts with it.
	 */
	public const SESSION_FIELD = 'creel_session';

	/**
	 * The Details box's species picker: form field names by part. The name is picked or typed; the
	 * ID is the species picked, kept by the picker's script.
	 */
	private const SPECIES_FIELDS = array(
		'name' => 'creel_species',
		'id'   => 'creel_species_id',
	);

	/**
	 * The Gear box's fields, sent as creel_gear[combo], creel_gear[rod]… and creel_gear[tackle][0],
	 * creel_gear[tackle][1]…: each a gear item's name, picked or typed.
	 */
	private const GEAR_FIELD = 'creel_gear';

	/**
	 * The sizes of the Details box: form field names by catch field.
	 */
	private const SIZE_FIELDS = array(
		'length_cm' => 'creel_length',
		'weight_kg' => 'creel_weight',
	);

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
	 * What a title box sent with a form means for a catch's title. A title typed over the one shown
	 * is the angler's own, and emptying the box brings back the one made from the species and size.
	 * A title left as shown stays as it was, made or given.
	 *
	 * @param string       $typed  What the title box held.
	 * @param Catch_Fields $stored The catch as it was shown.
	 * @return array<string, string> The title to declare, or nothing.
	 */
	public static function title_change( string $typed, Catch_Fields $stored ): array {
		return $typed === $stored->title ? array() : array( 'title' => $typed );
	}

	/**
	 * Says what an empty title box means on a catch's edit screen. Hooked to enter_title_here.
	 *
	 * @param string   $placeholder The title box's placeholder.
	 * @param \WP_Post $post        The post being edited.
	 */
	public static function title_placeholder( string $placeholder, \WP_Post $post ): string {
		return Catches::POST_TYPE === $post->post_type ? __( 'Made from the species and size', 'creel' ) : $placeholder;
	}

	/**
	 * Says under the title box how a catch's title is made. Hooked to edit_form_after_title.
	 *
	 * @param \WP_Post $post The post being edited.
	 */
	public static function render_title_help( \WP_Post $post ): void {
		if ( Catches::POST_TYPE !== $post->post_type ) {
			return;
		}
		?>
		<p class="description"><?php esc_html_e( 'The title is made from the species and size, and follows them. Type your own to keep it, or empty the box to have it made again.', 'creel' ); ?></p>
		<?php
	}

	/**
	 * Adds creel's boxes to a catch's edit screen. Hooked to add_meta_boxes_creel_catch.
	 */
	public static function add_meta_boxes(): void {
		// First, as a photo's time and position fill in the When and Where boxes.
		add_meta_box( 'creel-catch-photos', __( 'Photos & videos', 'creel' ), array( self::class, 'render_photos_box' ), Catches::POST_TYPE, 'normal', 'high' );
		add_meta_box( 'creel-catch-when', __( 'When', 'creel' ), array( self::class, 'render_when_box' ), Catches::POST_TYPE, 'normal', 'high' );
		add_meta_box( 'creel-catch-details', __( 'Details', 'creel' ), array( self::class, 'render_details_box' ), Catches::POST_TYPE, 'normal', 'high' );
		add_meta_box( 'creel-catch-where', __( 'Where', 'creel' ), array( self::class, 'render_where_box' ), Catches::POST_TYPE, 'normal', 'high' );
		add_meta_box( 'creel-catch-gear', __( 'Gear', 'creel' ), array( self::class, 'render_gear_box' ), Catches::POST_TYPE, 'normal', 'high' );
		add_meta_box( 'creel-catch-notes', __( 'Notes', 'creel' ), array( self::class, 'render_notes_box' ), Catches::POST_TYPE, 'normal' );
		add_meta_box( 'creel-catch-private-note', __( 'Private note', 'creel' ), array( self::class, 'render_private_note_box' ), Catches::POST_TYPE, 'normal' );
	}

	/**
	 * Prints the Photos & videos box: the catch's photos and videos in order, the cover labelled
	 * (its first photo, or else its first video's poster), where each video's web version stands,
	 * and where to add more. Its script uploads files through creel's uploader, and saves a new
	 * order, a removal or a video's poster as it's made, not with the form.
	 *
	 * @param \WP_Post $post The catch.
	 */
	public static function render_photos_box( \WP_Post $post ): void {
		$media  = Catches::get( $post->ID )->media;
		$cover  = Catches::cover( $post->ID );
		$videos = Videos::available();
		?>
		<div class="creel-photos" data-catch="<?php echo esc_attr( (string) $post->ID ); ?>" data-uploads="<?php echo esc_url( rest_url( Upload_Routes::REST_NAMESPACE . '/uploads' ) ); ?>">
			<p class="hide-if-js"><?php esc_html_e( 'Adding, ordering and removing photos and videos needs JavaScript.', 'creel' ); ?></p>
			<p id="creel-photos-help" class="description hide-if-no-js"><?php esc_html_e( 'The first photo is the catch\'s cover, or the first video\'s poster when it has no photo. Drag photos and videos by their Move button to reorder them, or use the arrow keys on it. Pause a video and press Use this frame to make that frame its poster.', 'creel' ); ?></p>
			<ul class="creel-photos-tiles" aria-label="<?php esc_attr_e( 'The catch\'s photos and videos, in order', 'creel' ); ?>">
				<?php foreach ( $media as $index => $attachment_id ) : ?>
					<?php $is_video = wp_attachment_is( 'video', $attachment_id ); ?>
					<li class="creel-photo<?php echo $is_video ? ' creel-video' : ''; ?>" data-attachment="<?php echo esc_attr( (string) $attachment_id ); ?>"<?php echo $is_video ? ' data-web-version="' . esc_attr( Web_Versions::status( $attachment_id ) ) . '"' : ''; ?>>
						<?php if ( $is_video ) : ?>
							<video src="<?php echo esc_url( (string) wp_get_attachment_url( $attachment_id ) ); ?>" poster="<?php echo esc_url( Videos::poster_url( $attachment_id ) ); ?>" preload="metadata" controls playsinline aria-label="<?php echo esc_attr( get_the_title( $attachment_id ) ); ?>"></video>
						<?php else : ?>
							<?php echo wp_get_attachment_image( $attachment_id, 'thumbnail', false, array( 'alt' => get_the_title( $attachment_id ) ) ); ?>
						<?php endif; ?>
						<?php if ( $cover && ( $cover === $attachment_id || ( $is_video && Videos::poster_of( $attachment_id ) === $cover ) ) ) : ?>
							<span class="creel-photo-cover"><?php esc_html_e( 'Cover', 'creel' ); ?></span>
						<?php endif; ?>
						<?php if ( $is_video ) : ?>
							<?php self::render_web_version_state( Web_Versions::status( $attachment_id ) ); ?>
							<button type="button" class="button button-small creel-video-poster hide-if-no-js"><?php esc_html_e( 'Use this frame', 'creel' ); ?></button>
						<?php endif; ?>
						<?php self::render_photo_buttons( $index + 1, count( $media ), $is_video ); ?>
					</li>
				<?php endforeach; ?>
			</ul>
			<template class="creel-photo-buttons-template"><?php self::render_photo_buttons( 0, 0, false ); ?></template>
			<?php if ( current_user_can( 'upload_files' ) ) : ?>
				<?php
				$takes_heic = Heic_Converter::available();
				// A browser that doesn't know HEIC's type goes by its name.
				$accept = implode( ',', Uploads::types() ) . ( $takes_heic ? ',.heic,.heif' : '' );
				?>
				<div class="creel-photos-drop hide-if-no-js">
					<p>
						<?php $videos ? esc_html_e( 'Drop photos or videos here, or', 'creel' ) : esc_html_e( 'Drop photos here, or', 'creel' ); ?>
						<input type="file" id="creel-photos-pick" class="screen-reader-text" accept="<?php echo esc_attr( $accept ); ?>" multiple>
						<label class="button" for="creel-photos-pick"><?php $videos ? esc_html_e( 'Choose photos or videos', 'creel' ) : esc_html_e( 'Choose photos', 'creel' ); ?></label>
					</p>
					<p class="description"><?php echo esc_html( self::files_taken( $takes_heic, $videos ) ); ?></p>
				</div>
				<ul class="creel-photos-uploads" aria-label="<?php esc_attr_e( 'Uploads', 'creel' ); ?>"></ul>
			<?php endif; ?>
			<p class="creel-photos-status screen-reader-text" role="status"></p>
		</div>
		<?php
	}

	/**
	 * Prints where a video's web version stands on its tile, while it isn't ready: being made (the
	 * tile plays the upload meanwhile, where the browser can), or failed, with Try again. Its
	 * script keeps it up to date through WordPress's Heartbeat.
	 *
	 * @param string $status Web_Versions::WAITING, READY or FAILED, or '' for a video creel didn't store.
	 */
	private static function render_web_version_state( string $status ): void {
		$shown = in_array( $status, array( Web_Versions::WAITING, Web_Versions::FAILED ), true );
		?>
		<p class="creel-video-state"<?php echo $shown ? '' : ' hidden'; ?>>
			<span class="creel-video-state-text"><?php echo $shown ? esc_html( Video_Screens::status_label( $status ) ) : ''; ?></span>
			<?php if ( Web_Versions::FAILED === $status ) : ?>
				<button type="button" class="button button-small creel-video-try-again hide-if-no-js"><?php esc_html_e( 'Try again', 'creel' ); ?></button>
			<?php endif; ?>
		</p>
		<?php
	}

	/**
	 * What the Photos & videos box takes on this site, and what a file fills in, as it says under
	 * its picker.
	 *
	 * @param bool $heic   Whether creel converts HEIC photos here.
	 * @param bool $videos Whether creel has ffmpeg for videos here.
	 */
	private static function files_taken( bool $heic, bool $videos ): string {
		if ( ! $videos ) {
			return implode(
				' ',
				array(
					$heic ? __( 'JPEG, PNG, GIF, WebP or HEIC photos.', 'creel' ) : __( 'JPEG, PNG, GIF or WebP photos.', 'creel' ),
					Videos::refusal(),
					__( 'A photo that says when and where it was taken fills in the catch\'s empty date, time and position.', 'creel' ),
				)
			);
		}

		$limit = number_format_i18n( Settings::video_size_limit() );

		return implode(
			' ',
			array(
				$heic
					/* translators: %s: the biggest clip creel takes, in MB, such as 500. */
					? sprintf( __( 'JPEG, PNG, GIF, WebP or HEIC photos, and MP4 or MOV clips up to %s MB.', 'creel' ), $limit )
					/* translators: %s: the biggest clip creel takes, in MB, such as 500. */
					: sprintf( __( 'JPEG, PNG, GIF or WebP photos, and MP4 or MOV clips up to %s MB.', 'creel' ), $limit ),
				__( 'A photo or clip that says when and where it was taken fills in the catch\'s empty date, time and position.', 'creel' ),
			)
		);
	}

	/**
	 * Prints a photo's or video's Move and Remove buttons.
	 *
	 * @param int  $number   Its place in the catch's order, from 1.
	 * @param int  $count    How many photos and videos the catch has.
	 * @param bool $is_video Whether it's a video.
	 */
	private static function render_photo_buttons( int $number, int $count, bool $is_video ): void {
		$which = $is_video
			/* translators: 1: a video's place in the catch's order, such as 2. 2: how many photos and videos the catch has. */
			? sprintf( __( 'video %1$d of %2$d', 'creel' ), $number, $count )
			/* translators: 1: a photo's place in the catch's order, such as 2. 2: how many photos and videos the catch has. */
			: sprintf( __( 'photo %1$d of %2$d', 'creel' ), $number, $count );
		?>
		<span class="creel-photo-buttons hide-if-no-js">
			<?php /* translators: %s: which photo or video, such as "photo 2 of 3". */ ?>
			<button type="button" class="button button-small creel-photo-move" aria-label="<?php echo esc_attr( sprintf( __( 'Move %s', 'creel' ), $which ) ); ?>" aria-describedby="creel-photos-help"><?php esc_html_e( 'Move', 'creel' ); ?></button>
			<?php /* translators: %s: which photo or video, such as "photo 2 of 3". */ ?>
			<button type="button" class="button-link button-link-delete creel-photo-remove" aria-label="<?php echo esc_attr( sprintf( __( 'Remove %s', 'creel' ), $which ) ); ?>"><?php esc_html_e( 'Remove', 'creel' ); ?></button>
		</span>
		<?php
	}

	/**
	 * Prints the When box: the date, time of day and UTC offset by the clock where the fish was caught.
	 *
	 * @param \WP_Post $post The catch.
	 */
	public static function render_when_box( \WP_Post $post ): void {
		$fields  = Catches::get( $post->ID );
		$asked   = self::session_asked_for( $post );
		$session = $fields->session ? $fields->session : $asked;
		// A new catch made from a session starts on the session's date.
		$date = '' === $fields->local_date && $asked ? Sessions::get( $asked )->local_date : $fields->local_date;
		wp_nonce_field( self::NONCE, self::NONCE );
		?>
		<p>
			<label for="creel-session"><?php esc_html_e( 'Fishing session', 'creel' ); ?></label><br>
			<select id="creel-session" name="<?php echo esc_attr( self::SESSION_FIELD ); ?>">
				<option value=""><?php esc_html_e( 'None', 'creel' ); ?></option>
				<?php foreach ( Sessions::all() as $session_id ) : ?>
					<option value="<?php echo esc_attr( (string) $session_id ); ?>" <?php selected( $session, $session_id ); ?>><?php echo esc_html( self::session_label( $session_id ) ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<p class="description"><?php esc_html_e( 'As the clock read where the fish was caught.', 'creel' ); ?></p>
		<p>
			<label for="creel-local-date"><?php esc_html_e( 'Date', 'creel' ); ?></label><br>
			<input type="date" id="creel-local-date" name="<?php echo esc_attr( self::FIELDS['local_date'] ); ?>" value="<?php echo esc_attr( $date ); ?>" aria-describedby="creel-local-date-help">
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
	 * A fishing session's title as wp-admin writes it, or "(no title)".
	 *
	 * @param int $session_id The session's ID.
	 */
	public static function session_title( int $session_id ): string {
		$title = (string) Sessions::get( $session_id )?->title;

		return '' !== $title ? $title : __( '(no title)', 'creel' );
	}

	/**
	 * A fishing session as wp-admin offers it to pick, in the When box and the catch list: its
	 * title, and its status unless it's published.
	 *
	 * @param int $session_id The session's ID.
	 */
	public static function session_label( int $session_id ): string {
		$title  = self::session_title( $session_id );
		$status = get_post_status( $session_id );
		if ( 'publish' === $status ) {
			return $title;
		}

		/* translators: 1: a fishing session's title. 2: its status, such as Draft. */
		return sprintf( __( '%1$s (%2$s)', 'creel' ), $title, get_post_status_object( $status )->label );
	}

	/**
	 * The fishing session a new catch's edit screen was opened from, by the session's Add a catch
	 * link (post-new.php?creel_session=).
	 *
	 * @param \WP_Post $post The catch being edited.
	 * @return int The session's ID, or 0 for none or a catch that isn't new.
	 */
	private static function session_asked_for( \WP_Post $post ): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only starts the form with a session, which saving it checks.
		$session_id = isset( $_GET[ self::SESSION_FIELD ] ) ? absint( $_GET[ self::SESSION_FIELD ] ) : 0;

		return 'auto-draft' === $post->post_status && true === Catches::validate( array( 'session' => $session_id ) ) && current_user_can( 'edit_post', $session_id ) ? $session_id : 0;
	}

	/**
	 * Warns on a catch's edit screen when the catch was made outside its fishing session's times.
	 * It's saved as it is. Hooked to admin_notices.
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
	 * Prints the Details box: the fish's species, its length and weight, in the site's unit system,
	 * and whether it was released or kept.
	 *
	 * @param \WP_Post $post The catch.
	 */
	public static function render_details_box( \WP_Post $post ): void {
		$fields = Catches::get( $post->ID );
		$units  = Settings::units();
		self::render_species_field( $fields->species );
		?>
		<p>
			<label for="creel-length">
				<?php
				/* translators: %s: a unit of length, such as in or cm. */
				echo esc_html( sprintf( __( 'Length (%s)', 'creel' ), Units::length_unit( $units ) ) );
				?>
			</label><br>
			<input type="number" id="creel-length" name="<?php echo esc_attr( self::SIZE_FIELDS['length_cm'] ); ?>" value="<?php echo esc_attr( Units::length_for_input( $fields->length_cm, $units ) ); ?>" min="0" step="any" inputmode="decimal">
		</p>
		<p>
			<label for="creel-weight">
				<?php
				/* translators: %s: a unit of weight, such as lb or kg. */
				echo esc_html( sprintf( __( 'Weight (%s)', 'creel' ), Units::weight_unit( $units ) ) );
				?>
			</label><br>
			<input type="number" id="creel-weight" name="<?php echo esc_attr( self::SIZE_FIELDS['weight_kg'] ); ?>" value="<?php echo esc_attr( Units::weight_for_input( $fields->weight_kg, $units ) ); ?>" min="0" step="any" inputmode="decimal"<?php echo Units::IMPERIAL === $units ? ' aria-describedby="creel-weight-help"' : ''; ?>>
			<?php if ( Units::IMPERIAL === $units ) : ?>
				<span id="creel-weight-help" class="description"><?php esc_html_e( 'In pounds, with decimals: 3.3 is 3 lb 5 oz.', 'creel' ); ?></span>
			<?php endif; ?>
		</p>
		<fieldset>
			<legend><?php esc_html_e( 'Kept or released', 'creel' ); ?></legend>
			<?php foreach ( Catches::kept_or_released_choices() + array( '' => __( 'Not recorded', 'creel' ) ) as $value => $label ) : ?>
				<label>
					<input type="radio" name="<?php echo esc_attr( self::FIELDS['kept_or_released'] ); ?>" value="<?php echo esc_attr( (string) $value ); ?>" <?php checked( $fields->kept_or_released, (string) $value ); ?>>
					<?php echo esc_html( $label ); ?>
				</label><br>
			<?php endforeach; ?>
		</fieldset>
		<?php
	}

	/**
	 * Prints the Details box's species: the species picker. Its script shows the angler's recent
	 * species as chips over a search of their species and the species list, and adds a species
	 * picked from the list or typed as new. It sends the species picked by its ID, with its name.
	 * Without the script, the field offers the angler's species as they type, and takes a name.
	 *
	 * @param \WP_Term|null $stored The catch's species, or null for none.
	 */
	private static function render_species_field( ?\WP_Term $stored ): void {
		?>
		<div class="creel-species" data-list="<?php echo esc_url( Species_List::url() ); ?>">
			<label for="creel-species"><?php esc_html_e( 'Species', 'creel' ); ?></label><br>
			<input type="text" id="creel-species" class="regular-text" name="<?php echo esc_attr( self::SPECIES_FIELDS['name'] ); ?>" value="<?php echo esc_attr( $stored ? Species::plain_name( $stored ) : '' ); ?>" list="creel-species-list" autocomplete="off" aria-describedby="creel-species-help">
			<input type="hidden" id="creel-species-id" name="<?php echo esc_attr( self::SPECIES_FIELDS['id'] ); ?>" value="<?php echo esc_attr( $stored ? (string) $stored->term_id : '' ); ?>">
			<datalist id="creel-species-list">
				<?php foreach ( Species::all() as $species ) : ?>
					<option value="<?php echo esc_attr( $species->name ); ?>"></option>
				<?php endforeach; ?>
			</datalist>
			<span id="creel-species-help" class="description"><?php esc_html_e( 'Needed to publish. Pick one of your species or a fish from the species list, or type a new name to add it.', 'creel' ); ?></span>
		</div>
		<?php
	}

	/**
	 * What the species field sent means for a catch's species. The species picked counts by its ID
	 * while the field holds its name; otherwise the name typed finds the species using it, or adds
	 * one (see Catches). A species left as shown stays.
	 *
	 * @param Catch_Fields $stored The catch as it was shown.
	 * @return array<string, int|string|null> The species to declare, or nothing.
	 */
	private static function species_change( Catch_Fields $stored ): array {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- declare_form_changes() checked the nonce.
		if ( ! isset( $_POST[ self::SPECIES_FIELDS['name'] ] ) ) {
			return array();
		}

		$typed  = trim( sanitize_text_field( wp_unslash( $_POST[ self::SPECIES_FIELDS['name'] ] ) ) );
		$picked = isset( $_POST[ self::SPECIES_FIELDS['id'] ] ) ? Species::get( absint( $_POST[ self::SPECIES_FIELDS['id'] ] ) ) : null;
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( $picked && sanitize_text_field( $picked->name ) === $typed ) {
			$species = $picked->id;
		} else {
			$species = '' === $typed ? null : $typed;
		}

		$shown = $stored->species ? Species::plain_name( $stored->species ) : '';
		if ( $species === $stored->species?->term_id || ( is_string( $species ) && $species === $shown ) ) {
			return array();
		}

		return array( 'species' => $species );
	}

	/**
	 * Prints the Where box: the catch's position, placed as a pin on a map or typed, its location
	 * and its own privacy level. Without JavaScript the map is left out and the position is typed.
	 * The position is shown only to those who may see exact positions.
	 *
	 * @param \WP_Post $post The catch.
	 */
	public static function render_where_box( \WP_Post $post ): void {
		$fields       = Catches::get( $post->ID );
		$labels       = Settings::level_labels();
		$site_default = Settings::privacy()->default_level;

		if ( current_user_can( Permissions::SEE_EXACT_POSITIONS ) ) {
			self::render_position_fields( $post->ID );
		} else {
			?>
			<p class="description"><?php esc_html_e( 'Only those who may see exact positions can see or move this catch\'s pin.', 'creel' ); ?></p>
			<?php
		}
		self::render_location_field( $post->ID, $fields->location, $fields->session ? $fields->session : self::session_asked_for( $post ) );
		?>
		<p>
			<label for="creel-privacy-level"><?php esc_html_e( 'Privacy level', 'creel' ); ?></label><br>
			<select id="creel-privacy-level" name="<?php echo esc_attr( self::FIELDS['privacy_level'] ); ?>" aria-describedby="creel-privacy-level-help">
				<option value="">
					<?php
					/* translators: %s: a privacy level, such as Approximate. */
					echo esc_html( sprintf( __( 'The site\'s default: %s', 'creel' ), $labels[ $site_default ] ) );
					?>
				</option>
				<?php foreach ( Catches::OWN_PRIVACY_LEVELS as $level ) : ?>
					<option value="<?php echo esc_attr( $level ); ?>" <?php selected( $fields->privacy_level, $level ); ?>><?php echo esc_html( $labels[ $level ] ); ?></option>
				<?php endforeach; ?>
			</select>
			<span id="creel-privacy-level-help" class="description">
				<?php
				esc_html_e( 'A catch\'s own level can only make it more private.', 'creel' );
				echo ' ';
				/* translators: %s: a privacy level, such as Approximate. */
				echo esc_html( sprintf( __( 'Visitors see: %s', 'creel' ), $labels[ Catches::effective_level( $post->ID ) ] ) );
				?>
			</span>
		</p>
		<?php
	}

	/**
	 * Prints the Where box's position: the pin map and the latitude and longitude it fills in.
	 *
	 * @param int $catch_id The catch's ID.
	 */
	private static function render_position_fields( int $catch_id ): void {
		$shown = self::position_shown( $catch_id );
		?>
		<p class="description hide-if-no-js"><?php esc_html_e( 'Click the map where the fish was caught to place the pin, and drag it to move it. Leave it off if you don\'t know.', 'creel' ); ?></p>
		<?php
		$look = Map_Look::pin_map( Settings::maps() );
		?>
		<div id="creel-position-map" class="creel-position-map hide-if-no-js" data-creel-look="<?php echo esc_attr( (string) wp_json_encode( $look->to_script() ) ); ?>"></div>
		<p class="hide-if-no-js"><button type="button" class="button" id="creel-position-clear"><?php esc_html_e( 'Remove pin', 'creel' ); ?></button></p>
		<p>
			<label for="creel-latitude"><?php esc_html_e( 'Latitude', 'creel' ); ?></label><br>
			<input type="number" id="creel-latitude" name="<?php echo esc_attr( self::POSITION_FIELDS['latitude'] ); ?>" value="<?php echo esc_attr( $shown['latitude'] ); ?>" min="-90" max="90" step="any">
		</p>
		<p>
			<label for="creel-longitude"><?php esc_html_e( 'Longitude', 'creel' ); ?></label><br>
			<input type="number" id="creel-longitude" name="<?php echo esc_attr( self::POSITION_FIELDS['longitude'] ); ?>" value="<?php echo esc_attr( $shown['longitude'] ); ?>" min="-180" max="180" step="any" aria-describedby="creel-position-help">
			<span id="creel-position-help" class="description"><?php esc_html_e( 'In decimal degrees. Only you see them here; visitors see what the privacy level allows.', 'creel' ); ?></span>
		</p>
		<?php
	}

	/**
	 * Prints the Where box's location: a field that offers every location as the angler types and
	 * takes a new name for a new location. To those who may see exact positions, locations are
	 * listed nearest the pin first. An empty field is filled in with the location suggested for the
	 * pin, or else the catch's fishing session's (see Locations::suggestion()). Its script lists
	 * them under the field as the angler types (the datalist is for pages without it), and again
	 * as the pin moves.
	 *
	 * @param int           $catch_id   The catch's ID.
	 * @param \WP_Term|null $stored     The catch's location, or null for none.
	 * @param int           $session_id The catch's fishing session, or 0 for none.
	 */
	private static function render_location_field( int $catch_id, ?\WP_Term $stored, int $session_id ): void {
		$position  = current_user_can( Permissions::SEE_EXACT_POSITIONS ) ? Catches::position( $catch_id ) : null;
		$listed    = Locations::by_distance( $position );
		$suggested = null === $stored ? Locations::suggestion( $position, $session_id ) : null;
		$shown     = $stored ?? ( $suggested ? $suggested['location'] : null );
		?>
		<p class="creel-location">
			<label for="creel-location"><?php esc_html_e( 'Location', 'creel' ); ?></label><br>
			<input type="text" id="creel-location" class="regular-text" name="<?php echo esc_attr( self::LOCATION_FIELD ); ?>" value="<?php echo esc_attr( $shown ? Locations::plain_name( $shown ) : '' ); ?>" list="creel-location-list" autocomplete="off" aria-describedby="creel-location-help creel-location-suggestion" data-locations="<?php echo esc_attr( (string) wp_json_encode( array_map( array( Locations::class, 'described' ), $listed ) ) ); ?>"<?php echo $suggested ? ' data-suggested="1"' : ''; ?>>
			<datalist id="creel-location-list">
				<?php foreach ( $listed as $located ) : ?>
					<option value="<?php echo esc_attr( Locations::plain_name( $located['location'] ) ); ?>"<?php echo null === $located['distance'] ? '' : ' label="' . esc_attr( self::listed_label( $located ) ) . '"'; ?>></option>
				<?php endforeach; ?>
			</datalist>
			<span id="creel-location-help" class="description"><?php esc_html_e( 'Pick one as you type, or type a new name to add it.', 'creel' ); ?></span>
			<span id="creel-location-suggestion" class="description" aria-live="polite">
				<?php
				if ( $suggested && null === $suggested['distance'] ) {
					esc_html_e( 'Suggested: its fishing session\'s location.', 'creel' );
				} elseif ( $suggested ) {
					/* translators: %s: how far from the pin the suggested location's nearest catch was made, such as 0.2 km. */
					echo esc_html( sprintf( __( 'Suggested, as one of its catches was made %s from the pin.', 'creel' ), self::distance_label( $suggested['distance'] ) ) );
				}
				?>
			</span>
		</p>
		<?php
	}

	/**
	 * A location as the location field lists it, with its distance: "McKinley Marina · 0.2 km".
	 *
	 * @param array{location: \WP_Term, distance: float} $located The location and its distance in metres.
	 */
	private static function listed_label( array $located ): string {
		/* translators: 1: a location's name. 2: how far away its nearest catch is, such as 0.2 km. */
		return sprintf( __( '%1$s · %2$s', 'creel' ), Locations::plain_name( $located['location'] ), self::distance_label( $located['distance'] ) );
	}

	/**
	 * A distance in kilometres, to a tenth under 10 km: "0.2 km".
	 *
	 * @param float $metres The distance in metres.
	 */
	private static function distance_label( float $metres ): string {
		$kilometres = $metres / 1000;

		/* translators: %s: a distance in kilometres, such as 0.2. */
		return sprintf( __( '%s km', 'creel' ), number_format_i18n( $kilometres, $kilometres < 10 ? 1 : 0 ) );
	}

	/**
	 * Prints the Gear box: the combo, its rod, reel, main line and leader as copied onto this catch,
	 * the bait and the terminal tackle. Each field offers the angler's current gear of its kind as
	 * they type, and takes a new name to add an item of that kind. A new catch opened from its
	 * fishing session starts with the session's previous catch's gear.
	 *
	 * Its script fills in the parts as the combo changes, and, for a combo used earlier in the
	 * catch's session, the bait and tackle of its latest catch there; without it, saving does the
	 * same for the fields left as they were (see gear_changes()). The box sends the gear it showed,
	 * and whether its script ran, so a field emptied stays empty.
	 *
	 * @param \WP_Post $post The catch.
	 */
	public static function render_gear_box( \WP_Post $post ): void {
		$fields  = Catches::get( $post->ID );
		$asked   = self::session_asked_for( $post );
		$session = $fields->session ? $fields->session : $asked;
		$gear    = $asked && $fields->gear->is_empty() ? Catches::carried_over_gear( $asked, $post->ID ) : $fields->gear;
		$parts   = Gear::part_labels();
		?>
		<div class="creel-gear" data-combos="<?php echo esc_attr( (string) wp_json_encode( self::combos_described( $gear->combo ) ) ); ?>" data-recalled="<?php echo esc_attr( (string) wp_json_encode( self::recalled_described( $session, $post->ID ) ) ); ?>">
			<p class="description"><?php esc_html_e( 'Pick your gear as you type, or type a new name to add it to your gear, then add its photo and shop links on the Gear screen. Retired gear isn\'t offered, but stays on the catches that have it.', 'creel' ); ?></p>
			<?php self::render_gear_field( 'combo', __( 'Combo', 'creel' ), $gear->combo, __( 'Picking a combo fills in its rod, reel, main line and leader, which you can change for this catch. A combo used earlier in the catch\'s fishing session also brings back the bait and tackle of its latest catch there.', 'creel' ) ); ?>
			<div class="creel-gear-parts">
				<?php
				foreach ( $gear->parts() as $part => $gear_id ) {
					self::render_gear_field( $part, $parts[ $part ], $gear_id );
				}
				?>
			</div>
			<?php self::render_gear_field( 'bait', __( 'Bait', 'creel' ), $gear->bait ); ?>
			<fieldset class="creel-gear-tackle">
				<legend><?php esc_html_e( 'Terminal tackle', 'creel' ); ?></legend>
				<?php
				foreach ( $gear->tackle as $index => $gear_id ) {
					self::render_tackle_row( $index, $gear_id );
				}
				self::render_tackle_row( count( $gear->tackle ), 0 );
				?>
				<p class="hide-if-no-js"><button type="button" class="button creel-gear-tackle-add"><?php esc_html_e( 'Add terminal tackle', 'creel' ); ?></button></p>
			</fieldset>
			<input type="hidden" name="<?php echo esc_attr( self::GEAR_FIELD . '[shown]' ); ?>" value="<?php echo esc_attr( (string) wp_json_encode( $gear->fields() ) ); ?>">
			<input type="hidden" name="<?php echo esc_attr( self::GEAR_FIELD . '[script]' ); ?>" value="">
			<?php foreach ( array_unique( Catches::GEAR_FIELDS ) as $kind ) : ?>
				<datalist id="<?php echo esc_attr( 'creel-gear-' . $kind . '-list' ); ?>">
					<?php foreach ( Gear::of_kind( $kind ) as $item ) : ?>
						<option value="<?php echo esc_attr( $item->name ); ?>"></option>
					<?php endforeach; ?>
				</datalist>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * Prints one of the Gear box's fields: a gear item's name, offered from the current gear of the
	 * field's kind as the angler types.
	 *
	 * @param string $field   One of Catches::GEAR_FIELDS, but tackle.
	 * @param string $label   The field's label.
	 * @param int    $gear_id The item it holds, or 0 for none.
	 * @param string $help    What it does, or '' for nothing more.
	 */
	private static function render_gear_field( string $field, string $label, int $gear_id, string $help = '' ): void {
		$id = 'creel-gear-' . str_replace( '_', '-', $field );
		?>
		<p>
			<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label><br>
			<input type="text" id="<?php echo esc_attr( $id ); ?>" class="regular-text" name="<?php echo esc_attr( self::GEAR_FIELD . '[' . $field . ']' ); ?>" value="<?php echo esc_attr( self::gear_name( $gear_id ) ); ?>" list="<?php echo esc_attr( 'creel-gear-' . Catches::GEAR_FIELDS[ $field ] . '-list' ); ?>" autocomplete="off"<?php echo '' !== $help ? ' aria-describedby="' . esc_attr( $id . '-help' ) . '"' : ''; ?>>
			<?php if ( '' !== $help ) : ?>
				<span id="<?php echo esc_attr( $id . '-help' ); ?>" class="description"><?php echo esc_html( $help ); ?></span>
			<?php endif; ?>
		</p>
		<?php
	}

	/**
	 * Prints one terminal tackle item's field, with its Remove button.
	 *
	 * @param int $index   Its place in the list, from 0.
	 * @param int $gear_id The item it holds, or 0 for an empty one to fill in.
	 */
	private static function render_tackle_row( int $index, int $gear_id ): void {
		$id = 'creel-gear-tackle-' . $index;
		?>
		<p class="creel-gear-tackle-item">
			<label for="<?php echo esc_attr( $id ); ?>" class="screen-reader-text">
				<?php
				/* translators: %d: a terminal tackle item's place in the list, such as 2. */
				echo esc_html( sprintf( __( 'Terminal tackle %d', 'creel' ), $index + 1 ) );
				?>
			</label>
			<input type="text" id="<?php echo esc_attr( $id ); ?>" class="regular-text" name="<?php echo esc_attr( self::GEAR_FIELD . '[tackle][' . $index . ']' ); ?>" value="<?php echo esc_attr( self::gear_name( $gear_id ) ); ?>" list="creel-gear-tackle-list" autocomplete="off">
			<button type="button" class="button-link button-link-delete creel-gear-tackle-remove hide-if-no-js"><?php esc_html_e( 'Remove', 'creel' ); ?></button>
		</p>
		<?php
	}

	/**
	 * A gear item's name, as the Gear box shows it.
	 *
	 * @param int $gear_id The item's ID, or 0 for none.
	 * @return string Its name, or '' for none.
	 */
	private static function gear_name( int $gear_id ): string {
		return $gear_id ? (string) Gear::get( $gear_id )?->name : '';
	}

	/**
	 * A catch's gear by name, as the Gear box's script fills it in.
	 *
	 * @param Catch_Gear $gear The gear.
	 * @return array<string, string|string[]> Names by field, '' for none.
	 */
	private static function gear_names( Catch_Gear $gear ): array {
		return array_map(
			static fn( int|array $value ): string|array => is_array( $value ) ? array_map( array( self::class, 'gear_name' ), $value ) : self::gear_name( $value ),
			$gear->fields()
		);
	}

	/**
	 * The combos the Gear box's script fills parts in from: the angler's current combos, and the
	 * one the catch holds, each with its parts by name.
	 *
	 * @param int $shown The combo the box shows, or 0.
	 * @return array<int, array{name: string, parts: array<string, string>}>
	 */
	private static function combos_described( int $shown ): array {
		$combos = Gear::of_kind( 'combo' );
		if ( $shown && ! in_array( $shown, array_map( static fn( Gear_Fields $combo ): int => $combo->id, $combos ), true ) ) {
			$combos[] = Gear::get( $shown );
		}

		return array_map(
			static fn( Gear_Fields $combo ): array => array(
				'name'  => $combo->name,
				'parts' => array_map( array( self::class, 'gear_name' ), $combo->parts() ),
			),
			$combos
		);
	}

	/**
	 * What each combo used in a catch's fishing session comes back with, for the Gear box's script
	 * (see Catches::recalled_gear()).
	 *
	 * @param int $session_id The session the box was drawn for, or 0.
	 * @param int $catch_id   The catch.
	 * @return array{session: int, combos: array<int, array{name: string, gear: array<string, string|string[]>}>}
	 */
	private static function recalled_described( int $session_id, int $catch_id ): array {
		$combos = array();
		foreach ( $session_id ? Catches::recalled_gear_by_combo( $session_id, $catch_id ) : array() as $combo_id => $gear ) {
			$combos[] = array(
				'name' => self::gear_name( $combo_id ),
				'gear' => self::gear_names( $gear ),
			);
		}

		return array(
			'session' => $session_id,
			'combos'  => $combos,
		);
	}

	/**
	 * Loads the Photos & videos box's script, the species picker, the Gear box's script and the
	 * location field's on a catch's edit screen, and the Where box's map for those who may see
	 * exact positions.
	 * Hooked to admin_enqueue_scripts.
	 *
	 * @param string $hook_suffix The wp-admin screen being loaded, such as post.php.
	 */
	public static function enqueue_scripts( string $hook_suffix ): void {
		$screen = get_current_screen();
		if ( ! in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) || ! $screen || Catches::POST_TYPE !== $screen->post_type ) {
			return;
		}

		wp_enqueue_script( Assets::CATCH_PHOTOS );
		wp_enqueue_style( Assets::CATCH_PHOTOS );
		wp_enqueue_script( Assets::SPECIES_PICKER );
		wp_enqueue_style( Assets::SPECIES_PICKER );
		wp_enqueue_script( Assets::GEAR_PICKER );
		wp_enqueue_script( Assets::LOCATION_PICKER );
		wp_enqueue_style( Assets::LOCATION_PICKER );

		if ( current_user_can( Permissions::SEE_EXACT_POSITIONS ) ) {
			wp_enqueue_script( Assets::CATCH_POSITION );
			wp_enqueue_style( Assets::CATCH_POSITION );
		}
	}

	/**
	 * Prints the Featured tick in the Publish box. Hooked to post_submitbox_misc_actions.
	 *
	 * @param \WP_Post $post The post being edited.
	 */
	public static function render_featured_tick( \WP_Post $post ): void {
		if ( Catches::POST_TYPE !== $post->post_type ) {
			return;
		}
		?>
		<div class="misc-pub-section">
			<label>
				<input type="checkbox" name="creel_featured" value="1" <?php checked( Catches::get( $post->ID )->featured ); ?>>
				<?php esc_html_e( 'Featured', 'creel' ); ?>
			</label>
		</div>
		<?php
	}

	/**
	 * Prints the Notes box: the catch's public notes, as plain text.
	 *
	 * @param \WP_Post $post The catch.
	 */
	public static function render_notes_box( \WP_Post $post ): void {
		?>
		<label for="creel-notes" class="screen-reader-text"><?php esc_html_e( 'Notes', 'creel' ); ?></label>
		<textarea id="creel-notes" name="creel_notes" rows="6" class="large-text" aria-describedby="creel-notes-help"><?php echo esc_textarea( Catches::get( $post->ID )->notes ); ?></textarea>
		<p id="creel-notes-help" class="description"><?php esc_html_e( 'Shown on the catch\'s page. A blank line starts a new paragraph, and a web address becomes a link.', 'creel' ); ?></p>
		<?php
	}

	/**
	 * Prints the Private note box: the angler's own note, never shown on the site.
	 *
	 * @param \WP_Post $post The catch.
	 */
	public static function render_private_note_box( \WP_Post $post ): void {
		?>
		<label for="creel-private-note" class="screen-reader-text"><?php esc_html_e( 'Private note', 'creel' ); ?></label>
		<textarea id="creel-private-note" name="creel_private_note" rows="3" class="large-text" aria-describedby="creel-private-note-help"><?php echo esc_textarea( Catches::private_note( $post->ID ) ); ?></textarea>
		<p id="creel-private-note-help" class="description"><?php esc_html_e( 'Only for you: it\'s seen here and nowhere on the site.', 'creel' ); ?></p>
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
			if ( isset( $_POST[ $form_field ] ) ) {
				$changes[ $field ] = sanitize_text_field( wp_unslash( $_POST[ $form_field ] ) );
			}
		}

		// Notes are plain text, kept as typed and escaped wherever they're shown.
		foreach ( array(
			'notes'        => 'creel_notes',
			'private_note' => 'creel_private_note',
		) as $field => $form_field ) {
			if ( isset( $_POST[ $form_field ] ) ) {
				$changes[ $field ] = wp_unslash( $_POST[ $form_field ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Plain text, escaped wherever it's shown.
			}
		}

		// The form always holds the Featured tick, so a tick that isn't sent was taken off.
		$changes['featured'] = isset( $_POST['creel_featured'] );

		$stored = Catches::get( $catch_id );

		if ( isset( $_POST['post_title'] ) ) {
			$changes += self::title_change( sanitize_text_field( wp_unslash( $_POST['post_title'] ) ), $stored );
		}

		// Sizes are typed in the site's unit system. One left as the form showed it keeps its stored
		// value exactly, so saving a catch never rounds its sizes.
		$units = Settings::units();
		foreach ( self::SIZE_FIELDS as $field => $form_field ) {
			if ( ! isset( $_POST[ $form_field ] ) ) {
				continue;
			}
			$typed = str_replace( ',', '.', sanitize_text_field( wp_unslash( $_POST[ $form_field ] ) ) );
			$shown = 'length_cm' === $field ? Units::length_for_input( $stored->length_cm, $units ) : Units::weight_for_input( $stored->weight_kg, $units );
			if ( $typed === $shown ) {
				continue;
			}
			if ( '' === $typed || ! is_numeric( $typed ) ) {
				$changes[ $field ] = '' === $typed ? null : $typed;
				continue;
			}
			$changes[ $field ] = 'length_cm' === $field ? Units::length_to_cm( (float) $typed, $units ) : Units::weight_to_kg( (float) $typed, $units );
		}

		$changes += self::species_change( $stored );

		if ( isset( $_POST[ self::SESSION_FIELD ] ) ) {
			$session = absint( $_POST[ self::SESSION_FIELD ] );
			if ( $session !== $stored->session ) {
				$changes['session'] = $session;
			}
		}

		$position = self::position_change( $catch_id );
		if ( $position ) {
			$changes['position'] = $position['position'];
		}

		// A location's name typed over the one shown picks that location, or makes a new one.
		if ( isset( $_POST[ self::LOCATION_FIELD ] ) ) {
			$typed = trim( sanitize_text_field( wp_unslash( $_POST[ self::LOCATION_FIELD ] ) ) );
			$shown = $stored->location ? Locations::plain_name( $stored->location ) : '';
			if ( $shown !== $typed ) {
				$changes['location'] = '' === $typed ? null : $typed;
			}
		}

		$changes += self::gear_changes( $catch_id, $stored, $changes['session'] ?? $stored->session );

		// A field the browser sent malformed keeps its stored value.
		$changes = array_filter(
			$changes,
			static fn( mixed $value, string $field ): bool => true === Catches::validate( array( $field => $value ) ),
			ARRAY_FILTER_USE_BOTH
		);

		Catches::declare_changes( $catch_id, $changes );
	}

	/**
	 * What the Gear box sent means for a catch's gear, field by field against the gear it showed: a
	 * name left as it was keeps the item shown, retired or not; a name typed over picks the item
	 * going by it, or adds one (see Catches); an emptied field holds nothing.
	 *
	 * Without the box's script, a combo typed over brings what the script would have filled in, for
	 * the fields left as they were: the parts, bait and tackle of its latest catch in the catch's
	 * fishing session, or else its parts (Catches copies them); emptied, it empties them. With the
	 * script, the box is saved as it shows. A new catch in a session whose box was drawn empty and
	 * is still empty on its first save starts with the session's previous catch's gear.
	 *
	 * @param int          $catch_id   The catch's ID.
	 * @param Catch_Fields $stored     The catch as it was shown.
	 * @param int          $session_id The fishing session it's saved in, or 0.
	 * @return array<string, mixed> The gear to declare, or nothing.
	 */
	private static function gear_changes( int $catch_id, Catch_Fields $stored, int $session_id ): array {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- declare_form_changes() checked the nonce.
		if ( ! isset( $_POST[ self::GEAR_FIELD ] ) || ! is_array( $_POST[ self::GEAR_FIELD ] ) ) {
			return array();
		}
		$sent = wp_unslash( $_POST[ self::GEAR_FIELD ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each name is sanitized below, and the gear shown is read as IDs.
		// The status the screen was drawn with: a new catch's is auto-draft, even once a photo has made it a draft.
		$is_new = isset( $_POST['original_post_status'] ) && 'auto-draft' === $_POST['original_post_status'];
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$shown = self::gear_shown( $sent['shown'] ?? null, $stored->gear )->fields();
		$given = array();
		foreach ( $shown as $field => $shown_value ) {
			$given[ $field ] = 'tackle' === $field
				? self::tackle_given( is_array( $sent['tackle'] ?? null ) ? $sent['tackle'] : array(), $shown_value )
				: self::item_given( $sent[ $field ] ?? '', $shown_value );
		}

		if ( $is_new && $session_id && ! array_filter( $shown ) && ! array_filter( $given ) ) {
			return Catches::carried_over_gear( $session_id, $catch_id )->fields();
		}

		$changed = array_filter( $given, static fn( int|string|array $value, string $field ): bool => $value !== $shown[ $field ], ARRAY_FILTER_USE_BOTH );
		if ( isset( $changed['combo'] ) && empty( $sent['script'] ) ) {
			$recalled = $changed['combo'] && $session_id ? Catches::recalled_gear( $session_id, Gear::named( (string) $changed['combo'], 'combo' ), $catch_id ) : null;

			// The parts it doesn't bring back are copied from the combo; the bait and tackle stay as shown.
			return $changed + ( $recalled ? $recalled->fields() : array() ) + array_intersect_key( $given, array_flip( array( 'bait', 'tackle' ) ) );
		}

		// Saved as it shows: what changed, and what the box showed that the catch doesn't hold yet, such
		// as gear carried over. A combo saved keeps the parts the box showed, rather than its own.
		$held    = $stored->gear->fields();
		$changes = $changed + array_filter( $given, static fn( int|string|array $value, string $field ): bool => $value !== $held[ $field ], ARRAY_FILTER_USE_BOTH );
		if ( isset( $changes['combo'] ) ) {
			$changes += array_intersect_key( $given, Gear::PARTS );
		}

		return $changes;
	}

	/**
	 * The gear the Gear box showed, as it sent it back: by field, each item's ID.
	 *
	 * @param mixed      $sent   What the box sent, as JSON.
	 * @param Catch_Gear $stored The catch's gear, taken when the box sent nothing it can read.
	 */
	private static function gear_shown( mixed $sent, Catch_Gear $stored ): Catch_Gear {
		$shown = is_string( $sent ) ? json_decode( $sent, true ) : null;
		if ( ! is_array( $shown ) ) {
			return $stored;
		}

		$id = static fn( mixed $value ): int => is_int( $value ) && $value > 0 ? $value : 0;

		return new Catch_Gear(
			combo: $id( $shown['combo'] ?? 0 ),
			rod: $id( $shown['rod'] ?? 0 ),
			reel: $id( $shown['reel'] ?? 0 ),
			main_line: $id( $shown['main_line'] ?? 0 ),
			leader: $id( $shown['leader'] ?? 0 ),
			bait: $id( $shown['bait'] ?? 0 ),
			tackle: array_values( array_filter( array_map( $id, is_array( $shown['tackle'] ?? null ) ? $shown['tackle'] : array() ) ) ),
		);
	}

	/**
	 * What one of the Gear box's fields holds: the item shown while its name is left as it was, or
	 * the name typed, or 0 once it's emptied.
	 *
	 * @param mixed $sent  What the field sent.
	 * @param int   $shown The item it showed, or 0.
	 * @return int|string The item's ID, a name, or 0.
	 */
	private static function item_given( mixed $sent, int $shown ): int|string {
		$typed = self::gear_typed( $sent );
		if ( '' === $typed ) {
			return 0;
		}

		return self::gear_typed( self::gear_name( $shown ) ) === $typed ? $shown : $typed;
	}

	/**
	 * What the Gear box's terminal tackle fields hold, in order, the empty ones left out: each the
	 * item shown under that name, or the name typed.
	 *
	 * @param array<mixed> $sent  What the fields sent.
	 * @param int[]        $shown The items they showed.
	 * @return array<int|string> Items' IDs and names.
	 */
	private static function tackle_given( array $sent, array $shown ): array {
		$names = array_map( static fn( int $gear_id ): string => self::gear_typed( self::gear_name( $gear_id ) ), $shown );

		return array_map(
			static function ( string $name ) use ( $names, $shown ): int|string {
				$index = array_search( $name, $names, true );

				return false === $index ? $name : $shown[ $index ];
			},
			array_values( array_filter( array_map( array( self::class, 'gear_typed' ), $sent ), 'strlen' ) )
		);
	}

	/**
	 * A gear name as the Gear box sent it, or as it compares with one sent.
	 *
	 * @param mixed $value The value sent.
	 */
	private static function gear_typed( mixed $value ): string {
		return is_string( $value ) ? trim( sanitize_text_field( $value ) ) : '';
	}

	/**
	 * A catch's position as the Where box shows it.
	 *
	 * @param int $catch_id The catch's ID.
	 * @return array{latitude: string, longitude: string} Both '' for none.
	 */
	private static function position_shown( int $catch_id ): array {
		$position = Catches::position( $catch_id );

		return array(
			'latitude'  => $position ? Position::degrees( $position->latitude ) : '',
			'longitude' => $position ? Position::degrees( $position->longitude ) : '',
		);
	}

	/**
	 * What the Where box sent means for a catch's position. Both fields emptied remove it. A position
	 * left as the box showed it, half filled in or mistyped keeps the one saved.
	 *
	 * @param int $catch_id The catch's ID.
	 * @return array{position: Position|null}|null The position to declare, or null for no change.
	 */
	private static function position_change( int $catch_id ): ?array {
		if ( ! current_user_can( Permissions::SEE_EXACT_POSITIONS ) ) {
			return null;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- declare_form_changes() checked the nonce.
		if ( ! isset( $_POST[ self::POSITION_FIELDS['latitude'] ], $_POST[ self::POSITION_FIELDS['longitude'] ] ) ) {
			return null;
		}

		$typed = array();
		foreach ( self::POSITION_FIELDS as $part => $form_field ) {
			$typed[ $part ] = isset( $_POST[ $form_field ] ) ? str_replace( ',', '.', trim( sanitize_text_field( wp_unslash( $_POST[ $form_field ] ) ) ) ) : '';
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( self::position_shown( $catch_id ) === $typed ) {
			return null;
		}
		if ( '' === $typed['latitude'] && '' === $typed['longitude'] ) {
			return array( 'position' => null );
		}
		if ( ! is_numeric( $typed['latitude'] ) || ! is_numeric( $typed['longitude'] ) ) {
			return null;
		}

		$position = new Position( (float) $typed['latitude'], (float) $typed['longitude'] );

		return true === Catches::validate( array( 'position' => $position ) ) ? array( 'position' => $position ) : null;
	}
}
