<?php
/**
 * Unreadable_Image class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * Thrown when an image file is damaged or cut short, so creel can't tell its metadata from its picture.
 */
final class Unreadable_Image extends \RuntimeException {
}
