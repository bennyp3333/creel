<?php
/**
 * Patterns class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * creel's block patterns, from patterns/, which the angler inserts and then edits as their own:
 * Journal home, the blocks of a home page for the journal, which is also offered as a new page
 * starts.
 */
final class Patterns {

	/**
	 * The patterns' category in the block inserter.
	 */
	public const CATEGORY = 'creel';

	/**
	 * Registers creel's patterns and their category. Hooked to init.
	 */
	public static function register(): void {
		register_block_pattern_category( self::CATEGORY, array( 'label' => __( 'Fishing journal', 'creel' ) ) );

		register_block_pattern(
			'creel/journal-home',
			array(
				'title'         => __( 'Journal home', 'creel' ),
				'description'   => __( 'A home page for your fishing journal: a landscape photo behind the site title, your featured catches, your latest fishing sessions, and links to the Catches, Sessions and Map pages.', 'creel' ),
				'categories'    => array( self::CATEGORY ),
				'keywords'      => array( 'fishing', 'home', 'front page', 'catches', 'sessions' ),
				// Offered as a new page starts, as well as in the inserter.
				'blockTypes'    => array( 'core/post-content' ),
				'viewportWidth' => 1200,
				// Read only when an editor asks for patterns, so its links are the pages' addresses then.
				'filePath'      => plugin_dir_path( __DIR__ ) . 'patterns/journal-home.php',
			)
		);
	}
}
