<?php
/**
 * Local_Time class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * Dates and times as the clock read where the angler fished: a date, a time of day and that
 * clock's offset from UTC, as catches and fishing sessions keep them.
 */
final class Local_Time {

	/**
	 * Whether a value is a real date written as YYYY-MM-DD, or ''.
	 *
	 * @param mixed $value The value.
	 */
	public static function is_date( mixed $value ): bool {
		return '' === $value
			|| ( is_string( $value ) && preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts ) && checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] ) );
	}

	/**
	 * Whether a value is a time of day written as HH:MM or HH:MM:SS on a 24-hour clock, or ''.
	 *
	 * @param mixed $value The value.
	 */
	public static function is_time( mixed $value ): bool {
		return '' === $value || ( is_string( $value ) && 1 === preg_match( '/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $value ) );
	}

	/**
	 * Whether a value is an offset from UTC written as +HH:MM or -HH:MM, from -12:00 to +14:00, or ''.
	 *
	 * @param mixed $value The value.
	 */
	public static function is_offset( mixed $value ): bool {
		if ( '' === $value ) {
			return true;
		}
		if ( ! is_string( $value ) || ! preg_match( '/^([+-])(\d{2}):([0-5]\d)$/', $value, $parts ) ) {
			return false;
		}

		$minutes = ( '-' === $parts[1] ? -1 : 1 ) * ( (int) $parts[2] * 60 + (int) $parts[3] );

		return $minutes >= -12 * 60 && $minutes <= 14 * 60;
	}

	/**
	 * The moment a clock read a date and time. With no time of day it counts as noon by that clock,
	 * which keeps WordPress's date on the same day for any site within 12 hours of the place.
	 *
	 * @param string $local_date The date, as YYYY-MM-DD.
	 * @param string $local_time The time of day, as HH:MM or HH:MM:SS, or '' if it isn't known.
	 * @param string $utc_offset The clock's offset from UTC, such as -05:00, or '' to take it from
	 *                           the time zone.
	 * @param string $time_zone  The time zone the offset comes from when none is given, as
	 *                           wp_timezone_string() gives it.
	 */
	public static function moment( string $local_date, string $local_time, string $utc_offset, string $time_zone ): \DateTimeImmutable {
		$offset = '' !== $utc_offset ? $utc_offset : self::zone_offset( $time_zone, $local_date, $local_time );

		return new \DateTimeImmutable( $local_date . ' ' . self::time_or_noon( $local_time ), new \DateTimeZone( $offset ) );
	}

	/**
	 * A time zone's offset from UTC at a date and time, such as -05:00 in a Chicago summer.
	 *
	 * @param string $time_zone  The time zone, as wp_timezone_string() gives it.
	 * @param string $local_date The date, as YYYY-MM-DD.
	 * @param string $local_time The time of day, as HH:MM or HH:MM:SS, or '' if it isn't known.
	 */
	public static function zone_offset( string $time_zone, string $local_date, string $local_time ): string {
		return ( new \DateTimeImmutable( $local_date . ' ' . self::time_or_noon( $local_time ), new \DateTimeZone( $time_zone ) ) )->format( 'P' );
	}

	/**
	 * Every offset from UTC in quarter hours, from -12:00 to +14:00, as the edit screens offer them.
	 *
	 * @return string[]
	 */
	public static function offsets(): array {
		$offsets = array();
		for ( $minutes = -12 * 60; $minutes <= 14 * 60; $minutes += 15 ) {
			$offsets[] = sprintf( '%s%02d:%02d', $minutes < 0 ? '-' : '+', intdiv( abs( $minutes ), 60 ), abs( $minutes ) % 60 );
		}

		return $offsets;
	}

	/**
	 * A date as the site writes dates, such as December 11, 2026, from its stored YYYY-MM-DD.
	 * The stored date is already the local clock's, so it's formatted without conversion.
	 *
	 * @param string $local_date The date, as YYYY-MM-DD.
	 */
	public static function date_label( string $local_date ): string {
		return (string) wp_date( get_option( 'date_format' ), strtotime( $local_date . ' 12:00 UTC' ), new \DateTimeZone( 'UTC' ) );
	}

	/**
	 * A date with its day of the week, such as Sat 28 Nov 2026, as a catch's link card to its
	 * fishing session writes it. The stored date is already the local clock's, so it's formatted
	 * without conversion.
	 *
	 * @param string $local_date The date, as YYYY-MM-DD.
	 */
	public static function weekday_date_label( string $local_date ): string {
		/* translators: A date with its day of the week, as a catch's link to its fishing session writes it, such as Sat 28 Nov 2026, in PHP's date format (see https://www.php.net/manual/datetime.format.php). */
		return (string) wp_date( _x( 'D j M Y', 'date with its weekday', 'creel' ), strtotime( $local_date . ' 12:00 UTC' ), new \DateTimeZone( 'UTC' ) );
	}

	/**
	 * A date written short, in the site's language, as cards show it: "Dec 5" in the year of
	 * today, or "Nov 15, 2025" in another year. The stored date is already the local clock's, so
	 * it's formatted without conversion.
	 *
	 * @param string $local_date The date, as YYYY-MM-DD.
	 * @param string $today      Today's date where the site is, as YYYY-MM-DD.
	 */
	public static function short_date_label( string $local_date, string $today ): string {
		$format = substr( $local_date, 0, 4 ) === substr( $today, 0, 4 )
			/* translators: A short date in this year, such as Dec 5, in PHP's date format (see https://www.php.net/manual/datetime.format.php). */
			? _x( 'M j', 'short date', 'creel' )
			/* translators: A short date in another year, such as Nov 15, 2025, in PHP's date format (see https://www.php.net/manual/datetime.format.php). */
			: _x( 'M j, Y', 'short date with its year', 'creel' );

		return (string) wp_date( $format, strtotime( $local_date . ' 12:00 UTC' ), new \DateTimeZone( 'UTC' ) );
	}

	/**
	 * A time of day as the site writes times, such as 6:00 am, from its stored HH:MM or HH:MM:SS.
	 * The stored time is already the local clock's, so it's formatted without conversion.
	 *
	 * @param string $local_time The time of day.
	 */
	public static function time_label( string $local_time ): string {
		return (string) wp_date( get_option( 'time_format' ), strtotime( '1970-01-01 ' . $local_time . ' UTC' ), new \DateTimeZone( 'UTC' ) );
	}

	/**
	 * When a fish was caught, as the site writes dates and times: its date, such as June 14, 2026,
	 * and its time if it has one, such as "June 14, 2026 at 6:32 am". The stored date and time are
	 * already the local clock's, so they're formatted without conversion.
	 *
	 * @param string $local_date The date, as YYYY-MM-DD.
	 * @param string $local_time The time of day, as HH:MM or HH:MM:SS, or '' if it isn't known.
	 */
	public static function caught_label( string $local_date, string $local_time ): string {
		if ( '' === $local_time ) {
			return self::date_label( $local_date );
		}

		/* translators: 1: the date a fish was caught, such as June 14, 2026. 2: the time, such as 6:32 am. */
		return sprintf( __( '%1$s at %2$s', 'creel' ), self::date_label( $local_date ), self::time_label( $local_time ) );
	}

	/**
	 * When a stretch of the day ran, as the site writes times: "6:00 am to 11:30 am", with "the next
	 * day" for an end before the start, "from 6:00 am" with no end and "until 11:30 am" with no
	 * start. One that starts and ends at the same time, as the site writes times, is that one time,
	 * "10:34 am". The stored times are already the local clock's, so they're formatted without
	 * conversion.
	 *
	 * @param string $start_time When it started, as HH:MM or HH:MM:SS, or '' if it isn't known.
	 * @param string $end_time   When it ended, as HH:MM or HH:MM:SS, or '' if it isn't known.
	 * @return string The times, or '' with neither.
	 */
	public static function span_label( string $start_time, string $end_time ): string {
		$time = array( self::class, 'time_label' );

		if ( '' !== $start_time && '' !== $end_time ) {
			if ( $time( $start_time ) === $time( $end_time ) ) {
				return $time( $start_time );
			}

			return $end_time < $start_time
				/* translators: 1: when a fishing session started, such as 10:30 pm. 2: when it ended, after midnight, such as 2:15 am. */
				? sprintf( __( '%1$s to %2$s the next day', 'creel' ), $time( $start_time ), $time( $end_time ) )
				/* translators: 1: when a fishing session started, such as 6:00 am. 2: when it ended, such as 11:30 am. */
				: sprintf( __( '%1$s to %2$s', 'creel' ), $time( $start_time ), $time( $end_time ) );
		}
		if ( '' !== $start_time ) {
			/* translators: %s: when a fishing session started, such as 6:00 am. */
			return sprintf( __( 'from %s', 'creel' ), $time( $start_time ) );
		}
		if ( '' !== $end_time ) {
			/* translators: %s: when a fishing session ended, such as 11:30 am. */
			return sprintf( __( 'until %s', 'creel' ), $time( $end_time ) );
		}

		return '';
	}

	/**
	 * A time of day, or noon when it isn't known.
	 *
	 * @param string $local_time The time of day, or ''.
	 */
	private static function time_or_noon( string $local_time ): string {
		return '' !== $local_time ? $local_time : '12:00';
	}
}
