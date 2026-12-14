<?php
/**
 * Plain_Text class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * Text the angler types, such as notes, turned into HTML for a page: shown as typed, with a blank
 * line starting a paragraph and a web address becoming a link.
 */
final class Plain_Text {

	/**
	 * Plain text as HTML for a page.
	 *
	 * @param string $text The text.
	 * @return string The HTML, with the text escaped.
	 */
	public static function to_html( string $text ): string {
		return wpautop( self::linked( $text ) );
	}

	/**
	 * Text as creel keeps it: as typed, with one kind of line break and nothing that isn't UTF-8.
	 * It's escaped wherever it's shown.
	 *
	 * @param string $text The text given.
	 */
	public static function as_kept( string $text ): string {
		return wp_check_invalid_utf8( str_replace( array( "\r\n", "\r" ), "\n", $text ), true );
	}

	/**
	 * A catch's content, its notes, as plain text wherever WordPress shows it, such as in feeds.
	 * Hooked to the_content at priority 0, so the notes are escaped before WordPress's embeds (8),
	 * blocks (9) and shortcodes (11) look at them. WordPress's own paragraphs follow, at priority 10.
	 *
	 * @param string $content The post's content.
	 */
	public static function catch_content( string $content ): string {
		return Catches::POST_TYPE === get_post_type() ? self::linked( $content ) : $content;
	}

	/**
	 * Plain text escaped for HTML, with its web addresses made links and its square brackets
	 * written as entities, so nothing in it runs as a shortcode.
	 *
	 * @param string $text The text.
	 */
	private static function linked( string $text ): string {
		return str_replace( array( '[', ']' ), array( '&#91;', '&#93;' ), make_clickable( esc_html( $text ) ) );
	}
}
