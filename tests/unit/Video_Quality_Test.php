<?php
/**
 * Tests for the limits a video's web version keeps to.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Video_Format;
use Creel\Video_Quality;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * A web version is H.264 in 8-bit 4:2:0 at normal range, at most 1080p at about 6 Mbit/s (or 720p
 * at about 3 Mbit/s), at most 30 frames a second, with AAC sound. A clip already within them is
 * kept as it is.
 */
final class Video_Quality_Test extends TestCase {

	public function test_1080p_is_the_quality_unless_720p_is_named(): void {
		$this->assertSame( array( 1920, 1080, 6000000 ), self::limits( new Video_Quality() ) );
		$this->assertSame( array( 1280, 720, 3000000 ), self::limits( new Video_Quality( '720p' ) ) );
		$this->assertSame( '1080p', ( new Video_Quality( '4k' ) )->name, 'A quality creel doesn\'t know is 1080p.' );
	}

	public function test_an_h264_clip_within_the_limits_fits_held_either_way(): void {
		$quality = new Video_Quality();

		$this->assertTrue( $quality->fits( self::clip() ) );
		$this->assertTrue( $quality->fits( self::clip( width: 1080, height: 1920 ) ) );
		$this->assertTrue( $quality->fits( self::clip( pixel_format: 'yuvj420p' ) ) );
		$this->assertTrue( $quality->fits( self::clip( audio_codec: '' ) ), 'A clip with no sound fits.' );
		$this->assertTrue( $quality->fits( self::clip( frame_rate: 29.97 ) ) );
	}

	public function test_a_clip_fits_with_a_little_over_its_bitrate_for_sound_and_slack(): void {
		$quality = new Video_Quality();

		$this->assertTrue( $quality->fits( self::clip( bitrate: 6740000 ) ) );
		$this->assertFalse( $quality->fits( self::clip( bitrate: 6800000 ) ) );
		$this->assertFalse( $quality->fits( self::clip( bitrate: 0 ) ), 'A clip whose bitrate isn\'t known is remade.' );
	}

	public function test_a_clip_over_the_720p_limits_doesnt_fit_720p(): void {
		$quality = new Video_Quality( Video_Quality::HD );

		$this->assertFalse( $quality->fits( self::clip() ) );
		$this->assertFalse( $quality->fits( self::clip( width: 1280, height: 720, bitrate: 3600000 ) ) );
		$this->assertTrue( $quality->fits( self::clip( width: 720, height: 1280, bitrate: 3000000 ) ) );
	}

	/**
	 * Clips that don't fit 1080p, and why.
	 *
	 * @return array<string, array{0: Video_Format}>
	 */
	public static function clips_that_dont_fit(): array {
		return array(
			'HEVC'            => array( self::clip( video_codec: 'hevc' ) ),
			'10-bit'          => array( self::clip( pixel_format: 'yuv420p10le' ) ),
			'4:2:2'           => array( self::clip( pixel_format: 'yuv422p' ) ),
			'HLG'             => array( self::clip( transfer: 'arib-std-b67' ) ),
			'PQ'              => array( self::clip( transfer: 'smpte2084' ) ),
			'4K'              => array( self::clip( width: 3840, height: 2160 ) ),
			'1080 wide, tall' => array( self::clip( width: 1080, height: 2400 ) ),
			'60 fps'          => array( self::clip( frame_rate: 60.0 ) ),
			'no frame rate'   => array( self::clip( frame_rate: 0.0 ) ),
			'AC-3 sound'      => array( self::clip( audio_codec: 'ac3' ) ),
			'Opus sound'      => array( self::clip( audio_codec: 'opus' ) ),
		);
	}

	/**
	 * A clip made otherwise than a web version is remade.
	 *
	 * @dataProvider clips_that_dont_fit
	 *
	 * @param Video_Format $clip A clip.
	 */
	public function test_a_clip_otherwise_made_doesnt_fit( Video_Format $clip ): void {
		$this->assertFalse( ( new Video_Quality() )->fits( $clip ) );
	}

	public function test_a_fast_frame_rate_is_halved_until_its_at_most_30(): void {
		$this->assertSame( 30.0, Video_Quality::frame_rate_for( 60.0 ) );
		$this->assertSame( 25.0, Video_Quality::frame_rate_for( 50.0 ) );
		$this->assertSame( 30.0, Video_Quality::frame_rate_for( 120.0 ) );
		$this->assertSame( 30.0, Video_Quality::frame_rate_for( 240.0 ) );
		$this->assertEqualsWithDelta( 29.97, Video_Quality::frame_rate_for( 59.94 ), 0.001 );
		$this->assertSame( 29.97, Video_Quality::frame_rate_for( 29.97 ) );
		$this->assertSame( 24.0, Video_Quality::frame_rate_for( 24.0 ) );
	}

	/**
	 * A quality's limits.
	 *
	 * @param Video_Quality $quality The quality.
	 * @return array{0: int, 1: int, 2: int} Its longest and shortest sides and its bitrate.
	 */
	private static function limits( Video_Quality $quality ): array {
		return array( $quality->longest_side(), $quality->shortest_side(), $quality->bitrate() );
	}

	/**
	 * A clip, by default an SDR H.264 phone clip at 1080p, 30 fps and 6 Mbit/s with AAC sound.
	 *
	 * @param string $video_codec  The picture's codec.
	 * @param string $pixel_format Its pixel format.
	 * @param string $transfer     Its transfer.
	 * @param int    $width        Its width.
	 * @param int    $height       Its height.
	 * @param float  $frame_rate   Its frame rate.
	 * @param int    $bitrate      The file's bitrate.
	 * @param string $audio_codec  The sound's codec, or '' for none.
	 * @return Video_Format The clip's format.
	 */
	private static function clip(
		string $video_codec = 'h264',
		string $pixel_format = 'yuv420p',
		string $transfer = 'bt709',
		int $width = 1920,
		int $height = 1080,
		float $frame_rate = 30.0,
		int $bitrate = 6100000,
		string $audio_codec = 'aac',
	): Video_Format {
		return new Video_Format(
			video_codec: $video_codec,
			pixel_format: $pixel_format,
			matrix: 'bt709',
			primaries: 'bt709',
			transfer: $transfer,
			width: $width,
			height: $height,
			frame_rate: $frame_rate,
			bitrate: $bitrate,
			length: 10.0,
			audio_codec: $audio_codec,
		);
	}
}
