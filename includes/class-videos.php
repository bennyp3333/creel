<?php
/**
 * Videos class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * What happens to every video uploaded to the site, and its poster.
 *
 * Before WordPress names, checks and stores an uploaded video, creel reads when and where it was
 * made from the file as uploaded, then has ffmpeg rewrap it as an MP4 with only its first video
 * track, its first AAC audio track (or else its first) and no metadata (see Ffmpeg::rewrap()). The
 * MP4 is read again. Where an AVCHD camcorder wrote where it was into the picture, it's rewrapped
 * again without the picture's SEI units that hold it. It's refused if anything in it still says
 * where.
 * WordPress sees only the MP4.
 *
 * Without ffmpeg, creel cleans an MP4 or MOV clip in place instead (see Video_Cleaner), refusing
 * what it can't clean, and the clip is played as uploaded (see Web_Versions). A MOV is stored named
 * .mp4, which browsers play.
 *
 * Each video creel stores gets a poster: a frame, as a JPEG attachment whose parent is the video
 * and which is the video's own featured image (WordPress's thumbnail for a video). The poster is
 * taken at 1 second, and the angler can take it from elsewhere ("Use this frame"). Without ffmpeg,
 * the frame is drawn in the browser: creel's uploader sends the frame at 1 second as it uploads a
 * clip, and "Use this frame" the frame picked. Until one comes, a copy of creel's placeholder (a
 * plain dark image with a play symbol) stands in, as it does for a clip uploaded in the Media
 * Library. A catch with no photo has its first video's poster as its cover.
 *
 * Videos already on the site before creel was installed are left alone.
 */
final class Videos {

	/**
	 * creel's Site Health test of videos.
	 */
	public const SITE_HEALTH_TEST = 'creel_videos';

	/**
	 * Where in a clip its first poster is taken, in seconds.
	 */
	public const POSTER_AT = 1.0;

	/**
	 * The size limit a fresh install has, in MB.
	 */
	public const DEFAULT_SIZE_LIMIT = 500;

	/**
	 * creel's placeholder poster, in its folder: a plain dark image with a play symbol.
	 */
	public const PLACEHOLDER_POSTER = '/images/placeholder-poster.jpg';

	/**
	 * The query variable that leaves posters out of a query of files (see leave_out_posters()).
	 */
	private const HIDE_POSTERS = 'creel_hide_posters';

	/**
	 * What creel tells the angler of each clip it cleaned in this request without ffmpeg (see
	 * notices()), by the path it was uploaded at.
	 *
	 * @var array<string, string[]>
	 */
	private static array $notices = array();

	/**
	 * Why creel refuses a video that isn't an MP4 or MOV clip where it has no ffmpeg, for the
	 * person uploading.
	 */
	public static function format_refusal(): string {
		return __( 'This video wasn’t uploaded: without ffmpeg on the server, creel takes only MP4 and MOV clips, as phones, GoPros and drones record.', 'creel' );
	}

	/**
	 * Why creel refuses a clip for its size, if it does: clips bigger than the size limit set in
	 * Settings › creel › Videos.
	 *
	 * @param int $bytes The clip's size.
	 * @return string The reason, for the person uploading, or '' if the clip isn't too big.
	 */
	public static function size_refusal( int $bytes ): string {
		$limit = Settings::video_size_limit();
		if ( $bytes <= $limit * 1000000 ) {
			return '';
		}

		return sprintf(
			/* translators: 1: the clip's size in MB, such as 612. 2: the biggest clip creel takes, in MB, such as 500. */
			__( 'This clip is %1$s MB. creel takes clips up to %2$s MB: trim it on your phone, then upload it again.', 'creel' ),
			number_format_i18n( (int) ceil( $bytes / 1000000 ) ),
			number_format_i18n( $limit )
		);
	}

	/**
	 * Whether an uploaded file is a video: WordPress takes it for one by its name, or it holds a
	 * video by its first bytes and isn't named as a sound.
	 *
	 * @param string $name  The file's name as uploaded.
	 * @param string $start Its first bytes, at least Image_File::FORMAT_BYTES of them.
	 */
	public static function is_video( string $name, string $start ): bool {
		$type = (string) wp_check_filetype( $name )['type'];
		if ( str_starts_with( $type, 'video/' ) ) {
			return true;
		}

		return ! str_starts_with( $type, 'audio/' ) && self::looks_like_video( $start );
	}

	/**
	 * Gets an uploaded video ready for WordPress: refuses it past the size limit, reads creel's facts
	 * from it as uploaded, then has ffmpeg rewrap it as an MP4 in its place, or without ffmpeg
	 * cleans it in place. Either way it's named as an MP4.
	 *
	 * @param array<string, mixed> $file The upload, as in $_FILES.
	 * @return array{0: array<string, mixed>, 1: File_Facts|null} The upload, now an MP4, or with an
	 *                                                           error if it's refused; and its facts.
	 */
	public static function prepare_upload( array $file ): array {
		$path    = (string) $file['tmp_name'];
		$too_big = self::size_refusal( (int) filesize( $path ) );
		if ( '' !== $too_big ) {
			$file['error'] = $too_big;
			return array( $file, null );
		}

		$name    = (string) ( $file['name'] ?? 'video' );
		$facts   = File_Facts::of_video( (string) hash_file( 'sha256', $path ), Video_File::from_file( $path ), $name, wp_timezone() );
		$refusal = Ffmpeg::available() ? self::rewrap( $path ) : self::clean( $path );
		if ( '' !== $refusal ) {
			$file['error'] = $refusal;
			return array( $file, null );
		}
		clearstatcache( true, $path );

		$file['name'] = preg_replace( '/\.[^.]*$/', '', $name ) . '.mp4';
		$file['type'] = 'video/mp4';
		$file['size'] = (int) filesize( $path );

		return array( $file, $facts );
	}

	/**
	 * What creel tells the angler of a clip it took in this request, which creel's uploader shows
	 * by it: without ffmpeg, that some browsers can't play its HEVC picture, and that its sound was
	 * left out. The upload goes on either way, and the Media Library shows none of them.
	 *
	 * @param string $path Where the clip was uploaded, before WordPress moved it.
	 * @return string[] The notices, for the person uploading.
	 */
	public static function notices( string $path ): array {
		return self::$notices[ wp_normalize_path( $path ) ] ?? array();
	}

	/**
	 * Gives a video creel has just stored its poster, and has what visitors see made: with ffmpeg,
	 * a frame at 1 second and a web version, made in the background; without, a copy of the
	 * placeholder, and the clip played as uploaded at once.
	 *
	 * @param int $video_id The video's attachment ID.
	 */
	public static function after_storing( int $video_id ): void {
		// A video without a poster is still stored: the angler can take one from it later.
		if ( Ffmpeg::available() ) {
			self::make_poster( $video_id, self::POSTER_AT );
			Web_Versions::start( $video_id );
			return;
		}

		Web_Versions::play_as_uploaded( $video_id );
		$placeholder = (string) file_get_contents( CREEL_DIR . self::PLACEHOLDER_POSTER ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- creel's own file.
		if ( '' !== $placeholder ) {
			self::store_poster( $video_id, $placeholder );
		}
	}

	/**
	 * Why creel refuses a video handed to WordPress as bytes, which it writes straight into the
	 * uploads folder under the name given (XML-RPC does this), so it can't be rewrapped.
	 */
	public static function bits_refusal(): string {
		return __( 'This video wasn’t uploaded: creel removes where a video was made before storing it, and can’t for videos sent this way. Upload it in the Media Library instead.', 'creel' );
	}

	/**
	 * Makes a video's poster from one of its frames, in place of the poster it had. A catch whose
	 * cover was the old poster takes the new one.
	 *
	 * @param int   $video_id The video's attachment ID.
	 * @param float $seconds  Where the frame is, in seconds from the start. A clip shorter than that
	 *                        gives its first frame.
	 * @return int|\WP_Error The poster's attachment ID, or why it couldn't be made.
	 */
	public static function make_poster( int $video_id, float $seconds ): int|\WP_Error {
		$video = self::file_of( $video_id );
		if ( is_wp_error( $video ) ) {
			return $video;
		}
		if ( ! Ffmpeg::available() ) {
			return new \WP_Error( 'creel_no_ffmpeg', __( 'creel needs ffmpeg on the server to take a frame from a video.', 'creel' ), array( 'status' => 503 ) );
		}

		$frame = (string) tempnam( get_temp_dir(), 'creel-poster' );
		$taken = '' !== $frame && ( Ffmpeg::frame( $video, $seconds, $frame ) || ( $seconds > 0 && Ffmpeg::frame( $video, 0.0, $frame ) ) );
		// ffmpeg writes a plain JPEG; stripping it as an upload is stripped keeps it so.
		$bytes = $taken ? self::stripped_jpeg( (string) file_get_contents( $frame ) ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file ffmpeg just wrote.
		if ( '' !== $frame ) {
			wp_delete_file( $frame );
		}
		if ( null === $bytes ) {
			return new \WP_Error( 'creel_no_frame', __( 'creel couldn’t take a frame from this video.', 'creel' ), array( 'status' => 500 ) );
		}

		return self::store_poster( $video_id, $bytes );
	}

	/**
	 * Whether a video's poster is a frame drawn in the browser, as on a server without ffmpeg:
	 * creel's uploader sends one as it uploads a clip, and "Use this frame" sends the frame picked.
	 */
	public static function posters_in_browser(): bool {
		return ! Ffmpeg::available();
	}

	/**
	 * Makes a frame drawn in the browser a video's poster, in place of the poster it had, as a site
	 * without ffmpeg takes posters. The frame is checked and stripped as an uploaded image is. A
	 * catch whose cover was the old poster takes the new one.
	 *
	 * @param int    $video_id The video's attachment ID.
	 * @param string $bytes    The frame, a JPEG.
	 * @return int|\WP_Error The poster's attachment ID, or why it couldn't be made.
	 */
	public static function use_frame( int $video_id, string $bytes ): int|\WP_Error {
		$video = self::file_of( $video_id );
		if ( is_wp_error( $video ) ) {
			return $video;
		}

		$jpeg = self::stripped_jpeg( $bytes );
		if ( null === $jpeg ) {
			return new \WP_Error( 'creel_not_a_frame', __( 'This frame isn’t a JPEG image, so it can’t be the video’s poster.', 'creel' ), array( 'status' => 400 ) );
		}

		return self::store_poster( $video_id, $jpeg );
	}

	/**
	 * A video's stored file.
	 *
	 * @param int $video_id The video's attachment ID.
	 * @return string|\WP_Error Its path, or that there's no such video.
	 */
	private static function file_of( int $video_id ): string|\WP_Error {
		$video = (string) get_attached_file( $video_id );
		if ( ! wp_attachment_is( 'video', $video_id ) || ! is_file( $video ) ) {
			return new \WP_Error( 'creel_no_such_video', __( 'There is no such video.', 'creel' ), array( 'status' => 404 ) );
		}

		return $video;
	}

	/**
	 * A JPEG for a poster, checked as WordPress checks an uploaded image (its size can be read) and
	 * stripped as creel strips one (see Media_Pipeline).
	 *
	 * @param string $bytes The JPEG.
	 * @return string|null The JPEG stripped, or null if it isn't a JPEG image creel can read.
	 */
	private static function stripped_jpeg( string $bytes ): ?string {
		$image = Image_File::from_bytes( $bytes );
		if ( 'jpeg' !== $image?->format() || false === getimagesizefromstring( $bytes ) ) {
			return null;
		}

		try {
			return $image->stripped();
		} catch ( Unreadable_Image $unreadable ) {
			return null;
		}
	}

	/**
	 * Stores a JPEG as a video's poster, in place of the poster it had. A catch whose cover was the
	 * old poster takes the new one.
	 *
	 * @param int    $video_id The video's attachment ID.
	 * @param string $bytes    The JPEG, holding no metadata.
	 * @return int|\WP_Error The poster's attachment ID, or why it couldn't be stored.
	 */
	private static function store_poster( int $video_id, string $bytes ): int|\WP_Error {
		$video  = (string) get_attached_file( $video_id );
		$folder = dirname( $video );
		$path   = $folder . '/' . wp_unique_filename( $folder, pathinfo( $video, PATHINFO_FILENAME ) . '-poster.jpg' );
		if ( strlen( $bytes ) !== file_put_contents( $path, $bytes ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- The uploads folder, as WordPress writes it.
			wp_delete_file( $path );
			return Uploads::cannot_write();
		}

		$poster_id = wp_insert_attachment(
			array(
				'post_mime_type' => 'image/jpeg',
				/* translators: %s: a video's title. */
				'post_title'     => sprintf( __( 'Poster of %s', 'creel' ), get_the_title( $video_id ) ),
				'post_content'   => '',
				'post_status'    => 'inherit',
			),
			$path,
			$video_id,
			true
		);
		if ( is_wp_error( $poster_id ) ) {
			wp_delete_file( $path );
			return $poster_id;
		}
		require_once ABSPATH . 'wp-admin/includes/image.php';
		wp_update_attachment_metadata( $poster_id, wp_generate_attachment_metadata( $poster_id, $path ) );

		$old = self::poster_of( $video_id );
		set_post_thumbnail( $video_id, $poster_id );
		if ( $old ) {
			wp_delete_attachment( $old, true );
		}
		$catch_id = Record_Files::record_of( $video_id, Catches::POST_TYPE );
		if ( $catch_id ) {
			Record_Files::remake_cover( $catch_id );
		}

		return $poster_id;
	}

	/**
	 * The address of a video's poster, at the size Fill in's photos show it.
	 *
	 * @param int $video_id The video's attachment ID.
	 * @return string The address, or '' if it has no poster.
	 */
	public static function poster_url( int $video_id ): string {
		$poster = self::poster_of( $video_id );

		return $poster ? (string) wp_get_attachment_image_url( $poster, 'medium' ) : '';
	}

	/**
	 * A video's poster, if creel made it: the video's featured image, whose parent is the video.
	 *
	 * @param int $video_id The video's attachment ID.
	 * @return int The poster's attachment ID, or 0 if it has none of creel's.
	 */
	public static function poster_of( int $video_id ): int {
		$poster_id = (int) get_post_thumbnail_id( $video_id );

		return $poster_id && wp_get_post_parent_id( $poster_id ) === $video_id ? $poster_id : 0;
	}

	/**
	 * Leaves posters out of the files a media window lists, as the Media Library's grid, a story's
	 * Add Media window and the featured image box do, and out of the media route's lists, as the
	 * block editor's Media tab, so each video is listed once. Its poster is reached through it.
	 * Files asked for by their IDs, as a gallery's are, are found as asked. Hooked to
	 * ajax_query_attachments_args and rest_attachment_query.
	 *
	 * @param array<string, mixed> $query The files' query.
	 * @return array<string, mixed> The query.
	 */
	public static function hide_posters( array $query ): array {
		if ( empty( $query['post__in'] ) ) {
			$query[ self::HIDE_POSTERS ] = true;
		}

		return $query;
	}

	/**
	 * Leaves posters out of the Media Library's list (wp-admin/upload.php in list mode), as out of
	 * its grid (hide_posters()). Hooked to pre_get_posts.
	 *
	 * @param \WP_Query $query The query.
	 */
	public static function hide_posters_from_library_list( \WP_Query $query ): void {
		if ( is_admin() && $query->is_main_query() && self::is_media_library() ) {
			$query->set( self::HIDE_POSTERS, true );
		}
	}

	/**
	 * Leaves posters out of a query of files that asks to (see hide_posters()). Hooked to
	 * posts_where.
	 *
	 * @param string    $where The query's WHERE clause.
	 * @param \WP_Query $query The query.
	 * @return string The clause.
	 */
	public static function leave_out_posters( string $where, \WP_Query $query ): string {
		global $wpdb;

		return $query->get( self::HIDE_POSTERS ) ? $where . ' AND NOT ' . self::is_poster( $wpdb->posts ) : $where;
	}

	/**
	 * Plays a video creel stored in a [video] shortcode, such as one placed in a session's story,
	 * as creel's videos play: behind its poster as it is now ("Use this frame" may have changed it
	 * since it was placed), loading nothing until play is pressed, and never by itself. Hooked to
	 * shortcode_atts_video.
	 *
	 * @param array<string, mixed> $atts The shortcode's attributes, WordPress's defaults filled in.
	 * @return array<string, mixed> The attributes.
	 */
	public static function play_in_shortcode( array $atts ): array {
		$video_id = self::in_shortcode( $atts )[0] ?? 0;
		if ( ! $video_id || '' === Web_Versions::status( $video_id ) ) {
			return $atts;
		}

		$poster_id        = self::poster_of( $video_id );
		$atts['poster']   = $poster_id ? (string) wp_get_attachment_image_url( $poster_id, 'large' ) : '';
		$atts['preload']  = 'none';
		$atts['autoplay'] = '';

		return $atts;
	}

	/**
	 * The videos a [video] shortcode plays, found by its addresses.
	 *
	 * @param array<string, mixed> $atts The shortcode's attributes.
	 * @return int[] The attachment IDs of those in the Media Library, in the shortcode's order.
	 */
	public static function in_shortcode( array $atts ): array {
		$videos = array();
		foreach ( Story_Files::VIDEO_SOURCES as $source ) {
			$video_id = is_string( $atts[ $source ] ?? null ) ? self::at( $atts[ $source ] ) : 0;
			if ( $video_id ) {
				$videos[] = $video_id;
			}
		}

		return $videos;
	}

	/**
	 * The video in the Media Library at an address.
	 *
	 * @param string $address The address, with or without a query.
	 * @return int The video's attachment ID, or 0 if there's none there.
	 */
	public static function at( string $address ): int {
		$address  = strtok( $address, '?' );
		$video_id = is_string( $address ) && '' !== $address ? attachment_url_to_postid( $address ) : 0;

		return $video_id && wp_attachment_is( 'video', $video_id ) ? $video_id : 0;
	}

	/**
	 * Lets go of the posters creel made (poster_of()), so each stays in the Media Library, attached
	 * to nothing, as creel is deleted with its data. A video keeps its poster as its featured image,
	 * which WordPress shows. As WordPress lets go of a deleted post's files, without a save's hooks.
	 */
	public static function let_go_of_posters(): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Run once, as creel is deleted; is_poster() takes no input.
		$poster_ids = $wpdb->get_col( "SELECT poster.ID FROM {$wpdb->posts} AS poster WHERE poster.post_type = 'attachment' AND " . self::is_poster( 'poster' ) );
		foreach ( array_map( 'intval', $poster_ids ) as $poster_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Only the parent changes; the cache is cleared next.
			$wpdb->update( $wpdb->posts, array( 'post_parent' => 0 ), array( 'ID' => $poster_id ) );
			clean_post_cache( $poster_id );
		}
	}

	/**
	 * Points a moved video at its moved poster (see Journal_Import). The importer leaves a poster
	 * that didn't come across pointing at the old site's ID, which here may be another file.
	 *
	 * @param int          $attachment_id A file the import wrote.
	 * @param Imported_Ids $ids           Where the import put the old site's records.
	 */
	public static function after_import( int $attachment_id, Imported_Ids $ids ): void {
		if ( ! wp_attachment_is( 'video', $attachment_id ) ) {
			return;
		}

		$poster_id = $ids->featured_image( $attachment_id );
		if ( $poster_id ) {
			set_post_thumbnail( $attachment_id, $poster_id );
		} else {
			delete_post_thumbnail( $attachment_id );
		}
	}

	/**
	 * Deletes a video's poster with it, wherever the video is deleted from. Hooked to
	 * delete_attachment.
	 *
	 * @param int $attachment_id The attachment being deleted.
	 */
	public static function delete_poster( int $attachment_id ): void {
		$poster_id = wp_attachment_is( 'video', $attachment_id ) ? self::poster_of( $attachment_id ) : 0;
		if ( $poster_id ) {
			wp_delete_attachment( $poster_id, true );
		}
	}

	/**
	 * creel's Site Health test of videos: whether ffmpeg makes their web versions, or they're
	 * cleaned without it and played as uploaded, a recommended improvement.
	 *
	 * @return array<string, mixed> The result, as Site Health takes it.
	 */
	public static function site_health(): array {
		$ffmpeg = Ffmpeg::path();

		return array(
			'test'        => self::SITE_HEALTH_TEST,
			'status'      => $ffmpeg ? 'good' : 'recommended',
			'label'       => $ffmpeg ? __( 'Video: ready (ffmpeg found)', 'creel' ) : __( 'Videos: played as uploaded (no ffmpeg)', 'creel' ),
			'badge'       => array(
				'label' => 'creel',
				'color' => 'blue',
			),
			'description' => $ffmpeg
				? '<p>' . esc_html(
					sprintf(
						/* translators: %s: where ffmpeg is on the server, such as /usr/bin/ffmpeg. */
						__( 'creel runs ffmpeg (%s) on every video uploaded to the site. It keeps only the picture and the sound, with none of the metadata saying where the video was made.', 'creel' ),
						$ffmpeg
					)
				) . '</p>'
				: '<p>' . esc_html__( 'creel removes where each video was filmed, then plays it as uploaded. Clips are bigger than the web versions creel makes with ffmpeg, and an iPhone’s HEVC clips don’t play in some browsers on Windows. creel refuses clips it can’t check, in formats browsers can’t play, or over the size limit (Settings › creel › Videos): GoPro and drone clips are often too big.', 'creel' ) . '</p>'
				. '<p>' . esc_html__( 'With ffmpeg with libx264 on the server (on Debian, the ffmpeg package, or named in wp-config.php with CREEL_FFMPEG), creel makes a smaller web version of each clip that plays in every browser.', 'creel' ) . '</p>',
			'actions'     => '',
		);
	}

	/**
	 * Has ffmpeg rewrap an uploaded video as an MP4 without its metadata, in its place.
	 *
	 * @param string $path The upload.
	 * @return string Why it's refused, or '' if it's rewrapped.
	 */
	private static function rewrap( string $path ): string {
		$mp4      = (string) tempnam( get_temp_dir(), 'creel-video' );
		$rewraps  = '' !== $mp4 && Ffmpeg::rewrap( $path, $mp4 );
		$stripped = $rewraps ? Video_File::from_file( $mp4 ) : null;
		if ( $stripped && $stripped->position_in_picture ) {
			// An AVCHD camcorder wrote where it was among its picture's SEI units, so it's rewrapped
			// again without them.
			$stripped = Ffmpeg::rewrap( $path, $mp4, true ) ? Video_File::from_file( $mp4 ) : null;
			if ( ! $stripped || $stripped->position_in_picture ) {
				wp_delete_file( $mp4 );
				return self::in_picture_refusal();
			}
		}
		if ( ! $stripped || $stripped->holds_position() ) {
			wp_delete_file( $mp4 );
			return $rewraps && $stripped
				? __( 'This video wasn’t uploaded: something in it still said where it was made after creel removed its metadata.', 'creel' )
				: __( 'This video wasn’t uploaded: creel couldn’t rewrap it as an MP4 to remove where it was made. It seems damaged, or MP4 can’t hold its picture or sound.', 'creel' );
		}
		// The MP4 takes the upload's place, so WordPress moves it as it would have the upload.
		if ( ! rename( $mp4, $path ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- A local file, mid-upload, before WordPress's filesystem is set up.
			wp_delete_file( $mp4 );
			return __( 'The server couldn’t store this upload. Try again later.', 'creel' );
		}

		return '';
	}

	/**
	 * Cleans an uploaded video in place without ffmpeg (see Video_Cleaner), and keeps what to tell
	 * the angler of it (see notices()).
	 *
	 * @param string $path The upload.
	 * @return string Why it's refused, or '' if it's cleaned.
	 */
	private static function clean( string $path ): string {
		$cleaned = Video_Cleaner::clean( $path );
		if ( '' === $cleaned->refusal ) {
			self::$notices[ wp_normalize_path( $path ) ] = array_values(
				array_filter(
					array(
						$cleaned->hevc ? __( 'Some browsers, such as Edge on Windows without a paid extension, can’t play this clip. To record clips every browser plays, set your iPhone’s Camera › Formats to Most Compatible.', 'creel' ) : '',
						$cleaned->sound_left_out ? __( 'This clip’s sound is in a form browsers can’t play, so creel left it out.', 'creel' ) : '',
					)
				)
			);
		}

		return match ( $cleaned->refusal ) {
			''                           => '',
			Video_Cleaner::NOT_MP4       => self::format_refusal(),
			Video_Cleaner::PICTURE_CODEC => __( 'This video wasn’t uploaded: browsers can’t play its picture. Export it from your phone or camera app as H.264, then upload it again.', 'creel' ),
			Video_Cleaner::IN_PICTURE    => self::in_picture_refusal(),
			default                      => __( 'This video wasn’t uploaded: creel couldn’t check every part of it, so it can’t be sure where it was filmed is gone. Saving it again from your phone or camera app may help.', 'creel' ),
		};
	}

	/**
	 * Why creel refuses a clip whose camera wrote where it was filmed into the picture itself (an
	 * AVCHD camcorder), where creel can't take it out, for the person uploading.
	 */
	private static function in_picture_refusal(): string {
		return __( 'This video wasn’t uploaded: its camera writes where it was filmed into the picture itself, which creel can’t remove.', 'creel' );
	}

	/**
	 * Whether a file's first bytes are a video's: an MP4 or QuickTime file (unless it's a HEIF or
	 * AVIF image, which are the same kind of file), WebM or Matroska, AVI, FLV, ASF (WMV), or an
	 * MPEG program or transport stream.
	 *
	 * @param string $start The file's first bytes.
	 */
	private static function looks_like_video( string $start ): bool {
		if ( Video_File::is_iso_media( $start ) ) {
			return null === Image_File::from_bytes( $start );
		}

		return str_starts_with( $start, "\x1A\x45\xDF\xA3" )
			|| ( str_starts_with( $start, 'RIFF' ) && 'AVI ' === substr( $start, 8, 4 ) )
			|| str_starts_with( $start, "FLV\x01" )
			|| str_starts_with( $start, "\x30\x26\xB2\x75\x8E\x66\xCF\x11" )
			|| str_starts_with( $start, "\x00\x00\x01\xBA" )
			|| ( 'G' === ( $start[0] ?? '' ) && 'G' === ( $start[188] ?? '' ) );
	}

	/**
	 * Whether the screen is the Media Library's (wp-admin/upload.php).
	 */
	private static function is_media_library(): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		return $screen && 'upload' === $screen->id;
	}

	/**
	 * SQL that's true of a file that's a poster creel made (poster_of()): a video's featured image,
	 * whose parent is the video.
	 *
	 * @param string $file The posts table's name or alias in the query, for the file.
	 */
	private static function is_poster( string $file ): string {
		global $wpdb;

		return "EXISTS ( SELECT 1 FROM {$wpdb->posts} AS creel_video
			INNER JOIN {$wpdb->postmeta} AS creel_featured ON creel_featured.post_id = creel_video.ID AND creel_featured.meta_key = '_thumbnail_id'
			WHERE creel_video.ID = {$file}.post_parent AND creel_video.post_type = 'attachment'
			AND creel_video.post_mime_type LIKE 'video/%' AND CAST( creel_featured.meta_value AS UNSIGNED ) = {$file}.ID )";
	}
}
