<?php
/**
 * Tests for what creel reads from a video's MP4 or QuickTime boxes.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Video_File;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * creel reads a phone's clip itself, from the boxes that describe the movie: when recording ended
 * and how long the clip is, where it was made, an iPhone's local creation date and a Samsung's UTC
 * offset. It also tells whether anything it knows of still says where, which a stripped clip must
 * not.
 */
final class Video_File_Test extends TestCase {

	public function test_a_samsung_clip_says_when_recording_ended_how_long_it_is_where_and_its_offset(): void {
		$clip = Sample_Video::skeleton()->recorded_until( '2026-06-14T11:32:15Z' )->at()->as_samsung( '-0400' )->bytes();

		$video = Video_File::from_bytes( $clip );

		$this->assertNotNull( $video );
		$this->assertSame( gmmktime( 11, 32, 15, 6, 14, 2026 ), $video->recorded_until );
		$this->assertSame( 2.0, $video->length );
		$this->assertEqualsWithDelta( 12.3456, $video->position?->latitude, 0.0000001 );
		$this->assertEqualsWithDelta( -45.6789, $video->position?->longitude, 0.0000001 );
		$this->assertSame( '-0400', $video->samsung_utc_offset );
		$this->assertSame( '', $video->apple_creation_date );
		$this->assertTrue( $video->holds_position() );
	}

	public function test_an_iphone_clip_says_its_local_creation_date_and_where(): void {
		$clip = Sample_Video::skeleton()->as_iphone( '2026-06-14T07:32:10-0400' )->bytes();

		$video = Video_File::from_bytes( $clip );

		$this->assertSame( '2026-06-14T07:32:10-0400', $video?->apple_creation_date );
		$this->assertEqualsWithDelta( 12.3456, $video?->position?->latitude, 0.0000001 );
		$this->assertEqualsWithDelta( -45.6789, $video?->position?->longitude, 0.0000001 );
		$this->assertNull( $video?->recorded_until, 'A creation time of 0 is none.' );
	}

	public function test_a_3gpp_location_box_says_where(): void {
		$clip = Sample_Video::skeleton()->at_3gpp( 12.3456, -45.6789 )->bytes();

		$video = Video_File::from_bytes( $clip );

		$this->assertEqualsWithDelta( 12.3456, $video?->position?->latitude, 0.0001 );
		$this->assertEqualsWithDelta( -45.6789, $video?->position?->longitude, 0.0001 );
		$this->assertTrue( $video?->holds_position() );
	}

	/**
	 * Positions written in ISO 6709's other forms, and what they say.
	 *
	 * @return array<string, array{0: string, 1: float, 2: float}>
	 */
	public static function iso6709_positions(): array {
		return array(
			'degrees and minutes'          => array( '+1220.736-04540.734/', 12.3456, -45.6789 ),
			'degrees, minutes and seconds' => array( '+122044.16-0454044.04/', 12.3456, -45.6789 ),
			'with an altitude'             => array( '-12.3456+045.6789+012.500/', -12.3456, 45.6789 ),
		);
	}

	/**
	 * Each position as written and what it says.
	 *
	 * @dataProvider iso6709_positions
	 *
	 * @param string $written   The position as written.
	 * @param float  $latitude  What it says.
	 * @param float  $longitude What it says.
	 */
	public function test_positions_written_in_iso6709s_other_forms_are_read( string $written, float $latitude, float $longitude ): void {
		$video = Video_File::from_bytes( Sample_Video::skeleton()->at( $written )->bytes() );

		$this->assertEqualsWithDelta( $latitude, $video?->position?->latitude, 0.0001 );
		$this->assertEqualsWithDelta( $longitude, $video?->position?->longitude, 0.0001 );
	}

	public function test_a_position_of_0_0_is_no_position_but_still_says_where(): void {
		$video = Video_File::from_bytes( Sample_Video::skeleton()->at( '+00.0000+000.0000/' )->bytes() );

		$this->assertNull( $video?->position, 'Phones write 0, 0 when they have no fix.' );
		$this->assertTrue( $video?->holds_position(), 'The box is still there.' );
	}

	public function test_a_clip_with_nothing_of_where_holds_no_position(): void {
		$video = Video_File::from_bytes( Sample_Video::skeleton()->recorded_until( '2026-06-14T11:32:15Z' )->as_samsung( '-0400' )->bytes() );

		$this->assertNotNull( $video );
		$this->assertNull( $video->position );
		$this->assertFalse( $video->holds_position() );
	}

	public function test_a_position_creel_cant_read_still_counts(): void {
		$garbled = Video_File::from_bytes( Sample_Video::skeleton()->at( 'somewhere/' )->bytes() );

		$this->assertNull( $garbled?->position );
		$this->assertTrue( $garbled?->holds_position(), 'A location box creel can\'t read still says where.' );
	}

	public function test_position_text_anywhere_in_the_description_or_other_boxes_counts(): void {
		$skeleton = Sample_Video::skeleton()->bytes();
		$in_xmp   = $skeleton . pack( 'N', 8 + 16 + 40 ) . 'uuid' . str_repeat( "\x11", 16 ) . '<exif:GPSLatitude>12,20.736N</exif:GPSLatitude>';

		$this->assertTrue( Video_File::from_bytes( $in_xmp )?->holds_position(), 'XMP in a box of its own should count.' );
	}

	public function test_a_camcorders_metadata_pack_at_the_start_of_the_picture_says_where(): void {
		$camcorder = Video_File::from_bytes( Sample_Video::skeleton( 'avc1', 'mp4a', 'isom', Sample_Video::camcorder_frame() )->bytes() );
		$phone     = Video_File::from_bytes( Sample_Video::skeleton( 'avc1', 'mp4a' )->bytes() );

		$this->assertTrue( $camcorder?->position_in_picture, 'An AVCHD camcorder writes where it was into its picture.' );
		$this->assertTrue( $camcorder?->holds_position() );
		$this->assertFalse( $phone?->position_in_picture );
	}

	public function test_a_camcorders_metadata_pack_is_looked_for_only_in_the_picture(): void {
		$in_sound = Sample_Video::skeleton( 'avc1', '' )->with_track( 'soun', 'mp4a', Sample_Video::camcorder_frame() )->bytes();

		$this->assertFalse( Video_File::from_bytes( $in_sound )?->position_in_picture );
	}

	public function test_a_picture_whose_frames_cant_be_found_counts_as_saying_where(): void {
		// Compact sample sizes, which creel doesn't read.
		$compact = str_replace( 'stsz', 'stz2', Sample_Video::skeleton( 'avc1', '' )->bytes() );

		$this->assertTrue( Video_File::from_bytes( $compact )?->position_in_picture );
	}

	public function test_files_that_arent_mp4_or_quicktime_give_nothing(): void {
		$this->assertNull( Video_File::from_bytes( "\x1A\x45\xDF\xA3" . str_repeat( "\0", 60 ) ), 'A WebM file' );
		$this->assertNull( Video_File::from_bytes( Sample_Image::jpeg()->bytes() ), 'A JPEG' );
		$this->assertNull( Video_File::from_bytes( "\0\0\0\x18ftypisom\0\0\0\0isommp41" ), 'An MP4 with no movie' );
		$this->assertFalse( Video_File::is_iso_media( Sample_Image::jpeg()->bytes() ) );
		$this->assertTrue( Video_File::is_iso_media( Sample_Video::skeleton()->bytes() ) );
	}

	public function test_each_tracks_kind_and_codec_are_read_in_the_movies_order(): void {
		$clip = Sample_Video::skeleton( 'hvc1', 'mp4a' )->with_track( 'meta', 'mebx' )->bytes();

		$tracks = Video_File::from_bytes( $clip )?->tracks;

		$this->assertSame(
			array(
				array( 'vide', 'hvc1' ),
				array( 'soun', 'mp4a' ),
				array( 'meta', 'mebx' ),
			),
			array_map( static fn( array $track ): array => array( $track['kind'], $track['codec'] ), (array) $tracks )
		);
		$this->assertSame( array( true, true, true ), array_column( (array) $tracks, 'enabled' ) );
	}

	public function test_a_track_whose_data_is_kept_in_another_file_says_so(): void {
		$here      = Video_File::from_bytes( Sample_Video::skeleton( 'avc1', 'mp4a' )->bytes() );
		$elsewhere = Video_File::from_bytes( Sample_Video::skeleton( 'avc1', 'mp4a' )->stored_elsewhere()->bytes() );

		$this->assertSame( array( true, true ), array_column( (array) $here?->tracks, 'self_contained' ) );
		$this->assertSame( array( false, true ), array_column( (array) $elsewhere?->tracks, 'self_contained' ), 'Only the picture\'s data is elsewhere.' );
	}

	public function test_a_quicktime_clip_says_the_same_of_its_tracks(): void {
		$tracks = Video_File::from_bytes( Sample_Video::skeleton( 'avc1', 'mp4a', 'qt' )->bytes() )?->tracks;

		$this->assertSame( array( 'avc1', 'mp4a' ), array_column( (array) $tracks, 'codec' ) );
	}

	public function test_empty_boxes_are_read_as_empty(): void {
		$video = Video_File::from_bytes( Sample_Video::skeleton()->at()->with_box( 'moof', '' )->bytes() );

		$this->assertTrue( $video?->holds_position() );
		$this->assertSame( array(), Video_File::from_bytes( "\0\0\0\x18ftypisom\0\0\0\0isommp41\0\0\0\x08moov" )?->tracks, 'An empty movie has no tracks.' );
	}

	public function test_a_tracks_frames_are_found_in_chunks_through_its_sample_tables(): void {
		// Chunk 1 holds two samples, chunks 2 and 3 one each.
		$track = self::track(
			self::table( 'stsc', 1, 2, 1, 2, 1, 1 ),
			self::full_box( 'stsz', pack( 'NNNNNN', 0, 4, 10, 20, 30, 40 ) ),
			self::table( 'stco', 100, 300, 500 )
		);

		$this->assertSame( array( array( 100, 130 ), array( 300, 330 ), array( 500, 540 ) ), Video_File::chunks( $track ) );
	}

	public function test_other_boxes_beside_the_sample_tables_dont_stop_them_being_read(): void {
		// Sample groups, which the format allows one of per kind of grouping: roll and prol here.
		$track = self::track(
			self::full_box( 'sgpd', 'roll' . pack( 'NNn', 2, 1, 0 ) ),
			self::full_box( 'sgpd', 'prol' . pack( 'NNn', 2, 1, 0 ) ),
			self::table( 'stsc', 1, 1, 1 ),
			self::full_box( 'stsz', pack( 'NNN', 0, 1, 10 ) ),
			self::table( 'stco', 100 )
		);

		$this->assertSame( array( array( 100, 110 ) ), Video_File::chunks( $track ) );
	}

	public function test_samples_of_one_size_and_64_bit_chunk_offsets_are_read(): void {
		$one_size = self::track( self::table( 'stsc', 1, 3, 1 ), self::full_box( 'stsz', pack( 'NN', 8, 3 ) ), self::table( 'stco', 1000 ) );
		$big_file = self::track( self::table( 'stsc', 1, 1, 1 ), self::full_box( 'stsz', pack( 'NNN', 0, 1, 10 ) ), self::full_box( 'co64', pack( 'NJ', 1, 5000000000 ) ) );
		$empty    = self::track( self::table( 'stsc' ), self::full_box( 'stsz', pack( 'NN', 0, 0 ) ), self::table( 'stco' ) );

		$this->assertSame( array( array( 1000, 1024 ) ), Video_File::chunks( $one_size ) );
		$this->assertSame( array( array( 5000000000, 5000000010 ) ), Video_File::chunks( $big_file ) );
		$this->assertSame( array(), Video_File::chunks( $empty ), 'A track with no samples has no chunks.' );
	}

	/**
	 * Sample tables that don't add up.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function tables_that_dont_add_up(): array {
		$stsc = self::table( 'stsc', 1, 1, 1 );
		$stsz = self::full_box( 'stsz', pack( 'NNNN', 0, 2, 10, 20 ) );
		$stco = self::table( 'stco', 100, 200 );

		return array(
			'more samples in the chunks than there are'  => array( self::track( self::table( 'stsc', 1, 2, 1 ), $stsz, $stco ) ),
			'fewer samples in the chunks than there are' => array( self::track( $stsc, self::full_box( 'stsz', pack( 'NNNNN', 0, 3, 10, 20, 30 ) ), $stco ) ),
			'chunks without samples'                     => array( self::track( self::table( 'stsc' ), $stsz, $stco ) ),
			'runs not starting at the first chunk'       => array( self::track( self::table( 'stsc', 2, 1, 1 ), $stsz, $stco ) ),
			'runs out of order'                          => array( self::track( self::table( 'stsc', 1, 1, 1, 1, 1, 1 ), $stsz, $stco ) ),
			'a run past the last chunk'                  => array( self::track( self::table( 'stsc', 1, 1, 1, 3, 1, 1 ), $stsz, $stco ) ),
			'a table counting past its end'              => array( self::track( $stsc, $stsz, self::full_box( 'stco', pack( 'NN', 3, 100 ) ) ) ),
			'no chunk offsets'                           => array( self::track( $stsc, $stsz ) ),
			'two tables of chunk offsets'                => array( self::track( $stsc, $stsz, $stco, self::full_box( 'co64', pack( 'NJJ', 2, 100, 200 ) ) ) ),
			'compact sample sizes (stz2)'                => array( self::track( $stsc, self::full_box( 'stz2', pack( 'NNCCCC', 8, 2, 10, 20, 0, 0 ) ), $stco ) ),
		);
	}

	/**
	 * Tables that don't add up give no chunks.
	 *
	 * @dataProvider tables_that_dont_add_up
	 *
	 * @param string $track The track's box's contents.
	 */
	public function test_sample_tables_that_dont_add_up_give_no_chunks( string $track ): void {
		$this->assertNull( Video_File::chunks( $track ) );
	}

	public function test_a_file_read_from_disk_says_the_same(): void {
		$path = tempnam( sys_get_temp_dir(), 'creel' );
		file_put_contents( $path, Sample_Video::skeleton()->recorded_until( '2026-06-14T11:32:15Z' )->at()->bytes() );

		$video = Video_File::from_file( $path );
		unlink( $path );

		$this->assertSame( gmmktime( 11, 32, 15, 6, 14, 2026 ), $video?->recorded_until );
		$this->assertEqualsWithDelta( 12.3456, $video?->position?->latitude, 0.0000001 );
	}

	/**
	 * A track's box's contents, with only its sample tables.
	 *
	 * @param string ...$tables The tables' boxes.
	 */
	private static function track( string ...$tables ): string {
		return self::box( 'mdia', self::box( 'minf', self::box( 'stbl', implode( '', $tables ) ) ) );
	}

	/**
	 * A sample table of 32-bit numbers after its count: stco's chunk offsets, or stsc's runs of
	 * chunks (each its first chunk, samples in each and sample description, flattened).
	 *
	 * @param string $type       stco or stsc.
	 * @param int    ...$numbers The numbers.
	 */
	private static function table( string $type, int ...$numbers ): string {
		return self::full_box( $type, pack( 'N', 'stsc' === $type ? count( $numbers ) / 3 : count( $numbers ) ) . pack( 'N*', ...$numbers ) );
	}

	/**
	 * A full box, version 0 with no flags.
	 *
	 * @param string $type     Its type.
	 * @param string $contents Its contents after the version and flags.
	 */
	private static function full_box( string $type, string $contents ): string {
		return self::box( $type, pack( 'N', 0 ) . $contents );
	}

	/**
	 * A box.
	 *
	 * @param string $type     Its type.
	 * @param string $contents Its contents.
	 */
	private static function box( string $type, string $contents ): string {
		return pack( 'N', 8 + strlen( $contents ) ) . $type . $contents;
	}
}
