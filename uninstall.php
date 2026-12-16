<?php
/**
 * What deleting creel removes. WordPress runs this when the angler deletes creel on the Plugins
 * screen, with creel switched off and not loaded.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// What creel.php gives the rest of creel's code.
defined( 'CREEL_FILE' ) || define( 'CREEL_FILE', __DIR__ . '/creel.php' );
defined( 'CREEL_DIR' ) || define( 'CREEL_DIR', __DIR__ );

require_once __DIR__ . '/includes/autoload.php';

Creel\Lifecycle::uninstall();
