<?php
/**
 * Tests for the check that creel's built JavaScript is present.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Built_Files;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * A copy of creel cloned from git has no build/ folder until `npm run build` runs.
 * The release zip always has one.
 */
final class Built_Files_Test extends TestCase {

	/**
	 * A throwaway folder standing in for creel's plugin folder.
	 *
	 * @var string
	 */
	private string $plugin_dir;

	/**
	 * Makes an empty plugin folder for each test.
	 */
	protected function set_up(): void {
		parent::set_up();
		$this->plugin_dir = sys_get_temp_dir() . '/creel-built-files-' . uniqid();
		mkdir( $this->plugin_dir );
	}

	/**
	 * Removes the plugin folder and anything a test put in it.
	 */
	protected function tear_down(): void {
		$files = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $this->plugin_dir, FilesystemIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $files as $file ) {
			if ( $file->isDir() ) {
				rmdir( $file->getPathname() );
			} else {
				unlink( $file->getPathname() );
			}
		}
		rmdir( $this->plugin_dir );
		parent::tear_down();
	}

	public function test_a_copy_without_a_build_folder_is_missing_its_built_files(): void {
		$this->assertFalse( Built_Files::present( $this->plugin_dir ) );
	}

	public function test_an_empty_build_folder_is_missing_its_built_files(): void {
		mkdir( $this->plugin_dir . '/build' );

		$this->assertFalse( Built_Files::present( $this->plugin_dir ) );
	}

	public function test_a_built_copy_has_its_built_files(): void {
		mkdir( $this->plugin_dir . '/build' );
		file_put_contents( $this->plugin_dir . '/build/index.asset.php', "<?php return array();\n" );

		$this->assertTrue( Built_Files::present( $this->plugin_dir ) );
	}

	public function test_a_built_copy_in_a_folder_with_brackets_in_its_name_has_its_built_files(): void {
		$plugin_dir = $this->plugin_dir . '/creel [copy]';
		mkdir( $plugin_dir . '/build', 0777, true );
		file_put_contents( $plugin_dir . '/build/index.asset.php', "<?php return array();\n" );

		$this->assertTrue( Built_Files::present( $plugin_dir ) );
	}
}
