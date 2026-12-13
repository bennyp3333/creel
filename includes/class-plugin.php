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
		add_action( 'admin_notices', array( new Admin_Notices( CREEL_DIR ), 'render' ) );
	}
}
