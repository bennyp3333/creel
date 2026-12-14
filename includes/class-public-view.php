<?php
/**
 * Public_View class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * The only way public code reads catches: every block, layout and other public output goes
 * through here, so the privacy rules are applied in one place.
 *
 * It gives a catch's position only to the catch's own page, and only while the catch is Exact.
 * Otherwise it gives the cell (Exact elsewhere, or Approximate) or nothing about where (Location
 * name only, Hidden). What it gives never depends on who's reading, so the logged-in owner gets
 * exactly what visitors get, and a page cache can never store more than visitors may see.
 */
final class Public_View {

	/**
	 * What the public may see of a catch.
	 *
	 * @param int $catch_id The catch's ID.
	 * @return Public_Catch|null The catch, or null if there's no such catch or the public can't see
	 *                           it. A catch that isn't published is seen only on its own page, which
	 *                           WordPress shows only to those who may preview it.
	 */
	public static function catch( int $catch_id ): ?Public_Catch {
		$fields = Catches::get( $catch_id );
		if ( ! $fields ) {
			return null;
		}

		$own_page = self::is_own_page( $catch_id );
		if ( 'publish' !== get_post_status( $catch_id ) && ! $own_page ) {
			return null;
		}

		$level    = Catches::effective_level( $catch_id );
		$cell     = null;
		$position = null;
		if ( in_array( $level, array( Privacy_Rules::EXACT, Privacy_Rules::APPROXIMATE ), true ) ) {
			// While cells are being made again at a new size, a cell saved at a smaller one is shown
			// as the bigger cell holding it, so the new size applies at once.
			$cell = Catches::cell( $catch_id )?->at_least( Settings::privacy()->cell_size );
		}
		if ( Privacy_Rules::EXACT === $level && $own_page ) {
			$position = Catches::position( $catch_id );
		}

		return new Public_Catch(
			id: $catch_id,
			species: $fields->species,
			local_date: $fields->local_date,
			local_time: $fields->local_time,
			length_cm: $fields->length_cm,
			weight_kg: $fields->weight_kg,
			kept_or_released: $fields->kept_or_released,
			title: $fields->title,
			notes: $fields->notes,
			featured: $fields->featured,
			privacy_level: $level,
			cell: $cell,
			position: $position,
			media: $fields->media,
		);
	}

	/**
	 * Whether the page being drawn is a catch's own page: the page of that one catch, not a list,
	 * an embed card or another page showing it.
	 *
	 * @param int $catch_id The catch's ID.
	 */
	private static function is_own_page( int $catch_id ): bool {
		return is_singular( Catches::POST_TYPE ) && ! is_embed() && get_queried_object_id() === $catch_id;
	}
}
