<?php
/**
 * Tests for removing where a clip was filmed without ffmpeg.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Video_Cleaner;
use Creel\Video_File;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Without ffmpeg, creel cleans a clip in place: it keeps the first picture track and the first AAC
 * sound track as they are, blanks every other track, box of metadata and free space, and zeroes
 * every byte among the frames the kept tracks don't use. Then it reads the file again and checks
 * that nothing says where it was filmed. It refuses a clip it can't account for byte by byte.
 *
 * The clips are skeletons (see Sample_Video): the boxes a phone or camera writes, with a made-up
 * frame for each track and made-up positions out at sea.
 */
final class Video_Cleaner_Test extends TestCase {

	/**
	 * The clip being cleaned, as a file.
	 *
	 * @var string
	 */
	private string $path = '';

	protected function tear_down(): void {
		if ( '' !== $this->path && is_file( $this->path ) ) {
			unlink( $this->path );
		}
		parent::tear_down();
	}

	public function test_a_clip_saying_where_in_its_user_data_comes_out_saying_nothing_of_it(): void {
		$clip = Sample_Video::skeleton( 'avc1', 'mp4a' )->recorded_until( '2026-06-14T11:32:15Z' )->at()->bytes();

		$cleaning = $this->clean( $clip );

		$this->assertSame( '', $cleaning->refusal );
		$this->assertTrue( $cleaning->cleaned() );
		$this->assertFalse( $cleaning->hevc );
		$cleaned = $this->cleaned_bytes();
		$this->assertSame( strlen( $clip ), strlen( $cleaned ), 'Nothing moves.' );
		$this->assertStringNotContainsString( '12.3456', $cleaned );
		$this->assertStringNotContainsString( '045.6789', $cleaned );
		$this->assertSame( Sample_Video::frames( $clip ), Sample_Video::frames( $cleaned ), 'The frames are as they were.' );
		$video = Video_File::from_file( $this->path );
		$this->assertFalse( $video?->holds_position() );
		$this->assertSame( gmmktime( 11, 32, 15, 6, 14, 2026 ), $video?->recorded_until, 'When recording ended stays: it\'s public (#12).' );
		$this->assertSame( array( 'avc1', 'mp4a' ), array_column( (array) $video?->tracks, 'codec' ) );
	}

	/**
	 * Clips saying where they were filmed in each place the cleaner covers.
	 *
	 * @return array<string, array{0: Sample_Video}>
	 */
	public static function places(): array {
		$skeleton = static fn(): Sample_Video => Sample_Video::skeleton( 'avc1', 'mp4a' );

		return array(
			'user data, as Android phones write it (©xyz)' => array( $skeleton()->at() ),
			'a 3GPP location box (loci)'                   => array( $skeleton()->at_3gpp( Sample_Video::LATITUDE, Sample_Video::LONGITUDE ) ),
			'metadata keys, as iPhones write them'         => array( Sample_Video::skeleton( 'hvc1', 'mp4a', 'qt' )->as_iphone( '2026-06-14T07:32:10-0400' ) ),
			'XMP in the user data (XMP_)'                  => array( $skeleton()->with_xmp() ),
			'uuid boxes, at the top level and in a track'  => array( $skeleton()->with_uuid() ),
			'an iPhone\'s metadata track (mebx)'           => array( Sample_Video::skeleton( 'hvc1', 'mp4a', 'qt' )->with_apple_metadata_track() ),
			'a GoPro\'s telemetry track (GPMF), and its timecode' => array( $skeleton()->with_gopro_telemetry() ),
			'a DJI drone\'s metadata track (djmd)'         => array( $skeleton()->with_dji_track() ),
			'free and skip boxes, as some drones and dashcams write' => array( $skeleton()->with_free_space() ),
			'among the frames where no track points, as dashcams' => array( $skeleton()->with_dashcam_gps() ),
			'all of them at once'                          => array(
				$skeleton()->at()->at_3gpp( Sample_Video::LATITUDE, Sample_Video::LONGITUDE )->as_iphone( '2026-06-14T07:32:10-0400' )->with_xmp()->with_uuid()
					->with_apple_metadata_track()->with_gopro_telemetry()->with_dji_track()->with_free_space()->with_dashcam_gps(),
			),
		);
	}

	/**
	 * Each place a position hides is blanked, and the picture and sound kept as they were.
	 *
	 * @dataProvider places
	 *
	 * @param Sample_Video $sample The clip.
	 */
	public function test_each_place_a_position_hides_comes_out_blank_with_the_kept_frames_unchanged( Sample_Video $sample ): void {
		$clip  = $sample->bytes();
		$forms = Sample_Video::position_forms();
		$this->assertNotEmpty( array_filter( $forms, static fn( string $form ): bool => str_contains( $clip, $form ) ), 'The made-up clip should say where.' );

		$cleaning = $this->clean( $clip );

		$this->assertTrue( $cleaning->cleaned(), "It should be cleaned, not refused ({$cleaning->refusal})." );
		$cleaned = $this->cleaned_bytes();
		foreach ( array( ...$forms, 'GPSLatitude' ) as $what => $position ) {
			$this->assertStringNotContainsString( $position, $cleaned, "No position should be left anywhere in the file ({$what})." );
		}
		$this->assertSame( strlen( $clip ), strlen( $cleaned ), 'Nothing moves.' );
		$this->assertFramesKept( $clip, $cleaned, 'vide', 'soun' );
		$this->assertSame( array( 'vide', 'soun' ), array_column( (array) Video_File::from_file( $this->path )?->tracks, 'kind' ), 'The picture and sound are kept, and only they.' );
		$this->assertFalse( $cleaning->sound_left_out );
	}

	public function test_a_gopro_clips_picture_no_longer_refers_to_the_timecode_track_it_lost(): void {
		$clip = Sample_Video::skeleton( 'avc1', 'mp4a' )->with_gopro_telemetry()->bytes();
		$this->assertStringContainsString( 'tref', $clip );

		$this->assertTrue( $this->clean( $clip )->cleaned() );

		$this->assertStringNotContainsString( 'tref', $this->cleaned_bytes() );
	}

	public function test_an_iphone_16_clip_with_spatial_audio_keeps_its_aac_sound_not_its_apac(): void {
		// Its APAC sound first, as Apple doesn't say which comes first, then its AAC sound.
		$clip = Sample_Video::skeleton( 'hvc1', 'apac', 'qt' )->with_track( 'soun', 'mp4a', Sample_Video::frame( 'aac' ) )->with_apple_metadata_track()->bytes();

		$cleaning = $this->clean( $clip );

		$this->assertTrue( $cleaning->cleaned(), "It should be cleaned, not refused ({$cleaning->refusal})." );
		$this->assertFalse( $cleaning->sound_left_out );
		$this->assertTrue( $cleaning->hevc );
		$cleaned = $this->cleaned_bytes();
		$this->assertSame( array( 'hvc1', 'mp4a' ), array_column( (array) Video_File::from_file( $this->path )?->tracks, 'codec' ) );
		$this->assertFramesKept( $clip, $cleaned, 'vide', 'aac' );
		$this->assertFramesZeroed( $clip, $cleaned, 'soun' );
	}

	public function test_only_the_first_aac_sound_track_is_kept(): void {
		$clip = Sample_Video::skeleton( 'avc1', 'mp4a' )->with_track( 'soun', 'mp4a', Sample_Video::frame( 'aac' ) )->bytes();

		$this->assertTrue( $this->clean( $clip )->cleaned() );

		$cleaned = $this->cleaned_bytes();
		$this->assertSame( array( 'vide', 'soun' ), array_column( (array) Video_File::from_file( $this->path )?->tracks, 'kind' ) );
		$this->assertFramesKept( $clip, $cleaned, 'vide', 'soun' );
		$this->assertFramesZeroed( $clip, $cleaned, 'aac' );
	}

	public function test_a_clip_whose_sound_browsers_cant_play_is_taken_silent_saying_so(): void {
		$clip = Sample_Video::skeleton( 'avc1', 'lpcm', 'qt' )->bytes();

		$cleaning = $this->clean( $clip );

		$this->assertTrue( $cleaning->cleaned(), "It should be cleaned, not refused ({$cleaning->refusal})." );
		$this->assertTrue( $cleaning->sound_left_out );
		$this->assertSame( array( 'vide' ), array_column( (array) Video_File::from_file( $this->path )?->tracks, 'kind' ) );
		$this->assertFramesZeroed( $clip, $this->cleaned_bytes(), 'soun' );
	}

	public function test_a_clip_with_no_sound_is_taken_as_it_is(): void {
		$clip = Sample_Video::skeleton( 'avc1' )->bytes();

		$cleaning = $this->clean( $clip );

		$this->assertTrue( $cleaning->cleaned() );
		$this->assertFalse( $cleaning->sound_left_out, 'No sound was left out: it had none.' );
		$this->assertSame( $clip, $this->cleaned_bytes() );
	}

	public function test_a_clip_whose_sound_comes_before_its_picture_is_cleaned(): void {
		$clip = Sample_Video::skeleton( '', 'mp4a' )->with_track( 'vide', 'avc1', Sample_Video::frame( 'vide' ) )->with_dji_track()->bytes();

		$cleaning = $this->clean( $clip );

		$this->assertTrue( $cleaning->cleaned(), "It should be cleaned, not refused ({$cleaning->refusal})." );
		$this->assertSame( array( 'soun', 'vide' ), array_column( (array) Video_File::from_file( $this->path )?->tracks, 'kind' ) );
		$this->assertFramesKept( $clip, $this->cleaned_bytes(), 'soun', 'vide' );
	}

	public function test_an_hevc_picture_is_noted_as_its_cleaned(): void {
		$this->assertTrue( $this->clean( Sample_Video::skeleton( 'hvc1', 'mp4a' )->bytes() )->hevc, 'An iPhone\'s HEVC (hvc1)' );
		$this->assertTrue( $this->clean( Sample_Video::skeleton( 'hev1' )->bytes() )->hevc, 'HEVC as hev1' );
		$this->assertFalse( $this->clean( Sample_Video::skeleton( 'avc3' )->bytes() )->hevc, 'H.264 as avc3' );
		$this->assertTrue( $this->clean( Sample_Video::skeleton( 'avc3' )->bytes() )->cleaned(), 'A clip with no sound is taken.' );
	}

	public function test_a_clip_with_frames_in_a_box_of_64_bit_size_is_cleaned(): void {
		$clip  = Sample_Video::skeleton( 'avc1', 'mp4a' )->at()->bytes();
		$at    = strpos( $clip, 'mdat' ) - 4;
		$size  = unpack( 'N', substr( $clip, $at, 4 ) )[1];
		$large = pack( 'N', 1 ) . 'mdat' . pack( 'J', $size + 8 );
		$clip  = substr( $clip, 0, $at ) . $large . substr( $clip, $at + 8 );
		// The frames move 8 bytes on, so the sample tables' chunk offsets do too.
		$clip = (string) preg_replace_callback(
			'/(stco\0{4}\0\0\0\x01)(.{4})/s',
			static fn( array $offset ): string => $offset[1] . pack( 'N', unpack( 'N', $offset[2] )[1] + 8 ),
			$clip
		);

		$this->assertTrue( $this->clean( $clip )->cleaned() );
		$this->assertStringNotContainsString( '12.3456', $this->cleaned_bytes() );
	}

	/**
	 * Clips creel can't account for byte by byte, or whose picture browsers can't play, and why
	 * each is refused.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function refused(): array {
		$skeleton = Sample_Video::skeleton( 'avc1', 'mp4a' )->at();
		$mvhd     = pack( 'N', 108 ) . 'mvhd' . str_repeat( "\0", 100 );
		// The movie's last box says it's 64 bytes, with 8 left.
		$overrun = substr_replace( Sample_Video::skeleton( 'avc1', 'mp4a' )->with_in_movie( 'free', '' )->bytes(), pack( 'N', 64 ), -8, 4 );
		// Where the picture's frame is, and where the frames end.
		$picture_at = strpos( $skeleton->bytes(), Sample_Video::frame( 'vide' ) );
		$frames_end = strpos( $skeleton->bytes(), 'mdat' ) + 4 + strlen( Sample_Video::frames( $skeleton->bytes() ) );

		return array(
			'not an MP4 or QuickTime file (WebM)'      => array( "\x1A\x45\xDF\xA3" . str_repeat( "\0", 60 ), Video_Cleaner::NOT_MP4 ),
			'a trailer after the last box'             => array( $skeleton->bytes() . 'a made-up camera\'s trailer', Video_Cleaner::LOOSE_BYTES ),
			'a few bytes after the last box'           => array( $skeleton->bytes() . 'tail', Video_Cleaner::LOOSE_BYTES ),
			'a file cut off'                           => array( substr( $skeleton->bytes(), 0, -10 ), Video_Cleaner::LOOSE_BYTES ),
			'a box in the movie running past its end'  => array( $overrun, Video_Cleaner::LOOSE_BYTES ),
			'a fragment (moof)'                        => array( ( clone $skeleton )->with_box( 'moof', '' )->bytes(), Video_Cleaner::FRAGMENTED ),
			'a fragments index (sidx)'                 => array( ( clone $skeleton )->with_box( 'sidx', '' )->bytes(), Video_Cleaner::FRAGMENTED ),
			'a fragmented movie (mvex)'                => array( ( clone $skeleton )->with_in_movie( 'mvex', '' )->bytes(), Video_Cleaner::FRAGMENTED ),
			'a compressed description (cmov)'          => array( ( clone $skeleton )->with_in_movie( 'cmov', '' )->bytes(), Video_Cleaner::COMPRESSED ),
			'no movie'                                 => array( "\0\0\0\x18ftypisom\0\0\0\0isommp41\0\0\0\x10mdatframes..", Video_Cleaner::NOT_ONE_MOVIE ),
			'two movies'                               => array( ( clone $skeleton )->with_box( 'moov', $mvhd )->bytes(), Video_Cleaner::NOT_ONE_MOVIE ),
			'no picture track'                         => array( Sample_Video::skeleton( '', 'mp4a' )->at()->bytes(), Video_Cleaner::NO_PICTURE ),
			'the picture\'s data in another file'      => array( ( clone $skeleton )->stored_elsewhere()->bytes(), Video_Cleaner::ELSEWHERE ),
			'an MPEG-4 Part 2 picture'                 => array( Sample_Video::skeleton( 'mp4v', 'mp4a' )->at()->bytes(), Video_Cleaner::PICTURE_CODEC ),
			'a ProRes picture'                         => array( Sample_Video::skeleton( 'apcn', 'lpcm', 'qt' )->bytes(), Video_Cleaner::PICTURE_CODEC ),
			'a camcorder\'s position in the picture'   => array( Sample_Video::skeleton( 'avc1', 'mp4a', 'isom', Sample_Video::camcorder_frame() )->bytes(), Video_Cleaner::IN_PICTURE ),
			'a track\'s frame before the frames'       => array( ( clone $skeleton )->with_track_said_at( 'meta', 'gpmd', 0, 16 )->bytes(), Video_Cleaner::SAMPLE_TABLES ),
			'a track\'s frame running past them'       => array( ( clone $skeleton )->with_track_said_at( 'meta', 'gpmd', $frames_end - 8, 16 )->bytes(), Video_Cleaner::SAMPLE_TABLES ),
			'a track\'s frame overlapping the picture' => array( ( clone $skeleton )->with_track_said_at( 'meta', 'gpmd', $picture_at + 8, 16 )->bytes(), Video_Cleaner::SAMPLE_TABLES ),
			'sample tables that don\'t add up (stz2)'  => array( str_replace( 'stsz', 'stz2', $skeleton->bytes() ), Video_Cleaner::SAMPLE_TABLES ),
			'a position in a box creel keeps'          => array( ( clone $skeleton )->with_in_movie( 'ctab', Sample_Video::ISO6709 )->bytes(), Video_Cleaner::CHECK_FAILED ),
			'a box of metadata in a sample entry'      => array( ( clone $skeleton )->with_in_sample_entry( 'uuid', 'made-up-camera--' . pack( 'NN', 809083, 4288020591 ) )->bytes(), Video_Cleaner::OUT_OF_REACH ),
			'user data in a box creel doesn\'t open'   => array( ( clone $skeleton )->with_in_movie( 'tapt', pack( 'N', 8 + 12 ) . 'udtamade-up data' )->bytes(), Video_Cleaner::OUT_OF_REACH ),
			'free space in a sample entry'             => array( ( clone $skeleton )->with_in_sample_entry( 'free', Sample_Video::position_forms()['GoPro\'s GPS5'] )->bytes(), Video_Cleaner::OUT_OF_REACH ),
			'free space in a box creel doesn\'t open'  => array( ( clone $skeleton )->with_in_movie( 'tapt', pack( 'N', 8 + 8 ) . 'skip' . Sample_Video::position_forms()['GoPro\'s GPS5'] )->bytes(), Video_Cleaner::OUT_OF_REACH ),
		);
	}

	/**
	 * Each refusal rule.
	 *
	 * @dataProvider refused
	 *
	 * @param string $clip The clip's bytes.
	 * @param string $why  Why it's refused.
	 */
	public function test_a_clip_creel_cant_account_for_is_refused_saying_why( string $clip, string $why ): void {
		$cleaning = $this->clean( $clip );

		$this->assertFalse( $cleaning->cleaned() );
		$this->assertSame( $why, $cleaning->refusal );
	}

	public function test_a_file_creel_cant_open_is_refused(): void {
		$this->assertSame( Video_Cleaner::UNREADABLE, Video_Cleaner::clean( sys_get_temp_dir() . '/creel-no-such-clip.mp4' )->refusal );
	}

	/**
	 * Cleans a clip, written to a file.
	 *
	 * @param string $clip The clip's bytes.
	 */
	private function clean( string $clip ): Video_Cleaner {
		$this->path = (string) tempnam( sys_get_temp_dir(), 'creel-clip' );
		file_put_contents( $this->path, $clip );

		return Video_Cleaner::clean( $this->path );
	}

	/**
	 * Asserts that tracks' frames are kept as they were, where they were.
	 *
	 * @param string $clip    The clip as it was.
	 * @param string $cleaned The clip cleaned.
	 * @param string ...$names The skeleton's names for their frames (see Sample_Video::frame()).
	 */
	private function assertFramesKept( string $clip, string $cleaned, string ...$names ): void {
		foreach ( $names as $name ) {
			$at = strpos( $clip, Sample_Video::frame( $name ) );
			$this->assertNotFalse( $at, "The made-up clip should have a {$name} frame." );
			$this->assertSame( $at, strpos( $cleaned, Sample_Video::frame( $name ) ), "The {$name} frame should be kept as it was, where it was." );
		}
	}

	/**
	 * Asserts that tracks' frames are zeros where they were.
	 *
	 * @param string $clip    The clip as it was.
	 * @param string $cleaned The clip cleaned.
	 * @param string ...$names The skeleton's names for their frames (see Sample_Video::frame()).
	 */
	private function assertFramesZeroed( string $clip, string $cleaned, string ...$names ): void {
		foreach ( $names as $name ) {
			$frame = Sample_Video::frame( $name );
			$at    = strpos( $clip, $frame );
			$this->assertNotFalse( $at, "The made-up clip should have a {$name} frame." );
			$this->assertSame( str_repeat( "\0", strlen( $frame ) ), substr( $cleaned, (int) $at, strlen( $frame ) ), "The {$name} frame should be zeros." );
		}
	}

	/**
	 * The cleaned file's bytes.
	 */
	private function cleaned_bytes(): string {
		clearstatcache( true, $this->path );

		return (string) file_get_contents( $this->path );
	}
}
