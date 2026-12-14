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
	 * How long a rewrap or a frame may take before ffmpeg is stopped, in seconds. A rewrap only
	 * copies a clip, so even a 500 MB one takes seconds.
	 */
	private const REWRAP_TIME = 600;
	private const FRAME_TIME  = 60;
	private const CHECK_TIME  = 20;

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
	 * Rewraps a video as an MP4 without re-encoding it: only its first video track and first
	 * audio track are kept, with no metadata, chapters or tags of ffmpeg's own. The video track's
	 * rotation is kept, so a portrait clip stays upright. The movie's description goes first, so
	 * browsers can start playing before the whole file arrives.
	 *
	 * @param string $from The video.
	 * @param string $to   Where to write the MP4.
	 * @return bool Whether it was written.
	 */
	public static function rewrap( string $from, string $to ): bool {
		return self::run(
			array( '-i', $from, '-map', '0:V:0', '-map', '0:a:0?', '-c', 'copy', '-map_metadata', '-1', '-map_chapters', '-1', '-fflags', '+bitexact', '-movflags', '+faststart', '-f', 'mp4', $to ),
			self::REWRAP_TIME
		) && is_file( $to ) && filesize( $to ) > 0;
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
		) && is_file( $to ) && filesize( $to ) > 0;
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
	 * Runs ffmpeg, waiting until it finishes or runs out of time.
	 *
	 * @param string[]    $arguments What to tell it, after its quiet options.
	 * @param int         $seconds   How long it may take.
	 * @param string|null $said      Set to what it wrote.
	 * @param string|null $ffmpeg    The ffmpeg to run, or null for the one found.
	 * @return bool Whether it ran and succeeded.
	 */
	private static function run( array $arguments, int $seconds, ?string &$said = null, ?string $ffmpeg = null ): bool {
		$ffmpeg ??= self::path();
		if ( null === $ffmpeg || ! function_exists( 'proc_open' ) ) {
			return false;
		}

		// What it writes goes to a file, as PHP can't wait on a program's pipes on Windows.
		$output = tempnam( get_temp_dir(), 'creel-ffmpeg' );
		if ( false === $output ) {
			return false;
		}
		$command = array( $ffmpeg, '-nostdin', '-hide_banner', '-loglevel', 'error', '-y', ...$arguments );
		// phpcs:disable WordPress.WP.AlternativeFunctions -- A program and its output, outside WordPress's filesystem.
		$process = @proc_open( $command, array( array( 'pipe', 'r' ), array( 'file', $output, 'a' ), array( 'file', $output, 'a' ) ), $pipes ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open -- creel runs ffmpeg itself; a server that forbids it has no videos, and one that can't start is a failure.
		$status  = -1;
		if ( is_resource( $process ) ) {
			fclose( $pipes[0] );
			$until = microtime( true ) + $seconds;
			while ( true ) {
				$state = proc_get_status( $process );
				if ( ! $state['running'] ) {
					$status = $state['exitcode'];
					break;
				}
				if ( microtime( true ) > $until ) {
					proc_terminate( $process );
					break;
				}
				usleep( 20000 );
			}
			proc_close( $process );
		}
		$said = (string) file_get_contents( $output );
		// phpcs:enable WordPress.WP.AlternativeFunctions
		wp_delete_file( $output );

		return 0 === $status;
	}
}
