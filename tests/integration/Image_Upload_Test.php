<?php
/**
 * Tests for image uploads anywhere on the site.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Media_Pipeline;

/**
 * Every image uploaded to the site, wherever it's uploaded, has what creel needs read first and
 * then loses its metadata in every copy stored, before any copy can be reached. No file leaks
 * where it was taken.
 */
final class Image_Upload_Test extends Journal_Test_Case {

	/**
	 * Removes the files the test uploaded.
	 */
	public function tear_down(): void {
		$this->remove_added_uploads();
		parent::tear_down();
	}

	public function test_a_photo_uploaded_to_the_media_library_is_stored_without_its_metadata(): void {
		$this->sign_in_as( 'editor' );

		$response = $this->upload( $this->phone_photo()->bytes(), 'catch.jpg' );

		$this->assertSame( 201, $response->get_status(), 'The photo should upload.' );
		$files = $this->stored_files( $response->get_data()['id'] );
		$this->assertGreaterThan( 1, count( $files ), 'WordPress should make smaller sizes too.' );
		foreach ( $files as $file ) {
			$this->assert_no_metadata( $file );
		}
	}

	public function test_creel_keeps_when_and_where_the_photo_was_taken_and_which_image_it_is(): void {
		$this->sign_in_as( 'editor' );
		$photo = $this->phone_photo()->bytes();

		$attachment_id = $this->upload( $photo, 'catch.jpg' )->get_data()['id'];

		$facts = Media_Pipeline::facts( $attachment_id );
		$this->assertNotNull( $facts );
		$this->assertSame( '2026-06-14 06:32:10.47', $facts->capture_moment );
		$this->assertSame( '-05:00', $facts->utc_offset );
		$this->assertEqualsWithDelta( 12.3456, $facts->position?->latitude, 0.0000001 );
		$this->assertEqualsWithDelta( -45.6789, $facts->position?->longitude, 0.0000001 );
		$this->assertSame( 'C0FFEE00C0FFEE00C0FFEE00C0FFEE00', $facts->image_id );
		$this->assertSame( hash( 'sha256', $photo ), $facts->content_hash, 'The hash should be of the file as uploaded.' );
	}

	public function test_what_creel_keeps_is_not_public(): void {
		$this->sign_in_as( 'editor' );

		$attachment_id = $this->upload( $this->phone_photo()->bytes(), 'catch.jpg' )->get_data()['id'];

		$this->assertNotNull( Media_Pipeline::facts( $attachment_id ) );
		$media = rest_do_request( new WP_REST_Request( 'GET', "/wp/v2/media/{$attachment_id}" ) );
		$this->assertStringNotContainsString( '12.3456', (string) wp_json_encode( $media->get_data() ), 'The media route should not show where it was taken.' );
		foreach ( array_keys( get_post_meta( $attachment_id ) ) as $meta_key ) {
			if ( str_starts_with( $meta_key, '_creel_' ) ) {
				$this->assertTrue( is_protected_meta( $meta_key, 'post' ), "{$meta_key} should be hidden from the Custom Fields box." );
			}
		}
	}

	public function test_a_png_is_stored_without_its_metadata_and_creel_keeps_what_it_said(): void {
		$this->sign_in_as( 'editor' );
		$png = Sample_Image::png( 400, 200 )
			->taken( '2026:06:14 06:32:10', '47', '-05:00' )
			->at( 12.3456, -45.6789 )
			->with_comment( 'Made-up comment' )
			->with_xmp( 'Made-up XMP' )
			->bytes();

		$attachment_id = $this->upload( $png, 'screenshot.png' )->get_data()['id'];

		foreach ( $this->stored_files( $attachment_id ) as $file ) {
			$this->assert_no_metadata( $file );
			$this->assertStringNotContainsString( 'eXIf', (string) file_get_contents( $file ), basename( $file ) . ' should hold no EXIF.' );
		}
		$facts = Media_Pipeline::facts( $attachment_id );
		$this->assertSame( '2026-06-14 06:32:10.47', $facts?->capture_moment );
		$this->assertEqualsWithDelta( -45.6789, $facts?->position?->longitude, 0.0000001 );
	}

	public function test_the_photo_is_already_stripped_the_moment_it_reaches_the_uploads_folder(): void {
		$this->sign_in_as( 'editor' );
		// The first moment the file is in the uploads folder: WordPress has just moved it there.
		$first_seen = array();
		add_filter(
			'wp_handle_upload',
			static function ( array $upload ) use ( &$first_seen ): array {
				$first_seen[] = (string) file_get_contents( $upload['file'] );
				return $upload;
			},
			PHP_INT_MIN
		);

		$this->upload( $this->phone_photo()->bytes(), 'catch.jpg' );

		$this->assertCount( 1, $first_seen );
		$exif = @exif_read_data( 'data://image/jpeg;base64,' . base64_encode( $first_seen[0] ), null, true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- It warns about files without EXIF; the data: address carries the bytes.
		$this->assertArrayNotHasKey( 'GPS', (array) $exif );
		$this->assertStringNotContainsString( 'Made-up', $first_seen[0] );
	}

	public function test_wordpress_records_no_camera_time_or_caption_from_the_photo(): void {
		$this->sign_in_as( 'editor' );

		$photo = $this->upload( $this->phone_photo()->bytes(), 'catch.jpg' )->get_data();

		$image_meta = $photo['media_details']['image_meta'];
		$this->assertSame( '', $image_meta['camera'] );
		$this->assertSame( '0', $image_meta['created_timestamp'] );
		$this->assertSame( '', $image_meta['caption'] );
		$this->assertStringNotContainsString( 'Made-up', (string) wp_json_encode( $photo ), 'Nothing from the photo should reach its record or the media route.' );
		$this->assertStringNotContainsString( 'Made-up', get_post_field( 'post_excerpt', $photo['id'] ) . get_post_field( 'post_content', $photo['id'] ) );
	}

	/**
	 * Images creel can't strip yet, by the name it gives their kind in its message.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function images_creel_cannot_strip(): array {
		return array(
			'an iPhone HEIC' => array( "\0\0\0\x18ftypheic\0\0\0\0mif1heic", 'photo.heic', 'HEIC' ),
			'an AVIF'        => array( "\0\0\0\x1Cftypavif\0\0\0\0avifmif1miaf", 'photo.avif', 'AVIF' ),
			'a TIFF'         => array( "II*\0\x08\0\0\0", 'photo.tif', 'TIFF' ),
		);
	}

	/**
	 * Each image creel can't strip, sent through the media route.
	 *
	 * @dataProvider images_creel_cannot_strip
	 *
	 * @param string $start How the file starts.
	 * @param string $name  Its name.
	 * @param string $kind  The kind creel names.
	 */
	public function test_an_image_creel_cannot_strip_is_refused_saying_why( string $start, string $name, string $kind ): void {
		$this->sign_in_as( 'editor' );

		$response = $this->upload( $start . str_repeat( "\0", 256 ), $name );

		$this->assertTrue( $response->is_error() );
		$this->assertStringContainsString( $kind, $response->as_error()->get_error_message() );
		$this->assertStringContainsString( 'JPEG', $response->as_error()->get_error_message(), 'It should say what to upload instead.' );
		$this->assertSame( array(), get_posts( array( 'post_type' => 'attachment' ) ), 'No attachment should be added.' );
		$this->assertSame( array(), $this->files_in_uploads(), 'Nothing should reach the uploads folder.' );
	}

	public function test_the_media_librarys_uploader_refuses_an_image_creel_cannot_strip(): void {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		$this->sign_in_as( 'editor' );
		$tmp_name = wp_tempnam( 'photo.heic' );
		file_put_contents( $tmp_name, "\0\0\0\x18ftypheic\0\0\0\0mif1heic" . str_repeat( "\0", 256 ) );
		$_FILES['async-upload'] = array(
			'name'     => 'photo.heic',
			'type'     => 'image/heic',
			'tmp_name' => $tmp_name,
			'error'    => 0,
			'size'     => filesize( $tmp_name ),
		);

		try {
			$result = media_handle_upload( 'async-upload', 0 );
		} finally {
			$_FILES = array();
			wp_delete_file( $tmp_name );
		}

		$this->assertWPError( $result );
		$this->assertStringContainsString( 'HEIC', $result->get_error_message() );
	}

	public function test_an_image_creel_cannot_strip_is_not_stored_by_another_plugins_own_upload(): void {
		// A plugin handling uploads under its own name, which runs none of WordPress's upload
		// checks creel refuses images in.
		$tmp_name = wp_tempnam( 'photo.heic' );
		file_put_contents( $tmp_name, "\0\0\0\x18ftypheic\0\0\0\0mif1heic" . str_repeat( "\0", 256 ) );
		$file = array(
			'name'     => 'photo.heic',
			'type'     => 'image/heic',
			'tmp_name' => $tmp_name,
			'error'    => 0,
			'size'     => filesize( $tmp_name ),
		);

		// WordPress warns as it cleans up the file creel deleted.
		$upload = @wp_handle_upload( // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			$file,
			array(
				'action'      => 'made_up_plugin_upload',
				'test_form'   => false,
				'test_upload' => false,
			)
		);

		$this->assertArrayHasKey( 'error', $upload );
		$this->assertSame( array(), $this->files_in_uploads(), 'Nothing should reach the uploads folder.' );
	}

	public function test_a_damaged_photo_is_refused(): void {
		$this->sign_in_as( 'editor' );

		$response = $this->upload( substr( $this->phone_photo()->bytes(), 0, 120 ), 'damaged.jpg' );

		$this->assertTrue( $response->is_error() );
		$this->assertStringContainsString( 'damaged', $response->as_error()->get_error_message() );
		$this->assertSame( array(), $this->files_in_uploads(), 'Nothing should reach the uploads folder.' );
	}

	public function test_a_photo_with_metadata_sent_as_bits_is_refused_as_creel_cannot_strip_it_there(): void {
		// Programs posting through XML-RPC hand WordPress the file's bytes, which it writes straight
		// into the uploads folder.
		$upload = wp_upload_bits( 'catch.jpg', null, $this->phone_photo()->bytes() );

		$this->assertStringContainsString( 'Media Library', (string) $upload['error'], 'It should say where to upload it instead.' );
		$this->assertSame( array(), $this->files_in_uploads(), 'Nothing should reach the uploads folder.' );
	}

	public function test_an_image_without_metadata_sent_as_bits_is_stored(): void {
		$upload = wp_upload_bits( 'plain.png', null, Sample_Image::png()->bytes() );

		$this->assertFalse( $upload['error'] );
		$this->assertFileExists( $upload['file'] );
	}

	public function test_an_image_on_the_site_before_creel_is_left_alone(): void {
		global $wpdb;
		$photo = $this->phone_photo()->bytes();
		$file  = $this->phone_photo()->save_in( wp_upload_dir()['path'], 'before-creel.jpg' );
		// The attachment as WordPress stored it before creel was installed, written without its hooks.
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->posts,
			array(
				'post_type'             => 'attachment',
				'post_mime_type'        => 'image/jpeg',
				'post_status'           => 'inherit',
				'post_title'            => 'Before creel',
				'post_date'             => '2025-05-01 12:00:00',
				'post_date_gmt'         => '2025-05-01 12:00:00',
				'post_modified'         => '2025-05-01 12:00:00',
				'post_modified_gmt'     => '2025-05-01 12:00:00',
				'post_content'          => '',
				'post_excerpt'          => '',
				'post_content_filtered' => '',
				'to_ping'               => '',
				'pinged'                => '',
				'guid'                  => wp_upload_dir()['url'] . '/before-creel.jpg',
			)
		);
		$attachment_id = (int) $wpdb->insert_id;
		update_attached_file( $attachment_id, $file );

		// What the site may do with it later: remake its sizes and rename it.
		wp_update_attachment_metadata( $attachment_id, wp_generate_attachment_metadata( $attachment_id, $file ) );
		wp_update_post(
			array(
				'ID'         => $attachment_id,
				'post_title' => 'Renamed',
			)
		);

		$this->assertSame( $photo, file_get_contents( $file ), 'The file should be untouched.' );
		$this->assertNull( Media_Pipeline::facts( $attachment_id ) );
		wp_delete_attachment( $attachment_id, true );
	}

	/**
	 * WordPress's image editors, and whether WordPress scales the photo down (a big photo) or
	 * only turns it.
	 *
	 * @return array<string, array{0: string, 1: int}>
	 */
	public static function editors_and_sizes(): array {
		return array(
			'Imagick, turned'                => array( 'WP_Image_Editor_Imagick', 0 ),
			'Imagick, scaled as a big photo' => array( 'WP_Image_Editor_Imagick', 300 ),
			'GD, turned'                     => array( 'WP_Image_Editor_GD', 0 ),
			'GD, scaled as a big photo'      => array( 'WP_Image_Editor_GD', 300 ),
		);
	}

	/**
	 * A phone photo stored sideways, with a rotation tag, as the owner's phone takes it upright.
	 *
	 * @dataProvider editors_and_sizes
	 *
	 * @param string $editor    The image editor WordPress uses.
	 * @param int    $big_above The size above which WordPress scales a photo down, or 0 for its default.
	 */
	public function test_every_copy_of_a_sideways_photo_is_stripped_and_shows_upright( string $editor, int $big_above ): void {
		$this->use_image_editor( $editor );
		if ( $big_above ) {
			add_filter( 'big_image_size_threshold', static fn(): int => $big_above );
		}
		$this->sign_in_as( 'editor' );

		$attachment_id = $this->upload( $this->phone_photo( 400, 200 )->turned( 6 )->bytes(), 'upright.jpg' )->get_data()['id'];

		$files = $this->stored_files( $attachment_id );
		$this->assertGreaterThanOrEqual( 4, count( $files ), 'WordPress should keep the original and make a scaled or turned copy and two sizes.' );
		foreach ( $files as $file ) {
			$this->assert_no_metadata( $file );
			$this->assert_shows_upright( $file );
		}
	}

	/**
	 * Makes WordPress use one image editor, or skips the test where it isn't installed.
	 *
	 * @param string $editor The editor's class.
	 */
	private function use_image_editor( string $editor ): void {
		add_filter( 'wp_image_editors', static fn(): array => array( $editor ) );
		if ( ! _wp_image_editor_choose() ) {
			$this->markTestSkipped( "{$editor} isn't available here (CI runs it on Debian)." );
		}
	}

	/**
	 * Checks that a stored copy of the sideways sample shows upright, red above blue, once a
	 * browser applies its rotation tag.
	 *
	 * @param string $file The file's path.
	 */
	private function assert_shows_upright( string $file ): void {
		$name        = basename( $file );
		$exif        = @exif_read_data( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- It warns about files without EXIF.
		$orientation = (int) ( is_array( $exif ) ? ( $exif['Orientation'] ?? 1 ) : 1 );
		$picture     = imagecreatefromstring( (string) file_get_contents( $file ) );
		$width       = imagesx( $picture );
		$height      = imagesy( $picture );

		// Either turned already (upright pixels, no rotation), or kept as stored with its rotation tag.
		if ( 1 === $orientation ) {
			$this->assertLessThanOrEqual( $height, $width, "{$name} should be portrait or square." );
			$top    = imagecolorat( $picture, intdiv( $width, 2 ), intdiv( $height, 4 ) );
			$bottom = imagecolorat( $picture, intdiv( $width, 2 ), intdiv( 3 * $height, 4 ) );
		} else {
			$this->assertSame( 6, $orientation, "{$name} should be turned by its tag, as taken." );
			$this->assertGreaterThanOrEqual( $height, $width, "{$name} should be stored sideways or square." );
			// Turning 90° clockwise puts the stored left side on top.
			$top    = imagecolorat( $picture, intdiv( $width, 4 ), intdiv( $height, 2 ) );
			$bottom = imagecolorat( $picture, intdiv( 3 * $width, 4 ), intdiv( $height, 2 ) );
		}
		$this->assertGreaterThan( 150, ( $top >> 16 ) & 0xFF, "{$name} should show red on top." );
		$this->assertGreaterThan( 150, $bottom & 0xFF, "{$name} should show blue at the bottom." );
	}

	/**
	 * A photo as a phone writes it: when, where and which image, the camera, XMP, an IPTC
	 * caption, a comment, and a trailer after the picture. The position is made up, out at sea.
	 *
	 * @param int $width  Width as stored.
	 * @param int $height Height as stored.
	 */
	private function phone_photo( int $width = 400, int $height = 200 ): Sample_Image {
		return Sample_Image::jpeg( $width, $height )
			->taken( '2026:06:14 06:32:10', '47', '-05:00' )
			->at( 12.3456, -45.6789 )
			->with_image_id( 'C0FFEE00C0FFEE00C0FFEE00C0FFEE00' )
			->by_camera( 'Made-up Camera Co' )
			->with_xmp( '<x:xmpmeta xmlns:x="adobe:ns:meta/">Made-up XMP</x:xmpmeta>' )
			->with_iptc_caption( 'Made-up caption' )
			->with_comment( 'Made-up comment' )
			->with_trailer( 'Made-up trailer' );
	}

	/**
	 * Uploads a file to the Media Library through WordPress's media route as the signed-in user,
	 * as the block editor and other programs do.
	 *
	 * @param string $bytes The file.
	 * @param string $name  Its name.
	 */
	private function upload( string $bytes, string $name ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', '/wp/v2/media' );
		$request->set_header( 'Content-Type', wp_check_filetype( $name )['type'] ? wp_check_filetype( $name )['type'] : 'application/octet-stream' );
		$request->set_header( 'Content-Disposition', 'attachment; filename="' . $name . '"' );
		$request->set_body( $bytes );

		return rest_do_request( $request );
	}

	/**
	 * Every file in the uploads folder.
	 *
	 * @return string[] The files' paths.
	 */
	private function files_in_uploads(): array {
		$basedir = wp_upload_dir()['basedir'];
		if ( ! is_dir( $basedir ) ) {
			return array();
		}
		$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $basedir, FilesystemIterator::SKIP_DOTS ) );

		return array_values( array_map( static fn( SplFileInfo $file ): string => $file->getPathname(), iterator_to_array( $files ) ) );
	}

	/**
	 * Every file WordPress stores for an attachment: the file shown, the original it was made
	 * from (when WordPress made a scaled or turned copy), and each smaller size.
	 *
	 * @param int $attachment_id The attachment.
	 * @return string[] The files' paths.
	 */
	private function stored_files( int $attachment_id ): array {
		$file     = get_attached_file( $attachment_id );
		$metadata = wp_get_attachment_metadata( $attachment_id );
		$files    = array( $file );
		if ( ! empty( $metadata['original_image'] ) ) {
			$files[] = dirname( $file ) . '/' . $metadata['original_image'];
		}
		foreach ( $metadata['sizes'] ?? array() as $size ) {
			$files[] = dirname( $file ) . '/' . $size['file'];
		}
		foreach ( $files as $stored ) {
			$this->assertFileExists( $stored );
		}

		return array_values( array_unique( $files ) );
	}

	/**
	 * Checks that a stored file holds none of the sample's metadata: no EXIF besides its
	 * rotation, and none of the made-up camera, image ID, XMP, caption, comment or trailer.
	 *
	 * @param string $file The file's path.
	 */
	private function assert_no_metadata( string $file ): void {
		$name = basename( $file );
		$exif = @exif_read_data( $file, null, true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- It warns about files without EXIF.
		if ( is_array( $exif ) ) {
			$this->assertArrayNotHasKey( 'GPS', $exif, "{$name} should hold no position." );
			$this->assertArrayNotHasKey( 'EXIF', $exif, "{$name} should hold no time or camera details." );
			$this->assertSame( array(), array_diff( array_keys( $exif['IFD0'] ?? array() ), array( 'Orientation' ) ), "{$name} should hold no EXIF besides its rotation." );
		}

		$bytes = (string) file_get_contents( $file );
		foreach ( array( 'Made-up', 'C0FFEE00' ) as $left_out ) {
			$this->assertStringNotContainsString( $left_out, $bytes, "{$name} should hold none of the sample's metadata." );
		}
	}
}
