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
 * creel's block patterns, which the angler inserts and then edits as their own: Journal home
 * (patterns/), the blocks of a home page for the journal, and a pattern for each of the Catches,
 * Sessions, Map, Gear and Stats pages, holding what creel makes it with (see Journal_Pages), so the
 * angler can get one back, all also offered as a new page starts; and creel credit (patterns/), a
 * line for the site's footer saying the journal is made with creel.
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
				'description'   => __( 'A home page for your fishing journal: a landscape photo behind the site title, your featured catches, your latest fishing sessions, and links to the Catches, Sessions, Map and Stats pages.', 'creel' ),
				'categories'    => array( self::CATEGORY ),
				'keywords'      => array( 'fishing', 'home', 'front page', 'catches', 'sessions' ),
				// Offered as a new page starts, as well as in the inserter.
				'blockTypes'    => array( 'core/post-content' ),
				'viewportWidth' => 1200,
				// Read only when an editor asks for patterns, so its links are the pages' addresses then.
				'filePath'      => plugin_dir_path( __DIR__ ) . 'patterns/journal-home.php',
			)
		);

		// Only in the inserter: the angler adds it to their footer themselves.
		register_block_pattern(
			'creel/creel-credit',
			array(
				'title'       => __( 'creel credit', 'creel' ),
				'description' => __( 'A line for your site\'s footer: "Fishing journal made with creel", with creel linking to creel\'s page on GitHub.', 'creel' ),
				'categories'  => array( self::CATEGORY ),
				'keywords'    => array( 'footer', 'credit', 'made with', 'creel' ),
				'filePath'    => plugin_dir_path( __DIR__ ) . 'patterns/creel-credit.php',
			)
		);

		foreach ( Journal_Pages::pages() as $page => $as_made ) {
			register_block_pattern(
				'creel/' . str_replace( '_', '-', $page ),
				array(
					'title'         => $as_made['pattern_title'],
					'description'   => $as_made['pattern_about'],
					'content'       => $as_made['blocks'],
					'categories'    => array( self::CATEGORY ),
					'keywords'      => array( 'fishing', 'page', $as_made['title'] ),
					// Offered as a new page starts, as well as in the inserter.
					'blockTypes'    => array( 'core/post-content' ),
					'postTypes'     => array( 'page' ),
					'viewportWidth' => 1200,
				)
			);
		}
	}
}
