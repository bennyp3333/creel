<?php
/**
 * Starting_Content class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * What a fresh journal starts with, made once, on creel's first activation: the generic bait and
 * tackle types, and an ordinary Gear page holding the Gear list. It's never made again, so a page
 * or type the angler deletes stays deleted, and one they edit stays as they left it.
 */
final class Starting_Content {

	/**
	 * The option that records what creel has made, by what it is: the Gear page's ID, and whether
	 * the gear types were added.
	 */
	public const OPTION = 'creel_starting_content';

	/**
	 * Makes whatever of a fresh journal's starting content creel hasn't made before. Called on activation.
	 */
	public static function make(): void {
		$made = get_option( self::OPTION, array() );
		$made = is_array( $made ) ? $made : array();
		$was  = $made;

		if ( ! isset( $made['gear_types'] ) ) {
			Gear::add_starting_types();
			$made['gear_types'] = true;
		}
		if ( ! isset( $made['gear_page'] ) ) {
			$page_id = self::make_gear_page();
			if ( $page_id ) {
				$made['gear_page'] = $page_id;
			}
		}

		if ( $made !== $was ) {
			update_option( self::OPTION, $made, false );
		}
	}

	/**
	 * The Gear page creel made, or 0 if it hasn't made one. The angler may since have renamed,
	 * moved or deleted it.
	 */
	public static function gear_page(): int {
		$made = get_option( self::OPTION, array() );

		return is_array( $made ) ? (int) ( $made['gear_page'] ?? 0 ) : 0;
	}

	/**
	 * Adds the Gear page: an ordinary published page, at /gear/ unless that address is taken,
	 * holding only the Gear list.
	 *
	 * @return int The page's ID, or 0 if WordPress couldn't add it.
	 */
	private static function make_gear_page(): int {
		$page_id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => __( 'Gear', 'creel' ),
				'post_name'    => 'gear',
				'post_content' => '<!-- wp:creel/gear-list /-->',
			),
			true
		);

		return is_wp_error( $page_id ) ? 0 : $page_id;
	}
}
