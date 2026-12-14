<?php
/**
 * Heic_Converter class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a HEIC photo, as iPhones take them, into a JPEG through PHP's Imagick extension, and gives
 * the EXIF block it held, so creel can read when and where it was taken before keeping only the
 * JPEG.
 *
 * Imagick reads HEIC where ImageMagick has its HEIC coder, and libheif a decoder for HEVC.
 */
final class Heic_Converter {

	/**
	 * The JPEG's quality: high, as the JPEG stands in for the photo as taken and WordPress makes
	 * its smaller sizes from it.
	 */
	private const JPEG_QUALITY = 90;

	/**
	 * Whether creel converts HEIC photos here, rather than refusing them: where PHP's Imagick
	 * extension is installed and WordPress's image editor handles HEIC, as it does once Imagick
	 * reads HEIC. (WordPress goes by ImageMagick's formats, so a HEIC coder whose libheif lacks an
	 * HEVC decoder passes too, and then fails on each photo.)
	 */
	public static function available(): bool {
		return extension_loaded( 'imagick' ) && wp_image_editor_supports( array( 'mime_type' => 'image/heic' ) );
	}

	/**
	 * A HEIC photo as a JPEG, with the EXIF block it held.
	 *
	 * The JPEG is the HEIC's main picture with its colour profile, and holds no other metadata.
	 * libheif turns the picture upright as it reads it, as HEIF says to, so the JPEG needs no
	 * rotation tag (and a HEIC's own EXIF rotation, which HEIF says to ignore, is dropped).
	 *
	 * @param string $heic The HEIC file's bytes.
	 * @return array{jpeg: string, exif: string} The JPEG, and the EXIF block (a TIFF structure) or ''.
	 * @throws Unreadable_Image If Imagick can't read the HEIC.
	 */
	public static function convert( string $heic ): array {
		try {
			$images = new \Imagick();
			$images->setFormat( 'HEIC' );
			$images->readImageBlob( $heic );
			// Imagick may read a HEIC's other pictures too (a burst's, say). The main one comes first.
			$images->setFirstIterator();
			$photo = $images->getImage();
			$images->clear();

			$profiles = $photo->getImageProfiles( '*', true );
			$photo->stripImage();
			if ( isset( $profiles['icc'] ) ) {
				$photo->setImageProfile( 'icc', $profiles['icc'] );
			}
			$photo->setImageOrientation( \Imagick::ORIENTATION_TOPLEFT );
			// Imagick writes in the format it was told to read in (HEIC), not the picture's own,
			// unless it's told otherwise.
			$photo->setFormat( 'JPEG' );
			$photo->setImageFormat( 'JPEG' );
			$photo->setImageCompressionQuality( self::JPEG_QUALITY );
			$jpeg = $photo->getImageBlob();
			$photo->clear();
		} catch ( \ImagickException $unreadable ) {
			throw new Unreadable_Image( esc_html( 'Imagick couldn\'t read the HEIC: ' . $unreadable->getMessage() ) );
		}

		return array(
			'jpeg' => $jpeg,
			'exif' => self::tiff( (string) ( $profiles['exif'] ?? '' ) ),
		);
	}

	/**
	 * The TIFF structure in an EXIF profile as Imagick gives it. HEIF's Exif item starts with the
	 * offset to the structure, then usually EXIF's JPEG header (Exif\0\0), and ImageMagick keeps
	 * all, some or none of that, by version.
	 *
	 * @param string $profile The EXIF profile.
	 * @return string The TIFF structure, or '' if there's none.
	 */
	private static function tiff( string $profile ): string {
		if ( ! preg_match( '/\A(?:\0\0\0[\0-\x7F])?(?:Exif\0\0)?(?=MM\0\x2A|II\x2A\0)/', $profile, $start ) ) {
			return '';
		}

		return substr( $profile, strlen( $start[0] ) );
	}
}
