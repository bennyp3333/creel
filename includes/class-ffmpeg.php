<?php
/**
 * Ffmpeg class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * The ffmpeg program, which creel runs on videos: to rewrap an upload without its metadata, and
 * to take a frame for its poster.
 *
 * It needs an ffmpeg with libx264 (to make videos' web versions), found through a CREEL_FFMPEG
 * constant in wp-config.php, or else on the system path. It's never a wp-admin setting, since
 * whoever can change it there could run any program on the server.
 */
final class Ffmpeg {

	/**
	 * Where ffmpeg is looked for when PHP has no path, as PHP-FPM gives it none by default.
	 */
	private const DEFAULT_PATH = array( '/usr/local/bin', '/usr/bin', '/bin' );

	/**
	 * How long a rewrap or a frame may take before ffmpeg stops itself, in seconds of its CPU time.
	 * A rewrap only copies a clip, so even a 500 MB one takes seconds.
	 */
	private const REWRAP_TIME = 600;
	private const FRAME_TIME  = 60;
	private const CHECK_TIME  = 20;

	/**
	 * How long making a web version may take, in seconds of ffmpeg's CPU time (all its threads'):
	 * this much for any clip, and more for each second of the clip, enough for a slow server.
	 */
	private const ENCODE_TIME            = 600;
	private const ENCODE_TIME_PER_SECOND = 120;

	/**
	 * Whether this request's ffmpeg tone-maps HDR: it has the zscale filter (zimg) and tonemap.
	 *
	 * @var array<string, bool>
	 */
	private static array $tone_maps = array();

	/**
	 * ffmpeg as found, by where it was looked for, for this request.
	 *
	 * @var array<string, string|null>
	 */
	private static array $found = array();

	/**
	 * The ffmpeg creel runs: CREEL_FFMPEG if wp-config.php defines it, or else the first ffmpeg on
	 * the system path, if it has libx264 and PHP may run it.
	 *
	 * @return string|null Its path, or null if there's none.
	 */
	public static function path(): ?string {
		$candidates = self::candidates();
		$key        = implode( PATH_SEPARATOR, $candidates );
		if ( ! array_key_exists( $key, self::$found ) ) {
			self::$found[ $key ] = null;
			foreach ( $candidates as $candidate ) {
				if ( self::is_ffmpeg_with_libx264( $candidate ) ) {
					self::$found[ $key ] = $candidate;
					break;
				}
			}
		}

		return self::$found[ $key ];
	}

	/**
	 * Whether creel has an ffmpeg with libx264 to run.
	 */
	public static function available(): bool {
		return null !== self::path();
	}

	/**
	 * Rewraps a video as an MP4 without re-encoding it: only its first video track and its first
	 * AAC audio track, or else its first (see Video_Format::kept_sound()), are kept, with no
	 * metadata, chapters or tags of ffmpeg's own. The video track's rotation is kept, so a portrait
	 * clip stays upright. The movie's description goes first, so browsers can start playing before
	 * the whole file arrives.
	 *
	 * Asked to, it also leaves out an H.264 picture's SEI units (the extra information an encoder
	 * adds beside the frames), where an AVCHD camcorder writes where it was. Players show the frames
	 * without them.
	 *
	 * @param string $from        The video.
	 * @param string $to          Where to write the MP4.
	 * @param bool   $without_sei Whether to leave out the picture's SEI units.
	 * @return bool Whether it was written: not if SEI units were to be left out of a picture that
	 *              isn't H.264.
	 */
	public static function rewrap( string $from, string $to, bool $without_sei = false ): bool {
		$report     = self::report( $from );
		$sei_filter = array();
		if ( $without_sei ) {
			if ( 'h264' !== Video_Format::from_report( $report )?->video_codec ) {
				return false;
			}
			// H.264's SEI units are those of type 6.
			$sei_filter = array( '-bsf:v', 'filter_units=remove_types=6' );
		}

		return self::run(
			array( '-i', $from, '-map', '0:V:0', '-map', '0:a:' . Video_Format::kept_sound( $report ) . '?', '-c', 'copy', ...$sei_filter, '-map_metadata', '-1', '-map_chapters', '-1', '-fflags', '+bitexact', '-movflags', '+faststart', '-f', 'mp4', $to ),
			self::REWRAP_TIME
		) && self::wrote( $to );
	}

	/**
	 * Whether ffmpeg wrote a file. PHP may remember the size the file had before ffmpeg ran: the
	 * empty file left where ffmpeg 5 found no frame to take, say, without failing.
	 *
	 * @param string $file The file.
	 */
	private static function wrote( string $file ): bool {
		clearstatcache( true, $file );

		return is_file( $file ) && filesize( $file ) > 0;
	}

	/**
	 * Takes one frame of a video as a JPEG, turned upright as the video is shown.
	 *
	 * @param string $video   The video.
	 * @param float  $seconds Where the frame is, in seconds from the start.
	 * @param string $to      Where to write the JPEG.
	 * @return bool Whether it was written: not if the video has no frame there.
	 */
	public static function frame( string $video, float $seconds, string $to ): bool {
		return self::run(
			array( '-ss', sprintf( '%.3F', max( 0.0, $seconds ) ), '-i', $video, '-frames:v', '1', '-q:v', '2', '-fflags', '+bitexact', '-flags:v', '+bitexact', '-f', 'image2', '-c:v', 'mjpeg', $to ),
			self::FRAME_TIME
		) && self::wrote( $to );
	}

	/**
	 * Makes a video's web version (see Video_Quality): an H.264 picture in 8-bit 4:2:0, no bigger
	 * than the quality's sides, at its bitrate at most, with the frame rate halved until it's 30 or
	 * fewer and HDR tone-mapped to normal range, turned upright, and AAC sound at 128 kbit/s. Only
	 * the first video and audio tracks are kept, with no metadata, and the movie's description goes
	 * first, so browsers can start playing before the whole file arrives.
	 *
	 * Where ffmpeg can't tone-map (it lacks zimg), an HDR picture is only labelled normal range: it
	 * plays, with washed-out colours.
	 *
	 * @param string        $from    The video.
	 * @param string        $to      Where to write the web version.
	 * @param Video_Format  $format  What the video is made of.
	 * @param Video_Quality $quality The web version's limits.
	 * @return bool Whether it was written.
	 */
	public static function make_web_version( string $from, string $to, Video_Format $format, Video_Quality $quality ): bool {
		$filters    = array();
		$frame_rate = Video_Quality::frame_rate_for( $format->frame_rate );
		if ( $frame_rate < $format->frame_rate ) {
			$filters[] = 'fps=' . rtrim( rtrim( sprintf( '%.3F', $frame_rate ), '0' ), '.' );
		}
		if ( ! $quality->holds_size_of( $format ) ) {
			// ffmpeg has turned the picture upright by now, so its longest side is its width if it's
			// landscape. Commas within a filter's options are escaped.
			$long      = $quality->longest_side();
			$short     = $quality->shortest_side();
			$filters[] = "scale=w=min(iw\\,if(gte(iw\\,ih)\\,{$long}\\,{$short})):h=min(ih\\,if(gte(iw\\,ih)\\,{$short}\\,{$long})):force_original_aspect_ratio=decrease:force_divisible_by=2";
		}
		if ( $format->is_hdr() ) {
			$filters[] = self::tone_maps()
				// zimg needs the picture's colours named, so those the file leaves out are taken as HDR's.
				// The brightest the picture may be is taken as 1000 nits (10 times normal white): HLG's
				// peak, and HDR10's as most often mastered. zimg's curves are worked out exactly
				// (agamma=0): its quick approximations come out differently on different processors.
				? sprintf(
					'zscale=tin=%s:pin=%s:min=%s:t=linear:p=%2$s:npl=100:agamma=0,format=gbrpf32le,zscale=p=bt709:agamma=0,tonemap=tonemap=hable:desat=0:peak=10,zscale=t=bt709:m=bt709:r=tv:agamma=0',
					$format->transfer,
					'' !== $format->primaries ? $format->primaries : 'bt2020',
					'' !== $format->matrix ? $format->matrix : 'bt2020nc'
				)
				: 'setparams=color_primaries=bt709:color_trc=bt709:colorspace=bt709';
		}
		$filters[] = 'format=yuv420p';

		$bitrate = $quality->bitrate();
		$seconds = $format->length > 0 ? self::ENCODE_TIME + (int) ceil( $format->length ) * self::ENCODE_TIME_PER_SECOND : 12 * self::ENCODE_TIME;

		return self::run(
			array(
				'-i',
				$from,
				'-map',
				'0:V:0',
				'-map',
				'0:a:0?',
				'-vf',
				implode( ',', $filters ),
				'-c:v',
				'libx264',
				'-preset',
				'veryfast',
				'-profile:v',
				'high',
				'-crf',
				'23',
				'-maxrate',
				(string) $bitrate,
				'-bufsize',
				(string) ( 2 * $bitrate ),
				'-c:a',
				'aac',
				'-b:a',
				(string) Video_Quality::AUDIO_BITRATE,
				'-map_metadata',
				'-1',
				'-map_chapters',
				'-1',
				'-fflags',
				'+bitexact',
				'-movflags',
				'+faststart',
				'-f',
				'mp4',
				$to,
			),
			$seconds
		) && self::wrote( $to );
	}

	/**
	 * What ffmpeg says of a video when asked to read it (see Video_Format).
	 *
	 * @param string $video The video.
	 * @return string What it wrote, or '' if it couldn't be run.
	 */
	public static function report( string $video ): string {
		$said = '';
		// With nowhere to write, ffmpeg reads the file, says what it found and stops, failing.
		self::run( array( '-i', $video ), self::CHECK_TIME, $said, null, 'info' );

		return $said;
	}

	/**
	 * Whether ffmpeg can tone-map HDR to normal range: it has the zscale and tonemap filters.
	 */
	private static function tone_maps(): bool {
		$ffmpeg = (string) self::path();
		if ( ! isset( self::$tone_maps[ $ffmpeg ] ) ) {
			$said                       = '';
			self::$tone_maps[ $ffmpeg ] = self::run( array( '-filters' ), self::CHECK_TIME, $said, null, 'info' )
				&& 1 === preg_match( '/^\s*\S+\s+zscale\s/m', $said )
				&& 1 === preg_match( '/^\s*\S+\s+tonemap\s/m', $said );
		}

		return self::$tone_maps[ $ffmpeg ];
	}

	/**
	 * Where ffmpeg may be: CREEL_FFMPEG alone if it's defined, or else in each folder on the path.
	 *
	 * @return string[] The paths.
	 */
	private static function candidates(): array {
		if ( defined( 'CREEL_FFMPEG' ) ) {
			return array( (string) constant( 'CREEL_FFMPEG' ) );
		}

		$path    = (string) getenv( 'PATH' );
		$folders = '' === $path ? self::DEFAULT_PATH : explode( PATH_SEPARATOR, $path );
		$name    = '\\' === DIRECTORY_SEPARATOR ? 'ffmpeg.exe' : 'ffmpeg';

		return array_values(
			array_map(
				static fn( string $folder ): string => rtrim( trim( $folder, " \"'" ), '/\\' ) . DIRECTORY_SEPARATOR . $name,
				array_filter( $folders, static fn( string $folder ): bool => '' !== trim( $folder, " \"'" ) )
			)
		);
	}

	/**
	 * Whether a file is an ffmpeg PHP may run, with libx264.
	 *
	 * @param string $candidate The file.
	 */
	private static function is_ffmpeg_with_libx264( string $candidate ): bool {
		if ( '' === $candidate || ! is_file( $candidate ) || ! is_executable( $candidate ) ) {
			return false;
		}

		$said = '';

		return self::run( array( '-encoders' ), self::CHECK_TIME, $said, $candidate ) && 1 === preg_match( '/^\s*V\S*\s+libx264\s/m', $said );
	}

	/**
	 * Runs ffmpeg and waits for it to finish. It stops itself once it has used its time, where the
	 * system lets it (not Windows). Plugin Check forbids proc_open(), so it runs through exec().
	 *
	 * @param string[]    $arguments What to tell it, after its quiet options.
	 * @param int         $seconds   How long it may take.
	 * @param string|null $said      Set to what it wrote.
	 * @param string|null $ffmpeg    The ffmpeg to run, or null for the one found.
	 * @param string      $loglevel  How much it says: error, or info to describe what it reads.
	 * @return bool Whether it ran and succeeded.
	 */
	private static function run( array $arguments, int $seconds, ?string &$said = null, ?string $ffmpeg = null, string $loglevel = 'error' ): bool {
		$ffmpeg ??= self::path();
		if ( null === $ffmpeg || ! function_exists( 'exec' ) ) {
			return false;
		}

		$command = array( $ffmpeg, '-nostdin', '-hide_banner', '-loglevel', $loglevel, '-timelimit', (string) $seconds, '-y', ...$arguments );
		$lines   = array();
		$status  = -1;
		@exec( implode( ' ', array_map( 'escapeshellarg', $command ) ) . ' 2>&1', $lines, $status ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- creel runs ffmpeg itself; a server that forbids it has no videos, and one that can't start is a failure.
		$said = implode( "\n", $lines );

		return 0 === $status;
	}
}
