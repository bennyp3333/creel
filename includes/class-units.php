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
 * Lengths, weights and conditions in a unit system. Catches store them in metric: centimetres and
 * kilograms, °C, km/h and hPa; these turn them into what an angler reads in the site's system. The
 * catch editor turns what's typed into metric itself (src/photo-import/fill-in.js).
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

	/**
	 * Centimetres in an inch.
	 */
	public const CM_PER_INCH = 2.54;

	/**
	 * Kilograms in a pound.
	 */
	public const KG_PER_POUND = 0.45359237;

	private const OUNCES_PER_POUND = 16;

	private const KM_PER_MILE = 1.609344;

	private const HPA_PER_INHG = 33.8638866667;

	private const M3_PER_FT3 = 0.028316846592;

	private const M_PER_FOOT = 0.3048;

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
	 * A length as HTML: the one taken, or else its estimate, greyed (see estimate_html()).
	 *
	 * @param float|null $cm           The length taken in centimetres, or null if it wasn't measured.
	 * @param float|null $estimated_cm Its estimate, or null for none.
	 * @param string     $system       The unit system.
	 * @return string The length's HTML, or '' for none.
	 */
	public static function length_html( ?float $cm, ?float $estimated_cm, string $system ): string {
		return null !== $cm ? esc_html( self::length( $cm, $system ) ) : self::estimate_html( self::estimated_length( $estimated_cm, $system ) );
	}

	/**
	 * A weight as HTML: the one taken, or else its estimate, greyed (see estimate_html()).
	 *
	 * @param float|null $kg           The weight taken in kilograms, or null if it wasn't weighed.
	 * @param float|null $estimated_kg Its estimate, or null for none.
	 * @param string     $system       The unit system.
	 * @return string The weight's HTML, or '' for none.
	 */
	public static function weight_html( ?float $kg, ?float $estimated_kg, string $system ): string {
		return null !== $kg ? esc_html( self::weight( $kg, $system ) ) : self::estimate_html( self::estimated_weight( $estimated_kg, $system ) );
	}

	/**
	 * A fish's size as its catch card shows it: its length, then its weight, each the one taken or
	 * else its estimate, greyed, such as "20 in · ~3 lb 4 oz". Each is in a span of its own
	 * (creel-size), so a narrow box can keep it whole on a line.
	 *
	 * @param float|null $cm           The length taken in centimetres, or null if it wasn't measured.
	 * @param float|null $estimated_cm Its estimated length, or null for none.
	 * @param float|null $kg           The weight taken in kilograms, or null if it wasn't weighed.
	 * @param float|null $estimated_kg Its estimated weight, or null for none.
	 * @param string     $system       The unit system.
	 * @return string The size's HTML, or '' for none.
	 */
	public static function size_html( ?float $cm, ?float $estimated_cm, ?float $kg, ?float $estimated_kg, string $system ): string {
		$figures = array_filter( array( self::length_html( $cm, $estimated_cm, $system ), self::weight_html( $kg, $estimated_kg, $system ) ) );

		return implode( ' · ', array_map( static fn( string $figure ): string => '<span class="creel-size">' . $figure . '</span>', $figures ) );
	}

	/**
	 * An estimated length as visitors read it: to the nearest 0.5 in or 1 cm, with "~" in front,
	 * such as "~20.5 in".
	 *
	 * @param float|null $cm     The estimate in centimetres, or null for none.
	 * @param string     $system The unit system.
	 * @return string The estimate, or '' for none.
	 */
	public static function estimated_length( ?float $cm, string $system ): string {
		$rounded = null === $cm ? null : Size_Estimates::rounded_length_cm( $cm, $system );

		return null === $rounded ? '' : self::estimate( self::length( $rounded, $system ) );
	}

	/**
	 * An estimated weight as visitors read it: to the nearest 4 oz or 0.1 kg, with "~" in front,
	 * such as "~3 lb 4 oz".
	 *
	 * @param float|null $kg     The estimate in kilograms, or null for none.
	 * @param string     $system The unit system.
	 * @return string The estimate, or '' for none or one that rounds to nothing.
	 */
	public static function estimated_weight( ?float $kg, string $system ): string {
		$rounded = null === $kg ? null : Size_Estimates::rounded_weight_kg( $kg, $system );

		return null === $rounded ? '' : self::estimate( self::weight( $rounded, $system ) );
	}

	/**
	 * An estimate as HTML: greyed by its class (creel-estimate), and said to be one for screen
	 * readers, which skip the "~".
	 *
	 * @param string $estimate The estimate, as estimated_length() or estimated_weight() gives it.
	 * @return string Its HTML, or '' for none.
	 */
	public static function estimate_html( string $estimate ): string {
		if ( '' === $estimate ) {
			return '';
		}

		/* translators: said by screen readers after a size estimate, such as ~3 lb 4 oz. */
		return '<span class="creel-estimate">' . esc_html( $estimate ) . '<span class="screen-reader-text"> ' . esc_html__( '(estimated)', 'creel' ) . '</span></span>';
	}

	/**
	 * A size marked as an estimate.
	 *
	 * @param string $size The size, such as 3 lb 4 oz.
	 */
	private static function estimate( string $size ): string {
		/* translators: %s: an estimated size, such as 3 lb 4 oz. */
		return sprintf( __( '~%s', 'creel' ), $size );
	}

	/**
	 * A temperature as visitors read it: whole °F or °C, such as "58°F".
	 *
	 * @param float  $celsius The temperature in °C.
	 * @param string $system  The unit system.
	 */
	public static function temperature( float $celsius, string $system ): string {
		if ( self::IMPERIAL === $system ) {
			/* translators: %s: a temperature in degrees Fahrenheit, such as 58. */
			return sprintf( __( '%s°F', 'creel' ), number_format_i18n( self::degrees( $celsius, $system ) ) );
		}

		/* translators: %s: a temperature in degrees Celsius, such as 14. */
		return sprintf( __( '%s°C', 'creel' ), number_format_i18n( self::degrees( $celsius, $system ) ) );
	}

	/**
	 * Temperatures from lowest to highest as visitors read them, such as "43–56°F", or as one
	 * temperature, such as "56°F", where both read the same in whole degrees.
	 *
	 * @param float  $lowest  The lowest temperature in °C.
	 * @param float  $highest The highest in °C.
	 * @param string $system  The unit system.
	 */
	public static function temperature_range( float $lowest, float $highest, string $system ): string {
		$from = self::degrees( $lowest, $system );
		$to   = self::degrees( $highest, $system );
		if ( $from === $to ) {
			return self::temperature( $lowest, $system );
		}

		if ( self::IMPERIAL === $system ) {
			/* translators: 1: the lowest of some temperatures in degrees Fahrenheit, such as 43. 2: the highest, such as 56. */
			return sprintf( __( '%1$s–%2$s°F', 'creel' ), number_format_i18n( $from ), number_format_i18n( $to ) );
		}

		/* translators: 1: the lowest of some temperatures in degrees Celsius, such as 6. 2: the highest, such as 13. */
		return sprintf( __( '%1$s–%2$s°C', 'creel' ), number_format_i18n( $from ), number_format_i18n( $to ) );
	}

	/**
	 * A temperature in whole degrees of a unit system: °F or °C.
	 *
	 * @param float  $celsius The temperature in °C.
	 * @param string $system  The unit system.
	 */
	private static function degrees( float $celsius, string $system ): int {
		return (int) round( self::IMPERIAL === $system ? $celsius * 9 / 5 + 32 : $celsius );
	}

	/**
	 * A wind's speed as visitors read it: whole mph or km/h, such as "12 mph".
	 *
	 * @param float  $kmh    The speed in km/h.
	 * @param string $system The unit system.
	 */
	public static function wind_speed( float $kmh, string $system ): string {
		if ( self::IMPERIAL === $system ) {
			/* translators: %s: a speed in miles an hour, such as 12. */
			return sprintf( __( '%s mph', 'creel' ), number_format_i18n( (int) round( $kmh / self::KM_PER_MILE ) ) );
		}

		/* translators: %s: a speed in kilometres an hour, such as 20. */
		return sprintf( __( '%s km/h', 'creel' ), number_format_i18n( (int) round( $kmh ) ) );
	}

	/**
	 * An air pressure as visitors read it: inHg to 2 decimals, such as "30.09 inHg", or whole hPa.
	 *
	 * @param float  $hpa    The pressure in hPa.
	 * @param string $system The unit system.
	 */
	public static function pressure( float $hpa, string $system ): string {
		if ( self::IMPERIAL === $system ) {
			/* translators: %s: an air pressure in inches of mercury, such as 30.09. */
			return sprintf( __( '%s inHg', 'creel' ), number_format_i18n( $hpa / self::HPA_PER_INHG, 2 ) );
		}

		// With no thousands separator, as weather reports write it.
		/* translators: %s: an air pressure in hectopascals, such as 1019. */
		return sprintf( __( '%s hPa', 'creel' ), (string) (int) round( $hpa ) );
	}

	/**
	 * A river's flow as visitors read it: whole ft³/s, such as "1,046 ft³/s", or m³/s to 1 decimal.
	 *
	 * @param float  $m3s    The flow in m³/s.
	 * @param string $system The unit system.
	 */
	public static function flow( float $m3s, string $system ): string {
		if ( self::IMPERIAL === $system ) {
			/* translators: %s: a river's flow in cubic feet a second, such as 1,046. */
			return sprintf( __( '%s ft³/s', 'creel' ), number_format_i18n( (int) round( $m3s / self::M3_PER_FT3 ) ) );
		}

		/* translators: %s: a river's flow in cubic metres a second, such as 29.6. */
		return sprintf( __( '%s m³/s', 'creel' ), number_format_i18n( $m3s, 1 ) );
	}

	/**
	 * A river's level at its gauge as visitors read it: ft or m to 2 decimals, such as "2.46 ft".
	 *
	 * @param float  $metres The level in m.
	 * @param string $system The unit system.
	 */
	public static function level( float $metres, string $system ): string {
		if ( self::IMPERIAL === $system ) {
			/* translators: %s: a river's level in feet, such as 2.46. */
			return sprintf( __( '%s ft', 'creel' ), number_format_i18n( $metres / self::M_PER_FOOT, 2 ) );
		}

		/* translators: %s: a river's level in metres, such as 0.75. */
		return sprintf( __( '%s m', 'creel' ), number_format_i18n( $metres, 2 ) );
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
