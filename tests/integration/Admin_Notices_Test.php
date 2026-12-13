<?php
/**
 * Tests for the notices creel shows in wp-admin.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

/**
 * creel warns in wp-admin about things that stop it working: a classic theme,
 * or a copy of creel without its built files.
 */
final class Admin_Notices_Test extends WP_UnitTestCase {

	/**
	 * WordPress's theme folders before the test added creel's test themes.
	 *
	 * @var string[]
	 */
	private array $original_theme_directories;

	/**
	 * Adds the test themes and signs in as an administrator.
	 */
	public function set_up(): void {
		parent::set_up();

		$this->original_theme_directories = $GLOBALS['wp_theme_directories'];
		register_theme_directory( __DIR__ . '/fixtures/themes' );
		wp_clean_themes_cache();

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	/**
	 * Removes the test themes.
	 */
	public function tear_down(): void {
		$GLOBALS['wp_theme_directories'] = $this->original_theme_directories;
		wp_clean_themes_cache();

		parent::tear_down();
	}

	public function test_on_a_classic_theme_wp_admin_says_creels_pages_need_a_block_theme(): void {
		switch_theme( 'creel-test-classic' );

		$this->assertStringContainsString( 'need a block theme', $this->admin_notices() );
	}

	public function test_on_a_block_theme_there_is_no_theme_notice(): void {
		switch_theme( 'creel-test-block' );

		$this->assertStringNotContainsString( 'block theme', $this->admin_notices() );
	}

	public function test_people_who_cannot_change_the_theme_are_not_told_to(): void {
		switch_theme( 'creel-test-classic' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$this->assertStringNotContainsString( 'block theme', $this->admin_notices() );
	}

	public function test_when_creels_built_files_are_missing_wp_admin_points_to_the_release_zip(): void {
		switch_theme( 'creel-test-block' );

		$this->assertStringContainsString(
			'https://github.com/bennyp3333/creel/releases/latest',
			$this->notices_for_a_copy_of_creel( false )
		);
	}

	public function test_a_built_copy_of_creel_on_a_block_theme_shows_no_notices(): void {
		switch_theme( 'creel-test-block' );

		$this->assertSame( '', $this->notices_for_a_copy_of_creel( true ) );
	}

	public function test_people_who_cannot_install_creel_are_not_told_to(): void {
		switch_theme( 'creel-test-block' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$this->assertSame( '', $this->notices_for_a_copy_of_creel( false ) );
	}

	/**
	 * Prints wp-admin's notices, as WordPress does at the top of each screen.
	 */
	private function admin_notices(): string {
		ob_start();
		do_action( 'admin_notices' );
		return (string) ob_get_clean();
	}

	/**
	 * Prints creel's notices for a throwaway copy of creel, built or not.
	 *
	 * @param bool $built Whether the copy has its built files, as the release zip does.
	 */
	private function notices_for_a_copy_of_creel( bool $built ): string {
		$plugin_dir = get_temp_dir() . 'creel-notices-' . uniqid();
		mkdir( $plugin_dir );
		if ( $built ) {
			mkdir( $plugin_dir . '/build' );
			file_put_contents( $plugin_dir . '/build/index.js', '' );
		}

		ob_start();
		( new Creel\Admin_Notices( $plugin_dir ) )->render();
		$notices = (string) ob_get_clean();

		if ( $built ) {
			unlink( $plugin_dir . '/build/index.js' );
			rmdir( $plugin_dir . '/build' );
		}
		rmdir( $plugin_dir );

		return $notices;
	}
}
