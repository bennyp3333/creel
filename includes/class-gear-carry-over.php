<?php
/**
 * Gear_Carry_Over class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * The gear a catch takes from the catches before it in its fishing session.
 *
 * Carry-over: a new catch in a session, given no gear of its own, starts with the previous catch's,
 * the parts as they were on it, so a part swapped for one fish carries on to the next. Combo recall:
 * a catch switching to a combo used earlier in the session gets that combo's gear back as it was on
 * its latest catch, so two or three rigged combos each keep their own. Both read the catches'
 * gear through Catches.
 */
final class Gear_Carry_Over {

	/**
	 * The gear fields a new catch in a fishing session starts with: none if it's given any gear of
	 * its own, otherwise the session's previous catch's (see carried_over()), every field included.
	 *
	 * @param int                  $session_id The session's ID.
	 * @param array<string, mixed> $fields     The fields the catch is given, as Catches::create() takes them.
	 * @return array<string, int|int[]> The gear fields to add, by field (see Catches::GEAR_FIELDS).
	 */
	public static function starting_gear( int $session_id, array $fields ): array {
		return array_intersect_key( $fields, Catches::GEAR_FIELDS ) ? array() : self::carried_over( $session_id )->fields();
	}

	/**
	 * The gear a new catch in a fishing session starts with: its previous catch's, with the parts as
	 * they were on it, so a part swapped there carries on (see caught_before()).
	 *
	 * @param int $session_id The session's ID.
	 * @param int $catch_id   The catch, or 0 for one not made yet.
	 * @return Catch_Gear The gear, empty if no catch in the session comes before it.
	 */
	public static function carried_over( int $session_id, int $catch_id = 0 ): Catch_Gear {
		$before = self::caught_before( $session_id, $catch_id );

		return $before ? Catches::gear( end( $before ) ) : new Catch_Gear();
	}

	/**
	 * The gear each combo used earlier in a fishing session comes back with when a catch there
	 * switches to it: that of the combo's latest catch before it in the session, its parts, bait
	 * and tackle as they were on it, so two or three rigged combos each keep their own gear.
	 *
	 * @param int $session_id The session's ID.
	 * @param int $catch_id   The catch switching combos, or 0 for one not made yet.
	 * @return array<int, Catch_Gear> The gear by combo, for each combo a catch before it used.
	 */
	public static function recalled_by_combo( int $session_id, int $catch_id = 0 ): array {
		$by_combo = array();
		// In the order they were caught, so each combo's latest catch is the one kept.
		foreach ( self::caught_before( $session_id, $catch_id ) as $other_id ) {
			$gear = Catches::gear( $other_id );
			if ( $gear->combo ) {
				$by_combo[ $gear->combo ] = $gear;
			}
		}

		return $by_combo;
	}

	/**
	 * The catches of a fishing session caught before a catch, in the order they were caught: all of
	 * them for a catch not in the session yet, such as one being added, which comes last.
	 *
	 * @param int $session_id The session's ID.
	 * @param int $catch_id   The catch, or 0 for one not made yet.
	 * @return int[] Their IDs.
	 */
	private static function caught_before( int $session_id, int $catch_id ): array {
		$caught = Catches::in_session( $session_id );
		$place  = array_search( $catch_id, $caught, true );

		return false === $place ? $caught : array_slice( $caught, 0, $place );
	}
}
