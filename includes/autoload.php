<?php
/**
 * Loads creel's classes on first use.
 *
 * Classes live in the Creel namespace and follow WordPress's file names:
 * Creel\Admin_Notices is in includes/class-admin-notices.php, and
 * Creel\Photo_Import\Grouping would be in includes/photo-import/class-grouping.php.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = 'Creel\\';
		if ( ! str_starts_with( $class_name, $prefix ) ) {
			return;
		}

		$parts = explode( '\\', substr( $class_name, strlen( $prefix ) ) );
		$parts = array_map(
			static fn( string $part ): string => strtolower( str_replace( '_', '-', $part ) ),
			$parts
		);

		$file = 'class-' . array_pop( $parts ) . '.php';
		$path = __DIR__ . '/' . ( $parts ? implode( '/', $parts ) . '/' : '' ) . $file;

		if ( is_readable( $path ) ) {
			require_once $path;
		}
	}
);
