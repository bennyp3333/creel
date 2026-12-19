<?php
/**
 * Units class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * Lengths and weights in a unit system. Catches store them in metric, centimetres and kilograms;
 * these turn them into what an angler reads in the site's system. The catch editor turns what's
 * typed into metric itself (src/photo-import/fill-in.js).
 */
final class Units {

	/**
	 * Inches, and pounds and ounces.
	 */
	public const IMPERIAL = 'imperial';

	/**
	 * Centimetres and kilograms.
	 */
	public const METRIC = 'metric';

	private const CM_PER_INCH = 2.54;

	private const KG_PER_POUND = 0.45359237;

	private const OUNCES_PER_POUND = 16;

	/**
	 * A length as visitors read it: decimal inches or centimetres, such as "17.25 in".
	 *
	 * @param float  $cm     The length in centimetres.
	 * @param string $system The unit system.
	 */
	public static function length( float $cm, string $system ): string {
		$typed = self::IMPERIAL === $system ? $cm / self::CM_PER_INCH : $cm;

		/* translators: 1: a length, such as 17.25. 2: its unit, such as in or cm. */
		return sprintf( __( '%1$s %2$s', 'creel' ), self::readable_number( $typed ), self::length_unit( $system ) );
	}

	/**
	 * A weight as visitors read it: pounds and ounces rounded to the nearest ounce, such as
	 * "3 lb 5 oz", or decimal kilograms, such as "1.5 kg".
	 *
	 * @param float  $kg     The weight in kilograms.
	 * @param string $system The unit system.
	 */
	public static function weight( float $kg, string $system ): string {
		if ( self::IMPERIAL !== $system ) {
			/* translators: 1: a weight, such as 1.5. 2: its unit, kg. */
			return sprintf( __( '%1$s %2$s', 'creel' ), self::readable_number( $kg ), _x( 'kg', 'kilograms', 'creel' ) );
		}

		$ounces = (int) round( $kg / self::KG_PER_POUND * self::OUNCES_PER_POUND );
		$pounds = intdiv( $ounces, self::OUNCES_PER_POUND );
		$ounces = $ounces % self::OUNCES_PER_POUND;
		if ( 0 === $ounces ) {
			/* translators: %s: a number of pounds. */
			return sprintf( __( '%s lb', 'creel' ), number_format_i18n( $pounds ) );
		}
		if ( 0 === $pounds ) {
			/* translators: %s: a number of ounces. */
			return sprintf( __( '%s oz', 'creel' ), number_format_i18n( $ounces ) );
		}

		/* translators: 1: a number of pounds. 2: a number of ounces. */
		return sprintf( __( '%1$s lb %2$s oz', 'creel' ), number_format_i18n( $pounds ), number_format_i18n( $ounces ) );
	}

	/**
	 * The unit lengths are shown in: in or cm.
	 *
	 * @param string $system The unit system.
	 */
	private static function length_unit( string $system ): string {
		return self::IMPERIAL === $system ? _x( 'in', 'inches', 'creel' ) : _x( 'cm', 'centimetres', 'creel' );
	}

	/**
	 * A number with at most two decimals and no trailing zeros, written as the site's language writes numbers.
	 *
	 * @param float $number The number.
	 */
	private static function readable_number( float $number ): string {
		$plain    = self::plain_number( $number );
		$point    = strpos( $plain, '.' );
		$decimals = false === $point ? 0 : strlen( $plain ) - $point - 1;

		return number_format_i18n( $number, $decimals );
	}

	/**
	 * A number with at most two decimals and no trailing zeros, written with a point, to count its decimals.
	 *
	 * @param float $number The number.
	 */
	private static function plain_number( float $number ): string {
		return rtrim( rtrim( number_format( $number, 2, '.', '' ), '0' ), '.' );
	}
}
