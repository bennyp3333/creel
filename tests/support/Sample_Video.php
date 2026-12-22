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
 * only the boxes creel reads, with a made-up frame for each track, for tests that run without
 * ffmpeg. It can gain the other places cameras hide a position: telemetry tracks (a GoPro's, a
 * DJI drone's, an iPhone's), free space, and bytes among the frames no track points at. Either way
 * the metadata is written by this class after the boxes ffmpeg wrote, so it doesn't depend on what
 * each ffmpeg version writes. Positions are made up, out at sea.
 *
 * An encoded() clip is one second of a test pattern in the size, frame rate, codecs and range
 * asked for, with nothing from a phone, for the tests of what a web version is made of.
 *
 * An AVCHD camcorder writes where it was inside its H.264 picture: in a metadata pack (MDPM) among
 * each frame's SEI units (as unregistered user data). A camcorder_clip() made by ffmpeg, or a
 * skeleton() with a camcorder_frame(), holds one, giving the made-up position as text where a
 * camcorder writes numbers, so tests can look for it.
 */
final class Sample_Video {

	/**
	 * The made-up position's text, as phones write it, and the coordinates it holds.
	 */
	public const LATITUDE  = 12.3456;
	public const LONGITUDE = -45.6789;
	public const ISO6709   = '+12.3456-045.6789/';

	/**
	 * The UUID an AVCHD camcorder's metadata pack starts with, among a frame's SEI units (ExifTool's
	 * H264 MDPM tags: 17ee8c60f84d11d98cd60800200c9a66).
	 */
	public const CAMCORDER_PACK = "\x17\xEE\x8C\x60\xF8\x4D\x11\xD9\x8C\xD6\x08\x00\x20\x0C\x9A\x66";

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
	 * Boxes to add at the top level, before moov.
	 *
	 * @var string[]
	 */
	private array $top_level = array();

	/**
	 * Boxes to add in moov, after its tracks. A track with a frame is kept as its ID, kind, codec
	 * and frame (by its place in $more_frames) until the frame's place in the file is known.
	 *
	 * @var array<int, string|array{0: int, 1: string, 2: string, 3: int}>
	 */
	private array $in_movie = array();

	/**
	 * Bytes to add at the end of the frames (in mdat): added tracks' frames, and bytes no track
	 * points at.
	 *
	 * @var string[]
	 */
	private array $more_frames = array();

	/**
	 * Boxes to add in its first track.
	 *
	 * @var string[]
	 */
	private array $in_track = array();

	/**
	 * Boxes to add at the end of its first track's sample entry (its avc1 box, say).
	 *
	 * @var string[]
	 */
	private array $in_sample_entry = array();

	/**
	 * Whether the first track's data is kept in another file.
	 *
	 * @var bool
	 */
	private bool $elsewhere = false;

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
	 * Only the boxes creel reads from a clip: a two-second movie with a picture track and a sound
	 * track or not, each with its sample description and tables, and a made-up frame each in place
	 * of the frames, for tests that run without ffmpeg.
	 *
	 * @param string $picture       The picture's codec, such as avc1 (H.264) or hvc1 (HEVC), or ''
	 *                              for no picture track.
	 * @param string $sound         The sound's codec, such as mp4a (AAC) or lpcm, or '' for no sound
	 *                              track.
	 * @param string $file          The file's type, as its ftyp box gives it: isom (MP4) or qt
	 *                              (QuickTime).
	 * @param string $picture_frame The picture's frame, such as a camcorder_frame(), or '' for a
	 *                              made-up one.
	 */
	public static function skeleton( string $picture = 'avc1', string $sound = '', string $file = 'isom', string $picture_frame = '' ): self {
		$ftyp   = self::box( 'ftyp', str_pad( $file, 4 ) . pack( 'N', 512 ) . ( 'isom' === $file ? 'isomiso2mp41' : 'qt  ' ) );
		$frames = '';
		$tracks = '';
		foreach ( array(
			'vide' => $picture,
			'soun' => $sound,
		) as $kind => $codec ) {
			if ( '' === $codec ) {
				continue;
			}
			$frame   = 'vide' === $kind && '' !== $picture_frame ? $picture_frame : self::frame( $kind );
			$tracks .= self::track( substr_count( $tracks, 'tkhd' ) + 1, $kind, $codec, strlen( $ftyp ) + 8 + strlen( $frames ), strlen( $frame ), 'qt' === $file );
			$frames .= $frame;
		}
		$mvhd = self::full_box( 'mvhd', 0, pack( 'NNNN', 0, 0, 1000, 2000 ) . str_repeat( "\0", 80 ) );

		return new self( $ftyp . self::box( 'mdat', $frames ) . self::box( 'moov', $mvhd . $tracks ) );
	}

	/**
	 * A skeleton's made-up frame for a track, such as its picture's (vide) or its sound's (soun).
	 *
	 * @param string $name The track's kind, or another name for it.
	 */
	public static function frame( string $name ): string {
		return str_repeat( "{$name} frame ", 8 );
	}

	/**
	 * A skeleton's picture frame as an AVCHD camcorder writes one, in H.264's units as an MP4 holds
	 * them (each after its length): an SEI unit holding the camcorder's metadata pack, which gives
	 * where it was, then a made-up slice of the picture.
	 *
	 * @param string $iso6709 The position, such as +12.3456-045.6789/.
	 */
	public static function camcorder_frame( string $iso6709 = self::ISO6709 ): string {
		$pack = self::CAMCORDER_PACK . "MDPM made-up camcorder {$iso6709}";
		// An SEI unit (type 6) holding unregistered user data (payload type 5), then the stop bit.
		$sei   = "\x06\x05" . chr( strlen( $pack ) ) . $pack . "\x80";
		$slice = "\x65" . self::frame( 'vide' );

		return pack( 'N', strlen( $sei ) ) . $sei . pack( 'N', strlen( $slice ) ) . $slice;
	}

	/**
	 * A real two-second clip as an AVCHD camcorder records one, rewrapped as an MP4: its H.264
	 * picture's first frame holds the camcorder's metadata pack, which gives where it was, and it
	 * has AAC sound. Needs ffmpeg with libx264 on the path.
	 *
	 * @param string $iso6709 The position, such as +12.3456-045.6789/.
	 */
	public static function camcorder_clip( string $iso6709 = self::ISO6709 ): self {
		return new self(
			self::run_ffmpeg(
				array(
					'-f',
					'lavfi',
					'-i',
					'testsrc=size=160x90:rate=10:duration=2',
					'-f',
					'lavfi',
					'-i',
					'sine=frequency=440:duration=2',
					'-map',
					'0:v',
					'-map',
					'1:a',
					'-c:v',
					'libx264',
					'-pix_fmt',
					'yuv420p',
					'-c:a',
					'aac',
					'-bsf:v',
					'h264_metadata=sei_user_data=' . bin2hex( self::CAMCORDER_PACK ) . "+MDPM made-up camcorder {$iso6709}",
				)
			)
		);
	}

	/**
	 * A real one-second clip of a test pattern with a sound track in each codec asked for, in that
	 * order, and no metadata. Needs ffmpeg with libx264 on the path.
	 *
	 * @param string ...$codecs ffmpeg's encoder for each sound track, such as ac3 or aac.
	 */
	public static function sound_tracks( string ...$codecs ): self {
		$command = array( '-f', 'lavfi', '-i', 'testsrc=size=160x90:rate=10:duration=1', '-f', 'lavfi', '-i', 'sine=frequency=440:duration=1', '-map', '0:v' );
		foreach ( $codecs as $track => $codec ) {
			array_push( $command, '-map', '1:a', "-c:a:{$track}", $codec );
		}
		array_push( $command, '-c:v', 'libx264', '-pix_fmt', 'yuv420p' );

		return new self( self::run_ffmpeg( $command ) );
	}

	/**
	 * The forms the samples write a position in, each of which a clean clip holds none of: its
	 * latitude and longitude as text (as ISO 6709 and XMP write them), a 3GPP location box's 16.16
	 * fixed-point longitude and latitude, GoPro's GPS5 (degrees times ten million) and the
	 * little-endian doubles of DJI's protobuf.
	 *
	 * @param string $iso6709 The position, such as +12.3456-045.6789/.
	 * @return array<string, string> Each form's bytes, by what it is.
	 */
	public static function position_forms( string $iso6709 = self::ISO6709 ): array {
		list( $latitude, $longitude ) = self::degrees( $iso6709 );

		return array(
			'its latitude as text'                => self::degrees_text( $iso6709 )[0],
			'its longitude as text'               => self::degrees_text( $iso6709 )[1],
			'3GPP\'s fixed-point degrees'         => self::fixed( $longitude, 65536 ) . self::fixed( $latitude, 65536 ),
			'GoPro\'s GPS5'                       => self::fixed( $latitude, 1e7 ) . self::fixed( $longitude, 1e7 ),
			'DJI\'s latitude as a little double'  => pack( 'e', $latitude ),
			'DJI\'s longitude as a little double' => pack( 'e', $longitude ),
		);
	}

	/**
	 * Adds a track, such as a phone's metadata track (meta, mebx) or a second sound track (soun,
	 * apac), with a frame of its own at the end of the frames, or none.
	 *
	 * @param string $kind  Its handler: vide, soun, meta, text...
	 * @param string $codec Its sample description's type.
	 * @param string $frame Its frame's bytes, or '' for no frames.
	 */
	public function with_track( string $kind, string $codec, string $frame = '' ): self {
		$id = 10 + count( $this->in_movie );
		if ( '' === $frame ) {
			$this->in_movie[] = self::track( $id, $kind, $codec, 0, 0 );
		} else {
			$this->in_movie[]    = array( $id, $kind, $codec, count( $this->more_frames ) );
			$this->more_frames[] = $frame;
		}

		return $this;
	}

	/**
	 * Adds a track whose sample tables say its one frame is somewhere, whatever is there, for clips
	 * whose tables point astray.
	 *
	 * @param string $kind  Its handler: vide, soun, meta...
	 * @param string $codec Its sample description's type.
	 * @param int    $at    Where its frame is said to start in the file.
	 * @param int    $size  How many bytes it's said to take.
	 */
	public function with_track_said_at( string $kind, string $codec, int $at, int $size ): self {
		$this->in_movie[] = self::track( 10 + count( $this->in_movie ), $kind, $codec, $at, $size );

		return $this;
	}

	/**
	 * Adds what a GoPro records beside its picture and sound: a timecode track, which the picture
	 * track refers to, and a telemetry track (GPMF) whose frame gives a GPS5 position.
	 *
	 * @param string $iso6709 The position, such as +12.3456-045.6789/.
	 */
	public function with_gopro_telemetry( string $iso6709 = self::ISO6709 ): self {
		list( $latitude, $longitude ) = self::degrees( $iso6709 );
		$this->in_track[]             = self::box( 'tref', self::box( 'tmcd', pack( 'N', 10 + count( $this->in_movie ) ) ) );
		$this->with_track( 'tmcd', 'tmcd', pack( 'N', 0 ) );
		// GPMF's key, type, size and repeat, then the values, nested: a device's stream of GPS5.
		$gps5   = 'GPS5l' . chr( 20 ) . pack( 'n', 1 ) . self::fixed( $latitude, 1e7 ) . self::fixed( $longitude, 1e7 ) . pack( 'NNN', 12000, 0, 0 );
		$stream = 'STRM' . "\0\x01" . pack( 'n', strlen( $gps5 ) ) . $gps5;

		return $this->with_track( 'meta', 'gpmd', 'DEVC' . "\0\x01" . pack( 'n', strlen( $stream ) ) . $stream );
	}

	/**
	 * Adds a DJI drone's timed metadata track (djmd), whose frame gives a position as protobuf's
	 * doubles.
	 *
	 * @param string $iso6709 The position, such as +12.3456-045.6789/.
	 */
	public function with_dji_track( string $iso6709 = self::ISO6709 ): self {
		list( $latitude, $longitude ) = self::degrees( $iso6709 );

		return $this->with_track( 'meta', 'djmd', "\x0A\x0Fmade-up drone\0\0\x09" . pack( 'e', $latitude ) . "\x11" . pack( 'e', $longitude ) );
	}

	/**
	 * Adds an iPhone's timed metadata track (mebx), whose frame gives where it was as ISO 6709.
	 *
	 * @param string $iso6709 The position, such as +12.3456-045.6789/.
	 */
	public function with_apple_metadata_track( string $iso6709 = self::ISO6709 ): self {
		// An item: its size and its key's local ID, then its value.
		$value = self::box( 'data', pack( 'NN', 1, 0 ) . $iso6709 );

		return $this->with_track( 'meta', 'mebx', pack( 'NN', 8 + strlen( $value ), 1 ) . $value );
	}

	/**
	 * Writes where it was made into free space: a free box at the top level, as some DJI models
	 * write, and a skip box in the movie, as LigoGPS does.
	 *
	 * @param string $iso6709 The position, such as +12.3456-045.6789/.
	 */
	public function with_free_space( string $iso6709 = self::ISO6709 ): self {
		$this->top_level[] = self::box( 'free', "made-up drone where={$iso6709}" );
		$this->in_movie[]  = self::box( 'skip', "LIGOGPSINFO {$iso6709}" );

		return $this;
	}

	/**
	 * Writes where it was made among the frames, where no track points, as dashcams write GPS.
	 *
	 * @param string $iso6709 The position, such as +12.3456-045.6789/.
	 */
	public function with_dashcam_gps( string $iso6709 = self::ISO6709 ): self {
		$this->more_frames[] = "freeGPS {$iso6709}";

		return $this;
	}

	/**
	 * Has the first track's data kept in another file, as its data reference says.
	 */
	public function stored_elsewhere(): self {
		$this->elsewhere = true;

		return $this;
	}

	/**
	 * Writes where it was made in XMP, as editing apps do, in the movie's user data (XMP_).
	 *
	 * @param string $iso6709 The position, such as +12.3456-045.6789/.
	 */
	public function with_xmp( string $iso6709 = self::ISO6709 ): self {
		$this->user_data[] = self::box( 'XMP_', self::xmp( $iso6709 ) );

		return $this;
	}

	/**
	 * Writes where it was made in uuid boxes: XMP in one at the top level, as Adobe's tools write
	 * it, and a camera maker's own in the first track.
	 *
	 * @param string $iso6709 The position, such as +12.3456-045.6789/.
	 */
	public function with_uuid( string $iso6709 = self::ISO6709 ): self {
		$this->top_level[] = self::box( 'uuid', hex2bin( 'BE7ACFCB97A942E89C71999491E3AFAC' ) . self::xmp( $iso6709 ) );
		$this->in_track[]  = self::box( 'uuid', 'made-up-camera--' . "where={$iso6709}" );

		return $this;
	}

	/**
	 * Adds a box at the end of the first track's sample entry, where a codec's own boxes go.
	 *
	 * @param string $type     Its type, such as uuid.
	 * @param string $contents Its contents.
	 */
	public function with_in_sample_entry( string $type, string $contents ): self {
		$this->in_sample_entry[] = self::box( $type, $contents );

		return $this;
	}

	/**
	 * Adds a box at the top level, before the movie's description.
	 *
	 * @param string $type     Its type, such as moof.
	 * @param string $contents Its contents.
	 */
	public function with_box( string $type, string $contents ): self {
		$this->top_level[] = self::box( $type, $contents );

		return $this;
	}

	/**
	 * Adds a box in the movie's description, after its tracks.
	 *
	 * @param string $type     Its type, such as mvex.
	 * @param string $contents Its contents.
	 */
	public function with_in_movie( string $type, string $contents ): self {
		$this->in_movie[] = self::box( $type, $contents );

		return $this;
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
		$this->user_data[] = self::full_box( 'loci', 0, pack( 'n', 0x15C7 ) . "Made-up place\0\0" . self::fixed( $longitude, 65536 ) . self::fixed( $latitude, 65536 ) . self::fixed( 0, 65536 ) . "earth\0\0" );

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
	 *
	 * @throws LogicException If its data is to be elsewhere but it has no data reference to change.
	 */
	public function bytes(): string {
		$boxes     = $this->boxes;
		$frames_at = array();
		if ( $this->more_frames ) {
			// At the end of the frames, so no frame already there moves.
			$mdat  = self::child_at( $boxes, 'mdat' );
			$end   = $mdat + unpack( 'N', substr( $boxes, $mdat, 4 ) )[1];
			$more  = implode( '', $this->more_frames );
			$boxes = substr_replace( $boxes, pack( 'N', $end - $mdat + strlen( $more ) ), $mdat, 4 );
			$boxes = substr_replace( $boxes, $more, $end, 0 );
			foreach ( $this->more_frames as $frame ) {
				$frames_at[] = $end;
				$end        += strlen( $frame );
			}
		}
		$at   = self::moov_at( $boxes );
		$moov = substr( $boxes, $at + 8 );
		if ( null !== $this->recorded_until ) {
			$moov = $this->with_creation_time( $moov );
		}
		if ( $this->rotation ) {
			$moov = $this->with_rotation( $moov );
		}
		if ( $this->elsewhere ) {
			$self_contained = self::full_box( 'url ', 0, '', 1 );
			$at_url         = strpos( $moov, $self_contained );
			if ( false === $at_url ) {
				throw new LogicException( 'The sample has no data reference to this file.' );
			}
			$moov = substr_replace( $moov, self::full_box( 'url ', 0, '', 0 ), $at_url, strlen( $self_contained ) );
		}
		if ( $this->in_track ) {
			$trak = self::child_at( $moov, 'trak' );
			$size = unpack( 'N', substr( $moov, $trak, 4 ) )[1];
			$more = implode( '', $this->in_track );
			$moov = substr_replace( $moov, pack( 'N', $size + strlen( $more ) ), $trak, 4 );
			$moov = substr_replace( $moov, $more, $trak + $size, 0 );
		}
		if ( $this->in_sample_entry ) {
			$moov = self::with_in_first_entry( $moov, implode( '', $this->in_sample_entry ) );
		}
		foreach ( $this->in_movie as $box ) {
			$moov .= is_string( $box ) ? $box : self::track( $box[0], $box[1], $box[2], $frames_at[ $box[3] ], strlen( $this->more_frames[ $box[3] ] ) );
		}
		if ( $this->user_data ) {
			$moov .= self::box( 'udta', implode( '', $this->user_data ) );
		}
		if ( $this->keys ) {
			$moov .= $this->meta_box();
		}

		return substr( $boxes, 0, $at ) . implode( '', $this->top_level ) . self::box( 'moov', $moov );
	}

	/**
	 * The frames' bytes: the contents of the mdat box.
	 *
	 * @param string $clip A clip's bytes.
	 * @throws LogicException If it has no mdat box.
	 */
	public static function frames( string $clip ): string {
		$at   = self::child_at( $clip, 'mdat' );
		$size = unpack( 'N', substr( $clip, $at, 4 ) )[1];

		return substr( $clip, $at + 8, $size - 8 );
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
	 * @param string $boxes The clip's boxes.
	 * @throws LogicException If it isn't, or there's none.
	 */
	private static function moov_at( string $boxes ): int {
		$length = strlen( $boxes );
		for ( $at = 0; $at + 8 <= $length; $at += $size ) {
			$size = unpack( 'N', substr( $boxes, $at, 4 ) )[1];
			if ( 'moov' === substr( $boxes, $at + 4, 4 ) ) {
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
	 * @param int    $flags    Its flags.
	 */
	private static function full_box( string $type, int $version, string $contents, int $flags = 0 ): string {
		return self::box( $type, pack( 'N', ( $version << 24 ) | $flags ) . $contents );
	}

	/**
	 * A track, enabled, with its data in this file: its header, handler, sample description and
	 * sample tables, which put its frames, if it has any, in one chunk.
	 *
	 * @param int    $id    Its ID.
	 * @param string $kind  Its handler: vide, soun, meta...
	 * @param string $codec Its sample description's type, such as avc1.
	 * @param int    $at    Where its frames start in the file.
	 * @param int    $size  How many bytes its frames take, or 0 for none.
	 * @param bool   $qt    Whether it's QuickTime's: its media handler says it's one (mhlr), and a
	 *                      data handler (dhlr) in its media information says where its data is.
	 */
	private static function track( int $id, string $kind, string $codec, int $at, int $size, bool $qt = false ): string {
		$picture = 'vide' === $kind;
		$tkhd    = self::full_box( 'tkhd', 0, pack( 'NNNNN', 0, 0, $id, 0, 2000 ) . str_repeat( "\0", 16 ) . self::matrix( 0 ) . ( $picture ? pack( 'NN', 160 << 16, 90 << 16 ) : pack( 'NN', 0, 0 ) ), 3 );
		$mdhd    = self::full_box( 'mdhd', 0, pack( 'NNNNnn', 0, 0, 1000, 2000, 0x55C4, 0 ) );
		$hdlr    = self::full_box( 'hdlr', 0, ( $qt ? 'mhlr' : pack( 'N', 0 ) ) . $kind . str_repeat( "\0", 12 ) . ucfirst( $kind ) . "Handler\0" );
		$header  = match ( $kind ) {
			'vide'  => self::full_box( 'vmhd', 0, pack( 'nnnn', 0, 0, 0, 0 ), 1 ),
			'soun'  => self::full_box( 'smhd', 0, pack( 'nn', 0, 0 ) ),
			default => self::full_box( 'nmhd', 0, '' ),
		};
		$dinf = self::box( 'dinf', self::full_box( 'dref', 0, pack( 'N', 1 ) . self::full_box( 'url ', 0, '', 1 ) ) );
		if ( $qt ) {
			$dinf = self::full_box( 'hdlr', 0, 'dhlralis' . str_repeat( "\0", 12 ) . "AliasHandler\0" ) . $dinf;
		}
		// A sample entry's reserved bytes and data reference, then what a picture or sound says of itself.
		$entry = str_repeat( "\0", 6 ) . pack( 'n', 1 ) . match ( $kind ) {
			'vide'  => str_repeat( "\0", 16 ) . pack( 'nnNNNn', 160, 90, 0x00480000, 0x00480000, 0, 1 ) . str_repeat( "\0", 32 ) . pack( 'nn', 0x18, 0xFFFF ),
			'soun'  => str_repeat( "\0", 8 ) . pack( 'nnnnN', 2, 16, 0, 0, 44100 << 16 ),
			default => '',
		};
		$samples = $size ? 1 : 0;
		$stbl    = self::box(
			'stbl',
			self::full_box( 'stsd', 0, pack( 'N', 1 ) . self::box( $codec, $entry ) )
				. self::full_box( 'stts', 0, pack( 'N', $samples ) . ( $samples ? pack( 'NN', 1, 2000 ) : '' ) )
				. self::full_box( 'stsc', 0, pack( 'N', $samples ) . ( $samples ? pack( 'NNN', 1, 1, 1 ) : '' ) )
				. self::full_box( 'stsz', 0, pack( 'NN', 0, $samples ) . ( $samples ? pack( 'N', $size ) : '' ) )
				. self::full_box( 'stco', 0, pack( 'N', $samples ) . ( $samples ? pack( 'N', $at ) : '' ) )
		);

		return self::box( 'trak', $tkhd . self::box( 'mdia', $mdhd . $hdlr . self::box( 'minf', $header . $dinf . $stbl ) ) );
	}

	/**
	 * The moov box's contents with boxes added at the end of its first track's first sample entry,
	 * and each box holding it grown to match.
	 *
	 * @param string $moov  The moov box's contents.
	 * @param string $boxes The boxes.
	 */
	private static function with_in_first_entry( string $moov, string $boxes ): string {
		$from = 0;
		$at   = 0;
		foreach ( array( 'trak', 'mdia', 'minf', 'stbl', 'stsd', '' ) as $type ) {
			// The sample entry is the box after stsd's version, flags and count.
			$at   = '' === $type ? $from + 8 : self::child_at( substr( $moov, $from ), $type ) + $from;
			$size = unpack( 'N', substr( $moov, $at, 4 ) )[1];
			$moov = substr_replace( $moov, pack( 'N', $size + strlen( $boxes ) ), $at, 4 );
			$from = $at + 8;
		}

		return substr_replace( $moov, $boxes, $at + $size, 0 );
	}

	/**
	 * An XMP packet saying where a clip was made.
	 *
	 * @param string $iso6709 The position, such as +12.3456-045.6789/.
	 */
	private static function xmp( string $iso6709 ): string {
		list( $latitude, $longitude ) = self::degrees_text( $iso6709 );

		return '<x:xmpmeta xmlns:x="adobe:ns:meta/"><rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#">'
			. '<rdf:Description xmlns:exif="http://ns.adobe.com/exif/1.0/" exif:GPSLatitude="' . $latitude . '" exif:GPSLongitude="' . $longitude . '"/>'
			. '</rdf:RDF></x:xmpmeta>';
	}

	/**
	 * A position's latitude and longitude as its ISO 6709 text writes them, such as +12.3456 and
	 * -045.6789.
	 *
	 * @param string $iso6709 The position, such as +12.3456-045.6789/.
	 * @return array{0: string, 1: string}
	 */
	private static function degrees_text( string $iso6709 ): array {
		preg_match( '/^([+-][\d.]+)([+-][\d.]+)/', $iso6709, $degrees );

		return array( $degrees[1], $degrees[2] );
	}

	/**
	 * A position's latitude and longitude in degrees.
	 *
	 * @param string $iso6709 The position, such as +12.3456-045.6789/.
	 * @return array{0: float, 1: float}
	 */
	private static function degrees( string $iso6709 ): array {
		return array_map( 'floatval', self::degrees_text( $iso6709 ) );
	}

	/**
	 * Degrees as a 32-bit fixed-point number, big-endian.
	 *
	 * @param float $degrees The degrees.
	 * @param float $scale   What one degree is: 65536 for 16.16 fixed point, ten million for GPS5.
	 */
	private static function fixed( float $degrees, float $scale ): string {
		return pack( 'N', (int) round( $degrees * $scale ) & 0xFFFFFFFF );
	}
}
