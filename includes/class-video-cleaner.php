<?php
/**
 * Video_Cleaner class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * Removes where a clip was filmed without ffmpeg, in PHP, in place, so a site without ffmpeg can
 * play it as uploaded (#189's rule). It reads the movie's description (the moov box), never the
 * frames, so a big clip isn't read into memory, and only writes over what it removes, so no byte a
 * player needs moves.
 *
 * It blanks every box of metadata: udta, meta, uuid and XMP_ boxes in the movie and its tracks,
 * and every top-level box but the file's type, the movie, the frames and free space. Each is
 * renamed free, the box for unused space that players skip, and its contents zeroed. Then it reads
 * the file again and checks that nothing in it says where.
 *
 * It refuses a clip it can't account for byte by byte: boxes that don't end exactly where the file
 * or the box holding them ends (trailers, cut-off files), a fragmented file or a compressed
 * description, no movie or more than one, no picture track, a kept track's data in another file,
 * a box of metadata where it doesn't look (in a sample entry, say), and a failed check. It refuses
 * a picture browsers can't play (not H.264 or HEVC), and, for now, a clip with any track beyond
 * one picture track and one AAC sound track.
 *
 * Its answer is the clip cleaned (with whether its picture is HEVC, which some browsers can't
 * play) or refused, with which refusal. A refused clip may be left half cleaned: it's not stored.
 *
 * This works on files alone, with no WordPress, so it's tested on its own.
 */
final class Video_Cleaner {

	/**
	 * Why a clip is refused.
	 */
	public const NOT_MP4       = 'not_mp4';       // It isn't an MP4 or QuickTime file.
	public const UNREADABLE    = 'unreadable';    // It can't be read or written, or its description is too big.
	public const LOOSE_BYTES   = 'loose_bytes';   // Its boxes don't end where the file or their box does.
	public const FRAGMENTED    = 'fragmented';    // It's in fragments (moof, mvex, sidx, mfra).
	public const COMPRESSED    = 'compressed';    // Its description is compressed (cmov).
	public const NOT_ONE_MOVIE = 'not_one_movie'; // It has no moov box, or more than one.
	public const NO_PICTURE    = 'no_picture';    // It has no enabled picture track.
	public const PICTURE_CODEC = 'picture_codec'; // Its picture isn't H.264 or HEVC.
	public const ELSEWHERE     = 'elsewhere';     // A kept track's data is in another file.
	public const EXTRA_TRACKS  = 'extra_tracks';  // It has a track beyond one picture and one AAC sound.
	public const OUT_OF_REACH  = 'out_of_reach';  // A box of metadata is where creel doesn't look.
	public const CHECK_FAILED  = 'check_failed';  // Read again once cleaned, it still says where, or more.

	/**
	 * The pictures browsers play, by their sample descriptions' types: H.264 and HEVC.
	 */
	private const H264 = array( 'avc1', 'avc3' );
	private const HEVC = array( 'hvc1', 'hev1' );

	/**
	 * The sound browsers play: AAC.
	 */
	private const AAC = 'mp4a';

	/**
	 * The top-level boxes kept: the file's type, the movie, the frames and free space. Every other
	 * is blanked, bar those that refuse the clip.
	 */
	private const KEPT_TOP_LEVEL = array( 'ftyp', 'moov', 'mdat', 'free', 'skip', 'wide' );

	/**
	 * Top-level boxes of a fragmented file.
	 */
	private const FRAGMENTS = array( 'moof', 'sidx', 'mfra' );

	/**
	 * The boxes in the movie's description that hold other boxes, which are looked into.
	 */
	private const CONTAINERS = array( 'trak', 'mdia', 'minf', 'stbl', 'edts', 'dinf' );

	/**
	 * Boxes of metadata in the movie's description, which are blanked wherever they are.
	 */
	private const METADATA = array( 'udta', 'meta', 'uuid', 'XMP_' );

	/**
	 * How many zeros are written or checked at a time.
	 */
	private const ZEROS_AT_ONCE = 1024 * 1024;

	/**
	 * Holds the answer.
	 *
	 * @param string $refusal Why the clip is refused (one of the constants), or '' if it's clean.
	 * @param bool   $hevc    Whether its picture is HEVC.
	 */
	private function __construct(
		public readonly string $refusal,
		public readonly bool $hevc = false,
	) {}

	/**
	 * Cleans a clip in place, or refuses it.
	 *
	 * @param string $path The clip, which creel may write to.
	 */
	public static function clean( string $path ): self {
		$file = is_readable( $path ) && is_writable( $path ) ? fopen( $path, 'r+b' ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen,WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- A local upload, written in place in parts.
		if ( ! $file ) {
			return new self( self::UNREADABLE );
		}
		try {
			return self::clean_file( $file, $path );
		} finally {
			fclose( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- As above.
		}
	}

	/**
	 * Whether the clip is clean: creel removed where it was filmed, and checked.
	 */
	public function cleaned(): bool {
		return '' === $this->refusal;
	}

	/**
	 * Cleans an open clip in place, or refuses it.
	 *
	 * @param resource $file The clip, open to read and write.
	 * @param string   $path Where it is.
	 */
	private static function clean_file( $file, string $path ): self {
		$found = self::inspect( $file, $path );
		if ( '' !== $found['refusal'] ) {
			return new self( $found['refusal'] );
		}
		if ( ! self::blank( $file, $found['blanks'] ) ) {
			return new self( self::UNREADABLE );
		}

		// The check: read again, nothing's left to blank or refuse, what was blanked is zeros, and
		// nothing creel reads says where.
		$again = self::inspect( $file, $path );
		if ( '' !== $again['refusal'] || $again['blanks'] || ! self::blanked( $file, $found['blanks'] ) || $again['video']->holds_position() ) {
			return new self( self::CHECK_FAILED );
		}

		return new self( '', $found['hevc'] );
	}

	/**
	 * Inspects a clip: whether it's refused, and if not, what to blank.
	 *
	 * @param resource $file The clip, open to read.
	 * @param string   $path Where it is.
	 * @return array{refusal: string, blanks: array<int, array{0: int, 1: int, 2: int}>, hevc: bool, video: ?Video_File}
	 *         Why it's refused, or ''; each box to blank, by where it starts, how long its header is
	 *         and its size; whether its picture is HEVC; and what Video_File reads of it, if it's
	 *         not refused.
	 */
	private static function inspect( $file, string $path ): array {
		$answer = static fn( string $refusal, array $blanks = array(), bool $hevc = false, ?Video_File $video = null ): array => array(
			'refusal' => $refusal,
			'blanks'  => $blanks,
			'hevc'    => $hevc,
			'video'   => $video,
		);

		// phpcs:disable WordPress.WP.AlternativeFunctions -- A local file, read in parts.
		rewind( $file );
		if ( ! Video_File::is_iso_media( (string) fread( $file, Video_File::FORMAT_BYTES ) ) ) {
			return $answer( self::NOT_MP4 );
		}
		$top_level = self::top_level_boxes( $file );
		if ( null === $top_level ) {
			return $answer( self::LOOSE_BYTES );
		}
		$types  = array_column( $top_level, 0 );
		$movies = array_keys( $types, 'moov', true );
		if ( array_intersect( $types, self::FRAGMENTS ) ) {
			return $answer( self::FRAGMENTED );
		}
		if ( 1 !== count( $movies ) ) {
			return $answer( self::NOT_ONE_MOVIE );
		}

		list( , $at, $header_size, $size ) = $top_level[ $movies[0] ];
		if ( $size - $header_size > Video_File::LONGEST_DESCRIPTION || 0 !== fseek( $file, $at + $header_size ) ) {
			return $answer( self::UNREADABLE );
		}
		$moov = (string) fread( $file, $size - $header_size );
		// phpcs:enable WordPress.WP.AlternativeFunctions
		$video = Video_File::from_file( $path );
		if ( strlen( $moov ) !== $size - $header_size || ! $video ) {
			return $answer( self::UNREADABLE );
		}

		$blanks = array();
		foreach ( $top_level as list( $type, $box_at, $box_header_size, $box_size ) ) {
			if ( ! in_array( $type, self::KEPT_TOP_LEVEL, true ) ) {
				$blanks[] = array( $box_at, $box_header_size, $box_size );
			}
		}
		$refusal = self::inspect_boxes( $moov, $at + $header_size, $blanks );
		if ( '' === $refusal ) {
			$refusal = self::refusal_of_tracks( $video->tracks );
		}
		if ( '' === $refusal && self::holds_metadata_out_of_reach( $moov, $at + $header_size, $blanks ) ) {
			$refusal = self::OUT_OF_REACH;
		}
		if ( '' !== $refusal ) {
			return $answer( $refusal );
		}
		$picture = self::picture( $video->tracks );

		return $answer( '', $blanks, in_array( $picture['codec'], self::HEVC, true ), $video );
	}

	/**
	 * Inspects boxes in the movie's description, and those within them, noting the boxes of
	 * metadata to blank.
	 *
	 * @param string                                    $boxes  The boxes.
	 * @param int                                       $at     Where they start in the file.
	 * @param array<int, array{0: int, 1: int, 2: int}> $blanks The boxes to blank, added to.
	 * @return string Why the clip is refused, or ''.
	 */
	private static function inspect_boxes( string $boxes, int $at, array &$blanks ): string {
		$children = self::boxes_in( $boxes );
		if ( null === $children ) {
			return self::LOOSE_BYTES;
		}
		foreach ( $children as list( $type, $box_at, $header_size, $size ) ) {
			if ( 'cmov' === $type ) {
				return self::COMPRESSED;
			}
			if ( 'mvex' === $type ) {
				return self::FRAGMENTED;
			}
			if ( in_array( $type, self::METADATA, true ) ) {
				$blanks[] = array( $at + $box_at, $header_size, $size );
			} elseif ( in_array( $type, self::CONTAINERS, true ) ) {
				$refusal = self::inspect_boxes( substr( $boxes, $box_at + $header_size, $size - $header_size ), $at + $box_at + $header_size, $blanks );
				if ( '' !== $refusal ) {
					return $refusal;
				}
			}
		}

		return '';
	}

	/**
	 * Whether a box of metadata is in the movie's description where creel doesn't look, as in a
	 * sample entry or a box it doesn't open: the name of a type of metadata after a size that fits,
	 * outside the boxes to blank. A size of 0 (to the end) doesn't count, as only a file's last box
	 * has one.
	 *
	 * @param string                                    $moov   The movie's description, without its
	 *                                                          header.
	 * @param int                                       $at     Where it starts in the file.
	 * @param array<int, array{0: int, 1: int, 2: int}> $blanks The boxes to blank.
	 */
	private static function holds_metadata_out_of_reach( string $moov, int $at, array $blanks ): bool {
		$length = strlen( $moov );
		foreach ( self::METADATA as $type ) {
			for ( $found = strpos( $moov, $type, 4 ); false !== $found; $found = strpos( $moov, $type, $found + 1 ) ) {
				$start  = $found - 4;
				$header = substr( $moov, $start, 16 );
				if ( str_starts_with( $header, "\0\0\0\0" ) || null === self::box_size( $header, $length - $start ) ) {
					continue;
				}
				$blanked = array_filter( $blanks, static fn( array $blank ): bool => $at + $start >= $blank[0] && $at + $start < $blank[0] + $blank[2] );
				if ( ! $blanked ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Why a clip's tracks refuse it, if they do: it keeps the first enabled picture track and the
	 * first enabled AAC sound track, which must be H.264 or HEVC and have their data in the file.
	 * For now, any other track refuses it.
	 *
	 * @param array[] $tracks The clip's tracks (see Video_File).
	 * @return string The refusal, or ''.
	 */
	private static function refusal_of_tracks( array $tracks ): string {
		$picture = self::picture( $tracks );
		if ( null === $picture ) {
			return self::NO_PICTURE;
		}
		if ( ! in_array( $picture['codec'], array( ...self::H264, ...self::HEVC ), true ) ) {
			return self::PICTURE_CODEC;
		}
		$sound = current(
			array_filter(
				$tracks,
				static fn( array $track ): bool => $track['enabled'] && Video_File::SOUND === $track['kind'] && self::AAC === $track['codec']
			)
		);
		$kept  = array_filter( array( $picture, $sound ) );
		foreach ( $kept as $track ) {
			if ( ! $track['self_contained'] ) {
				return self::ELSEWHERE;
			}
		}

		return count( $tracks ) > count( $kept ) ? self::EXTRA_TRACKS : '';
	}

	/**
	 * A clip's picture track: its first enabled one.
	 *
	 * @param array[] $tracks The clip's tracks (see Video_File).
	 * @return array<string, string|bool>|null The track, or null if it has none.
	 */
	private static function picture( array $tracks ): ?array {
		foreach ( $tracks as $track ) {
			if ( $track['enabled'] && Video_File::PICTURE === $track['kind'] ) {
				return $track;
			}
		}

		return null;
	}

	/**
	 * A file's top-level boxes, which must end exactly at the file's end.
	 *
	 * @param resource $file The file.
	 * @return array<int, array{0: string, 1: int, 2: int, 3: int}>|null Each box's type, where it
	 *         starts, how long its header is and its size; or null if they don't end at the end.
	 */
	private static function top_level_boxes( $file ): ?array {
		// phpcs:disable WordPress.WP.AlternativeFunctions -- A local file, read in parts.
		$end   = (int) fstat( $file )['size'];
		$boxes = array();
		for ( $at = 0; $at < $end; $at += $sizes[1] ) {
			$header = 0 === fseek( $file, $at ) ? (string) fread( $file, 16 ) : '';
			$sizes  = self::box_size( $header, $end - $at );
			if ( null === $sizes ) {
				return null;
			}
			$boxes[] = array( substr( $header, 4, 4 ), $at, ...$sizes );
		}
		// phpcs:enable WordPress.WP.AlternativeFunctions

		return $boxes;
	}

	/**
	 * The boxes among bytes, which must end exactly at the bytes' end. A few zeros may end them,
	 * as QuickTime ends some lists of boxes.
	 *
	 * @param string $bytes The bytes.
	 * @return array<int, array{0: string, 1: int, 2: int, 3: int}>|null Each box's type, where it
	 *         starts among the bytes, how long its header is and its size; or null if they don't end
	 *         at the end.
	 */
	private static function boxes_in( string $bytes ): ?array {
		$length = strlen( $bytes );
		$boxes  = array();
		for ( $at = 0; $at < $length; $at += $sizes[1] ) {
			if ( $length - $at < 8 && strspn( $bytes, "\0", $at ) === $length - $at ) {
				break;
			}
			$sizes = self::box_size( substr( $bytes, $at, 16 ), $length - $at );
			if ( null === $sizes ) {
				return null;
			}
			$boxes[] = array( substr( $bytes, $at + 4, 4 ), $at, ...$sizes );
		}

		return $boxes;
	}

	/**
	 * A box's header's size and the box's, from its first bytes.
	 *
	 * @param string $header The box's first 16 bytes, or as many as there are.
	 * @param int    $room   How many bytes there are from its start to the end of what holds it.
	 * @return array{0: int, 1: int}|null The header's size and the box's, or null if it isn't a box
	 *                                     that fits.
	 */
	private static function box_size( string $header, int $room ): ?array {
		if ( strlen( $header ) < 8 ) {
			return null;
		}
		$size        = unpack( 'N', $header )[1];
		$header_size = 8;
		if ( 1 === $size ) {
			if ( strlen( $header ) < 16 ) {
				return null;
			}
			$size        = unpack( 'J', substr( $header, 8, 8 ) )[1];
			$header_size = 16;
		} elseif ( 0 === $size ) {
			$size = $room;
		}

		return $size >= $header_size && $size <= $room ? array( $header_size, $size ) : null;
	}

	/**
	 * Blanks boxes: renames each free and writes zeros over its contents.
	 *
	 * @param resource                                  $file  The clip, open to write.
	 * @param array<int, array{0: int, 1: int, 2: int}> $boxes Each box, by where it starts, how long
	 *                                                         its header is and its size.
	 * @return bool Whether every byte was written.
	 */
	private static function blank( $file, array $boxes ): bool {
		// phpcs:disable WordPress.WP.AlternativeFunctions -- A local file, written in place in parts.
		foreach ( $boxes as list( $at, $header_size, $size ) ) {
			if ( 0 !== fseek( $file, $at + 4 ) || 4 !== fwrite( $file, 'free' ) || 0 !== fseek( $file, $at + $header_size ) ) {
				return false;
			}
			for ( $left = $size - $header_size; $left > 0; $left -= $zeros ) {
				$zeros = min( $left, self::ZEROS_AT_ONCE );
				if ( fwrite( $file, str_repeat( "\0", $zeros ) ) !== $zeros ) {
					return false;
				}
			}
		}
		$written = fflush( $file );
		// phpcs:enable WordPress.WP.AlternativeFunctions

		return $written;
	}

	/**
	 * Whether boxes were blanked: each is named free and holds only zeros.
	 *
	 * @param resource                                  $file  The clip, open to read.
	 * @param array<int, array{0: int, 1: int, 2: int}> $boxes Each box, by where it starts, how long
	 *                                                         its header is and its size.
	 */
	private static function blanked( $file, array $boxes ): bool {
		// phpcs:disable WordPress.WP.AlternativeFunctions -- A local file, read in parts.
		foreach ( $boxes as list( $at, $header_size, $size ) ) {
			if ( 0 !== fseek( $file, $at + 4 ) || 'free' !== fread( $file, 4 ) || 0 !== fseek( $file, $at + $header_size ) ) {
				return false;
			}
			for ( $left = $size - $header_size; $left > 0; $left -= $zeros ) {
				$zeros = min( $left, self::ZEROS_AT_ONCE );
				$read  = (string) fread( $file, $zeros );
				if ( strlen( $read ) !== $zeros || strspn( $read, "\0" ) !== $zeros ) {
					return false;
				}
			}
		}
		// phpcs:enable WordPress.WP.AlternativeFunctions

		return true;
	}
}
