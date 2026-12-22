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

	public function test_a_file_read_from_disk_says_the_same(): void {
		$path = tempnam( sys_get_temp_dir(), 'creel' );
		file_put_contents( $path, Sample_Video::skeleton()->recorded_until( '2026-06-14T11:32:15Z' )->at()->bytes() );

		$video = Video_File::from_file( $path );
		unlink( $path );

		$this->assertSame( gmmktime( 11, 32, 15, 6, 14, 2026 ), $video?->recorded_until );
		$this->assertEqualsWithDelta( 12.3456, $video?->position?->latitude, 0.0000001 );
	}
}
