<?php
/**
 * Video_Format class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * What a clip is made of, as ffmpeg reports it when asked to read the file (ffmpeg -i): the codec,
 * pixel format, colours, size and frame rate of its first video stream, its bitrate and length, and
 * the codec of its first audio stream. creel stores clips with one of each at most, and which audio
 * stream it keeps is read from the report too (see kept_sound()).
 *
 * The report is read rather than the file's boxes, as ffmpeg also reads what the picture's
 * own stream says (such as an HDR clip's colours). This reads text alone, with no WordPress, so
 * it's tested on its own.
 */
final class Video_Format {

	/**
	 * The transfer characteristics of HDR video, as ffmpeg names them: PQ (HDR10, HDR10+, Dolby
	 * Vision) and HLG (as iPhones record).
	 */
	private const HDR_TRANSFERS = array( 'smpte2084', 'arib-std-b67' );

	/**
	 * What a pixel format's parentheses hold besides colours: the range and the field order.
	 */
	private const NOT_COLOURS = '/^(tv|pc|progressive|top first|bottom first|top coded first \(swapped\)|bottom coded first \(swapped\))$/';

	/**
	 * Holds what a clip is made of.
	 *
	 * @param string $video_codec   Its picture's codec, as ffmpeg names it, such as h264 or hevc.
	 * @param string $pixel_format  Its pixel format, such as yuv420p or yuv420p10le.
	 * @param string $matrix        Its colour matrix, such as bt709 or bt2020nc, or '' if it doesn't say.
	 * @param string $primaries     Its colour primaries, such as bt709 or bt2020, or ''.
	 * @param string $transfer      Its transfer characteristics, such as bt709, smpte2084 or
	 *                              arib-std-b67, or ''.
	 * @param int    $width         Its frames' width, in pixels, before any rotation it's shown at.
	 * @param int    $height        Its frames' height, likewise.
	 * @param float  $frame_rate    Its frames a second, on average, or 0.0 if it doesn't say.
	 * @param int    $bitrate       The whole file's bits a second, or 0 if it doesn't say.
	 * @param float  $length        How long it is, in seconds, or 0.0 if it doesn't say.
	 * @param string $audio_codec   Its sound's codec, such as aac, or '' for none.
	 */
	public function __construct(
		public readonly string $video_codec,
		public readonly string $pixel_format,
		public readonly string $matrix,
		public readonly string $primaries,
		public readonly string $transfer,
		public readonly int $width,
		public readonly int $height,
		public readonly float $frame_rate,
		public readonly int $bitrate,
		public readonly float $length,
		public readonly string $audio_codec,
	) {}

	/**
	 * Reads what ffmpeg says of a clip when asked to read it.
	 *
	 * @param string $report What ffmpeg wrote, at its info log level.
	 * @return self|null What the clip is made of, or null if ffmpeg found no picture in it.
	 */
	public static function from_report( string $report ): ?self {
		$video = self::stream( $report, 'Video' );
		if ( null === $video || ! preg_match( '/^(\w+)[^,]*,\s*([a-z0-9_]+)(?:\((.*?)\))?,/', $video, $parts ) ) {
			return null;
		}
		list( , $codec, $pixel_format )        = $parts;
		list( $matrix, $primaries, $transfer ) = self::colours( $parts[3] ?? '' );
		if ( ! preg_match( '/,\s*(\d{2,5})x(\d{2,5})\b/', $video, $size ) ) {
			return null;
		}
		$frame_rate = preg_match( '/,\s*(\d+(?:\.\d+)?)\s+fps\b/', $video, $rate ) || preg_match( '/,\s*(\d+(?:\.\d+)?)\s+tbr\b/', $video, $rate ) ? (float) $rate[1] : 0.0;
		$bitrate    = preg_match( '/^\s*Duration:.*?\bbitrate:\s*(\d+)\s*kb\/s/m', $report, $kbits ) ? 1000 * (int) $kbits[1] : 0;
		$length     = preg_match( '/^\s*Duration:\s*(\d+):(\d{2}):(\d{2}(?:\.\d+)?)/m', $report, $time ) ? 3600 * (int) $time[1] + 60 * (int) $time[2] + (float) $time[3] : 0.0;
		$audio      = self::stream( $report, 'Audio' );

		return new self(
			video_codec: $codec,
			pixel_format: $pixel_format,
			matrix: $matrix,
			primaries: $primaries,
			transfer: $transfer,
			width: (int) $size[1],
			height: (int) $size[2],
			frame_rate: $frame_rate,
			bitrate: $bitrate,
			length: $length,
			audio_codec: null !== $audio && preg_match( '/^(\w+)/', $audio, $audio_codec ) ? $audio_codec[1] : '',
		);
	}

	/**
	 * Which of a clip's sound tracks creel keeps when it rewraps the clip: the first AAC one, which
	 * browsers play (an iPhone's Spatial Audio clip has an APAC one too, which they don't), or else
	 * the first, which a web version makes AAC of.
	 *
	 * @param string $report What ffmpeg wrote, at its info log level.
	 * @return int The track, counting the clip's sound tracks alone from 0, as ffmpeg's -map 0:a:N
	 *             does: 0 if it has no AAC one, or no sound.
	 */
	public static function kept_sound( string $report ): int {
		foreach ( self::streams( $report, 'Audio' ) as $track => $stream ) {
			if ( preg_match( '/^aac\b/', $stream ) ) {
				return $track;
			}
		}

		return 0;
	}

	/**
	 * Whether the picture is HDR: its transfer is PQ or HLG.
	 */
	public function is_hdr(): bool {
		return in_array( $this->transfer, self::HDR_TRANSFERS, true );
	}

	/**
	 * What ffmpeg says of the first stream of a kind in the file it read, after the kind: for a
	 * picture, not one that's only a cover picture.
	 *
	 * @param string $report What ffmpeg wrote.
	 * @param string $kind   Video or Audio.
	 * @return string|null Such as "h264 (High) (avc1 / 0x31637661), yuv420p(tv, bt709), …", or null
	 *                     if there's none.
	 */
	private static function stream( string $report, string $kind ): ?string {
		foreach ( self::streams( $report, $kind ) as $stream ) {
			if ( ! str_contains( $stream, '(attached pic)' ) ) {
				return $stream;
			}
		}

		return null;
	}

	/**
	 * What ffmpeg says of each stream of a kind in the file it read, after the kind, in the file's
	 * order.
	 *
	 * @param string $report What ffmpeg wrote.
	 * @param string $kind   Video or Audio.
	 * @return string[] Each stream's description, counting the kind's streams alone from 0.
	 */
	private static function streams( string $report, string $kind ): array {
		preg_match_all( '/^\s*Stream #0:(\d+)\S*: ' . $kind . ': (.+)$/m', $report, $streams, PREG_SET_ORDER );
		// A stream in two programs (in an MPEG transport stream) is listed under each.
		$described = array();
		foreach ( $streams as list( , $stream, $description ) ) {
			$described[ (int) $stream ] = trim( $description );
		}
		ksort( $described );

		return array_values( $described );
	}

	/**
	 * The colours named in a pixel format's parentheses, such as "tv, bt2020nc/bt2020/smpte2084,
	 * progressive", or "tv, bt709" when all three are the same. ffmpeg leaves out those it doesn't
	 * know, or names them unknown.
	 *
	 * @param string $described What the parentheses hold.
	 * @return array{0: string, 1: string, 2: string} The matrix, primaries and transfer, each ''
	 *                                                where the file doesn't say.
	 */
	private static function colours( string $described ): array {
		foreach ( array_map( 'trim', explode( ',', $described ) ) as $part ) {
			if ( '' === $part || preg_match( self::NOT_COLOURS, $part ) ) {
				continue;
			}
			$named = explode( '/', $part );
			$named = 3 === count( $named ) ? $named : array( $part, $part, $part );

			return array_map( static fn( string $name ): string => 'unknown' === $name ? '' : $name, $named );
		}

		return array( '', '', '' );
	}
}
