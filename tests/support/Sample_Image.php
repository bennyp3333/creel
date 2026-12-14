<?php
/**
 * Sample_Image: made-up photos for creel's tests.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

/**
 * Builds small image files carrying what cameras and phones write into them: when and where the
 * photo was taken, the camera, an image ID, a rotation, a colour profile, XMP, an IPTC caption,
 * comments and data after the image's end.
 *
 * GD draws the picture: the left half red and the right half blue, so a test can tell which
 * way up it's shown. Positions are made up, out at sea; the repo never holds the owner's photos.
 * The one real photo, an iPhone HEIC under the MIT License with no position, gets the sample's
 * metadata in place of its own.
 */
final class Sample_Image {

	/**
	 * The iPhone HEIC, and where its Exif and XMP items' bytes are in it, as its iloc box says.
	 */
	private const IPHONE_HEIC      = __DIR__ . '/iphone.heic';
	private const IPHONE_HEIC_EXIF = array( 1779, 2586 );
	private const IPHONE_HEIC_XMP  = array( 4365, 2543 );

	/**
	 * EXIF value types.
	 */
	public const BYTE      = 1;
	public const ASCII     = 2;
	public const SHORT     = 3;
	public const LONG      = 4;
	public const RATIONAL  = 5;
	public const UNDEFINED = 7;

	/**
	 * The EXIF directories a sample can hold tags in.
	 */
	public const IFD0 = 'ifd0';
	public const EXIF = 'exif';
	public const GPS  = 'gps';

	/**
	 * Tags by directory: tag => [type, value].
	 *
	 * @var array<string, array<int, array{0: int, 1: mixed}>>
	 */
	private array $tags = array(
		self::IFD0 => array(),
		self::EXIF => array(),
		self::GPS  => array(),
	);

	/**
	 * Whether the EXIF block is big-endian (Motorola, as iPhones write it) rather than little-endian.
	 *
	 * @var bool
	 */
	private bool $big_endian = false;

	/**
	 * A colour profile, or ''.
	 *
	 * @var string
	 */
	private string $icc_profile = '';

	/**
	 * An XMP packet, or ''.
	 *
	 * @var string
	 */
	private string $xmp = '';

	/**
	 * A comment, or ''.
	 *
	 * @var string
	 */
	private string $comment = '';

	/**
	 * An IPTC caption (JPEG only), or ''.
	 *
	 * @var string
	 */
	private string $iptc_caption = '';

	/**
	 * Extra JPEG segments, as marker => data.
	 *
	 * @var array<int, array{0: int, 1: string}>
	 */
	private array $segments = array();

	/**
	 * Bytes after the image's end, as phones append them (Samsung's trailer, a motion photo's video).
	 *
	 * @var string
	 */
	private string $trailer = '';

	/**
	 * Starts a sample.
	 *
	 * @param string $format jpeg, png, gif, webp or heic.
	 * @param int    $width  The picture's width as stored, in pixels.
	 * @param int    $height The picture's height as stored, in pixels.
	 */
	private function __construct( private string $format, private int $width, private int $height ) {}

	/**
	 * A JPEG photo.
	 *
	 * @param int $width  Width as stored.
	 * @param int $height Height as stored.
	 */
	public static function jpeg( int $width = 40, int $height = 20 ): self {
		return new self( 'jpeg', $width, $height );
	}

	/**
	 * A PNG image.
	 *
	 * @param int $width  Width as stored.
	 * @param int $height Height as stored.
	 */
	public static function png( int $width = 40, int $height = 20 ): self {
		return new self( 'png', $width, $height );
	}

	/**
	 * A GIF image that loops, as animated GIFs do.
	 *
	 * @param int $width  Width as stored.
	 * @param int $height Height as stored.
	 */
	public static function gif( int $width = 40, int $height = 20 ): self {
		return new self( 'gif', $width, $height );
	}

	/**
	 * A WebP image, in WebP's extended form when it carries metadata.
	 *
	 * @param int $width  Width as stored.
	 * @param int $height Height as stored.
	 */
	public static function webp( int $width = 40, int $height = 20 ): self {
		return new self( 'webp', $width, $height );
	}

	/**
	 * An iPhone's HEIC photo, 1512 × 850: a real iPhone file (see iphone.heic.txt), with the
	 * sample's EXIF block, big-endian as iPhones write it, and XMP packet in place of its own. It
	 * keeps none of the photo's own metadata but its colour profile, and has no colour profile,
	 * comment, caption, segment or trailer of the sample's.
	 */
	public static function iphone_heic(): self {
		return ( new self( 'heic', 1512, 850 ) )->big_endian();
	}

	/**
	 * When the photo was taken: EXIF's DateTimeOriginal, SubSecTimeOriginal and OffsetTimeOriginal.
	 *
	 * @param string $date_time   As EXIF writes it, such as 2026:06:14 06:32:10.
	 * @param string $sub_seconds Digits of a second, such as 47, or '' for none.
	 * @param string $offset      Such as -05:00, or '' for none.
	 */
	public function taken( string $date_time, string $sub_seconds = '', string $offset = '' ): self {
		return $this->timed( 0x9003, 0x9291, 0x9011, $date_time, $sub_seconds, $offset );
	}

	/**
	 * When the photo was digitized: EXIF's DateTimeDigitized, SubSecTimeDigitized and OffsetTimeDigitized.
	 *
	 * @param string $date_time   As EXIF writes it.
	 * @param string $sub_seconds Digits of a second, or ''.
	 * @param string $offset      Such as +02:00, or ''.
	 */
	public function digitized( string $date_time, string $sub_seconds = '', string $offset = '' ): self {
		return $this->timed( 0x9004, 0x9292, 0x9012, $date_time, $sub_seconds, $offset );
	}

	/**
	 * Where the photo was taken, as GPS tags in degrees, minutes and seconds.
	 *
	 * @param float $latitude  Degrees north (negative for south).
	 * @param float $longitude Degrees east (negative for west).
	 */
	public function at( float $latitude, float $longitude ): self {
		$this->tags[ self::GPS ][0x0000] = array( self::BYTE, "\x02\x03\x00\x00" );
		$this->tags[ self::GPS ][0x0001] = array( self::ASCII, $latitude < 0 ? 'S' : 'N' );
		$this->tags[ self::GPS ][0x0002] = array( self::RATIONAL, self::degrees( abs( $latitude ) ) );
		$this->tags[ self::GPS ][0x0003] = array( self::ASCII, $longitude < 0 ? 'W' : 'E' );
		$this->tags[ self::GPS ][0x0004] = array( self::RATIONAL, self::degrees( abs( $longitude ) ) );

		return $this;
	}

	/**
	 * The camera's ID for this one photo: EXIF's ImageUniqueID.
	 *
	 * @param string $id Such as a 32-character hex string.
	 */
	public function with_image_id( string $id ): self {
		return $this->with_tag( self::EXIF, 0xA420, self::ASCII, $id );
	}

	/**
	 * How the photo is turned for display: EXIF's Orientation, such as 6 for a phone held upright.
	 *
	 * @param int $orientation 1 to 8.
	 */
	public function turned( int $orientation ): self {
		return $this->with_tag( self::IFD0, 0x0112, self::SHORT, $orientation );
	}

	/**
	 * The camera's maker: EXIF's Make.
	 *
	 * @param string $make A made-up name, easy to search for in a file.
	 */
	public function by_camera( string $make ): self {
		return $this->with_tag( self::IFD0, 0x010F, self::ASCII, $make );
	}

	/**
	 * Any EXIF tag, such as a broken one.
	 *
	 * @param string $ifd   self::IFD0, self::EXIF or self::GPS.
	 * @param int    $tag   The tag's number.
	 * @param int    $type  Its type, such as self::ASCII.
	 * @param mixed  $value A string (BYTE, ASCII, UNDEFINED), an int (SHORT, LONG), or [[numerator, denominator], …] (RATIONAL).
	 */
	public function with_tag( string $ifd, int $tag, int $type, mixed $value ): self {
		$this->tags[ $ifd ][ $tag ] = array( $type, $value );
		return $this;
	}

	/**
	 * Leaves out an EXIF tag set before.
	 *
	 * @param string $ifd self::IFD0, self::EXIF or self::GPS.
	 * @param int    $tag The tag's number.
	 */
	public function without_tag( string $ifd, int $tag ): self {
		unset( $this->tags[ $ifd ][ $tag ] );
		return $this;
	}

	/**
	 * Writes the EXIF block big-endian, as iPhones do.
	 */
	public function big_endian(): self {
		$this->big_endian = true;
		return $this;
	}

	/**
	 * A minimal colour profile that image libraries accept: an ICC header for an RGB display,
	 * with no tags. (libpng checks a PNG's profile before showing it.)
	 */
	public static function colour_profile(): string {
		$header = pack( 'N', 132 ) . 'none' . pack( 'N', 0x02100000 ) . 'mntrRGB XYZ '
			. str_repeat( "\0", 12 ) . 'acsp' . str_repeat( "\0", 24 ) . pack( 'N', 0 )
			. pack( 'NNN', 0xF6D6, 0x10000, 0xD32D ) . str_repeat( "\0", 48 );

		return $header . pack( 'N', 0 );
	}

	/**
	 * Embeds a colour profile.
	 *
	 * @param string $profile The profile's bytes.
	 */
	public function with_icc_profile( string $profile ): self {
		$this->icc_profile = $profile;
		return $this;
	}

	/**
	 * Embeds an XMP packet.
	 *
	 * @param string $xmp The packet.
	 */
	public function with_xmp( string $xmp ): self {
		$this->xmp = $xmp;
		return $this;
	}

	/**
	 * Embeds a comment.
	 *
	 * @param string $comment The comment.
	 */
	public function with_comment( string $comment ): self {
		$this->comment = $comment;
		return $this;
	}

	/**
	 * Embeds an IPTC caption, which WordPress reads into a photo's caption (JPEG only).
	 *
	 * @param string $caption The caption.
	 */
	public function with_iptc_caption( string $caption ): self {
		$this->iptc_caption = $caption;
		return $this;
	}

	/**
	 * Adds a JPEG segment, such as Adobe's APP14 or a Multi-Picture Format APP2.
	 *
	 * @param int    $marker The marker's second byte, such as 0xEE for APP14.
	 * @param string $data   The segment's data, after its length.
	 */
	public function with_segment( int $marker, string $data ): self {
		$this->segments[] = array( $marker, $data );
		return $this;
	}

	/**
	 * Appends bytes after the image's end.
	 *
	 * @param string $trailer The bytes.
	 */
	public function with_trailer( string $trailer ): self {
		$this->trailer = $trailer;
		return $this;
	}

	/**
	 * The file's bytes.
	 */
	public function bytes(): string {
		return match ( $this->format ) {
			'jpeg' => $this->jpeg_bytes(),
			'png'  => $this->png_bytes(),
			'gif'  => $this->gif_bytes(),
			'webp' => $this->webp_bytes(),
			'heic' => $this->heic_bytes(),
		};
	}

	/**
	 * Writes the file into a folder.
	 *
	 * @param string $dir  The folder.
	 * @param string $name The file's name.
	 * @return string The file's path.
	 */
	public function save_in( string $dir, string $name ): string {
		$path = rtrim( $dir, '/\\' ) . '/' . $name;
		file_put_contents( $path, $this->bytes() );
		return $path;
	}

	/**
	 * The EXIF block: a TIFF structure with IFD0, then the Exif and GPS directories, or '' when
	 * the sample has no EXIF tags.
	 */
	private function exif_block(): string {
		$ifd0 = $this->tags[ self::IFD0 ];
		$exif = $this->tags[ self::EXIF ];
		$gps  = $this->tags[ self::GPS ];
		if ( $exif ) {
			$ifd0[0x8769] = array( self::LONG, 0 );
		}
		if ( $gps ) {
			$ifd0[0x8825] = array( self::LONG, 0 );
		}
		if ( ! $ifd0 ) {
			return '';
		}

		// IFD0 follows the 8-byte header, then the Exif directory, then the GPS directory.
		$exif_at = 8 + $this->ifd_size( $ifd0 );
		$gps_at  = $exif_at + ( $exif ? $this->ifd_size( $exif ) : 0 );
		if ( $exif ) {
			$ifd0[0x8769] = array( self::LONG, $exif_at );
		}
		if ( $gps ) {
			$ifd0[0x8825] = array( self::LONG, $gps_at );
		}

		return ( $this->big_endian ? 'MM' : 'II' ) . $this->u16( 42 ) . $this->u32( 8 )
			. $this->ifd( $ifd0, 8 )
			. ( $exif ? $this->ifd( $exif, $exif_at ) : '' )
			. ( $gps ? $this->ifd( $gps, $gps_at ) : '' );
	}

	/**
	 * Sets a time tag with its sub-seconds and offset.
	 *
	 * @param int    $time_tag      The date and time tag.
	 * @param int    $sub_tag       The sub-seconds tag.
	 * @param int    $offset_tag    The offset tag.
	 * @param string $date_time     The date and time.
	 * @param string $sub_seconds   The sub-seconds, or ''.
	 * @param string $offset        The offset, or ''.
	 */
	private function timed( int $time_tag, int $sub_tag, int $offset_tag, string $date_time, string $sub_seconds, string $offset ): self {
		$this->with_tag( self::EXIF, $time_tag, self::ASCII, $date_time );
		if ( '' !== $sub_seconds ) {
			$this->with_tag( self::EXIF, $sub_tag, self::ASCII, $sub_seconds );
		}
		if ( '' !== $offset ) {
			$this->with_tag( self::EXIF, $offset_tag, self::ASCII, $offset );
		}

		return $this;
	}

	/**
	 * Degrees as EXIF's three rationals: degrees, minutes and seconds (to 1/10000).
	 *
	 * @param float $degrees Positive degrees.
	 * @return array<int, array{0: int, 1: int}>
	 */
	private static function degrees( float $degrees ): array {
		$whole   = (int) floor( $degrees );
		$minutes = ( $degrees - $whole ) * 60;
		$minute  = (int) floor( $minutes );
		$seconds = ( $minutes - $minute ) * 60;

		return array( array( $whole, 1 ), array( $minute, 1 ), array( (int) round( $seconds * 10000 ), 10000 ) );
	}

	/**
	 * The bytes a directory takes: its entries, the next-directory offset and its longer values.
	 *
	 * @param array<int, array{0: int, 1: mixed}> $entries Tag => [type, value].
	 */
	private function ifd_size( array $entries ): int {
		$size = 2 + 12 * count( $entries ) + 4;
		foreach ( $entries as list( $type, $value ) ) {
			$length = strlen( $this->value_bytes( $type, $value ) );
			if ( $length > 4 ) {
				$size += $length + ( $length % 2 );
			}
		}

		return $size;
	}

	/**
	 * One directory, its values after it.
	 *
	 * @param array<int, array{0: int, 1: mixed}> $entries Tag => [type, value].
	 * @param int                                 $at      Where the directory starts in the TIFF structure.
	 */
	private function ifd( array $entries, int $at ): string {
		ksort( $entries );
		$values_at = $at + 2 + 12 * count( $entries ) + 4;
		$head      = $this->u16( count( $entries ) );
		$values    = '';

		foreach ( $entries as $tag => list( $type, $value ) ) {
			$bytes = $this->value_bytes( $type, $value );
			$count = match ( $type ) {
				self::SHORT => strlen( $bytes ) / 2,
				self::LONG => strlen( $bytes ) / 4,
				self::RATIONAL => strlen( $bytes ) / 8,
				default => strlen( $bytes ),
			};
			$head .= $this->u16( $tag ) . $this->u16( $type ) . $this->u32( $count );
			if ( strlen( $bytes ) <= 4 ) {
				$head .= str_pad( $bytes, 4, "\0" );
			} else {
				$head   .= $this->u32( $values_at + strlen( $values ) );
				$values .= $bytes . ( strlen( $bytes ) % 2 ? "\0" : '' );
			}
		}

		return $head . $this->u32( 0 ) . $values;
	}

	/**
	 * A tag's value as bytes.
	 *
	 * @param int   $type  The tag's type.
	 * @param mixed $value Its value.
	 */
	private function value_bytes( int $type, mixed $value ): string {
		return match ( $type ) {
			self::ASCII => $value . "\0",
			self::SHORT => $this->u16( $value ),
			self::LONG => $this->u32( $value ),
			self::RATIONAL => implode( '', array_map( fn( array $part ): string => $this->u32( $part[0] ) . $this->u32( $part[1] ), $value ) ),
			default => (string) $value,
		};
	}

	/**
	 * A 16-bit number in the EXIF block's byte order.
	 *
	 * @param int $number The number.
	 */
	private function u16( int $number ): string {
		return pack( $this->big_endian ? 'n' : 'v', $number );
	}

	/**
	 * A 32-bit number in the EXIF block's byte order.
	 *
	 * @param int $number The number.
	 */
	private function u32( int $number ): string {
		return pack( $this->big_endian ? 'N' : 'V', $number );
	}

	/**
	 * The picture: red on the left, blue on the right.
	 */
	private function picture(): GdImage {
		$picture = imagecreatetruecolor( $this->width, $this->height );
		imagefilledrectangle( $picture, 0, 0, intdiv( $this->width, 2 ) - 1, $this->height - 1, imagecolorallocate( $picture, 255, 0, 0 ) );
		imagefilledrectangle( $picture, intdiv( $this->width, 2 ), 0, $this->width - 1, $this->height - 1, imagecolorallocate( $picture, 0, 0, 255 ) );

		return $picture;
	}

	/**
	 * A JPEG with its metadata segments after JFIF's, as cameras write them.
	 */
	private function jpeg_bytes(): string {
		ob_start();
		imagejpeg( $this->picture(), null, 90 );
		$plain = (string) ob_get_clean();

		// GD writes SOI then JFIF's APP0.
		$app0_end = 4 + unpack( 'n', $plain, 4 )[1];
		$segments = '';

		$exif = $this->exif_block();
		if ( '' !== $exif ) {
			$segments .= self::jpeg_segment( 0xE1, "Exif\0\0" . $exif );
		}
		if ( '' !== $this->xmp ) {
			$segments .= self::jpeg_segment( 0xE1, "http://ns.adobe.com/xap/1.0/\0" . $this->xmp );
		}
		if ( '' !== $this->icc_profile ) {
			$chunks = str_split( $this->icc_profile, 65519 );
			foreach ( $chunks as $i => $chunk ) {
				$segments .= self::jpeg_segment( 0xE2, "ICC_PROFILE\0" . chr( $i + 1 ) . chr( count( $chunks ) ) . $chunk );
			}
		}
		if ( '' !== $this->iptc_caption ) {
			$iptc      = "\x1C\x02\x78" . pack( 'n', strlen( $this->iptc_caption ) ) . $this->iptc_caption;
			$iptc     .= strlen( $iptc ) % 2 ? "\0" : '';
			$segments .= self::jpeg_segment( 0xED, "Photoshop 3.0\0" . '8BIM' . pack( 'n', 0x0404 ) . "\0\0" . pack( 'N', strlen( $iptc ) ) . $iptc );
		}
		foreach ( $this->segments as list( $marker, $data ) ) {
			$segments .= self::jpeg_segment( $marker, $data );
		}
		if ( '' !== $this->comment ) {
			$segments .= self::jpeg_segment( 0xFE, $this->comment );
		}

		return substr( $plain, 0, $app0_end ) . $segments . substr( $plain, $app0_end ) . $this->trailer;
	}

	/**
	 * A JPEG segment.
	 *
	 * @param int    $marker The marker's second byte.
	 * @param string $data   The data after the length.
	 */
	private static function jpeg_segment( int $marker, string $data ): string {
		return "\xFF" . chr( $marker ) . pack( 'n', strlen( $data ) + 2 ) . $data;
	}

	/**
	 * A PNG with its metadata chunks after IHDR.
	 */
	private function png_bytes(): string {
		ob_start();
		imagepng( $this->picture() );
		$plain = (string) ob_get_clean();

		// The 8-byte signature, then IHDR's 25 bytes.
		$chunks = '';
		if ( '' !== $this->icc_profile ) {
			// Stored uncompressed: libpng warns about short compressed profiles before checking them.
			$chunks .= self::png_chunk( 'iCCP', "Sample profile\0\0" . gzcompress( $this->icc_profile, 0 ) );
		}
		$exif = $this->exif_block();
		if ( '' !== $exif ) {
			$chunks .= self::png_chunk( 'eXIf', $exif );
		}
		if ( '' !== $this->comment ) {
			$chunks .= self::png_chunk( 'tEXt', "Comment\0" . $this->comment );
			$chunks .= self::png_chunk( 'zTXt', "Description\0\0" . gzcompress( $this->comment ) );
			$chunks .= self::png_chunk( 'tIME', pack( 'nCCCCC', 2026, 6, 14, 6, 32, 10 ) );
		}
		if ( '' !== $this->xmp ) {
			$chunks .= self::png_chunk( 'iTXt', "XML:com.adobe.xmp\0\0\0\0\0" . $this->xmp );
		}

		return substr( $plain, 0, 33 ) . $chunks . substr( $plain, 33 ) . $this->trailer;
	}

	/**
	 * A PNG chunk.
	 *
	 * @param string $type The chunk's four-letter type.
	 * @param string $data Its data.
	 */
	private static function png_chunk( string $type, string $data ): string {
		return pack( 'N', strlen( $data ) ) . $type . $data . pack( 'N', crc32( $type . $data ) );
	}

	/**
	 * A GIF with a looping extension, and its metadata extensions, before the picture.
	 */
	private function gif_bytes(): string {
		ob_start();
		imagegif( $this->picture() );
		$plain = (string) ob_get_clean();

		// The header and screen descriptor, then the global colour table if there is one.
		$flags    = ord( $plain[10] );
		$head_end = 13 + ( $flags & 0x80 ? 3 * ( 2 << ( $flags & 0x07 ) ) : 0 );

		$extensions = "\x21\xFF\x0BNETSCAPE2.0\x03\x01\x00\x00\x00";
		if ( '' !== $this->comment ) {
			$extensions .= "\x21\xFE" . self::gif_sub_blocks( $this->comment );
		}
		if ( '' !== $this->xmp ) {
			$extensions .= "\x21\xFF\x0BXMP DataXMP" . self::gif_sub_blocks( $this->xmp );
		}

		return substr( $plain, 0, $head_end ) . $extensions . substr( $plain, $head_end ) . $this->trailer;
	}

	/**
	 * Data as GIF sub-blocks, ending with an empty one.
	 *
	 * @param string $data The data.
	 */
	private static function gif_sub_blocks( string $data ): string {
		$blocks = '';
		foreach ( str_split( $data, 255 ) as $block ) {
			$blocks .= chr( strlen( $block ) ) . $block;
		}

		return $blocks . "\0";
	}

	/**
	 * A WebP: GD's picture, wrapped in the extended form with its metadata chunks.
	 */
	private function webp_bytes(): string {
		ob_start();
		imagewebp( $this->picture(), null, 90 );
		$plain   = (string) ob_get_clean();
		$picture = substr( $plain, 12 );
		$exif    = $this->exif_block();

		if ( '' === $exif && '' === $this->xmp && '' === $this->icc_profile ) {
			return $plain . $this->trailer;
		}

		$flags = ( '' !== $this->icc_profile ? 0x20 : 0 ) | ( '' !== $exif ? 0x08 : 0 ) | ( '' !== $this->xmp ? 0x04 : 0 );
		$body  = self::webp_chunk( 'VP8X', chr( $flags ) . "\0\0\0" . substr( pack( 'V', $this->width - 1 ), 0, 3 ) . substr( pack( 'V', $this->height - 1 ), 0, 3 ) );
		if ( '' !== $this->icc_profile ) {
			$body .= self::webp_chunk( 'ICCP', $this->icc_profile );
		}
		$body .= $picture;
		if ( '' !== $exif ) {
			$body .= self::webp_chunk( 'EXIF', $exif );
		}
		if ( '' !== $this->xmp ) {
			$body .= self::webp_chunk( 'XMP ', $this->xmp );
		}

		return 'RIFF' . pack( 'V', 4 + strlen( $body ) ) . 'WEBP' . $body . $this->trailer;
	}

	/**
	 * A WebP chunk, padded to an even length.
	 *
	 * @param string $fourcc The chunk's four-character code.
	 * @param string $data   Its data.
	 */
	private static function webp_chunk( string $fourcc, string $data ): string {
		return $fourcc . pack( 'V', strlen( $data ) ) . $data . ( strlen( $data ) % 2 ? "\0" : '' );
	}

	/**
	 * The iPhone HEIC with the sample's EXIF block and XMP packet in place of its own. HEIF keeps
	 * them as items of their own in the file, so each is written over its item's bytes and padded
	 * to its length, and the rest of the file stays as the iPhone wrote it.
	 */
	private function heic_bytes(): string {
		$heic = (string) file_get_contents( self::IPHONE_HEIC );
		// An Exif item starts with the offset to its TIFF structure, past EXIF's JPEG header, as iPhones write it.
		$heic = self::heic_item( $heic, self::IPHONE_HEIC_EXIF, "\0\0\0\x06Exif\0\0" . $this->exif_block(), "\0" );

		return self::heic_item( $heic, self::IPHONE_HEIC_XMP, $this->xmp, ' ' );
	}

	/**
	 * A HEIC with one of its items' bytes written over.
	 *
	 * @param string          $heic    The HEIC.
	 * @param array{int, int} $item    Where the item's bytes are and how many there are.
	 * @param string          $data    What the item should hold.
	 * @param string          $padding What fills the rest of the item.
	 * @throws LengthException If the data doesn't fit the item.
	 */
	private static function heic_item( string $heic, array $item, string $data, string $padding ): string {
		list( $at, $length ) = $item;
		if ( strlen( $data ) > $length ) {
			throw new LengthException( 'The sample\'s metadata doesn\'t fit the iPhone HEIC\'s item.' );
		}

		return substr_replace( $heic, str_pad( $data, $length, $padding ), $at, $length );
	}
}
