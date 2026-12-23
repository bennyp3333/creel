<?php
/**
 * Bootstrap for creel's integration tests: WordPress's own PHPUnit test suite with a real database.
 *
 * Set up WordPress and its test library first with bin/install-wp-tests.sh.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

$creel_tests_dir = getenv( 'WP_TESTS_DIR' );
if ( ! $creel_tests_dir ) {
	$creel_tests_dir = rtrim( sys_get_temp_dir(), '/\\' ) . '/wordpress-tests-lib';
}

if ( ! file_exists( $creel_tests_dir . '/includes/functions.php' ) ) {
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Command-line message, not a page.
	echo "WordPress's test library isn't in {$creel_tests_dir}. Run bin/install-wp-tests.sh first, or set WP_TESTS_DIR." . PHP_EOL;
	exit( 1 );
}

define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', dirname( __DIR__, 2 ) . '/vendor/yoast/phpunit-polyfills' );

require_once $creel_tests_dir . '/includes/functions.php';

// Load creel the way WordPress loads an active plugin, on a site set up as creel expects:
// pretty permalinks and a block theme. These are set before WordPress reads them.
tests_add_filter(
	'muplugins_loaded',
	static function () {
		update_option( 'permalink_structure', '/%postname%/' );

		register_theme_directory( __DIR__ . '/fixtures/themes' );
		update_option( 'template', 'creel-test-block' );
		update_option( 'stylesheet', 'creel-test-block' );

		require dirname( __DIR__, 2 ) . '/creel.php';

		// The WordPress Importer (bin/install-wp-tests.sh puts it in), for the tests of moving a
		// journal. It loads only where importers are wanted, as on Tools › Import or in `wp import`.
		define( 'WP_LOAD_IMPORTERS', true );
		require ABSPATH . 'wp-content/plugins/wordpress-importer/wordpress-importer.php';
	}
);

require $creel_tests_dir . '/includes/bootstrap.php';

// Tests run in a process of their own (Tools › Export runs once per request) find WordPress installed.
putenv( 'WP_TESTS_SKIP_INSTALL=1' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- For the test runner's own processes.

// Activate creel once, as on a real site. This gives Administrators and Editors creel's permissions.
do_action( 'activate_' . plugin_basename( CREEL_FILE ), false );

require __DIR__ . '/Redirect_Exception.php';
require __DIR__ . '/Journal_Test_Case.php';
require __DIR__ . '/List_Screen_Reading.php';
require __DIR__ . '/Fact_Card_Reading.php';
require __DIR__ . '/Chip_Reading.php';
require __DIR__ . '/Menu_Reading.php';
require __DIR__ . '/Page_Columns_Reading.php';
require __DIR__ . '/Test_Upgrade_Step.php';
require dirname( __DIR__ ) . '/support/Sample_Image.php';
require dirname( __DIR__ ) . '/support/Sample_Video.php';
require dirname( __DIR__ ) . '/support/Fake_Open_Meteo.php';
require dirname( __DIR__ ) . '/support/Fake_Usgs.php';
