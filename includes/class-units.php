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
 * these turn them into what an angler types and reads in the site's system, and back.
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
			return sprintf( __( '%1$s %2$s', 'creel' ), self::readable_number( $kg ), self::weight_unit( $system ) );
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
	 * A length typed in a unit system (inches or centimetres), in centimetres.
	 *
	 * @param float  $typed  The length as typed.
	 * @param string $system The unit system it was typed in.
	 */
	public static function length_to_cm( float $typed, string $system ): float {
		return self::IMPERIAL === $system ? $typed * self::CM_PER_INCH : $typed;
	}

	/**
	 * A weight typed in a unit system (decimal pounds or kilograms), in kilograms.
	 *
	 * @param float  $typed  The weight as typed.
	 * @param string $system The unit system it was typed in.
	 */
	public static function weight_to_kg( float $typed, string $system ): float {
		return self::IMPERIAL === $system ? $typed * self::KG_PER_POUND : $typed;
	}

	/**
	 * A length as a form shows it for typing over: decimal inches or centimetres, such as 17.25.
	 *
	 * @param float|null $cm     The length in centimetres, or null for none.
	 * @param string     $system The unit system.
	 * @return string The number, with a point for decimals, or '' for none.
	 */
	public static function length_for_input( ?float $cm, string $system ): string {
		return null === $cm ? '' : self::plain_number( self::IMPERIAL === $system ? $cm / self::CM_PER_INCH : $cm );
	}

	/**
	 * A weight as a form shows it for typing over: decimal pounds or kilograms, such as 3.3.
	 *
	 * @param float|null $kg     The weight in kilograms, or null for none.
	 * @param string     $system The unit system.
	 * @return string The number, with a point for decimals, or '' for none.
	 */
	public static function weight_for_input( ?float $kg, string $system ): string {
		return null === $kg ? '' : self::plain_number( self::IMPERIAL === $system ? $kg / self::KG_PER_POUND : $kg );
	}

	/**
	 * The unit lengths are typed and shown in: in or cm.
	 *
	 * @param string $system The unit system.
	 */
	public static function length_unit( string $system ): string {
		return self::IMPERIAL === $system ? _x( 'in', 'inches', 'creel' ) : _x( 'cm', 'centimetres', 'creel' );
	}

	/**
	 * The unit weights are typed in: lb or kg.
	 *
	 * @param string $system The unit system.
	 */
	public static function weight_unit( string $system ): string {
		return self::IMPERIAL === $system ? _x( 'lb', 'pounds', 'creel' ) : _x( 'kg', 'kilograms', 'creel' );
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
	 * A number with at most two decimals and no trailing zeros, written with a point, as forms take it.
	 *
	 * @param float $number The number.
	 */
	private static function plain_number( float $number ): string {
		return rtrim( rtrim( number_format( $number, 2, '.', '' ), '0' ), '.' );
	}
}
