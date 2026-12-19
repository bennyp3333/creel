<?php
/**
 * Blocks class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * creel's blocks. Each is a folder in blocks/ with a block.json and a render.php.
 *
 * They're drawn by the server. Most are WordPress 7.0 PHP-only blocks: autoRegister in block.json
 * puts them in the editors with a preview drawn by the server, so they need no JavaScript of their
 * own. The Catch list, Session list and Map have sidebars of their own instead, in their
 * editorScripts (src/catch-list.js, src/session-list.js, src/map-block.js).
 */
final class Blocks {

	/**
	 * The folders of creel's blocks, in blocks/.
	 */
	private const BLOCKS = array( 'catch-facts', 'photos-and-videos', 'notes', 'map', 'session-details', 'fishing-session', 'gear-list', 'gear-used', 'gear-card', 'species-details', 'catch-list', 'session-list', 'posts', 'like' );

	/**
	 * The sessions whose story is being drawn, by ID, so a story that holds the Notes block doesn't
	 * draw itself again inside itself.
	 *
	 * @var array<int, true>
	 */
	private static array $stories_being_drawn = array();

	/**
	 * Registers creel's blocks. Hooked to init.
	 */
	public static function register(): void {
		foreach ( self::BLOCKS as $block ) {
			register_block_type( plugin_dir_path( __DIR__ ) . 'blocks/' . $block );
		}
	}

	/**
	 * Names the settings of creel's blocks that the editors' sidebars show by themselves, which
	 * WordPress does for the settings of a block with autoRegister, in words that can be translated
	 * (block.json's can't). Hooked to block_type_metadata.
	 *
	 * @param array<string, mixed> $metadata A block's block.json, as WordPress read it.
	 * @return array<string, mixed>
	 */
	public static function label_settings( array $metadata ): array {
		$labels = array(
			'creel/gear-list' => array( 'showCatchCounts' => __( 'Show catch counts', 'creel' ) ),
		);
		foreach ( $labels[ $metadata['name'] ?? '' ] ?? array() as $setting => $label ) {
			if ( isset( $metadata['attributes'][ $setting ] ) ) {
				$metadata['attributes'][ $setting ]['label'] = $label;
			}
		}

		return $metadata;
	}

	/**
	 * Whether a gear block may print shop links: on a page, but never in a feed or a REST answer
	 * (see Output_Context::is_feed_or_rest()), where a reader would see them without their labels and
	 * disclosure.
	 */
	public static function may_show_shop_links(): bool {
		return ! Output_Context::is_feed_or_rest();
	}

	/**
	 * A fishing session's story as a page shows it, filtered as any post's content is (paragraphs,
	 * embeds, shortcodes and blocks), as the Notes block draws it.
	 *
	 * @param Public_Session $session The session.
	 * @return string The story's HTML, or '' with no story, or inside itself.
	 */
	public static function story_html( Public_Session $session ): string {
		if ( '' === trim( $session->story ) || isset( self::$stories_being_drawn[ $session->id ] ) ) {
			return '';
		}

		self::$stories_being_drawn[ $session->id ] = true;
		try {
			return (string) apply_filters( 'the_content', $session->story ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter.
		} finally {
			unset( self::$stories_being_drawn[ $session->id ] );
		}
	}
}
