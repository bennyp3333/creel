<?php
/**
 * Plugin Name:       creel
 * Plugin URI:        https://github.com/bennyp3333/creel
 * Description:       A self-hosted fishing journal: log your fishing sessions and catches, map them and publish them on your own site.
 * Version:           0.0.0
 * Requires at least: 7.0
 * Requires PHP:      8.2
 * Author:            creel contributors
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       creel
 * Domain Path:       /languages
 * Update URI:        https://github.com/bennyp3333/creel
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

define( 'CREEL_FILE', __FILE__ );
define( 'CREEL_DIR', __DIR__ );

require_once __DIR__ . '/includes/autoload.php';

register_activation_hook( __FILE__, array( Creel\Lifecycle::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( Creel\Lifecycle::class, 'deactivate' ) );

Creel\Plugin::boot();
