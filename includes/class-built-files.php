<?php
/**
 * Built_Files class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * Tells whether a copy of creel has its built JavaScript.
 *
 * `npm run build` writes creel's JavaScript into build/, which isn't in git.
 * The release zip includes it, but a plain git clone doesn't.
 */
final class Built_Files {

	/**
	 * Whether the given plugin folder has creel's built files: a build/ folder with something in it.
	 *
	 * @param string $plugin_dir creel's plugin folder.
	 */
	public static function present( string $plugin_dir ): bool {
		$build_dir = $plugin_dir . '/build';
		if ( ! is_dir( $build_dir ) ) {
			return false;
		}

		// The folder's first entry, if it has one (FilesystemIterator skips . and ..).
		$entries = new \FilesystemIterator( $build_dir );
		return $entries->valid();
	}
}
