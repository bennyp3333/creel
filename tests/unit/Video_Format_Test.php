<?php
/**
 * Tests for what creel reads from ffmpeg's report on a clip.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Video_Format;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Before making a web version, creel asks ffmpeg to read the clip and reads what it says: the
 * picture's codec, pixel format, colours, size and frame rate, the file's bitrate and length, and
 * the sound's codec. The reports here are made up, in the shape ffmpeg writes them.
 */
final class Video_Format_Test extends TestCase {

	public function test_a_phones_h264_clip_says_what_its_made_of(): void {
		$format = Video_Format::from_report(
			self::report(
				'  Duration: 00:01:02.50, start: 0.000000, bitrate: 16123 kb/s',
				'  Stream #0:0[0x1](eng): Video: h264 (High) (avc1 / 0x31637661), yuv420p(tv, bt709, progressive), 1920x1080 [SAR 1:1 DAR 16:9], 15992 kb/s, 29.97 fps, 29.97 tbr, 600 tbn (default)',
				'  Stream #0:1[0x2](eng): Audio: aac (LC) (mp4a / 0x6134706D), 48000 Hz, stereo, fltp, 125 kb/s (default)'
			)
		);

		$this->assertNotNull( $format );
		$this->assertSame( 'h264', $format->video_codec );
		$this->assertSame( 'yuv420p', $format->pixel_format );
		$this->assertSame( array( 'bt709', 'bt709', 'bt709' ), array( $format->matrix, $format->primaries, $format->transfer ) );
		$this->assertSame( array( 1920, 1080 ), array( $format->width, $format->height ) );
		$this->assertSame( 29.97, $format->frame_rate );
		$this->assertSame( 16123000, $format->bitrate );
		$this->assertSame( 62.5, $format->length );
		$this->assertSame( 'aac', $format->audio_codec );
		$this->assertFalse( $format->is_hdr() );
	}

	public function test_an_hlg_clip_is_hdr_and_says_its_three_colours(): void {
		$format = Video_Format::from_report(
			self::report(
				'  Duration: 00:00:05.02, start: 0.000000, bitrate: 9862 kb/s',
				'  Stream #0:0[0x1](und): Video: hevc (Main 10) (hvc1 / 0x31637668), yuv420p10le(tv, bt2020nc/bt2020/arib-std-b67), 3840x2160, 9550 kb/s, 60 fps, 60 tbr, 600 tbn (default)',
				'  Stream #0:1[0x2](und): Audio: aac (LC) (mp4a / 0x6134706D), 44100 Hz, stereo, fltp, 165 kb/s (default)'
			)
		);

		$this->assertSame( 'hevc', $format?->video_codec );
		$this->assertSame( 'yuv420p10le', $format?->pixel_format );
		$this->assertSame( array( 'bt2020nc', 'bt2020', 'arib-std-b67' ), array( $format?->matrix, $format?->primaries, $format?->transfer ) );
		$this->assertSame( array( 3840, 2160 ), array( $format?->width, $format?->height ) );
		$this->assertSame( 60.0, $format?->frame_rate );
		$this->assertTrue( $format?->is_hdr() );
	}

	public function test_a_pq_clip_is_hdr(): void {
		$format = Video_Format::from_report(
			self::report(
				'  Duration: 00:00:01.00, start: 0.000000, bitrate: 900 kb/s',
				'  Stream #0:0[0x1](und): Video: hevc (Main 10) (hev1 / 0x31766568), yuv420p10le(tv, bt2020nc/bt2020/smpte2084), 1920x1080, 850 kb/s, 25 fps, 25 tbr, 12800 tbn (default)'
			)
		);

		$this->assertSame( 'smpte2084', $format?->transfer );
		$this->assertTrue( $format?->is_hdr() );
	}

	public function test_colours_it_doesnt_know_are_none_and_a_clip_with_no_sound_has_no_audio_codec(): void {
		$format = Video_Format::from_report(
			self::report(
				'  Duration: 00:00:03.00, start: 0.000000, bitrate: 300 kb/s',
				'  Stream #0:0[0x1](und): Video: mpeg4 (Simple Profile) (mp4v / 0x7634706D), yuv420p(tv, unknown/bt470bg/unknown, progressive), 640x480 [SAR 1:1 DAR 4:3], 295 kb/s, 30 fps, 30 tbr, 15360 tbn (default)'
			)
		);

		$this->assertSame( 'mpeg4', $format?->video_codec );
		$this->assertSame( array( '', 'bt470bg', '' ), array( $format?->matrix, $format?->primaries, $format?->transfer ) );
		$this->assertSame( '', $format?->audio_codec );
		$this->assertFalse( $format?->is_hdr() );
	}

	public function test_a_picture_that_names_no_colours_says_none(): void {
		$format = Video_Format::from_report(
			self::report(
				'  Duration: 00:00:01.00, start: 0.000000, bitrate: 41 kb/s',
				'  Stream #0:0[0x1](und): Video: h264 (High) (avc1 / 0x31637661), yuv420p(progressive), 160x90, 33 kb/s, 10 fps, 10 tbr, 10240 tbn (default)'
			)
		);

		$this->assertSame( 'yuv420p', $format?->pixel_format );
		$this->assertSame( array( '', '', '' ), array( $format?->matrix, $format?->primaries, $format?->transfer ) );
		$this->assertSame( array( 160, 90 ), array( $format?->width, $format?->height ) );
	}

	public function test_a_cover_picture_isnt_the_clips_picture(): void {
		$format = Video_Format::from_report(
			self::report(
				'  Duration: 00:00:02.00, start: 0.000000, bitrate: 2100 kb/s',
				'  Stream #0:0[0x1](und): Video: mjpeg (Baseline), yuvj420p(pc, bt470bg/unknown/unknown), 320x240 [SAR 1:1 DAR 4:3], 90k tbr, 90k tbn (attached pic)',
				'  Stream #0:1[0x2](und): Video: h264 (Main) (avc1 / 0x31637661), yuv420p(tv, bt709, progressive), 1280x720, 2000 kb/s, 30 fps, 30 tbr, 15360 tbn (default)',
				'  Stream #0:2[0x3](und): Audio: ac3 (ac-3 / 0x332D6361), 48000 Hz, 5.1(side), fltp, 384 kb/s (default)'
			)
		);

		$this->assertSame( 'h264', $format?->video_codec );
		$this->assertSame( array( 1280, 720 ), array( $format?->width, $format?->height ) );
		$this->assertSame( 'ac3', $format?->audio_codec );
	}

	public function test_a_picture_with_no_frame_rate_takes_its_tbr_and_a_file_with_no_bitrate_or_length_has_none(): void {
		$format = Video_Format::from_report(
			self::report(
				'  Duration: N/A, start: 0.000000, bitrate: N/A',
				'  Stream #0:0: Video: vp9 (Profile 0), yuv420p(tv, bt709), 1280x720, SAR 1:1 DAR 16:9, 24 tbr, 1k tbn (default)'
			)
		);

		$this->assertSame( 'vp9', $format?->video_codec );
		$this->assertSame( 24.0, $format?->frame_rate );
		$this->assertSame( 0, $format?->bitrate );
		$this->assertSame( 0.0, $format?->length );
	}

	public function test_a_report_with_no_picture_says_nothing(): void {
		$this->assertNull(
			Video_Format::from_report(
				self::report(
					'  Duration: 00:00:04.00, start: 0.000000, bitrate: 129 kb/s',
					'  Stream #0:0[0x1](und): Audio: aac (LC) (mp4a / 0x6134706D), 48000 Hz, stereo, fltp, 128 kb/s (default)'
				)
			)
		);
		$this->assertNull( Video_Format::from_report( 'clip.mp4: Invalid data found when processing input' ) );
		$this->assertNull( Video_Format::from_report( '' ) );
	}

	public function test_the_sound_kept_is_the_first_aac_track_wherever_it_comes(): void {
		$video = '  Stream #0:0[0x1](und): Video: h264 (High) (avc1 / 0x31637661), yuv420p(tv, bt709, progressive), 1920x1080, 37895 kb/s, 30 fps, 30 tbr, 600 tbn (default)';
		$aac   = '  Stream #0:%d[0x2](und): Audio: aac (LC) (mp4a / 0x6134706D), 48000 Hz, stereo, fltp, 125 kb/s (default)';
		$apac  = '  Stream #0:%d[0x3](und): Audio: none (apac / 0x63617061), 48000 Hz, 4.0, 380 kb/s';
		$mebx  = '  Stream #0:%d[0x4](und): Data: none (mebx / 0x7862656D), 0 kb/s (default)';

		$aac_first  = self::report( '  Duration: 00:00:05.00, start: 0.000000, bitrate: 38000 kb/s', $video, sprintf( $aac, 1 ), sprintf( $apac, 2 ), sprintf( $mebx, 3 ) );
		$apac_first = self::report( '  Duration: 00:00:05.00, start: 0.000000, bitrate: 38000 kb/s', $video, sprintf( $mebx, 1 ), sprintf( $apac, 2 ), sprintf( $aac, 3 ) );

		$this->assertSame( 0, Video_Format::kept_sound( $aac_first ), 'An iPhone 16\'s Spatial Audio clip, as ffmpeg\'s ticket 11480 lists one.' );
		$this->assertSame( 1, Video_Format::kept_sound( $apac_first ), 'Counted among the sound tracks alone.' );
	}

	public function test_with_no_aac_sound_the_first_sound_track_is_kept(): void {
		$report = self::report(
			'  Duration: 00:00:05.00, start: 0.000000, bitrate: 9000 kb/s',
			'  Stream #0:0[0x1011]: Video: h264 (High) (HDMV / 0x564D4448), yuv420p(top first), 1440x1080, 29.97 fps, 59.94 tbr, 90k tbn',
			'  Stream #0:1[0x1100]: Audio: ac3 (AC-3 / 0x332D4341), 48000 Hz, stereo, fltp, 256 kb/s',
			'  Stream #0:2[0x1101]: Audio: pcm_bluray (HDMV / 0x564D4448), 48000 Hz, stereo, s16, 1536 kb/s'
		);

		$this->assertSame( 0, Video_Format::kept_sound( $report ) );
		$this->assertSame( 0, Video_Format::kept_sound( '' ), 'With no report, the first sound track if there\'s one.' );
	}

	public function test_a_stream_listed_under_two_programs_counts_once(): void {
		$report = self::report(
			'  Duration: 00:00:05.00, start: 0.000000, bitrate: 9000 kb/s',
			'  Program 1',
			'  Stream #0:0[0x1011]: Video: h264 (High) (HDMV / 0x564D4448), yuv420p(top first), 1440x1080, 29.97 fps, 59.94 tbr, 90k tbn',
			'  Stream #0:1[0x1100]: Audio: ac3 (AC-3 / 0x332D4341), 48000 Hz, stereo, fltp, 256 kb/s',
			'  Program 2',
			'  Stream #0:1[0x1100]: Audio: ac3 (AC-3 / 0x332D4341), 48000 Hz, stereo, fltp, 256 kb/s',
			'  Stream #0:2[0x1101]: Audio: aac (LC) ([15][0][0][0] / 0x000F), 48000 Hz, stereo, fltp, 128 kb/s'
		);

		$this->assertSame( 1, Video_Format::kept_sound( $report ) );
	}

	/**
	 * A report as ffmpeg writes it when asked only to read a clip.
	 *
	 * @param string $duration   The file's Duration line.
	 * @param string ...$streams Its stream lines.
	 * @return string The report.
	 */
	private static function report( string $duration, string ...$streams ): string {
		return implode(
			"\n",
			array(
				'ffmpeg version 7.1-full_build Copyright (c) 2000-2024 the FFmpeg developers',
				"Input #0, mov,mp4,m4a,3gp,3g2,mj2, from 'clip.mp4':",
				'  Metadata:',
				'    major_brand     : isom',
				$duration,
				...$streams,
				'At least one output file must be specified',
				'',
			)
		);
	}
}
