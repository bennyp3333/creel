<?php
/**
 * Image_File class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * One image file as uploaded: what kind of image it is, and the same image with its metadata
 * removed.
 *
 * Metadata can say where and when a photo was taken and with what. creel keeps only what showing
 * the picture correctly needs: its rotation and its colour profile. The picture itself is copied
 * byte for byte, never re-encoded, so stripping loses no quality.
 *
 * This works on bytes alone, with no WordPress, so it's tested on its own.
 */
final class Image_File {

	/**
	 * How many of a file's first bytes tell what kind of image it is, enough for from_bytes() to
	 * say whether a file is an image before the rest of it is read.
	 */
	public const FORMAT_BYTES = 512;

	/**
	 * The parts of a JPEG kept besides the picture: JFIF's header, the colour profile and Adobe's
	 * colour transform, by marker and how their data starts.
	 */
	private const JPEG_KEPT = array(
		0xE0 => "JFIF\0",
		0xE2 => "ICC_PROFILE\0",
		0xEE => 'Adobe',
	);

	/**
	 * The PNG chunks kept: the picture and what showing it needs (colour, transparency, pixel
	 * size and animation). Text, times, EXIF and unknown chunks go.
	 */
	private const PNG_KEPT = array( 'IHDR', 'PLTE', 'IDAT', 'IEND', 'tRNS', 'cHRM', 'gAMA', 'iCCP', 'sBIT', 'sRGB', 'cICP', 'mDCv', 'cLLi', 'bKGD', 'pHYs', 'acTL', 'fcTL', 'fdAT' );

	/**
	 * The GIF application extensions kept: looping, and a colour profile.
	 */
	private const GIF_KEPT = array( 'NETSCAPE2.0', 'ANIMEXTS1.0', 'ICCRGBG1012' );

	/**
	 * The WebP chunks kept: the picture, its transparency and animation, and its colour profile.
	 */
	private const WEBP_KEPT = array( 'VP8X', 'ICCP', 'ANIM', 'ANMF', 'ALPH', 'VP8 ', 'VP8L' );

	/**
	 * Each format's name as people know it.
	 */
	private const NAMES = array(
		'jpeg' => 'JPEG',
		'png'  => 'PNG',
		'gif'  => 'GIF',
		'webp' => 'WebP',
		'tiff' => 'TIFF',
		'heif' => 'HEIC',
		'avif' => 'AVIF',
		'jxl'  => 'JPEG XL',
	);

	/**
	 * The formats creel can strip.
	 */
	private const STRIPPABLE = array( 'jpeg', 'png', 'gif', 'webp' );

	/**
	 * The brands an ISO media file (ftyp) names when it's an AVIF or HEIF image.
	 */
	private const AVIF_BRANDS = array( 'avif', 'avis' );
	private const HEIF_BRANDS = array( 'heic', 'heix', 'hevc', 'hevx', 'heim', 'heis', 'hevm', 'hevs', 'mif1', 'mif2', 'msf1' );

	/**
	 * The stripped image and the EXIF block found in it, once worked out.
	 *
	 * @var array{stripped: string, exif: string}|null
	 */
	private ?array $parts = null;

	/**
	 * Holds an image's bytes.
	 *
	 * @param string $bytes  The file's bytes.
	 * @param string $format What its bytes say it is.
	 */
	private function __construct( private string $bytes, private string $format ) {}

	/**
	 * The image in a file, going by its bytes rather than its name.
	 *
	 * @param string $bytes The file's bytes.
	 * @return self|null The image, or null if the file isn't an image that can carry where it was
	 *                   taken (a video or a document, say).
	 */
	public static function from_bytes( string $bytes ): ?self {
		$format = self::format_of( $bytes );
		return null === $format ? null : new self( $bytes, $format );
	}

	/**
	 * What kind of image it is: jpeg, png, gif or webp, which creel strips, or tiff, heif, avif
	 * or jxl (JPEG XL), which it can't yet.
	 */
	public function format(): string {
		return $this->format;
	}

	/**
	 * The kind of image as people know it, such as JPEG or HEIC.
	 */
	public function format_name(): string {
		return self::NAMES[ $this->format ];
	}

	/**
	 * Whether creel can strip this kind of image.
	 */
	public function can_strip(): bool {
		return in_array( $this->format, self::STRIPPABLE, true );
	}

	/**
	 * What creel reads from the image before stripping it: when and where it was taken, the
	 * camera's ID for it, and a hash of the file.
	 *
	 * @throws Unreadable_Image If the file is damaged or cut short.
	 */
	public function facts(): File_Facts {
		return File_Facts::read( $this->bytes, $this->parts()['exif'] );
	}

	/**
	 * The image with its metadata removed, keeping its rotation and colour profile.
	 *
	 * @throws Unreadable_Image If the file is damaged or cut short.
	 */
	public function stripped(): string {
		return $this->parts()['stripped'];
	}

	/**
	 * Splits the image into its stripped form and its EXIF block, once.
	 *
	 * @return array{stripped: string, exif: string}
	 * @throws Unreadable_Image If the file is damaged or cut short.
	 */
	private function parts(): array {
		$this->parts ??= match ( $this->format ) {
			'jpeg' => self::strip_jpeg( $this->bytes ),
			'png' => self::strip_png( $this->bytes ),
			'gif' => self::strip_gif( $this->bytes ),
			'webp' => self::strip_webp( $this->bytes ),
			default => throw new Unreadable_Image( 'creel can\'t strip this kind of image.' ),
		};
		return $this->parts;
	}

	/**
	 * What a file's first bytes say it is, if it's an image that can carry where it was taken.
	 *
	 * @param string $bytes The file's bytes.
	 * @return string|null The format, as format() names it, or null.
	 */
	private static function format_of( string $bytes ): ?string {
		$starts = array(
			"\xFF\xD8\xFF"                   => 'jpeg',
			"\x89PNG\r\n\x1A\n"              => 'png',
			'GIF87a'                         => 'gif',
			'GIF89a'                         => 'gif',
			"II*\0"                          => 'tiff',
			"MM\0*"                          => 'tiff',
			"\xFF\x0A"                       => 'jxl',
			"\0\0\0\x0CJXL \x0D\x0A\x87\x0A" => 'jxl',
		);
		foreach ( $starts as $start => $format ) {
			if ( str_starts_with( $bytes, $start ) ) {
				return $format;
			}
		}
		if ( str_starts_with( $bytes, 'RIFF' ) && 'WEBP' === substr( $bytes, 8, 4 ) ) {
			return 'webp';
		}

		// ISO media files (HEIF, AVIF, and also MP4 and QuickTime videos) name their brands first:
		// a major brand, a version, then the brands they're compatible with.
		if ( strlen( $bytes ) >= 16 && 'ftyp' === substr( $bytes, 4, 4 ) ) {
			$box_end = min( unpack( 'N', $bytes )[1], strlen( $bytes ) );
			$brands  = str_split( substr( $bytes, 8, 4 ) . substr( $bytes, 16, max( 0, $box_end - 16 ) ), 4 );
			if ( array_intersect( $brands, self::AVIF_BRANDS ) ) {
				return 'avif';
			}
			if ( array_intersect( $brands, self::HEIF_BRANDS ) ) {
				return 'heif';
			}
		}

		return null;
	}

	/**
	 * Strips a JPEG: its segments before the picture are kept only if they're needed to show it,
	 * and anything after the picture's end is dropped.
	 *
	 * @param string $jpeg The JPEG.
	 * @return array{stripped: string, exif: string} The stripped JPEG, and its EXIF block (a TIFF structure) or ''.
	 * @throws Unreadable_Image If the JPEG is damaged or cut short.
	 */
	private static function strip_jpeg( string $jpeg ): array {
		$length   = strlen( $jpeg );
		$stripped = "\xFF\xD8";
		$exif     = '';
		$at       = 2;

		while ( true ) {
			// Stray bytes before a marker are skipped and dropped, as JPEG decoders skip them.
			$at = $at < $length ? strpos( $jpeg, "\xFF", $at ) : false;
			if ( false === $at ) {
				throw new Unreadable_Image( 'The JPEG has no picture, or it is cut short.' );
			}
			// Markers may be padded with extra 0xFF bytes.
			while ( $at < $length && "\xFF" === $jpeg[ $at ] ) {
				++$at;
			}
			if ( $at >= $length ) {
				throw new Unreadable_Image( 'The JPEG ends in the middle of a marker.' );
			}
			$marker = ord( $jpeg[ $at ] );
			++$at;

			// The picture's end: nothing after it is kept.
			if ( 0xD9 === $marker ) {
				return array(
					'stripped' => $stripped . "\xFF\xD9",
					'exif'     => $exif,
				);
			}
			// Markers with no data.
			if ( 0x01 === $marker || ( $marker >= 0xD0 && $marker <= 0xD7 ) ) {
				$stripped .= "\xFF" . chr( $marker );
				continue;
			}

			if ( $at + 2 > $length ) {
				throw new Unreadable_Image( 'The JPEG ends in the middle of a segment.' );
			}
			$size = unpack( 'n', $jpeg, $at )[1];
			if ( $size < 2 || $at + $size > $length ) {
				throw new Unreadable_Image( 'A segment of the JPEG runs past its end.' );
			}
			$data    = substr( $jpeg, $at + 2, $size - 2 );
			$segment = "\xFF" . chr( $marker ) . substr( $jpeg, $at, $size );
			$at     += $size;

			if ( 0xE1 === $marker && '' === $exif && str_starts_with( $data, "Exif\0\0" ) ) {
				$exif      = substr( $data, 6 );
				$stripped .= self::jpeg_rotation( $exif );
			} elseif ( ( $marker >= 0xE0 && $marker <= 0xEF ) || 0xFE === $marker ) {
				// APP segments and comments hold metadata. Keep only the ones the picture needs.
				if ( isset( self::JPEG_KEPT[ $marker ] ) && str_starts_with( $data, self::JPEG_KEPT[ $marker ] ) ) {
					$stripped .= $segment;
				}
			} else {
				$stripped .= $segment;
			}

			// A scan's compressed picture follows its header, up to the next marker.
			if ( 0xDA === $marker ) {
				$end       = self::jpeg_scan_end( $jpeg, $at );
				$stripped .= substr( $jpeg, $at, $end - $at );
				$at        = $end;
				if ( $at >= $length ) {
					// Cut short in the picture: show what there is, as browsers do.
					return array(
						'stripped' => $stripped . "\xFF\xD9",
						'exif'     => $exif,
					);
				}
			}
		}
	}

	/**
	 * Where a scan's compressed data ends: at the next marker, skipping the 0xFF bytes that are
	 * part of the data (followed by 0x00) and restart markers.
	 *
	 * @param string $jpeg The JPEG.
	 * @param int    $at   Where the scan's data starts.
	 * @return int Where the next marker starts, or the JPEG's length if there's none.
	 */
	private static function jpeg_scan_end( string $jpeg, int $at ): int {
		$length = strlen( $jpeg );
		while ( true ) {
			$at = strpos( $jpeg, "\xFF", $at );
			if ( false === $at || $at + 1 >= $length ) {
				return $length;
			}
			$next = ord( $jpeg[ $at + 1 ] );
			if ( 0x00 === $next || ( $next >= 0xD0 && $next <= 0xD7 ) ) {
				$at += 2;
			} elseif ( 0xFF === $next ) {
				++$at;
			} else {
				return $at;
			}
		}
	}

	/**
	 * The EXIF segment a stripped JPEG keeps: the rotation alone, or nothing if it isn't turned.
	 *
	 * @param string $exif The original EXIF block.
	 */
	private static function jpeg_rotation( string $exif ): string {
		$tiff = self::rotation_exif( $exif );
		return '' === $tiff ? '' : "\xFF\xE1" . pack( 'n', 2 + 6 + strlen( $tiff ) ) . "Exif\0\0" . $tiff;
	}

	/**
	 * Strips a PNG: it keeps the chunks that make up the picture and how it's shown, and drops
	 * anything after IEND.
	 *
	 * @param string $png The PNG.
	 * @return array{stripped: string, exif: string} The stripped PNG, and its EXIF block or ''.
	 * @throws Unreadable_Image If the PNG is damaged or cut short.
	 */
	private static function strip_png( string $png ): array {
		$length   = strlen( $png );
		$stripped = substr( $png, 0, 8 );
		$exif     = '';
		$at       = 8;

		while ( true ) {
			if ( $at + 12 > $length ) {
				throw new Unreadable_Image( 'The PNG ends before its IEND chunk.' );
			}
			$size = unpack( 'N', $png, $at )[1];
			if ( $size > $length - $at - 12 ) {
				throw new Unreadable_Image( 'A chunk of the PNG runs past its end.' );
			}
			$type = substr( $png, $at + 4, 4 );

			if ( 'eXIf' === $type ) {
				if ( '' === $exif ) {
					$exif      = substr( $png, $at + 8, $size );
					$rotation  = self::rotation_exif( $exif );
					$stripped .= '' === $rotation ? '' : pack( 'N', strlen( $rotation ) ) . 'eXIf' . $rotation . pack( 'N', crc32( 'eXIf' . $rotation ) );
				}
			} elseif ( in_array( $type, self::PNG_KEPT, true ) ) {
				$stripped .= substr( $png, $at, 12 + $size );
			}
			$at += 12 + $size;

			if ( 'IEND' === $type ) {
				return array(
					'stripped' => $stripped,
					'exif'     => $exif,
				);
			}
		}
	}

	/**
	 * Strips a GIF: it keeps the pictures and the extensions that show them (timing, looping and
	 * a colour profile), and drops comments, XMP and anything after the trailer. GIFs have no EXIF.
	 *
	 * @param string $gif The GIF.
	 * @return array{stripped: string, exif: string} The stripped GIF, and '' for its EXIF block.
	 * @throws Unreadable_Image If the GIF is damaged or cut short.
	 */
	private static function strip_gif( string $gif ): array {
		$length = strlen( $gif );
		if ( $length < 13 ) {
			throw new Unreadable_Image( 'The GIF is cut short.' );
		}
		// The header and screen descriptor, then the global colour table if there is one.
		$at       = 13 + self::gif_colour_table_size( ord( $gif[10] ) );
		$stripped = substr( $gif, 0, $at );

		while ( true ) {
			if ( $at >= $length ) {
				throw new Unreadable_Image( 'The GIF ends before its trailer.' );
			}

			switch ( $gif[ $at ] ) {
				case ';':
					return array(
						'stripped' => $stripped . ';',
						'exif'     => '',
					);

				case ',':
					// A picture: its descriptor, its own colour table, its code size, then its data.
					if ( $at + 10 > $length ) {
						throw new Unreadable_Image( 'The GIF ends in the middle of a picture.' );
					}
					$end       = self::gif_blocks_end( $gif, $at + 10 + self::gif_colour_table_size( ord( $gif[ $at + 9 ] ) ) + 1 );
					$stripped .= substr( $gif, $at, $end - $at );
					$at        = $end;
					break;

				case '!':
					// An extension: its label, then its data. Comments (0xFE) and unknown
					// application extensions (0xFF) are dropped.
					$label = ord( $gif[ $at + 1 ] ?? "\0" );
					$end   = self::gif_blocks_end( $gif, $at + 2 );
					if ( 0xFE !== $label && ( 0xFF !== $label || in_array( substr( $gif, $at + 3, 11 ), self::GIF_KEPT, true ) ) ) {
						$stripped .= substr( $gif, $at, $end - $at );
					}
					$at = $end;
					break;

				default:
					throw new Unreadable_Image( 'The GIF has a block creel doesn\'t know.' );
			}
		}
	}

	/**
	 * The size of the colour table a GIF's flags byte announces.
	 *
	 * @param int $flags The flags of the screen or picture descriptor.
	 */
	private static function gif_colour_table_size( int $flags ): int {
		return $flags & 0x80 ? 3 * ( 2 << ( $flags & 0x07 ) ) : 0;
	}

	/**
	 * Where a run of GIF data blocks ends: after the empty block that closes it.
	 *
	 * @param string $gif The GIF.
	 * @param int    $at  Where the first block starts.
	 * @throws Unreadable_Image If the GIF ends first.
	 */
	private static function gif_blocks_end( string $gif, int $at ): int {
		$length = strlen( $gif );
		while ( true ) {
			if ( $at >= $length ) {
				throw new Unreadable_Image( 'The GIF ends in the middle of a block.' );
			}
			$size = ord( $gif[ $at ] );
			$at  += 1 + $size;
			if ( 0 === $size ) {
				return $at;
			}
		}
	}

	/**
	 * Strips a WebP: it keeps the chunks that make up the picture and its colour profile, drops
	 * XMP and anything after the file's end, and keeps only the rotation from EXIF.
	 *
	 * @param string $webp The WebP.
	 * @return array{stripped: string, exif: string} The stripped WebP, and its EXIF block or ''.
	 * @throws Unreadable_Image If the WebP is damaged or cut short.
	 */
	private static function strip_webp( string $webp ): array {
		$length = strlen( $webp );
		$end    = $length >= 12 ? 8 + unpack( 'V', $webp, 4 )[1] : PHP_INT_MAX;
		if ( $end > $length ) {
			throw new Unreadable_Image( 'The WebP is cut short.' );
		}

		$chunks = array();
		$exif   = '';
		$at     = 12;
		while ( $at < $end ) {
			if ( $at + 8 > $end ) {
				throw new Unreadable_Image( 'The WebP ends in the middle of a chunk.' );
			}
			$code = substr( $webp, $at, 4 );
			$size = unpack( 'V', $webp, $at + 4 )[1];
			if ( $size > $end - $at - 8 ) {
				throw new Unreadable_Image( 'A chunk of the WebP runs past its end.' );
			}
			$data = substr( $webp, $at + 8, $size );
			$at  += 8 + $size + ( $size % 2 );

			if ( 'EXIF' === $code ) {
				if ( '' === $exif ) {
					// Some programs write EXIF's JPEG header here too.
					$exif     = str_starts_with( $data, "Exif\0\0" ) ? substr( $data, 6 ) : $data;
					$rotation = self::rotation_exif( $exif );
					if ( '' !== $rotation ) {
						$chunks[] = array( 'EXIF', $rotation );
					}
				}
			} elseif ( in_array( $code, self::WEBP_KEPT, true ) ) {
				$chunks[] = array( $code, $data );
			}
		}

		// The extended header's flags say what the file holds: never XMP now, and EXIF only for a rotation.
		$has_exif = in_array( 'EXIF', array_column( $chunks, 0 ), true );
		$body     = '';
		foreach ( $chunks as list( $code, $data ) ) {
			if ( 'VP8X' === $code && '' !== $data ) {
				$data[0] = chr( ( ord( $data[0] ) & ~0x0C ) | ( $has_exif ? 0x08 : 0 ) );
			}
			$body .= $code . pack( 'V', strlen( $data ) ) . $data . ( strlen( $data ) % 2 ? "\0" : '' );
		}

		return array(
			'stripped' => 'RIFF' . pack( 'V', 4 + strlen( $body ) ) . 'WEBP' . $body,
			'exif'     => $exif,
		);
	}

	/**
	 * An EXIF block holding only the rotation of the one given, or '' if the image isn't turned.
	 *
	 * @param string $exif An EXIF block (a TIFF structure).
	 */
	private static function rotation_exif( string $exif ): string {
		$orientation = self::orientation( $exif );
		if ( 1 === $orientation ) {
			return '';
		}

		// Big-endian: the header, then IFD0 at byte 8 with one entry, Orientation (a SHORT), and no next directory.
		return "MM\0\x2A" . pack( 'N', 8 ) . pack( 'n', 1 ) . pack( 'nnN', 0x0112, 3, 1 ) . pack( 'n', $orientation ) . "\0\0" . pack( 'N', 0 );
	}

	/**
	 * How an EXIF block says to turn its image, from its Orientation tag: 1 (as stored) to 8.
	 *
	 * @param string $exif An EXIF block (a TIFF structure).
	 */
	private static function orientation( string $exif ): int {
		$length = strlen( $exif );
		$order  = substr( $exif, 0, 2 );
		if ( $length < 8 || ( 'II' !== $order && 'MM' !== $order ) ) {
			return 1;
		}
		$u16 = 'II' === $order ? 'v' : 'n';
		$ifd = unpack( 'II' === $order ? 'V' : 'N', $exif, 4 )[1];
		if ( $ifd + 2 > $length ) {
			return 1;
		}

		$entries = unpack( $u16, $exif, $ifd )[1];
		for ( $i = 0; $i < $entries; $i++ ) {
			$entry = $ifd + 2 + 12 * $i;
			if ( $entry + 12 > $length ) {
				break;
			}
			if ( 0x0112 === unpack( $u16, $exif, $entry )[1] ) {
				$value = 3 === unpack( $u16, $exif, $entry + 2 )[1] ? unpack( $u16, $exif, $entry + 8 )[1] : 1;
				return $value >= 1 && $value <= 8 ? $value : 1;
			}
		}

		return 1;
	}
}
