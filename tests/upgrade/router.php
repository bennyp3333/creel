<?php
/**
 * Serves the upgrade check's WordPress site with PHP's built-in web server (bin/check-upgrade.sh):
 * files as they are, and every other address through WordPress's index.php, as a web server's
 * rewrite rules do for pretty permalinks.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

$creel_path = (string) parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH );
if ( is_file( $_SERVER['DOCUMENT_ROOT'] . $creel_path ) ) {
	return false;
}

$_SERVER['SCRIPT_NAME'] = '/index.php';
require $_SERVER['DOCUMENT_ROOT'] . '/index.php';
