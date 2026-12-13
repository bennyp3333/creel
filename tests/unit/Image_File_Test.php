<?php
/**
 * Tests for stripping an image file's metadata.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Image_File;
use Creel\Unreadable_Image;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * An image's metadata can say where and when it was taken, and with what. creel keeps only what
 * showing the picture correctly needs: its rotation and colour profile.
 */
final class Image_File_Test extends TestCase {

	public function test_a_photo_loses_where_and_when_it_was_taken_and_with_what(): void {
		$photo = Sample_Image::jpeg()
			->taken( '2026:06:14 06:32:10', '47', '-05:00' )
			->at( 12.3456, -45.6789 )
			->with_image_id( 'C0FFEE00C0FFEE00C0FFEE00C0FFEE00' )
			->by_camera( 'Made-up Camera Co' )
			->bytes();
		$this->assertArrayHasKey( 'GPS', $this->exif( $photo ), 'The sample should hold a position.' );

		$stripped = Image_File::from_bytes( $photo )->stripped();

		$this->assertSame( array( 'FILE', 'COMPUTED' ), array_keys( $this->exif( $stripped ) ), 'No EXIF should be left.' );
		$this->assertStringNotContainsString( 'Made-up Camera Co', $stripped );
		$this->assertStringNotContainsString( 'C0FFEE00C0FFEE00', $stripped );
		$this->assertSame( array( 40, 20 ), $this->size( $stripped ), 'The picture should still open.' );
	}

	public function test_a_sideways_photo_keeps_its_rotation_and_nothing_else(): void {
		$photo = Sample_Image::jpeg()->turned( 6 )->taken( '2026:06:14 06:32:10' )->at( 12.3456, -45.6789 )->bytes();

		$exif = $this->exif( Image_File::from_bytes( $photo )->stripped() );

		$this->assertSame( array( 'FILE', 'COMPUTED', 'IFD0' ), array_keys( $exif ) );
		$this->assertSame( array( 'Orientation' => 6 ), $exif['IFD0'] );
	}

	public function test_an_iphone_photo_written_big_endian_keeps_its_rotation_and_nothing_else(): void {
		$photo = Sample_Image::jpeg()->big_endian()->turned( 8 )->at( 12.3456, -45.6789 )->bytes();
		$this->assertArrayHasKey( 'GPS', $this->exif( $photo ), 'The sample should hold a position.' );

		$exif = $this->exif( Image_File::from_bytes( $photo )->stripped() );

		$this->assertSame( array( 'Orientation' => 8 ), $exif['IFD0'] );
		$this->assertArrayNotHasKey( 'GPS', $exif );
	}

	public function test_a_photo_the_right_way_up_keeps_no_exif_at_all(): void {
		$photo = Sample_Image::jpeg()->turned( 1 )->at( 12.3456, -45.6789 )->bytes();

		$stripped = Image_File::from_bytes( $photo )->stripped();

		$this->assertStringNotContainsString( 'Exif', $stripped );
	}

	public function test_a_photo_keeps_its_colour_profile_even_across_segments(): void {
		// Bigger than one segment holds, so it's split in two, as cameras split big profiles.
		$profile = str_repeat( 'Made-up colour profile. ', 3000 );
		$photo   = Sample_Image::jpeg()->with_icc_profile( $profile )->at( 12.3456, -45.6789 )->bytes();

		$segments = $this->segments( Image_File::from_bytes( $photo )->stripped() );

		$icc = array_values( array_filter( $segments, static fn( array $segment ): bool => 0xE2 === $segment[0] ) );
		$this->assertCount( 2, $icc );
		$this->assertSame( $profile, substr( $icc[0][1], 14 ) . substr( $icc[1][1], 14 ) );
	}

	public function test_a_photo_keeps_adobes_colour_transform(): void {
		$adobe = "Adobe\0\x64\0\0\0\0\x01";
		$photo = Sample_Image::jpeg()->with_segment( 0xEE, $adobe )->bytes();

		$segments = $this->segments( Image_File::from_bytes( $photo )->stripped() );

		$this->assertContains( array( 0xEE, $adobe ), $segments );
	}

	public function test_a_photo_loses_its_xmp_iptc_comments_extra_pictures_and_anything_after_its_end(): void {
		$photo = Sample_Image::jpeg()
			->with_xmp( '<x:xmpmeta xmlns:x="adobe:ns:meta/">Made-up XMP</x:xmpmeta>' )
			->with_iptc_caption( 'Made-up caption' )
			->with_comment( 'Made-up comment' )
			->with_segment( 0xE2, "MPF\0Made-up multi-picture index" )
			->with_segment( 0xE9, 'Made-up maker data' )
			->with_trailer( 'Made-up trailer, as Samsung appends' )
			->bytes();

		$stripped = Image_File::from_bytes( $photo )->stripped();

		foreach ( array( 'Made-up XMP', 'Made-up caption', 'Made-up comment', 'Made-up multi-picture', 'Made-up maker', 'Made-up trailer', 'CREATOR' ) as $left_out ) {
			$this->assertStringNotContainsString( $left_out, $stripped );
		}
		$this->assertSame( array( 0xE0, 0xDB, 0xC0, 0xC4, 0xDA ), array_values( array_unique( array_column( $this->segments( $stripped ), 0 ) ) ), 'Only JFIF, tables and the picture should be left.' );
		$this->assertStringEndsWith( "\xFF\xD9", $stripped );
		$this->assertSame( array( 40, 20 ), $this->size( $stripped ) );
	}

	public function test_stripping_a_stripped_photo_changes_nothing(): void {
		$photo = Sample_Image::jpeg()->turned( 6 )->at( 12.3456, -45.6789 )->with_icc_profile( 'Made-up colour profile' )->with_trailer( 'Made-up trailer' )->bytes();

		$stripped = Image_File::from_bytes( $photo )->stripped();

		$this->assertSame( $stripped, Image_File::from_bytes( $stripped )->stripped() );
	}

	public function test_a_photo_cut_short_before_its_picture_cannot_be_read(): void {
		$photo = Sample_Image::jpeg()->at( 12.3456, -45.6789 )->bytes();

		$this->expectException( Unreadable_Image::class );

		Image_File::from_bytes( substr( $photo, 0, 60 ) )->stripped();
	}

	public function test_stray_bytes_between_segments_are_skipped_as_decoders_skip_them(): void {
		$photo = Sample_Image::jpeg()->at( 12.3456, -45.6789 )->bytes();
		// After the first segment, as some cameras and editors leave them.
		$after = 4 + unpack( 'n', $photo, 4 )[1];
		$photo = substr( $photo, 0, $after ) . "\0\0Made-up stray bytes" . substr( $photo, $after );

		$stripped = Image_File::from_bytes( $photo )->stripped();

		$this->assertStringNotContainsString( 'Made-up stray bytes', $stripped );
		$this->assertArrayNotHasKey( 'GPS', $this->exif( $stripped ) );
		$this->assertSame( array( 40, 20 ), $this->size( $stripped ) );
	}

	public function test_a_photo_cut_short_in_its_picture_keeps_what_there_is(): void {
		$photo = Sample_Image::jpeg( 400, 200 )->at( 12.3456, -45.6789 )->bytes();

		$stripped = Image_File::from_bytes( substr( $photo, 0, -200 ) )->stripped();

		$this->assertArrayNotHasKey( 'GPS', $this->exif( $stripped ) );
		$this->assertStringEndsWith( "\xFF\xD9", $stripped );
	}

	public function test_a_png_keeps_its_picture_rotation_and_colour_profile_only(): void {
		$png = Sample_Image::png()
			->turned( 6 )
			->at( 12.3456, -45.6789 )
			->by_camera( 'Made-up Camera Co' )
			->with_icc_profile( Sample_Image::colour_profile() )
			->with_comment( 'Made-up comment' )
			->with_xmp( 'Made-up XMP' )
			->with_trailer( 'Made-up trailer' )
			->bytes();

		$stripped = Image_File::from_bytes( $png )->stripped();

		$chunks = $this->png_chunks( $stripped );
		$this->assertSame( array( 'IHDR', 'iCCP', 'eXIf', 'pHYs', 'IDAT', 'IEND' ), array_values( array_unique( array_column( $chunks, 0 ) ) ) );
		$this->assertSame( Sample_Image::colour_profile(), gzuncompress( substr( $chunks[1][1], strlen( "Sample profile\0\0" ) ) ) );
		$exif = $this->exif( $chunks[ array_search( 'eXIf', array_column( $chunks, 0 ), true ) ][1], 'tiff' );
		$this->assertSame( array( 'Orientation' => 6 ), $exif['IFD0'] );
		$this->assertArrayNotHasKey( 'GPS', $exif );
		foreach ( array( 'Made-up Camera', 'Made-up comment', 'Made-up XMP', 'Made-up trailer' ) as $left_out ) {
			$this->assertStringNotContainsString( $left_out, $stripped );
		}
		$this->assertSame( array( 40, 20 ), $this->size( $stripped ) );
		$this->assertSame( $stripped, Image_File::from_bytes( $stripped )->stripped(), 'Stripping again should change nothing.' );
	}

	public function test_a_png_the_right_way_up_keeps_no_exif(): void {
		$png = Sample_Image::png()->at( 12.3456, -45.6789 )->bytes();

		$stripped = Image_File::from_bytes( $png )->stripped();

		$this->assertNotContains( 'eXIf', array_column( $this->png_chunks( $stripped ), 0 ) );
	}

	public function test_a_png_says_when_and_where_it_was_taken(): void {
		$png = Sample_Image::png()->taken( '2026:06:14 06:32:10', '47', '-05:00' )->at( 12.3456, -45.6789 )->bytes();

		$facts = Image_File::from_bytes( $png )->facts();

		$this->assertSame( '2026-06-14 06:32:10.47', $facts->capture_moment );
		$this->assertEqualsWithDelta( 12.3456, $facts->position?->latitude, 0.0000001 );
	}

	public function test_a_damaged_png_cannot_be_read(): void {
		$png = Sample_Image::png()->bytes();

		$this->expectException( Unreadable_Image::class );

		Image_File::from_bytes( substr( $png, 0, 40 ) )->stripped();
	}

	public function test_a_gif_keeps_its_picture_and_looping_only(): void {
		$gif = Sample_Image::gif()->with_comment( 'Made-up comment' )->with_xmp( 'Made-up XMP' )->with_trailer( 'Made-up trailer' )->bytes();

		$stripped = Image_File::from_bytes( $gif )->stripped();

		foreach ( array( 'Made-up comment', 'Made-up XMP', 'Made-up trailer' ) as $left_out ) {
			$this->assertStringNotContainsString( $left_out, $stripped );
		}
		$this->assertStringContainsString( 'NETSCAPE2.0', $stripped, 'The GIF should still loop.' );
		$this->assertStringEndsWith( ';', $stripped );
		$this->assertSame( array( 40, 20 ), $this->size( $stripped ) );
		$this->assertSame( $stripped, Image_File::from_bytes( $stripped )->stripped(), 'Stripping again should change nothing.' );
	}

	public function test_a_damaged_gif_cannot_be_read(): void {
		$gif = Sample_Image::gif()->bytes();

		$this->expectException( Unreadable_Image::class );

		Image_File::from_bytes( substr( $gif, 0, -10 ) )->stripped();
	}

	public function test_a_webp_keeps_its_picture_rotation_and_colour_profile_only(): void {
		$webp = Sample_Image::webp()
			->turned( 6 )
			->at( 12.3456, -45.6789 )
			->with_icc_profile( 'Made-up colour profile' )
			->with_xmp( 'Made-up XMP' )
			->with_trailer( 'Made-up trailer' )
			->bytes();

		$stripped = Image_File::from_bytes( $webp )->stripped();

		$chunks = $this->webp_chunks( $stripped );
		$this->assertSame( array( 'VP8X', 'ICCP', 'VP8 ', 'EXIF' ), array_column( $chunks, 0 ) );
		$this->assertSame( 0x20 | 0x08, ord( $chunks[0][1][0] ), 'VP8X should flag the colour profile and EXIF, and no XMP.' );
		$exif = $this->exif( $chunks[3][1], 'tiff' );
		$this->assertSame( array( 'Orientation' => 6 ), $exif['IFD0'] );
		$this->assertArrayNotHasKey( 'GPS', $exif );
		$this->assertStringNotContainsString( 'Made-up', str_replace( 'Made-up colour profile', '', $stripped ) );
		$this->assertSame( array( 40, 20 ), $this->size( $stripped ) );
		$this->assertSame( $stripped, Image_File::from_bytes( $stripped )->stripped(), 'Stripping again should change nothing.' );
	}

	public function test_a_webp_the_right_way_up_keeps_no_exif(): void {
		$webp = Sample_Image::webp()->at( 12.3456, -45.6789 )->bytes();

		$chunks = $this->webp_chunks( Image_File::from_bytes( $webp )->stripped() );

		$this->assertSame( array( 'VP8X', 'VP8 ' ), array_column( $chunks, 0 ) );
		$this->assertSame( 0, ord( $chunks[0][1][0] ), 'VP8X should flag nothing.' );
	}

	public function test_a_webp_says_when_and_where_it_was_taken(): void {
		$webp = Sample_Image::webp()->taken( '2026:06:14 06:32:10', '47', '-05:00' )->at( 12.3456, -45.6789 )->bytes();

		$facts = Image_File::from_bytes( $webp )->facts();

		$this->assertSame( '2026-06-14 06:32:10.47', $facts->capture_moment );
		$this->assertEqualsWithDelta( -45.6789, $facts->position?->longitude, 0.0000001 );
	}

	public function test_a_damaged_webp_cannot_be_read(): void {
		$webp = Sample_Image::webp()->at( 12.3456, -45.6789 )->bytes();

		$this->expectException( Unreadable_Image::class );

		Image_File::from_bytes( substr( $webp, 0, -30 ) )->stripped();
	}

	/**
	 * Images creel can't strip yet, with their format and the name it gives people.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function formats_creel_cannot_strip(): array {
		return array(
			'TIFF (little-endian)'    => array( "II*\0\x08\0\0\0", 'tiff', 'TIFF' ),
			'TIFF (big-endian), DNG'  => array( "MM\0*\0\0\0\x08", 'tiff', 'TIFF' ),
			'HEIC from an iPhone'     => array( "\0\0\0\x18ftypheic\0\0\0\0mif1heic", 'heif', 'HEIC' ),
			'HEIF'                    => array( "\0\0\0\x18ftypmif1\0\0\0\0mif1miaf", 'heif', 'HEIC' ),
			'AVIF'                    => array( "\0\0\0\x1Cftypavif\0\0\0\0avifmif1miaf", 'avif', 'AVIF' ),
			'AVIF under a HEIF brand' => array( "\0\0\0\x1Cftypmif1\0\0\0\0mif1avifmiaf", 'avif', 'AVIF' ),
			'JPEG XL'                 => array( "\xFF\x0A\xFA\x7F", 'jxl', 'JPEG XL' ),
			'JPEG XL in a container'  => array( "\0\0\0\x0CJXL \x0D\x0A\x87\x0A", 'jxl', 'JPEG XL' ),
		);
	}

	/**
	 * Each format creel can't strip.
	 *
	 * @dataProvider formats_creel_cannot_strip
	 *
	 * @param string $start  How the file starts.
	 * @param string $format The format.
	 * @param string $name   The name creel gives it in messages.
	 */
	public function test_images_creel_cannot_strip_are_recognised( string $start, string $format, string $name ): void {
		$image = Image_File::from_bytes( $start . str_repeat( "\0", 64 ) );

		$this->assertNotNull( $image );
		$this->assertSame( $format, $image->format() );
		$this->assertSame( $name, $image->format_name() );
		$this->assertFalse( $image->can_strip() );
	}

	public function test_stripping_an_image_creel_cannot_strip_fails(): void {
		$this->expectException( Unreadable_Image::class );

		Image_File::from_bytes( "\0\0\0\x18ftypheic\0\0\0\0mif1heic" )->stripped();
	}

	/**
	 * Files that aren't images that can carry where they were taken.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function not_images(): array {
		return array(
			'a PDF'             => array( "%PDF-1.7\n" ),
			'an MP4 video'      => array( "\0\0\0\x18ftypisom\0\0\0\0isommp41" ),
			'a QuickTime video' => array( "\0\0\0\x14ftypqt  \0\0\0\0qt  " ),
			'a BMP'             => array( "BM\x3E\0\0\0\0\0\0\0" ),
			'a text file'       => array( 'Just some text.' ),
			'an empty file'     => array( '' ),
		);
	}

	/**
	 * Each file that isn't an image creel strips.
	 *
	 * @dataProvider not_images
	 *
	 * @param string $bytes The file.
	 */
	public function test_other_files_are_not_images_creel_strips( string $bytes ): void {
		$this->assertNull( Image_File::from_bytes( $bytes ) );
	}

	public function test_photos_and_images_creel_strips_say_what_they_are(): void {
		$this->assertSame( 'jpeg', Image_File::from_bytes( Sample_Image::jpeg()->bytes() )->format() );
		$this->assertSame( 'png', Image_File::from_bytes( Sample_Image::png()->bytes() )->format() );
		$this->assertSame( 'gif', Image_File::from_bytes( Sample_Image::gif()->bytes() )->format() );
		$this->assertSame( 'webp', Image_File::from_bytes( Sample_Image::webp()->bytes() )->format() );
		$this->assertTrue( Image_File::from_bytes( Sample_Image::webp()->bytes() )->can_strip() );
	}

	/**
	 * A PNG's chunks as [type, data], checking each one's CRC.
	 *
	 * @param string $png The PNG.
	 * @return array<int, array{0: string, 1: string}>
	 */
	private function png_chunks( string $png ): array {
		$this->assertStringStartsWith( "\x89PNG\r\n\x1A\n", $png );
		$chunks = array();
		$at     = 8;
		$end    = strlen( $png );
		while ( $at < $end ) {
			$length = unpack( 'N', $png, $at )[1];
			$type   = substr( $png, $at + 4, 4 );
			$data   = substr( $png, $at + 8, $length );
			$this->assertSame( crc32( $type . $data ), unpack( 'N', $png, $at + 8 + $length )[1], "The {$type} chunk's CRC should be right." );
			$chunks[] = array( $type, $data );
			$at      += 12 + $length;
		}
		$this->assertSame( 'IEND', end( $chunks )[0], 'Nothing should follow IEND.' );

		return $chunks;
	}

	/**
	 * A WebP's chunks as [code, data], checking the RIFF header's size.
	 *
	 * @param string $webp The WebP.
	 * @return array<int, array{0: string, 1: string}>
	 */
	private function webp_chunks( string $webp ): array {
		$this->assertSame( 'RIFF', substr( $webp, 0, 4 ) );
		$this->assertSame( strlen( $webp ) - 8, unpack( 'V', $webp, 4 )[1], 'The RIFF size should cover the whole file, and nothing should follow it.' );
		$chunks = array();
		$at     = 12;
		$end    = strlen( $webp );
		while ( $at < $end ) {
			$size     = unpack( 'V', $webp, $at + 4 )[1];
			$chunks[] = array( substr( $webp, $at, 4 ), substr( $webp, $at + 8, $size ) );
			$at      += 8 + $size + ( $size % 2 );
		}

		return $chunks;
	}

	/**
	 * A JPEG's segments up to its first scan, as [marker, data].
	 *
	 * @param string $jpeg The JPEG.
	 * @return array<int, array{0: int, 1: string}>
	 */
	private function segments( string $jpeg ): array {
		$segments = array();
		$at       = 2;
		$end      = strlen( $jpeg );
		while ( $at + 4 <= $end ) {
			$marker     = ord( $jpeg[ $at + 1 ] );
			$size       = unpack( 'n', $jpeg, $at + 2 )[1];
			$segments[] = array( $marker, substr( $jpeg, $at + 4, $size - 2 ) );
			if ( 0xDA === $marker ) {
				break;
			}
			$at += 2 + $size;
		}

		return $segments;
	}

	/**
	 * What PHP reads from an image's EXIF, by section.
	 *
	 * @param string $bytes The image, or an EXIF block on its own.
	 * @param string $type  jpeg for an image, or tiff for an EXIF block.
	 * @return array<string, mixed>
	 */
	private function exif( string $bytes, string $type = 'jpeg' ): array {
		$exif = @exif_read_data( "data://image/{$type};base64," . base64_encode( $bytes ), null, true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- It warns about files without EXIF; the data: address carries the bytes.
		$this->assertIsArray( $exif, 'PHP should read the image.' );

		return $exif;
	}

	/**
	 * An image's width and height, as GD opens it.
	 *
	 * @param string $bytes The image.
	 * @return array{0: int, 1: int}
	 */
	private function size( string $bytes ): array {
		$picture = imagecreatefromstring( $bytes );
		$this->assertNotFalse( $picture, 'GD should open the image.' );

		return array( imagesx( $picture ), imagesy( $picture ) );
	}
}
