<?php
/**
 * Web_Versions class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * Videos' web versions: each video creel stores gets one that plays in every browser over a home
 * connection (see Video_Quality), made by a background job (WP-Cron), never in a page load. It
 * takes the upload's place, at the same address. A clip already within the limits is its own web
 * version.
 *
 * A video waits for its web version, then has it (ready), or creel couldn't make it (failed) and
 * the angler can try again. Visitors see a video only once it's ready.
 *
 * Where the server has no ffmpeg, a clip is cleaned without it and played as uploaded: it has no
 * web version, and visitors see it at once, as they see a ready one.
 *
 * Where "Keep uploaded video originals" was on when a clip was uploaded, the upload as stored
 * (rewrapped, without its metadata) is kept as its original: in a private folder, never shown,
 * and not in the Media Library. Remaking web versions makes them again from the originals, such
 * as after a change of quality. Once the server has ffmpeg, it also makes the first web version
 * of each clip played as uploaded, which stays as it is until then; the clip as uploaded is kept
 * as its original if originals are kept then.
 *
 * Only this class writes a video's web-version status and its original.
 */
final class Web_Versions {

	/**
	 * The WP-Cron job that makes the next web version waiting.
	 */
	public const JOB = 'creel_make_web_versions';

	/**
	 * A video's web-version statuses.
	 */
	public const WAITING            = 'waiting';
	public const READY              = 'ready';
	public const FAILED             = 'failed';
	public const PLAYED_AS_UPLOADED = 'played_as_uploaded';

	/**
	 * Where a video's status is kept: attachment meta, hidden from WordPress's Custom Fields box.
	 * Videos on the site before creel have none.
	 */
	private const STATUS_KEY = '_creel_web_version';

	/**
	 * Where a video uploaded while originals were kept is marked to keep its original, until it's
	 * kept, and then where the original is: its name in the private folder.
	 */
	private const KEEPS_ORIGINAL_KEY = '_creel_keeps_original';
	private const KEPT_ORIGINAL_KEY  = '_creel_kept_original';

	/**
	 * The private folder for originals, in the uploads folder.
	 */
	private const ORIGINALS_FOLDER = 'creel-originals';

	/**
	 * How many times the job has started on a video's web version without finishing it, so a clip
	 * that stops PHP each time fails rather than stopping the job for ever.
	 */
	private const TRIES_KEY = '_creel_web_version_tries';

	/**
	 * Where a ready video is marked to have its web version made again from its kept original, or a
	 * clip played as uploaded to have its first made from itself. It plays on as it is, until the
	 * new web version takes its place.
	 */
	private const REMAKE_KEY = '_creel_remake_web_version';

	/**
	 * How many times the job starts on a video before it fails.
	 */
	private const MOST_TRIES = 3;

	/**
	 * The lock that lets one request at a time make web versions, so a small server makes one at a
	 * time, and how long a request may hold it before it's taken as dead, in seconds: longer than
	 * a long clip takes on a slow server.
	 */
	private const LOCK         = 'creel_web_version_lock';
	private const LOCK_EXPIRES = 6 * HOUR_IN_SECONDS;

	/**
	 * Registers creel's notes on videos. Hooked to init.
	 */
	public static function register(): void {
		foreach ( array( self::STATUS_KEY, self::TRIES_KEY, self::REMAKE_KEY, self::KEEPS_ORIGINAL_KEY, self::KEPT_ORIGINAL_KEY ) as $meta_key ) {
			register_post_meta(
				'attachment',
				$meta_key,
				array(
					'type'         => 'string',
					'single'       => true,
					'show_in_rest' => false,
				)
			);
		}
	}

	/**
	 * Sets a video creel has just stored waiting for its web version, and has the job make it. Its
	 * original is kept if originals are kept now.
	 *
	 * @param int $video_id The video's attachment ID.
	 */
	public static function start( int $video_id ): void {
		update_post_meta( $video_id, self::STATUS_KEY, self::WAITING );
		if ( Settings::keeps_video_originals() ) {
			update_post_meta( $video_id, self::KEEPS_ORIGINAL_KEY, '1' );
		}
		self::keep_going();
	}

	/**
	 * Sets a clip creel has just cleaned without ffmpeg played as uploaded, so visitors see it at
	 * once. No web version is made, and no original kept, until web versions are remade on a
	 * server with ffmpeg.
	 *
	 * @param int $video_id The video's attachment ID.
	 */
	public static function play_as_uploaded( int $video_id ): void {
		update_post_meta( $video_id, self::STATUS_KEY, self::PLAYED_AS_UPLOADED );
	}

	/**
	 * Has the job make a failed web version again.
	 *
	 * @param int $video_id The video's attachment ID.
	 * @return bool Whether it's waiting again: not if it hadn't failed.
	 */
	public static function try_again( int $video_id ): bool {
		if ( self::FAILED !== self::status( $video_id ) ) {
			return false;
		}

		self::set_waiting( $video_id );
		self::keep_going();

		return true;
	}

	/**
	 * Sets a video waiting for its web version, with no tries made yet.
	 *
	 * @param int $video_id The video's attachment ID.
	 */
	private static function set_waiting( int $video_id ): void {
		update_post_meta( $video_id, self::STATUS_KEY, self::WAITING );
		delete_post_meta( $video_id, self::TRIES_KEY );
	}

	/**
	 * Makes sure the job will run while a video waits, should it have been lost (a cron run that
	 * died before scheduling the next, say).
	 */
	public static function resume(): void {
		if ( self::next_waiting() ) {
			self::keep_going();
		}
	}

	/**
	 * A video's kept original.
	 *
	 * @param int $video_id The video's attachment ID.
	 * @return string Its path, or '' if it has none.
	 */
	public static function kept_original( int $video_id ): string {
		$name = (string) get_post_meta( $video_id, self::KEPT_ORIGINAL_KEY, true );
		$path = '' !== $name ? self::originals_folder() . basename( $name ) : '';

		return '' !== $path && is_file( $path ) ? $path : '';
	}

	/**
	 * How many originals are kept, and how much space they take.
	 *
	 * @return array{count: int, bytes: int}
	 */
	public static function originals(): array {
		$kept = self::kept_originals();

		return array(
			'count' => count( $kept ),
			'bytes' => (int) array_sum( array_map( 'filesize', $kept ) ),
		);
	}

	/**
	 * Has the job make every video with a kept original again from it, and a web version of every
	 * clip played as uploaded, at the quality set now. A ready video plays on as it is meanwhile,
	 * and keeps its web version should the new one fail; a clip played as uploaded plays on as
	 * uploaded. Each clip played as uploaded becomes its kept original if originals are kept now.
	 * Only a server with ffmpeg makes them.
	 *
	 * @return int How many videos it will make.
	 */
	public static function remake(): int {
		if ( ! Ffmpeg::available() ) {
			return 0;
		}
		$from_originals = array_filter( self::with_originals(), static fn( int $video_id ): bool => '' !== self::kept_original( $video_id ) );
		// A clip played as uploaded with an original kept already (its first web version failed) is
		// made from that.
		$played = array_diff( self::videos_played_as_uploaded(), $from_originals );
		foreach ( array_merge( $from_originals, $played ) as $video_id ) {
			if ( self::is_ready( $video_id ) ) {
				update_post_meta( $video_id, self::REMAKE_KEY, '1' );
				delete_post_meta( $video_id, self::TRIES_KEY );
			} else {
				self::set_waiting( $video_id );
			}
		}
		if ( Settings::keeps_video_originals() ) {
			foreach ( $played as $video_id ) {
				update_post_meta( $video_id, self::KEEPS_ORIGINAL_KEY, '1' );
			}
		}
		$count = count( $from_originals ) + count( $played );
		if ( $count ) {
			self::keep_going();
		}

		return $count;
	}

	/**
	 * Deletes every kept original, and keeps none for the videos still waiting to keep theirs. Each
	 * video keeps its web version.
	 *
	 * @return int How many originals were deleted.
	 */
	public static function delete_originals(): int {
		$count = 0;
		foreach ( self::with_originals() as $video_id ) {
			if ( self::delete_original( $video_id ) ) {
				++$count;
			}
			delete_post_meta( $video_id, self::KEPT_ORIGINAL_KEY );
		}
		delete_metadata( 'post', 0, self::KEEPS_ORIGINAL_KEY, '', true );
		// With no original to make it from, a ready video isn't made again. A clip played as uploaded
		// is made from itself, so it still gets its web version.
		foreach ( self::videos_with( self::REMAKE_KEY ) as $video_id ) {
			if ( self::PLAYED_AS_UPLOADED !== self::status( $video_id ) ) {
				delete_post_meta( $video_id, self::REMAKE_KEY );
			}
		}

		return $count;
	}

	/**
	 * Puts every kept original in the Media Library, as creel is deleted with its data: each an
	 * ordinary file attached to nothing, beside its video and named after it. Then the private
	 * folder goes, unless an original couldn't be moved out of it or the Media Library refused it.
	 */
	public static function release_originals(): void {
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';

		foreach ( self::with_originals() as $video_id ) {
			$kept  = self::kept_original( $video_id );
			$video = (string) get_attached_file( $video_id );
			if ( '' === $kept || '' === $video ) {
				continue;
			}
			$folder = dirname( $video );
			$name   = wp_unique_filename( $folder, pathinfo( $video, PATHINFO_FILENAME ) . '-original.' . pathinfo( $kept, PATHINFO_EXTENSION ) );
			$file   = $folder . '/' . $name;
			if ( ! rename( $kept, $file ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- A local file into the uploads folder, as WordPress moves uploads.
				continue;
			}
			clearstatcache( true, $file );
			// As wp_handle_upload() sets an upload's.
			chmod( $file, fileperms( $folder ) & 0666 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- As above.

			$original_id = wp_insert_attachment(
				array(
					/* translators: %s: a video's title. */
					'post_title'     => sprintf( __( '%s (original)', 'creel' ), get_the_title( $video_id ) ),
					'post_excerpt'   => (string) get_post_field( 'post_excerpt', $video_id ),
					'post_mime_type' => (string) wp_check_filetype( $name )['type'],
					'post_status'    => 'inherit',
					'guid'           => trailingslashit( dirname( (string) wp_get_attachment_url( $video_id ) ) ) . $name,
				),
				$file,
				0,
				true
			);
			if ( is_wp_error( $original_id ) ) {
				// Back to the private folder, which then stays, rather than lost beside the video.
				rename( $file, $kept ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- As above.
				continue;
			}
			wp_update_attachment_metadata( $original_id, wp_generate_attachment_metadata( $original_id, $file ) );
			delete_post_meta( $video_id, self::KEPT_ORIGINAL_KEY );
		}

		$folder = self::originals_folder();
		$left   = is_dir( $folder ) ? array_diff( (array) scandir( $folder ), array( '.', '..' ) ) : array();
		if ( is_dir( $folder ) && ! array_diff( $left, array( 'index.php', '.htaccess' ) ) ) {
			foreach ( $left as $guard ) {
				wp_delete_file( $folder . $guard );
			}
			rmdir( $folder ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- creel's private folder, as it made it.
		}
	}

	/**
	 * Deletes a video's kept original with it, wherever the video is deleted from. Hooked to
	 * delete_attachment.
	 *
	 * @param int $attachment_id The attachment being deleted.
	 * @return bool Whether it had a kept original.
	 */
	public static function delete_original( int $attachment_id ): bool {
		$kept = self::kept_original( $attachment_id );
		if ( '' !== $kept ) {
			wp_delete_file( $kept );
		}

		return '' !== $kept;
	}

	/**
	 * Where a video's web version stands.
	 *
	 * @param int $video_id The video's attachment ID.
	 * @return string WAITING, READY, FAILED or PLAYED_AS_UPLOADED, or '' for a video creel didn't
	 *                store (on the site before creel) or that isn't a video.
	 */
	public static function status( int $video_id ): string {
		$status = (string) get_post_meta( $video_id, self::STATUS_KEY, true );

		return in_array( $status, array( self::WAITING, self::READY, self::FAILED, self::PLAYED_AS_UPLOADED ), true ) ? $status : '';
	}

	/**
	 * Whether a video is ready for visitors to see: its web version is ready, or it's played as
	 * uploaded.
	 *
	 * @param int $video_id The video's attachment ID.
	 */
	public static function is_ready( int $video_id ): bool {
		return in_array( self::status( $video_id ), array( self::READY, self::PLAYED_AS_UPLOADED ), true );
	}

	/**
	 * Whether visitors don't see a video yet: creel stored it, and it isn't ready (is_ready()).
	 * Videos on the site before creel are seen as they were.
	 *
	 * @param int $video_id The video's attachment ID.
	 */
	public static function holds_back( int $video_id ): bool {
		return '' !== self::status( $video_id ) && ! self::is_ready( $video_id );
	}

	/**
	 * Leaves a video whose web version isn't ready out of a Video block, in a post, a page or a
	 * session's story. Hooked to render_block_core/video.
	 *
	 * @param string               $html  The block's HTML.
	 * @param array<string, mixed> $block The block.
	 * @return string The HTML, or '' if the video is held back.
	 */
	public static function hide_in_block( string $html, array $block ): string {
		$video_id = (int) ( $block['attrs']['id'] ?? 0 );

		return $video_id && self::holds_back( $video_id ) ? '' : $html;
	}

	/**
	 * Leaves a video whose web version isn't ready out of a [video] shortcode, as the classic
	 * editor's Add Media inserts one: the player goes if any video it plays is held back. In the
	 * story box, the angler reads why instead. Hooked to wp_video_shortcode.
	 *
	 * @param string               $html The player's HTML.
	 * @param array<string, mixed> $atts The shortcode's attributes, its videos' addresses among them.
	 * @return string The HTML, or '' if a video is held back.
	 */
	public static function hide_in_shortcode( string $html, array $atts ): string {
		$held_back = current( array_filter( Videos::in_shortcode( $atts ), array( self::class, 'holds_back' ) ) );
		if ( ! $held_back ) {
			return $html;
		}

		// The editor's preview of what's placed (TinyMCE's media view), which any signed-in user can ask for.
		$preview = wp_doing_ajax() && 'parse-media-shortcode' === sanitize_key( wp_unslash( $_REQUEST['action'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only says which request this is.

		return $preview && current_user_can( 'edit_post', $held_back ) ? '<p>' . esc_html( Video_Screens::status_label( self::status( $held_back ) ) ) . '</p>' : '';
	}

	/**
	 * Makes the oldest web version waiting, then has the job carry on with the next. Does nothing
	 * while another request is making one, but comes back later. Hooked to the
	 * creel_make_web_versions job.
	 */
	public static function make_next(): void {
		if ( ! Lock::take( self::LOCK, self::LOCK_EXPIRES ) ) {
			self::keep_going( MINUTE_IN_SECONDS );
			return;
		}
		try {
			$video_id = self::next_waiting();
			if ( $video_id ) {
				self::make( $video_id );
			}
		} finally {
			Lock::release( self::LOCK );
		}

		if ( self::next_waiting() ) {
			self::keep_going();
		}
	}

	/**
	 * Makes a video's web version, and sets it ready, or failed.
	 *
	 * @param int $video_id The video's attachment ID.
	 */
	private static function make( int $video_id ): void {
		$tries = (int) get_post_meta( $video_id, self::TRIES_KEY, true ) + 1;
		if ( $tries <= self::MOST_TRIES ) {
			update_post_meta( $video_id, self::TRIES_KEY, (string) $tries );
		}
		$made = $tries <= self::MOST_TRIES && self::make_file( $video_id );

		// A video made again that was ready keeps what it played if the new one fails.
		$kept = self::is_ready( $video_id ) ? self::status( $video_id ) : self::FAILED;
		update_post_meta( $video_id, self::STATUS_KEY, $made ? self::READY : $kept );
		delete_post_meta( $video_id, self::TRIES_KEY );
		delete_post_meta( $video_id, self::REMAKE_KEY );
	}

	/**
	 * Makes a video's web version in its file's place.
	 *
	 * @param int $video_id The video's attachment ID.
	 * @return bool Whether its file is now its web version.
	 */
	private static function make_file( int $video_id ): bool {
		$file = (string) get_attached_file( $video_id );
		$kept = self::kept_original( $video_id );
		// Made again from its original, if it has one kept.
		$from   = '' !== $kept ? $kept : $file;
		$format = is_file( $from ) ? Video_Format::from_report( Ffmpeg::report( $from ) ) : null;
		if ( null === $format ) {
			return false;
		}
		if ( '' === $kept && '' !== (string) get_post_meta( $video_id, self::KEEPS_ORIGINAL_KEY, true ) && ! self::keep_original( $video_id, $file ) ) {
			return false;
		}
		$quality = Settings::video_quality();
		$fits    = $quality->fits( $format );
		if ( $fits && $from === $file ) {
			return true;
		}

		$web_version = (string) tempnam( get_temp_dir(), 'creel-web-version' );
		$replaced    = '' !== $web_version
			&& ( $fits ? copy( $from, $web_version ) : Ffmpeg::make_web_version( $from, $web_version, $format, $quality ) )
			// It's made from a stripped clip without its metadata, so this only makes sure.
			&& false === Video_File::from_file( $web_version )?->holds_position()
			&& self::replace( $video_id, $file, $web_version );
		if ( ! $replaced && '' !== $web_version ) {
			wp_delete_file( $web_version );
		}

		return $replaced;
	}

	/**
	 * Keeps a copy of a video's file, as uploaded, as its original.
	 *
	 * @param int    $video_id The video's attachment ID.
	 * @param string $file     The video's file.
	 * @return bool Whether it's kept.
	 */
	private static function keep_original( int $video_id, string $file ): bool {
		$folder = self::make_originals_folder();
		$name   = self::original_name( $video_id );
		if ( '' === $folder || ! copy( $file, $folder . $name ) ) {
			return false;
		}

		update_post_meta( $video_id, self::KEPT_ORIGINAL_KEY, $name );
		delete_post_meta( $video_id, self::KEEPS_ORIGINAL_KEY );

		return true;
	}

	/**
	 * Fetches a moved video's original from the old site (see Journal_Import), straight into the
	 * private folder, and keeps it beside the video again. A video with an original kept here
	 * already keeps it, and so does one whose original's address has expired.
	 *
	 * @param int    $video_id The moved video's attachment ID, or 0 if it didn't come across.
	 * @param string $address  The original's address on the old site, from the export file.
	 */
	public static function fetch_moved_original( int $video_id, string $address ): void {
		if ( ! $video_id || 'attachment' !== get_post_type( $video_id ) || '' !== self::kept_original( $video_id ) ) {
			return;
		}
		$folder = self::make_originals_folder();
		$name   = self::original_name( $video_id );
		if ( '' === $folder ) {
			return;
		}

		$fetched = wp_safe_remote_get(
			$address,
			array(
				'timeout'  => 300,
				'stream'   => true,
				'filename' => $folder . $name,
			)
		);
		if ( ! is_wp_error( $fetched ) && 200 === wp_remote_retrieve_response_code( $fetched ) && is_file( $folder . $name ) && filesize( $folder . $name ) ) {
			update_post_meta( $video_id, self::KEPT_ORIGINAL_KEY, $name );
		} else {
			wp_delete_file( $folder . $name );
		}
	}

	/**
	 * The kept originals, by their videos' attachment IDs.
	 *
	 * @return array<int, string> Their files.
	 */
	public static function kept_originals(): array {
		$videos = self::with_originals();

		return array_filter( array_combine( $videos, array_map( array( self::class, 'kept_original' ), $videos ) ) );
	}

	/**
	 * A new name for a video's kept original: one no one can guess, so the file can't be found at
	 * its address.
	 *
	 * @param int $video_id The video's attachment ID.
	 */
	private static function original_name( int $video_id ): string {
		return $video_id . '-' . strtolower( wp_generate_password( 24, false ) ) . '.mp4';
	}

	/**
	 * The private folder where originals are kept, in the uploads folder so they're backed up and
	 * moved with the site's media.
	 */
	private static function originals_folder(): string {
		return trailingslashit( wp_upload_dir( null, false )['basedir'] ) . self::ORIGINALS_FOLDER . '/';
	}

	/**
	 * Makes the private folder for originals, if it isn't there yet. Web servers that read .htaccess
	 * are told to serve nothing from it, and none lists it; others can't find a file in it, as the
	 * names can't be guessed.
	 *
	 * @return string The folder, or '' if it can't be made.
	 */
	private static function make_originals_folder(): string {
		$folder = self::originals_folder();
		if ( ! wp_mkdir_p( $folder ) ) {
			return '';
		}
		$guards = array(
			'index.php' => "<?php\n// Silence is golden.\n",
			'.htaccess' => "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n",
		);
		foreach ( $guards as $name => $contents ) {
			if ( ! is_file( $folder . $name ) && strlen( $contents ) !== file_put_contents( $folder . $name, $contents ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- creel's private folder, as Uploads makes its own.
				return '';
			}
		}

		return $folder;
	}

	/**
	 * Puts a video's web version in its file's place, with the permissions WordPress gives uploads,
	 * and notes what WordPress knows of the new file (its size, length and so on).
	 *
	 * @param int    $video_id The video's attachment ID.
	 * @param string $file     The video's file.
	 * @param string $web_version The web version.
	 * @return bool Whether it took the file's place: not if the video was deleted meanwhile.
	 */
	private static function replace( int $video_id, string $file, string $web_version ): bool {
		if ( get_attached_file( $video_id ) !== $file ) {
			return false;
		}
		if ( ! rename( $web_version, $file ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- A local file into the uploads folder, as WordPress moves uploads.
			return false;
		}
		clearstatcache( true, $file );
		// As wp_handle_upload() sets an upload's.
		chmod( $file, fileperms( dirname( $file ) ) & 0666 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- As above.

		require_once ABSPATH . 'wp-admin/includes/media.php';
		$read = wp_read_video_metadata( $file );
		wp_update_attachment_metadata( $video_id, array_merge( (array) wp_get_attachment_metadata( $video_id ), is_array( $read ) ? $read : array() ) );

		return true;
	}

	/**
	 * The video waiting longest for its web version, or to have it made again.
	 *
	 * @return int Its attachment ID, or 0 if none is waiting.
	 */
	private static function next_waiting(): int {
		$waiting = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => 1,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Run once per web version made.
					'relation' => 'OR',
					array(
						'key'   => self::STATUS_KEY,
						'value' => self::WAITING,
					),
					array(
						'key'     => self::REMAKE_KEY,
						'compare' => 'EXISTS',
					),
				),
			)
		);

		return $waiting ? (int) $waiting[0] : 0;
	}

	/**
	 * The videos that have an original kept, by what creel noted of them.
	 *
	 * @return int[] Their attachment IDs.
	 */
	private static function with_originals(): array {
		return self::videos_with( self::KEPT_ORIGINAL_KEY );
	}

	/**
	 * The clips played as uploaded, cleaned without ffmpeg.
	 *
	 * @return int[] Their attachment IDs.
	 */
	public static function videos_played_as_uploaded(): array {
		return self::videos_with( self::STATUS_KEY, self::PLAYED_AS_UPLOADED );
	}

	/**
	 * The videos with one of creel's notes, or with it at one value.
	 *
	 * @param string $key   The note's meta key.
	 * @param string $value The value, or '' for any.
	 * @return int[] Their attachment IDs.
	 */
	private static function videos_with( string $key, string $value = '' ): array {
		$query = array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_key'       => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Only on Settings › creel and its actions.
		);
		if ( '' !== $value ) {
			$query['meta_value'] = $value; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- As above.
		}

		return array_map( 'intval', get_posts( $query ) );
	}

	/**
	 * Makes sure the job will run, now or after a while.
	 *
	 * @param int $after How long to wait first, in seconds.
	 */
	private static function keep_going( int $after = 0 ): void {
		if ( ! wp_next_scheduled( self::JOB ) ) {
			wp_schedule_single_event( time() + $after, self::JOB );
		}
	}
}
