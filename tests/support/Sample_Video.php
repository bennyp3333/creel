<?php
/**
 * Sample_Video: made-up video clips for creel's tests.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

/**
 * Builds MP4 clips carrying what phones write into them: when recording ended, where it was made,
 * the phone, an iPhone's local creation date, a Samsung's UTC offset, and a rotation that turns
 * landscape frames upright.
 *
 * A clip() is real: ffmpeg encodes two seconds of a test pattern, 160 by 90, with two audio tracks
 * and a subtitle track whose text gives a position, as phones' extra tracks can. A skeleton() is
 * only the boxes creel reads, with no frames, for tests that run without ffmpeg. Either way the
 * metadata is written by this class after the boxes ffmpeg wrote, so it doesn't depend on what
 * each ffmpeg version writes. Positions are made up, out at sea.
 *
 * An encoded() clip is one second of a test pattern in the size, frame rate, codecs and range
 * asked for, with nothing from a phone, for the tests of what a web version is made of.
 */
final class Sample_Video {

	/**
	 * The made-up position's text, as phones write it, and the coordinates it holds.
	 */
	public const LATITUDE  = 12.3456;
	public const LONGITUDE = -45.6789;
	public const ISO6709   = '+12.3456-045.6789/';

	/**
	 * Seconds from 1904 (QuickTime's start of time) to 1970.
	 */
	private const SINCE_1904 = 2082844800;

	/**
	 * The encoded clip, once per run.
	 *
	 * @var string|null
	 */
	private static ?string $encoded = null;

	/**
	 * The clips made by encoded(), by how they were made, once per run.
	 *
	 * @var array<string, string>
	 */
	private static array $made = array();

	/**
	 * When recording ended, as seconds since 1970 in UTC, or null for none.
	 *
	 * @var int|null
	 */
	private ?int $recorded_until = null;

	/**
	 * The rotation to show the video at, in degrees clockwise.
	 *
	 * @var int
	 */
	private int $rotation = 0;

	/**
	 * The user data boxes to add (moov/udta), as bytes.
	 *
	 * @var string[]
	 */
	private array $user_data = array();

	/**
	 * The metadata keys to add (moov/meta), by name.
	 *
	 * @var array<string, string>
	 */
	private array $keys = array();

	/**
	 * Holds a clip's boxes.
	 *
	 * @param string $boxes The clip as ffmpeg (or skeleton()) wrote it, with moov last.
	 */
	private function __construct( private string $boxes ) {}

	/**
	 * A real two-second clip, with two audio tracks and a subtitle track that gives a position.
	 * Needs ffmpeg with libx264 on the path.
	 */
	public static function clip(): self {
		self::$encoded ??= self::encode();

		return new self( self::$encoded );
	}

	/**
	 * A real clip of a test pattern, a second long unless asked, made as asked, with one video track
	 * and one audio track at most and no metadata. Needs ffmpeg on the path.
	 *
	 * @param string $size    Its frames' width and height, such as 1920x1080.
	 * @param int    $rate    Its frame rate.
	 * @param string $video   ffmpeg's encoder for its picture, such as libx264 or mpeg4 (MPEG-4 Part 2).
	 * @param string $audio   ffmpeg's encoder for its sound, such as aac or ac3, or '' for no sound.
	 * @param bool   $hdr     Whether it says it's HDR: PQ (as HDR10) on BT.2020 colours.
	 * @param int    $seconds How long it is.
	 * @param bool   $noisy   Whether its picture is noise kept almost whole, for a high bitrate.
	 */
	public static function encoded( string $size = '160x90', int $rate = 10, string $video = 'libx264', string $audio = 'aac', bool $hdr = false, int $seconds = 1, bool $noisy = false ): self {
		$key = implode( '|', array( $size, $rate, $video, $audio, $hdr ? 'hdr' : 'sdr', $seconds, $noisy ? 'noisy' : 'clean' ) );
		if ( ! isset( self::$made[ $key ] ) ) {
			$command = array( '-f', 'lavfi', '-i', "testsrc=size={$size}:rate={$rate}:duration={$seconds}" );
			if ( '' !== $audio ) {
				array_push( $command, '-f', 'lavfi', '-i', "sine=frequency=440:duration={$seconds}", '-map', '0:v', '-map', '1:a', '-c:a', $audio );
			}
			$filters = array_filter(
				array(
					$noisy ? 'noise=alls=100:allf=t+u' : '',
					$hdr ? 'setparams=color_primaries=bt2020:color_trc=smpte2084:colorspace=bt2020nc' : '',
				)
			);
			if ( $filters ) {
				array_push( $command, '-vf', implode( ',', $filters ) );
			}
			// 4:2:0, as cameras record: libx264 would keep the test pattern's 4:4:4.
			array_push( $command, '-c:v', $video, '-pix_fmt', 'yuv420p' );
			if ( $noisy ) {
				array_push( $command, '-crf', '1' );
			}
			self::$made[ $key ] = self::run_ffmpeg( $command );
		}

		return new self( self::$made[ $key ] );
	}

	/**
	 * Only the boxes creel reads from a clip: a two-second movie with one video track, no frames.
	 */
	public static function skeleton(): self {
		$mvhd = self::full_box( 'mvhd', 0, pack( 'NNNN', 0, 0, 1000, 2000 ) . str_repeat( "\0", 80 ) );
		$tkhd = self::full_box( 'tkhd', 0, pack( 'NNNNN', 0, 0, 1, 0, 2000 ) . str_repeat( "\0", 16 ) . self::matrix( 0 ) . pack( 'NN', 160 << 16, 90 << 16 ) );
		$hdlr = self::full_box( 'hdlr', 0, pack( 'N', 0 ) . 'vide' . str_repeat( "\0", 12 ) . "VideoHandler\0" );
		$trak = self::box( 'trak', $tkhd . self::box( 'mdia', $hdlr ) );

		return new self( self::box( 'ftyp', 'isom' . pack( 'N', 512 ) . 'isomiso2mp41' ) . self::box( 'mdat', '' ) . self::box( 'moov', $mvhd . $trak ) );
	}

	/**
	 * Sets when recording ended, as phones write it (QuickTime's creation time, in UTC).
	 *
	 * @param string $utc Such as 2026-06-14T11:32:15Z.
	 */
	public function recorded_until( string $utc ): self {
		$this->recorded_until = ( new DateTimeImmutable( $utc ) )->getTimestamp();

		return $this;
	}

	/**
	 * Writes where it was made as Android phones do: an ISO 6709 text in the movie's user data.
	 *
	 * @param string $iso6709 The position, such as +12.3456-045.6789/.
	 */
	public function at( string $iso6709 = self::ISO6709 ): self {
		$this->user_data[] = self::box( "\xA9xyz", pack( 'nn', strlen( $iso6709 ), 0x15C7 ) . $iso6709 );

		return $this;
	}

	/**
	 * Writes where it was made as a 3GPP location box, in fixed-point degrees.
	 *
	 * @param float $latitude  Degrees north.
	 * @param float $longitude Degrees east.
	 */
	public function at_3gpp( float $latitude, float $longitude ): self {
		$fixed             = static fn( float $degrees ): string => pack( 'N', (int) round( $degrees * 65536 ) & 0xFFFFFFFF );
		$this->user_data[] = self::full_box( 'loci', 0, pack( 'n', 0x15C7 ) . "Made-up place\0\0" . $fixed( $longitude ) . $fixed( $latitude ) . $fixed( 0 ) . "earth\0\0" );

		return $this;
	}

	/**
	 * Writes the metadata an iPhone does: where, the local creation date and the phone.
	 *
	 * @param string $creation_date The local date and time recording started, with its offset,
	 *                              such as 2026-06-14T07:32:10-0400.
	 * @param string $iso6709       The position, or '' for none.
	 */
	public function as_iphone( string $creation_date, string $iso6709 = '+12.3456-045.6789+000.000/' ): self {
		$this->keys['com.apple.quicktime.creationdate'] = $creation_date;
		$this->keys['com.apple.quicktime.make']         = 'Made-up Phone Co';
		if ( '' !== $iso6709 ) {
			$this->keys['com.apple.quicktime.location.ISO6709'] = $iso6709;
		}

		return $this;
	}

	/**
	 * Writes the metadata a Samsung phone does besides its position: its UTC offset and Android's
	 * version.
	 *
	 * @param string $utc_offset Such as -0400.
	 */
	public function as_samsung( string $utc_offset ): self {
		$this->keys['com.android.version']            = '14';
		$this->keys['com.samsung.android.utc_offset'] = $utc_offset;

		return $this;
	}

	/**
	 * Sets the rotation the video is shown at, as phones do for portrait clips: the frames stay
	 * landscape and the video track's matrix turns them.
	 *
	 * @param int $degrees 90, 180 or 270, clockwise.
	 */
	public function turned( int $degrees ): self {
		$this->rotation = $degrees;

		return $this;
	}

	/**
	 * The clip's bytes.
	 */
	public function bytes(): string {
		$at   = $this->moov_at();
		$moov = substr( $this->boxes, $at + 8 );
		if ( null !== $this->recorded_until ) {
			$moov = $this->with_creation_time( $moov );
		}
		if ( $this->rotation ) {
			$moov = $this->with_rotation( $moov );
		}
		if ( $this->user_data ) {
			$moov .= self::box( 'udta', implode( '', $this->user_data ) );
		}
		if ( $this->keys ) {
			$moov .= $this->meta_box();
		}

		return substr( $this->boxes, 0, $at ) . self::box( 'moov', $moov );
	}

	/**
	 * Writes the clip into a folder.
	 *
	 * @param string $dir  The folder.
	 * @param string $name The file's name.
	 * @return string The file's path.
	 */
	public function save_in( string $dir, string $name ): string {
		$path = rtrim( $dir, '/\\' ) . '/' . $name;
		file_put_contents( $path, $this->bytes() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A test's own file.

		return $path;
	}

	/**
	 * Encodes the clip with ffmpeg, with no metadata of ffmpeg's own and moov last.
	 *
	 * @throws RuntimeException If ffmpeg can't make it.
	 */
	private static function encode(): string {
		// The subtitle track's text gives a position, as phones' timed metadata tracks can.
		return self::run_ffmpeg(
			array(
				'-f',
				'lavfi',
				'-i',
				'testsrc=size=160x90:rate=10:duration=2',
				'-f',
				'lavfi',
				'-i',
				'sine=frequency=440:duration=2',
				'-i',
				'{dir}/where.srt',
				'-map',
				'0:v',
				'-map',
				'1:a',
				'-map',
				'1:a',
				'-map',
				'2:s',
				'-c:v',
				'libx264',
				'-pix_fmt',
				'yuv420p',
				'-c:a',
				'aac',
				'-c:s',
				'mov_text',
			),
			array( 'where.srt' => "1\n00:00:00,000 --> 00:00:02,000\n" . self::ISO6709 . " Made-up subtitle\n" )
		);
	}

	/**
	 * Has ffmpeg write a clip, as an MP4 with no metadata of ffmpeg's own and moov last.
	 *
	 * @param string[]              $arguments What to tell ffmpeg before the clip's name. {dir} is
	 *                                         the folder the files are in.
	 * @param array<string, string> $files     Files ffmpeg reads, by name, with their contents.
	 * @return string The clip's bytes.
	 * @throws RuntimeException If ffmpeg can't make it.
	 */
	private static function run_ffmpeg( array $arguments, array $files = array() ): string {
		$dir = sys_get_temp_dir() . '/creel-sample-video-' . bin2hex( random_bytes( 4 ) );
		mkdir( $dir );
		foreach ( $files as $name => $contents ) {
			file_put_contents( "{$dir}/{$name}", $contents ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A test's own file.
		}
		$command = array(
			'ffmpeg',
			'-nostdin',
			'-hide_banner',
			'-loglevel',
			'error',
			...str_replace( '{dir}', $dir, $arguments ),
			'-map_metadata',
			'-1',
			'-fflags',
			'+bitexact',
			'-f',
			'mp4',
			"{$dir}/clip.mp4",
		);
		$process = proc_open( $command, array( array( 'pipe', 'r' ), array( 'pipe', 'w' ), array( 'pipe', 'w' ) ), $pipes ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open -- ffmpeg encodes the sample.
		if ( ! is_resource( $process ) ) {
			throw new RuntimeException( 'ffmpeg couldn\'t be run to make the sample clip.' );
		}
		fclose( $pipes[0] );
		stream_get_contents( $pipes[1] );
		$errors = stream_get_contents( $pipes[2] );
		fclose( $pipes[1] );
		fclose( $pipes[2] );
		$status = proc_close( $process );
		$clip   = is_file( "{$dir}/clip.mp4" ) ? (string) file_get_contents( "{$dir}/clip.mp4" ) : '';
		array_map( 'unlink', (array) glob( "{$dir}/*" ) );
		rmdir( $dir );
		if ( 0 !== $status || '' === $clip ) {
			throw new RuntimeException( "ffmpeg couldn't make the sample clip: {$errors}" );
		}

		return $clip;
	}

	/**
	 * Where the moov box starts: it must be the last box.
	 *
	 * @throws LogicException If it isn't, or there's none.
	 */
	private function moov_at(): int {
		$length = strlen( $this->boxes );
		for ( $at = 0; $at + 8 <= $length; $at += $size ) {
			$size = unpack( 'N', substr( $this->boxes, $at, 4 ) )[1];
			if ( 'moov' === substr( $this->boxes, $at + 4, 4 ) ) {
				if ( $length !== $at + $size ) {
					throw new LogicException( 'The sample\'s moov box must come last.' );
				}
				return $at;
			}
			if ( $size < 8 ) {
				break;
			}
		}
		throw new LogicException( 'The sample has no moov box.' );
	}

	/**
	 * The moov box's contents with the movie's creation time set.
	 *
	 * @param string $moov The moov box's contents.
	 * @throws LogicException If the movie's header isn't version 0.
	 */
	private function with_creation_time( string $moov ): string {
		$at = self::child_at( $moov, 'mvhd' );
		if ( 0 !== ord( $moov[ $at + 8 ] ) ) {
			throw new LogicException( 'The sample\'s mvhd box must be version 0.' );
		}

		return substr_replace( $moov, pack( 'N', $this->recorded_until + self::SINCE_1904 ), $at + 12, 4 );
	}

	/**
	 * The moov box's contents with the video track's matrix turning it.
	 *
	 * @param string $moov The moov box's contents.
	 * @throws LogicException If there's no video track, or its header isn't version 0.
	 */
	private function with_rotation( string $moov ): string {
		$length = strlen( $moov );
		for ( $at = 0; $at + 8 <= $length; $at += $size ) {
			$size = unpack( 'N', substr( $moov, $at, 4 ) )[1];
			if ( 'trak' === substr( $moov, $at + 4, 4 ) && str_contains( substr( $moov, $at, $size ), 'vide' ) ) {
				$tkhd = $at + 8 + self::child_at( substr( $moov, $at + 8, $size - 8 ), 'tkhd' );
				if ( 0 !== ord( $moov[ $tkhd + 8 ] ) ) {
					throw new LogicException( 'The sample\'s tkhd box must be version 0.' );
				}
				return substr_replace( $moov, self::matrix( $this->rotation ), $tkhd + 8 + 40, 36 );
			}
		}
		throw new LogicException( 'The sample has no video track.' );
	}

	/**
	 * A track matrix turning a video clockwise, as QuickTime writes it.
	 *
	 * @param int $degrees 0, 90, 180 or 270.
	 */
	private static function matrix( int $degrees ): string {
		$one                   = 0x00010000;
		$minus                 = 0xFFFF0000;
		list( $a, $b, $c, $d ) = match ( $degrees ) {
			90      => array( 0, $one, $minus, 0 ),
			180     => array( $minus, 0, 0, $minus ),
			270     => array( 0, $minus, $one, 0 ),
			default => array( $one, 0, 0, $one ),
		};

		return pack( 'NNNNNNNNN', $a, $b, 0, $c, $d, 0, 0, 0, 0x40000000 );
	}

	/**
	 * A QuickTime metadata box of keys and their text values, as iPhones and Android phones write
	 * in the movie (with no version and flags, as QuickTime's is).
	 */
	private function meta_box(): string {
		$hdlr  = self::full_box( 'hdlr', 0, pack( 'N', 0 ) . 'mdta' . str_repeat( "\0", 12 ) . "\0" );
		$keys  = pack( 'N', count( $this->keys ) );
		$items = '';
		$index = 0;
		foreach ( $this->keys as $key => $value ) {
			$keys  .= pack( 'N', 8 + strlen( $key ) ) . 'mdta' . $key;
			$items .= self::box( pack( 'N', ++$index ), self::box( 'data', pack( 'NN', 1, 0 ) . $value ) );
		}

		return self::box( 'meta', $hdlr . self::full_box( 'keys', 0, $keys ) . self::box( 'ilst', $items ) );
	}

	/**
	 * Where a child box starts among boxes.
	 *
	 * @param string $boxes The boxes.
	 * @param string $type  The child's type.
	 * @throws LogicException If there's none.
	 */
	private static function child_at( string $boxes, string $type ): int {
		$length = strlen( $boxes );
		for ( $at = 0; $at + 8 <= $length; $at += $size ) {
			$size = unpack( 'N', substr( $boxes, $at, 4 ) )[1];
			if ( substr( $boxes, $at + 4, 4 ) === $type ) {
				return $at;
			}
			if ( $size < 8 ) {
				break;
			}
		}
		throw new LogicException( "The sample has no {$type} box." );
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

	/**
	 * A full box: a box whose contents start with a version and flags.
	 *
	 * @param string $type     Its type.
	 * @param int    $version  Its version.
	 * @param string $contents Its contents after the version and flags.
	 */
	private static function full_box( string $type, int $version, string $contents ): string {
		return self::box( $type, pack( 'N', $version << 24 ) . $contents );
	}
}
