<?php
/**
 * Bootstrap for creel's unit tests, which run without WordPress.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

// creel's files stop when loaded outside WordPress, so stand in for it.
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}

require_once dirname( __DIR__, 2 ) . '/vendor/autoload.php';
require_once dirname( __DIR__, 2 ) . '/includes/autoload.php';
require_once dirname( __DIR__ ) . '/support/Sample_Image.php';
require_once dirname( __DIR__ ) . '/support/Sample_Video.php';
