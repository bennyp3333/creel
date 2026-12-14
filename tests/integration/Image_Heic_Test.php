<?php
/**
 * Tests for HEIC photos.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Heic_Converter;
use Creel\Media_Pipeline;

/**
 * HEIC photos, mostly iPhone files back-filled from a PC, are converted to stripped JPEGs on a
 * server whose Imagick reads HEIC, and refused with a message elsewhere. Only the JPEG is kept,
 * so no stored file holds where the photo was taken.
 *
 * The conversions run where Imagick reads HEIC: in CI, on Debian 12 (ImageMagick 6) and Debian 13
 * (ImageMagick 7), whose runs fail rather than skip without it.
 */
final class Image_Heic_Test extends Journal_Test_Case {

	public function test_an_iphone_heic_is_stored_as_a_jpeg_holding_none_of_its_metadata(): void {
		$this->needs_heic_photos();
		$this->sign_in_as( 'editor' );

		$response = $this->upload_to_media_library( $this->iphone_photo()->bytes(), 'IMG_0001.HEIC' );

		$this->assertSame( 201, $response->get_status(), 'The photo should upload. ' . $this->refusal( $response ) );
		$attachment_id = $response->get_data()['id'];
		$this->assertSame( 'image/jpeg', get_post_mime_type( $attachment_id ) );
		$this->assertSame( 'IMG_0001.jpg', basename( get_attached_file( $attachment_id ) ) );
		$this->assertSame( array( 1512, 850 ), array_slice( (array) getimagesize( get_attached_file( $attachment_id ) ), 0, 2 ), 'The JPEG should be the whole photo.' );
		$files = $this->files_in_uploads();
		$this->assertEqualsCanonicalizing( $this->stored_files( $attachment_id ), $files, 'Only the JPEG and its sizes should be stored: no HEIC original.' );
		foreach ( $files as $file ) {
			$this->assertSame( IMAGETYPE_JPEG, exif_imagetype( $file ), basename( $file ) . ' should be a JPEG.' );
			$this->assert_no_metadata( $file );
		}
	}

	public function test_creel_keeps_when_and_where_the_heic_was_taken_and_which_image_it_is(): void {
		$this->needs_heic_photos();
		$this->sign_in_as( 'editor' );
		$heic = $this->iphone_photo()->bytes();

		$response = $this->upload_to_media_library( $heic, 'IMG_0001.HEIC' );

		$this->assertSame( 201, $response->get_status(), 'The photo should upload. ' . $this->refusal( $response ) );
		$facts = Media_Pipeline::facts( $response->get_data()['id'] );
		$this->assertNotNull( $facts );
		$this->assertSame( '2026-06-14 06:32:10.47', $facts->capture_moment );
		$this->assertSame( '-05:00', $facts->utc_offset );
		$this->assertEqualsWithDelta( 12.3456, $facts->position?->latitude, 0.0000001 );
		$this->assertEqualsWithDelta( -45.6789, $facts->position?->longitude, 0.0000001 );
		$this->assertSame( 'C0FFEE00C0FFEE00C0FFEE00C0FFEE00', $facts->image_id );
		$this->assertSame( hash( 'sha256', $heic ), $facts->content_hash, 'The hash should be of the HEIC as uploaded.' );
	}

	public function test_a_heic_uploaded_with_creels_uploader_joins_its_catch_as_a_jpeg(): void {
		$this->needs_heic_photos();
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create( array( 'local_date' => '2026-06-14' ) );

		$response = $this->upload_file( $this->iphone_photo()->bytes(), 'IMG_0001.HEIC', array( 'record' => $catch_id ), 100000 );

		$this->assertSame( 200, $response->get_status(), 'The photo should upload. ' . $this->refusal( $response ) );
		$attachment_id = $response->get_data()['added']['attachment'];
		$this->assertSame( 'image/jpeg', get_post_mime_type( $attachment_id ) );
		$this->assertSame( $catch_id, wp_get_post_parent_id( $attachment_id ) );
		$this->assertEqualsWithDelta( -45.6789, Catches::position( $catch_id )?->longitude, 0.0000001, 'The photo\'s position should fill the catch\'s.' );
		foreach ( $this->files_in_uploads() as $file ) {
			$this->assert_no_metadata( $file );
		}
	}

	public function test_the_same_heic_uploaded_again_is_found_as_a_copy(): void {
		$this->needs_heic_photos();
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create( array() );
		$heic     = $this->iphone_photo()->bytes();
		$first    = $this->upload_file( $heic, 'IMG_0001.HEIC', array( 'record' => $catch_id ) );
		$this->assertSame( 200, $first->get_status(), 'The photo should upload. ' . $this->refusal( $first ) );

		$again = $this->upload_file( $heic, 'IMG_0001.HEIC', array( 'record' => $catch_id ) )->get_data()['added'];

		$this->assertTrue( $again['duplicate'] );
		$first = $first->get_data()['added'];
		$this->assertSame( $first['attachment'], $again['attachment'] );
	}

	public function test_a_damaged_heic_is_refused(): void {
		$this->needs_heic_photos();
		$this->sign_in_as( 'editor' );

		$response = $this->upload_to_media_library( substr( $this->iphone_photo()->bytes(), 0, 9000 ), 'IMG_0001.HEIC' );

		$this->assertTrue( $response->is_error() );
		$this->assertStringContainsString( 'damaged', $response->as_error()->get_error_message() );
		$this->assertSame( array(), $this->files_in_uploads(), 'Nothing should reach the uploads folder.' );
	}

	public function test_a_heic_is_refused_saying_why_where_the_server_cannot_convert_it(): void {
		$this->without_heic_photos();
		$this->sign_in_as( 'editor' );

		$response = $this->upload_to_media_library( $this->iphone_photo()->bytes(), 'IMG_0001.HEIC' );

		$this->assertTrue( $response->is_error() );
		$this->assertStringContainsString( 'HEIC', $response->as_error()->get_error_message() );
		$this->assertStringContainsString( 'JPEG', $response->as_error()->get_error_message(), 'It should say what to upload instead.' );
		$this->assertSame( array(), get_posts( array( 'post_type' => 'attachment' ) ), 'No attachment should be added.' );
		$this->assertSame( array(), $this->files_in_uploads(), 'Nothing should reach the uploads folder.' );
	}

	public function test_creels_uploader_refuses_a_heic_before_it_starts_where_the_server_cannot_convert_it(): void {
		$this->without_heic_photos();
		$this->sign_in_as( 'editor' );

		$response = $this->start_upload( $this->iphone_photo()->bytes(), 'IMG_0001.HEIC', array( 'record' => Catches::create( array() ) ) );

		$this->assertSame( 415, $response->get_status() );
		$this->assertStringContainsString( 'HEIC', $response->as_error()->get_error_message() );
	}

	public function test_creels_uploader_starts_a_heic_whose_type_the_browser_does_not_know(): void {
		// Browsers on a PC without HEIC support give such a file no type.
		$this->needs_heic_photos();
		$this->sign_in_as( 'editor' );

		$response = $this->rest(
			'POST',
			'/creel/v1/uploads',
			array(
				'name'   => 'IMG_0001.HEIC',
				'size'   => 238982,
				'type'   => '',
				'record' => Catches::create( array() ),
			)
		);

		$this->assertSame( 201, $response->get_status(), $this->refusal( $response ) );
	}

	public function test_a_catchs_photos_box_offers_heic_photos_where_creel_converts_them(): void {
		$this->needs_heic_photos();
		$this->sign_in_as( 'editor' );

		$picker = $this->photo_picker( Catches::create( array() ) );

		$this->assertStringContainsString( 'image/heic', $picker['accept'] );
		$this->assertStringContainsString( '.heic', $picker['accept'], 'Browsers that don\'t know HEIC go by its name.' );
		$this->assertStringContainsString( 'HEIC', $picker['description'] );
	}

	public function test_a_catchs_photos_box_offers_no_heic_photos_where_creel_cannot_convert_them(): void {
		$this->without_heic_photos();
		$this->sign_in_as( 'editor' );

		$picker = $this->photo_picker( Catches::create( array() ) );

		$this->assertStringNotContainsString( 'heic', $picker['accept'] );
		$this->assertStringNotContainsString( 'HEIC', $picker['description'] );
	}

	public function test_a_heic_sent_as_bits_is_refused_saying_to_upload_it_in_the_media_library(): void {
		// Programs posting through XML-RPC hand WordPress the file's bytes, which it writes straight
		// into the uploads folder under the name given, so creel can't make a JPEG of them.
		$this->needs_heic_photos();

		$upload = wp_upload_bits( 'IMG_0001.HEIC', null, $this->iphone_photo()->bytes() );

		$this->assertStringContainsString( 'Media Library', (string) $upload['error'] );
		$this->assertSame( array(), $this->files_in_uploads(), 'Nothing should reach the uploads folder.' );
	}

	public function test_a_heic_sent_as_bits_is_refused_saying_why_where_the_server_cannot_convert_it(): void {
		$this->without_heic_photos();

		$upload = wp_upload_bits( 'IMG_0001.HEIC', null, $this->iphone_photo()->bytes() );

		$this->assertStringContainsString( 'HEIC', (string) $upload['error'] );
		$this->assertSame( array(), $this->files_in_uploads(), 'Nothing should reach the uploads folder.' );
	}

	public function test_a_heic_is_not_stored_by_another_plugins_own_upload(): void {
		// A plugin handling uploads under its own name, which runs none of WordPress's upload
		// checks creel converts HEIC photos in.
		$tmp_name = wp_tempnam( 'IMG_0001.HEIC' );
		file_put_contents( $tmp_name, $this->iphone_photo()->bytes() );
		$file = array(
			'name'     => 'IMG_0001.HEIC',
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

	public function test_site_health_says_heic_photos_are_ready_where_the_server_converts_them(): void {
		$this->needs_heic_photos();

		$health = $this->site_health( Media_Pipeline::HEIC_SITE_HEALTH_TEST );

		$this->assertSame( 'good', $health['status'] );
		$this->assertSame( 'HEIC photos: ready', $health['label'] );
	}

	public function test_site_health_says_heic_photos_are_off_where_the_server_cannot_convert_them(): void {
		$this->without_heic_photos();

		$health = $this->site_health( Media_Pipeline::HEIC_SITE_HEALTH_TEST );

		$this->assertSame( 'recommended', $health['status'] );
		$this->assertSame( 'HEIC photos: off', $health['label'] );
		$this->assertStringContainsString( 'Imagick', $health['description'], 'It should say what the server needs.' );
	}

	/**
	 * An iPhone photo as the phone writes it, with made-up metadata: when, where and which image,
	 * the camera and XMP. The position is made up, out at sea.
	 */
	private function iphone_photo(): Sample_Image {
		return Sample_Image::iphone_heic()
			->taken( '2026:06:14 06:32:10', '47', '-05:00' )
			->at( 12.3456, -45.6789 )
			->with_image_id( 'C0FFEE00C0FFEE00C0FFEE00C0FFEE00' )
			->by_camera( 'Made-up Camera Co' )
			->with_xmp( '<x:xmpmeta xmlns:x="adobe:ns:meta/">Made-up XMP</x:xmpmeta>' );
	}

	/**
	 * Why a request was refused, for a failing test's message.
	 *
	 * @param WP_REST_Response $response The response.
	 * @return string The refusal's message, or ''.
	 */
	private function refusal( WP_REST_Response $response ): string {
		return $response->is_error() ? $response->as_error()->get_error_message() : '';
	}

	/**
	 * Skips the test where Imagick can't read HEIC (such as on the PC), unless the run says it
	 * must (CI's Debian runs set CREEL_TESTS_NEED_HEIC).
	 */
	private function needs_heic_photos(): void {
		if ( Heic_Converter::available() ) {
			return;
		}
		if ( getenv( 'CREEL_TESTS_NEED_HEIC' ) ) {
			$this->fail( 'Imagick should read HEIC on this run: install ImageMagick\'s HEIC coder and libheif\'s HEVC decoder.' );
		}
		$this->markTestSkipped( 'Imagick doesn\'t read HEIC here (CI runs it on Debian).' );
	}

	/**
	 * Makes the server one that can't convert HEIC photos: WordPress's image editor is GD, which
	 * doesn't read HEIC.
	 */
	private function without_heic_photos(): void {
		add_filter( 'wp_image_editors', static fn(): array => array( 'WP_Image_Editor_GD' ) );
	}

	/**
	 * The Photos & videos box's photo picker on a catch's edit screen: the kinds of file it
	 * offers, and what it says under it.
	 *
	 * @param int $catch_id The catch.
	 * @return array{accept: string, description: string}
	 */
	private function photo_picker( int $catch_id ): array {
		$box    = $this->catch_edit_screen_boxes( $catch_id );
		$picker = new WP_HTML_Tag_Processor( $box );
		$this->assertTrue( $picker->next_tag( array( 'class_name' => 'creel-photos-drop' ) ), 'The box should have a photo picker.' );
		$this->assertTrue( $picker->next_tag( 'input' ) );
		$accept = (string) $picker->get_attribute( 'accept' );
		$this->assertSame( 1, preg_match( '#<p class="description">(.*?)</p>#s', substr( $box, (int) strpos( $box, 'creel-photos-drop' ) ), $description ) );

		return array(
			'accept'      => $accept,
			'description' => $description[1],
		);
	}
}
