<?php
/**
 * Prints what this server's Imagick reads from the sample iPhone HEIC, as committed and with the
 * made-up metadata the tests write into it: its pictures, its profiles (the EXIF block among them)
 * and whether it converts to JPEG. CI runs it on Debian before the tests, so their logs show how
 * each ImageMagick handles an iPhone's HEIC.
 *
 * Run as: php tests/support/imagick-reads-heic.php
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.WP.AlternativeFunctions -- A command-line check, outside WordPress.

require __DIR__ . '/Sample_Image.php';

if ( ! extension_loaded( 'imagick' ) ) {
	echo "Imagick isn't installed.\n";
	exit;
}

$samples = array(
	'as committed'          => (string) file_get_contents( __DIR__ . '/iphone.heic' ),
	'with made-up metadata' => Sample_Image::iphone_heic()
		->taken( '2026:06:14 06:32:10', '47', '-05:00' )
		->at( 12.3456, -45.6789 )
		->with_image_id( 'C0FFEE00C0FFEE00C0FFEE00C0FFEE00' )
		->by_camera( 'Made-up Camera Co' )
		->with_xmp( '<x:xmpmeta xmlns:x="adobe:ns:meta/">Made-up XMP</x:xmpmeta>' )
		->bytes(),
);

foreach ( $samples as $name => $heic ) {
	echo "The iPhone HEIC {$name}:\n";
	try {
		$image = new Imagick();
		$image->setFormat( 'HEIC' );
		$image->readImageBlob( $heic );
		printf( "  %d picture(s), the first %d x %d\n", $image->getNumberImages(), $image->getImageWidth(), $image->getImageHeight() );
		foreach ( $image->getImageProfiles( '*', true ) as $profile => $bytes ) {
			printf( "  %s profile: %d bytes, starting %s\n", $profile, strlen( $bytes ), bin2hex( substr( $bytes, 0, 16 ) ) );
		}
		$image->stripImage();
		$image->setFormat( 'JPEG' );
		$image->setImageFormat( 'JPEG' );
		printf( "  as a JPEG: %d bytes\n", strlen( $image->getImageBlob() ) );
	} catch ( ImagickException $unreadable ) {
		echo '  Imagick failed: ', $unreadable->getMessage(), "\n";
	}
}
