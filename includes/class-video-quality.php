<?php
/**
 * Video_Quality class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * The limits of videos' web versions, as Settings › creel › Videos sets them: 1080p at about
 * 6 Mbit/s, or 720p at about 3 Mbit/s. Either way a web version is an H.264 picture in 8-bit 4:2:0
 * at normal range, at 30 frames a second at most, with AAC sound at 128 kbit/s: what every
 * browser plays. A clip already within the limits is its own web version.
 *
 * This works on what ffmpeg reports of a clip alone, with no WordPress, so it's tested on its own.
 */
final class Video_Quality {

	/**
	 * The qualities, as the setting holds them. 1080p is a fresh install's.
	 */
	public const FULL_HD   = '1080p';
	public const HD        = '720p';
	public const QUALITIES = array( self::FULL_HD, self::HD );

	/**
	 * The most frames a second a web version has. A clip with more is halved until it's within
	 * this, so 60 becomes 30 and 50 becomes 25.
	 */
	public const MOST_FRAMES_A_SECOND = 30;

	/**
	 * The web version's sound, in bits a second.
	 */
	public const AUDIO_BITRATE = 128000;

	/**
	 * How far over the most frames a second a clip may be and still count as within it, as phones'
	 * clips at 30 run a little fast or slow.
	 */
	private const FRAME_RATE_SLACK = 1.0;

	/**
	 * How far over its bitrate a clip may be and still count as within it, as a share: the bitrates
	 * are about, and the file's includes its sound.
	 */
	private const BITRATE_SLACK = 0.1;

	/**
	 * Each quality's longest side, shortest side, and picture's bitrate in bits a second.
	 */
	private const LIMITS = array(
		self::FULL_HD => array( 1920, 1080, 6000000 ),
		self::HD      => array( 1280, 720, 3000000 ),
	);

	/**
	 * The picture's codecs and pixel formats a clip may keep: 8-bit 4:2:0 H.264.
	 */
	private const KEPT_PICTURES = array( 'yuv420p', 'yuvj420p' );

	/**
	 * The quality, one of QUALITIES.
	 *
	 * @var string
	 */
	public readonly string $name;

	/**
	 * Holds a quality.
	 *
	 * @param string $name One of QUALITIES; anything else is taken as FULL_HD.
	 */
	public function __construct( string $name = self::FULL_HD ) {
		$this->name = in_array( $name, self::QUALITIES, true ) ? $name : self::FULL_HD;
	}

	/**
	 * The longest side a web version's picture may have, in pixels.
	 */
	public function longest_side(): int {
		return self::LIMITS[ $this->name ][0];
	}

	/**
	 * The shortest side a web version's picture may have, in pixels.
	 */
	public function shortest_side(): int {
		return self::LIMITS[ $this->name ][1];
	}

	/**
	 * About how many bits a second a web version's picture takes.
	 */
	public function bitrate(): int {
		return self::LIMITS[ $this->name ][2];
	}

	/**
	 * Whether a clip is within the limits as it is, so it's its own web version: an 8-bit 4:2:0
	 * H.264 picture in normal range, no bigger than this quality, at 30 frames a second at most and
	 * about this quality's bitrate, with AAC sound or none.
	 *
	 * @param Video_Format $format What the clip is made of.
	 */
	public function fits( Video_Format $format ): bool {
		return 'h264' === $format->video_codec
			&& in_array( $format->pixel_format, self::KEPT_PICTURES, true )
			&& ! $format->is_hdr()
			&& $this->holds_size_of( $format )
			&& $format->frame_rate > 0
			&& self::frame_rate_for( $format->frame_rate ) === $format->frame_rate
			&& $format->bitrate > 0
			&& $format->bitrate <= ( $this->bitrate() + self::AUDIO_BITRATE ) * ( 1 + self::BITRATE_SLACK )
			&& in_array( $format->audio_codec, array( '', 'aac' ), true );
	}

	/**
	 * Whether a picture is within the quality's sides, held either way.
	 *
	 * @param Video_Format $format What the clip is made of.
	 */
	public function holds_size_of( Video_Format $format ): bool {
		return max( $format->width, $format->height ) <= $this->longest_side()
			&& min( $format->width, $format->height ) <= $this->shortest_side();
	}

	/**
	 * The frame rate a clip's web version has: the clip's, halved until it's 30 or fewer.
	 *
	 * @param float $frame_rate The clip's frames a second.
	 */
	public static function frame_rate_for( float $frame_rate ): float {
		while ( $frame_rate > self::MOST_FRAMES_A_SECOND + self::FRAME_RATE_SLACK ) {
			$frame_rate /= 2;
		}

		return $frame_rate;
	}
}
