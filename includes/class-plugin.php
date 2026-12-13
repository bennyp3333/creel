<?php
/**
 * Plugin class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * Connects creel's parts to WordPress.
 */
final class Plugin {

	/**
	 * Hooks creel into WordPress. Called once, when creel.php loads.
	 */
	public static function boot(): void {
		// Catches: the data layer.
		add_action( 'init', array( Catches::class, 'register' ) );
		add_filter( 'wp_insert_post_data', array( Catches::class, 'derive_post_fields' ), 10, 2 );
		add_action( 'save_post_' . Catches::POST_TYPE, array( Catches::class, 'write_declared_changes' ) );
		add_action( 'rest_api_init', array( Catch_Rest::class, 'register_fields' ) );
		add_filter( 'rest_pre_insert_' . Catches::POST_TYPE, array( Catch_Rest::class, 'check_and_declare_save' ), 10, 2 );
		add_action( 'set_object_terms', array( Catches::class, 'keep_one_species' ), 10, 4 );

		// The catch edit screen.
		add_filter( 'use_block_editor_for_post_type', array( Catch_Edit_Screen::class, 'use_block_editor' ), 10, 2 );
		add_action( 'add_meta_boxes_' . Catches::POST_TYPE, array( Catch_Edit_Screen::class, 'add_meta_boxes' ) );
		add_action( 'load-post.php', array( Catch_Edit_Screen::class, 'declare_form_changes' ) );
		add_filter( 'redirect_post_location', array( Catch_Edit_Screen::class, 'flag_refused_publish' ), 10, 2 );
		add_action( 'admin_notices', array( Catch_Edit_Screen::class, 'render_notices' ) );

		// Public pages: blocks, and the layouts made from them.
		add_action( 'init', array( Blocks::class, 'register' ) );
		add_filter( 'rest_request_before_callbacks', array( Blocks::class, 'note_preview_start' ), 10, 3 );
		add_filter( 'rest_request_after_callbacks', array( Blocks::class, 'note_preview_end' ) );
		add_action( 'init', array( Layouts::class, 'register' ) );

		add_action( 'admin_notices', array( new Admin_Notices( CREEL_DIR ), 'render' ) );
	}
}
