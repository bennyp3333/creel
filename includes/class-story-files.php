<?php
/**
 * Story_Files class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * The photos and videos placed in a fishing session's story, as the classic editor's Add Media
 * places them: a photo as an image whose wp-image-N class names its attachment, maybe linked and
 * captioned, and a video as a [video] shortcode holding its address. Pure: it reads and changes
 * the story's text only.
 */
final class Story_Files {

	/**
	 * The shortcode attributes that hold a video's address, as WordPress's [video] takes them.
	 */
	public const VIDEO_SOURCES = array( 'src', 'mp4', 'm4v', 'webm', 'ogv', 'flv' );

	/**
	 * The photos placed in a story, in the order placed: images from the Media Library, and the
	 * photos a [gallery] names. An image from elsewhere, or a gallery of whatever is attached,
	 * names no photo.
	 *
	 * @param string $story The story.
	 * @return int[] Their attachment IDs, once for each time a photo is placed.
	 */
	public static function photos( string $story ): array {
		preg_match_all( '#<img\b[^>]*?\bwp-image-(?<image>[0-9]+)\b|\[gallery\b[^\]]*?\bids=(["\'])(?<gallery>[0-9,\s]*)\2#i', $story, $found, PREG_SET_ORDER );

		$photos = array();
		foreach ( $found as $placed ) {
			$ids    = '' !== ( $placed['image'] ?? '' ) ? array( $placed['image'] ) : preg_split( '#[\s,]+#', $placed['gallery'], -1, PREG_SPLIT_NO_EMPTY );
			$photos = array( ...$photos, ...array_map( 'intval', $ids ) );
		}

		return $photos;
	}

	/**
	 * The videos placed in a story, in the order placed: [video] shortcodes, by their addresses.
	 * A shortcode with no address names no video.
	 *
	 * @param string $story The story.
	 * @return array<int, string[]> Each video's addresses, without their queries.
	 */
	public static function videos( string $story ): array {
		preg_match_all( '#\[video\b([^\]]*)\]#i', $story, $found );

		$videos = array();
		foreach ( $found[1] as $attributes ) {
			preg_match_all( '#(\w+)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s\'"]+))#', $attributes, $pairs, PREG_SET_ORDER );
			$given = array();
			foreach ( $pairs as $pair ) {
				$given[ strtolower( $pair[1] ) ] = $pair[2] . ( $pair[3] ?? '' ) . ( $pair[4] ?? '' );
			}

			$addresses = array();
			foreach ( self::VIDEO_SOURCES as $source ) {
				$address = strtok( $given[ $source ] ?? '', '?#' );
				if ( is_string( $address ) && '' !== $address ) {
					$addresses[] = $address;
				}
			}
			if ( $addresses ) {
				$videos[] = $addresses;
			}
		}

		return $videos;
	}

	/**
	 * A story without a photo, wherever it's placed: its image goes with its link, its caption and
	 * a paragraph holding nothing else, and the rest stays as written.
	 *
	 * @param string $story         The story.
	 * @param int    $attachment_id The photo's attachment ID.
	 */
	public static function without_photo( string $story, int $attachment_id ): string {
		$image  = '<img\b[^>]*?\bwp-image-' . $attachment_id . '(?![0-9])[^>]*>';
		$linked = '(?:<a\b[^>]*>\s*' . $image . '\s*</a>|' . $image . ')';

		return self::take_out(
			$story,
			'\[caption\b[^\]]*\]\s*' . $linked . '(?:(?!\[/?caption\b).)*?\[/caption\]|' . $linked,
			static fn(): bool => true
		);
	}

	/**
	 * A story an import has just written, with the photos placed in it on the old site named by
	 * their IDs here: each image's wp-image-N class and caption, and each [gallery]'s ids. A photo
	 * that didn't come across is no longer named, and stays as written otherwise.
	 *
	 * @param string       $story The story.
	 * @param Imported_Ids $ids   Where the import put the old site's records.
	 */
	public static function after_import( string $story, Imported_Ids $ids ): string {
		$story = (string) preg_replace_callback(
			'#(<img\b[^>]*?)\bwp-image-([0-9]+)\b#i',
			static fn( array $image ): string => $image[1] . ( $ids->post( (int) $image[2] ) ? 'wp-image-' . $ids->post( (int) $image[2] ) : '' ),
			$story
		);
		$story = (string) preg_replace_callback(
			'#(\[caption\b[^\]]*?\bid=(["\']?))attachment_([0-9]+)#i',
			static fn( array $caption ): string => $caption[1] . 'attachment_' . $ids->post( (int) $caption[3] ),
			$story
		);

		return (string) preg_replace_callback(
			'#(\[gallery\b[^\]]*?\bids=(["\']))([0-9,\s]*)\2#i',
			static fn( array $gallery ): string => $gallery[1] . implode( ',', $ids->posts( array_map( 'intval', preg_split( '#[\s,]+#', $gallery[3], -1, PREG_SPLIT_NO_EMPTY ) ) ) ) . $gallery[2],
			$story
		);
	}

	/**
	 * A story without a video, wherever a [video] shortcode plays its address (over http or https,
	 * whatever its query), and the rest as written.
	 *
	 * @param string $story   The story.
	 * @param string $address The video's address.
	 */
	public static function without_video( string $story, string $address ): string {
		$address = self::comparable( $address );

		return self::take_out(
			$story,
			'\[video\b[^\]]*\](?:(?:(?!\[/?video\b).)*\[/video\])?',
			static fn( string $placed ): bool => in_array( $address, array_map( array( self::class, 'comparable' ), self::videos( $placed )[0] ?? array() ), true )
		);
	}

	/**
	 * A story without the files placed in it that match a pattern and that a test picks out: each
	 * goes with a paragraph holding nothing else, so no empty paragraph is left behind.
	 *
	 * @param string   $story  The story.
	 * @param string   $placed The pattern of what's placed (a regular expression without delimiters).
	 * @param callable $goes   Whether what's placed, as found, is to go.
	 */
	private static function take_out( string $story, string $placed, callable $goes ): string {
		$placed = '(?<placed><p\b[^>]*>\s*(?:' . $placed . ')\s*</p>|' . $placed . ')';
		foreach ( array(
			// At the start of the story, with the space after it.
			'#\A\s*' . $placed . '\s*#is',
			// In a paragraph of its own, with the line break before it.
			'#\R\s*\R[ \t]*' . $placed . '(?=[ \t]*(?:\R\s*\R|\s*\z))#is',
			// Anywhere else, such as in a line of text.
			'#' . $placed . '#is',
		) as $pattern ) {
			$story = (string) preg_replace_callback( $pattern, static fn( array $found ): string => $goes( $found['placed'] ) ? '' : $found[0], $story );
		}

		return $story;
	}

	/**
	 * An address as it's compared: without its scheme, query and fragment.
	 *
	 * @param string $address The address.
	 */
	private static function comparable( string $address ): string {
		return (string) preg_replace( '#^https?:#i', '', (string) strtok( $address, '?#' ) );
	}
}
