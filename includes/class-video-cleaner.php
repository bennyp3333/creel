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
 * It keeps the first picture track and the first AAC sound track, and blanks the rest: every other
 * track (a phone's metadata track, GoPro telemetry, a drone's, an iPhone's APAC sound), every box
 * of metadata (udta, meta, uuid and XMP_ boxes in the movie and the kept tracks), the kept tracks'
 * references to others (tref), every box of free space, and every top-level box but the file's
 * type, the movie and the frames. Each is renamed free, the box for unused space that players
 * skip, and its contents zeroed. Then it zeroes every byte among the frames that the kept tracks
 * don't use, as their sample tables say: the other tracks' frames, and anything no track points
 * at (a dashcam's GPS). Then it reads the file again and checks.
 *
 * It refuses a clip it can't account for byte by byte: boxes that don't end exactly where the file
 * or the box holding them ends (trailers, cut-off files), a fragmented file or a compressed
 * description, no movie or more than one, no picture track, a kept track's data in another file,
 * sample tables that don't add up, point outside the frames or overlap, metadata or free space
 * where it doesn't look (in a sample entry, say), and a failed check. It refuses a picture
 * browsers can't play (not H.264 or HEVC), and one an AVCHD camcorder wrote where it was into
 * (see Video_File::camcorder_pack_in()), which can't be zeroed without the picture. A clip whose
 * sound isn't AAC is taken silent.
 *
 * Its answer is the clip cleaned (with whether its picture is HEVC, which some browsers can't
 * play, and whether its sound was left out) or refused, with which refusal. A refused clip may be
 * left half cleaned: it's not stored.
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
	public const IN_PICTURE    = 'in_picture';    // Its picture holds where it was filmed (an AVCHD camcorder's).
	public const ELSEWHERE     = 'elsewhere';     // A kept track's data is in another file.
	public const SAMPLE_TABLES = 'sample_tables'; // Its tables don't add up, point outside the frames or overlap.
	public const OUT_OF_REACH  = 'out_of_reach';  // Metadata, free space or a track is where creel doesn't look.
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
	 * The top-level boxes kept: the file's type, the movie and the frames. Every other is blanked,
	 * bar those that refuse the clip.
	 */
	private const KEPT_TOP_LEVEL = array( 'ftyp', 'moov', 'mdat' );

	/**
	 * Top-level boxes of a fragmented file.
	 */
	private const FRAGMENTS = array( 'moof', 'sidx', 'mfra' );

	/**
	 * The boxes in the movie's description and its kept tracks that hold other boxes, which are
	 * looked into. Its tracks (trak) are looked into once they're kept.
	 */
	private const CONTAINERS = array( 'mdia', 'minf', 'stbl', 'edts', 'dinf' );

	/**
	 * Boxes that may say where, blanked wherever they are: metadata, and free space, which some
	 * drones and dashcams write GPS into. Found where creel doesn't look, they refuse the clip.
	 */
	private const MAY_SAY_WHERE = array( 'udta', 'meta', 'uuid', 'XMP_', 'free', 'skip', 'wide' );

	/**
	 * A kept track's references to other tracks, which may be gone, so it's blanked too.
	 */
	private const REFERENCES = 'tref';

	/**
	 * How many zeros are written or checked at a time.
	 */
	private const ZEROS_AT_ONCE = 1024 * 1024;

	/**
	 * Holds the answer.
	 *
	 * @param string $refusal        Why the clip is refused (one of the constants), or '' if it's
	 *                               clean.
	 * @param bool   $hevc           Whether its picture is HEVC.
	 * @param bool   $sound_left_out Whether it had sound, none of it AAC, so it was taken silent.
	 */
	private function __construct(
		public readonly string $refusal,
		public readonly bool $hevc = false,
		public readonly bool $sound_left_out = false,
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
		$found = self::inspect( $file );
		if ( '' !== $found['refusal'] ) {
			return new self( $found['refusal'] );
		}
		if ( ! self::blank_and_zero( $file, $found ) ) {
			return new self( self::UNREADABLE );
		}

		// The check: read again, it isn't refused, its tracks are only those kept, all that was to be
		// blanked or zeroed is (and all that would be now), and nothing creel reads says where.
		$again      = self::inspect( $file );
		$only_kept  = '' === $again['refusal'] && $again['tracks'] === $found['kept'];
		$all_blank  = $only_kept && self::blanked_and_zeroed( $file, $found ) && self::blanked_and_zeroed( $file, $again );
		$says_where = Video_File::from_file( $path )?->holds_position() ?? true;
		if ( ! $all_blank || $says_where ) {
			return new self( self::CHECK_FAILED );
		}

		return new self( '', $found['hevc'], $found['sound_left_out'] );
	}

	/**
	 * Inspects a clip: whether it's refused, and if not, what to blank and zero.
	 *
	 * @param resource $file The clip, open to read.
	 * @return array{refusal: string, blanks?: array<int, array{0: int, 1: int, 2: int}>, gaps?: array<int, array{0: int, 1: int}>, tracks?: int[], kept?: int[], hevc?: bool, sound_left_out?: bool}
	 *         Why it's refused, or '' and: each box to blank, by where it starts, how long its header
	 *         is and its size; each gap among the frames to zero, by where it starts and ends; where
	 *         each track starts, and each kept one; whether its picture is HEVC; and whether its sound
	 *         is left out.
	 */
	private static function inspect( $file ): array {
		$refused = static fn( string $refusal ): array => array( 'refusal' => $refusal );

		// phpcs:disable WordPress.WP.AlternativeFunctions -- A local file, read in parts.
		rewind( $file );
		if ( ! Video_File::is_iso_media( (string) fread( $file, Video_File::FORMAT_BYTES ) ) ) {
			return $refused( self::NOT_MP4 );
		}
		$top_level = self::top_level_boxes( $file );
		if ( null === $top_level ) {
			return $refused( self::LOOSE_BYTES );
		}
		$types  = array_column( $top_level, 0 );
		$movies = array_keys( $types, 'moov', true );
		if ( array_intersect( $types, self::FRAGMENTS ) ) {
			return $refused( self::FRAGMENTED );
		}
		if ( 1 !== count( $movies ) ) {
			return $refused( self::NOT_ONE_MOVIE );
		}

		list( , $at, $header_size, $size ) = $top_level[ $movies[0] ];
		if ( $size - $header_size > Video_File::LONGEST_DESCRIPTION || 0 !== fseek( $file, $at + $header_size ) ) {
			return $refused( self::UNREADABLE );
		}
		$moov = (string) fread( $file, $size - $header_size );
		// phpcs:enable WordPress.WP.AlternativeFunctions
		if ( strlen( $moov ) !== $size - $header_size ) {
			return $refused( self::UNREADABLE );
		}

		$blanks = array();
		$frames = array();
		foreach ( $top_level as list( $type, $box_at, $box_header_size, $box_size ) ) {
			if ( 'mdat' === $type ) {
				$frames[] = array( $box_at + $box_header_size, $box_at + $box_size );
			} elseif ( ! in_array( $type, self::KEPT_TOP_LEVEL, true ) ) {
				$blanks[] = array( $box_at, $box_header_size, $box_size );
			}
		}
		$tracks  = array();
		$refusal = self::inspect_boxes( $moov, $at + $header_size, $blanks, $tracks );
		if ( '' !== $refusal ) {
			return $refused( $refusal );
		}

		$picture = self::first( $tracks, static fn( array $track ): bool => $track['enabled'] && Video_File::PICTURE === $track['kind'] );
		$sound   = self::first( $tracks, static fn( array $track ): bool => $track['enabled'] && Video_File::SOUND === $track['kind'] && self::AAC === $track['codec'] );
		// In the movie's order, as the tracks are read again: a sound track may come first.
		$kept = array_filter( array( $picture, $sound ), static fn( ?int $track ): bool => null !== $track );
		sort( $kept );
		$refusal = match ( true ) {
			null === $picture => self::NO_PICTURE,
			! in_array( $tracks[ $picture ]['codec'], array( ...self::H264, ...self::HEVC ), true ) => self::PICTURE_CODEC,
			array_filter( $kept, static fn( int $track ): bool => ! $tracks[ $track ]['self_contained'] ) !== array() => self::ELSEWHERE,
			! self::chunks_fit( $tracks, $frames ) => self::SAMPLE_TABLES,
			Video_File::camcorder_pack_in( $file, $tracks[ $picture ]['chunks'] ) => self::IN_PICTURE,
			default => '',
		};
		if ( '' !== $refusal ) {
			return $refused( $refusal );
		}

		// A kept track is looked into for what to blank; any other is blanked whole.
		$kept_chunks = array();
		foreach ( $tracks as $index => $track ) {
			if ( ! in_array( $index, $kept, true ) ) {
				$blanks[] = $track['box'];
				continue;
			}
			array_push( $kept_chunks, ...$track['chunks'] );
			$within  = array();
			$refusal = self::inspect_boxes( $track['contents'], $track['box'][0] + $track['box'][1], $blanks, $within );
			if ( '' !== $refusal || $within ) {
				return $refused( '' !== $refusal ? $refusal : self::OUT_OF_REACH );
			}
		}
		if ( self::holds_metadata_out_of_reach( $moov, $at + $header_size, $blanks ) ) {
			return $refused( self::OUT_OF_REACH );
		}

		return array(
			'refusal'        => '',
			'blanks'         => $blanks,
			'gaps'           => self::gaps( $frames, $kept_chunks ),
			'tracks'         => array_map( static fn( array $track ): int => $track['box'][0], array_values( $tracks ) ),
			'kept'           => array_map( static fn( int $track ): int => $tracks[ $track ]['box'][0], $kept ),
			'hevc'           => in_array( $tracks[ $picture ]['codec'], self::HEVC, true ),
			'sound_left_out' => null === $sound && in_array( Video_File::SOUND, array_column( $tracks, 'kind' ), true ),
		);
	}

	/**
	 * Inspects boxes in the movie's description, and those within them, noting the boxes to blank
	 * and the tracks.
	 *
	 * @param string                                    $boxes  The boxes.
	 * @param int                                       $at     Where they start in the file.
	 * @param array<int, array{0: int, 1: int, 2: int}> $blanks The boxes to blank, added to.
	 * @param array[]                                   $tracks The tracks found, added to: each
	 *                                                          with what Video_File reads of it, its
	 *                                                          chunks, its box (where it starts, how
	 *                                                          long its header is, its size) and
	 *                                                          its box's contents.
	 * @return string Why the clip is refused, or ''.
	 */
	private static function inspect_boxes( string $boxes, int $at, array &$blanks, array &$tracks ): string {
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
			if ( in_array( $type, self::MAY_SAY_WHERE, true ) || self::REFERENCES === $type ) {
				$blanks[] = array( $at + $box_at, $header_size, $size );
			} elseif ( 'trak' === $type ) {
				$contents = substr( $boxes, $box_at + $header_size, $size - $header_size );
				$tracks[] = Video_File::track( $contents ) + array(
					'chunks'   => Video_File::chunks( $contents ),
					'box'      => array( $at + $box_at, $header_size, $size ),
					'contents' => $contents,
				);
			} elseif ( in_array( $type, self::CONTAINERS, true ) ) {
				$refusal = self::inspect_boxes( substr( $boxes, $box_at + $header_size, $size - $header_size ), $at + $box_at + $header_size, $blanks, $tracks );
				if ( '' !== $refusal ) {
					return $refusal;
				}
			}
		}

		return '';
	}

	/**
	 * Whether a box that may say where (metadata or free space) is in the movie's description where
	 * creel doesn't look, as in a sample entry or a box it doesn't open: the name of such a box
	 * after a size that fits, outside the boxes to blank. A size of 0 (to the end) doesn't count, as
	 * only a file's last box has one.
	 *
	 * @param string                                    $moov   The movie's description, without its
	 *                                                          header.
	 * @param int                                       $at     Where it starts in the file.
	 * @param array<int, array{0: int, 1: int, 2: int}> $blanks The boxes to blank.
	 */
	private static function holds_metadata_out_of_reach( string $moov, int $at, array $blanks ): bool {
		$length = strlen( $moov );
		foreach ( self::MAY_SAY_WHERE as $type ) {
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
	 * The first of a clip's tracks that is as asked.
	 *
	 * @param array[]  $tracks The tracks (see inspect_boxes()).
	 * @param callable $is     Whether a track is as asked.
	 * @return int|null The track's index, or null if none is.
	 */
	private static function first( array $tracks, callable $is ): ?int {
		foreach ( $tracks as $index => $track ) {
			if ( $is( $track ) ) {
				return $index;
			}
		}

		return null;
	}

	/**
	 * Whether every track's frames are where the frames are, in mdat boxes, and none overlaps
	 * another, so zeroing what the kept tracks don't use can't touch what they do. Every track's
	 * sample tables must add up, the kept tracks' and the others'.
	 *
	 * @param array[]                           $tracks The tracks (see inspect_boxes()).
	 * @param array<int, array{0: int, 1: int}> $frames Where each mdat box's contents start and end.
	 */
	private static function chunks_fit( array $tracks, array $frames ): bool {
		$chunks = array();
		foreach ( $tracks as $track ) {
			if ( null === $track['chunks'] ) {
				return false;
			}
			foreach ( $track['chunks'] as $chunk ) {
				if ( $chunk[1] > $chunk[0] ) {
					$chunks[] = $chunk;
				}
			}
		}
		sort( $chunks );
		$end = 0;
		foreach ( $chunks as list( $start, $chunk_end ) ) {
			$inside = array_filter( $frames, static fn( array $box ): bool => $start >= $box[0] && $chunk_end <= $box[1] );
			if ( $start < $end || ! $inside ) {
				return false;
			}
			$end = $chunk_end;
		}

		return true;
	}

	/**
	 * The bytes among the frames that the kept tracks don't use.
	 *
	 * @param array<int, array{0: int, 1: int}> $frames Where each mdat box's contents start and end.
	 * @param array<int, array{0: int, 1: int}> $kept   Where each of the kept tracks' chunks starts
	 *                                                  and ends, each within the frames, none
	 *                                                  overlapping.
	 * @return array<int, array{0: int, 1: int}> Where each gap starts and ends.
	 */
	private static function gaps( array $frames, array $kept ): array {
		sort( $kept );
		$gaps = array();
		foreach ( $frames as list( $from, $to ) ) {
			foreach ( $kept as list( $start, $end ) ) {
				if ( $start < $from || $end > $to ) {
					continue;
				}
				if ( $start > $from ) {
					$gaps[] = array( $from, $start );
				}
				$from = max( $from, $end );
			}
			if ( $to > $from ) {
				$gaps[] = array( $from, $to );
			}
		}

		return $gaps;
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
	 * Blanks boxes, renaming each free and writing zeros over its contents, and zeroes the gaps
	 * among the frames.
	 *
	 * @param resource $file The clip, open to write.
	 * @param array    $plan What inspect() found to blank and zero.
	 * @return bool Whether every byte was written.
	 */
	private static function blank_and_zero( $file, array $plan ): bool {
		// phpcs:disable WordPress.WP.AlternativeFunctions -- A local file, written in place in parts.
		foreach ( $plan['blanks'] as list( $at ) ) {
			if ( 0 !== fseek( $file, $at + 4 ) || 4 !== fwrite( $file, 'free' ) ) {
				return false;
			}
		}
		foreach ( self::runs_of_zeros( $plan ) as list( $start, $end ) ) {
			if ( 0 !== fseek( $file, $start ) ) {
				return false;
			}
			for ( $left = $end - $start; $left > 0; $left -= $zeros ) {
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
	 * Whether what was to be blanked and zeroed is: each box named free and holding only zeros, and
	 * each gap among the frames zeros.
	 *
	 * @param resource $file The clip, open to read.
	 * @param array    $plan What inspect() found to blank and zero.
	 */
	private static function blanked_and_zeroed( $file, array $plan ): bool {
		// phpcs:disable WordPress.WP.AlternativeFunctions -- A local file, read in parts.
		foreach ( $plan['blanks'] as list( $at ) ) {
			if ( 0 !== fseek( $file, $at + 4 ) || 'free' !== fread( $file, 4 ) ) {
				return false;
			}
		}
		foreach ( self::runs_of_zeros( $plan ) as list( $start, $end ) ) {
			if ( 0 !== fseek( $file, $start ) ) {
				return false;
			}
			for ( $left = $end - $start; $left > 0; $left -= $zeros ) {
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

	/**
	 * What's to be zeros: the blanked boxes' contents and the gaps among the frames.
	 *
	 * @param array $plan What inspect() found to blank and zero.
	 * @return array<int, array{0: int, 1: int}> Where each run of zeros starts and ends.
	 */
	private static function runs_of_zeros( array $plan ): array {
		$boxes = array_map( static fn( array $box ): array => array( $box[0] + $box[1], $box[0] + $box[2] ), $plan['blanks'] );

		return array( ...$boxes, ...$plan['gaps'] );
	}
}
