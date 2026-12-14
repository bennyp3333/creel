<?php
/**
 * Tests for what creel reads from an image before stripping it.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\File_Facts;
use Creel\Image_File;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Before an image loses its metadata, creel reads what it needs: when the photo was taken (to the
 * hundredth of a second, with the clock's UTC offset), where, the camera's ID for the image, and a
 * hash of the file for spotting the same file uploaded again.
 */
final class File_Facts_Test extends TestCase {

	public function test_a_phone_photo_gives_when_where_and_which_image_it_is(): void {
		$photo = Sample_Image::jpeg()
			->taken( '2026:06:14 06:32:10', '47', '-05:00' )
			->at( 12.3456, -45.6789 )
			->with_image_id( 'C0FFEE00C0FFEE00C0FFEE00C0FFEE00' )
			->bytes();

		$facts = $this->facts( $photo );

		$this->assertSame( '2026-06-14 06:32:10.47', $facts->capture_moment );
		$this->assertSame( '-05:00', $facts->utc_offset );
		$this->assertEqualsWithDelta( 12.3456, $facts->position?->latitude, 0.0000001 );
		$this->assertEqualsWithDelta( -45.6789, $facts->position?->longitude, 0.0000001 );
		$this->assertSame( 'C0FFEE00C0FFEE00C0FFEE00C0FFEE00', $facts->image_id );
	}

	public function test_the_hash_is_of_the_file_as_uploaded(): void {
		$photo = Sample_Image::jpeg()->at( 12.3456, -45.6789 )->bytes();

		$facts = $this->facts( $photo );

		$this->assertSame( hash( 'sha256', $photo ), $facts->content_hash );
		$this->assertSame( $facts->content_hash, $this->facts( $photo )->content_hash, 'The same file should hash the same.' );
	}

	public function test_an_iphone_photo_written_big_endian_gives_the_same(): void {
		$photo = Sample_Image::jpeg()
			->big_endian()
			->taken( '2026:06:14 06:32:10', '470', '-05:00' )
			->at( 12.3456, -45.6789 )
			->with_image_id( 'C0FFEE00C0FFEE00C0FFEE00C0FFEE00' )
			->bytes();

		$facts = $this->facts( $photo );

		$this->assertSame( '2026-06-14 06:32:10.47', $facts->capture_moment );
		$this->assertSame( '-05:00', $facts->utc_offset );
		$this->assertEqualsWithDelta( 12.3456, $facts->position?->latitude, 0.0000001 );
		$this->assertSame( 'C0FFEE00C0FFEE00C0FFEE00C0FFEE00', $facts->image_id );
	}

	/**
	 * Sub-seconds as cameras write them, and the hundredths they give.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function sub_seconds(): array {
		return array(
			'none'                   => array( '', '00' ),
			'tenths'                 => array( '4', '40' ),
			'hundredths'             => array( '47', '47' ),
			'more digits, cut'       => array( '479912', '47' ),
			'padded with spaces'     => array( '5  ', '50' ),
			'not digits, so ignored' => array( 'ab', '00' ),
		);
	}

	/**
	 * Each way of writing sub-seconds.
	 *
	 * @dataProvider sub_seconds
	 *
	 * @param string $written    SubSecTimeOriginal as written.
	 * @param string $hundredths The hundredths read.
	 */
	public function test_the_moment_is_to_the_hundredth_of_a_second( string $written, string $hundredths ): void {
		$photo = Sample_Image::jpeg()->taken( '2026:06:14 06:32:10', $written )->bytes();

		$this->assertSame( "2026-06-14 06:32:10.{$hundredths}", $this->facts( $photo )->capture_moment );
	}

	public function test_a_photo_with_only_a_digitized_time_gives_that(): void {
		$photo = Sample_Image::jpeg()->digitized( '2026:06:14 06:32:10', '5', '+02:00' )->bytes();

		$facts = $this->facts( $photo );

		$this->assertSame( '2026-06-14 06:32:10.50', $facts->capture_moment );
		$this->assertSame( '+02:00', $facts->utc_offset );
	}

	public function test_a_photo_without_an_offset_gives_none(): void {
		$photo = Sample_Image::jpeg()->taken( '2026:06:14 06:32:10' )->bytes();

		$this->assertSame( '', $this->facts( $photo )->utc_offset );
	}

	public function test_southern_and_eastern_positions_are_negative_and_positive(): void {
		$photo = Sample_Image::jpeg()->at( -33.5, 151.25 )->bytes();

		$position = $this->facts( $photo )->position;

		$this->assertEqualsWithDelta( -33.5, $position?->latitude, 0.0000001 );
		$this->assertEqualsWithDelta( 151.25, $position?->longitude, 0.0000001 );
	}

	/**
	 * Broken or empty values cameras write, which creel ignores.
	 *
	 * @return array<string, array{0: Sample_Image, 1: string, 2: mixed}>
	 */
	public static function broken_values(): array {
		$at = static fn(): Sample_Image => Sample_Image::jpeg()->at( 12.3456, -45.6789 );

		return array(
			'a zeroed date'                 => array( Sample_Image::jpeg()->taken( '0000:00:00 00:00:00', '47' ), 'capture_moment', '' ),
			'a blank date'                  => array( Sample_Image::jpeg()->taken( '    :  :     :  :  ' ), 'capture_moment', '' ),
			'an impossible date'            => array( Sample_Image::jpeg()->taken( '2026:02:30 06:32:10' ), 'capture_moment', '' ),
			'an impossible offset'          => array( Sample_Image::jpeg()->taken( '2026:06:14 06:32:10', '', '+25:00' ), 'utc_offset', '' ),
			'a position with no hemisphere' => array( $at()->without_tag( Sample_Image::GPS, 0x0001 ), 'position', null ),
			'a position dividing by zero'   => array( $at()->with_tag( Sample_Image::GPS, 0x0002, Sample_Image::RATIONAL, array( array( 12, 0 ), array( 0, 0 ), array( 0, 0 ) ) ), 'position', null ),
			'a position past the pole'      => array( $at()->with_tag( Sample_Image::GPS, 0x0002, Sample_Image::RATIONAL, array( array( 91, 1 ), array( 0, 1 ), array( 0, 1 ) ) ), 'position', null ),
			'a position at 0, 0 (no fix)'   => array( Sample_Image::jpeg()->at( 0, 0 ), 'position', null ),
			'a position marked void'        => array( $at()->with_tag( Sample_Image::GPS, 0x0009, Sample_Image::ASCII, 'V' ), 'position', null ),
			'an image ID of zeros'          => array( Sample_Image::jpeg()->with_image_id( '00000000000000000000000000000000' ), 'image_id', '' ),
			'a blank image ID'              => array( Sample_Image::jpeg()->with_image_id( '   ' ), 'image_id', '' ),
			'a camera model code as an ID'  => array( Sample_Image::jpeg()->with_image_id( 'F50XLPE00SM' ), 'image_id', '' ),
			'a short hex image ID'          => array( Sample_Image::jpeg()->with_image_id( 'C0FFEE00C0FFEE00' ), 'image_id', '' ),
		);
	}

	/**
	 * Each broken value.
	 *
	 * @dataProvider broken_values
	 *
	 * @param Sample_Image $photo The photo.
	 * @param string       $fact  The fact the broken value would give.
	 * @param mixed        $none  What the fact is when there's nothing to read.
	 */
	public function test_broken_values_are_not_read( Sample_Image $photo, string $fact, mixed $none ): void {
		$facts = $this->facts( $photo->bytes() );

		$read = array(
			'capture_moment' => $facts->capture_moment,
			'utc_offset'     => $facts->utc_offset,
			'position'       => $facts->position,
			'image_id'       => $facts->image_id,
		);
		$this->assertSame( $none, $read[ $fact ] );
	}

	public function test_a_photo_without_exif_gives_only_its_hash(): void {
		$photo = Sample_Image::jpeg()->bytes();

		$facts = $this->facts( $photo );

		$this->assertSame( '', $facts->capture_moment );
		$this->assertSame( '', $facts->utc_offset );
		$this->assertNull( $facts->position );
		$this->assertSame( '', $facts->image_id );
		$this->assertSame( hash( 'sha256', $photo ), $facts->content_hash );
	}

	/**
	 * What creel reads from an image.
	 *
	 * @param string $bytes The image file.
	 */
	private function facts( string $bytes ): File_Facts {
		$image = Image_File::from_bytes( $bytes );
		$this->assertNotNull( $image );

		return $image->facts();
	}
}
