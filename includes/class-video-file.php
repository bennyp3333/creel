<?php
/**
 * Video_File class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * What a video file says about itself, read from the boxes that describe the movie in an MP4 or
 * QuickTime file (its moov box): when recording ended and how long the clip is, where it was made,
 * an iPhone's local creation date and a Samsung's UTC offset. Phones write these in a few places:
 * the movie's header, its user data (©xyz, 3GPP's loci) and its metadata keys.
 *
 * It also tells whether anything it knows of still says where the clip was made, which a stripped
 * clip must not, and what tracks the clip has: their kinds, codecs, where their data is and where
 * their frames are, which the cleaner goes by (see Video_Cleaner). An AVCHD camcorder writes where
 * it was into the picture itself, in a metadata pack among every frame's SEI units, so the start of
 * each picture track's frames is looked through for one.
 *
 * It reads only the boxes' headers, the movie's description and the start of the picture, so a big
 * clip isn't read into memory. This works on files alone, with no WordPress, so it's tested on its
 * own.
 */
final class Video_File {

	/**
	 * How many of a file's first bytes tell whether it's an MP4 or QuickTime file.
	 */
	public const FORMAT_BYTES = 8;

	/**
	 * The biggest movie description creel reads: a clip's, even an hour long, is a few MB.
	 */
	public const LONGEST_DESCRIPTION = 64 * 1024 * 1024;

	/**
	 * The biggest other box creel reads to look for a position in (XMP, say).
	 */
	private const LONGEST_OTHER_BOX = 1024 * 1024;

	/**
	 * Seconds from 1904, where QuickTime's time starts, to 1970.
	 */
	private const SINCE_1904 = 2082844800;

	/**
	 * The boxes an MP4 or QuickTime file can start with.
	 */
	private const FIRST_BOXES = array( 'ftyp', 'moov', 'mdat', 'free', 'skip', 'wide', 'pnot' );

	/**
	 * Top-level boxes that hold the frames or nothing, so they're never read.
	 */
	private const UNREAD_BOXES = array( 'mdat', 'free', 'skip', 'wide' );

	/**
	 * The boxes holding other boxes that creel looks into within the movie.
	 */
	private const CONTAINERS = array( 'moov', 'trak', 'mdia', 'minf', 'udta', 'edts' );

	/**
	 * Tracks' kinds, as their media handlers name them: a picture (video) and a sound (audio).
	 * Others hold data, such as timecode or a phone's metadata.
	 */
	public const PICTURE = 'vide';
	public const SOUND   = 'soun';

	/**
	 * The sample tables that say where a track's frames are: their chunks' offsets (stco, or co64
	 * in a big file), which samples each holds (stsc) and the samples' sizes (stsz, or stz2's
	 * compact ones).
	 */
	private const SAMPLE_TABLES = array( 'stco', 'co64', 'stsc', 'stsz', 'stz2' );

	/**
	 * Metadata keys whose names say they hold a position.
	 */
	private const POSITION_KEY = '/location|iso6709|gps/i';

	/**
	 * Text written as an ISO 6709 position, such as +12.3456-045.6789/, anywhere in a box.
	 */
	private const ISO6709_TEXT = '/[+-]\d{2,6}\.\d+[+-]\d{3,7}\.\d+/';

	/**
	 * The UUID that starts an AVCHD camcorder's metadata pack (MDPM), which it writes among the SEI
	 * units (as unregistered user data) of every frame of its H.264 picture, and which holds where
	 * it was once its GPS has a fix (ExifTool's H264 tags). The fix may come later in the clip than
	 * creel looks, so the pack alone counts as saying where.
	 */
	private const CAMCORDER_PACK = "\x17\xEE\x8C\x60\xF8\x4D\x11\xD9\x8C\xD6\x08\x00\x20\x0C\x9A\x66";

	/**
	 * How many bytes at the start of a picture's frames are looked through for a camcorder's pack:
	 * a camcorder writes one before the picture of every frame, so it's in the first.
	 */
	private const PICTURE_START_BYTES = 1024 * 1024;

	/**
	 * Each picture track's chunks, as they're read (see chunks()), or null where its tables don't
	 * add up.
	 *
	 * @var array<int, array<int, array{0: int, 1: int}>|null>
	 */
	private array $picture_chunks = array();

	/**
	 * What's been read so far, as the boxes are walked.
	 *
	 * @var array<string, mixed>
	 */
	private array $read = array(
		'recorded_until'      => null,
		'length'              => 0.0,
		'position'            => null,
		'apple_creation_date' => '',
		'samsung_utc_offset'  => '',
		'says_where'          => false,
		'tracks'              => array(),
		'position_in_picture' => false,
	);

	/**
	 * Holds what a file says.
	 *
	 * @param int|null      $recorded_until      When recording ended, as phones write the movie's
	 *                                           creation time: seconds since 1970 in UTC, or null if
	 *                                           the file doesn't say.
	 * @param float         $length              How long the clip is, in seconds, or 0.0 if it
	 *                                           doesn't say.
	 * @param Position|null $position            Where it was made, or null if it doesn't say.
	 * @param string        $apple_creation_date An iPhone's local date and time recording started,
	 *                                           with its offset, as written (such as
	 *                                           2026-06-14T07:32:10-0400), or ''.
	 * @param string        $samsung_utc_offset  A Samsung phone's UTC offset, as written (such as
	 *                                           -0400), or ''.
	 * @param bool          $says_where          Whether anything creel knows of says where it was
	 *                                           made, read or not.
	 * @param array[]       $tracks              The movie's tracks, in its order, each with its
	 *                                           kind (PICTURE, SOUND or another handler's name,
	 *                                           such as meta), its codec as its sample description
	 *                                           names it (such as avc1 for H.264, hvc1 for HEVC,
	 *                                           mp4a for AAC), whether it's enabled, and whether
	 *                                           its data is self_contained: all in this file, as
	 *                                           its data references say.
	 * @param bool          $position_in_picture Whether the start of a picture track's frames holds
	 *                                           an AVCHD camcorder's metadata pack, which says
	 *                                           where it was, or can't be looked through.
	 */
	private function __construct(
		public readonly ?int $recorded_until,
		public readonly float $length,
		public readonly ?Position $position,
		public readonly string $apple_creation_date,
		public readonly string $samsung_utc_offset,
		private readonly bool $says_where,
		public readonly array $tracks,
		public readonly bool $position_in_picture,
	) {}

	/**
	 * Reads a video file on the server.
	 *
	 * @param string $path The file.
	 * @return self|null What it says, or null if it isn't an MP4 or QuickTime file creel can read.
	 */
	public static function from_file( string $path ): ?self {
		$file = is_readable( $path ) ? fopen( $path, 'rb' ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- A local file, read in parts.
		if ( ! $file ) {
			return null;
		}
		try {
			return self::read( $file );
		} finally {
			fclose( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- As above.
		}
	}

	/**
	 * Reads a video file's bytes.
	 *
	 * @param string $bytes The file.
	 * @return self|null What it says, or null if it isn't an MP4 or QuickTime file creel can read.
	 */
	public static function from_bytes( string $bytes ): ?self {
		$file = fopen( 'php://memory', 'w+b' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Memory, not a file.
		fwrite( $file, $bytes ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- As above.
		rewind( $file );
		try {
			return self::read( $file );
		} finally {
			fclose( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- As above.
		}
	}

	/**
	 * Whether a file's first bytes are those of an MP4 or QuickTime file (which 3GP and M4V files
	 * are too).
	 *
	 * @param string $start The file's first bytes, at least FORMAT_BYTES of them.
	 */
	public static function is_iso_media( string $start ): bool {
		return strlen( $start ) >= self::FORMAT_BYTES && in_array( substr( $start, 4, 4 ), self::FIRST_BOXES, true );
	}

	/**
	 * Whether anything creel knows of in the file says where it was made: a position in its user
	 * data or metadata keys, read or not, a metadata key named for one, a position written as text
	 * in its description or in another box besides the frames, or a camcorder's metadata pack in its
	 * picture.
	 */
	public function holds_position(): bool {
		return $this->says_where || null !== $this->position || $this->position_in_picture;
	}

	/**
	 * Whether the start of a picture's frames holds an AVCHD camcorder's metadata pack, which says
	 * where it was: its first PICTURE_START_BYTES are looked through, in its chunks' order.
	 *
	 * @param resource                          $file   The file.
	 * @param array<int, array{0: int, 1: int}> $chunks The picture track's chunks (see chunks()).
	 */
	public static function camcorder_pack_in( $file, array $chunks ): bool {
		$start  = '';
		$wanted = self::PICTURE_START_BYTES;
		// phpcs:disable WordPress.WP.AlternativeFunctions -- A local file or memory, read in parts.
		foreach ( $chunks as list( $from, $to ) ) {
			$length = min( $to - $from, $wanted );
			if ( $length <= 0 || 0 !== fseek( $file, $from ) ) {
				continue;
			}
			$start  .= (string) fread( $file, $length );
			$wanted -= $length;
			if ( $wanted <= 0 ) {
				break;
			}
		}
		// phpcs:enable WordPress.WP.AlternativeFunctions

		return str_contains( $start, self::CAMCORDER_PACK );
	}

	/**
	 * Reads a file's top-level boxes, and the movie's description in full.
	 *
	 * @param resource $file The file, at its start.
	 * @return self|null What it says, or null if it isn't an MP4 or QuickTime file with a movie
	 *                   creel can read.
	 */
	private static function read( $file ): ?self {
		$reader = new self( null, 0.0, null, '', '', false, array(), false );
		$found  = false;
		$first  = true;
		// phpcs:disable WordPress.WP.AlternativeFunctions -- A local file or memory, read in parts.
		while ( true ) {
			$at     = (int) ftell( $file );
			$header = (string) fread( $file, 8 );
			if ( strlen( $header ) < 8 ) {
				break;
			}
			$size = unpack( 'N', $header )[1];
			$type = substr( $header, 4, 4 );
			if ( $first && ! in_array( $type, self::FIRST_BOXES, true ) ) {
				return null;
			}
			$first       = false;
			$header_size = 8;
			if ( 1 === $size ) {
				$large = (string) fread( $file, 8 );
				if ( strlen( $large ) < 8 ) {
					return null;
				}
				$size        = unpack( 'J', $large )[1];
				$header_size = 16;
			} elseif ( 0 === $size ) {
				$size = (int) fstat( $file )['size'] - $at;
			}
			if ( $size < $header_size ) {
				return null;
			}

			$contents_size = $size - $header_size;
			if ( 'moov' === $type ) {
				if ( $contents_size > self::LONGEST_DESCRIPTION ) {
					return null;
				}
				$moov = $contents_size > 0 ? (string) fread( $file, $contents_size ) : '';
				if ( strlen( $moov ) < $contents_size ) {
					return null;
				}
				$reader->walk( $moov );
				$reader->look_for_text( $moov );
				$found = true;
			} elseif ( ! in_array( $type, self::UNREAD_BOXES, true ) && $contents_size > 0 && $contents_size <= self::LONGEST_OTHER_BOX ) {
				$reader->look_for_text( (string) fread( $file, $contents_size ) );
			}
			if ( 0 !== fseek( $file, $at + $size ) ) {
				break;
			}
		}
		// phpcs:enable WordPress.WP.AlternativeFunctions
		if ( ! $found ) {
			return null;
		}
		foreach ( $reader->picture_chunks as $chunks ) {
			// A picture whose tables don't add up can't be looked through, so it counts as saying
			// where. The cleaner refuses it for its tables first.
			$reader->read['position_in_picture'] = $reader->read['position_in_picture'] || null === $chunks || self::camcorder_pack_in( $file, $chunks );
		}

		return new self( ...$reader->read );
	}

	/**
	 * Reads boxes in the movie's description, and the boxes within those that hold others.
	 *
	 * @param string $boxes The boxes.
	 */
	private function walk( string $boxes ): void {
		foreach ( self::boxes( $boxes ) as list( $type, $contents ) ) {
			match ( true ) {
				'mvhd' === $type                         => $this->read_movie_header( $contents ),
				"\xA9xyz" === $type                      => $this->read_position( self::user_data_text( $contents ) ),
				'loci' === $type                         => $this->read_3gpp_location( $contents ),
				'meta' === $type                         => $this->read_metadata( $contents ),
				'trak' === $type                         => $this->read_track( $contents ),
				in_array( $type, self::CONTAINERS, true ) => $this->walk( $contents ),
				default                                  => null,
			};
		}
	}

	/**
	 * Reads the movie's header: when it was made (which phones write when recording ends) and
	 * how long it is.
	 *
	 * @param string $contents The mvhd box's contents.
	 */
	private function read_movie_header( string $contents ): void {
		if ( 1 === ord( $contents[0] ?? "\0" ) && strlen( $contents ) >= 32 ) {
			$made      = unpack( 'J', substr( $contents, 4, 8 ) )[1];
			$timescale = unpack( 'N', substr( $contents, 20, 4 ) )[1];
			$duration  = unpack( 'J', substr( $contents, 24, 8 ) )[1];
		} elseif ( strlen( $contents ) >= 20 ) {
			// The version and flags, when it was made and changed, its timescale and its duration.
			list( , $made, , $timescale, $duration ) = array_values( (array) unpack( 'N5', substr( $contents, 0, 20 ) ) );
		} else {
			return;
		}

		// No time is written as 0, which is 1904.
		$since_1970                   = $made - self::SINCE_1904;
		$this->read['recorded_until'] = $made > 0 && $since_1970 > 0 ? $since_1970 : null;
		$this->read['length']         = $timescale > 0 ? $duration / $timescale : 0.0;
	}

	/**
	 * What a track's box says of the track: its kind, codec, whether it's enabled and whether its
	 * data is all in this file (see the constructor's tracks).
	 *
	 * @param string $contents The trak box's contents.
	 * @return array{kind: string, codec: string, enabled: bool, self_contained: bool}
	 */
	public static function track( string $contents ): array {
		$header  = self::child( $contents, 'tkhd' );
		$media   = self::child( $contents, 'mdia' );
		$entries = self::boxes( substr( self::child( $media, 'minf', 'stbl', 'stsd' ), 8 ) );
		// A handler's version and flags, then QuickTime's component type (mhlr) or ISO's nothing,
		// then the handler's own type.
		return array(
			'kind'           => substr( self::child( $media, 'hdlr' ), 8, 4 ),
			'codec'          => $entries[0][0] ?? '',
			'enabled'        => 1 === ( ord( $header[3] ?? "\0" ) & 1 ),
			'self_contained' => self::self_contained( self::child( $media, 'minf', 'dinf', 'dref' ) ),
		);
	}

	/**
	 * Where a track's frames are in the file, as its sample tables say: in chunks, each starting
	 * where stco (or co64, in a big file) says, holding the samples stsc says, as long as stsz says
	 * they are.
	 *
	 * @param string $contents The trak box's contents.
	 * @return array<int, array{0: int, 1: int}>|null Each chunk's start and end, in the tables'
	 *         order; or null if the tables don't add up: one is missing, twice or cut short, stsc's
	 *         runs of chunks are out of order or past the last, or its samples aren't stsz's. Compact
	 *         sample sizes (stz2), which phones and cameras don't write, are refused too.
	 */
	public static function chunks( string $contents ): ?array {
		$tables = array();
		foreach ( self::boxes( self::child( $contents, 'mdia', 'minf', 'stbl' ) ) as list( $type, $table ) ) {
			if ( ! in_array( $type, self::SAMPLE_TABLES, true ) ) {
				continue;
			}
			if ( isset( $tables[ $type ] ) ) {
				return null;
			}
			$tables[ $type ] = $table;
		}
		if ( isset( $tables['stz2'] ) || isset( $tables['stco'] ) === isset( $tables['co64'] ) || ! isset( $tables['stsc'], $tables['stsz'] ) ) {
			return null;
		}
		$offsets = isset( $tables['co64'] ) ? self::numbers( $tables['co64'], 4, 1, 8 ) : self::numbers( $tables['stco'], 4, 1, 4 );
		$runs    = self::numbers( $tables['stsc'], 4, 3, 4 );
		// stsz: its version and flags, one size for every sample or 0, then how many there are and,
		// with no one size, each sample's.
		$one_size = strlen( $tables['stsz'] ) >= 12 ? unpack( 'N', substr( $tables['stsz'], 4, 4 ) )[1] : null;
		$sizes    = 0 === $one_size ? self::numbers( $tables['stsz'], 8, 1, 4 ) : array();
		if ( null === $offsets || null === $runs || null === $one_size || null === $sizes ) {
			return null;
		}
		$samples = 0 === $one_size ? count( $sizes ) : unpack( 'N', substr( $tables['stsz'], 8, 4 ) )[1];

		$chunks = array();
		$sample = 0;
		$runs   = array_chunk( $runs, 3 );
		// Each run: its first chunk (counting from 1), how many samples each of its chunks holds, and
		// their sample description. It runs to the next run's first chunk.
		foreach ( $runs as $run => list( $first, $in_each ) ) {
			$next = $runs[ $run + 1 ][0] ?? count( $offsets ) + 1;
			if ( count( $chunks ) + 1 !== $first || $next <= $first || $next > count( $offsets ) + 1 ) {
				return null;
			}
			for ( $chunk = $first; $chunk < $next; $chunk++ ) {
				if ( $sample + $in_each > $samples ) {
					return null;
				}
				$start    = $offsets[ $chunk - 1 ];
				$chunks[] = array( $start, $start + ( $one_size ? $in_each * $one_size : (int) array_sum( array_slice( $sizes, $sample, $in_each ) ) ) );
				$sample  += $in_each;
			}
		}

		return count( $chunks ) === count( $offsets ) && $sample === $samples ? $chunks : null;
	}

	/**
	 * Reads a track: its kind, codec, whether it's enabled and where its data is, and a picture's
	 * chunks, then what it says of where the clip was made.
	 *
	 * @param string $contents The trak box's contents.
	 */
	private function read_track( string $contents ): void {
		$track                  = self::track( $contents );
		$this->read['tracks'][] = $track;
		if ( self::PICTURE === $track['kind'] ) {
			$this->picture_chunks[] = self::chunks( $contents );
		}

		$this->walk( $contents );
	}

	/**
	 * Reads a metadata box: QuickTime's metadata keys and their values, or iTunes-style items.
	 *
	 * @param string $contents The meta box's contents.
	 */
	private function read_metadata( string $contents ): void {
		// QuickTime's meta box has no version and flags, and ISO's has them before its handler.
		$boxes = 'hdlr' === substr( $contents, 4, 4 ) ? $contents : substr( $contents, 4 );
		$keys  = array();
		foreach ( self::boxes( $boxes ) as list( $type, $box ) ) {
			if ( 'keys' === $type ) {
				$keys = self::key_names( $box );
			} elseif ( 'ilst' === $type ) {
				foreach ( self::boxes( $box ) as list( $item, $item_contents ) ) {
					$index = unpack( 'N', $item )[1];
					$this->read_item( $keys[ $index ] ?? $item, self::item_value( $item_contents ) );
				}
			}
		}
	}

	/**
	 * Reads a metadata item.
	 *
	 * @param string $name  Its key's name, or its type for an iTunes-style item (such as ©xyz).
	 * @param string $value Its value as text.
	 */
	private function read_item( string $name, string $value ): void {
		if ( 'com.apple.quicktime.creationdate' === $name ) {
			$this->read['apple_creation_date'] = trim( $value );
		} elseif ( 'com.samsung.android.utc_offset' === $name ) {
			$this->read['samsung_utc_offset'] = trim( $value );
		} elseif ( "\xA9xyz" === $name || preg_match( self::POSITION_KEY, $name ) ) {
			$this->read_position( $value );
		}
	}

	/**
	 * Reads a position written as ISO 6709 text, such as +12.3456-045.6789/. The first position
	 * found is kept.
	 *
	 * @param string $text The text.
	 */
	private function read_position( string $text ): void {
		$this->read['says_where'] = true;
		$this->read['position'] ??= self::iso6709( $text );
	}

	/**
	 * Reads a 3GPP location box's position, in fixed-point degrees.
	 *
	 * @param string $contents The loci box's contents.
	 */
	private function read_3gpp_location( string $contents ): void {
		$this->read['says_where'] = true;
		// The version and flags, the language, then the place's name up to its nul, and its role.
		$name_end = strpos( $contents, "\0", 6 );
		if ( false === $name_end || strlen( $contents ) < $name_end + 10 ) {
			return;
		}
		list( , $longitude, $latitude ) = unpack( 'N2', substr( $contents, $name_end + 2, 8 ) );
		$signed                         = static fn( int $fixed ): float => ( $fixed >= 0x80000000 ? $fixed - 0x100000000 : $fixed ) / 65536;

		$this->read['position'] ??= self::valid_position( $signed( $latitude ), $signed( $longitude ) );
	}

	/**
	 * Looks for a position written as text in a box's bytes.
	 *
	 * @param string $bytes The bytes.
	 */
	private function look_for_text( string $bytes ): void {
		if ( preg_match( self::ISO6709_TEXT, $bytes ) || str_contains( $bytes, 'GPSLatitude' ) ) {
			$this->read['says_where'] = true;
		}
	}

	/**
	 * The boxes among bytes, with their contents. A box running past the end is cut there.
	 *
	 * @param string $bytes The bytes.
	 * @return array<int, array{0: string, 1: string}> Each box's type and contents.
	 */
	private static function boxes( string $bytes ): array {
		$boxes  = array();
		$length = strlen( $bytes );
		for ( $at = 0; $at + 8 <= $length; $at += $size ) {
			$size        = unpack( 'N', substr( $bytes, $at, 4 ) )[1];
			$header_size = 8;
			if ( 1 === $size && $at + 16 <= strlen( $bytes ) ) {
				$size        = unpack( 'J', substr( $bytes, $at + 8, 8 ) )[1];
				$header_size = 16;
			} elseif ( 0 === $size ) {
				$size = $length - $at;
			}
			if ( $size < $header_size ) {
				break;
			}
			$boxes[] = array( substr( $bytes, $at + 4, 4 ), substr( $bytes, $at + $header_size, $size - $header_size ) );
		}

		return $boxes;
	}

	/**
	 * The contents of the first box at a path among boxes, such as a track's mdia, then its minf.
	 *
	 * @param string $boxes The boxes.
	 * @param string ...$path Each box's type, from the outside in.
	 * @return string Its contents, or '' if there's no such box.
	 */
	private static function child( string $boxes, string ...$path ): string {
		foreach ( $path as $type ) {
			$found = array_values( array_filter( self::boxes( $boxes ), static fn( array $box ): bool => $type === $box[0] ) );
			if ( ! $found ) {
				return '';
			}
			$boxes = $found[0][1];
		}

		return $boxes;
	}

	/**
	 * A sample table's numbers: its count of entries, then each entry's numbers.
	 *
	 * @param string $table     The table box's contents.
	 * @param int    $count_at  Where its count is (after its version and flags, and anything else).
	 * @param int    $per_entry How many numbers each entry holds.
	 * @param int    $width     How many bytes each number takes: 4, or 8 for 64-bit ones.
	 * @return int[]|null The numbers, flattened, or null if the table is cut short.
	 */
	private static function numbers( string $table, int $count_at, int $per_entry, int $width ): ?array {
		if ( strlen( $table ) < $count_at + 4 ) {
			return null;
		}
		$count = unpack( 'N', substr( $table, $count_at, 4 ) )[1] * $per_entry;
		if ( strlen( $table ) < $count_at + 4 + $count * $width ) {
			return null;
		}

		return $count ? array_values( unpack( ( 8 === $width ? 'J' : 'N' ) . $count, substr( $table, $count_at + 4, $count * $width ) ) ) : array();
	}

	/**
	 * Whether a track's data is all in this file: it has data references, and each says so (its
	 * flags' self-contained bit, in a url, urn or QuickTime alias entry).
	 *
	 * @param string $contents The dref box's contents.
	 */
	private static function self_contained( string $contents ): bool {
		$entries = self::boxes( substr( $contents, 8 ) );
		foreach ( $entries as list( , $entry ) ) {
			if ( 1 !== ( ord( $entry[3] ?? "\0" ) & 1 ) ) {
				return false;
			}
		}

		return (bool) $entries;
	}

	/**
	 * The names in a keys box, by their place from 1, as metadata items refer to them.
	 *
	 * @param string $contents The keys box's contents.
	 * @return array<int, string>
	 */
	private static function key_names( string $contents ): array {
		$names  = array();
		$length = strlen( $contents );
		$count  = $length >= 8 ? unpack( 'N', substr( $contents, 4, 4 ) )[1] : 0;
		for ( $i = 1, $at = 8; $i <= $count && $at + 8 <= $length; $i++, $at += $size ) {
			$size = unpack( 'N', substr( $contents, $at, 4 ) )[1];
			if ( $size < 8 ) {
				break;
			}
			$names[ $i ] = substr( $contents, $at + 8, $size - 8 );
		}

		return $names;
	}

	/**
	 * A metadata item's value: its data box's, after the type and locale.
	 *
	 * @param string $contents The item's contents.
	 */
	private static function item_value( string $contents ): string {
		foreach ( self::boxes( $contents ) as list( $type, $data ) ) {
			if ( 'data' === $type ) {
				return substr( $data, 8 );
			}
		}

		return '';
	}

	/**
	 * QuickTime user data text: its length and language, then the text.
	 *
	 * @param string $contents The box's contents.
	 */
	private static function user_data_text( string $contents ): string {
		if ( strlen( $contents ) < 4 ) {
			return '';
		}

		return substr( $contents, 4, unpack( 'n', $contents )[1] );
	}

	/**
	 * A position written as ISO 6709 text: degrees (±DD.D±DDD.D), degrees and minutes
	 * (±DDMM.M±DDDMM.M) or degrees, minutes and seconds (±DDMMSS.S±DDDMMSS.S), then an
	 * altitude or not, ending with a slash.
	 *
	 * @param string $text The text.
	 */
	private static function iso6709( string $text ): ?Position {
		if ( ! preg_match( '#^\s*([+-])(\d{6}|\d{4}|\d{2})(\.\d+)?([+-])(\d{7}|\d{5}|\d{3})(\.\d+)?(?=[+-]|/|CRS|\s*$)#', $text, $parts ) ) {
			return null;
		}

		return self::valid_position(
			self::sexagesimal( $parts[2], $parts[3], 2 ) * ( '-' === $parts[1] ? -1 : 1 ),
			self::sexagesimal( $parts[5], $parts[6] ?? '', 3 ) * ( '-' === $parts[4] ? -1 : 1 )
		);
	}

	/**
	 * Degrees from ISO 6709's digits.
	 *
	 * @param string $whole    The digits before the decimal point: degrees, then minutes and seconds.
	 * @param string $fraction The decimal point and the digits after it, or ''.
	 * @param int    $width    How many digits the degrees take: 2 for latitude, 3 for longitude.
	 */
	private static function sexagesimal( string $whole, string $fraction, int $width ): float {
		$rest = substr( $whole, $width );
		if ( '' === $rest ) {
			return (float) ( $whole . $fraction );
		}

		$degrees = (float) substr( $whole, 0, $width );
		$parts   = str_split( $rest, 2 );
		foreach ( $parts as $i => $part ) {
			// The fraction belongs to the last part: minutes, or seconds.
			$last     = count( $parts ) === $i + 1;
			$degrees += (float) ( $part . ( $last ? $fraction : '' ) ) / ( 60 ** ( $i + 1 ) );
		}

		return $degrees;
	}

	/**
	 * A position, if it's a real one: within range, and not 0, 0, which is written for no fix.
	 *
	 * @param float $latitude  Degrees north.
	 * @param float $longitude Degrees east.
	 */
	private static function valid_position( float $latitude, float $longitude ): ?Position {
		if ( abs( $latitude ) > 90 || abs( $longitude ) > 180 || ( 0.0 === $latitude && 0.0 === $longitude ) ) {
			return null;
		}

		return new Position( round( $latitude, 7 ), round( $longitude, 7 ) );
	}
}
