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
	private const BLOCKS = array( 'catch-facts', 'photos-and-videos', 'notes', 'map', 'session-details', 'fishing-session', 'gear-list', 'gear-used', 'gear-card', 'species-details', 'conditions', 'catch-list', 'session-list', 'posts', 'like' );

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
}
