<?php
/**
 * Media_Pipeline class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * What happens to every image and video uploaded to the site, wherever it's uploaded: the Media Library,
 * the block editor, creel's own screens, or a program sending files.
 *
 * Before WordPress moves an uploaded file into the uploads folder, creel reads what it needs from
 * it (when and where it was taken, the camera's ID for it and a hash), then strips its metadata.
 * Every copy WordPress makes later (a scaled or turned copy, the smaller sizes) is made from the
 * stripped file, so no stored copy holds where it was taken, even for a moment. Images creel
 * can't strip are refused.
 *
 * A HEIC photo is converted to a JPEG before WordPress looks at it, where the server can (see
 * Heic_Converter), and creel's facts are read from the HEIC. WordPress then sees only the JPEG,
 * so it never keeps the HEIC as an original. Elsewhere HEIC photos are refused.
 *
 * A video is rewrapped as an MP4 without its metadata the same way, before WordPress looks at it,
 * or cleaned in place where creel has no ffmpeg (see Videos). Each one creel stores gets a poster.
 *
 * Images already on the site before creel was installed are left alone. So, for now, are files
 * the WordPress Importer downloads into the uploads folder itself (see #77).
 */
final class Media_Pipeline {

	/**
	 * Where each fact read from a file is stored: attachment meta, hidden from WordPress's Custom
	 * Fields box.
	 */
	private const META_KEYS = array(
		'content_hash'   => '_creel_content_hash',
		'capture_moment' => '_creel_capture_moment',
		'utc_offset'     => '_creel_utc_offset',
		'latitude'       => '_creel_latitude',
		'longitude'      => '_creel_longitude',
		'image_id'       => '_creel_image_id',
	);

	/**
	 * Facts read from the files stripped during this request, by the path WordPress moved them
	 * to, until their attachments are added.
	 *
	 * @var array<string, File_Facts>
	 */
	private static array $received = array();

	/**
	 * Facts read from the HEIC photos converted and the videos rewrapped during this request, by
	 * the path of the JPEG or MP4 that replaced each, until they're moved.
	 *
	 * @var array<string, File_Facts>
	 */
	private static array $rewritten = array();

	/**
	 * creel's Site Health test of HEIC photos.
	 */
	public const HEIC_SITE_HEALTH_TEST = 'creel_heic_photos';

	/**
	 * Registers creel's facts on files. Hooked to init.
	 */
	public static function register(): void {
		// The facts are registered so WordPress knows them (ADR 0001), and kept out of REST: they
		// hold where a photo was taken. Only this class writes them.
		foreach ( self::META_KEYS as $meta_key ) {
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
	 * Why creel refuses HEIC photos where it doesn't convert them, for the person uploading.
	 */
	public static function heic_refusal(): string {
		return __( 'This photo wasn’t uploaded: creel converts HEIC photos to JPEG to remove where they were taken, and this server can’t. Save it as a JPEG and upload that instead.', 'creel' );
	}

	/**
	 * Refuses an upload creel couldn't strip: a kind of image it can't strip yet, or a damaged
	 * one. Hooked to wp_handle_upload_prefilter and wp_handle_sideload_prefilter, which run before
	 * WordPress checks the file, so the person uploading is told why.
	 *
	 * A HEIC photo is converted to a JPEG here, where creel converts them, so WordPress checks,
	 * names and stores the JPEG.
	 *
	 * @param array<string, mixed> $file The upload, as in $_FILES.
	 * @return array<string, mixed> The upload, with an error if it's refused.
	 */
	public static function check_upload( array $file ): array {
		if ( ! empty( $file['error'] ) ) {
			return $file;
		}

		$path  = (string) ( $file['tmp_name'] ?? '' );
		$image = self::image_in( $path );
		if ( null !== $image && 'heif' === $image->format() && Heic_Converter::available() ) {
			return self::convert_heic( $file );
		}
		if ( null === $image && self::is_video( $file ) ) {
			list( $file, $facts ) = Videos::prepare_upload( $file );
			if ( $facts ) {
				self::$rewritten[ wp_normalize_path( $path ) ] = $facts;
			}
			return $file;
		}

		$refusal = self::refusal( $image );
		if ( '' !== $refusal ) {
			$file['error'] = $refusal;
		}

		return $file;
	}

	/**
	 * Strips an uploaded image just before WordPress moves it into the uploads folder. Hooked to
	 * pre_move_uploaded_file, which every upload passes through.
	 *
	 * An image creel can't strip has been refused already, unless it came through an upload path
	 * of another plugin's own. Then it's deleted here, so WordPress can't move it and refuses it.
	 *
	 * @param mixed                $move     Null, unless something else is moving the file.
	 * @param array<string, mixed> $file     The upload, as in $_FILES.
	 * @param string               $new_file Where WordPress is moving it.
	 * @return mixed $move, unchanged.
	 */
	public static function strip_upload( mixed $move, array $file, string $new_file ): mixed {
		$path  = (string) ( $file['tmp_name'] ?? '' );
		$key   = wp_normalize_path( $path );
		$image = self::image_in( $path );
		if ( null === $image ) {
			if ( isset( self::$rewritten[ $key ] ) ) {
				// A rewrapped video's facts were read before it became an MP4, which holds none.
				self::$received[ wp_normalize_path( $new_file ) ] = self::$rewritten[ $key ];
				unset( self::$rewritten[ $key ] );
			} elseif ( self::is_video( $file ) ) {
				// A video that skipped the prefilters can't be rewrapped under the name it has now.
				wp_delete_file( $path );
			}
			return $move;
		}

		// A converted HEIC's facts were read before it became a JPEG, which holds none.
		try {
			$facts    = self::$rewritten[ $key ] ?? $image->facts();
			$stripped = $image->stripped();
		} catch ( Unreadable_Image $unreadable ) {
			wp_delete_file( $path );
			return $move;
		} finally {
			unset( self::$rewritten[ $key ] );
		}

		if ( ! self::write( $path, $stripped ) ) {
			wp_delete_file( $path );
			return $move;
		}
		self::$received[ wp_normalize_path( $new_file ) ] = $facts;

		return $move;
	}

	/**
	 * Refuses an image handed to WordPress as bytes, which it writes straight into the uploads
	 * folder (XML-RPC does this), unless it has nothing to strip. Hooked to wp_upload_bits.
	 *
	 * @param mixed $upload_bits The file's name, bytes and date, or an error already found.
	 * @return mixed The same, or the reason creel refuses it.
	 */
	public static function check_bits( mixed $upload_bits ): mixed {
		if ( ! is_array( $upload_bits ) || ! is_string( $upload_bits['bits'] ?? null ) ) {
			return $upload_bits;
		}

		$image = Image_File::from_bytes( $upload_bits['bits'] );
		if ( null === $image && Videos::is_video( (string) ( $upload_bits['name'] ?? '' ), substr( $upload_bits['bits'], 0, Image_File::FORMAT_BYTES ) ) ) {
			return Videos::bits_refusal();
		}
		// WordPress writes bytes under the name it was given, so a HEIC can't become a JPEG here.
		$converts_here = null !== $image && 'heif' === $image->format() && Heic_Converter::available();
		$refusal       = $converts_here ? '' : self::refusal( $image );
		if ( '' !== $refusal ) {
			return $refusal;
		}
		if ( null !== $image && ( $converts_here || $image->stripped() !== $upload_bits['bits'] ) ) {
			return __( 'This image wasn’t uploaded: creel removes where a photo was taken before storing it, and can’t for images sent this way. Upload it in the Media Library instead.', 'creel' );
		}

		return $upload_bits;
	}

	/**
	 * Saves what creel read from a new attachment's file, if it received the file in this
	 * request. Hooked to add_attachment.
	 *
	 * @param int $attachment_id The attachment.
	 */
	public static function record_facts( int $attachment_id ): void {
		$key = wp_normalize_path( (string) get_attached_file( $attachment_id, true ) );
		if ( ! isset( self::$received[ $key ] ) ) {
			return;
		}

		$facts = self::$received[ $key ];
		unset( self::$received[ $key ] );
		$values = array(
			'content_hash'   => $facts->content_hash,
			'capture_moment' => $facts->capture_moment,
			'utc_offset'     => $facts->utc_offset,
			'latitude'       => $facts->position ? self::decimal( $facts->position->latitude ) : '',
			'longitude'      => $facts->position ? self::decimal( $facts->position->longitude ) : '',
			'image_id'       => $facts->image_id,
		);
		// What the file didn't say isn't stored.
		foreach ( array_filter( $values, 'strlen' ) as $fact => $value ) {
			update_post_meta( $attachment_id, self::META_KEYS[ $fact ], $value );
		}

		if ( wp_attachment_is( 'video', $attachment_id ) ) {
			Videos::after_storing( $attachment_id );
		}
	}

	/**
	 * What creel read from an attachment's file before stripping it.
	 *
	 * @param int $attachment_id The attachment.
	 * @return File_Facts|null The facts, or null if creel didn't receive the file (it was on the
	 *                         site before creel, or isn't an image or a video).
	 */
	public static function facts( int $attachment_id ): ?File_Facts {
		$stored = array_map( static fn( string $meta_key ): string => (string) get_post_meta( $attachment_id, $meta_key, true ), self::META_KEYS );
		if ( '' === $stored['content_hash'] ) {
			return null;
		}

		return new File_Facts(
			$stored['content_hash'],
			$stored['capture_moment'],
			$stored['utc_offset'],
			'' === $stored['latitude'] || '' === $stored['longitude'] ? null : new Position( (float) $stored['latitude'], (float) $stored['longitude'] ),
			$stored['image_id']
		);
	}

	/**
	 * The files creel already has that are the same photo or video as another: of the same kind,
	 * taken at the same moment (to the hundredth of a second), with the same camera ID, or with
	 * identical contents. A file that says none of these matches nothing. A photo's whole second
	 * alone doesn't count: a phone gives every still grabbed from a clip the clip's second, with no
	 * sub-seconds. A clip's does, as many phones time clips to the second, and telling clips apart
	 * by their contents would mean sending each whole again.
	 *
	 * @param string $kind           image or video: a photo and a clip started in the same moment
	 *                               are two files.
	 * @param string $capture_moment When it was taken, as File_Facts holds it, or '' if not known.
	 * @param string $image_id       The camera's ID for it, or ''.
	 * @param string $content_hash   The hash of its contents, as File_Facts holds it, or ''.
	 * @return int[] The files' attachment IDs, oldest first.
	 */
	public static function copies( string $kind, string $capture_moment, string $image_id, string $content_hash ): array {
		$matches            = array( 'relation' => 'OR' );
		$whole_second_photo = 'image' === $kind && str_ends_with( $capture_moment, '.00' );
		$facts              = array(
			'capture_moment' => $whole_second_photo ? '' : $capture_moment,
			'image_id'       => $image_id,
			'content_hash'   => $content_hash,
		);
		foreach ( array_filter( $facts, 'strlen' ) as $fact => $value ) {
			$matches[] = array(
				'key'   => self::META_KEYS[ $fact ],
				'value' => $value,
			);
		}
		if ( count( $matches ) < 2 ) {
			return array();
		}

		return get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'post_mime_type' => $kind,
				'posts_per_page' => -1,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'fields'         => 'ids',
				'no_found_rows'  => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Run once per file uploaded or checked.
				'meta_query'     => $matches,
			)
		);
	}

	/**
	 * Adds creel's media tests to Tools › Site Health. Hooked to site_status_tests.
	 *
	 * @param array<string, mixed> $tests Site Health's tests.
	 * @return array<string, mixed>
	 */
	public static function add_site_health_tests( array $tests ): array {
		$tests['direct'][ self::HEIC_SITE_HEALTH_TEST ] = array(
			'label' => __( 'HEIC photos', 'creel' ),
			'test'  => array( self::class, 'heic_site_health' ),
		);
		$tests['direct'][ Videos::SITE_HEALTH_TEST ]    = array(
			'label' => __( 'Videos', 'creel' ),
			'test'  => array( Videos::class, 'site_health' ),
		);

		return $tests;
	}

	/**
	 * creel's Site Health test of HEIC photos: whether creel converts them or refuses them.
	 *
	 * @return array<string, mixed> The result, as Site Health takes it.
	 */
	public static function heic_site_health(): array {
		$ready = Heic_Converter::available();

		return array(
			'test'        => self::HEIC_SITE_HEALTH_TEST,
			'status'      => $ready ? 'good' : 'recommended',
			'label'       => $ready ? __( 'HEIC photos: ready', 'creel' ) : __( 'HEIC photos: off', 'creel' ),
			'badge'       => array(
				'label' => 'creel',
				'color' => 'blue',
			),
			'description' => '<p>' . ( $ready
				? esc_html__( 'creel converts HEIC photos, as iPhones take them, to JPEG as they’re uploaded. It keeps only the JPEG, which holds nothing of where the photo was taken.', 'creel' )
				: esc_html__( 'creel refuses HEIC photos, as iPhones take them, on this site: save them as JPEGs before uploading. It converts them to JPEG by itself where PHP’s Imagick extension reads HEIC.', 'creel' )
			) . '</p>',
			'actions'     => '',
		);
	}

	/**
	 * Why creel refuses an image, if it does.
	 *
	 * @param Image_File|null $image The image, or null for a file that isn't one.
	 * @return string The reason, for the person uploading, or '' if the file can be stored.
	 */
	private static function refusal( ?Image_File $image ): string {
		if ( null === $image ) {
			return '';
		}

		if ( 'heif' === $image->format() && ! Heic_Converter::available() ) {
			return self::heic_refusal();
		}
		if ( ! $image->can_strip() ) {
			return sprintf(
				/* translators: %s: a kind of image file, such as HEIC or TIFF. */
				__( 'This image wasn’t uploaded: creel can’t yet remove where a photo was taken from %s files. Save it as a JPEG and upload that instead.', 'creel' ),
				$image->format_name()
			);
		}

		try {
			$image->stripped();
		} catch ( Unreadable_Image $unreadable ) {
			return self::damaged_refusal();
		}

		return '';
	}

	/**
	 * Why creel refuses a damaged image, for the person uploading.
	 */
	private static function damaged_refusal(): string {
		return __( 'This image wasn’t uploaded: it seems damaged, so creel couldn’t remove where it was taken.', 'creel' );
	}

	/**
	 * Converts an uploaded HEIC photo to a stripped JPEG in its place, and names it as a JPEG,
	 * having read creel's facts from the HEIC.
	 *
	 * @param array<string, mixed> $file The upload, as in $_FILES.
	 * @return array<string, mixed> The upload, now a JPEG, or with an error if it's refused.
	 */
	private static function convert_heic( array $file ): array {
		$path = (string) $file['tmp_name'];
		$heic = self::read( $path );
		try {
			$converted = Heic_Converter::convert( $heic );
			$facts     = File_Facts::read( $heic, $converted['exif'] );
			$jpeg      = Image_File::from_bytes( $converted['jpeg'] )?->stripped();
		} catch ( Unreadable_Image $unreadable ) {
			$jpeg = null;
		}

		// Imagick fails alike on a damaged HEIC and on one its libheif can't decode.
		if ( null === $jpeg || ! self::write( $path, $jpeg ) ) {
			$file['error'] = __( 'This photo wasn’t uploaded: creel couldn’t convert it from HEIC to JPEG. It seems damaged, or this server can’t read it.', 'creel' );
			return $file;
		}
		self::$rewritten[ wp_normalize_path( $path ) ] = $facts;

		$file['name'] = preg_replace( '/\.[^.]*$/', '', (string) ( $file['name'] ?? 'photo' ) ) . '.jpg';
		$file['type'] = 'image/jpeg';
		$file['size'] = strlen( $jpeg );

		return $file;
	}

	/**
	 * Whether an upload is a video (see Videos::is_video()), by its name and first bytes.
	 *
	 * @param array<string, mixed> $file The upload, as in $_FILES.
	 */
	private static function is_video( array $file ): bool {
		$path = (string) ( $file['tmp_name'] ?? '' );

		return '' !== $path && is_readable( $path ) && Videos::is_video( (string) ( $file['name'] ?? '' ), self::read( $path, Image_File::FORMAT_BYTES ) );
	}

	/**
	 * The image in a file on the server, if it's one creel strips or refuses. Only the file's
	 * first bytes are read to tell, so a big video isn't read into memory; the rest is read only
	 * for an image creel strips.
	 *
	 * @param string $path The file, such as an upload waiting in PHP's temporary folder.
	 * @return Image_File|null The image, or null if the file isn't one. An image creel can't strip
	 *                         holds only the file's first bytes: enough to say what it is.
	 */
	private static function image_in( string $path ): ?Image_File {
		if ( '' === $path || ! is_readable( $path ) ) {
			return null;
		}

		$image = Image_File::from_bytes( self::read( $path, Image_File::FORMAT_BYTES ) );
		if ( null === $image || ! $image->can_strip() ) {
			return $image;
		}

		return Image_File::from_bytes( self::read( $path ) );
	}

	/**
	 * A coordinate as text, to 7 decimals (about a centimetre) without trailing zeros, whatever
	 * the locale.
	 *
	 * @param float $degrees The coordinate.
	 */
	private static function decimal( float $degrees ): string {
		return rtrim( rtrim( sprintf( '%.7F', $degrees ), '0' ), '.' );
	}

	/**
	 * Reads a file on the server, or its start.
	 *
	 * @param string   $path   The file.
	 * @param int|null $length How many bytes to read from its start, or null for all of it.
	 */
	private static function read( string $path, ?int $length = null ): string {
		return (string) file_get_contents( $path, false, null, 0, $length ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file, mid-upload, before WordPress's filesystem is set up.
	}

	/**
	 * Replaces a file's contents on the server.
	 *
	 * @param string $path  The file.
	 * @param string $bytes What it should hold.
	 * @return bool Whether all of it was written.
	 */
	private static function write( string $path, string $bytes ): bool {
		return strlen( $bytes ) === file_put_contents( $path, $bytes ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A local file, mid-upload, before WordPress's filesystem is set up.
	}
}
