<?php
/**
 * File_Facts class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * What creel read from an uploaded file before stripping it (the spec calls these creel's notes on
 * the file; "notes" in creel's language is the angler's writing). They're kept with the file, never
 * shown publicly, to fill in a catch's date, time and position and to spot a file uploaded twice.
 */
final class File_Facts {

	/**
	 * Holds the facts.
	 *
	 * @param string        $content_hash   The SHA-256 hash of the file as uploaded, before stripping, in hex.
	 * @param string        $capture_moment When the photo was taken by the camera's clock, as
	 *                                      YYYY-MM-DD HH:MM:SS.hh (to the hundredth of a second), or '' if
	 *                                      the file doesn't say.
	 * @param string        $utc_offset     That clock's offset from UTC, such as -05:00, or '' if the file
	 *                                      doesn't say.
	 * @param Position|null $position     Where the photo was taken, or null if the file doesn't say.
	 * @param string        $image_id     The camera's ID for this one image, or ''.
	 */
	public function __construct(
		public readonly string $content_hash,
		public readonly string $capture_moment = '',
		public readonly string $utc_offset = '',
		public readonly ?Position $position = null,
		public readonly string $image_id = '',
	) {}

	/**
	 * Reads the facts from a file's bytes and its EXIF block.
	 *
	 * @param string $bytes The file as uploaded.
	 * @param string $exif  Its EXIF block (a TIFF structure), or '' if it has none.
	 */
	public static function read( string $bytes, string $exif ): self {
		$hash = hash( 'sha256', $bytes );
		$tags = self::exif_tags( $exif );
		if ( ! $tags ) {
			return new self( $hash );
		}

		$exif_tags = (array) ( $tags['EXIF'] ?? array() );
		$gps_tags  = (array) ( $tags['GPS'] ?? array() );

		// The moment the photo was taken, or else when it was digitized (the same moment for
		// phones and digital cameras), each with the offset written for it.
		$moment = self::moment( $exif_tags, 'DateTimeOriginal', 'SubSecTimeOriginal' );
		$offset = self::offset( $exif_tags, 'OffsetTimeOriginal', 0x9011 );
		if ( '' === $moment ) {
			$moment = self::moment( $exif_tags, 'DateTimeDigitized', 'SubSecTimeDigitized' );
			$offset = self::offset( $exif_tags, 'OffsetTimeDigitized', 0x9012 );
		}

		$latitude  = self::coordinate( $gps_tags['GPSLatitude'] ?? null, $gps_tags['GPSLatitudeRef'] ?? null, 'N', 'S', 90 );
		$longitude = self::coordinate( $gps_tags['GPSLongitude'] ?? null, $gps_tags['GPSLongitudeRef'] ?? null, 'E', 'W', 180 );
		$void      = 'V' === self::text( $gps_tags['GPSStatus'] ?? '' );
		// A position is whole or not at all. No fix is often written as 0, 0.
		$position = null === $latitude || null === $longitude || $void || ( 0.0 === $latitude && 0.0 === $longitude )
			? null
			: new Position( $latitude, $longitude );

		return new self( $hash, $moment, '' === $moment ? '' : $offset, $position, self::image_id( $exif_tags['ImageUniqueID'] ?? '' ) );
	}

	/**
	 * The facts of a video: when recording started, by the clock at the water, and where.
	 *
	 * An iPhone's local creation date is used as it is. Otherwise the start is when recording
	 * ended (as Android phones write the movie's creation time, in UTC) less the clip's length,
	 * turned into local time with a Samsung's UTC offset; or else the time in the file's name, as
	 * Android phones name clips (YYYYMMDD_HHMMSS, already local, with no offset); or else that
	 * start in the site's time zone, with no offset. A time zone is never worked out from where the
	 * clip was made.
	 *
	 * @param string          $content_hash   The SHA-256 hash of the file as uploaded, in hex.
	 * @param Video_File|null $video          What the file says, or null if creel can't read it.
	 * @param string          $file_name      The file's name as uploaded.
	 * @param \DateTimeZone   $site_time_zone The site's time zone.
	 */
	public static function of_video( string $content_hash, ?Video_File $video, string $file_name, \DateTimeZone $site_time_zone ): self {
		list( $moment, $offset ) = self::video_start( $video, $file_name, $site_time_zone );

		return new self( $content_hash, $moment, $offset, $video?->position );
	}

	/**
	 * When a video's recording started, by the rules of_video() gives.
	 *
	 * @param Video_File|null $video          What the file says, or null.
	 * @param string          $file_name      The file's name.
	 * @param \DateTimeZone   $site_time_zone The site's time zone.
	 * @return array{0: string, 1: string} The moment, as YYYY-MM-DD HH:MM:SS.hh, and its offset,
	 *                                     each '' if not known.
	 */
	private static function video_start( ?Video_File $video, string $file_name, \DateTimeZone $site_time_zone ): array {
		$iphone = self::iso_date_time( $video?->apple_creation_date ?? '' );
		if ( $iphone ) {
			return $iphone;
		}

		// In hundredths of a second since 1970, UTC.
		$started = null === $video?->recorded_until ? null : $video->recorded_until * 100 - (int) round( $video->length * 100 );
		$offset  = self::offset_text( $video?->samsung_utc_offset ?? '' );
		if ( null !== $started && '' !== $offset ) {
			return array( self::local_moment( $started, self::offset_seconds( $offset ) ), $offset );
		}

		$named = self::named_moment( $file_name );
		if ( '' !== $named ) {
			return array( $named, '' );
		}

		if ( null !== $started ) {
			$offset_there = $site_time_zone->getOffset( new \DateTimeImmutable( '@' . intdiv( $started, 100 ) ) );
			return array( self::local_moment( $started, $offset_there ), '' );
		}

		return array( '', '' );
	}

	/**
	 * A local date and time with its offset, as ISO 8601 writes it (such as
	 * 2026-06-14T07:32:10-0400, as iPhones do).
	 *
	 * @param string $text The text.
	 * @return array{0: string, 1: string}|null The moment, as YYYY-MM-DD HH:MM:SS.hh, and its offset
	 *                                          as ±HH:MM; or null if the text isn't one.
	 */
	private static function iso_date_time( string $text ): ?array {
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2}):(\d{2})(?:\.(\d+))?(Z|[+-]\d{2}:?\d{2})$/', trim( $text ), $parts ) ) {
			return null;
		}
		list( , $year, $month, $day, $hour, $minute, $second, $fraction, $zone ) = $parts;
		$offset = 'Z' === $zone ? '+00:00' : self::offset_text( $zone );
		if ( ! self::is_date_time( $year, $month, $day, $hour, $minute, $second ) || '' === $offset ) {
			return null;
		}

		return array( sprintf( '%s-%s-%s %s:%s:%s.%s', $year, $month, $day, $hour, $minute, $second, substr( str_pad( $fraction, 2, '0' ), 0, 2 ) ), $offset );
	}

	/**
	 * The local time in a clip's name, as Android phones name them: 20260614_073210.mp4, or
	 * VID_20260614_073210.mp4 on older ones. A Pixel's PXL_ names are in UTC, and have
	 * milliseconds after the seconds, so they don't count.
	 *
	 * @param string $file_name The file's name.
	 * @return string The moment, as YYYY-MM-DD HH:MM:SS.hh, or '' if the name holds none.
	 */
	private static function named_moment( string $file_name ): string {
		if ( ! preg_match( '/^(?:VID_)?(\d{4})(\d{2})(\d{2})_(\d{2})(\d{2})(\d{2})(?!\d)/', basename( $file_name ), $parts ) ) {
			return '';
		}
		list( , $year, $month, $day, $hour, $minute, $second ) = $parts;
		if ( ! self::is_date_time( $year, $month, $day, $hour, $minute, $second ) ) {
			return '';
		}

		return "{$year}-{$month}-{$day} {$hour}:{$minute}:{$second}.00";
	}

	/**
	 * A moment in UTC as the local time at an offset.
	 *
	 * @param int $hundredths     The moment, in hundredths of a second since 1970, UTC.
	 * @param int $offset_seconds The offset, in seconds east of UTC.
	 * @return string Such as 2026-06-14 07:32:13.97.
	 */
	private static function local_moment( int $hundredths, int $offset_seconds ): string {
		$local = $hundredths + $offset_seconds * 100;

		return gmdate( 'Y-m-d H:i:s', intdiv( $local, 100 ) ) . sprintf( '.%02d', $local % 100 );
	}

	/**
	 * An offset written ±HH:MM or ±HHMM, as ±HH:MM.
	 *
	 * @param string $offset The offset as written.
	 * @return string The offset, or '' if it isn't a valid one.
	 */
	private static function offset_text( string $offset ): string {
		if ( ! preg_match( '/^([+-])(\d{2}):?(\d{2})$/', trim( $offset ), $parts ) || (int) $parts[2] > 14 || (int) $parts[3] > 59 ) {
			return '';
		}

		return "{$parts[1]}{$parts[2]}:{$parts[3]}";
	}

	/**
	 * An offset as ±HH:MM, in seconds east of UTC.
	 *
	 * @param string $offset The offset.
	 */
	private static function offset_seconds( string $offset ): int {
		$seconds = (int) substr( $offset, 1, 2 ) * 3600 + (int) substr( $offset, 4, 2 ) * 60;

		return '-' === $offset[0] ? -$seconds : $seconds;
	}

	/**
	 * Whether a date and time's parts are a real date and time.
	 *
	 * @param string ...$parts The year, month, day, hour, minute and second.
	 */
	private static function is_date_time( string ...$parts ): bool {
		list( $year, $month, $day, $hour, $minute, $second ) = array_map( 'intval', $parts );

		return checkdate( $month, $day, $year ) && $hour <= 23 && $minute <= 59 && $second <= 59;
	}

	/**
	 * The tags of an EXIF block, by section (IFD0, EXIF, GPS), as PHP reads them.
	 *
	 * @param string $exif An EXIF block (a TIFF structure), or ''.
	 * @return array<string, mixed>
	 */
	private static function exif_tags( string $exif ): array {
		if ( '' === $exif || ! function_exists( 'exif_read_data' ) ) {
			return array();
		}

		// PHP reads a TIFF structure on its own. It warns about damaged blocks, which give no tags.
		$tags = @exif_read_data( 'data://image/tiff;base64,' . base64_encode( $exif ), null, true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- A damaged block gives no facts; the data: address carries the block.

		return is_array( $tags ) ? $tags : array();
	}

	/**
	 * A time tag and its sub-seconds as a moment to the hundredth of a second.
	 *
	 * @param array<string, mixed> $tags        The EXIF section.
	 * @param string               $time_tag    The time tag, such as DateTimeOriginal (2026:06:14 06:32:10).
	 * @param string               $sub_tag     Its sub-seconds tag, such as SubSecTimeOriginal (digits of a second).
	 * @return string Such as 2026-06-14 06:32:10.47, or '' if there's no valid time.
	 */
	private static function moment( array $tags, string $time_tag, string $sub_tag ): string {
		if ( ! preg_match( '/^(\d{4}):(\d{2}):(\d{2}) (\d{2}):(\d{2}):(\d{2})$/', self::text( $tags[ $time_tag ] ?? '' ), $parts ) ) {
			return '';
		}
		list( , $year, $month, $day, $hour, $minute, $second ) = $parts;
		if ( ! checkdate( (int) $month, (int) $day, (int) $year ) || $hour > 23 || $minute > 59 || $second > 59 ) {
			return '';
		}

		$sub_seconds = self::text( $tags[ $sub_tag ] ?? '' );
		$hundredths  = ctype_digit( $sub_seconds ) ? substr( str_pad( $sub_seconds, 2, '0' ), 0, 2 ) : '00';

		return "{$year}-{$month}-{$day} {$hour}:{$minute}:{$second}.{$hundredths}";
	}

	/**
	 * An offset tag's value, such as -05:00.
	 *
	 * PHP before 8.5 doesn't know the offset tags, so it names them by number, such as
	 * UndefinedTag:0x9011 for OffsetTimeOriginal.
	 *
	 * @param array<string, mixed> $tags   The EXIF section.
	 * @param string               $name   The tag's name.
	 * @param int                  $number The tag's number.
	 * @return string The offset, or '' if there's no valid one.
	 */
	private static function offset( array $tags, string $name, int $number ): string {
		$offset = self::text( $tags[ $name ] ?? $tags[ sprintf( 'UndefinedTag:0x%04X', $number ) ] ?? '' );
		if ( ! preg_match( '/^[+-](\d{2}):(\d{2})$/', $offset, $parts ) || (int) $parts[1] > 14 || (int) $parts[2] > 59 ) {
			return '';
		}

		return $offset;
	}

	/**
	 * A GPS coordinate in degrees, from its degrees, minutes and seconds and its hemisphere.
	 *
	 * @param mixed  $parts    Up to three rationals, such as ['12/1', '20/1', '4416/100'].
	 * @param mixed  $ref      The hemisphere letter.
	 * @param string $positive The letter of the positive hemisphere (N or E).
	 * @param string $negative The letter of the negative one (S or W).
	 * @param int    $limit    The largest valid number of degrees.
	 * @return float|null The coordinate to 7 decimals (about a centimetre), or null if it isn't valid.
	 */
	private static function coordinate( mixed $parts, mixed $ref, string $positive, string $negative, int $limit ): ?float {
		if ( ! is_array( $parts ) || ! $parts || count( $parts ) > 3 ) {
			return null;
		}

		$degrees = 0.0;
		foreach ( array_values( $parts ) as $i => $part ) {
			$value = self::rational( $part );
			if ( null === $value || $value < 0 ) {
				return null;
			}
			$degrees += $value / ( 60 ** $i );
		}

		$ref = strtoupper( self::text( $ref ) );
		if ( $negative === $ref ) {
			$degrees = -$degrees;
		} elseif ( $positive !== $ref ) {
			return null;
		}

		return abs( $degrees ) <= $limit ? round( $degrees, 7 ) : null;
	}

	/**
	 * A rational as PHP gives it, such as 4416/100, as a number.
	 *
	 * @param mixed $rational The rational.
	 */
	private static function rational( mixed $rational ): ?float {
		if ( ! is_string( $rational ) || ! preg_match( '#^(\d+)/(\d+)$#', $rational, $parts ) || 0 === (int) $parts[2] ) {
			return null;
		}

		return (int) $parts[1] / (int) $parts[2];
	}

	/**
	 * The camera's ID for an image, if it's a real one: 128 bits in hex, as EXIF defines it.
	 *
	 * @param mixed $image_id ImageUniqueID as written.
	 */
	private static function image_id( mixed $image_id ): string {
		$image_id = self::text( $image_id );
		// Some cameras fill it with zeros. Samsung phones write a camera model code ("F50XLPE00SM"),
		// the same in every photo, which would make each photo a copy of the last.
		if ( '' === trim( $image_id, '0' ) || ! preg_match( '/^[0-9A-Fa-f]{32}$/', $image_id ) ) {
			return '';
		}

		return $image_id;
	}

	/**
	 * A text tag's value without the spaces and nulls cameras pad it with.
	 *
	 * @param mixed $value The value.
	 */
	private static function text( mixed $value ): string {
		return is_string( $value ) ? trim( $value, " \0" ) : '';
	}
}
