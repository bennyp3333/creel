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
	private const BLOCKS = array( 'catch-facts', 'photos-and-videos', 'notes', 'map', 'session-details', 'fishing-session', 'gear-list', 'gear-used', 'gear-card', 'species-details', 'conditions', 'stats', 'catch-list', 'session-list', 'posts', 'like' );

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
			'creel/stats'     => array(
				'year'                   => __( 'Year, or empty for the visitor\'s choice', 'creel' ),
				'showTotals'             => __( 'Show totals', 'creel' ),
				'showCatchesByMonth'     => __( 'Show catches by month', 'creel' ),
				'showCatchesByMoonPhase' => __( 'Show catches by moon phase', 'creel' ),
				'showSpecies'            => __( 'Show species', 'creel' ),
			),
		);
		foreach ( $labels[ $metadata['name'] ?? '' ] ?? array() as $setting => $label ) {
			if ( isset( $metadata['attributes'][ $setting ] ) ) {
				$metadata['attributes'][ $setting ]['label'] = $label;
			}
		}

		return $metadata;
	}

	/**
	 * The year a Stats block's Year setting fixes it to, as in a season recap, or 0 for the
	 * visitor's choice: its year drop-down. Anything but a year is the visitor's choice.
	 *
	 * @param array<string, mixed> $attributes The block's settings.
	 */
	public static function stats_year( array $attributes ): int {
		$year = trim( is_scalar( $attributes['year'] ?? null ) ? (string) $attributes['year'] : '' );

		return preg_match( '/^\d{4}$/', $year ) ? (int) $year : 0;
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
