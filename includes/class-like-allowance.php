<?php
/**
 * Like_Allowance class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * How many likes and unlikes each IP address may send a minute, so that a script can't run up or
 * wipe out a count, on every site, even on a host with no rate-limiting rule (decided in #188).
 * The install script's nginx rule, at the same rate, turns a flood away sooner, before WordPress
 * loads.
 *
 * It's counted in fixed one-minute windows under a keyed hash of the IP address, kept in a
 * transient for a minute: never the IP address itself, and under a creel_ name, so uninstalling
 * creel deletes it. An IPv6 address counts as its /64 network, as a device can pick any IP address
 * in it.
 *
 * A count is read and then written, so requests from one IP address at the same instant may each
 * count once: the allowance is about 30.
 */
final class Like_Allowance {

	/**
	 * The likes and unlikes an IP address may send in a minute: the install script's nginx rule's
	 * rate.
	 */
	public const PER_MINUTE = 30;

	/**
	 * What each transient's name starts with, before the hashed IP address.
	 */
	private const NAME_PREFIX = 'creel_likes_from_';

	/**
	 * Takes one like or unlike from an IP address's allowance for the minute.
	 *
	 * @param string $ip  The IP address the request came from, such as 203.0.113.9.
	 * @param int    $now When the request came in, as a Unix time.
	 * @return bool Whether the IP address had one left. If not, nothing is taken.
	 */
	public static function take( string $ip, int $now ): bool {
		$name   = self::NAME_PREFIX . hash_hmac( 'sha256', 'creel likes ' . self::network( $ip ), wp_salt( 'nonce' ) );
		$minute = intdiv( $now, MINUTE_IN_SECONDS );
		$held   = get_transient( $name );
		$taken  = is_array( $held ) && ( $held['minute'] ?? null ) === $minute ? (int) ( $held['taken'] ?? 0 ) : 0;
		if ( $taken >= self::PER_MINUTE ) {
			return false;
		}

		set_transient(
			$name,
			array(
				'minute' => $minute,
				'taken'  => $taken + 1,
			),
			MINUTE_IN_SECONDS
		);

		return true;
	}

	/**
	 * What an IP address counts as: an IPv4 address itself, an IPv6 address its /64 network, as
	 * packed bytes; anything else as given.
	 *
	 * @param string $ip The IP address.
	 */
	private static function network( string $ip ): string {
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return $ip;
		}

		$packed = (string) inet_pton( $ip );
		// An IPv4 address written as IPv6 (::ffff:203.0.113.9) is that IPv4 address.
		$mapped = str_repeat( "\0", 10 ) . "\xff\xff";
		if ( 16 === strlen( $packed ) ) {
			return str_starts_with( $packed, $mapped ) ? substr( $packed, 12 ) : substr( $packed, 0, 8 );
		}

		return $packed;
	}
}
