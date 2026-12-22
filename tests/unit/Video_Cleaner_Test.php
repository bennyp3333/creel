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
 * Without ffmpeg, creel cleans a clip in place: it blanks every box of metadata, then reads the
 * file again and checks that nothing says where it was filmed. Its frames are never touched. It
 * refuses a clip it can't account for byte by byte.
 *
 * The clips are skeletons (see Sample_Video): the boxes a phone writes, with a made-up frame for
 * each track and made-up positions out at sea.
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
		return array(
			'user data, as Android phones write it (©xyz)' => array( Sample_Video::skeleton( 'avc1', 'mp4a' )->at() ),
			'a 3GPP location box (loci)'                   => array( Sample_Video::skeleton( 'avc1', 'mp4a' )->at_3gpp( Sample_Video::LATITUDE, Sample_Video::LONGITUDE ) ),
			'metadata keys, as iPhones write them'         => array( Sample_Video::skeleton( 'hvc1', 'mp4a', 'qt' )->as_iphone( '2026-06-14T07:32:10-0400' ) ),
			'XMP in the user data (XMP_)'                  => array( Sample_Video::skeleton( 'avc1', 'mp4a' )->with_xmp() ),
			'uuid boxes, at the top level and in a track'  => array( Sample_Video::skeleton( 'avc1', 'mp4a' )->with_uuid() ),
			'all of them at once'                          => array( Sample_Video::skeleton( 'avc1', 'mp4a' )->at()->at_3gpp( Sample_Video::LATITUDE, Sample_Video::LONGITUDE )->as_iphone( '2026-06-14T07:32:10-0400' )->with_xmp()->with_uuid() ),
		);
	}

	/**
	 * Each place a position hides is blanked, and nothing else.
	 *
	 * @dataProvider places
	 *
	 * @param Sample_Video $sample The clip.
	 */
	public function test_each_place_a_position_hides_comes_out_blank_with_the_frames_unchanged( Sample_Video $sample ): void {
		$clip = $sample->bytes();
		$this->assertTrue( Video_File::from_bytes( $clip )?->holds_position(), 'The made-up clip should say where.' );

		$cleaning = $this->clean( $clip );

		$this->assertTrue( $cleaning->cleaned(), "It should be cleaned, not refused ({$cleaning->refusal})." );
		$cleaned = $this->cleaned_bytes();
		$fixed   = static fn( float $degrees ): string => pack( 'N', (int) round( $degrees * 65536 ) & 0xFFFFFFFF );
		foreach ( array( '12.3456', '045.6789', '-45.6789', 'GPSLatitude', $fixed( Sample_Video::LATITUDE ), $fixed( Sample_Video::LONGITUDE ) ) as $position ) {
			$this->assertStringNotContainsString( $position, $cleaned, 'No position should be left anywhere in the file.' );
		}
		$this->assertSame( strlen( $clip ), strlen( $cleaned ), 'Nothing moves.' );
		$this->assertSame( Sample_Video::frames( $clip ), Sample_Video::frames( $cleaned ), 'The frames are as they were.' );
		$this->assertSame( array( 'vide', 'soun' ), array_column( (array) Video_File::from_file( $this->path )?->tracks, 'kind' ), 'Both tracks are kept.' );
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

		return array(
			'not an MP4 or QuickTime file (WebM)'     => array( "\x1A\x45\xDF\xA3" . str_repeat( "\0", 60 ), Video_Cleaner::NOT_MP4 ),
			'a trailer after the last box'            => array( $skeleton->bytes() . 'a made-up camera\'s trailer', Video_Cleaner::LOOSE_BYTES ),
			'a few bytes after the last box'          => array( $skeleton->bytes() . 'tail', Video_Cleaner::LOOSE_BYTES ),
			'a file cut off'                          => array( substr( $skeleton->bytes(), 0, -10 ), Video_Cleaner::LOOSE_BYTES ),
			'a box in the movie running past its end' => array( $overrun, Video_Cleaner::LOOSE_BYTES ),
			'a fragment (moof)'                       => array( ( clone $skeleton )->with_box( 'moof', '' )->bytes(), Video_Cleaner::FRAGMENTED ),
			'a fragments index (sidx)'                => array( ( clone $skeleton )->with_box( 'sidx', '' )->bytes(), Video_Cleaner::FRAGMENTED ),
			'a fragmented movie (mvex)'               => array( ( clone $skeleton )->with_in_movie( 'mvex', '' )->bytes(), Video_Cleaner::FRAGMENTED ),
			'a compressed description (cmov)'         => array( ( clone $skeleton )->with_in_movie( 'cmov', '' )->bytes(), Video_Cleaner::COMPRESSED ),
			'no movie'                                => array( "\0\0\0\x18ftypisom\0\0\0\0isommp41\0\0\0\x10mdatframes..", Video_Cleaner::NOT_ONE_MOVIE ),
			'two movies'                              => array( ( clone $skeleton )->with_box( 'moov', $mvhd )->bytes(), Video_Cleaner::NOT_ONE_MOVIE ),
			'no picture track'                        => array( Sample_Video::skeleton( '', 'mp4a' )->at()->bytes(), Video_Cleaner::NO_PICTURE ),
			'the picture\'s data in another file'     => array( ( clone $skeleton )->stored_elsewhere()->bytes(), Video_Cleaner::ELSEWHERE ),
			'an MPEG-4 Part 2 picture'                => array( Sample_Video::skeleton( 'mp4v', 'mp4a' )->at()->bytes(), Video_Cleaner::PICTURE_CODEC ),
			'a ProRes picture'                        => array( Sample_Video::skeleton( 'apcn', 'lpcm', 'qt' )->bytes(), Video_Cleaner::PICTURE_CODEC ),
			'a metadata track, for now (mebx)'        => array( ( clone $skeleton )->with_track( 'meta', 'mebx' )->bytes(), Video_Cleaner::EXTRA_TRACKS ),
			'a second sound track, for now'           => array( ( clone $skeleton )->with_track( 'soun', 'mp4a' )->bytes(), Video_Cleaner::EXTRA_TRACKS ),
			'sound that isn\'t AAC, for now (PCM)'    => array( Sample_Video::skeleton( 'avc1', 'lpcm' )->bytes(), Video_Cleaner::EXTRA_TRACKS ),
			'a position in a box creel keeps'         => array( ( clone $skeleton )->with_in_movie( 'ctab', Sample_Video::ISO6709 )->bytes(), Video_Cleaner::CHECK_FAILED ),
			'a box of metadata in a sample entry'     => array( ( clone $skeleton )->with_in_sample_entry( 'uuid', 'made-up-camera--' . pack( 'NN', 809083, 4288020591 ) )->bytes(), Video_Cleaner::OUT_OF_REACH ),
			'user data in a box creel doesn\'t open'  => array( ( clone $skeleton )->with_in_movie( 'tapt', pack( 'N', 8 + 12 ) . 'udtamade-up data' )->bytes(), Video_Cleaner::OUT_OF_REACH ),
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
	 * The cleaned file's bytes.
	 */
	private function cleaned_bytes(): string {
		clearstatcache( true, $this->path );

		return (string) file_get_contents( $this->path );
	}
}
