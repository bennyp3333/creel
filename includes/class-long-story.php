<?php
/**
 * Long_Story class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * The long story rule (decided in #184): a fishing session's story over about 100 words, or one
 * with a photo or video placed in it. Its session's page takes the long-story layout (Layouts).
 * Pure: it reads the story's text only.
 */
final class Long_Story {

	/**
	 * The most words a story holds without being long.
	 */
	public const MOST_WORDS = 100;

	/**
	 * WordPress's own shortcodes, which Add Media and the classic editor place: what one holds, such
	 * as a caption, is no more the story's text than the shortcode is. Anything else in square
	 * brackets is the angler's, such as "[sic]".
	 */
	private const SHORTCODES = array( 'audio', 'caption', 'wp_caption', 'embed', 'gallery', 'playlist', 'video' );

	/**
	 * Whether a story is long: over about 100 words, or with a photo or video placed in it, as
	 * Story_Files finds them.
	 *
	 * @param string $story The story, as the angler wrote it in the classic editor.
	 */
	public static function is_long( string $story ): bool {
		return Story_Files::photos( $story ) || Story_Files::videos( $story ) || self::words( $story ) > self::MOST_WORDS;
	}

	/**
	 * How many words a story holds, in its text alone: without WordPress's shortcodes and what they
	 * hold, captions or HTML. A tag parts the words either side of it, and a dash or a symbol is no
	 * word.
	 *
	 * @param string $story The story.
	 */
	public static function words( string $story ): int {
		$names = implode( '|', self::SHORTCODES );
		$text  = (string) preg_replace( '#\[(' . $names . ')\b[^\]]*+\](?:(?:(?!\[/?\1\b).)*+\[/\1\])?|\[/(?:' . $names . ')\]|<figcaption\b.*?</figcaption>#is', ' ', $story );
		$text  = html_entity_decode( (string) preg_replace( '/<[^>]*+>/', ' ', $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		return (int) preg_match_all( '/[^\s\p{Z}\p{L}\p{N}]*+[\p{L}\p{N}][^\s\p{Z}]*+/u', $text );
	}
}
