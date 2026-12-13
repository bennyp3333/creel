<?php
/**
 * Admin_Notices class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * The notices creel shows at the top of wp-admin when something stops it working.
 */
final class Admin_Notices {

	/**
	 * Where creel's release zip is downloaded.
	 */
	private const RELEASES_URL = 'https://github.com/bennyp3333/creel/releases/latest';

	/**
	 * creel's plugin folder, checked for its built files.
	 *
	 * @var string
	 */
	private string $plugin_dir;

	/**
	 * Sets up the notices for a copy of creel.
	 *
	 * @param string $plugin_dir creel's plugin folder, checked for its built files.
	 */
	public function __construct( string $plugin_dir ) {
		$this->plugin_dir = $plugin_dir;
	}

	/**
	 * Prints creel's notices for the signed-in user. Hooked to admin_notices.
	 */
	public function render(): void {
		if ( ! Built_Files::present( $this->plugin_dir ) && current_user_can( 'activate_plugins' ) ) {
			$this->render_missing_build_notice();
		}

		if ( ! wp_is_block_theme() && current_user_can( 'switch_themes' ) ) {
			$this->render_classic_theme_notice();
		}
	}

	/**
	 * Says that this copy of creel lacks its built files and points to the release zip.
	 */
	private function render_missing_build_notice(): void {
		$zip_link = sprintf(
			'<a href="%s">%s</a>',
			esc_url( self::RELEASES_URL ),
			esc_html__( 'its latest release', 'creel' )
		);

		wp_admin_notice(
			sprintf(
				/* translators: %s: a link to creel's latest release on GitHub. */
				esc_html__( 'creel is missing its built files, so parts of it won\'t work. A copy of creel taken straight from git doesn\'t include them. Install creel from the creel.zip file on %s instead.', 'creel' ),
				$zip_link
			),
			array( 'type' => 'error' )
		);
	}

	/**
	 * Says that creel's pages need a block theme.
	 */
	private function render_classic_theme_notice(): void {
		$themes_link = sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'themes.php' ) ),
			esc_html__( 'Appearance › Themes', 'creel' )
		);

		wp_admin_notice(
			sprintf(
				/* translators: 1: the active theme's name, 2: a link to the Themes screen. */
				esc_html__( 'creel\'s pages need a block theme, but %1$s is a classic theme. Choose a block theme in %2$s.', 'creel' ),
				esc_html( wp_get_theme()->get( 'Name' ) ),
				$themes_link
			),
			array( 'type' => 'warning' )
		);
	}
}
