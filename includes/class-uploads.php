<?php
/**
 * Uploads class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * Files on their way onto a catch through creel's uploader, sent in pieces of up to 16 MB.
 *
 * The pieces wait in a private temporary folder, outside the uploads folder, since they still hold
 * where a photo was taken. A failed upload resumes from the last piece the server holds. Once the
 * last piece arrives, the file goes through the media pipeline like any upload and onto its catch.
 * Unfinished uploads are deleted after 24 hours.
 *
 * Each upload is two files in that folder, named by its ID: the pieces so far (.part) and what it
 * is (.json: who's sending it, the file's name, size and type, and the record it joins).
 *
 * The record a file joins is a catch or a fishing session.
 */
final class Uploads {

	/**
	 * The biggest piece a request may carry.
	 */
	public const PIECE_SIZE = 16 * MB_IN_BYTES;

	/**
	 * How long an unfinished upload is kept after its last piece arrived.
	 */
	public const KEPT_FOR = DAY_IN_SECONDS;

	/**
	 * The background job that deletes unfinished uploads once they're too old to resume.
	 */
	public const CLEAN_UP = 'creel_clean_up_uploads';

	/**
	 * The kinds of file creel's uploader takes: the photos the media pipeline strips, HEIC photos
	 * where it converts them, and phones' MP4 and QuickTime videos where it has ffmpeg to strip
	 * them.
	 */
	private const TYPES       = array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp' );
	private const HEIC_TYPES  = array( 'image/heic', 'image/heif' );
	private const VIDEO_TYPES = array( 'video/mp4', 'video/quicktime' );

	/**
	 * The kinds of file creel's uploader takes on this site.
	 *
	 * @return string[] Their types, such as image/jpeg.
	 */
	public static function types(): array {
		return array_merge(
			self::TYPES,
			Heic_Converter::available() ? self::HEIC_TYPES : array(),
			Videos::available() ? self::VIDEO_TYPES : array()
		);
	}

	/**
	 * What creel's uploader takes on this site, as the person uploading reads it.
	 */
	public static function types_taken(): string {
		$heic   = Heic_Converter::available();
		$videos = Videos::available();
		if ( $heic && $videos ) {
			return __( 'creel adds JPEG, PNG, GIF, WebP and HEIC photos and MP4 and MOV videos to catches.', 'creel' );
		}
		if ( $videos ) {
			return __( 'creel adds JPEG, PNG, GIF and WebP photos and MP4 and MOV videos to catches.', 'creel' );
		}

		return $heic ? __( 'creel adds JPEG, PNG, GIF, WebP and HEIC photos to catches.', 'creel' ) : __( 'creel adds JPEG, PNG, GIF and WebP photos to catches.', 'creel' );
	}

	/**
	 * Starts an upload for the signed-in user.
	 *
	 * @param string $name     The file's name.
	 * @param int    $size     Its size in bytes.
	 * @param string $type     Its type, such as image/jpeg, or '' if the browser doesn't know it.
	 * @param int    $modified When the file was last changed, as the browser read it, in
	 *                         milliseconds since 1970, or 0 if it isn't known. A file picked again
	 *                         resumes only if it's the same.
	 * @param int    $record   The catch it joins, or 0 for a new draft catch made when it arrives.
	 * @param bool   $import   Whether it comes through photo import, which never stores again a file
	 *                         creel has on any catch.
	 * @return string|\WP_Error The upload's ID, or why it can't start.
	 */
	public static function start( string $name, int $size, string $type, int $modified, int $record, bool $import = false ): string|\WP_Error {
		$kind     = wp_check_filetype( $name )['type'];
		$heic     = in_array( $kind, self::HEIC_TYPES, true );
		$converts = Heic_Converter::available();
		if ( $heic && ! $converts ) {
			return new \WP_Error( 'creel_upload_type', Media_Pipeline::heic_refusal(), array( 'status' => 415 ) );
		}
		// Without ffmpeg, any video is refused for that, even a kind creel doesn't take.
		$video = str_starts_with( (string) $kind, 'video/' );
		if ( $video && ! Videos::available() ) {
			return new \WP_Error( 'creel_upload_type', Videos::refusal(), array( 'status' => 415 ) );
		}
		// A browser on a PC that can't show HEIC may not know a HEIC's type. The media pipeline
		// goes by what the file holds anyway.
		$types = self::types();
		if ( ! in_array( $kind, $types, true ) || ! ( in_array( $type, $types, true ) || ( $heic && '' === $type ) ) ) {
			return new \WP_Error( 'creel_upload_type', self::types_taken(), array( 'status' => 415 ) );
		}
		// A clip's size is checked before any of it is sent.
		$too_big = $video ? Videos::size_refusal( $size ) : '';
		if ( '' !== $too_big ) {
			return new \WP_Error( 'creel_upload_too_big', $too_big, array( 'status' => 413 ) );
		}

		$folder = self::make_folder();
		if ( is_wp_error( $folder ) ) {
			return $folder;
		}

		$upload = bin2hex( random_bytes( 16 ) );
		$saved  = self::save(
			$upload,
			self::describe( $name, $size, $modified, $record ) + array(
				'type'   => $type,
				'import' => $import,
			)
		);
		if ( ! $saved || false === file_put_contents( self::part( $upload ), '' ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- creel's private folder, outside WordPress's filesystem.
			return self::cannot_write();
		}

		if ( ! wp_next_scheduled( self::CLEAN_UP ) ) {
			wp_schedule_single_event( time() + self::KEPT_FOR, self::CLEAN_UP );
		}

		return $upload;
	}

	/**
	 * Deletes the unfinished uploads whose last piece arrived 24 hours ago or more, and leaves a
	 * background job to come back when the next is due to go. Hooked to creel_clean_up_uploads.
	 */
	public static function clean_up(): void {
		$oldest = null;
		foreach ( self::all() as $upload ) {
			if ( self::expired( $upload ) ) {
				self::forget( $upload );
			} else {
				$oldest = min( $oldest ?? PHP_INT_MAX, (int) filemtime( self::part( $upload ) ) );
			}
		}

		if ( null !== $oldest && ! wp_next_scheduled( self::CLEAN_UP ) ) {
			wp_schedule_single_event( $oldest + self::KEPT_FOR, self::CLEAN_UP );
		}
	}

	/**
	 * Deletes every unfinished upload, and creel's private folder where their pieces wait, as creel
	 * is deleted.
	 */
	public static function delete_all(): void {
		$folder = self::folder_path();
		if ( ! is_dir( $folder ) ) {
			return;
		}

		foreach ( array_diff( (array) scandir( $folder ), array( '.', '..' ) ) as $file ) {
			if ( is_file( $folder . $file ) ) {
				wp_delete_file( $folder . $file );
			}
		}
		rmdir( $folder ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- creel's private folder, outside WordPress's filesystem.
	}

	/**
	 * Takes one piece of an upload. The piece may start anywhere up to the end of what the server
	 * holds, so a piece sent again after a lost answer is simply written again. Once the file is
	 * whole, it goes through the media pipeline onto its catch.
	 *
	 * @param string $upload The upload's ID.
	 * @param int    $offset Where the piece starts in the file.
	 * @param string $bytes  The piece.
	 * @return array<string, mixed>|\WP_Error How many bytes the server holds (received) out of the
	 *                                        file's size, and once it's whole, what was added: the
	 *                                        attachment, its record, whether it's a copy creel already
	 *                                        had (duplicate), the fields it filled in (filled, as
	 *                                        Catches::add_file() gives them), what creel read from the
	 *                                        file (facts, a File_Facts or null) and, for a video, how
	 *                                        long it runs in whole seconds (length); or why the piece
	 *                                        wasn't taken.
	 */
	public static function receive( string $upload, int $offset, string $bytes ): array|\WP_Error {
		$state = self::own_upload( $upload );
		if ( is_wp_error( $state ) ) {
			return $state;
		}

		$received = self::received( $upload );
		if ( $offset > $received ) {
			return new \WP_Error(
				'creel_upload_offset',
				__( 'This piece starts after the end of what the server holds. Send the file on from there.', 'creel' ),
				array(
					'status'   => 409,
					'received' => $received,
				)
			);
		}
		if ( '' === $bytes || strlen( $bytes ) > self::PIECE_SIZE || $offset + strlen( $bytes ) > $state['size'] ) {
			return new \WP_Error(
				'creel_upload_piece',
				__( 'A piece must hold at least one byte and at most 16 MB, and end within the file.', 'creel' ),
				array( 'status' => 400 )
			);
		}

		if ( ! self::write_piece( $upload, $offset, $bytes ) ) {
			return self::cannot_write();
		}

		$received = $offset + strlen( $bytes );
		$answer   = array(
			'upload'   => $upload,
			'received' => $received,
			'size'     => $state['size'],
		);
		if ( $received < $state['size'] ) {
			return $answer;
		}

		$added = self::finish( $upload, $state );

		return is_wp_error( $added ) ? $added : $answer + array( 'added' => $added );
	}

	/**
	 * Gives up on an upload of the signed-in user's, deleting its pieces.
	 *
	 * @param string $upload The upload's ID.
	 * @return true|\WP_Error True once it's gone, or that there's no such upload.
	 */
	public static function give_up( string $upload ): true|\WP_Error {
		$state = self::own_upload( $upload );
		if ( is_wp_error( $state ) ) {
			return $state;
		}
		self::forget( $upload );

		return true;
	}

	/**
	 * The signed-in user's unfinished upload of a file, if it can resume: the same file (by its
	 * name, size and when it was last changed) on its way to the same catch, whose last piece
	 * arrived less than 24 hours ago.
	 *
	 * @param string $name     The file's name.
	 * @param int    $size     Its size in bytes.
	 * @param int    $modified When it was last changed, as start() takes it.
	 * @param int    $record   The catch it joins, or 0 for a new draft catch.
	 * @return array{upload: string, received: int}|null The upload and how many bytes the server
	 *                                                    holds, or null if there's none to resume.
	 */
	public static function resumable( string $name, int $size, int $modified, int $record ): ?array {
		$wanted = self::describe( $name, $size, $modified, $record );
		foreach ( self::waiting() as $upload ) {
			$state = (array) self::state( $upload );
			// The state starts as describe() orders it.
			if ( array_intersect_key( $state, $wanted ) === $wanted ) {
				return array(
					'upload'   => $upload,
					'received' => self::received( $upload ),
				);
			}
		}

		return null;
	}

	/**
	 * What identifies an upload of a file: who's sending it, to which record, and the file as the
	 * browser read it. An upload's state starts with these, in this order.
	 *
	 * @param string $name     The file's name.
	 * @param int    $size     Its size in bytes.
	 * @param int    $modified When it was last changed, as start() takes it.
	 * @param int    $record   The record it joins, or 0 for a new draft catch.
	 * @return array<string, int|string>
	 */
	private static function describe( string $name, int $size, int $modified, int $record ): array {
		return array(
			'user'     => get_current_user_id(),
			'record'   => $record,
			'name'     => $name,
			'size'     => $size,
			'modified' => $modified,
		);
	}

	/**
	 * Every upload in the folder, waiting or too old to resume.
	 *
	 * @return string[] Their IDs.
	 */
	private static function all(): array {
		return array_map(
			static fn( string $file ): string => basename( $file, '.json' ),
			(array) glob( self::folder_path() . '*.json' )
		);
	}

	/**
	 * The uploads waiting for their next piece: those whose last piece arrived less than 24 hours ago.
	 *
	 * @return string[] Their IDs.
	 */
	private static function waiting(): array {
		return array_values( array_filter( self::all(), static fn( string $upload ): bool => ! self::expired( $upload ) ) );
	}

	/**
	 * Whether an upload's last piece arrived 24 hours ago or more, so it can't resume.
	 *
	 * @param string $upload The upload's ID.
	 */
	private static function expired( string $upload ): bool {
		clearstatcache( true, self::part( $upload ) );
		$last_piece = is_file( self::part( $upload ) ) ? (int) filemtime( self::part( $upload ) ) : 0;

		return $last_piece <= time() - self::KEPT_FOR;
	}

	/**
	 * Puts a whole file through the media pipeline onto its catch or session, and lets go of its
	 * pieces.
	 *
	 * @param string               $upload The upload's ID.
	 * @param array<string, mixed> $state  What the upload is.
	 * @return array<string, mixed>|\WP_Error What was added, or why the file was refused.
	 */
	private static function finish( string $upload, array $state ): array|\WP_Error {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		// Photo import's Groups may have merged away the catch an imported file was on its way to:
		// the file goes into a new draft catch, and Groups moves it where it belongs.
		$gone = ! in_array( get_post_type( $state['record'] ), array( Catches::POST_TYPE, Sessions::POST_TYPE ), true ) || 'trash' === get_post_status( $state['record'] );
		if ( ! empty( $state['import'] ) && $state['record'] && $gone ) {
			$state['record'] = 0;
		}

		$attachment_id = media_handle_sideload(
			array(
				'name'     => $state['name'],
				'tmp_name' => self::part( $upload ),
			),
			$state['record']
		);
		self::forget( $upload );
		if ( is_wp_error( $attachment_id ) ) {
			return new \WP_Error( 'creel_upload_refused', $attachment_id->get_error_message(), array( 'status' => 400 ) );
		}

		$facts  = Media_Pipeline::facts( $attachment_id );
		$length = wp_attachment_is( 'video', $attachment_id ) ? (int) ( wp_get_attachment_metadata( $attachment_id )['length'] ?? 0 ) : 0;
		$copy   = self::copy_of( $attachment_id, $facts, $state['record'], ! empty( $state['import'] ) );
		if ( $copy ) {
			// creel has this photo already, so the copy isn't kept, but it may say more of a catch.
			wp_delete_attachment( $attachment_id, true );
			$record = $copy['record'];
			$filled = $facts && Catches::POST_TYPE === get_post_type( $record ) ? Catches::fill_in( $record, $facts ) : array();
		} else {
			$record = $state['record'] ? $state['record'] : self::new_catch_for( $attachment_id );
			if ( is_wp_error( $record ) ) {
				return $record;
			}
			$filled = Sessions::POST_TYPE === get_post_type( $record ) ? Sessions::add_file( $record, $attachment_id ) : Catches::add_file( $record, $attachment_id, ! empty( $state['import'] ) );
		}
		if ( is_wp_error( $filled ) ) {
			return $filled;
		}

		return array(
			'attachment' => $copy ? $copy['attachment'] : $attachment_id,
			'record'     => $record,
			'duplicate'  => (bool) $copy,
			'filled'     => $filled,
			'facts'      => $facts,
			'length'     => $length,
		);
	}

	/**
	 * The copy creel already has of a file, on the catch it's joining, or on any catch in the
	 * journal. Copies on catches in the Trash don't count. A file joining a fishing session counts
	 * only the session's own copy: a photo of a catch may join its session too.
	 *
	 * @param string $name           The file's name, which says whether it's a photo or a video.
	 * @param string $capture_moment When the file was taken, as File_Facts holds it, or ''.
	 * @param string $image_id       The camera's ID for it, or ''.
	 * @param string $content_hash   The hash of its contents, or ''.
	 * @param int    $record         The catch or session it's joining, whose copy comes first, or 0.
	 * @return array{attachment: int, record: int}|null The copy and its record, or null if there's
	 *                                                 none.
	 */
	public static function existing( string $name, string $capture_moment, string $image_id, string $content_hash, int $record ): ?array {
		$kind   = str_starts_with( (string) wp_check_filetype( $name )['type'], 'video/' ) ? 'video' : 'image';
		$copies = Media_Pipeline::copies( $kind, $capture_moment, $image_id, $content_hash );
		if ( Sessions::POST_TYPE === get_post_type( $record ) ) {
			return self::sessions_copy( $copies, $record );
		}

		$found = null;
		foreach ( $copies as $attachment_id ) {
			$catch_id = Catches::catch_of_file( $attachment_id );
			if ( ! $catch_id || 'trash' === get_post_status( $catch_id ) ) {
				continue;
			}
			$copy = array(
				'attachment' => $attachment_id,
				'record'     => $catch_id,
			);
			if ( $catch_id === $record ) {
				return $copy;
			}
			$found ??= $copy;
		}

		return $found;
	}

	/**
	 * The copy creel already has of a file that has just arrived: on the catch or session it's
	 * joining, as a photo added to two records is stored twice, or for a new draft catch or photo
	 * import, on any catch in the journal (the catch it's joining first).
	 *
	 * @param int             $attachment_id The file that has arrived.
	 * @param File_Facts|null $facts         What it says of itself, or null if it couldn't be read.
	 * @param int             $record        The catch or session it's joining, or 0 for a new draft catch.
	 * @param bool            $anywhere      Whether a copy on any catch counts, as for photo import.
	 * @return array{attachment: int, record: int}|null The copy and its record, or null if there's
	 *                                                 none.
	 */
	private static function copy_of( int $attachment_id, ?File_Facts $facts, int $record, bool $anywhere = false ): ?array {
		if ( ! $facts ) {
			return null;
		}

		$kind   = wp_attachment_is( 'video', $attachment_id ) ? 'video' : 'image';
		$copies = array_diff( Media_Pipeline::copies( $kind, $facts->capture_moment, $facts->image_id, $facts->content_hash ), array( $attachment_id ) );
		if ( Sessions::POST_TYPE === get_post_type( $record ) ) {
			return self::sessions_copy( $copies, $record );
		}

		$found = null;
		foreach ( $copies as $copy ) {
			$catch_id = Catches::catch_of_file( $copy );
			$on_it    = array(
				'attachment' => $copy,
				'record'     => $catch_id,
			);
			if ( $catch_id && $catch_id === $record ) {
				return $on_it;
			}
			if ( $catch_id && ( ! $record || $anywhere ) && 'trash' !== get_post_status( $catch_id ) ) {
				$found ??= $on_it;
			}
		}

		return $found;
	}

	/**
	 * A fishing session's own copy among copies of a file.
	 *
	 * @param int[] $copies     The copies' attachment IDs.
	 * @param int   $session_id The session's ID.
	 * @return array{attachment: int, record: int}|null The session's copy, or null if it has none.
	 */
	private static function sessions_copy( array $copies, int $session_id ): ?array {
		foreach ( $copies as $copy ) {
			if ( Sessions::session_of_file( $copy ) === $session_id ) {
				return array(
					'attachment' => $copy,
					'record'     => $session_id,
				);
			}
		}

		return null;
	}

	/**
	 * Makes a new draft catch for a file that has arrived, or lets go of the file if it can't.
	 *
	 * @param int $attachment_id The file's attachment ID.
	 * @return int|\WP_Error The catch's ID, or why it couldn't be made.
	 */
	private static function new_catch_for( int $attachment_id ): int|\WP_Error {
		$catch_id = Catches::create( array() );
		if ( is_wp_error( $catch_id ) ) {
			wp_delete_attachment( $attachment_id, true );
		}

		return $catch_id;
	}

	/**
	 * An upload the signed-in user started, if it's still waiting.
	 *
	 * @param string $upload The upload's ID.
	 * @return array<string, mixed>|\WP_Error What it is, or that there's no such upload (for
	 *                                        someone else's too, so IDs can't be tried out).
	 */
	private static function own_upload( string $upload ): array|\WP_Error {
		$state = self::state( $upload );
		if ( ! $state || get_current_user_id() !== $state['user'] || self::expired( $upload ) ) {
			return new \WP_Error( 'creel_no_such_upload', __( 'There is no such upload. It may have finished, or been given up after 24 hours.', 'creel' ), array( 'status' => 404 ) );
		}

		return $state;
	}

	/**
	 * What an upload is, as saved when it started.
	 *
	 * @param string $upload The upload's ID.
	 * @return array<string, mixed>|null What it is, or null if there's no such upload.
	 */
	private static function state( string $upload ): ?array {
		if ( ! preg_match( '/^[0-9a-f]{32}$/', $upload ) || ! is_readable( self::path( $upload, 'json' ) ) ) {
			return null;
		}
		$state = json_decode( (string) file_get_contents( self::path( $upload, 'json' ) ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- creel's private folder, outside WordPress's filesystem.

		return is_array( $state ) ? $state : null;
	}

	/**
	 * Saves what an upload is.
	 *
	 * @param string               $upload The upload's ID.
	 * @param array<string, mixed> $state  What it is.
	 * @return bool Whether it was saved.
	 */
	private static function save( string $upload, array $state ): bool {
		return false !== file_put_contents( self::path( $upload, 'json' ), (string) wp_json_encode( $state ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- creel's private folder, outside WordPress's filesystem.
	}

	/**
	 * How many bytes of an upload the server holds.
	 *
	 * @param string $upload The upload's ID.
	 */
	private static function received( string $upload ): int {
		clearstatcache( true, self::part( $upload ) );

		return is_file( self::part( $upload ) ) ? (int) filesize( self::part( $upload ) ) : 0;
	}

	/**
	 * Writes a piece into an upload's file at its place, dropping whatever came after it.
	 *
	 * @param string $upload The upload's ID.
	 * @param int    $offset Where the piece starts.
	 * @param string $bytes  The piece.
	 * @return bool Whether all of it was written.
	 */
	private static function write_piece( string $upload, int $offset, string $bytes ): bool {
		// phpcs:disable WordPress.WP.AlternativeFunctions -- creel's private folder, outside WordPress's filesystem; pieces are written in place.
		$file = fopen( self::part( $upload ), 'c+b' );
		if ( ! $file ) {
			return false;
		}
		flock( $file, LOCK_EX );
		$written = ftruncate( $file, $offset ) && 0 === fseek( $file, $offset ) && strlen( $bytes ) === fwrite( $file, $bytes );
		fflush( $file );
		flock( $file, LOCK_UN );
		fclose( $file );
		// phpcs:enable WordPress.WP.AlternativeFunctions
		// PHP keeps the size it last read, and writing doesn't change it: WordPress would take a file
		// sent in one piece for the empty one received() saw before it was written (as PHP 8.2 does).
		clearstatcache( true, self::part( $upload ) );

		return $written;
	}

	/**
	 * Deletes an upload's files.
	 *
	 * @param string $upload The upload's ID.
	 */
	private static function forget( string $upload ): void {
		foreach ( array( 'part', 'json' ) as $extension ) {
			if ( is_file( self::path( $upload, $extension ) ) ) {
				wp_delete_file( self::path( $upload, $extension ) );
			}
		}
	}

	/**
	 * The file holding an upload's pieces so far.
	 *
	 * @param string $upload The upload's ID.
	 */
	private static function part( string $upload ): string {
		return self::path( $upload, 'part' );
	}

	/**
	 * One of an upload's files in creel's private folder.
	 *
	 * @param string $upload    The upload's ID.
	 * @param string $extension part or json.
	 */
	private static function path( string $upload, string $extension ): string {
		return self::folder_path() . $upload . '.' . $extension;
	}

	/**
	 * The private folder where pieces wait: in WordPress's temporary folder, readable only by the
	 * server. Should that folder be inside the site (WordPress falls back to wp-content when nothing
	 * else is writable), web servers that read .htaccess are told to serve nothing from it, and the
	 * upload IDs naming the files can't be guessed.
	 */
	private static function folder_path(): string {
		return trailingslashit( get_temp_dir() ) . 'creel-uploads/';
	}

	/**
	 * Makes the private folder, if it isn't there yet.
	 *
	 * @return string|\WP_Error The folder, or why it can't be made.
	 */
	private static function make_folder(): string|\WP_Error {
		$folder = self::folder_path();
		if ( ! is_dir( $folder ) ) {
			if ( ! wp_mkdir_p( $folder ) ) {
				return self::cannot_write();
			}
			chmod( $folder, 0700 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- creel's private folder, outside WordPress's filesystem.
			// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- As above.
			file_put_contents( $folder . 'index.php', "<?php\n// Silence is golden.\n" );
			file_put_contents( $folder . '.htaccess', "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" );
			// phpcs:enable WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}

		return $folder;
	}

	/**
	 * Why an upload can't go on when the server can't write its pieces, or a video's poster.
	 */
	public static function cannot_write(): \WP_Error {
		return new \WP_Error( 'creel_upload_cannot_write', __( 'The server couldn’t store this upload. Try again later.', 'creel' ), array( 'status' => 500 ) );
	}
}
